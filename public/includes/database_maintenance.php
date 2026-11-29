<?php
require_once __DIR__ . '/../../config/db.php';
function maintenanceConfig() { return require __DIR__ . '/../../config/maintenance.php'; }
function maintenanceRuntimeInfo() {
    $identity = '取得不可';
    if (function_exists('posix_geteuid')) {
        $uid = posix_geteuid();
        $account = function_exists('posix_getpwuid') ? posix_getpwuid($uid) : false;
        $identity = ($account ? $account['name'] : '不明') . ' (UID ' . $uid . ')';
    }
    return ['PHP実行ユーザー'=>$identity, 'PHP実行方式'=>PHP_SAPI,
        'open_basedir'=>ini_get('open_basedir') ?: '制限なし'];
}
function maintenanceProblems($c) {
    $problems = [];
    if (!$c['enabled']) $problems[] = 'サーバー設定でバックアップ・リストアを有効にしてください。';
    if (PHP_VERSION_ID < 70400 || !is_callable('proc_open')) $problems[] = 'PHP 7.4以上とproc_openが必要です。';
    foreach (['gbak','gfix'] as $tool) if (!is_file($c[$tool]) || !is_executable($c[$tool])) $problems[] = $tool . 'の実行パスを設定してください。';
    $public = realpath(__DIR__ . '/..');
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? $public);
    foreach (['storage','staging'] as $key) {
        clearstatcache(true, $c[$key]);
        $path = @realpath($c[$key]);
        if ($path === false || !@is_dir($path)) {
            $problems[] = $key . '：PHPからフォルダーを確認できません。設定パス：' . $c[$key] . '。存在・親フォルダーの通過権限・open_basedirを確認してください。';
            continue;
        }
        if (!@is_writable($path) || !@is_executable($path)) {
            $problems[] = $key . '：PHP実行ユーザーに書き込みまたは通過権限がありません。設定パス：' . $path;
            continue;
        }
        foreach (array_filter([$public,$documentRoot]) as $root) {
            if ($path === $root || strpos($path, $root . DIRECTORY_SEPARATOR) === 0) $problems[] = '保存先をWeb公開ディレクトリ外にしてください。';
        }
    }
    if (realpath($c['storage']) && realpath($c['storage']) === realpath($c['staging'])) $problems[] = 'バックアップと検証DBの保存先は別にしてください。';
    $settings = databaseSettings();
    if (!preg_match('~^firebird:dbname=localhost:/[^;]+(?:;|$)~', $settings['dsn'])) $problems[] = 'この機能はPHPとFirebirdが同じLinuxサーバー上の構成（localhost:/絶対パス）に対応します。';
    return array_unique($problems);
}
function maintenanceDatabaseTarget() {
    $settings = databaseSettings();
    if (!preg_match('/^firebird:dbname=([^;]+)/', $settings['dsn'], $match)) throw new RuntimeException('接続設定を確認してください。');
    return $match[1];
}
function maintenanceRun($c, $tool, $arguments) {
    $settings = databaseSettings();
    $environment = getenv();
    $environment['ISC_USER'] = $settings['user'];
    $environment['ISC_PASSWORD'] = $settings['password'];
    $command = array_merge([$c[$tool]], $arguments);
    $pipes = [];
    $process = proc_open($command, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, $environment, ['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Firebirdコマンドを起動できませんでした。');
    fclose($pipes[0]); stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
    $started = microtime(true); $exit = -1;
    do {
        // パイプを空にする。接続情報を含み得る出力は画面やファイルに保存しない。
        stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
        $state = proc_get_status($process);
        if (!$state['running']) { $exit = $state['exitcode']; break; }
        if (microtime(true) - $started > $c['timeout_seconds']) {
            proc_terminate($process); usleep(200000); proc_terminate($process, 9);
            break;
        }
        usleep(50000);
    } while (true);
    fclose($pipes[1]); fclose($pipes[2]); $closed = proc_close($process);
    if ($exit < 0) $exit = $closed;
    if ($exit !== 0) throw new RuntimeException('Firebird処理に失敗しました。コマンド設定・権限・ファイル形式・接続中の利用者を確認してください。');
}
function maintenanceValidate($target) {
    $s = databaseSettings();
    $db = new PDO('firebird:dbname=' . $target . ';charset=UTF8', $s['user'], $s['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $columns = [
        'CROP_PLAN'=>'PLAN_ID,FIELD_ID,ITEM_ID,VARIETY_ID,YEA,STATUS,PLAN_NAME',
        'FIELD'=>'FIELD_ID,FIELD_NAME,LENGTH_X,LENGTH_Y','ITEM'=>'ITEM_ID,ITEM_NAME',
        'VARIETY'=>'ITEM_ID,VARIETY_ID,VARIETY_NAME','WORK_MASTER'=>'WORK_ID,WORK_NAME',
        'FERTILIZER'=>'FERTILIZER_ID,FERTILIZER_NAME,DILUTION,UNIT',
        'PESTICIDE'=>'PESTICIDE_ID,PESTICIDE_NAME,DILUTION,UNIT','WEED_KILLER'=>'WEED_ID,WEED_NAME,DILUTION,UNIT',
        'WORK_LOG'=>'LOG_ID,PLAN_ID,WORK_DATE,WORK_SEED,WORK_PLANT,WORK_FERTILIZER,WORK_PESTICIDE,WORK_WEED,WORK_MANAGE,WORK_HARVEST,WORK_SHIP,TEMP,WEATHER,MEMO',
        'WORK_LOG_FERTILIZER'=>'USE_ID,LOG_ID,FERTILIZER_ID,AMOUNT,UNIT',
        'WORK_LOG_PESTICIDE'=>'USE_ID,LOG_ID,PESTICIDE_ID,DILUTION,SPRAY_AMOUNT,USED_AMOUNT,UNIT',
        'WORK_LOG_WEED'=>'USE_ID,LOG_ID,WEED_ID,DILUTION,SPRAY_AMOUNT,USED_AMOUNT,UNIT',
        'USERS'=>'USER_ID,USERNAME,PASSWORD_HASH,DISPLAY_NAME,ROLE',
        'REGISTRATION'=>'ID',
        'PRODUCT'=>'ID,REGISTRATION_ID,SEARCH_NAME,SEARCH_CROP,SEARCH_TARGET',
        'APPLICATION'=>'ID,REGISTRATION_ID,SEARCH_NAME,SEARCH_CROP,SEARCH_TARGET',
        'AGRIS_METADATA'=>'TABLE_NAME,FIELD_LABELS',
        'AGRIS_UPDATE_INFO'=>'ID,JSON_DATA',
    ];
    foreach ($columns as $table=>$fields) {
        $db->query('SELECT ' . $fields . ' FROM ' . $table . ' WHERE 1 = 0')->fetchAll();
    }
    if (!(int)$db->query("SELECT COUNT(*) FROM USERS WHERE ROLE = 'ADMIN'")->fetchColumn()) throw new RuntimeException('復元データにADMINユーザーがありません。');
    $db = null;
}
