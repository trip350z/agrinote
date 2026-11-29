<?php
require_once __DIR__.'/includes/session.php';
if (empty($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/../config/db.php';
$dbh = getDB();
$dbh->beginTransaction();
try {

$log_id = $_POST["log_id"];
$plan_id = $_POST["plan_id"];
$weather = $_POST["weather"];
$temp = ($_POST["temp"] ?? "") === "" ? null : $_POST["temp"];
$memo    = $_POST["memo"];

$work_seed       = isset($_POST["work_seed"]) ? 1 : 0;
$work_plant      = isset($_POST["work_plant"]) ? 1 : 0;
$work_fertilizer = isset($_POST["work_fertilizer"]) ? 1 : 0;
$work_pesticide  = isset($_POST["work_pesticide"]) ? 1 : 0;
$work_manage     = isset($_POST["work_manage"]) ? 1 : 0;
$work_harvest    = isset($_POST["work_harvest"]) ? 1 : 0;
$work_ship       = isset($_POST["work_ship"]) ? 1 : 0;
$work_weed       = isset($_POST["work_weed"]) ? 1 : 0;

// -----------------------------
// 1. 本体更新
// -----------------------------
$sql = "
    UPDATE WORK_LOG SET
        PLAN_ID = ?,
        WEATHER = ?,
        TEMP = ?,
        MEMO = ?,
        WORK_SEED = ?,
        WORK_PLANT = ?,
        WORK_FERTILIZER = ?,
        WORK_PESTICIDE = ?,
        WORK_MANAGE = ?,
        WORK_HARVEST = ?,
        WORK_SHIP = ?,
        WORK_WEED = ?
    WHERE LOG_ID = ?
";

$stmt = $dbh->prepare($sql);
$stmt->execute([
    $plan_id, $weather, $temp, $memo,
    $work_seed, $work_plant, $work_fertilizer, $work_pesticide,
    $work_manage, $work_harvest, $work_ship, $work_weed,
    $log_id
]);

require_once __DIR__ . '/includes/work_plan_status.php';
applyWorkPlanStatus($dbh, $plan_id, $_POST);

// -----------------------------
// 2. 明細削除 → 再登録
// -----------------------------
$dbh->prepare("DELETE FROM WORK_LOG_FERTILIZER WHERE LOG_ID = ?")->execute([$log_id]);
$dbh->prepare("DELETE FROM WORK_LOG_PESTICIDE WHERE LOG_ID = ?")->execute([$log_id]);
$dbh->prepare("DELETE FROM WORK_LOG_WEED WHERE LOG_ID = ?")->execute([$log_id]);

// -----------------------------
// 3. 施肥明細再登録
// -----------------------------
if (!empty($_POST["fertilizer_id"])) {

    foreach ($_POST["fertilizer_id"] as $idx => $fid) {

        $amount = $_POST["fertilizer_amount"][$idx];
        $unit   = $_POST["fertilizer_unit"][$idx];

        $use_id = $dbh->query("SELECT COALESCE(MAX(USE_ID),0)+1 FROM WORK_LOG_FERTILIZER")->fetchColumn();

        $sql = "
            INSERT INTO WORK_LOG_FERTILIZER (
                USE_ID, LOG_ID, FERTILIZER_ID, AMOUNT, UNIT
            ) VALUES (?, ?, ?, ?, ?)
        ";

        $stmt = $dbh->prepare($sql);
        $stmt->execute([
            $use_id,
            $log_id,
            $fid,
            $amount,
            $unit
        ]);
    }
}

// -----------------------------
// 4. 農薬明細再登録
// -----------------------------
if (!empty($_POST["pesticide_id"])) {

    foreach ($_POST["pesticide_id"] as $idx => $pid) {

        $dilution     = $_POST["pesticide_dilution"][$idx];
        $spray_amount = $_POST["pesticide_spray"][$idx];
        $unit         = $_POST["pesticide_unit"][$idx];

        $used_amount = ($spray_amount * 1000) / $dilution;

        $use_id = $dbh->query("SELECT COALESCE(MAX(USE_ID),0)+1 FROM WORK_LOG_PESTICIDE")->fetchColumn();

        $sql = "
            INSERT INTO WORK_LOG_PESTICIDE (
                USE_ID, LOG_ID, PESTICIDE_ID,
                DILUTION, SPRAY_AMOUNT, USED_AMOUNT, UNIT
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
        ";

        $stmt = $dbh->prepare($sql);
        $stmt->execute([
            $use_id,
            $log_id,
            $pid,
            $dilution,
            $spray_amount,
            $used_amount,
            $unit
        ]);
    }
}

// 除草剤明細の保存
if (!empty($_POST["weed_id"])) {

    foreach ($_POST["weed_id"] as $idx => $pid) {

        $dilution     = $_POST["weed_dilution"][$idx];
        $spray_amount = $_POST["weed_spray"][$idx];
        $unit         = $_POST["weed_unit"][$idx];

        $used_amount = ($spray_amount * 1000) / $dilution;

        $use_id = $dbh->query("SELECT COALESCE(MAX(USE_ID),0)+1 FROM WORK_LOG_WEED")->fetchColumn();

        $sql = "
            INSERT INTO WORK_LOG_WEED (
                USE_ID, LOG_ID, WEED_ID,
                DILUTION, SPRAY_AMOUNT, USED_AMOUNT, UNIT
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
        ";

        $stmt = $dbh->prepare($sql);
        $stmt->execute([
            $use_id,
            $log_id,
            $pid,
            $dilution,
            $spray_amount,
            $used_amount,
            $unit
        ]);
    }
}

$dbh->commit();
} catch (Throwable $error) {
    if ($dbh->inTransaction()) $dbh->rollBack();
    http_response_code(500);
    error_log($error->getMessage());
    exit('作業日報を保存できませんでした。入力内容を確認して再度お試しください。');
}
header("Location: work_log.php");
exit;
