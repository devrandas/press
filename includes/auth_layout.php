<?php
/** Kerangka halaman publik/autentikasi (sama dengan tampilan login) */
function auth_top(string $title, string $heading, string $sub = ''): void { ?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="referrer" content="no-referrer"><meta name="robots" content="noindex">
<title><?= e($title) ?> · <?= e(brand_title()) ?></title>
<?= brand_favicon() ?><?= pwa_head() ?>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css"><?= theme_head() ?></head>
<body class="login">
<?= theme_toggle('float') ?>
<section class="l-left">
  <?= brand_logo_html('big') ?>
  <p class="mono eyebrow"><?= e(mb_strtoupper(brand_company())) ?> · <?= e(brand()['system']) ?></p>
  <h1>One safe system<br><span>for every site.</span></h1>
  <p class="lead">Kelola risiko, insiden, kesehatan kerja, lingkungan, dan kepatuhan dari satu ruang kerja yang terhubung.</p>
</section>
<section class="l-right"><div class="l-box">
  <p class="mono eyebrow dark">SECURE ACCESS</p>
  <h2><?= e($heading) ?></h2>
  <?php if ($sub !== ''): ?><p class="muted"><?= e($sub) ?></p><?php endif ?>
<?php }
function auth_bottom(): void { ?>
</div></section>
<?= pwa_scripts() ?></body></html>
<?php }
