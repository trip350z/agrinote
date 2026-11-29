<?php require __DIR__ . '/includes/admin_guard.php'; ?>
<!DOCTYPE html><html lang="ja"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>メンテナンス - AgriNote</title><link rel="stylesheet" href="css/menu.css"><link rel="stylesheet" href="css/style.css"><link rel="stylesheet" href="css/modern.css?v=3"><script src="js/menu.js" defer></script></head>
<body class="menu-fixed"><header class="header"><span class="header-title">メンテナンス</span></header>
<div class="main"><?php require __DIR__ . '/includes/navigation.php'; ?><main class="center-pane">
<div class="page-heading"><div><div class="eyebrow">MAINTENANCE</div><h1>メンテナンス</h1><p>ユーザーとデータベースの管理を行います。</p></div></div>
<section class="modern-card"><h2>管理メニュー</h2><div class="quick-links">
<a class="quick-link" href="user_manage.php"><span>ユーザー管理<small>ユーザーの登録・表示名・権限・パスワードを管理</small></span><span aria-hidden="true">↗</span></a>
<a class="quick-link" href="database_manage.php"><span>データベース管理<small>接続状態とテーブル別のデータ件数を確認</small></span><span aria-hidden="true">↗</span></a>
</div></section></main></div><?php require __DIR__ . '/includes/footer.php'; ?></body></html>
