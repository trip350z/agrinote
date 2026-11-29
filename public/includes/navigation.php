<?php
$navPage = basename($_SERVER['SCRIPT_NAME']);
$navLinks = [['index.php','ホーム','⌂'],['work_log.php','作業日報','▤'],['work_schedule.php','作業予定カレンダー','▦'],['work_search.php','作業日報検索','⌕'],['pesticide_search.php','農薬検索','⌕'],['crop_plan.php','作付け管理','♧'],['cultivation_planner.php','栽培プランナー','▥'],['master.php?m=field','マスタ保守','▦']];
if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'ADMIN') {
    $navLinks[] = ['maintenance.php','メンテナンス','⚙'];
}
$maintenancePages = ['maintenance.php', 'user_manage.php', 'database_manage.php'];
?>
<aside class="left-pane" id="app-navigation" aria-label="メインナビゲーション">
  <a class="brand" href="index.php"><span class="brand-mark">a↗</span><span>AgriNote<small>農業の記録を、もっと身近に。</small></span></a>
  <div class="nav-caption">ワークスペース</div>
  <nav>
  <?php foreach ($navLinks as [$href,$label,$icon]): ?>
    <?php $isActive = $navPage === strtok($href,'?') || ($href === 'maintenance.php' && in_array($navPage, $maintenancePages, true)); ?>
    <a class="menu-item <?= $isActive ? 'active' : '' ?>" href="<?= $href ?>" <?= $navPage === strtok($href,'?') ? 'aria-current="page"' : '' ?>><span class="nav-icon" aria-hidden="true"><?= $icon ?></span><?= $label ?></a>
  <?php endforeach; ?>
  </nav>
  <?php if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'ADMIN' && in_array($navPage, $maintenancePages, true)): ?>
  <nav class="subnav" aria-label="メンテナンス">
    <?php foreach (['user_manage.php'=>'ユーザー管理','database_manage.php'=>'データベース管理'] as $href=>$label): ?>
    <a href="<?= $href ?>" class="<?= $navPage === $href ? 'active' : '' ?>" <?= $navPage === $href ? 'aria-current="page"' : '' ?>><?= $label ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>
  <?php if ($navPage === 'master.php'): ?>
  <nav class="subnav" aria-label="マスタの種類">
    <?php foreach (['field'=>'圃場','item'=>'品目','variety'=>'品種','work'=>'作業内容','fertilizer'=>'肥料','pesticide'=>'農薬','weed'=>'除草剤'] as $key=>$label): ?>
    <a href="master.php?m=<?= $key ?>" class="<?= ($master ?? '') === $key ? 'active' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>
  <div class="nav-bottom"><div class="nav-note">日々の記録が、<br>明日の実りにつながる。</div><a class="menu-item" href="logout.php"><span class="nav-icon" aria-hidden="true">↪</span>ログアウト</a><small class="nav-version" style="white-space:nowrap;font-size:8.5px;letter-spacing:0;padding-left:8px;padding-right:0">AGRINOTE / 164 SYSTEMS　Ver. 1.0.0</small></div>
</aside>
<div class="menu-overlay" onclick="closeMenu()"></div>
