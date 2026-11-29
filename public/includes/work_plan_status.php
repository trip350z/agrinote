<?php
// 日報・明細の保存と同じトランザクション内で呼び出す。
function applyWorkPlanStatus(PDO $dbh, $planId, array $work) {
    $mapping = ['work_seed'=>1, 'work_plant'=>2, 'work_fertilizer'=>3,
        'work_pesticide'=>3, 'work_weed'=>3, 'work_manage'=>3,
        'work_harvest'=>4, 'work_ship'=>4];
    $status = 0;
    foreach ($mapping as $field=>$value) {
        if (isset($work[$field])) $status = max($status, $value);
    }
    // 作業区分を指定しない場合は現在の状態を維持する。
    if ($status === 0) return;
    $stmt = $dbh->prepare('UPDATE CROP_PLAN SET STATUS = ? WHERE PLAN_ID = ?');
    $stmt->execute([$status, $planId]);
}
