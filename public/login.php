<?php
require_once __DIR__.'/includes/session.php';
header('Cache-Control: no-store, private');
$_SESSION['login_csrf'] ??= bin2hex(random_bytes(32));

// すでにログインしている場合は index.php へ
if (!empty($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

// エラー表示
$error = isset($_GET["error"]) ? ($_GET['error']==='expired' ? '画面の有効期限が切れました。もう一度ログインしてください。' : 'ユーザー名またはパスワードが違います。') : '';
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#287257">
<title>AgriNote - ログイン</title>

<!-- Favicon -->
<link rel="icon" type="image/png" href="icons/favicon.ico">
<link rel="apple-touch-icon" href="icons/icon-192.png">
<link rel="shortcut icon" href="icons/favicon.ico">

<!-- PWA manifest -->
<link rel="manifest" href="manifest.json">

<!-- Service Worker -->
<script>
if ("serviceWorker" in navigator) {
    navigator.serviceWorker.register("service-worker.js")
        .catch(err => console.log("SW registration failed:", err));
}
</script>

<link rel="stylesheet" href="css/style.css">
<link rel="stylesheet" href="css/menu.css">

<style>
/* ログイン専用の中央配置 */
.login-wrapper {
    display: flex;
    justify-content: center;
    align-items: center;
    height: 100vh;
    background: #f0fdf4; /* 薄い緑背景 */
}

.login-card {
    background: white;
    padding: 30px;
    width: 320px;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    text-align: center;
}

.login-logo {
    width: 120px;
    height: 120px;
    margin: 0 auto 20px auto;
    border-radius: 24px;
}

.login-card h2 {
    margin-bottom: 20px;
    color: #16a34a;
}

.form-row {
    margin-bottom: 15px;
    text-align: left;
}

.form-row label {
    display: block;
    margin-bottom: 5px;
    font-size: 14px;
}

.form-row input {
    width: 100%;
    padding: 8px;
    border: 1px solid #ccc;
    border-radius: 6px;
}

.btn-primary {
    width: 100%;
    padding: 10px;
    background: #16a34a;
    color: white;
    border: none;
    border-radius: 6px;
    font-size: 16px;
    cursor: pointer;
}

.error-msg {
    color: red;
    margin-bottom: 10px;
}
</style>

<link rel="stylesheet" href="css/modern.css?v=3">
</head>
<body>

<div class="login-wrapper"><section class="login-intro"><div class="brand"><span class="brand-mark">a↗</span><span>AgriNote<small>農業の記録を、もっと身近に。</small></span></div><div class="eyebrow">GROW EVERY DAY</div><h1>日々の記録が、<br>明日の実りに。</h1><p>作付けから収穫まで、畑の毎日をひとつに。<br>あなたの農業に、頼れる作業ノートを。</p></section>

    <div class="login-card">

        <!-- ★ ロゴ表示 -->
        <img src="icons/icon-512.png" class="login-logo" alt="AgriNote Logo">

        <h2>おかえりなさい</h2><p>アカウントにログインして、記録をはじめましょう。</p>

        <?php if ($error): ?>
            <div class="error-msg"><?= $error ?></div>
        <?php endif; ?>

        <form action="login_check.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['login_csrf'],ENT_QUOTES,'UTF-8') ?>">

            <div class="form-row">
                <label for="username">ユーザー名</label>
                <input type="text" id="username" autocomplete="username" name="username" required>
            </div>

            <div class="form-row">
                <label for="password">パスワード</label>
                <input type="password" id="password" autocomplete="current-password" name="password" required>
            </div>

            <label style="display:flex;align-items:center;gap:8px;margin:18px 0;font-size:13px"><input type="checkbox" name="remember_me" value="1" style="width:auto">ログインしたままにする（30日間）</label><button class="btn-primary">ログイン</button>
        </form>
    </div>

</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
