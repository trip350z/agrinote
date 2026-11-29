<?php
require_once __DIR__.'/includes/session.php';
require_once __DIR__ . '/../config/db.php';
$dbh = getDB();

// ★ ログインチェック
if (empty($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// 今日
$today = new DateTime('now', new DateTimeZone('Asia/Tokyo'));
$todayStr = $today->format("Y年m月d日");

// 表示月（不正な指定は今月に戻す）
$monthParam = $_GET['month'] ?? $today->format('Y-m');
if (!is_string($monthParam) || !preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/', $monthParam) || (int)substr($monthParam, 0, 4) < 1900 || (int)substr($monthParam, 0, 4) > 9998) {
    $monthParam = $today->format('Y-m');
}
$monthStart = new DateTime($monthParam . '-01');
$nextMonth = (clone $monthStart)->modify('+1 month');
$previousMonth = (clone $monthStart)->modify('-1 month');
$calendarStart = clone $monthStart;
$calendarStart->modify('-' . $monthStart->format('w') . ' days');
$calendarEnd = (clone $nextMonth)->modify('-1 day');
$calendarEnd->modify('+' . (6 - (int)$calendarEnd->format('w')) . ' days');
$calendarDates = [];
for ($d = clone $calendarStart; $d <= $calendarEnd; $d->modify('+1 day')) {
    $calendarDates[] = clone $d;
}

$homeView = $_GET['view'] ?? 'all';
if (!in_array($homeView, ['all','schedule','log'], true)) $homeView = 'all';
$scheduleStatus = $_GET['schedule_status'] ?? 'active';
if (!in_array($scheduleStatus, ['active','planned','done'], true)) $scheduleStatus = 'active';
$showSchedules = $homeView !== 'log';
$showLogs = $homeView !== 'schedule';
function homeMonthUrl(string $month): string {
    global $homeView, $scheduleStatus;
    return 'index.php?' . http_build_query(['month'=>$month,'view'=>$homeView,'schedule_status'=>$scheduleStatus]);
}
// --------------------------------------------
// ★ 作業項目名（フラグ）を生成する関数
// --------------------------------------------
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

// --------------------------------------------
// 表示月のログを一括取得
// --------------------------------------------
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
            WL.MEMO,
            WL.WEATHER,
            WL.TEMP,
            CP.PLAN_NAME
        FROM WORK_LOG WL
        JOIN CROP_PLAN CP ON WL.PLAN_ID = CP.PLAN_ID
        WHERE WL.WORK_DATE >= ? AND WL.WORK_DATE < ?
        ORDER BY WL.WORK_DATE, WL.LOG_ID
    ";

$stmt = $dbh->prepare($sql);
$stmt->execute([$monthStart->format('Y-m-d'), $nextMonth->format('Y-m-d')]);
$monthLogs = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($monthLogs as &$row) {
    $row['WORK_NAME'] = getWorkName($row);
}
unset($row);
// 過去月を表示中も「今日」の件数は今日の記録を表示する。
$todayStmt = $dbh->prepare('SELECT COUNT(*) FROM WORK_LOG WL JOIN CROP_PLAN CP ON WL.PLAN_ID = CP.PLAN_ID WHERE WL.WORK_DATE = ?');
$todayStmt->execute([$today->format('Y-m-d')]);
$todayCount = (int)$todayStmt->fetchColumn();

// ★ 日付ごとにまとめる
$logsByDate = [];
foreach ($monthLogs as $log) {
    $logsByDate[$log["WORK_DATE"]][] = $log;
}
// 作業予定は日報の実績と別に取得する。
require_once __DIR__ . '/../includes/work_schedules.php';
$scheduledByDate = [];
$monthSchedules = scheduleList($dbh, $monthStart->format('Y-m-d'), (clone $nextMonth)->modify('-1 day')->format('Y-m-d'), null, $scheduleStatus);
foreach ($monthSchedules as $event) {
    $first = max($event['start_date'], $monthStart->format('Y-m-d'));
    $last = min($event['end_date'], (clone $nextMonth)->modify('-1 day')->format('Y-m-d'));
    for ($day = new DateTime($first); $day->format('Y-m-d') <= $last; $day->modify('+1 day')) $scheduledByDate[$day->format('Y-m-d')][] = $event;
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#287257">
<title>AgriNote - 作業日誌</title>

<link rel="icon" href="favicon.ico" type="image/x-icon">
<link rel="manifest" href="manifest.json">
<link rel="apple-touch-icon" href="icons/apple-touch-icon.png">

<script>
if ("serviceWorker" in navigator) {
    navigator.serviceWorker.register("service-worker.js")
        .catch(err => console.log("SW registration failed:", err));
}
</script>

<link rel="stylesheet" href="css/menu.css">
<link rel="stylesheet" href="css/style.css">
<script src="js/menu.js"></script>

<link rel="stylesheet" href="css/modern.css?v=3"><link rel="stylesheet" href="css/work-schedule.css"><link rel="stylesheet" href="css/home-calendar.css"><script src="js/home-calendar.js" defer></script>
</head>
<body class="menu-toggle">

<!-- ★ ヘッダー -->
<div class="header">
  <div class="header-left">
    <span class="header-title">作業日誌</span>
  </div>

  <div class="header-date"><?= $todayStr ?></div>

  <div class="header-user">
    ログイン中：<?= htmlspecialchars($_SESSION["display_name"] ?? "") ?>
  </div>
</div>

<div class="main">

  <!-- ★ 左ペイン -->
  <?php require __DIR__ . '/includes/navigation.php'; ?>


  <!-- ★ 中央ペイン -->
  <div class="center-pane">

    <div class="page-heading">
      <div><div class="eyebrow">FARM WORKSPACE</div><h1>畑のいまを、ひと目で。</h1><p>日々の作業を記録して、次の実りにつなげましょう。</p></div>
      <a class="btn-primary" href="work_log.php">＋ 作業を記録する</a>
    </div>
    <?php if(!empty($_SESSION['auth_notice'])): ?><p role="status"><?= htmlspecialchars($_SESSION['auth_notice'],ENT_QUOTES,'UTF-8') ?></p><?php unset($_SESSION['auth_notice']); endif; ?>
    <div class="stats-grid home-stats">
      <div class="stat-card"><div class="stat-label">表示月の作業記録</div><div class="stat-value"><?= count($monthLogs) ?><small>件</small></div><div class="stat-foot"><?= $monthStart->format('Y年n月') ?> の記録</div></div>
      <div class="stat-card"><div class="stat-label">今日の作業記録</div><div class="stat-value"><?= $todayCount ?><small>件</small></div><div class="stat-foot"><?= $today->format('m月d日') ?> の記録</div></div>
      <div class="stat-card"><div class="stat-label">表示月に作業した作付け</div><div class="stat-value"><?= count(array_unique(array_column($monthLogs, 'PLAN_ID'))) ?><small>件</small></div><div class="stat-foot">作業記録のある作付け計画</div></div>
      <div class="stat-card"><div class="stat-label">表示月の作業予定</div><div class="stat-value"><?= count($monthSchedules) ?><small>工程</small></div><div class="stat-foot">期間が表示月に重なる予定</div></div>
    </div>

    <div class="modern-card">
      <div class="section-heading">
        <div><h2><?= $monthStart->format('Y年n月') ?> の予定・実績</h2><p class="section-hint">日付を選ぶと、その日の予定と実績を確認できます</p></div>
        <nav class="month-navigation" aria-label="表示月の切り替え">
          <a class="btn-secondary" href="<?= htmlspecialchars(homeMonthUrl($previousMonth->format('Y-m')), ENT_QUOTES, 'UTF-8') ?>" aria-label="前月を表示">‹ 前月</a>
          <a class="btn-secondary" href="<?= htmlspecialchars(homeMonthUrl($today->format('Y-m')), ENT_QUOTES, 'UTF-8') ?>">今月</a>
          <a class="btn-secondary" href="<?= htmlspecialchars(homeMonthUrl($nextMonth->format('Y-m')), ENT_QUOTES, 'UTF-8') ?>" aria-label="翌月を表示">翌月 ›</a>
        </nav>
      </div>
      <form class="home-calendar-filters" method="get"><input type="hidden" name="month" value="<?= $monthParam ?>"><label>表示<select name="view" id="home-calendar-view"><?php foreach(['all'=>'予定と実績','schedule'=>'予定のみ','log'=>'実績のみ'] as $value=>$label): ?><option value="<?= $value ?>" <?= $homeView===$value?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></label><label>予定の状態<select name="schedule_status" id="home-calendar-status"><?php foreach(['active'=>'予定・完了','planned'=>'未完了のみ','done'=>'完了のみ'] as $value=>$label): ?><option value="<?= $value ?>" <?= $scheduleStatus===$value?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></label><button class="btn-secondary" type="submit">表示する</button><a class="btn-secondary" href="work_schedule.php?month=<?= $monthParam ?>">予定の編集・取り込み</a></form>
      <div class="home-calendar-scroll"><table class="monthly-calendar calendar-table" aria-label="月間作業カレンダー">
        <thead><tr>
          <?php foreach (['日','月','火','水','木','金','土'] as $weekday): ?>
            <th scope="col"><?= $weekday ?></th>
          <?php endforeach; ?>
        </tr></thead>
        <tbody>
        <?php foreach (array_chunk($calendarDates, 7) as $week): ?>
          <tr>
          <?php foreach ($week as $d): ?>
            <?php $dateStr = $d->format('Y-m-d'); $inMonth = $d->format('Y-m') === $monthParam; ?>
            <?php if ($inMonth): ?>
            <td class="log-cell <?= $dateStr === $today->format('Y-m-d') ? 'is-today' : '' ?>" aria-label="<?= $d->format('n月j日') ?> の作業詳細" onclick="openDetailModal('<?= $dateStr ?>')">
              <button class="calendar-day home-calendar-day" type="button" onclick="event.stopPropagation();openDetailModal('<?= $dateStr ?>')" aria-label="<?= $d->format('n月j日') ?>の予定と実績"><?= $d->format('j') ?></button>
              <?php $dayLogs = $showLogs ? ($logsByDate[$dateStr] ?? []) : []; ?>
              <?php foreach (array_slice($dayLogs, 0, 1) as $log): ?>
                <div class="report-item"><span class="home-log-label">実績</span> <b><?= htmlspecialchars($log['PLAN_NAME'] ?? '') ?></b><br><?= htmlspecialchars($log['WORK_NAME']) ?></div>
              <?php endforeach; ?>
              <?php if (count($dayLogs) > 1): ?>
                <span class="more-reports">他 <?= count($dayLogs) - 1 ?>件</span>
              <?php endif; ?>
              <?php $daySchedules = $showSchedules ? ($scheduledByDate[$dateStr] ?? []) : []; ?>
              <?php foreach (array_slice($daySchedules, 0, 2) as $event): ?>
              <button type="button" class="schedule-home-event <?= $event['task_status']==='done'?'is-done':'' ?>" onclick="event.stopPropagation();openDetailModal('<?= $dateStr ?>')"><span class="schedule-home-label"><?= $event['task_status']==='done'?'完了':'予定' ?></span> <?= htmlspecialchars($event['title'], ENT_QUOTES, 'UTF-8') ?><small><?= htmlspecialchars($event['plan_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></small></button>
              <?php endforeach; ?>
              <?php if(count($daySchedules)>2): ?><button type="button" class="schedule-home-event" onclick="event.stopPropagation();openDetailModal('<?= $dateStr ?>')">他 <?= count($daySchedules)-2 ?>件の予定</button><?php endif; ?>
              <?php if (!$dayLogs && !$daySchedules): ?><span class="empty-day"><?= $homeView==='schedule'?'予定なし':($homeView==='log'?'実績なし':'予定・実績なし') ?></span><?php endif; ?>
            </td>
            <?php else: ?>
            <td class="outside-month"><span class="calendar-day"><?= $d->format('n/j') ?></span></td>
            <?php endif; ?>
          <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <div class="calendar-key">実績（緑）・予定（黄） ／ <a href="work_schedule.php">作業予定カレンダーを開く</a> <span style="float:right">日曜はじまり</span></div>
    </div>

    <div class="dashboard-bottom" style="grid-template-columns: minmax(0, 1fr)">
      <section class="modern-card"><h2>次の作業をはじめる</h2><div class="quick-links"><a class="quick-link" href="work_log.php"><span>作業を記録する<small>播種・施肥・収穫など、日々の作業を残す</small></span><span aria-hidden="true">↗</span></a><a class="quick-link" href="crop_plan.php"><span>作付けを管理する<small>圃場ごとの品目・品種・栽培状況を確認</small></span><span aria-hidden="true">↗</span></a></div></section>
    </div>

  </div>

</div>

<!-- ★ 詳細表示モーダル -->
<div id="detail-modal-overlay" class="modal-overlay">
  <div class="modal">
    <h2 id="home-calendar-detail-title">予定・実績の詳細</h2>

    <div id="detail-modal-content"></div>

    <button class="btn-secondary" onclick="closeDetailModal()">閉じる</button>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>



</body>
</html>
