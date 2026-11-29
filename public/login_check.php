<?php
define('AGRINOTE_SKIP_REMEMBER',true);
require_once __DIR__.'/includes/session.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || !is_string($_SESSION['login_csrf'] ?? null)
    || !is_string($_POST['csrf_token'] ?? null)
    || !hash_equals($_SESSION['login_csrf'], $_POST['csrf_token'])) {
    header('Location: login.php?error=expired'); exit;
}
require_once __DIR__ . '/../config/db.php';
$dbh = getDB();

ini_set('display_errors', 0);
error_reporting(E_ALL);

$username = $_POST["username"] ?? "";
$password = $_POST["password"] ?? "";

// 入力チェック
if (!is_string($username) || !is_string($password) || $username === "" || $password === "") {
    header("Location: login.php?error=1");
    exit;
}

// ★ USERS テーブルから ROLE を含めて取得（必須）
$sql = "SELECT USER_ID, USERNAME, PASSWORD_HASH, DISPLAY_NAME, ROLE
        FROM USERS
        WHERE USERNAME = ?";
$stmt = $dbh->prepare($sql);
$stmt->execute([$username]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// ★ ユーザー存在＋パスワード一致
if ($user && password_verify($password, $user["PASSWORD_HASH"])) {

    rememberSession($user);
    try {
        if (($_POST['remember_me'] ?? '') === '1') rememberIssue($dbh,$user);
        else rememberForget($dbh);
    } catch (Throwable $e) {
        rememberClearCookie();
        error_log('Remember login issue: '.get_class($e).' '.$e->getCode());
        $_SESSION['auth_notice']='ログインしましたが、ログイン状態の保持は設定できませんでした。時間をおいて再度ログインしてください。';
    }

    header("Location: index.php");
    exit;
}

// ★ 認証失敗
header("Location: login.php?error=1");
exit;
