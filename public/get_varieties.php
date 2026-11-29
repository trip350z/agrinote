<?php
require_once __DIR__ . '/../config/db.php';
$dbh = getDB();

$itemId = $_GET["item_id"] ?? "";

if ($itemId === "") {
    echo json_encode([]);
    exit;
}

$stmt = $dbh->prepare("SELECT VARIETY_ID, VARIETY_NAME FROM VARIETY WHERE ITEM_ID = ? ORDER BY VARIETY_ID");
$stmt->execute([$itemId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($rows);
