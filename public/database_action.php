<?php
require __DIR__ . '/includes/admin_guard.php';
require __DIR__ . '/includes/database_maintenance.php';
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
if (empty($_SESSION['db_csrf']) || !is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['db_csrf'], $_POST['csrf'])) { http_response_code(403); exit('画面を再読み込みしてください。'); }
$c = maintenanceConfig(); $action = $_POST['action'] ?? '';
$lock = null; $marker = null; $upload = null; $stage = null; $safety = null; $replaceStarted = false; $shutdown = false; $preserveMarker = false;
try {
    if (maintenanceProblems($c)) throw new RuntimeException('サーバー設定が完了していません。');
    if (!in_array($action, ['backup','restore'], true)) throw new RuntimeException('操作が不正です。');
    $lock = fopen($c['storage'] . '/operation.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('他のバックアップ・リストアが実行中です。');
    if (is_file($c['storage'] . '/restore-in-progress.lock')) throw new RuntimeException('前回の復元処理をサーバー管理者が確認する必要があります。');
    // セッションだけでなく現在のDB上でも管理者を確認する。
    $settings = databaseSettings();
    $db = new PDO($settings['dsn'], $settings['user'], $settings['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $stmt = $db->prepare('SELECT ROLE, PASSWORD_HASH FROM USERS WHERE USER_ID = ?');
    $stmt->execute([$_SESSION['user_id']]); $admin = $stmt->fetch(PDO::FETCH_ASSOC); $stmt = null; $db = null;
    if (!$admin || $admin['ROLE'] !== 'ADMIN') throw new RuntimeException('管理者権限を確認できませんでした。');
    $target = maintenanceDatabaseTarget();
    $id = (new DateTime('now', new DateTimeZone('Asia/Tokyo')))->format('Ymd_His') . '_' . bin2hex(random_bytes(6));
    ignore_user_abort(true); set_time_limit(0);
    umask(0077);
    if ($action === 'backup') {
        $backup = $c['storage'] . '/agrinote_' . $id . '.fbk';
        maintenanceRun($c, 'gbak', ['-backup_database', $target, $backup]);
        if (!is_file($backup) || filesize($backup) === 0) throw new RuntimeException('バックアップを作成できませんでした。');
        chmod($backup, 0600);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($backup) . '"');
        header('Content-Length: ' . filesize($backup));
        header('X-Content-Type-Options: nosniff');
        readfile($backup); exit;
    }
    if (($_POST['confirmation'] ?? '') !== 'RESTORE' || !is_string($_POST['password'] ?? null) || !password_verify($_POST['password'], $admin['PASSWORD_HASH'])) throw new RuntimeException('パスワードと確認文字を確認してください。');
    $file = $_FILES['backup_file'] ?? [];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] <= 0 || $file['size'] > $c['max_upload_bytes'] || strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'fbk') throw new RuntimeException('アップロードできる.fbkファイルを選択してください（最大256MB、サーバー制限が優先されます）。');
    $upload = $c['storage'] . '/upload_' . $id . '.fbk';
    if (!move_uploaded_file($file['tmp_name'], $upload)) throw new RuntimeException('ファイルを保存できませんでした。');
    chmod($upload, 0600);
    // 一時DBはFirebird側が作成するため、専用ディレクトリにサーバーの書き込み権限が必要。
    $stage = $c['staging'] . '/verify_' . $id . '.fdb';
    $stageTarget = 'localhost:' . $stage;
    maintenanceRun($c, 'gbak', ['-create_database', $upload, $stageTarget]);
    maintenanceValidate($stageTarget);
    $marker = $c['storage'] . '/restore-in-progress.lock';
    if (file_put_contents($marker, 'Restore started: ' . $id, LOCK_EX) === false) throw new RuntimeException('メンテナンス状態に切り替えられませんでした。');
    // 復元後に、旧DBのユーザーIDや権限がセッションに残らないようにする。
    if (file_put_contents($c['storage'] . '/session-epoch', bin2hex(random_bytes(32)), LOCK_EX) === false) throw new RuntimeException('ログイン状態を更新できませんでした。');
    $_SESSION['db_epoch'] = databaseSessionEpoch();
    // 新しいトランザクションを停止し、既存処理の終了を最大30秒待つ。
    $shutdown = true;
    maintenanceRun($c, 'gfix', ['-shutdown', 'single', '-transaction', '30', $target]);
    $safety = $c['storage'] . '/before_restore_' . $id . '.fbk';
    maintenanceRun($c, 'gbak', ['-backup_database', $target, $safety]);
    if (!is_file($safety) || filesize($safety) === 0) throw new RuntimeException('復元前バックアップを保存できませんでした。');
    chmod($safety, 0600);
    $replaceStarted = true;
    maintenanceRun($c, 'gbak', ['-recreate_database', 'overwrite', $upload, $target]);
    maintenanceRun($c, 'gfix', ['-online', 'normal', $target]);
    maintenanceValidate($target);
    $shutdown = false; $replaceStarted = false;
    $_SESSION = []; session_regenerate_id(true);
    header('Location: login.php?restored=1');
} catch (Throwable $error) {
    $message = $error instanceof PDOException ? 'データベースの検証または接続に失敗しました。' : $error->getMessage();
    if ($replaceStarted && $safety && is_file($safety)) {
        try {
            maintenanceRun($c, 'gbak', ['-recreate_database', 'overwrite', $safety, $target]);
            maintenanceRun($c, 'gfix', ['-online', 'normal', $target]);
            maintenanceValidate($target); $shutdown = false;
            $message = 'リストアに失敗したため、復元前のバックアップに戻しました。';
        } catch (Throwable $recoveryError) { $preserveMarker = true; $message = '自動復旧できませんでした。利用を停止しています。サーバー管理者がbefore_restoreバックアップから復旧してください。'; }
    } elseif ($shutdown) {
        try { maintenanceRun($c, 'gfix', ['-online', 'normal', $target]); }
        catch (Throwable $onlineError) { $preserveMarker = true; $message = 'DBの再開を確認できません。サーバー管理者に確認してください。'; }
    }
    $_SESSION['db_message'] = $message;
    header('Location: database_manage.php');
} finally {
    if ($marker && !$preserveMarker && is_file($marker)) unlink($marker);
    if ($upload && is_file($upload)) unlink($upload);
    // 一時DBは実行ユーザーに削除権限がない場合がある。専用フォルダーを運用で清掃する。
    if ($stage && is_file($stage)) @unlink($stage);
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
