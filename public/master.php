<?php
require_once __DIR__.'/includes/session.php';

/* ★ ログインチェック（必須） */
if (empty($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/../config/db.php';
$dbh = getDB();

ini_set('display_errors', 0);
error_reporting(E_ALL);

$master = $_GET["m"] ?? "field";

/* マスタ定義（ID手入力対応版） */
$masters = [
    "field" => [
        "title" => "圃場マスタ",
        "table" => "FIELD",
        "columns" => ["FIELD_ID", "FIELD_NAME", "LENGTH_X", "LENGTH_Y"],
        "labels"  => ["ID", "圃場名", "縦の長さ", "横の長さ"],
        "insert" => "INSERT INTO FIELD (FIELD_ID, FIELD_NAME, LENGTH_X, LENGTH_Y) VALUES (?, ?, ?, ?)",
        "update" => "UPDATE FIELD SET FIELD_NAME = ?, LENGTH_X = ?, LENGTH_Y = ? WHERE FIELD_ID = ?"
    ],
    "item" => [
        "title" => "品目マスタ",
        "table" => "ITEM",
        "columns" => ["ITEM_ID", "ITEM_NAME"],
        "labels"  => ["品目ID", "品目名"],
        "insert" => "INSERT INTO ITEM (ITEM_ID, ITEM_NAME) VALUES (?, ?)",
        "update" => "UPDATE ITEM SET ITEM_NAME = ? WHERE ITEM_ID = ?"
    ],
    "variety" => [
        "title" => "品種マスタ",
        "table" => "VARIETY",
        "columns" => ["VARIETY_ID", "ITEM_NAME", "VARIETY_NAME"],
        "labels"  => ["品種ID", "品目名", "品種名"],
        "insert" => "INSERT INTO VARIETY (VARIETY_ID, ITEM_ID, VARIETY_NAME) VALUES (?, ?, ?)",
        "update" => "UPDATE VARIETY SET ITEM_ID = ?, VARIETY_NAME = ? WHERE VARIETY_ID = ? AND ITEM_ID = ?"
    ],
    "work" => [
        "title" => "作業内容マスタ",
        "table" => "WORK_MASTER",
        "columns" => ["WORK_ID", "WORK_NAME"],
        "labels"  => ["作業ID", "作業名"],
        "insert" => "INSERT INTO WORK_MASTER (WORK_ID, WORK_NAME) VALUES (?, ?)",
        "update" => "UPDATE WORK_MASTER SET WORK_NAME = ? WHERE WORK_ID = ?"
    ],
    "fertilizer" => [
        "title" => "肥料マスタ",
        "table" => "FERTILIZER",
        "columns" => ["FERTILIZER_ID", "FERTILIZER_NAME", "DILUTION", "UNIT"],
        "labels"  => ["肥料ID", "肥料名", "希釈倍率", "単位"],
        "insert" => "INSERT INTO FERTILIZER (FERTILIZER_ID, FERTILIZER_NAME, DILUTION, UNIT) VALUES (?, ?, ?, ?)",
        "update" => "UPDATE FERTILIZER SET FERTILIZER_NAME = ?, DILUTION = ?, UNIT = ? WHERE FERTILIZER_ID = ?"
    ],
    "pesticide" => [
        "title" => "農薬マスタ",
        "table" => "PESTICIDE",
        "columns" => ["PESTICIDE_ID", "PESTICIDE_NAME", "DILUTION", "UNIT"],
        "labels"  => ["農薬ID", "農薬名", "希釈倍率", "単位"],
        "insert" => "INSERT INTO PESTICIDE (PESTICIDE_ID, PESTICIDE_NAME, DILUTION, UNIT) VALUES (?, ?, ?, ?)",
        "update" => "UPDATE PESTICIDE SET PESTICIDE_NAME = ?, DILUTION = ?, UNIT = ? WHERE PESTICIDE_ID = ?"
    ],
    "weed" => [
        "title" => "除草剤マスタ",
        "table" => "WEED_KILLER",
        "columns" => ["WEED_ID", "WEED_NAME", "DILUTION", "UNIT"],
        "labels"  => ["除草剤ID", "除草剤名", "希釈倍率", "単位"],
        "insert" => "INSERT INTO WEED_KILLER (WEED_ID, WEED_NAME, DILUTION, UNIT) VALUES (?, ?, ?, ?)",
        "update" => "UPDATE WEED_KILLER SET WEED_NAME = ?, DILUTION = ?, UNIT = ? WHERE WEED_ID = ?"
    ]
];

if (!isset($masters[$master])) { http_response_code(400); exit('マスタの指定が不正です。'); }
$current = $masters[$master];
$masterError = $_SESSION['master_error'] ?? '';
unset($_SESSION['master_error']);
try {
if ($master === 'variety' && (!empty($_POST['edit_id']) || !empty($_GET['delete']))) {
    $sourceItem = $_POST['original_item_id'] ?? $_GET['item_id'] ?? null;
    if (!is_scalar($sourceItem) || !preg_match('/^[0-9]+$/', (string)$sourceItem)) {
        throw new InvalidArgumentException('品目の情報が不足しています。一覧を再読み込みして操作してください。');
    }
}


/* 新規登録 */
if (!empty($_POST["new_flag"])) {
    $stmt = $dbh->prepare($current["insert"]);

    if ($master === "field") {
        $stmt->execute([$_POST["id"], $_POST["name"], $_POST["x"], $_POST["y"]]);
    } elseif ($master === "variety") {
        $stmt->execute([$_POST["id"], $_POST["item_id"], $_POST["name"]]);
    } elseif ($master === "fertilizer" || $master === "pesticide" || $master === "weed") {
        $stmt->execute([$_POST["id"], $_POST["name"], $_POST["dilution"], $_POST["unit"]]);
    } else {
        $stmt->execute([$_POST["id"], $_POST["name"]]);
    }

    header("Location: master.php?m={$master}");
    exit;
}

/* 更新 */
if (!empty($_POST["edit_id"])) {
    $stmt = $dbh->prepare($current["update"]);

    if ($master === "field") {
        $stmt->execute([$_POST["edit_name"], $_POST["edit_x"], $_POST["edit_y"], $_POST["edit_id"]]);
    } elseif ($master === "variety") {
        // 使用中の品種の所属を変更すると作付けとの対応が失われるため変更を止める。
        if ((string)$_POST['edit_item_id'] !== (string)$sourceItem) {
            $used = $dbh->prepare('SELECT COUNT(*) FROM CROP_PLAN WHERE ITEM_ID = ? AND VARIETY_ID = ?');
            $used->execute([$sourceItem, $_POST['edit_id']]);
            if ((int)$used->fetchColumn() > 0) throw new InvalidArgumentException('作付けで使用中の品種は品目を変更できません。品種名は変更できます。');
        }
        $stmt->execute([$_POST["edit_item_id"], $_POST["edit_name"], $_POST["edit_id"], $sourceItem]);
    } elseif ($master === "fertilizer" || $master === "pesticide" || $master === "weed") {
        $stmt->execute([$_POST["edit_name"], $_POST["edit_dilution"], $_POST["edit_unit"], $_POST["edit_id"]]);
    } else {
        $stmt->execute([$_POST["edit_name"], $_POST["edit_id"]]);
    }

    header("Location: master.php?m={$master}");
    exit;
}

/* 削除 */
if (!empty($_GET["delete"])) {
    $pk = $current["columns"][0];
    if ($master === 'variety') {
        $used = $dbh->prepare('SELECT COUNT(*) FROM CROP_PLAN WHERE ITEM_ID = ? AND VARIETY_ID = ?');
        $used->execute([$sourceItem, $_GET['delete']]);
        if ((int)$used->fetchColumn() > 0) throw new InvalidArgumentException('作付けで使用中の品種は削除できません。');
        $stmt = $dbh->prepare('DELETE FROM VARIETY WHERE VARIETY_ID = ? AND ITEM_ID = ?');
        $stmt->execute([$_GET['delete'], $sourceItem]);
    } else {
        $stmt = $dbh->prepare("DELETE FROM {$current['table']} WHERE {$pk} = ?");
        $stmt->execute([$_GET['delete']]);
    }

    header("Location: master.php?m={$master}");
    exit;
}

} catch (InvalidArgumentException $e) {
    $_SESSION['master_error'] = $e->getMessage();
    header("Location: master.php?m={$master}"); exit;
} catch (PDOException $e) {
    error_log('Master operation failed: ' . $e->getMessage());
    $_SESSION['master_error'] = (strpos($e->getMessage(), '-803') !== false)
        ? ($master === 'variety' ? 'この品目には同じ品種IDが既に登録されています。品目と品種IDを確認してください。' : '同じIDが既に登録されています。IDを確認してください。')
        : '保存・削除できませんでした。関連するデータや入力内容を確認してください。';
    header("Location: master.php?m={$master}"); exit;
}

/* 一覧取得 */
if ($master === "variety") {
    if (!empty($_GET["item_id"])) {
        $stmt = $dbh->prepare("
            SELECT V.VARIETY_ID, V.ITEM_ID, I.ITEM_NAME, V.VARIETY_NAME
            FROM VARIETY V
            JOIN ITEM I ON V.ITEM_ID = I.ITEM_ID
            WHERE V.ITEM_ID = ?
            ORDER BY V.VARIETY_ID
        ");
        $stmt->execute([$_GET["item_id"]]);
    } else {
        $stmt = $dbh->prepare("
            SELECT V.VARIETY_ID, V.ITEM_ID, I.ITEM_NAME, V.VARIETY_NAME
            FROM VARIETY V
            JOIN ITEM I ON V.ITEM_ID = I.ITEM_ID
            ORDER BY V.VARIETY_ID
        ");
        $stmt->execute();
    }
} else {
    $stmt = $dbh->prepare("SELECT * FROM {$current['table']} ORDER BY {$current['columns'][0]}");
    $stmt->execute();
}

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$items = $dbh->query("SELECT ITEM_ID, ITEM_NAME FROM ITEM ORDER BY ITEM_ID")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#287257">
<title><?= $current["title"] ?></title>
<link rel="stylesheet" href="css/menu.css">
<link rel="stylesheet" href="css/style.css">
<link rel="stylesheet" href="css/modern.css?v=3">
<script src="js/menu.js" defer></script>
</head>
<body class="menu-fixed">

<!-- ★ ヘッダー：タイトル＋ログイン中ユーザー名 -->
<div class="header">
  <div class="header-title"><?= $current["title"] ?></div>

  <div class="header-user">
    ログイン中：<?= htmlspecialchars($_SESSION["display_name"] ?? "") ?>
  </div>
</div>

<div class="main">

  <!-- ★ 左ペイン（ログアウト追加） -->
  <?php require __DIR__ . '/includes/navigation.php'; ?>
<!-- ★ 中央ペイン -->
  <div class="center-pane">
<div class="page-heading"><div><div class="eyebrow">MASTER DATA</div><h1>マスタ保守</h1><p>日々の記録に使う圃場・品目・資材を管理します。</p></div></div>

    <?php if ($master === "variety"): ?>
      <div class="modern-card" style="margin-bottom:20px;">
        <h3>品目で絞り込み</h3>
        <form method="get">
          <input type="hidden" name="m" value="variety">
          <select name="item_id" onchange="this.form.submit()" class="filter-select">
            <option value="">すべての品目</option>
            <?php foreach ($items as $i): ?>
              <option value="<?= $i["ITEM_ID"] ?>"
                <?= ($_GET["item_id"] ?? "") == $i["ITEM_ID"] ? "selected" : "" ?>>
                <?= $i["ITEM_NAME"] ?>
              </option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>
    <?php endif; ?>

    <button class="btn-primary" onclick="openNewModal()" style="margin-bottom:20px;">
      新規登録
    </button>

    <?php if ($masterError !== ''): ?><p role="alert"><?= htmlspecialchars($masterError, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <div class="modern-card">
      <h2><?= $current["title"] ?>一覧</h2>
      <table>
        <tr>
          <?php foreach ($current["labels"] as $label): ?>
            <th><?= $label ?></th>
          <?php endforeach; ?>
          <th>編集</th>
          <th>削除</th>
        </tr>

        <?php foreach ($rows as $r): ?>
        <tr>
          <?php foreach ($current["columns"] as $col): ?>
            <td><?= htmlspecialchars($r[$col] ?? "") ?></td>
          <?php endforeach; ?>
          <td><a href="#" onclick="openEditModal(<?= (int)$r[$current['columns'][0]] ?>, <?= $master === 'variety' ? (int)$r['ITEM_ID'] : 'null' ?>)">編集</a></td>
          <td><a href="master.php?m=<?= $master ?>&delete=<?= $r[$current['columns'][0]] ?><?= $master === 'variety' ? '&amp;item_id=' . (int)$r['ITEM_ID'] : '' ?>" onclick="return confirm('削除しますか？')">削除</a></td>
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
      <input type="hidden" name="new_flag" value="1">

      <!-- ★ ID入力欄 -->
      <div class="form-row">
        <label>ID</label>
        <input type="number" name="id" required>
      </div>

      <?php if ($master === "field"): ?>
        <div class="form-row"><label>圃場名</label><input type="text" name="name" required></div>
        <div class="form-row"><label>縦の長さ</label><input type="number" name="x" step="0.1"></div>
        <div class="form-row"><label>横の長さ</label><input type="number" name="y" step="0.1"></div>

      <?php elseif ($master === "variety"): ?>
        <div class="form-row">
          <label>品目</label>
          <select name="item_id">
            <?php foreach ($items as $i): ?>
              <option value="<?= $i["ITEM_ID"] ?>"><?= $i["ITEM_NAME"] ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-row"><label>品種名</label><input type="text" name="name" required></div>

      <?php elseif ($master === "fertilizer"): ?>
        <div class="form-row"><label>肥料名</label><input type="text" name="name" required></div>
        <div class="form-row"><label>希釈倍率</label><input type="number" name="dilution" placeholder="液肥のみ"></div>
        <div class="form-row">
          <label>単位</label>
          <select name="unit">
            <option value="kg">kg</option>
            <option value="g">g</option>
            <option value="L">L</option>
            <option value="ml">ml</option>
          </select>
        </div>

      <?php elseif ($master === "pesticide" || $master === "weed"): ?>
        <div class="form-row"><label><?= $current["labels"][1] ?></label><input type="text" name="name" required></div>
        <div class="form-row"><label>希釈倍率</label><input type="number" name="dilution"></div>
        <div class="form-row">
          <label>単位</label>
          <select name="unit">
            <option value="ml">ml</option>
            <option value="g">g</option>
          </select>
        </div>

      <?php else: ?>
        <div class="form-row"><label>名称</label><input type="text" name="name" required></div>
      <?php endif; ?>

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

      <input type="hidden" name="original_item_id" id="original_item_id">
      <!-- ★ ID（readonly） -->
      <div class="form-row">
        <label>ID</label>
        <input type="number" name="edit_id" id="edit_id" readonly>
      </div>

      <!-- JavaScriptで動的生成されるフォーム項目 -->
      <div id="edit_form_fields"></div>

      <div class="modal-buttons">
        <button class="btn-primary" type="submit">更新</button>
        <button class="btn-danger" type="button" onclick="deleteMaster()">削除</button>
        <button class="btn-secondary" type="button" onclick="closeEditModal()">閉じる</button>
      </div>
    </form>
  </div>
</div>

<script>
function openNewModal() {
    document.getElementById("new-modal-overlay").style.display = "flex";
}
function closeNewModal() {
    document.getElementById("new-modal-overlay").style.display = "none";
}

function openEditModal(id, itemId = null) {
    fetch("master_edit_api.php?m=<?= $master ?>&id=" + encodeURIComponent(id) + (itemId === null ? '' : '&item_id=' + encodeURIComponent(itemId)))
        .then(async res => { const data = await res.json(); if (!res.ok || data.error) throw new Error(data.error || '読み込みに失敗しました。'); return data; })
        .then(data => {

            // ★ IDセット（readonly）
            document.getElementById("edit_id").value = data[<?= json_encode($current['columns'][0]) ?>];
            document.getElementById("original_item_id").value = data.ITEM_ID ?? '';

            let html = "";

            <?php if ($master === "field"): ?>
                html += `
                  <div class="form-row"><label>圃場名</label>
                    <input type="text" name="edit_name" value="${data.FIELD_NAME || ''}">
                  </div>
                  <div class="form-row"><label>縦の長さ</label>
                    <input type="number" name="edit_x" value="${data.LENGTH_X || ''}">
                  </div>
                  <div class="form-row"><label>横の長さ</label>
                    <input type="number" name="edit_y" value="${data.LENGTH_Y || ''}">
                  </div>
                `;
            <?php elseif ($master === "variety"): ?>
                html += `
                  <div class="form-row">
                    <label>品目</label>
                    <select name="edit_item_id">
                      <?php foreach ($items as $i): ?>
                        <option value="<?= $i["ITEM_ID"] ?>"
                          ${data.ITEM_ID == <?= $i["ITEM_ID"] ?> ? "selected" : ""}>
                          <?= $i["ITEM_NAME"] ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="form-row"><label>品種名</label>
                    <input type="text" name="edit_name" value="${data.VARIETY_NAME || ''}">
                  </div>
                `;
            <?php elseif ($master === "fertilizer"): ?>
                html += `
                  <div class="form-row"><label>肥料名</label>
                    <input type="text" name="edit_name" value="${data.FERTILIZER_NAME || ''}">
                  </div>
                  <div class="form-row"><label>希釈倍率</label>
                    <input type="number" name="edit_dilution" value="${data.DILUTION || ''}">
                  </div>
                  <div class="form-row"><label>単位</label>
                    <select name="edit_unit">
                      <option value="kg" ${data.UNIT === "kg" ? "selected" : ""}>kg</option>
                      <option value="g" ${data.UNIT === "g" ? "selected" : ""}>g</option>
                      <option value="L" ${data.UNIT === "L" ? "selected" : ""}>L</option>
                      <option value="ml" ${data.UNIT === "ml" ? "selected" : ""}>ml</option>
                    </select>
                  </div>
                `;
            <?php elseif ($master === "pesticide" || $master === "weed"): ?>
                const nameKey = "<?= $master === 'pesticide' ? 'PESTICIDE_NAME' : 'WEED_NAME' ?>";
                const labelName = "<?= $current['labels'][1] ?>";
                html += `
                  <div class="form-row"><label>${labelName}</label>
                    <input type="text" name="edit_name" value="${data[nameKey] || ''}">
                  </div>
                  <div class="form-row"><label>希釈倍率</label>
                    <input type="number" name="edit_dilution" value="${data.DILUTION || ''}">
                  </div>
                  <div class="form-row"><label>単位</label>
                    <select name="edit_unit">
                      <option value="ml" ${data.UNIT === "ml" ? "selected" : ""}>ml</option>
                      <option value="g" ${data.UNIT === "g" ? "selected" : ""}>g</option>
                    </select>
                  </div>
                `;
            <?php else: ?>
                const keys = Object.keys(data);
                const nameKey = keys[1];
                html += `
                  <div class="form-row"><label>名称</label>
                    <input type="text" name="edit_name" value="${data[nameKey] || ''}">
                  </div>
                `;
            <?php endif; ?>

            document.getElementById("edit_form_fields").innerHTML = html;
            document.getElementById("edit-modal-overlay").style.display = "flex";
        }).catch(error => alert(error.message));
}

function closeEditModal() {
    document.getElementById("edit-modal-overlay").style.display = "none";
}

function deleteMaster() {
    const id = document.getElementById("edit_id").value;
    if (!confirm("削除しますか？")) return;
    location.href = "master.php?m=<?= $master ?>&delete=" + encodeURIComponent(id) +
        (<?= json_encode($master === 'variety') ?> ? '&item_id=' + encodeURIComponent(document.getElementById('original_item_id').value) : '');
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
