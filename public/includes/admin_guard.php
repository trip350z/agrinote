<?php
require_once __DIR__.'/session.php';
require_once __DIR__ . '/../../config/db.php';
enforceDatabaseSessionEpoch();
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if (($_SESSION['role'] ?? '') !== 'ADMIN') {
    http_response_code(403);
    exit('この画面は管理者のみ利用できます。');
}
