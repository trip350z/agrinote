<?php
require_once __DIR__.'/includes/session.php';

/* ★ ログインチェック */
if (empty($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/../config/db.php';
$dbh = getDB();

ini_set('display_errors', 1);
error_reporting(E_ALL);

/* ★ ステータス名（数値→日本語） */
$statusName = [
    0 => "準備中",
    1 => "播種済",
    2 => "定植済",
    3 => "生育中",
    4 => "収穫中",
    5 => "終了"
];

// 初期表示は日本時間の当年。選択年度は登録・編集後も維持する。
$currentYear = (int)(new DateTime('now', new DateTimeZone('Asia/Tokyo')))->format('Y');
$requestedYear = $_POST['filter_year'] ?? $_GET['year'] ?? $currentYear;
$selectedYear = filter_var($requestedYear, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>9999]]);
if ($selectedYear === false) $selectedYear = $currentYear;
$requestedCompleted = $_POST['filter_completed'] ?? $_GET['completed'] ?? 'exclude';
$completed = $requestedCompleted === 'include' ? 'include' : 'exclude';
$statusCondition = $completed === 'exclude' ? ' AND P.STATUS <> 5' : '';
$years = array_map('intval', $dbh->query('SELECT DISTINCT YEA FROM CROP_PLAN ORDER BY YEA DESC')->fetchAll(PDO::FETCH_COLUMN));
$years = array_unique(array_merge($years, [$currentYear, $selectedYear]));
rsort($years, SORT_NUMERIC);

/* ★ 作付け一覧取得 */
$stmt = $dbh->prepare("
    SELECT P.PLAN_ID, P.FIELD_ID, F.FIELD_NAME,
           P.ITEM_ID, I.ITEM_NAME,
           P.VARIETY_ID, V.VARIETY_NAME,
           P.YEA, P.STATUS, P.PLAN_NAME
    FROM CROP_PLAN P
    JOIN FIELD F ON P.FIELD_ID = F.FIELD_ID
    JOIN ITEM I ON P.ITEM_ID = I.ITEM_ID
    JOIN VARIETY V
      ON P.ITEM_ID = V.ITEM_ID
     AND P.VARIETY_ID = V.VARIETY_ID
    WHERE P.YEA = ?{$statusCondition}
    ORDER BY P.PLAN_ID;
");
$stmt->execute([$selectedYear]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ★ マスタ取得 */
$fields   = $dbh->query("SELECT FIELD_ID, FIELD_NAME FROM FIELD ORDER BY FIELD_ID")->fetchAll(PDO::FETCH_ASSOC);
$items    = $dbh->query("SELECT ITEM_ID, ITEM_NAME FROM ITEM ORDER BY ITEM_ID")->fetchAll(PDO::FETCH_ASSOC);
$variety  = $dbh->query("SELECT VARIETY_ID, ITEM_ID, VARIETY_NAME FROM VARIETY ORDER BY VARIETY_ID")->fetchAll(PDO::FETCH_ASSOC);

/* ★ 新規登録（STATUS は必ず 0 = 準備中） */
if (!empty($_POST["new_flag"])) {

    $validVariety = $dbh->prepare('SELECT COUNT(*) FROM VARIETY WHERE ITEM_ID = ? AND VARIETY_ID = ?');
    $validVariety->execute([$_POST['item_id'] ?? null, $_POST['variety_id'] ?? null]);
    if (!(int)$validVariety->fetchColumn()) {
        http_response_code(400);
        exit('選択した品目に属する品種を選択してください。');
    }

    $sql = "INSERT INTO CROP_PLAN
            (FIELD_ID, ITEM_ID, VARIETY_ID, YEA, STATUS, PLAN_NAME)
            VALUES (?, ?, ?, ?, 0, ?)";

    $stmt = $dbh->prepare($sql);
    $stmt->execute([
        $_POST["field_id"],
        $_POST["item_id"],
        $_POST["variety_id"],
        $_POST["yea"],
        $_POST["plan_name"]
    ]);

    header("Location: crop_plan.php?year=" . $selectedYear . "&completed=" . $completed);
    exit;
}

/* ★ 更新 */
if (!empty($_POST["edit_id"])) {

    $sql = "UPDATE CROP_PLAN
            SET FIELD_ID = ?, ITEM_ID = ?, VARIETY_ID = ?, YEA = ?, STATUS = ?, PLAN_NAME = ?
            WHERE PLAN_ID = ?";

    $stmt = $dbh->prepare($sql);
    $stmt->execute([
        $_POST["edit_field_id"],
        $_POST["edit_item_id"],
        $_POST["edit_variety_id"],
        $_POST["edit_yea"],
        $_POST["edit_status"],
        $_POST["edit_plan_name"],
        $_POST["edit_id"]
    ]);

    header("Location: crop_plan.php?year=" . $selectedYear . "&completed=" . $completed);
    exit;
}

/* ★ 削除 */
if (!empty($_GET["delete"])) {
    $stmt = $dbh->prepare("DELETE FROM CROP_PLAN WHERE PLAN_ID = ?");
    $stmt->execute([$_GET["delete"]]);

    header("Location: crop_plan.php?year=" . $selectedYear . "&completed=" . $completed);
    exit;
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#287257">
<title>作付け情報</title>
<link rel="stylesheet" href="css/menu.css">
<link rel="stylesheet" href="css/style.css">
<link rel="stylesheet" href="css/modern.css?v=3">
<script src="js/menu.js" defer></script>
</head>
<body class="menu-fixed">

<div class="header">
  <div class="header-title">作付け情報</div>
  <div class="header-user">ログイン中：<?= htmlspecialchars($_SESSION["user_name"]) ?></div>
</div>

<div class="main">

  <!-- 左ペイン -->
  <?php require __DIR__ . '/includes/navigation.php'; ?>
<!-- 中央ペイン -->
  <div class="center-pane">
<div class="page-heading"><div><div class="eyebrow">CROP PLANS</div><h1>作付け管理</h1><p>圃場と作物をつなぎ、栽培の計画を整えましょう。</p></div></div>

    <div class="modern-card">
      <form method="get" action="crop_plan.php" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
        <label for="filter-year">表示年度</label>
        <select class="filter-select" id="filter-year" name="year" onchange="this.form.submit()">
          <?php foreach ($years as $year): ?>
            <option value="<?= $year ?>" <?= $year === $selectedYear ? 'selected' : '' ?>><?= $year ?>年度</option>
          <?php endforeach; ?>
        </select>
        <label for="filter-completed">終了済みの作付け</label>
        <select class="filter-select" id="filter-completed" name="completed" onchange="this.form.submit()">
          <option value="include" <?= $completed === 'include' ? 'selected' : '' ?>>含む</option>
          <option value="exclude" <?= $completed === 'exclude' ? 'selected' : '' ?>>含まない</option>
        </select>
        <button class="btn-secondary" type="submit">表示</button>
      </form>
    </div>

    <button class="btn-primary" onclick="openNewModal()" style="margin-bottom:20px;">
      新規登録
    </button>

    <div class="modern-card">
      <h2><?= $selectedYear ?>年度の作付け一覧</h2>
      <table>
        <tr>
          <th>ID</th>
          <th>圃場</th>
          <th>品目</th>
          <th>品種</th>
          <th>年度</th>
          <th>状態</th>
          <th>名称</th>
          <th>編集</th>
          <th>削除</th>
        </tr>

        <?php if (!$rows): ?><tr><td colspan="9">表示条件に一致する作付けはありません。</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= $r["PLAN_ID"] ?></td>
          <td><?= $r["FIELD_NAME"] ?></td>
          <td><?= $r["ITEM_NAME"] ?></td>
          <td><?= $r["VARIETY_NAME"] ?></td>
          <td><?= $r["YEA"] ?></td>
          <td><?= $statusName[$r["STATUS"]] ?></td>
          <td><?= htmlspecialchars($r["PLAN_NAME"]) ?></td>
          <td><a href="#" onclick="openEditModal(<?= $r['PLAN_ID'] ?>)">編集</a></td>
          <td><a href="crop_plan.php?year=<?= $selectedYear ?>&amp;completed=<?= $completed ?>&amp;delete=<?= $r['PLAN_ID'] ?>" onclick="return confirm('削除しますか？')">削除</a></td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>

  </div>
</div>

<!-- ★ 新規登録モーダル -->
<div id="new-modal-overlay" class="modal-overlay">
  <div class="modal">
    <h2>新規登録</h2>

    <form method="post">
      <input type="hidden" name="filter_year" value="<?= $selectedYear ?>">
      <input type="hidden" name="filter_completed" value="<?= $completed ?>">
      <input type="hidden" name="new_flag" value="1">

      <!-- ID 入力欄は削除（自動採番） -->

      <div class="form-row">
        <label>圃場</label>
        <select name="field_id">
          <?php foreach ($fields as $f): ?>
            <option value="<?= $f["FIELD_ID"] ?>"><?= $f["FIELD_NAME"] ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-row">
        <label>品目</label>
        <select name="item_id" id="new_item_id" onchange="loadVariety(this.value)" required>
          <?php foreach ($items as $i): ?>
            <option value="<?= $i["ITEM_ID"] ?>"><?= $i["ITEM_NAME"] ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-row">
        <label>品種</label>
        <select name="variety_id" id="variety_select" required>
          <option value="">品種を選択してください</option>
        </select>
      </div>

      <div class="form-row"><label>年度</label><input type="number" name="yea" value="<?= $selectedYear ?>" required></div>

      <div class="form-row"><label>作付け名称（任意）</label><input type="text" name="plan_name"></div>

      <div class="modal-buttons">
        <button class="btn-primary" type="submit">登録</button>
        <button class="btn-secondary" type="button" onclick="closeNewModal()">閉じる</button>
      </div>
    </form>
  </div>
</div>

<!-- ★ 編集モーダル -->
<div id="edit-modal-overlay" class="modal-overlay">
  <div class="modal">
    <h2>編集</h2>

    <form method="post">
      <input type="hidden" name="filter_year" value="<?= $selectedYear ?>">
      <input type="hidden" name="filter_completed" value="<?= $completed ?>">
      <div class="form-row"><label>ID</label><input type="number" name="edit_id" id="edit_id" readonly></div>

      <div class="form-row">
        <label>圃場</label>
        <select name="edit_field_id" id="edit_field_id">
          <?php foreach ($fields as $f): ?>
            <option value="<?= $f["FIELD_ID"] ?>"><?= $f["FIELD_NAME"] ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-row">
        <label>品目</label>
        <select name="edit_item_id" id="edit_item_id" onchange="loadEditVariety(this.value)">
          <?php foreach ($items as $i): ?>
            <option value="<?= $i["ITEM_ID"] ?>"><?= $i["ITEM_NAME"] ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-row">
        <label>品種</label>
        <select name="edit_variety_id" id="edit_variety_id">
          <?php foreach ($variety as $v): ?>
            <option value="<?= $v["VARIETY_ID"] ?>"><?= $v["VARIETY_NAME"] ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-row"><label>年度</label><input type="number" name="edit_yea" id="edit_yea"></div>

      <div class="form-row">
        <label>状態</label>
        <select name="edit_status" id="edit_status">
          <?php foreach ($statusName as $key => $label): ?>
            <option value="<?= $key ?>"><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-row"><label>作付け名称</label><input type="text" name="edit_plan_name" id="edit_plan_name"></div>

      <div class="modal-buttons">
        <button class="btn-primary" type="submit">更新</button>
        <button class="btn-danger" type="button" onclick="deletePlan()">削除</button>
        <button class="btn-secondary" type="button" onclick="closeEditModal()">閉じる</button>
      </div>
    </form>
  </div>
</div>

<script>
function openNewModal() {
    loadVariety(document.getElementById("new_item_id").value);
    document.getElementById("new-modal-overlay").style.display = "flex";
}
function closeNewModal() {
    document.getElementById("new-modal-overlay").style.display = "none";
}

function openEditModal(id) {
    fetch("crop_plan_edit_api.php?id=" + id)
        .then(res => res.json())
        .then(data => {

            document.getElementById("edit_id").value = data.PLAN_ID;
            document.getElementById("edit_field_id").value = data.FIELD_ID;
            document.getElementById("edit_item_id").value = data.ITEM_ID;

            loadEditVariety(data.ITEM_ID);
            document.getElementById("edit_variety_id").value = data.VARIETY_ID;

            document.getElementById("edit_yea").value = data.YEA;
            document.getElementById("edit_status").value = data.STATUS;
            document.getElementById("edit_plan_name").value = data.PLAN_NAME || "";

            document.getElementById("edit-modal-overlay").style.display = "flex";
        });
}

function closeEditModal() {
    document.getElementById("edit-modal-overlay").style.display = "none";
}

function deletePlan() {
    const id = document.getElementById("edit_id").value;
    if (!confirm("削除しますか？")) return;
    location.href = "crop_plan.php?year=<?= $selectedYear ?>&completed=<?= $completed ?>&delete=" + id;
}

/* 品種絞り込み（新規登録） */
function loadVariety(itemId) {
    const select = document.getElementById("variety_select");
    select.innerHTML = "";

    <?php foreach ($variety as $v): ?>
        if (itemId == <?= $v["ITEM_ID"] ?>) {
            const opt = document.createElement("option");
            opt.value = <?= $v["VARIETY_ID"] ?>;
            opt.textContent = <?= json_encode($v['VARIETY_NAME'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            select.appendChild(opt);
        }
    <?php endforeach; ?>
    if (!select.options.length) {
        select.add(new Option('この品目には品種が登録されていません', ''));
    }
}

/* 品種絞り込み（編集） */
function loadEditVariety(itemId) {
    const select = document.getElementById("edit_variety_id");
    select.innerHTML = "";

    <?php foreach ($variety as $v): ?>
        if (itemId == <?= $v["ITEM_ID"] ?>) {
            const opt = document.createElement("option");
            opt.value = <?= $v["VARIETY_ID"] ?>;
            opt.textContent = <?= json_encode($v['VARIETY_NAME'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            select.appendChild(opt);
        }
    <?php endforeach; ?>
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
