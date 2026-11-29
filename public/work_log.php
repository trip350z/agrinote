<?php
require_once __DIR__.'/includes/session.php';
if (empty($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/../config/db.php';
$dbh = getDB();

/* -------------------------
   マスタ取得（肥料・農薬・除草剤）
------------------------- */
$fertilizerMaster = $dbh->query("
    SELECT FERTILIZER_ID, FERTILIZER_NAME, DILUTION, UNIT
    FROM FERTILIZER
    ORDER BY FERTILIZER_ID
")->fetchAll(PDO::FETCH_ASSOC);

$pesticideMaster = $dbh->query("
    SELECT PESTICIDE_ID, PESTICIDE_NAME, DILUTION, UNIT
    FROM PESTICIDE
    ORDER BY PESTICIDE_ID
")->fetchAll(PDO::FETCH_ASSOC);

$weedMaster = $dbh->query("
    SELECT WEED_ID, WEED_NAME, DILUTION, UNIT
    FROM WEED_KILLER
    ORDER BY WEED_ID
")->fetchAll(PDO::FETCH_ASSOC);

$workMaster = $dbh->query("
    SELECT WORK_ID, WORK_NAME
    FROM WORK_MASTER
    ORDER BY WORK_ID
")->fetchAll(PDO::FETCH_ASSOC);

// WORK_MASTERのIDと既存の日報保存項目の対応（提供されたマスタに準拠）。
// 表示名はマスタから取得し、チェックボックスの順序・保存先は維持する。
$workInputNames = [
    1 => 'work_seed',
    2 => 'work_plant',
    3 => 'work_fertilizer',
    4 => 'work_pesticide',
    5 => 'work_weed',
    6 => 'work_manage',
    7 => 'work_harvest',
    8 => 'work_ship',
];

/* -------------------------
   週間カレンダー
------------------------- */
$week = $_GET["week"] ?? 0;

$today = new DateTime();
$today->modify(($week * 7) . " day");
$w = $today->format("w");
$sunday = clone $today;
$sunday->modify("-{$w} day");

$days = [];
for ($i = 0; $i < 7; $i++) {
    $d = clone $sunday;
    $d->modify("+{$i} day");
    $days[] = $d;
}

/* -------------------------
   作業日報取得
------------------------- */
$stmt = $dbh->prepare("
    SELECT L.LOG_ID,
           L.WORK_DATE,
           CP.FIELD_ID,
           CP.ITEM_ID,
           CP.VARIETY_ID,
           CP.PLAN_NAME,
           (CASE
                WHEN L.WORK_SEED = 1 THEN '播種'
                WHEN L.WORK_PLANT = 1 THEN '定植'
                WHEN L.WORK_FERTILIZER = 1 THEN '施肥'
                WHEN L.WORK_PESTICIDE = 1 THEN '農薬散布'
                WHEN L.WORK_WEED = 1 THEN '除草'
                WHEN L.WORK_MANAGE = 1 THEN '管理作業'
                WHEN L.WORK_HARVEST = 1 THEN '収穫'
                WHEN L.WORK_SHIP = 1 THEN '出荷調整'
                ELSE '作業'
            END) AS WORK_NAME
    FROM WORK_LOG L
    JOIN CROP_PLAN CP ON L.PLAN_ID = CP.PLAN_ID
    WHERE L.WORK_DATE BETWEEN ? AND ?
    ORDER BY L.WORK_DATE, L.LOG_ID
");
$stmt->execute([
    $days[0]->format("Y-m-d"),
    $days[6]->format("Y-m-d")
]);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* -------------------------
   新規登録用の作付け計画一覧（5 = 終了を除外）
------------------------- */
$plans = $dbh->query("
    SELECT
        P.PLAN_ID,
        P.YEA,
        P.ITEM_ID,
        P.STATUS,
        F.FIELD_NAME,
        I.ITEM_NAME,
        V.VARIETY_NAME
    FROM CROP_PLAN P
    JOIN FIELD F ON P.FIELD_ID = F.FIELD_ID
    JOIN ITEM I ON P.ITEM_ID = I.ITEM_ID
    JOIN VARIETY V
      ON P.ITEM_ID = V.ITEM_ID
     AND P.VARIETY_ID = V.VARIETY_ID
    WHERE P.STATUS <> 5
    ORDER BY P.PLAN_ID
")->fetchAll(PDO::FETCH_ASSOC);
$planYears = $dbh->query('SELECT DISTINCT YEA FROM CROP_PLAN ORDER BY YEA DESC')->fetchAll(PDO::FETCH_COLUMN);
$planYears[] = (int)date('Y');
$planYears = array_values(array_unique($planYears));
rsort($planYears, SORT_NUMERIC);
$planItems = $dbh->query('SELECT ITEM_ID, ITEM_NAME FROM ITEM ORDER BY ITEM_NAME, ITEM_ID')->fetchAll(PDO::FETCH_KEY_PAIR);
?>

<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#287257">
<title>作業日報登録</title>
<link rel="stylesheet" href="css/menu.css">
<link rel="stylesheet" href="css/style.css">

<style>
  #new-modal-overlay .plan-selection {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr) minmax(0, 2.5fr);
    gap: 8px;
    flex: 1;
    min-width: 0;
  }
  #new-modal-overlay .plan-selection > input,
  #new-modal-overlay .plan-selection > select {
    width: 100%;
    min-width: 0;
    padding-left: 6px;
    padding-right: 6px;
  }
  th.calendar-date-heading {
    padding: 0;
    cursor: pointer;
  }
  .calendar-date-button {
    display: block;
    width: 100%;
    padding: 12px 8px;
    border: 0;
    border-radius: 0;
    background: transparent;
    color: inherit;
    font: inherit;
    cursor: pointer;
  }
  .calendar-date-button:hover {
    background: rgba(40, 114, 87, 0.1);
  }
  .calendar-date-button:focus-visible {
    outline: 2px solid #287257;
    outline-offset: -3px;
  }
  .day-cell {
    min-width: 120px;
    height: 120px;
    vertical-align: top;
    cursor: pointer;
  }
  .report-item {
    background: #eef;
    margin: 2px 0;
    padding: 2px 4px;
    border-radius: 4px;
    font-size: 0.9em;
  }
  .wide-modal {
    width: 750px;
  }
  .checkbox-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 8px;
  }
  .modal-overlay {
    display:none;
    position:fixed;
    top:0; left:0;
    width:100%; height:100%;
    background:rgba(0,0,0,0.4);
    justify-content:center;
    align-items:center;
    z-index:1000;
  }
  .modal {
    background:#fff;
    padding:20px;
    border-radius:8px;
  }
  .work-block-header {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    gap: 20px;
    margin-bottom: 10px;
  }
  .work-title {
    font-size: 1.2em;
    font-weight: bold;
    white-space: nowrap;
  }
  .item-label {
    font-size: 14px;
    font-weight: bold;
  }
</style>

<script>
const fertilizerMaster = <?= json_encode($fertilizerMaster, JSON_UNESCAPED_UNICODE) ?>;
const pesticideMaster  = <?= json_encode($pesticideMaster, JSON_UNESCAPED_UNICODE) ?>;
const weedMaster       = <?= json_encode($weedMaster, JSON_UNESCAPED_UNICODE) ?>;
</script>
<link rel="stylesheet" href="css/modern.css?v=3">
<script src="js/menu.js" defer></script>
</head>

<body class="menu-fixed">

<div class="header">
  <div class="header-title">作業日報登録</div>
  <div class="header-user">ログイン中：<?= htmlspecialchars($_SESSION["display_name"]) ?></div>
</div>

<div class="main">

  <!-- 左ペイン -->
  <?php require __DIR__ . '/includes/navigation.php'; ?>
<!-- 中央ペイン -->
  <div class="center-pane">
<div class="page-heading"><div><div class="eyebrow">WORK JOURNAL</div><h1>作業日報</h1><p>日付を選んで、今日の作業を記録しましょう。</p></div></div>

    <div class="modern-card" style="margin-bottom:20px;">
      <button class="btn-secondary" onclick="moveWeek(-1)">前週</button>
      <button class="btn-secondary" onclick="moveWeek(1)">次週</button>
    </div>

    <div class="modern-card">
      <h2>週間カレンダー</h2>

      <table>
        <tr>
          <?php foreach ($days as $d): ?>
            <th class="calendar-date-heading" scope="col"
                onclick="openNewModal('<?= $d->format("Y-m-d") ?>')">
              <button type="button" class="calendar-date-button"
                      aria-label="<?= $d->format("Y年m月d日") ?>の作業日報を新規登録">
              <?= $d->format("m月d日") ?>
              (<?= ["日","月","火","水","木","金","土"][$d->format("w")] ?>)
              </button>
            </th>
          <?php endforeach; ?>
        </tr>

        <tr>
          <?php foreach ($days as $d): ?>
            <td class="day-cell"
                onclick="if(event.target.classList.contains('report-item')) return;
                         openNewModal('<?= $d->format("Y-m-d") ?>')">

              <?php foreach ($logs as $l): ?>
                <?php if ($l["WORK_DATE"] === $d->format("Y-m-d")): ?>
                  <div class="report-item"
                       onclick="event.stopImmediatePropagation(); openEditModal(<?= $l['LOG_ID'] ?>);">
                    <b><?= htmlspecialchars($l["PLAN_NAME"]) ?></b><br>
                    <?= htmlspecialchars($l["WORK_NAME"]) ?>
                  </div>
                <?php endif; ?>
              <?php endforeach; ?>

            </td>

          <?php endforeach; ?>
        </tr>
      </table>
    </div>

  </div>
</div>

<!-- ============================
     ★ 新規登録モーダル
============================ -->
<div id="new-modal-overlay" class="modal-overlay">
  <div class="modal wide-modal">
    <h2>作業日報 新規登録</h2>

    <form method="post" action="work_log_save.php">
      <input type="hidden" name="work_date" id="new_work_date">

      <div class="form-row">
        <label class="item-label">日付</label>
        <input type="text" id="new_work_date_display" readonly>
      </div>

      <div class="form-row">
        <label class="item-label">天気</label>
        <input type="text" name="weather">
      </div>

      <div class="form-row">
        <label class="item-label">気温</label>
        <input type="number" name="temp" step="0.1">
      </div>

      <div class="form-row">
        <label class="item-label" for="new_plan_id">作付け計画</label>
        <div class="plan-selection">
        <input type="number" id="new_plan_year" list="new_plan_year_options"
               min="1" max="9999" step="1" placeholder="全年度" aria-label="年度"
               title="年度を選択・入力（空欄は全年度）" onchange="filterNewPlans()">
        <datalist id="new_plan_year_options">
          <?php foreach ($planYears as $year): ?>
            <option value="<?= (int)$year ?>"><?= (int)$year ?>年度</option>
          <?php endforeach; ?>
        </datalist>
        <select id="new_plan_item" onchange="filterNewPlans()" aria-label="品目">
          <option value="">全品目</option>
          <?php foreach ($planItems as $itemId=>$itemName): ?>
            <option value="<?= (int)$itemId ?>"><?= htmlspecialchars($itemName, ENT_QUOTES, 'UTF-8') ?></option>
          <?php endforeach; ?>
        </select>
        <select name="plan_id" id="new_plan_id" onchange="syncNewPlanStatus()" aria-label="作付け情報" required>
          <?php if (empty($plans)): ?>
            <option value="">選択できる作付けがありません</option>
          <?php endif; ?>
          <?php foreach ($plans as $p): ?>
            <option value="<?= $p['PLAN_ID'] ?>" data-status="<?= (int)$p['STATUS'] ?>"
                    data-year="<?= (int)$p['YEA'] ?>" data-item="<?= (int)$p['ITEM_ID'] ?>">
              <?= htmlspecialchars((string)$p['YEA']) ?>年度 /
              <?= $p['PLAN_ID'] ?> :
              <?= htmlspecialchars($p['FIELD_NAME']) ?> /
              <?= htmlspecialchars($p['ITEM_NAME']) ?> /
              <?= htmlspecialchars($p['VARIETY_NAME']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        </div>
      </div>

      <div class="form-row">
        <label class="item-label" for="new_plan_status">作付け状態</label>
        <input type="text" id="new_plan_status" readonly value="変更なし（作業区分未選択）">
      </div>

      <div class="checkbox-grid">
        <label class="item-label">作業区分：</label>

        <?php foreach ($workMaster as $work): ?>
          <?php $inputName = $workInputNames[(int)$work['WORK_ID']] ?? null; ?>
          <?php if ($inputName === null) continue; ?>
          <label><input type="checkbox" name="<?= $inputName ?>" value="1"> <?= htmlspecialchars($work['WORK_NAME'], ENT_QUOTES, 'UTF-8') ?></label>
        <?php endforeach; ?>
      </div>

      <!-- ★ 施肥・農薬・除草剤のサマリー表示 -->
      <div id="fertilizer-block" style="display:none;">
        <div class="work-block-header">
          <span class="item-label">施肥（肥料）</span>
          <button id="btn-fertilizer" type="button" class="btn-secondary" onclick="openFertilizerModal()">
            施肥を追加
          </button>
        </div>
        <div id="fertilizer-summary"></div>
      </div>

      <div id="pesticide-block" style="display:none;">
        <div class="work-block-header">
          <span class="item-label">農薬散布</span>
          <button id="btn-pesticide" type="button" class="btn-secondary" onclick="openPesticideModal()">
            農薬散布を追加
          </button>
        </div>
        <div id="pesticide-summary"></div>
      </div>

      <div id="weed-block" style="display:none;">
        <div class="work-block-header">
          <span class="item-label">除草</span>
          <button id="btn-weed" type="button" class="btn-secondary" onclick="openWeedModal()">
            除草剤を追加
          </button>
        </div>
        <div id="weed-summary"></div>
      </div>

      <div class="form-row">
        <label class="item-label">作業内容詳細</label>
        <textarea name="memo" rows="4"></textarea>
      </div>

      <div class="modal-buttons">
        <button class="btn-primary" type="submit">登録</button>
        <button class="btn-secondary" type="button" onclick="closeNewModal()">閉じる</button>
      </div>
    </form>
  </div>
</div>

<!-- ============================
     ★ 編集モーダル（基本項目）
============================ -->
<div id="edit-modal-overlay" class="modal-overlay">
  <div class="modal wide-modal">
    <h2>作業日報 編集</h2>

    <form method="post" action="work_log_update.php">
      <input type="hidden" name="log_id" id="edit_log_id">

      <div id="edit_form_fields"></div>

      <div id="edit-fertilizer-block" style="display:none;">
        <div class="work-block-header">
          <span class="item-label">施肥（肥料）</span>
          <button type="button" class="btn-secondary" onclick="openEditFertilizerModal()">施肥を編集</button>
        </div>
        <div id="edit-fertilizer-summary"></div>
      </div>

      <div id="edit-pesticide-block" style="display:none;">
        <div class="work-block-header">
          <span class="item-label">農薬散布</span>
          <button type="button" class="btn-secondary" onclick="openEditPesticideModal()">農薬散布を編集</button>
        </div>
        <div id="edit-pesticide-summary"></div>
      </div>

      <div id="edit-weed-block" style="display:none;">
        <div class="work-block-header">
          <span class="item-label">除草</span>
          <button type="button" class="btn-secondary" onclick="openEditWeedModal()">除草剤を編集</button>
        </div>
        <div id="edit-weed-summary"></div>
      </div>

      <div class="modal-buttons">
        <button class="btn-primary" type="submit">更新</button>
        <button class="btn-danger" type="button" onclick="deleteLog()">削除</button>
        <button class="btn-secondary" type="button" onclick="closeEditModal()">閉じる</button>
      </div>
    </form>
  </div>
</div>

<!-- ============================
     ★ 施肥（肥料）入力モーダル
============================ -->
<div id="fertilizer-modal" class="modal-overlay" style="display:none;">
  <div class="modal wide-modal">
    <h2>施肥（肥料）入力</h2>

    <div id="fertilizer-modal-area"></div>

    <button type="button" class="btn-secondary" onclick="addFertilizerRowModal()">＋ 行追加</button>

    <div class="modal-buttons">
      <button class="btn-primary" type="button" onclick="saveFertilizerModal()">保存</button>
      <button class="btn-secondary" type="button" onclick="closeFertilizerModal()">閉じる</button>
    </div>
  </div>
</div>

<!-- ============================
     ★ 農薬散布入力モーダル
============================ -->
<div id="pesticide-modal" class="modal-overlay" style="display:none;">
  <div class="modal wide-modal">
    <h2>農薬散布入力</h2>
    <p><a href="pesticide_search.php" target="_blank" rel="noopener">農薬検索を開く（別タブ）</a></p>

    <div id="pesticide-modal-area"></div>

    <button type="button" class="btn-secondary" onclick="addPesticideRowModal()">＋ 行追加</button>

    <div class="modal-buttons">
      <button class="btn-primary" type="button" onclick="savePesticideModal()">保存</button>
      <button class="btn-secondary" type="button" onclick="closePesticideModal()">閉じる</button>
    </div>
  </div>
</div>

<!-- ============================
     ★ 除草剤入力モーダル
============================ -->
<div id="weed-modal" class="modal-overlay" style="display:none;">
  <div class="modal wide-modal">
    <h2>除草剤入力</h2>
    <p><a href="pesticide_search.php" target="_blank" rel="noopener">農薬検索を開く（別タブ）</a></p>

    <div id="weed-modal-area"></div>

    <button type="button" class="btn-secondary" onclick="addWeedRowModal()">＋ 行追加</button>

    <div class="modal-buttons">
      <button class="btn-primary" type="button" onclick="saveWeedModal()">保存</button>
      <button class="btn-secondary" type="button" onclick="closeWeedModal()">閉じる</button>
    </div>
  </div>
</div>

<!-- ============================
     ★ 編集用 施肥モーダル
============================ -->
<div id="edit-fertilizer-modal" class="modal-overlay" style="display:none;">
  <div class="modal wide-modal">
    <h2>施肥（肥料）編集</h2>

    <div id="edit-fertilizer-modal-area"></div>

    <button type="button" class="btn-secondary" onclick="addEditFertilizerRowModal()">＋ 行追加</button>

    <div class="modal-buttons">
      <button class="btn-primary" type="button" onclick="saveEditFertilizerModal()">保存</button>
      <button class="btn-secondary" type="button" onclick="closeEditFertilizerModal()">閉じる</button>
    </div>
  </div>
</div>

<!-- ============================
     ★ 編集用 農薬モーダル
============================ -->
<div id="edit-pesticide-modal" class="modal-overlay" style="display:none;">
  <div class="modal wide-modal">
    <h2>農薬散布 編集</h2>
    <p><a href="pesticide_search.php" target="_blank" rel="noopener">農薬検索を開く（別タブ）</a></p>

    <div id="edit-pesticide-modal-area"></div>

    <button type="button" class="btn-secondary" onclick="addEditPesticideRowModal()">＋ 行追加</button>

    <div class="modal-buttons">
      <button class="btn-primary" type="button" onclick="saveEditPesticideModal()">保存</button>
      <button class="btn-secondary" type="button" onclick="closeEditPesticideModal()">閉じる</button>
    </div>
  </div>
</div>

<!-- ============================
     ★ 編集用 除草剤モーダル
============================ -->
<div id="edit-weed-modal" class="modal-overlay" style="display:none;">
  <div class="modal wide-modal">
    <h2>除草剤 編集</h2>
    <p><a href="pesticide_search.php" target="_blank" rel="noopener">農薬検索を開く（別タブ）</a></p>

    <div id="edit-weed-modal-area"></div>

    <button type="button" class="btn-secondary" onclick="addEditWeedRowModal()">＋ 行追加</button>

    <div class="modal-buttons">
      <button class="btn-primary" type="button" onclick="saveEditWeedModal()">保存</button>
      <button class="btn-secondary" type="button" onclick="closeEditWeedModal()">閉じる</button>
    </div>
  </div>
</div>

<script>
/* ============================
   編集モーダル：施肥行追加
============================ */
function addEditFertilizerRowModal() {
    const area = document.getElementById("edit-fertilizer-modal-area");

    const row = document.createElement("div");
    row.className = "fert-row";

    row.innerHTML = `
        <select class="fert-id">
            ${fertilizerMaster.map(f => `<option value="${f.FERTILIZER_ID}">${f.FERTILIZER_NAME}</option>`).join("")}
        </select>

        使用量：<input type="number" class="fert-amount" step="0.1" style="width:80px;">
        単位：<input type="text" class="fert-unit" style="width:50px;">

        <button type="button" onclick="this.parentNode.remove()">削除</button>
    `;

    initializeMasterUnit(row, fertilizerMaster, 'FERTILIZER_ID', 'fert');
    area.appendChild(row);
}

/* ============================
   編集モーダル：農薬行追加
============================ */
function addEditPesticideRowModal() {
    const area = document.getElementById("edit-pesticide-modal-area");

    const row = document.createElement("div");
    row.className = "pest-row";

    row.innerHTML = `
        <select class="pest-id">
            ${pesticideMaster.map(p => `<option value="${p.PESTICIDE_ID}">${p.PESTICIDE_NAME}</option>`).join("")}
        </select>

        希釈倍率：<input type="number" class="pest-dilution" step="1" style="width:60px;">
        散布量(L)：<input type="number" class="pest-spray" step="0.1" style="width:80px;">
        単位：<input type="text" class="pest-unit" style="width:50px;">

        <button type="button" onclick="this.parentNode.remove()">削除</button>
    `;

    initializeMasterUnit(row, pesticideMaster, 'PESTICIDE_ID', 'pest');
    area.appendChild(row);
}

/* ============================
   編集モーダル：除草行追加
============================ */
function addEditWeedRowModal() {
    const area = document.getElementById("edit-weed-modal-area");

    const row = document.createElement("div");
    row.className = "weed-row";

    row.innerHTML = `
        <select class="weed-id">
            ${weedMaster.map(w => `<option value="${w.WEED_ID}">${w.WEED_NAME}</option>`).join("")}
        </select>

        希釈倍率：<input type="number" class="weed-dilution" step="1" style="width:60px;">
        散布量(L)：<input type="number" class="weed-spray" step="0.1" style="width:80px;">
        単位：<input type="text" class="weed-unit" style="width:50px;">

        <button type="button" onclick="this.parentNode.remove()">削除</button>
    `;

    initializeMasterUnit(row, weedMaster, 'WEED_ID', 'weed');
    area.appendChild(row);
}

/* ============================
   編集モーダル：施肥読み込み
============================ */
function loadEditFertilizer(ferts) {
    const summary = document.getElementById("edit-fertilizer-summary");
    const modalArea = document.getElementById("edit-fertilizer-modal-area");

    summary.innerHTML = "";
    modalArea.innerHTML = "";

    ferts.forEach(f => {
        summary.innerHTML += `
            <div>
                <input type="hidden" name="fertilizer_id[]" value="${f.FERTILIZER_ID}">
                <input type="hidden" name="fertilizer_amount[]" value="${f.AMOUNT}">
                <input type="hidden" name="fertilizer_unit[]" value="${f.UNIT}">
                【${f.FERTILIZER_NAME}】 ${f.AMOUNT}${f.UNIT}
            </div>
        `;

        const row = document.createElement("div");
        row.className = "fert-row";

        row.innerHTML = `
            <select class="fert-id">
                ${fertilizerMaster.map(m =>
                    `<option value="${m.FERTILIZER_ID}" ${m.FERTILIZER_ID == f.FERTILIZER_ID ? "selected" : ""}>
                        ${m.FERTILIZER_NAME}
                    </option>`
                ).join("")}
            </select>

            使用量：<input type="number" class="fert-amount" value="${f.AMOUNT}" step="0.1" style="width:80px;">
            単位：<input type="text" class="fert-unit" value="${f.UNIT}" style="width:50px;">

            <button type="button" onclick="this.parentNode.remove()">削除</button>
        `;

        modalArea.appendChild(row);
    });
}

/* ============================
   編集モーダル：農薬読み込み
============================ */
function loadEditPesticide(pests) {
    const summary = document.getElementById("edit-pesticide-summary");
    const modalArea = document.getElementById("edit-pesticide-modal-area");

    summary.innerHTML = "";
    modalArea.innerHTML = "";

    pests.forEach(p => {
        summary.innerHTML += `
            <div>
                <input type="hidden" name="pesticide_id[]" value="${p.PESTICIDE_ID}">
                <input type="hidden" name="pesticide_dilution[]" value="${p.DILUTION}">
                <input type="hidden" name="pesticide_spray[]" value="${p.SPRAY_AMOUNT}">
                <input type="hidden" name="pesticide_unit[]" value="${p.UNIT}">
                【${p.PESTICIDE_NAME}】 ${p.SPRAY_AMOUNT}L / 希釈${p.DILUTION}倍
            </div>
        `;

        const row = document.createElement("div");
        row.className = "pest-row";

        row.innerHTML = `
            <select class="pest-id">
                ${pesticideMaster.map(m =>
                    `<option value="${m.PESTICIDE_ID}" ${m.PESTICIDE_ID == p.PESTICIDE_ID ? "selected" : ""}>
                        ${m.PESTICIDE_NAME}
                    </option>`
                ).join("")}
            </select>

            希釈倍率：<input type="number" class="pest-dilution" value="${p.DILUTION}" step="1" style="width:60px;">
            散布量(L)：<input type="number" class="pest-spray" value="${p.SPRAY_AMOUNT}" step="0.1" style="width:80px;">
            単位：<input type="text" class="pest-unit" value="${p.UNIT}" style="width:50px;">

            <button type="button" onclick="this.parentNode.remove()">削除</button>
        `;

        modalArea.appendChild(row);
    });
}

/* ============================
   編集モーダル：除草読み込み
============================ */
function loadEditWeed(weeds) {
    const summary = document.getElementById("edit-weed-summary");
    const modalArea = document.getElementById("edit-weed-modal-area");

    summary.innerHTML = "";
    modalArea.innerHTML = "";

    weeds.forEach(w => {
        summary.innerHTML += `
            <div>
                <input type="hidden" name="weed_id[]" value="${w.WEED_ID}">
                <input type="hidden" name="weed_dilution[]" value="${w.DILUTION}">
                <input type="hidden" name="weed_spray[]" value="${w.SPRAY_AMOUNT}">
                <input type="hidden" name="weed_unit[]" value="${w.UNIT}">
                【${w.WEED_NAME}】 ${w.SPRAY_AMOUNT}L / 希釈${w.DILUTION}倍
            </div>
        `;

        const row = document.createElement("div");
        row.className = "weed-row";

        row.innerHTML = `
            <select class="weed-id">
                ${weedMaster.map(m =>
                    `<option value="${m.WEED_ID}" ${m.WEED_ID == w.WEED_ID ? "selected" : ""}>
                        ${m.WEED_NAME}
                    </option>`
                ).join("")}
            </select>

            希釈倍率：<input type="number" class="weed-dilution" value="${w.DILUTION}" step="1" style="width:60px;">
            散布量(L)：<input type="number" class="weed-spray" value="${w.SPRAY_AMOUNT}" step="0.1" style="width:80px;">
            単位：<input type="text" class="weed-unit" value="${w.UNIT}" style="width:50px;">

            <button type="button" onclick="this.parentNode.remove()">削除</button>
        `;

        modalArea.appendChild(row);
    });
}

/* ============================
   編集モーダル → 保存（施肥）
============================ */
function saveEditFertilizerModal() {
    const area = document.getElementById("edit-fertilizer-modal-area");
    const rows = area.querySelectorAll(".fert-row");

    const summary = document.getElementById("edit-fertilizer-summary");
    summary.innerHTML = "";

    rows.forEach(r => {
        const fid = r.querySelector(".fert-id").value;
        const amount = r.querySelector(".fert-amount").value;
        const unit = r.querySelector(".fert-unit").value;

        summary.innerHTML += `
            <div>
                <input type="hidden" name="fertilizer_id[]" value="${fid}">
                <input type="hidden" name="fertilizer_amount[]" value="${amount}">
                <input type="hidden" name="fertilizer_unit[]" value="${unit}">
                【${fertilizerMaster.find(f => f.FERTILIZER_ID == fid).FERTILIZER_NAME}】 ${amount}${unit}
            </div>
        `;
    });

    closeEditFertilizerModal();
}

/* ============================
   編集モーダル → 保存（農薬）
============================ */
function saveEditPesticideModal() {
    const area = document.getElementById("edit-pesticide-modal-area");
    const rows = area.querySelectorAll(".pest-row");

    const summary = document.getElementById("edit-pesticide-summary");
    summary.innerHTML = "";

    rows.forEach(r => {
        const pid = r.querySelector(".pest-id").value;
        const dilution = r.querySelector(".pest-dilution").value;
        const spray = r.querySelector(".pest-spray").value;
        const unit = r.querySelector(".pest-unit").value;

        summary.innerHTML += `
            <div>
                <input type="hidden" name="pesticide_id[]" value="${pid}">
                <input type="hidden" name="pesticide_dilution[]" value="${dilution}">
                <input type="hidden" name="pesticide_spray[]" value="${spray}">
                <input type="hidden" name="pesticide_unit[]" value="${unit}">
                【${pesticideMaster.find(p => p.PESTICIDE_ID == pid).PESTICIDE_NAME}】 ${spray}L / 希釈${dilution}倍
            </div>
        `;
    });

    closeEditPesticideModal();
}

/* ============================
   編集モーダル → 保存（除草）
============================ */
function saveEditWeedModal() {
    const area = document.getElementById("edit-weed-modal-area");
    const rows = area.querySelectorAll(".weed-row");

    const summary = document.getElementById("edit-weed-summary");
    summary.innerHTML = "";

    rows.forEach(r => {
        const wid = r.querySelector(".weed-id").value;
        const dilution = r.querySelector(".weed-dilution").value;
        const spray = r.querySelector(".weed-spray").value;
        const unit = r.querySelector(".weed-unit").value;

        summary.innerHTML += `
            <div>
                <input type="hidden" name="weed_id[]" value="${wid}">
                <input type="hidden" name="weed_dilution[]" value="${dilution}">
                <input type="hidden" name="weed_spray[]" value="${spray}">
                <input type="hidden" name="weed_unit[]" value="${unit}">
                【${weedMaster.find(w => w.WEED_ID == wid).WEED_NAME}】 ${spray}L / 希釈${dilution}倍
            </div>
        `;
    });

    closeEditWeedModal();
}

function openEditFertilizerModal() {
    document.getElementById("edit-fertilizer-modal").style.display = "flex";
}
function closeEditFertilizerModal() {
    document.getElementById("edit-fertilizer-modal").style.display = "none";
}

function openEditPesticideModal() {
    document.getElementById("edit-pesticide-modal").style.display = "flex";
}
function closeEditPesticideModal() {
    document.getElementById("edit-pesticide-modal").style.display = "none";
}

function openEditWeedModal() {
    document.getElementById("edit-weed-modal").style.display = "flex";
}
function closeEditWeedModal() {
    document.getElementById("edit-weed-modal").style.display = "none";
}

let newPlanOptions;
function filterNewPlans() {
    const select = document.getElementById('new_plan_id');
    if (!newPlanOptions) {
        newPlanOptions = Array.from(select.options).filter(option => option.value).map(option => option.cloneNode(true));
    }
    const previous = select.value;
    const year = document.getElementById('new_plan_year').value;
    const item = document.getElementById('new_plan_item').value;
    const matches = newPlanOptions.filter(option =>
        (!year || option.dataset.year === year) && (!item || option.dataset.item === item));
    select.replaceChildren();
    select.add(new Option(matches.length ? '作付け計画を選択してください' : '該当する未完了の作付けがありません', ''));
    matches.forEach(option => select.add(option.cloneNode(true)));
    select.value = matches.some(option => option.value === previous) ? previous : '';
    syncNewPlanStatus();
}

function syncNewPlanStatus() {
    updateNewPlanStatus();
}

function updateNewPlanStatus() { updateAutomaticPlanStatus('new'); }

function updateAutomaticPlanStatus(target) {
    const select = document.getElementById(target + '_plan_status');
    if (!select) return;
    const statuses = {work_seed:1, work_plant:2, work_fertilizer:3,
        work_pesticide:3, work_weed:3, work_manage:3, work_harvest:4, work_ship:4};
    let status = 0;
    for (const [name, value] of Object.entries(statuses)) {
        if (document.querySelector('#' + target + '-modal-overlay input[name="' + name + '"]')?.checked) {
            status = Math.max(status, value);
        }
    }
    select.value = status ? ['', '播種済', '定植済', '生育中', '収穫中'][status] + '（自動設定）' : '変更なし（作業区分未選択）';
}

function openNewModal(date) {
    syncNewPlanStatus();
    document.getElementById("new_work_date").value = date;
    document.getElementById("new_work_date_display").value = date;

    fetchWeatherByDate(date, "new");

    updateWorkButtons();
    updateWorkBlocks();

    document.getElementById("new-modal-overlay").style.display = "flex";
}

function closeNewModal() {
    document.getElementById("new-modal-overlay").style.display = "none";
}

/* ============================
   週移動
============================ */
function moveWeek(n) {
    const url = new URL(location.href);
    const week = parseInt(url.searchParams.get("week") || 0);
    url.searchParams.set("week", week + n);
    location.href = url.toString();
}

/* ============================
   天気・気温の自動取得
============================ */
function fetchWeatherByDate(date, target = "new") {
    fetch("weather_api.php?date=" + date)
        .then(res => res.json())
        .then(w => {
            if (target === "new") {
                document.querySelector("#new-modal-overlay input[name='weather']").value = w.weather;
                document.querySelector("#new-modal-overlay input[name='temp']").value = w.temp;
            } else {
                document.querySelector("#edit-modal-overlay input[name='weather']").value = w.weather;
                document.querySelector("#edit-modal-overlay input[name='temp']").value = w.temp;
            }
        });
}

/* ============================
   新規モーダル
============================ */
function openNewModal(date) {
    syncNewPlanStatus();
    document.getElementById("new_work_date").value = date;
    document.getElementById("new_work_date_display").value = date;

    fetchWeatherByDate(date, "new");

    updateWorkButtons();
    updateWorkBlocks();

    document.getElementById("new-modal-overlay").style.display = "flex";
}

function closeNewModal() {
    document.getElementById("new-modal-overlay").style.display = "none";
}

/* ============================
   編集モーダル（基本項目）
============================ */
function openEditModal(id) {
    return fetch("work_log_api.php?id=" + encodeURIComponent(id), { cache: 'no-store' })
        .then(async res => {
            const data = await res.json();
            if (!res.ok) throw new Error(data.error || '作業日報を読み込めませんでした。');
            if (!data.log || !Array.isArray(data.plans) ||
                !['fertilizers', 'pesticides', 'weeds'].every(key => Array.isArray(data[key]))) {
                throw new Error('作業日報の応答形式が正しくありません。');
            }
            return data;
        })
        .then(data => {
            document.getElementById("edit_log_id").value = data.log.LOG_ID;

            let html = `
              <div class="form-row">
                <label class="item-label">日付</label>
                <input type="text" name="work_date" id="edit_work_date" value="${data.log.WORK_DATE}" readonly>
              </div>

              <div class="form-row">
                <label class="item-label">天気</label>
                <input type="text" name="weather" value="${data.log.WEATHER || ''}">
              </div>

              <div class="form-row">
                <label class="item-label">気温</label>
                <input type="number" name="temp" value="${data.log.TEMP ?? ''}" step="0.1">
              </div>

              <div class="form-row">
                <label class="item-label">作付け計画</label>
                <select name="plan_id">
                  ${data.plans.map(p => `
                    <option value="${p.PLAN_ID}" ${p.PLAN_ID == data.log.PLAN_ID ? "selected" : ""}>
                      ${p.PLAN_ID} : ${p.FIELD_NAME} / ${p.ITEM_NAME} / ${p.VARIETY_NAME}
                    </option>
                  `).join("")}
                </select>
              </div>

              <div class="form-row">
                <label class="item-label" for="edit_plan_status">作付け状態</label>
                <input type="text" id="edit_plan_status" readonly>
              </div>

              <div class="checkbox-grid">
                <label class="item-label">作業区分：</label>

                <label><input type="checkbox" name="work_seed" value="1" ${Number(data.log.WORK_SEED) === 1 ? "checked" : ""}> 播種</label>
                <label><input type="checkbox" name="work_plant" value="1" ${Number(data.log.WORK_PLANT) === 1 ? "checked" : ""}> 定植</label>
                <label><input type="checkbox" name="work_fertilizer" value="1" ${Number(data.log.WORK_FERTILIZER) === 1 ? "checked" : ""}> 施肥</label>
                <label><input type="checkbox" name="work_pesticide" value="1" ${Number(data.log.WORK_PESTICIDE) === 1 ? "checked" : ""}> 農薬散布</label>
                <label><input type="checkbox" name="work_weed" value="1" ${Number(data.log.WORK_WEED) === 1 ? "checked" : ""}> 除草</label>
                <label><input type="checkbox" name="work_manage" value="1" ${Number(data.log.WORK_MANAGE) === 1 ? "checked" : ""}> 管理作業</label>
                <label><input type="checkbox" name="work_harvest" value="1" ${Number(data.log.WORK_HARVEST) === 1 ? "checked" : ""}> 収穫</label>
                <label><input type="checkbox" name="work_ship" value="1" ${Number(data.log.WORK_SHIP) === 1 ? "checked" : ""}> 出荷調整</label>
              </div>

              <div class="form-row">
                <label class="item-label">作業内容詳細</label>
                <textarea name="memo" rows="4">${data.log.MEMO || ''}</textarea>
              </div>
            `;

            document.getElementById("edit_form_fields").innerHTML = html;



            loadEditFertilizer(data.fertilizers);
            loadEditPesticide(data.pesticides);
            loadEditWeed(data.weeds);

            updateAutomaticPlanStatus('edit');
            document.querySelectorAll('#edit-modal-overlay input[type="checkbox"]').forEach(box => {
                box.addEventListener('change', () => updateAutomaticPlanStatus('edit'));
            });
            updateEditWorkBlocks();

            const editBoxes = document.querySelectorAll(
                "#edit-modal-overlay input[name='work_fertilizer'], \
                 #edit-modal-overlay input[name='work_pesticide'], \
                 #edit-modal-overlay input[name='work_weed']"
            );
            editBoxes.forEach(b => b.addEventListener("change", updateEditWorkBlocks));

            document.getElementById("edit-modal-overlay").style.display = "flex";
        }).catch(error => {
            alert(error.message || '作業日報を読み込めませんでした。もう一度お試しください。');
        });
}

function closeEditModal() {
    document.getElementById("edit-modal-overlay").style.display = "none";
}

function deleteLog() {
    const id = document.getElementById("edit_log_id").value;
    if (!confirm("削除しますか？")) return;
    location.href = "work_log_delete.php?id=" + id;
}

/* ============================
   モーダル開閉（施肥・農薬・除草）
============================ */
function openFertilizerModal() { document.getElementById("fertilizer-modal").style.display = "flex"; }
function closeFertilizerModal() { document.getElementById("fertilizer-modal").style.display = "none"; }

function openPesticideModal() { document.getElementById("pesticide-modal").style.display = "flex"; }
function closePesticideModal() { document.getElementById("pesticide-modal").style.display = "none"; }

function openWeedModal() { document.getElementById("weed-modal").style.display = "flex"; }
function closeWeedModal() { document.getElementById("weed-modal").style.display = "none"; }

function openEditFertilizerModal() { document.getElementById("edit-fertilizer-modal").style.display = "flex"; }
function closeEditFertilizerModal() { document.getElementById("edit-fertilizer-modal").style.display = "none"; }

function openEditPesticideModal() { document.getElementById("edit-pesticide-modal").style.display = "flex"; }
function closeEditPesticideModal() { document.getElementById("edit-pesticide-modal").style.display = "none"; }

function openEditWeedModal() { document.getElementById("edit-weed-modal").style.display = "flex"; }
function closeEditWeedModal() { document.getElementById("edit-weed-modal").style.display = "none"; }

/* ============================
   新規モーダル：行追加（施肥）
============================ */
// 行追加時と品目変更時に、選択中のマスタの単位を初期値として設定する。
function initializeMasterUnit(row, master, idKey, prefix) {
    const select = row.querySelector('.' + prefix + '-id');
    const unit = row.querySelector('.' + prefix + '-unit');
    const applyUnit = () => {
        const selected = master.find(item => String(item[idKey]) === select.value);
        unit.value = selected?.UNIT ?? '';
    };
    select.addEventListener('change', applyUnit);
    applyUnit();
}

function addFertilizerRowModal() {
    const area = document.getElementById("fertilizer-modal-area");

    const row = document.createElement("div");
    row.className = "fert-row";

    row.innerHTML = `
        <select class="fert-id">
            ${fertilizerMaster.map(f => `<option value="${f.FERTILIZER_ID}">${f.FERTILIZER_NAME}</option>`).join("")}
        </select>

        使用量：<input type="number" class="fert-amount" step="0.1" style="width:80px;">
        単位：<input type="text" class="fert-unit" style="width:50px;">

        <button type="button" onclick="this.parentNode.remove()">削除</button>
    `;

    initializeMasterUnit(row, fertilizerMaster, 'FERTILIZER_ID', 'fert');
    area.appendChild(row);
}

/* ============================
   新規モーダル：行追加（農薬）
============================ */
function addPesticideRowModal() {
    const area = document.getElementById("pesticide-modal-area");

    const row = document.createElement("div");
    row.className = "pest-row";

    row.innerHTML = `
        <select class="pest-id">
            ${pesticideMaster.map(p => `<option value="${p.PESTICIDE_ID}">${p.PESTICIDE_NAME}</option>`).join("")}
        </select>

        希釈倍率：<input type="number" class="pest-dilution" step="1" style="width:60px;">
        散布量(L)：<input type="number" class="pest-spray" step="0.1" style="width:80px;">
        単位：<input type="text" class="pest-unit" style="width:50px;">

        <button type="button" onclick="this.parentNode.remove()">削除</button>
    `;

    initializeMasterUnit(row, pesticideMaster, 'PESTICIDE_ID', 'pest');
    area.appendChild(row);
}

/* ============================
   新規モーダル：行追加（除草）
============================ */
function addWeedRowModal() {
    const area = document.getElementById("weed-modal-area");

    const row = document.createElement("div");
    row.className = "weed-row";

    row.innerHTML = `
        <select class="weed-id">
            ${weedMaster.map(w => `<option value="${w.WEED_ID}">${w.WEED_NAME}</option>`).join("")}
        </select>

        希釈倍率：<input type="number" class="weed-dilution" step="1" style="width:60px;">
        散布量(L)：<input type="number" class="weed-spray" step="0.1" style="width:80px;">
        単位：<input type="text" class="weed-unit" style="width:50px;">

        <button type="button" onclick="this.parentNode.remove()">削除</button>
    `;

    initializeMasterUnit(row, weedMaster, 'WEED_ID', 'weed');
    area.appendChild(row);
}

/* ============================
   新規モーダル → 親モーダルへ保存（施肥）
============================ */
function saveFertilizerModal() {
    const area = document.getElementById("fertilizer-modal-area");
    const rows = area.querySelectorAll(".fert-row");

    const summary = document.getElementById("fertilizer-summary");
    summary.innerHTML = "";

    rows.forEach(r => {
        const fid = r.querySelector(".fert-id").value;
        const amount = r.querySelector(".fert-amount").value;
        const unit = r.querySelector(".fert-unit").value;

        summary.innerHTML += `
            <div>
                <input type="hidden" name="fertilizer_id[]" value="${fid}">
                <input type="hidden" name="fertilizer_amount[]" value="${amount}">
                <input type="hidden" name="fertilizer_unit[]" value="${unit}">
                【${fertilizerMaster.find(f => f.FERTILIZER_ID == fid).FERTILIZER_NAME}】 ${amount}${unit}
            </div>
        `;
    });

    closeFertilizerModal();
}

/* ============================
   新規モーダル → 親モーダルへ保存（農薬）
============================ */
function savePesticideModal() {
    const area = document.getElementById("pesticide-modal-area");
    const rows = area.querySelectorAll(".pest-row");

    const summary = document.getElementById("pesticide-summary");
    summary.innerHTML = "";

    rows.forEach(r => {
        const pid = r.querySelector(".pest-id").value;
        const dilution = r.querySelector(".pest-dilution").value;
        const spray = r.querySelector(".pest-spray").value;
        const unit = r.querySelector(".pest-unit").value;

        summary.innerHTML += `
            <div>
                <input type="hidden" name="pesticide_id[]" value="${pid}">
                <input type="hidden" name="pesticide_dilution[]" value="${dilution}">
                <input type="hidden" name="pesticide_spray[]" value="${spray}">
                <input type="hidden" name="pesticide_unit[]" value="${unit}">
                【${pesticideMaster.find(p => p.PESTICIDE_ID == pid).PESTICIDE_NAME}】 ${spray}L / 希釈${dilution}倍
            </div>
        `;
    });

    closePesticideModal();
}

/* ============================
   新規モーダル → 親モーダルへ保存（除草）
============================ */
function saveWeedModal() {
    const area = document.getElementById("weed-modal-area");
    const rows = area.querySelectorAll(".weed-row");

    const summary = document.getElementById("weed-summary");
    summary.innerHTML = "";

    rows.forEach(r => {
        const wid = r.querySelector(".weed-id").value;
        const dilution = r.querySelector(".weed-dilution").value;
        const spray = r.querySelector(".weed-spray").value;
        const unit = r.querySelector(".weed-unit").value;

        summary.innerHTML += `
            <div>
                <input type="hidden" name="weed_id[]" value="${wid}">
                <input type="hidden" name="weed_dilution[]" value="${dilution}">
                <input type="hidden" name="weed_spray[]" value="${spray}">
                <input type="hidden" name="weed_unit[]" value="${unit}">
                【${weedMaster.find(w => w.WEED_ID == wid).WEED_NAME}】 ${spray}L / 希釈${dilution}倍
            </div>
        `;
    });

    closeWeedModal();
}

/* ============================
   編集モーダル：施肥明細読み込み
============================ */
function loadEditFertilizer(ferts) {
    const summary = document.getElementById("edit-fertilizer-summary");
    const modalArea = document.getElementById("edit-fertilizer-modal-area");

    summary.innerHTML = "";
    modalArea.innerHTML = "";

    ferts.forEach(f => {
        summary.innerHTML += `
            <div>
                <input type="hidden" name="fertilizer_id[]" value="${f.FERTILIZER_ID}">
                <input type="hidden" name="fertilizer_amount[]" value="${f.AMOUNT}">
                <input type="hidden" name="fertilizer_unit[]" value="${f.UNIT}">
                【${f.FERTILIZER_NAME}】 ${f.AMOUNT}${f.UNIT}
            </div>
        `;

        const row = document.createElement("div");
        row.className = "fert-row";

        row.innerHTML = `
            <select class="fert-id">
                ${fertilizerMaster.map(m =>
                    `<option value="${m.FERTILIZER_ID}" ${m.FERTILIZER_ID == f.FERTILIZER_ID ? "selected" : ""}>
                        ${m.FERTILIZER_NAME}
                    </option>`
                ).join("")}
            </select>

            使用量：<input type="number" class="fert-amount" value="${f.AMOUNT}" step="0.1" style="width:80px;">
            単位：<input type="text" class="fert-unit" value="${f.UNIT}" style="width:50px;">

            <button type="button" onclick="this.parentNode.remove()">削除</button>
        `;

        modalArea.appendChild(row);
    });
}

/* ============================
   編集モーダル：農薬明細読み込み
============================ */
function loadEditPesticide(pests) {
    const summary = document.getElementById("edit-pesticide-summary");
    const modalArea = document.getElementById("edit-pesticide-modal-area");

    summary.innerHTML = "";
    modalArea.innerHTML = "";

    pests.forEach(p => {
        summary.innerHTML += `
            <div>
                <input type="hidden" name="pesticide_id[]" value="${p.PESTICIDE_ID}">
                <input type="hidden" name="pesticide_dilution[]" value="${p.DILUTION}">
                <input type="hidden" name="pesticide_spray[]" value="${p.SPRAY_AMOUNT}">
                <input type="hidden" name="pesticide_unit[]" value="${p.UNIT}">
                【${p.PESTICIDE_NAME}】 ${p.SPRAY_AMOUNT}L / 希釈${p.DILUTION}倍
            </div>
        `;

        const row = document.createElement("div");
        row.className = "pest-row";

        row.innerHTML = `
            <select class="pest-id">
                ${pesticideMaster.map(m =>
                    `<option value="${m.PESTICIDE_ID}" ${m.PESTICIDE_ID == p.PESTICIDE_ID ? "selected" : ""}>
                        ${m.PESTICIDE_NAME}
                    </option>`
                ).join("")}
            </select>

            希釈倍率：<input type="number" class="pest-dilution" value="${p.DILUTION}" step="1" style="width:60px;">
            散布量(L)：<input type="number" class="pest-spray" value="${p.SPRAY_AMOUNT}" step="0.1" style="width:80px;">
            単位：<input type="text" class="pest-unit" value="${p.UNIT}" style="width:50px;">

            <button type="button" onclick="this.parentNode.remove()">削除</button>
        `;

        modalArea.appendChild(row);
    });
}

/* ============================
   編集モーダル：除草明細読み込み
============================ */
function loadEditWeed(weeds) {
    const summary = document.getElementById("edit-weed-summary");
    const modalArea = document.getElementById("edit-weed-modal-area");

    summary.innerHTML = "";
    modalArea.innerHTML = "";

    weeds.forEach(w => {
        summary.innerHTML += `
            <div>
                <input type="hidden" name="weed_id[]" value="${w.WEED_ID}">
                <input type="hidden" name="weed_dilution[]" value="${w.DILUTION}">
                <input type="hidden" name="weed_spray[]" value="${w.SPRAY_AMOUNT}">
                <input type="hidden" name="weed_unit[]" value="${w.UNIT}">
                【${w.WEED_NAME}】 ${w.SPRAY_AMOUNT}L / 希釈${w.DILUTION}倍
            </div>
        `;

        const row = document.createElement("div");
        row.className = "weed-row";

        row.innerHTML = `
            <select class="weed-id">
                ${weedMaster.map(m =>
                    `<option value="${m.WEED_ID}" ${m.WEED_ID == w.WEED_ID ? "selected" : ""}>
                        ${m.WEED_NAME}
                    </option>`
                ).join("")}
            </select>

            希釈倍率：<input type="number" class="weed-dilution" value="${w.DILUTION}" step="1" style="width:60px;">
            散布量(L)：<input type="number" class="weed-spray" value="${w.SPRAY_AMOUNT}" step="0.1" style="width:80px;">
            単位：<input type="text" class="weed-unit" value="${w.UNIT}" style="width:50px;">

            <button type="button" onclick="this.parentNode.remove()">削除</button>
        `;

        modalArea.appendChild(row);
    });
}

/* ============================
   編集モーダル → 親モーダルへ保存（施肥）
============================ */
function saveEditFertilizerModal() {
    const area = document.getElementById("edit-fertilizer-modal-area");
    const rows = area.querySelectorAll(".fert-row");

    const summary = document.getElementById("edit-fertilizer-summary");
    summary.innerHTML = "";

    rows.forEach(r => {
        const fid = r.querySelector(".fert-id").value;
        const amount = r.querySelector(".fert-amount").value;
        const unit = r.querySelector(".fert-unit").value;

        summary.innerHTML += `
            <div>
                <input type="hidden" name="fertilizer_id[]" value="${fid}">
                <input type="hidden" name="fertilizer_amount[]" value="${amount}">
                <input type="hidden" name="fertilizer_unit[]" value="${unit}">
                【${fertilizerMaster.find(f => f.FERTILIZER_ID == fid).FERTILIZER_NAME}】 ${amount}${unit}
            </div>
        `;
    });

    closeEditFertilizerModal();
}

/* ============================
   編集モーダル → 親モーダルへ保存（農薬）
============================ */
function saveEditPesticideModal() {
    const area = document.getElementById("edit-pesticide-modal-area");
    const rows = area.querySelectorAll(".pest-row");

    const summary = document.getElementById("edit-pesticide-summary");
    summary.innerHTML = "";

    rows.forEach(r => {
        const pid = r.querySelector(".pest-id").value;
        const dilution = r.querySelector(".pest-dilution").value;
        const spray = r.querySelector(".pest-spray").value;
        const unit = r.querySelector(".pest-unit").value;

        summary.innerHTML += `
            <div>
                <input type="hidden" name="pesticide_id[]" value="${pid}">
                <input type="hidden" name="pesticide_dilution[]" value="${dilution}">
                <input type="hidden" name="pesticide_spray[]" value="${spray}">
                <input type="hidden" name="pesticide_unit[]" value="${unit}">
                【${pesticideMaster.find(p => p.PESTICIDE_ID == pid).PESTICIDE_NAME}】 ${spray}L / 希釈${dilution}倍
            </div>
        `;
    });

    closeEditPesticideModal();
}

/* ============================
   編集モーダル → 親モーダルへ保存（除草）
============================ */
function saveEditWeedModal() {
    const area = document.getElementById("edit-weed-modal-area");
    const rows = area.querySelectorAll(".weed-row");

    const summary = document.getElementById("edit-weed-summary");
    summary.innerHTML = "";

    rows.forEach(r => {
        const wid = r.querySelector(".weed-id").value;
        const dilution = r.querySelector(".weed-dilution").value;
        const spray = r.querySelector(".weed-spray").value;
        const unit = r.querySelector(".weed-unit").value;

        summary.innerHTML += `
            <div>
                <input type="hidden" name="weed_id[]" value="${wid}">
                <input type="hidden" name="weed_dilution[]" value="${dilution}">
                <input type="hidden" name="weed_spray[]" value="${spray}">
                <input type="hidden" name="weed_unit[]" value="${unit}">
                【${weedMaster.find(w => w.WEED_ID == wid).WEED_NAME}】 ${spray}L / 希釈${dilution}倍
            </div>
        `;
    });

    closeEditWeedModal();
}

/* ============================
   新規モーダル：表示制御
============================ */
function updateWorkButtons() {
    const fert = document.querySelector("#new-modal-overlay input[name='work_fertilizer']");
    const pest = document.querySelector("#new-modal-overlay input[name='work_pesticide']");
    const weed = document.querySelector("#new-modal-overlay input[name='work_weed']");

    document.getElementById("btn-fertilizer").style.display = fert.checked ? "inline-block" : "none";
    document.getElementById("btn-pesticide").style.display = pest.checked ? "inline-block" : "none";
    document.getElementById("btn-weed").style.display = weed.checked ? "inline-block" : "none";
}

function updateWorkBlocks() {
    const fert = document.querySelector("#new-modal-overlay input[name='work_fertilizer']");
    const pest = document.querySelector("#new-modal-overlay input[name='work_pesticide']");
    const weed = document.querySelector("#new-modal-overlay input[name='work_weed']");

    document.getElementById("fertilizer-block").style.display = fert.checked ? "block" : "none";
    document.getElementById("pesticide-block").style.display = pest.checked ? "block" : "none";
    document.getElementById("weed-block").style.display = weed.checked ? "block" : "none";
}

/* ============================
   編集モーダル：表示制御
============================ */
function updateEditWorkBlocks() {
    const fert = document.querySelector("#edit-modal-overlay input[name='work_fertilizer']");
    const pest = document.querySelector("#edit-modal-overlay input[name='work_pesticide']");
    const weed = document.querySelector("#edit-modal-overlay input[name='work_weed']");

    document.getElementById("edit-fertilizer-block").style.display = fert.checked ? "block" : "none";
    document.getElementById("edit-pesticide-block").style.display = pest.checked ? "block" : "none";
    document.getElementById("edit-weed-block").style.display = weed.checked ? "block" : "none";
}

/* ============================
   チェックボックスイベント付与
============================ */
document.addEventListener("DOMContentLoaded", () => {

    document.querySelectorAll('#new-modal-overlay input[type="checkbox"]').forEach(box => {
        box.addEventListener('change', updateNewPlanStatus);
    });


    // 新規モーダル
    const newBoxes = document.querySelectorAll(
        "#new-modal-overlay input[name='work_fertilizer'], \
         #new-modal-overlay input[name='work_pesticide'], \
         #new-modal-overlay input[name='work_weed']"
    );
    newBoxes.forEach(b => b.addEventListener("change", () => {
        updateWorkButtons();
        updateWorkBlocks();
    }));

    // 編集モーダル
    const editBoxes = document.querySelectorAll(
        "#edit-modal-overlay input[name='work_fertilizer'], \
         #edit-modal-overlay input[name='work_pesticide'], \
         #edit-modal-overlay input[name='work_weed']"
    );
    editBoxes.forEach(b => b.addEventListener("change", updateEditWorkBlocks));
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
