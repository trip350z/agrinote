<?php
require_once __DIR__.'/includes/session.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'ログインし直してください。']);
    exit;
}
require_once __DIR__ . '/../config/db.php';
$dbh = getDB();

// 編集画面はID指定、ホーム画面は日付指定で取得する。
if (isset($_GET['id'])) {
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        http_response_code(400);
        echo json_encode(['error' => '日報IDが不正です。']);
        exit;
    }
    $stmt = $dbh->prepare('SELECT * FROM WORK_LOG WHERE LOG_ID = ?');
    $stmt->execute([$id]);
    $log = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$log) {
        http_response_code(404);
        echo json_encode(['error' => '作業日報が見つかりません。']);
        exit;
    }
    $plans = $dbh->query('SELECT P.PLAN_ID, F.FIELD_NAME, I.ITEM_NAME, V.VARIETY_NAME
        FROM CROP_PLAN P
        LEFT JOIN FIELD F ON P.FIELD_ID = F.FIELD_ID
        LEFT JOIN ITEM I ON P.ITEM_ID = I.ITEM_ID
        LEFT JOIN VARIETY V ON P.ITEM_ID = V.ITEM_ID AND P.VARIETY_ID = V.VARIETY_ID
        ORDER BY P.PLAN_ID')->fetchAll(PDO::FETCH_ASSOC);
    $fert = $dbh->prepare('SELECT LF.*, F.FERTILIZER_NAME FROM WORK_LOG_FERTILIZER LF
        LEFT JOIN FERTILIZER F ON LF.FERTILIZER_ID = F.FERTILIZER_ID WHERE LF.LOG_ID = ?');
    $fert->execute([$id]);
    $pest = $dbh->prepare('SELECT LP.*, P.PESTICIDE_NAME FROM WORK_LOG_PESTICIDE LP
        LEFT JOIN PESTICIDE P ON LP.PESTICIDE_ID = P.PESTICIDE_ID WHERE LP.LOG_ID = ?');
    $pest->execute([$id]);
    $weed = $dbh->prepare('SELECT LW.*, W.WEED_NAME FROM WORK_LOG_WEED LW
        LEFT JOIN WEED_KILLER W ON LW.WEED_ID = W.WEED_ID WHERE LW.LOG_ID = ?');
    $weed->execute([$id]);
    echo json_encode(['log' => $log, 'plans' => $plans,
        'fertilizers' => $fert->fetchAll(PDO::FETCH_ASSOC),
        'pesticides' => $pest->fetchAll(PDO::FETCH_ASSOC),
        'weeds' => $weed->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE);
    exit;
}

$date = $_GET["date"] ?? "";
if (!$date) {
    echo json_encode([]);
    exit;
}

/* ------------------------------------
   作業項目名をフラグから生成する関数
------------------------------------ */
function getWorkName($row) {
    $names = [];

    if ($row["WORK_SEED"])        $names[] = "播種";
    if ($row["WORK_PLANT"])       $names[] = "定植";
    if ($row["WORK_FERTILIZER"])  $names[] = "施肥";
    if ($row["WORK_PESTICIDE"])   $names[] = "農薬散布";
    if ($row["WORK_MANAGE"])      $names[] = "管理作業";
    if ($row["WORK_HARVEST"])     $names[] = "収穫";
    if ($row["WORK_SHIP"])        $names[] = "出荷調整";
    if ($row["WORK_WEED"])        $names[] = "除草";

    return implode("・", $names);
}

/* ------------------------------------
   1. 本体（WORK_LOG + CROP_PLAN）
------------------------------------ */
$sql = "
    SELECT
        WL.LOG_ID,
        WL.PLAN_ID,
        WL.WORK_DATE,
        WL.WORK_SEED,
        WL.WORK_PLANT,
        WL.WORK_FERTILIZER,
        WL.WORK_PESTICIDE,
        WL.WORK_MANAGE,
        WL.WORK_HARVEST,
        WL.WORK_SHIP,
        WL.WORK_WEED,
        WL.WEATHER,
        WL.TEMP,
        WL.MEMO,
        CP.PLAN_NAME,
        CP.FIELD_ID,
        CP.ITEM_ID,
        CP.VARIETY_ID
    FROM WORK_LOG WL
    JOIN CROP_PLAN CP ON WL.PLAN_ID = CP.PLAN_ID
    WHERE WL.WORK_DATE = ?
    ORDER BY WL.LOG_ID
";

$stmt = $dbh->prepare($sql);
$stmt->execute([$date]);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ------------------------------------
   2. 明細取得関数（施肥・農薬・除草）
------------------------------------ */
function getFertilizer($dbh, $logId) {
    $sql = "
        SELECT F.FERTILIZER_NAME AS NAME,
               LF.AMOUNT,
               LF.UNIT
        FROM WORK_LOG_FERTILIZER LF
        JOIN FERTILIZER F ON LF.FERTILIZER_ID = F.FERTILIZER_ID
        WHERE LF.LOG_ID = ?
    ";
    $stmt = $dbh->prepare($sql);
    $stmt->execute([$logId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getPesticide($dbh, $logId) {
    $sql = "
        SELECT 
            P.PESTICIDE_NAME AS NAME,
            LP.SPRAY_AMOUNT,
            LP.USED_AMOUNT,
            LP.UNIT
        FROM WORK_LOG_PESTICIDE LP
        JOIN PESTICIDE P ON LP.PESTICIDE_ID = P.PESTICIDE_ID
        WHERE LP.LOG_ID = ?
    ";
    $stmt = $dbh->prepare($sql);
    $stmt->execute([$logId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getWeed($dbh, $logId) {
    $sql = "
        SELECT W.WEED_NAME AS NAME,
               LW.DILUTION,
               LW.SPRAY_AMOUNT,
               LW.USED_AMOUNT,
               LW.UNIT
        FROM WORK_LOG_WEED LW
        JOIN WEED_KILLER W ON LW.WEED_ID = W.WEED_ID
        WHERE LW.LOG_ID = ?
    ";
    $stmt = $dbh->prepare($sql);
    $stmt->execute([$logId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ------------------------------------
   3. 明細を付与して返却データを完成させる
------------------------------------ */
$result = [];

foreach ($logs as $row) {
    $logId = $row["LOG_ID"];

    $row["WORK_NAME"]   = getWorkName($row);
    $row["FERTILIZER"]  = getFertilizer($dbh, $logId);
    $row["PESTICIDE"]   = getPesticide($dbh, $logId);
    $row["WEED"]        = getWeed($dbh, $logId);

    $result[] = $row;
}

/* ------------------------------------
   4. JSON 返却
------------------------------------ */
echo json_encode($result);
