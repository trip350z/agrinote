<?php
require_once __DIR__.'/includes/session.php';
require_once __DIR__ . '/../config/db.php';
enforceDatabaseSessionEpoch();
if (empty($_SESSION['user_id'])) {header('Location: login.php');exit;}
header('Cache-Control: no-store, private');
$_SESSION['pesticide_csrf'] ??= bin2hex(random_bytes(32));
?>
<!doctype html><html lang="ja"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="pesticide-csrf" content="<?= htmlspecialchars($_SESSION['pesticide_csrf'],ENT_QUOTES,'UTF-8') ?>">
<title>農薬検索 - AgriNote</title><link rel="icon" href="favicon.ico"><link rel="stylesheet" href="css/menu.css"><link rel="stylesheet" href="css/style.css"><link rel="stylesheet" href="css/modern.css?v=3"><link rel="stylesheet" href="css/pesticides.css"><script src="js/menu.js" defer></script><script src="js/pesticides.js" defer></script><script src="js/pesticide-update.js" defer></script></head>
<body class="menu-fixed"><header class="header"><span class="header-title">農薬検索</span><span class="header-user"><?= htmlspecialchars($_SESSION['display_name'] ?? '',ENT_QUOTES,'UTF-8') ?></span></header>
<div class="main"><?php require __DIR__.'/includes/navigation.php'; ?><main class="center-pane"><div class="page-heading"><div><div class="eyebrow">PESTICIDE SEARCH</div><h1>農薬登録検索</h1><p>農薬名・作物名・用途から、登録されている使用条件を確認できます。</p></div></div>
<section class="modern-card pesticide-data"><h2>農薬データ</h2><p id="pesticide-data-status" role="status">データの収録状況を確認しています…</p><a href="https://www.acis.famic.go.jp/ddata/index2.htm" target="_blank" rel="noopener noreferrer">FAMICの公式配布ページ</a>
<?php if (($_SESSION['role'] ?? '') === 'ADMIN'): ?><div class="pesticide-update-actions"><button id="pesticide-update" class="btn-primary" type="button">最新データを取得して更新</button></div><p class="small">公式CSVを取得・検証してから反映します。更新中も現在のデータで検索できます。</p><?php endif; ?>
<p id="pesticide-update-status" role="status"></p></section>
<section class="pesticide-app">
<form id="filters">
<label>農薬名<input name="name" maxlength="200" placeholder="例 金鳥除虫菊"></label>
<label>作物名（すべてに適用のある農薬）<input name="crop" maxlength="200" placeholder="例 きゅうり、なす" aria-describedby="crop-help">
<span id="crop-help">複数の場合は登録上の作物名を「、」かカンマで区切ります。</span></label>
<label>病害虫・雑草名<input name="target" maxlength="200" placeholder="例 アブラムシ"></label>
<label>用途<select name="usage">
<option value="">すべて</option>
<option>除草剤</option>
<option>殺虫剤</option>
<option>殺菌剤</option>
</select></label>
<label>登録番号<input name="number" inputmode="numeric" maxlength="10" placeholder="例 52"></label>
<div class="actions"><button type="submit">検索</button><button type="reset">クリア</button></div>
</form>
<p id="status" role="status"></p>
<div class="table-wrap" tabindex="0" aria-label="適用情報の検索結果">
<table>
<thead><tr><th scope="col">農薬名・登録番号</th><th scope="col">作物名</th><th scope="col">病害虫・雑草／目的</th><th scope="col">希釈倍数・使用量</th><th scope="col">使用時期・回数</th><th scope="col">詳細</th></tr></thead>
<tbody id="results"></tbody>
</table>
</div>
<nav class="pagination" aria-label="検索結果のページ">
<button id="prev" disabled>前へ</button><span id="page"></span><button id="next" disabled>次へ</button>
</nav>
<p class="note">情報源はFAMICの農薬登録情報です。使用前に最新の登録内容と製品ラベルを確認してください。</p>
<dialog id="details" aria-labelledby="detailTitle">
<div class="dialog-head"><h2 id="detailTitle"></h2><form method="dialog" style="display:block;border:0;padding:0"><button>閉じる</button></form></div>
<div id="detailContent"></div>
</dialog>
<dialog id="master-import-dialog" aria-labelledby="master-import-title"><form id="master-import-form"><div class="dialog-head"><h2 id="master-import-title">日報マスタへ登録</h2><button id="master-import-close" type="button">閉じる</button></div>
<p id="master-import-product"></p><p id="master-import-reference" class="note"></p>
<label>登録先<select id="master-import-target"><option value="pesticide">農薬マスタ</option><option value="weed">除草剤マスタ</option></select></label>
<label>マスタ名（50文字以内）<input id="master-import-name" maxlength="50" required></label>
<label>希釈倍率（任意）<input id="master-import-dilution" type="number" min="1" max="2147483647" step="1" placeholder="使用条件に合わせて入力"></label>
<label>単位<select id="master-import-unit"><option value="">未設定</option><option value="ml">ml</option><option value="g">g</option></select></label>
<p class="note">希釈倍率・単位は、使う作物と製品ラベルに合わせて指定してください。同じ登録番号・同じ名称で登録済みの場合は既存マスタを使用し、設定を上書きしません。</p>
<p id="master-import-status" role="status"></p><button id="master-import-save" type="submit">マスタに登録</button><a id="master-import-link" hidden>登録先のマスタを開く</a></form></dialog></section></main></div><?php require __DIR__.'/includes/footer.php'; ?></body></html>
