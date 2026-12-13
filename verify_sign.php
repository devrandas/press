<?php
// Halaman verifikasi PUBLIK kode tanda tangan digital - sengaja tanpa require_login().
// Hanya menampilkan: jenis & nomor dokumen, nama penanda tangan, tahap, waktu, dan keutuhan isi.
// Uraian dokumen dan data lain tidak ditampilkan; detail penuh hanya setelah login.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/approval.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$input = trim((string)($_GET['c'] ?? ''));
$res = null; $svcErr = false; $throttled = false;
if ($input !== '') {
    if (sec_lock_remaining('verify', sec_ip()) > 0) { $throttled = true; }
    else {
        try {
            audit_ensure_schema();
            if (!approval_enabled()) $svcErr = true;
            else {
                $res = approval_verify($input);
                if ($res['result'] === 'notfound') sec_fail('verify', sec_ip(), 30);   // cegah tebak-tebakan kode
            }
        } catch (Throwable $ex) { $svcErr = true; }
    }
}
$code = $input !== '' ? (approval_code_normalize($input) ?? $input) : '';

$tone = 'gray'; $icon = 'shieldcheck'; $eyebrow = 'VERIFIKASI TANDA TANGAN'; $headline = 'Periksa kode tanda tangan digital';
$row = $doc = $state = null; $changed = null; $def = null;
if ($input !== '') {
    if ($throttled) { $tone = 'amber'; $icon = 'shieldalert'; $eyebrow = 'TERLALU BANYAK PERCOBAAN'; $headline = 'Coba lagi beberapa menit lagi'; }
    elseif ($svcErr) { $tone = 'red'; $icon = 'shieldx'; $eyebrow = 'LAYANAN BELUM SIAP'; $headline = 'Verifikasi belum tersedia'; }
    elseif ($res['result'] === 'notfound') { $tone = 'red'; $icon = 'shieldx'; $eyebrow = 'KODE TIDAK DITEMUKAN'; $headline = 'Kode tidak dikenali'; }
    elseif ($res['result'] === 'invalid') { $tone = 'red'; $icon = 'shieldx'; $eyebrow = 'TIDAK SAH'; $headline = 'Data tanda tangan tidak utuh'; $row = $res['row']; }
    else {
        $row = $res['row']; $doc = $res['doc']; $state = $res['state']; $changed = $res['changed'];
        $def = approval_entities()[$row['entity']] ?? null;
        $isSign = $row['action'] === 'sign';
        $tone = $isSign ? ($changed ? 'amber' : 'green') : ($row['action'] === 'reject' ? 'red' : 'gray');
        $icon = $tone === 'green' ? 'shieldcheck' : ($tone === 'red' ? 'shieldx' : 'shieldalert');
        $eyebrow = $isSign ? 'TANDA TANGAN TERVERIFIKASI' : 'CATATAN TERVERIFIKASI';
        $headline = $isSign ? ($changed ? 'Sah, tetapi isi dokumen sudah berubah' : 'Tanda tangan digital sah') : ($row['action'] === 'reject' ? 'Penolakan tercatat sah' : 'Penarikan persetujuan tercatat');
    }
}
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Verifikasi Tanda Tangan Digital · <?= e(brand_title()) ?></title>
<?= brand_favicon() ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css"><?= theme_head() ?></head>
<body class="vf">
<main class="vf-card <?= e($tone) ?>">
  <div class="vf-brand"><?= brand_logo_html() ?><b><?= e(mb_strtoupper(brand_company())) ?></b></div>
  <div class="vf-ico"><?= icon($icon, 38) ?></div>
  <p class="vf-eyebrow"><?= e($eyebrow) ?></p>
  <h1><?= e($headline) ?></h1>

  <?php if ($row && $res['result'] === 'valid'): [$d, $t] = approval_fmt_dt((string)$row['signed_at']); $stp = (int)$row['step']; ?>
  <dl class="vf-rows">
    <div class="vf-row"><dt>Kode</dt><dd class="mono"><?= e($row['verify_code']) ?></dd></div>
    <div class="vf-row"><dt>Dokumen</dt><dd><?= e($def['label'] ?? $row['entity']) ?></dd></div>
    <div class="vf-row"><dt>Nomor</dt><dd><?= e($row['doc_code'] ?: '—') ?></dd></div>
    <div class="vf-row"><dt><?= $row['action'] === 'sign' ? 'Ditandatangani oleh' : ($row['action'] === 'reject' ? 'Ditolak oleh' : 'Ditarik oleh') ?></dt><dd><?= e($row['user_name']) ?></dd></div>
    <?php if ($stp): ?><div class="vf-row"><dt>Tahap</dt><dd><?= $stp ?> · <?= e(approval_step($stp)['label']) ?></dd></div><?php endif ?>
    <div class="vf-row"><dt>Waktu</dt><dd><?= e($d) ?>, <?= e($t) ?></dd></div>
    <?php if ($state): ?><div class="vf-row"><dt>Status dokumen kini</dt><dd><span class="vf-pill"><?= e($state['label']) ?></span></dd></div><?php endif ?>
    <?php if ($changed === null): ?><div class="vf-row"><dt>Isi dokumen</dt><dd>Dokumen sudah dihapus dari sistem</dd></div>
    <?php else: ?><div class="vf-row"><dt>Isi dokumen</dt><dd><?= $changed ? 'BERUBAH sejak ditandatangani' : 'Sama seperti saat ditandatangani' ?></dd></div><?php endif ?>
  </dl>
  <?php if ($changed): ?><p class="vf-state">Tanda tangan ini sah, tetapi isi dokumen telah diubah sesudahnya. Minta dokumen terbaru beserta tanda tangannya.</p><?php endif ?>
  <p class="vf-note">Halaman ini hanya menampilkan ringkasan. Untuk detail dokumen, silakan masuk ke sistem.</p>
  <?php if ($doc && $def): $to = sprintf($def['view'], (int)$doc['id']); ?>
  <a class="btn primary vf-btn" href="<?= e(user() ? $to : 'login.php?next=' . rawurlencode($to)) ?>"><?= icon('login', 16) ?> <?= user() ? 'Buka dokumen' : 'Masuk untuk detail penuh' ?></a>
  <?php endif ?>
  <p class="vf-time">Diperiksa <?= e(fdate(date('Y-m-d'))) ?>, pukul <?= e(date('H.i')) ?> WIB</p>
  <?php elseif ($input !== ''): ?>
  <p class="vf-note" style="margin-top:-6px"><?= $throttled ? 'Terlalu banyak percobaan dengan kode yang tidak dikenal dari jaringan ini. Coba lagi dalam beberapa menit.'
      : ($svcErr ? 'Layanan verifikasi sedang tidak dapat diakses. Silakan coba lagi nanti atau hubungi administrator.'
      : ($res && $res['result'] === 'invalid' ? 'Kode ini ada, tetapi data tanda tangannya tidak cocok dengan sidik pengamannya. Jangan percayai dokumen ini; laporkan ke administrator.'
      : 'Kode ' . e($code) . ' tidak cocok dengan tanda tangan digital mana pun. Periksa kembali penulisannya (huruf O dan angka 0 tidak dipakai), atau dokumen mungkin tidak asli.')) ?></p>
  <?php endif ?>

  <form method="get" class="vf-form" style="margin-top:18px;text-align:left">
    <label style="display:block;font-size:12.5px;font-weight:500;margin-bottom:6px">Masukkan kode verifikasi dari PDF</label>
    <input type="text" name="c" value="<?= e($code) ?>" placeholder="XXXX-XXXX-XXXX" maxlength="20" autocomplete="off" autocapitalize="characters" spellcheck="false" style="font-family:var(--m);letter-spacing:.08em;text-transform:uppercase" required>
    <button class="btn <?= $row ? '' : 'primary' ?> wide" style="margin-top:10px">Periksa kode</button>
  </form>
</main>
</body></html>
