<?php
require_once __DIR__.'/includes/session.php';
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }
require_once __DIR__ . '/../config/db.php';
$dbh = getDB();
function esc($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function param($key, $default = '') { return isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : $default; }
$printMode = param('print') === '1';
$from = param('from'); $to = param('to'); $plan = param('plan'); $work = param('work'); $keyword = param('keyword');
$workColumns = [1=>'WORK_SEED',2=>'WORK_PLANT',3=>'WORK_FERTILIZER',4=>'WORK_PESTICIDE',5=>'WORK_WEED',6=>'WORK_MANAGE',7=>'WORK_HARVEST',8=>'WORK_SHIP'];
$workNames = [1=>'播種',2=>'定植',3=>'施肥',4=>'農薬散布',5=>'除草',6=>'管理作業',7=>'収穫',8=>'出荷調整'];
foreach ($dbh->query('SELECT WORK_ID, WORK_NAME FROM WORK_MASTER')->fetchAll(PDO::FETCH_ASSOC) as $master) {
    if (isset($workColumns[(int)$master['WORK_ID']])) $workNames[(int)$master['WORK_ID']] = $master['WORK_NAME'];
}
function workLabel($row, $columns, $names) {
    $labels = [];
    foreach ($columns as $id => $column) if ((int)($row[$column] ?? 0) === 1) $labels[] = $names[$id];
    return implode('・', $labels);
}
$plans = $dbh->query('SELECT PLAN_ID, YEA, PLAN_NAME FROM CROP_PLAN ORDER BY YEA DESC, PLAN_ID DESC')->fetchAll(PDO::FETCH_ASSOC);
$errors = []; $where = []; $bindings = [];
foreach (['from'=>$from, 'to'=>$to] as $key=>$value) {
    if ($value === '') continue;
    $parsed = DateTime::createFromFormat('!Y-m-d', $value);
    if (!$parsed || $parsed->format('Y-m-d') !== $value) { $errors[] = '日付を正しく指定してください。'; continue; }
    $where[] = 'L.WORK_DATE ' . ($key === 'from' ? '>=' : '<=') . ' ?'; $bindings[] = $value;
}
if ($from !== '' && $to !== '' && $from > $to) $errors[] = '開始日は終了日以前にしてください。';
if ($plan !== '') {
    if (!ctype_digit($plan) || (int)$plan < 1) $errors[] = '作付けを正しく選択してください。';
    else { $where[] = 'L.PLAN_ID = ?'; $bindings[] = (int)$plan; }
}
if ($work !== '') {
    if (!isset($workColumns[$work])) $errors[] = '作業区分を正しく選択してください。';
    else $where[] = 'L.' . $workColumns[$work] . ' = 1';
}
if ($keyword !== '') {
    $where[] = '(L.MEMO CONTAINING ? OR P.PLAN_NAME CONTAINING ? OR F.FIELD_NAME CONTAINING ? OR I.ITEM_NAME CONTAINING ? OR V.VARIETY_NAME CONTAINING ?)';
    for ($i=0; $i<5; $i++) $bindings[] = $keyword;
}
$joins = ' FROM WORK_LOG L LEFT JOIN CROP_PLAN P ON L.PLAN_ID = P.PLAN_ID
    LEFT JOIN FIELD F ON P.FIELD_ID = F.FIELD_ID
    LEFT JOIN ITEM I ON P.ITEM_ID = I.ITEM_ID
    LEFT JOIN VARIETY V ON P.ITEM_ID = V.ITEM_ID AND P.VARIETY_ID = V.VARIETY_ID';
$condition = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$page = max(1, min(1000000, (int)param('page', '1'))); $total = 0; $pages = 1; $rows = [];
if (!$errors) {
    $stmt = $dbh->prepare('SELECT COUNT(*)' . $joins . $condition); $stmt->execute($bindings); $total = (int)$stmt->fetchColumn();
    $pages = max(1, (int)ceil($total / 30)); $page = min($page, $pages); $offset = ($page - 1) * 30;
    $limit = $printMode ? '' : 'FIRST 30 SKIP ' . $offset . ' ';
    $stmt = $dbh->prepare('SELECT ' . $limit . 'L.*, P.YEA, P.PLAN_NAME, F.FIELD_NAME, I.ITEM_NAME, V.VARIETY_NAME' . $joins . $condition . ' ORDER BY L.WORK_DATE ASC, L.LOG_ID ASC');
    $stmt->execute($bindings); $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
// 表示対象の明細を種類ごとに取得。印刷の全件取得でもパラメータ数を抑える。
$materials = ['fertilizers'=>[], 'pesticides'=>[], 'weeds'=>[]];
if ($rows) {
    $ids = array_column($rows, 'LOG_ID');

    $queries = [
        'fertilizers' => 'SELECT D.*, M.FERTILIZER_NAME AS MATERIAL_NAME FROM WORK_LOG_FERTILIZER D LEFT JOIN FERTILIZER M ON D.FERTILIZER_ID = M.FERTILIZER_ID',
        'pesticides' => 'SELECT D.*, M.PESTICIDE_NAME AS MATERIAL_NAME FROM WORK_LOG_PESTICIDE D LEFT JOIN PESTICIDE M ON D.PESTICIDE_ID = M.PESTICIDE_ID',
        'weeds' => 'SELECT D.*, M.WEED_NAME AS MATERIAL_NAME FROM WORK_LOG_WEED D LEFT JOIN WEED_KILLER M ON D.WEED_ID = M.WEED_ID',
    ];
    foreach (array_chunk($ids, 200) as $batchIds) {
    $placeholders = implode(',', array_fill(0, count($batchIds), '?'));
    foreach ($queries as $kind => $query) {
        $stmt = $dbh->prepare($query . ' WHERE D.LOG_ID IN (' . $placeholders . ') ORDER BY D.LOG_ID, D.USE_ID');
        $stmt->execute($batchIds);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $detail) $materials[$kind][$detail['LOG_ID']][] = $detail;
    }
    }
}
$filters = ['from'=>$from,'to'=>$to,'plan'=>$plan,'work'=>$work,'keyword'=>$keyword];
function pageUrl($filters, $page) { return '?' . http_build_query(array_merge($filters, ['page'=>$page])); }
if ($printMode) { require __DIR__ . '/includes/work_search_print.php'; exit; }
?>
<!DOCTYPE html>
<html lang="ja"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>作業日報検索 - AgriNote</title><link rel="icon" href="favicon.ico">
<link rel="stylesheet" href="css/menu.css"><link rel="stylesheet" href="css/style.css"><link rel="stylesheet" href="css/modern.css?v=3">
<script src="js/menu.js" defer></script><script src="js/search-pdf-download.js" defer></script>
<style>
.search-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px 24px}.search-fields label{display:grid;gap:6px;font-size:12px}.search-fields input,.search-fields select{width:100%}.search-keyword{grid-column:1/-1}.search-actions{display:flex;gap:10px;margin-top:20px}.search-results td{vertical-align:top}.search-summary{max-width:260px;white-space:pre-wrap;overflow-wrap:anywhere}.search-pagination{display:flex;align-items:center;justify-content:center;gap:16px;flex-wrap:wrap}.search-errors{color:#ad4435}.search-details{white-space:pre-wrap;overflow-wrap:anywhere}.search-details section{border-top:1px solid var(--line);padding-top:12px;margin-top:16px}.search-details p{margin:7px 0}@media(max-width:768px){.search-fields{grid-template-columns:1fr}}
.search-card-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));gap:12px;align-items:start}
.search-log-card{border:1px solid var(--line);border-radius:9px;padding:14px;min-width:0;background:#fff;overflow-wrap:anywhere}
.search-card-header{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;color:var(--muted);font-size:11px}.search-card-header time{font-size:13px;font-weight:600;color:var(--green)}
.search-log-card h3{font-size:15px;margin:8px 0 4px}.search-card-place{color:var(--muted);font-size:11px;margin:0 0 8px}
.search-work-tags{display:flex;flex-wrap:wrap;gap:4px}.search-work-tags span{background:#eaf2e9;color:var(--green);padding:2px 7px;border-radius:4px;font-size:11px}
.search-weather{display:flex;flex-wrap:wrap;gap:8px 16px;background:var(--surface);border-radius:6px;padding:7px 10px;margin:9px 0}.search-weather>div{display:flex;align-items:baseline;gap:6px}.search-weather dt{color:var(--muted);font-size:11px}.search-weather dd{margin:0;font-size:12px}
.search-card-section{border-top:1px solid var(--line);padding-top:7px;margin-top:8px}.search-card-section h4{margin:0 0 4px;font-size:12px;color:var(--dark)}.search-memo{white-space:pre-wrap;font-size:12px;margin:0;line-height:1.6}
.search-materials{list-style:none;padding:0;margin:0;display:grid;gap:6px}.search-materials li{display:grid;gap:1px;font-size:12px}.search-materials strong{font-weight:600}.search-materials span{color:#68776d}.search-no-record{font-size:11px;color:var(--muted);margin:0}
@media(max-width:768px){.search-card-grid{grid-template-columns:1fr}.search-log-card{padding:12px}}
</style></head>
<body class="menu-fixed"><header class="header"><span class="header-title">作業日報検索</span><span class="header-user"><?= esc($_SESSION['display_name'] ?? '') ?></span></header>
<div class="main"><?php require __DIR__ . '/includes/navigation.php'; ?><main class="center-pane">
<div class="page-heading"><div><div class="eyebrow">WORK JOURNAL SEARCH</div><h1>作業日報を探す</h1><p>過去の作業や資材の使用記録を確認できます。</p></div></div>
<section class="modern-card"><h2>検索条件</h2><form method="get" action="work_search.php">
<div class="search-fields">
<label>開始日<input type="date" name="from" value="<?= esc($from) ?>"></label><label>終了日<input type="date" name="to" value="<?= esc($to) ?>"></label>
<label>作付け<select name="plan"><option value="">すべて（終了済みを含む）</option><?php foreach ($plans as $p): ?><option value="<?= (int)$p['PLAN_ID'] ?>" <?= $plan === (string)$p['PLAN_ID'] ? 'selected' : '' ?>><?= esc($p['YEA']) ?>年度 / <?= (int)$p['PLAN_ID'] ?> : <?= esc($p['PLAN_NAME']) ?></option><?php endforeach; ?></select></label>
<label>作業区分<select name="work"><option value="">すべて</option><?php foreach ($workNames as $id=>$name): ?><option value="<?= $id ?>" <?= $work === (string)$id ? 'selected' : '' ?>><?= esc($name) ?></option><?php endforeach; ?></select></label>
<label class="search-keyword">キーワード<input type="search" name="keyword" value="<?= esc($keyword) ?>" placeholder="作付け名・圃場・品目・品種・作業内容"></label>
</div><div class="search-actions"><button class="btn-primary" type="submit">検索する</button><a class="btn-secondary" href="work_search.php">条件をクリア</a></div></form></section>
<section class="modern-card"><div class="section-heading"><h2>検索結果</h2><?php if (!$errors): ?><button type="button" class="btn-secondary" data-search-pdf="?<?= esc(http_build_query(array_merge($filters, ['print'=>'1']))) ?>">PDFをダウンロード（全<?= $total ?>件）</button><span id="search-pdf-status" role="status" aria-live="polite"></span><?php endif; ?><span class="section-hint"><?= $total ?>件 / 日付の古い順</span></div>
<?php if ($errors): ?><div class="search-errors" role="alert"><?php foreach (array_unique($errors) as $error): ?><p><?= esc($error) ?></p><?php endforeach; ?></div>
<?php elseif (!$rows): ?><p>条件に一致する作業日報はありません。検索条件を変更してください。</p>
<?php else: ?><div class="search-card-grid">
<?php foreach ($rows as $r): ?>
<article class="search-log-card" aria-labelledby="log-title-<?= (int)$r['LOG_ID'] ?>">
  <header class="search-card-header"><time datetime="<?= esc($r['WORK_DATE']) ?>"><?= esc($r['WORK_DATE']) ?></time><span>日報 #<?= (int)$r['LOG_ID'] ?></span></header>
  <h3 id="log-title-<?= (int)$r['LOG_ID'] ?>"><?= esc($r['PLAN_NAME'] ?? '名称未登録') ?></h3>
  <p class="search-card-place"><?= esc($r['YEA']) ?>年度 / <?= esc($r['FIELD_NAME']) ?> / <?= esc($r['ITEM_NAME']) ?> / <?= esc($r['VARIETY_NAME']) ?></p>
  <div class="search-work-tags"><?php foreach ($workColumns as $id=>$column): ?><?php if ((int)($r[$column] ?? 0) === 1): ?><span><?= esc($workNames[$id]) ?></span><?php endif; ?><?php endforeach; ?></div>
  <dl class="search-weather"><div><dt>天気</dt><dd><?= esc($r['WEATHER'] ?: '記録なし') ?></dd></div><div><dt>気温</dt><dd><?= $r['TEMP'] !== null ? esc($r['TEMP']) . ' ℃' : '記録なし' ?></dd></div></dl>
  <section class="search-card-section"><h4>作業内容</h4><p class="search-memo"><?= esc($r['MEMO'] !== null && $r['MEMO'] !== '' ? $r['MEMO'] : '記録なし') ?></p></section>
  <?php foreach (['fertilizers'=>'肥料','pesticides'=>'農薬','weeds'=>'除草剤'] as $kind=>$title): ?>
  <section class="search-card-section"><h4><?= $title ?></h4>
    <?php $details = $materials[$kind][$r['LOG_ID']] ?? []; ?>
    <?php if (!$details): ?><p class="search-no-record">使用記録なし</p>
    <?php else: ?><ul class="search-materials">
      <?php foreach ($details as $detail): ?><li><strong><?= esc($detail['MATERIAL_NAME'] ?? '名称未登録') ?></strong>
      <?php if ($kind === 'fertilizers'): ?><span>使用量：<?= esc($detail['AMOUNT'] ?? '—') ?> <?= esc($detail['UNIT']) ?></span>
      <?php else: ?><span>希釈倍率：<?= esc($detail['DILUTION'] ?? '—') ?> 倍</span><span>散布量：<?= esc($detail['SPRAY_AMOUNT'] ?? '—') ?> L / 使用量：<?= esc($detail['USED_AMOUNT'] ?? '—') ?> <?= esc($detail['UNIT']) ?></span><?php endif; ?>
      </li><?php endforeach; ?>
    </ul><?php endif; ?>
  </section><?php endforeach; ?>
</article><?php endforeach; ?>
</div><?php endif; ?></section>
<?php if (!$errors && $total > 0): ?><nav class="search-pagination" aria-label="検索結果のページ切り替え"><?php if ($page > 1): ?><a class="btn-secondary" href="<?= esc(pageUrl($filters,$page-1)) ?>">前へ</a><?php endif; ?><span><?= $page ?> / <?= $pages ?> ページ</span><?php if ($page < $pages): ?><a class="btn-secondary" href="<?= esc(pageUrl($filters,$page+1)) ?>">次へ</a><?php endif; ?></nav><?php endif; ?>
</main></div><?php require __DIR__ . '/includes/footer.php'; ?>
</body></html>
