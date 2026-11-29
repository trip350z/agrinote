<?php
require_once __DIR__ . '/../config/db.php';
$dbh = getDB();

header("Content-Type: application/json; charset=utf-8");

/* ID チェック */
if (empty($_GET["id"])) {
    echo json_encode(["error" => "ID missing"]);
    exit;
}

$id = $_GET["id"];

/* 作付け1件取得（品種は品目に紐づく） */
$sql = "
    SELECT P.PLAN_ID,
           P.FIELD_ID,
           F.FIELD_NAME,
           P.ITEM_ID,
           I.ITEM_NAME,
           P.VARIETY_ID,
           V.VARIETY_NAME,
           P.YEA,
           P.STATUS,
           P.PLAN_NAME
    FROM CROP_PLAN P
    JOIN FIELD F ON P.FIELD_ID = F.FIELD_ID
    JOIN ITEM I ON P.ITEM_ID = I.ITEM_ID
    JOIN VARIETY V
      ON P.ITEM_ID = V.ITEM_ID
     AND P.VARIETY_ID = V.VARIETY_ID
    WHERE P.PLAN_ID = ?
";

$stmt = $dbh->prepare($sql);
$stmt->execute([$id]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    echo json_encode(["error" => "Not found"]);
    exit;
}

echo json_encode($row);
exit;
