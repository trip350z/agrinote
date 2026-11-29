<?php
require_once __DIR__.'/includes/session.php';
header('Content-Type: application/json; charset=UTF-8');
if (empty($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['error'=>'ログインしてください。']); exit; }
require_once __DIR__ . '/../config/db.php';
$dbh = getDB();

ini_set('display_errors', 0);
error_reporting(E_ALL);

$master = $_GET["m"] ?? "";
$id     = $_GET["id"] ?? "";

if ($master === "" || $id === "") {
    echo json_encode(["error" => "invalid parameters"]);
    exit;
}

/* master.php と同じマスタ定義（ID手入力対応版） */
$masters = [
    "field" => ["table" => "FIELD", "pk" => "FIELD_ID"],
    "item" => ["table" => "ITEM", "pk" => "ITEM_ID"],
    "variety" => ["table" => "VARIETY", "pk" => "VARIETY_ID"],
    "work" => ["table" => "WORK_MASTER", "pk" => "WORK_ID"],
    "fertilizer" => ["table" => "FERTILIZER", "pk" => "FERTILIZER_ID"],
    "pesticide" => ["table" => "PESTICIDE", "pk" => "PESTICIDE_ID"],
    "weed" => ["table" => "WEED_KILLER", "pk" => "WEED_ID"]
];

if (!isset($masters[$master])) {
    echo json_encode(["error" => "unknown master"]);
    exit;
}

$table = $masters[$master]["table"];
$pk    = $masters[$master]["pk"];

/* 品種だけ JOIN が必要（ITEM_NAME を返すため） */
if ($master === "variety") {
    $itemId = $_GET['item_id'] ?? null;
    if (!is_scalar($itemId) || !preg_match('/^[0-9]+$/', (string)$itemId)) {
        http_response_code(400); echo json_encode(['error'=>'品目を指定してください。']); exit;
    }
    $sql = "
        SELECT V.VARIETY_ID, V.ITEM_ID, I.ITEM_NAME, V.VARIETY_NAME
        FROM VARIETY V
        JOIN ITEM I ON V.ITEM_ID = I.ITEM_ID
        WHERE V.VARIETY_ID = ? AND V.ITEM_ID = ?
    ";
    $stmt = $dbh->prepare($sql);
    $stmt->execute([$id, $itemId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

} else {
    $stmt = $dbh->prepare("SELECT * FROM {$table} WHERE {$pk} = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$row) {
    echo json_encode(["error" => "not found"]);
    exit;
}

echo json_encode($row);
