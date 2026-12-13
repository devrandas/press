<?php
function layout_top(string $title, string $active = '', string $eyebrow = ''): void {
    $u = user(); $cfg = cfg(); $counts = menu_counts(); $alerts = count(reminders(50));
    $ini = strtoupper(mb_substr($u['name'], 0, 1) . (mb_substr(strrchr(' ' . $u['name'], ' '), 1, 1) ?: ''));
    ?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= e($title) ?> · <?= e(brand_title()) ?></title>
<?= brand_favicon() ?><?= pwa_head() ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/style.css') ?>"><link rel="stylesheet" href="assets/mobile.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/mobile.css') ?>"><?= theme_head() ?></head>
<body>
<div class="shell">
<aside class="sidebar" id="sidebar">
  <div class="brand"><?= brand_logo_html() ?><div><b><?= e(brand()['name']) ?></b><small><?= e(brand()['system']) ?></small></div></div>
  <div class="me"><span class="avatar"><?= e($ini) ?></span><div><b><?= e($u['name']) ?></b><small><?= e(strtoupper($u['role'])) ?></small></div></div>
  <nav>
  <?php foreach ($cfg['menu'] as $g): ?>
    <?php $items = []; foreach ($g['items'] as $it) {
        if ($it['type'] === 'module') { $m = $cfg['modules'][$it['key']]; if (!empty($m['admin_only']) && $u['role'] !== 'admin') continue; if (empty($m['admin_only']) && !menu_can($it['key'])) continue;
            $items[] = ['href' => 'module.php?m=' . $it['key'], 'label' => $m['title'], 'icon' => $m['icon'], 'id' => $it['key'], 'n' => $counts[$it['key']] ?? null]; }
        else { if (!empty($it['admin_only']) && $u['role'] !== 'admin') continue; if (!empty($it['roles']) && !in_array($u['role'], $it['roles'], true)) continue; if (empty($it['roles']) && empty($it['admin_only']) && !menu_can($it['id'])) continue; $items[] = $it + ['n' => ($it['id'] ?? '') === 'persetujuan' ? (count(approval_inbox()) ?: null) : null]; } }
    if (!$items) continue; ?>
    <div class="grp"><?= e($g['label']) ?></div>
    <?php foreach ($items as $it): ?>
      <a href="<?= e($it['href']) ?>" class="<?= $active === $it['id'] ? 'on' : '' ?>"><?= icon($it['icon']) ?><span><?= e($it['label']) ?></span><?php if ($it['n'] !== null): ?><i><?= $it['n'] ?></i><?php endif ?></a>
    <?php endforeach ?>
  <?php endforeach ?>
  </nav>
  <div class="side-foot"><a href="keamanan.php" class="<?= $active === 'keamanan' ? 'on' : '' ?>"><?= icon('shieldcheck') ?><span>Keamanan Akun</span></a><a href="logout.php" class="out"><?= icon('logout') ?><span>Keluar</span></a></div>
</aside>
<div class="main">
  <header class="top">
    <button class="burger" onclick="document.body.classList.toggle('nav-open')" aria-label="Menu"><?= icon('menu', 22) ?></button>
    <div class="crumb"><?= e(brand()['name']) ?> <?= icon('chev', 14) ?> <b><?= e($title) ?></b></div>
    <form class="top-search" method="get" action="cari.php" role="search"><?= icon('search', 15) ?><input type="search" name="q" placeholder="Cari di semua modul…" aria-label="Cari di semua modul" minlength="2"></form>
    <div class="top-r">
      <?= theme_toggle() ?>
      <a href="index.php#pengingat" class="bell" title="Pengingat"><?= icon('siren', 20) ?><?php if ($alerts): ?><em><?= $alerts ?></em><?php endif ?></a>
      <div class="chip"><span class="avatar"><?= e($ini) ?></span><div><b><?= e($u['name']) ?></b><small><?= e($u['role']) ?></small></div></div>
    </div>
  </header>
  <main class="content">
<?php }
function layout_bottom(): void { ?>
  </main>
</div></div>
<div class="scrim" onclick="document.body.classList.remove('nav-open')"></div>
<?php mobile_nav() ?>
<div class="m-install" id="install" hidden><span id="install-txt"></span><button type="button" id="install-btn" class="btn primary">Pasang</button><button type="button" id="install-x" class="m-x" aria-label="Tutup">×</button></div>
<script src="assets/app.js"></script><?= pwa_scripts() ?><?php ptw_popup_render() ?><?php overstay_popup_render() ?>
</body></html>
<?php }
