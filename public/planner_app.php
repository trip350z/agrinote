<?php
require_once __DIR__.'/includes/session.php';
require_once __DIR__ . '/../config/db.php';
enforceDatabaseSessionEpoch();
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }
header('Cache-Control: no-store, private');
header('X-Frame-Options: SAMEORIGIN');
$_SESSION['planner_csrf'] ??= bin2hex(random_bytes(32));
?>
<!doctype html>
<html lang="ja">
<head>
<base href="planner-assets/">
<meta name="planner-csrf" content="<?= htmlspecialchars($_SESSION['planner_csrf'], ENT_QUOTES, 'UTF-8') ?>">
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>野菜栽培プランナー | 静岡県東部</title>
<meta name="description" content="白ネギ・玉ねぎ・トウモロコシ・キャベツ・ブロッコリー・人参・ジャガイモ・大根・ナス・ピーマン・白菜の作業予定をガントチャートで作成。日付編集・CSV保存・印刷に対応。">
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%230e4e3d'/%3E%3Cpath d='M8 9h4v15H8zm6-3h4v18h-4zm6 6h4v12h-4z' fill='%23ddf69b'/%3E%3C/svg%3E">
<link rel="stylesheet" href="style.css">
</head>
<body>
<header class="topbar"><div class="brand"><span class="brand-mark" aria-hidden="true">▥</span>野菜栽培プランナー</div><span class="top-note">栽培工程から、作業を見通す</span><p><a href="../cultivation_planner.php" target="_top">作業日報アプリに戻る</a></p></header>
<main>
<section class="intro"><div><span class="eyebrow">CROP PLANNER / 静岡県東部</span><h1>育てる野菜から、作業を見通す。</h1><p>品目と作型を選んで、播種・定植・植付から収穫までを計画。</p></div><span class="region-badge">静岡県東部・平地を想定</span></section>
<section class="setup" aria-label="予定の作成">
<form id="plan-form"><label for="vegetable">育てる作物<select id="vegetable" required><option value="">選択してください</option><option value="negi">白ネギ</option><option value="onion">玉ねぎ</option><option value="corn">トウモロコシ</option><option value="cabbage">キャベツ</option><option value="broccoli">ブロッコリー</option><option value="carrot">人参</option><option value="potato">ジャガイモ</option><option value="daikon">大根</option><option value="eggplant">ナス</option><option value="pepper">ピーマン</option><option value="hakusai">白菜</option></select></label><div class="template"><label for="crop-type">基準にする作型<select id="crop-type" required></select></label></div><label for="sowing"><span id="date-label">播種日</span><input id="sowing" type="date" min="2000-01-01" max="2095-12-31" required></label><button class="primary" type="submit">予定を作成</button></form>
<div class="profile-help"><p id="profile-hint" class="small"></p><button type="button" id="example-date" class="subtle">日付例を入力</button></div>
<button id="edit-template" type="button" hidden>参考工程を保存・編集</button><button id="open-ai-create" type="button">AIで新しい栽培スケジュールを作成</button><button id="open-ai-settings" type="button" hidden>AI設定</button><p id="ai-connection-status" class="small" role="status"></p><p id="template-load-status" class="small" role="status"></p>
<p id="error" role="alert" hidden></p>
<p id="pending-note" class="pending-note" hidden>入力条件が変わっています。下の表・DB保存・CSV・印刷は作成済みの予定です。「予定を作成」で反映してください。</p>
<p class="setup-note">基準日からの日数で計算する仮予定です。品種や生育に合わせて日付を編集できます。再作成すると編集した日付は初期値に戻ります。</p>
</section>
<section id="saved-plans" class="setup saved-plans" hidden aria-label="共有予定の保存">
<label for="plan-title">予定名<input id="plan-title" type="text" maxlength="120" placeholder="例：2027年 春の白ネギ・東の畑"></label>
<div class="actions"><button id="save-plan" class="primary" type="button">保存</button><button id="save-copy" type="button">別の予定として保存</button><button id="send-to-schedule" type="button">日報の作業予定に取り込む</button><button id="browse-plans" type="button">保存した予定を開く</button></div>
<p id="save-status" role="status">まだ保存していません。保存した予定は全ユーザーで共有します。</p>
</section>
<section id="plan-overview" hidden class="overview" aria-label="主要な予定"><div><span id="seed-label">基準播種日</span><strong id="seed-summary"></strong></div><div><span id="milestone-label">定植予定</span><strong id="plant-summary"></strong></div><div><span>収穫開始予定</span><strong id="harvest-summary"></strong></div><div><span>作業数</span><strong><span id="task-count"></span> <small>作業</small></strong></div></section>
<div id="season-warning" class="warning" hidden></div>
<p id="profile-note" class="setup-note"></p>
<section id="plan-workspace" hidden class="workspace" aria-labelledby="chart-title">
<div class="workspace-head"><div><h2 id="chart-title">作業ガントチャート</h2><p id="plan-range" class="small"></p></div><div class="actions"><button id="delay-planting" type="button">作業日程を調整</button><button id="csv" type="button">CSVを保存</button><button id="print" type="button">印刷</button></div></div>
<div class="chart-controls" aria-label="チャートの表示期間">
<label for="chart-layout">行の表示<select id="chart-layout"><option value="tasks">作業別表示</option><option value="single">1行表示</option></select></label>
<label for="chart-view">表示<select id="chart-view"><option value="all">予定全体</option><option value="month">月表示</option><option value="year">年間表示</option></select></label>
<button id="chart-prev" type="button" disabled aria-label="前の表示期間">前へ</button>
<label id="chart-month-label" for="chart-month" hidden>表示月<input id="chart-month" type="month" min="2000-01" max="2100-12"></label>
<label id="chart-year-label" for="chart-year" hidden>表示年<input id="chart-year" type="number" min="2000" max="2100" step="1"></label>
<button id="chart-next" type="button" disabled aria-label="次の表示期間">次へ</button>
</div><p id="chart-period" class="chart-period" aria-live="polite"></p>
<div class="legend"><span><i class="swatch cultivation"></i>栽培</span><span><i class="swatch weeding"></i>除草</span><span><i class="swatch protection"></i>防除</span><span><i class="swatch harvest"></i>収穫</span><span class="small">斜線：確認・必要時実施</span></div>
<div class="gantt-scroll" tabindex="0" role="region" aria-label="作業を選択して日付を変更。横にスクロールできます"><div id="gantt"></div></div>
<div id="single-task-legend" class="single-task-legend" hidden aria-label="作業ごとの色と日付編集"></div><p class="chart-note">1行表示は全作業をまとめ、重なる期間は行内で段を分けます。番号と色付きの作業名から日付を編集できます。月・年間表示の帯は表示期間内の部分だけを表示します。CSVは全期間、印刷は選択中の表示期間です。月内の点線は11日・21日（上旬・中旬・下旬の区切り）です。区分の見出しで折りたたみ、作業名で日付を変更できます。印刷・CSVには全作業を含みます。狭い画面では表を横にスクロールできます。防除の帯は判断・巡回の期間で、連続散布を意味しません。</p>
</section>
<p class="regional-note">栽培工程の地域・品種・作型を確認し、標高や霜の状況に合わせて播種・定植・収穫期を調整してください。日数は計画用の仮設定です。種袋の適期・品種・実際の生育を優先します。</p>
<footer><div id="sources" aria-label="作型・管理の参考"></div><p class="small">一度に1つの予定を編集します。ログイン後は名前を付けて共有DBに保存・読み出しできます。保存していない変更は再読み込みで失われます。CSVへの書き出しも利用できます。</p><div class="footer-logo"><span class="app-version" aria-label="ソフトウェアバージョン 1.0.0">Ver. 1.0.0</span><img src="164_SYSTEMS.svg" alt="164 SYSTEMS" width="72" height="43"></div></footer>
</main>
<dialog id="edit-dialog" aria-labelledby="edit-title"><form id="edit-form"><div class="dialog-head"><span id="edit-category" class="eyebrow"></span><button type="button" id="close-dialog" aria-label="閉じる">閉じる</button></div><h2 id="edit-title"></h2><p id="edit-condition"></p><p id="edit-note" class="small"></p><div class="date-pair"><label for="edit-start">開始日<input id="edit-start" type="date" min="2000-01-01" max="2100-12-31" required></label><label for="edit-end">終了日<input id="edit-end" type="date" min="2000-01-01" max="2100-12-31" required></label></div><p id="edit-error" role="alert" hidden></p><div class="dialog-actions"><button class="primary" type="submit">日付を更新</button></div></form></dialog>
<dialog id="delay-dialog" aria-labelledby="delay-title"><form id="delay-form"><div class="dialog-head"><h2 id="delay-title">作業日程を調整</h2><button id="close-delay" type="button">閉じる</button></div>
<label for="delay-anchor">日程を調整する基準作業<select id="delay-anchor" required></select></label><p id="delay-current"></p><label for="delay-date">変更後の作業開始日<input id="delay-date" type="date" min="2000-01-01" max="2100-12-31" required></label>
<p class="small">早い日付なら前倒し、遅い日付なら後ろへ移動します。基準作業と選択した作業の期間を保ち、同じ日数だけ移動します。基準作業より前に始まる作業と、作成時の基準日は維持します。実施済みの作業は選択を外してください。収穫は初期状態では移動しません。</p>
<div id="delay-tasks"></div><p id="delay-preview" role="status"></p><p class="small">収穫時期は作業日程の変更に比例するとは限りません。移動後も仮予定として生育に合わせて見直してください。</p><p id="delay-error" role="alert" hidden></p><button class="primary" type="submit">選択した予定に反映</button></form></dialog>
<dialog id="plans-dialog" aria-labelledby="plans-heading"><div class="dialog-head"><h2 id="plans-heading">共有の保存予定</h2><button id="close-plans" type="button">閉じる</button></div><p id="list-status" role="status"></p><p class="small">比較する予定にチェックを入れてください（2〜10件）。名前のボタンでは1件を編集用に開きます。</p><div class="compare-actions"><button id="compare-plans" type="button" disabled>選択した予定を比較</button><span id="compare-count" role="status">0件選択</span></div><div id="plans-list"></div><button id="more-plans" type="button" hidden>次の50件</button></dialog>
<dialog id="compare-dialog" aria-labelledby="compare-title"><div class="dialog-head"><h2 id="compare-title">保存予定の比較</h2><div class="actions"><button id="print-compare" type="button">比較を印刷</button><button id="close-compare" type="button">一覧に戻る</button></div></div><p class="small">保存済みの内容を比較しています。画面の未保存の変更は含みません。同じ作業名は同じ色です。期間が重なる作業は行内で段を分けます。</p><p id="compare-period"></p><div class="compare-scroll" tabindex="0" role="region" aria-label="保存予定の比較チャート。横にスクロールできます"><div id="compare-chart"></div></div><div id="compare-details"></div></dialog>
<dialog id="template-dialog" aria-labelledby="template-heading"><form id="template-form"><div class="dialog-head"><h2 id="template-heading">参考工程の編集</h2><button id="close-template" type="button">閉じる</button></div>
<p id="template-context"></p><p class="small">全ユーザー共通の作型テンプレートです。保存後に新しく作成する予定に反映します。編集中・保存済みの予定は変更しません。日数は基準日を0日として入力し、準備作業には負の値も使えます。</p>
<div class="template-fields"><label>作型名<input id="tpl-name" maxlength="120" required></label><label>適期の月（カンマ区切り）<input id="tpl-months" placeholder="6,7" required></label><label>日付例（MM-DD）<input id="tpl-example" maxlength="5" required></label><label>主要予定の見出し<input id="tpl-milestone-label" maxlength="120" required></label></div>
<label>作型の説明<textarea id="tpl-hint" maxlength="1000"></textarea></label><label>注意事項<textarea id="tpl-note" maxlength="3000"></textarea></label>
<div id="template-task-list"></div><button id="add-template-task" type="button">工程を追加</button>
<div class="template-fields"><label>主要予定に使う工程<select id="tpl-milestone" required></select></label><label>収穫開始に使う工程<select id="tpl-harvest" required></select></label></div>
<div id="template-sources" class="small"></div><label id="ai-review-label" hidden><input id="ai-reviewed" type="checkbox"><span id="ai-review-text">出典と工程の内容を確認しました</span></label><p id="template-status" role="status"></p><button id="save-template" class="primary" type="submit">工程をDBに保存</button></form></dialog>
<dialog id="ai-create-dialog" aria-labelledby="ai-create-heading"><form id="ai-create-form"><div class="dialog-head"><h2 id="ai-create-heading">AIで栽培スケジュールを作成</h2><button id="close-ai-create" type="button">閉じる</button></div>
<p>地域や品種に合う栽培情報を検索して、出典付きの工程案を作成します。作成後に内容を確認・編集してからDBに登録できます。</p>
<div class="template-fields"><label>登録先<select id="ai-crop"></select></label><label>品目名<input id="ai-crop-name" maxlength="120" required></label><label>基準日<select id="ai-date-label"><option>播種日</option><option>定植日</option><option>植付日</option></select></label><label>地域<input id="ai-region" maxlength="200" value="静岡県東部・平地" required></label><label>品種（任意）<input id="ai-variety" maxlength="120"></label><label>作型名<input id="ai-profile-name" maxlength="120" placeholder="例：露地・春まき夏どり" required></label></div>
<label>栽培条件・希望する時期・参考情報<textarea id="ai-conditions" maxlength="2000" placeholder="露地栽培、播種は3月、収穫は6月希望など"></textarea></label>
<p class="small"><span id="ai-generation-notice">入力内容を選択したAIに送信します。API・検索の利用料金は接続先の契約によります。生成案は地域・品種・実際の生育に合わせて確認してください。</span></p><p id="ai-create-status" role="status"></p><button id="ai-generate" class="primary" type="submit" disabled>情報を検索して工程案を作成</button></form></dialog>
<dialog id="ai-settings-dialog" aria-labelledby="ai-settings-heading"><form id="ai-settings-form"><div class="dialog-head"><h2 id="ai-settings-heading">AI接続設定</h2><button id="close-ai-settings" type="button">閉じる</button></div><label>AIサービス<select id="ai-provider"><option value="openai">OpenAI</option><option value="gemini">Gemini（Google）</option></select></label><label>APIキー<input id="ai-api-key" type="password" autocomplete="new-password" maxlength="300" placeholder="登録済みの場合、空欄で維持"></label><label>モデル<input id="ai-model" maxlength="100" value="gpt-5-mini" required></label><label>検索サービス<select id="ai-search-provider"><option value="none">検索なし（出典未確認の参考案）</option><option value="tavily">Tavily（基本検索を1回使用）</option><option value="google">Google検索（Gemini）</option><option value="openai">OpenAI標準検索</option></select></label><label>Tavily APIキー<input id="ai-tavily-key" type="password" autocomplete="new-password" maxlength="300" placeholder="登録済みの場合、空欄で維持"></label><p id="ai-tavily-status" class="small"></p><p class="small">Gemini＋Tavilyでは、Tavilyの検索結果を使って工程案を作成します。基本検索を1回だけ実行し、自動再試行や上位検索は行いません。両サービスの無料枠・課金設定を確認してください。検索なしも選べます。キーは非公開保存し、再表示しません。</p><p><a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener noreferrer">Google AI StudioでGeminiのAPIキーを作成</a> ／ <a href="https://app.tavily.com/" target="_blank" rel="noopener noreferrer">TavilyのAPIキーを作成</a></p><p id="ai-settings-status" role="status"></p><button id="save-ai-settings" class="primary" type="submit">設定を保存</button></form></dialog>
<div id="status" class="sr-only" aria-live="polite"></div>
<script src="../planner_catalog.php"></script><script src="schedule.js"></script><script src="app.js"></script><script src="storage.js"></script><script src="templates.js"></script><script src="ai.js"></script>
</body></html>
