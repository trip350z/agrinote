<?php
if (!isset($printMode) || !$printMode) { http_response_code(404); exit; }
$selectedPlanLabel = 'すべて';
$pdfPlanName = '全作付け';
foreach ($plans as $p) if ((string)$p['PLAN_ID'] === $plan) $pdfPlanName = $p['PLAN_NAME'] ?: '作付け' . $p['PLAN_ID'];
if ($plan === '' && $rows) {
    $uniquePlans = array_unique(array_column($rows, 'PLAN_ID'));
    if (count($uniquePlans) === 1) $pdfPlanName = $rows[0]['PLAN_NAME'] ?: '作付け' . $rows[0]['PLAN_ID'];
}
$pdfDate = (new DateTime('now', new DateTimeZone('Asia/Tokyo')))->format('Ymd');
foreach ($plans as $p) if ((string)$p['PLAN_ID'] === $plan) $selectedPlanLabel = $p['YEA'] . '年度 / ' . $p['PLAN_NAME'];
$weeks = []; $logsByDay = [];
if (!$errors) {
    foreach ($rows as $row) $logsByDay[$row['WORK_DATE']][] = $row;
    $today = (new DateTime('now', new DateTimeZone('Asia/Tokyo')))->format('Y-m-d');
    $rangeStart = $from ?: ($rows ? $rows[0]['WORK_DATE'] : ($to ?: $today));
    $rangeEnd = $to ?: ($rows ? $rows[count($rows)-1]['WORK_DATE'] : $rangeStart);
    if ($rangeEnd < $rangeStart) $rangeEnd = $rangeStart;
    $start = new DateTime($rangeStart); $start->modify('-' . $start->format('w') . ' days');
    $end = new DateTime($rangeEnd); $end->modify('+' . (6 - (int)$end->format('w')) . ' days');
    for ($cursor = clone $start; $cursor <= $end; $cursor->modify('+7 days')) $weeks[] = clone $cursor;
}
?>
<!DOCTYPE html><html lang="ja"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>週間作業日報 - AgriNote</title><link rel="stylesheet" href="css/work-print.css?v=8"><script src="js/work-print.js?v=4" defer></script><script src="js/vendor/html2pdf.bundle.min.js" defer></script><script src="js/work-pdf.js?v=6" defer></script></head><body data-pdf-name="<?= esc($pdfPlanName) ?>" data-pdf-date="<?= $pdfDate ?>">
<div class="print-toolbar"><span>A4縦 / 1週間は基本2ページ / 日報のない日は空欄</span><?php if (!$errors): ?><button type="button" data-download-pdf>PDFをダウンロード</button><button onclick="window.print()">印刷</button><span id="pdf-status" role="status" aria-live="polite"></span><?php endif; ?><a href="<?= esc('work_search.php' . pageUrl($filters,$page)) ?>">検索結果へ戻る</a><small>本文は10.5pt固定。記録が多い場合は続きのページを追加します。</small></div>
<?php foreach ($errors as $error): ?><p role="alert"><?= esc($error) ?></p><?php endforeach; ?>
<?php foreach ($weeks as $weekIndex=>$week): ?>
<section class="week-sheet"><header class="print-heading"><h1><?= $week->format('Y年') ?></h1><div class="print-heading-info"><div class="print-plan-name">作付け：<?= esc($selectedPlanLabel) ?></div><p>作業：<?= esc($workNames[$work] ?? 'すべて') ?><?php if ($keyword !== ''): ?> / キーワード：<?= esc($keyword) ?><?php endif; ?></p></div></header>
<div class="week-days">
<?php for ($i=0;$i<7;$i++): $date=(clone $week)->modify('+' . $i . ' days'); $dayLogs=$logsByDay[$date->format('Y-m-d')] ?? []; ?>
<?php
$weatherValues = []; $tempValues = []; $dayFlags = [];
foreach ($dayLogs as $entry) {
    if ($entry['WEATHER'] !== null && $entry['WEATHER'] !== '') $weatherValues[] = $entry['WEATHER'];
    if ($entry['TEMP'] !== null) $tempValues[] = $entry['TEMP'] . ' ℃';
    foreach ($workColumns as $column) if ((int)($entry[$column] ?? 0) === 1) $dayFlags[$column] = true;
}
?>
<article class="journal-day">
<header class="day-header"><strong><?= $date->format('n月j日') ?>（<?= ['日','月','火','水','木','金','土'][$i] ?>）</strong><div><span>天候</span><b><?= esc(implode(' / ', array_unique($weatherValues))) ?></b></div><div><span>気温</span><b><?= esc(implode(' / ', array_unique($tempValues))) ?></b></div></header>
<div class="work-caption">作業記録（該当作業にチェック）</div>
<div class="work-checks"><?php foreach ($workColumns as $id=>$column): ?><div><span><?= esc($workNames[$id]) ?></span><b class="check-box"><?= !empty($dayFlags[$column]) ? '■' : '' ?></b></div><?php endforeach; ?></div>
<div class="day-viewport"><div class="day-content">
<?php foreach ($dayLogs as $r): ?>
<div class="day-record"><div class="field-line">圃場：<?= esc($r['FIELD_NAME']) ?> / 品目：<?= esc($r['ITEM_NAME']) ?> / 品種：<?= esc($r['VARIETY_NAME']) ?></div>
<?php if (count($dayLogs) > 1): ?><div class="record-heading"><?= esc($r['PLAN_NAME'] ?? '') ?> / <?= esc(workLabel($r, $workColumns, $workNames)) ?></div><?php endif; ?>
<section class="memo-section"><h2>作業内容</h2><p class="memo"><?= esc($r['MEMO'] ?? '') ?></p></section>
<?php $hasMaterials = !empty($materials['fertilizers'][$r['LOG_ID']]) || !empty($materials['pesticides'][$r['LOG_ID']]) || !empty($materials['weeds'][$r['LOG_ID']]); if ($hasMaterials): ?>
<section class="material-section"><h2>使用資材（肥料・農薬・除草剤）</h2>
<?php foreach (['fertilizers'=>'肥料','pesticides'=>'農薬','weeds'=>'除草剤'] as $kind=>$title): ?>
<?php foreach ($materials[$kind][$r['LOG_ID']] ?? [] as $detail): ?><p class="material-line"><?= $title ?>：<?= esc($detail['MATERIAL_NAME'] ?? '') ?> / <?php if ($kind==='fertilizers'): ?>使用量 <?= esc($detail['AMOUNT'] ?? '') ?> <?= esc($detail['UNIT']) ?><?php else: ?>希釈 <?= esc($detail['DILUTION'] ?? '') ?>倍 / 散布量 <?= esc($detail['SPRAY_AMOUNT'] ?? '') ?> L / 使用量 <?= esc($detail['USED_AMOUNT'] ?? '') ?> <?= esc($detail['UNIT']) ?><?php endif; ?></p><?php endforeach; ?>
<?php endforeach; ?></section><?php endif; ?></div><?php endforeach; ?>
</div></div></article><?php endfor; ?>
</div></section><?php endforeach; ?></body></html>
