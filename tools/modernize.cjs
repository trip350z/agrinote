const fs = require('fs');
for (const name of ['index','crop_plan','master','work_log','user_manage','login']) {
  const file = `public/${name}.php`;
  let s = fs.readFileSync(file,'utf8');
  if (!s.includes('name="viewport"')) s = s.replace('<meta charset="UTF-8">','<meta charset="UTF-8">\n<meta name="viewport" content="width=device-width, initial-scale=1">\n<meta name="theme-color" content="#287257">');
  s = s.replace('</head>', '<link rel="stylesheet" href="css/modern.css?v=3">\n</head>');
  if (name !== 'login') {
    s = s.replace(/  ?<div class="left-pane(?: hidden)?">[\s\S]*?\n\s*<\/div>\s*(?:<div class="menu-overlay"[^>]*><\/div>)?/, "  <?php require __DIR__ . '/includes/navigation.php'; ?>\n");
    if (!s.includes('src="js/menu.js"')) s=s.replace('</head>','<script src="js/menu.js" defer></script>\n</head>');
    s=s.replace(/\s*<span class="menu-toggle-btn"[^>]*>.*?<\/span>/,'');
    const headings={crop_plan:['CROP PLANS','作付け管理','圃場と作物をつなぎ、栽培の計画を整えましょう。'],master:['MASTER DATA','マスタ保守','日々の記録に使う圃場・品目・資材を管理します。'],work_log:['WORK JOURNAL','作業日報','日付を選んで、今日の作業を記録しましょう。'],user_manage:['TEAM SETTINGS','ユーザー管理','一緒に働くメンバーのアカウントを管理します。']};
    if(headings[name]) {const [en,title,desc]=headings[name];s=s.replace('<div class="center-pane">',`<div class="center-pane">\n<div class="page-heading"><div><div class="eyebrow">${en}</div><h1>${title}</h1><p>${desc}</p></div></div>`);}
  } else {
    s=s.replaceAll('/agrinote/','').replace('icons/favicon.png','icons/favicon.ico');
    s=s.replace('<div class="login-wrapper">',`<div class="login-wrapper"><section class="login-intro"><div class="brand"><span class="brand-mark">a↗</span><span>AgriNote<small>農業の記録を、もっと身近に。</small></span></div><div class="eyebrow">GROW EVERY DAY</div><h1>日々の記録が、<br>明日の実りに。</h1><p>作付けから収穫まで、畑の毎日をひとつに。<br>あなたの農業に、頼れる作業ノートを。</p></section>`);
    s=s.replace('<h2>AgriNote ログイン</h2>','<h2>おかえりなさい</h2><p>アカウントにログインして、記録をはじめましょう。</p>');
    s=s.replace('<label>ユーザー名</label>','<label for="username">ユーザー名</label>').replace('type="text" name="username"','type="text" id="username" autocomplete="username" name="username"');
    s=s.replace('<label>パスワード</label>','<label for="password">パスワード</label>').replace('type="password" name="password"','type="password" id="password" autocomplete="current-password" name="password"');
  }
  s=s.replace('register("/service-worker.js")','register("service-worker.js")');
  fs.writeFileSync(file,s);
}
