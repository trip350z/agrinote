<?php
require_once __DIR__.'/includes/session.php';
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>栽培プランナー - AgriNote</title>
<link rel="icon" href="favicon.ico">
<link rel="stylesheet" href="css/menu.css">
<link rel="stylesheet" href="css/style.css">
<link rel="stylesheet" href="css/modern.css?v=3">
<script src="js/menu.js" defer></script>
<style>
.cultivation-planner-frame {
    display: block;
    width: 100%;
    height: max(560px, 72vh);
    border: 1px solid var(--line);
    border-radius: 12px;
    background: #fff;
}
</style>
</head>
<body class="menu-fixed">
<header class="header">
  <span class="header-title">栽培プランナー</span>
  <span class="header-user"><?= htmlspecialchars($_SESSION['display_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
</header>
<div class="main">
  <?php require __DIR__ . '/includes/navigation.php'; ?>
  <main class="center-pane" aria-label="栽培プランナー">
    <p>品目・作型から作業予定を作成し、日程調整・比較・CSV出力ができます。保存した予定と作型はアプリの利用者で共有します。</p>
    <div class="page-heading">
      <a href="planner_app.php" target="_blank" rel="noopener">栽培プランナーを別タブで開く</a>
    </div>
    <iframe class="cultivation-planner-frame" src="planner_app.php" title="栽培計画・ガントチャート"></iframe>
  </main>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
