<?php
declare(strict_types=1);
require_once __DIR__.'/includes/session.php';
require_once __DIR__ . '/../includes/planner/storage.php';
require_once __DIR__ . '/../includes/planner/templates.php';
require_once __DIR__ . '/../config/db.php';
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
enforceDatabaseSessionEpoch();
if (empty($_SESSION['user_id'])) {
    apiReply(401, ['error'=>'ログインの有効期限が切れました。日報アプリにログインし直してください。']);
}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 262144) {
    apiReply(413, ['error'=>'送信内容が大きすぎます。']);
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$csrf = is_string($_SESSION['planner_csrf'] ?? null)
    && is_string($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)
    && hash_equals($_SESSION['planner_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN']);
// Stable account identity; display names may be duplicated or changed.
$user = 'user:' . (string)$_SESSION['user_id'];
session_write_close();
switch ($_GET['resource'] ?? '') {
    case 'plans': handlePlans($user, $method, $csrf, false);
    case 'templates': handleTemplates($user, $method, $csrf, false);
    default: apiReply(404, ['error'=>'対象が見つかりません。']);
}
