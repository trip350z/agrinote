<?php
require_once __DIR__.'/includes/session.php';
if (empty($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/../config/db.php';
$dbh = getDB();

$id = $_GET["id"] ?? 0;
if (!$id) {
    die("ID not found");
}

/* -------------------------
   明細削除（施肥・農薬・除草）
------------------------- */
$dbh->prepare("DELETE FROM WORK_LOG_FERTILIZER WHERE LOG_ID = ?")
    ->execute([$id]);

$dbh->prepare("DELETE FROM WORK_LOG_PESTICIDE WHERE LOG_ID = ?")
    ->execute([$id]);

$dbh->prepare("DELETE FROM WORK_LOG_WEED WHERE LOG_ID = ?")
    ->execute([$id]);

/* -------------------------
   本体削除
------------------------- */
$dbh->prepare("DELETE FROM WORK_LOG WHERE LOG_ID = ?")
    ->execute([$id]);

header("Location: work_log.php");
exit;
