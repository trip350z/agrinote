<?php
require __DIR__ . '/includes/admin_guard.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/includes/database_maintenance.php';
$maintenance = maintenanceConfig();
$maintenanceIssues = maintenanceProblems($maintenance);
if (empty($_SESSION['db_csrf'])) $_SESSION['db_csrf'] = bin2hex(random_bytes(32));
$message = $_SESSION['db_message'] ?? ''; unset($_SESSION['db_message']);
header('Cache-Control: no-store');
function dbEsc($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$tables = ['CROP_PLAN'=>'作付け','FIELD'=>'圃場','ITEM'=>'品目','VARIETY'=>'品種',
    'WORK_MASTER'=>'作業内容','FERTILIZER'=>'肥料','PESTICIDE'=>'農薬','WEED_KILLER'=>'除草剤',
    'WORK_LOG'=>'作業日報','WORK_LOG_FERTILIZER'=>'肥料使用明細','WORK_LOG_PESTICIDE'=>'農薬使用明細',
    'WORK_LOG_WEED'=>'除草剤使用明細','USERS'=>'ユーザー'];
$connected = false; $counts = []; $failed = [];
try {
    $dbh = getDB();
    $dbh->query('SELECT 1 FROM RDB$DATABASE')->fetchColumn();
    $connected = true;
    foreach ($tables as $table=>$label) {
        try {
            // テーブル名は上記の固定リストからのみ使用する。
            $counts[$table] = (int)$dbh->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
        } catch (Throwable $error) { $failed[] = $table; }
    }
} catch (Throwable $error) { $connected = false; }
$checkedAt = (new DateTime('now', new DateTimeZone('Asia/Tokyo')))->format('Y/m/d H:i:s');
?>
<!DOCTYPE html><html lang="ja"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>データベース管理 - AgriNote</title><link rel="stylesheet" href="css/menu.css"><link rel="stylesheet" href="css/style.css"><link rel="stylesheet" href="css/modern.css?v=3"><script src="js/menu.js" defer></script></head>
<body class="menu-fixed"><header class="header"><span class="header-title">データベース管理</span></header><div class="main">
<?php require __DIR__ . '/includes/navigation.php'; ?><main class="center-pane">
<div class="page-heading"><div><div class="eyebrow">DATABASE</div><h1>データベース管理</h1><p>Firebirdの接続状態と登録件数を確認します。</p></div><a href="database_manage.php" class="btn-secondary">再確認</a></div>
<section class="modern-card"><h2>接続状態</h2><p role="status"><?= $connected ? '接続できています' : '接続を確認できませんでした。サーバーの接続設定と稼働状況を確認してください。' ?></p><p class="section-hint">確認日時：<?= dbEsc($checkedAt) ?>（日本時間）</p></section>
<?php if ($message !== ''): ?><section class="modern-card"><p role="alert"><?= dbEsc($message) ?></p></section><?php endif; ?>
<section class="modern-card"><h2>バックアップ</h2><p>データ・テーブル定義を含むFirebird形式（.fbk）で保存します。サーバーにもコピーを保管します。</p>
<?php if ($maintenanceIssues): ?><details><summary>サーバー設定の診断情報</summary><dl>
<?php foreach (array_merge(maintenanceRuntimeInfo(), ['storage'=>$maintenance['storage'], 'staging'=>$maintenance['staging']]) as $label=>$value): ?>
<dt><?= dbEsc($label) ?></dt><dd style="overflow-wrap:anywhere"><?= dbEsc($value) ?></dd>
<?php endforeach; ?></dl></details><?php endif; ?>
<?php if ($maintenanceIssues): ?><div role="status"><?php foreach ($maintenanceIssues as $issue): ?><p><?= dbEsc($issue) ?></p><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="database_action.php"><input type="hidden" name="csrf" value="<?= dbEsc($_SESSION['db_csrf']) ?>"><input type="hidden" name="action" value="backup"><button class="btn-primary" <?= $maintenanceIssues || !$connected ? 'disabled' : '' ?>>バックアップをダウンロード</button></form></section>
<section class="modern-card"><h2>リストア</h2><p>作業日報・マスタ・ユーザーを含む現在のDB全体を、選択したバックアップで置き換えます。処理中はアプリを利用できません。</p><p>別の一時DBで検証し、復元前のバックアップを保存してから実行します。復元後はバックアップ内のアカウントでログインしてください。</p>
<form method="post" action="database_action.php" enctype="multipart/form-data" onsubmit="return confirm('現在のデータベース全体を置き換えます。リストアを実行しますか？')">
<input type="hidden" name="csrf" value="<?= dbEsc($_SESSION['db_csrf']) ?>"><input type="hidden" name="action" value="restore">
<div class="form-row"><label for="backup-file">バックアップファイル（.fbk / 最大256MB、サーバーの上限が優先）</label><input id="backup-file" type="file" name="backup_file" accept=".fbk" required></div>
<div class="form-row"><label for="restore-password">現在のADMINパスワード</label><input id="restore-password" type="password" name="password" autocomplete="current-password" required></div>
<div class="form-row"><label for="restore-confirmation">確認のため RESTORE と入力</label><input id="restore-confirmation" name="confirmation" pattern="RESTORE" autocomplete="off" required></div>
<button class="btn-danger" <?= $maintenanceIssues || !$connected ? 'disabled' : '' ?>>バックアップからリストア</button></form></section>
<?php if ($connected): ?><section class="modern-card"><h2>テーブル別のデータ件数</h2>
<?php if ($failed): ?><p role="alert">一部のテーブルを確認できませんでした。</p><?php endif; ?>
<table><thead><tr><th scope="col">データ</th><th scope="col">テーブル名</th><th scope="col">件数</th></tr></thead><tbody>
<?php foreach ($tables as $table=>$label): ?><tr><td><?= dbEsc($label) ?></td><td><?= dbEsc($table) ?></td><td><?= array_key_exists($table, $counts) ? number_format($counts[$table]) . ' 件' : '取得できませんでした' ?></td></tr><?php endforeach; ?>
</tbody></table></section><?php endif; ?></main></div><?php require __DIR__ . '/includes/footer.php'; ?></body></html>
