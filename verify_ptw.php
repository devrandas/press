<?php
// Halaman verifikasi PUBLIK untuk QR Code Izin Kerja (PTW) - sengaja tanpa require_login().
// Hanya menampilkan ringkasan status; data pribadi, uraian, dan tindakan pencegahan tidak ditampilkan.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/ptw.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$token = strtolower(trim((string)($_GET['t'] ?? '')));
$r = null; $svcErr = false;
audit_ensure_schema();   // kolom deleted_at dibutuhkan agar izin yang sudah dihapus tidak lagi dianggap sah
try { $r = ptw_fetch_by_token($token); }
catch (PDOException $ex) { $svcErr = true; } // mis. migrasi database belum dijalankan
if (!$r) http_response_code($svcErr ? 503 : 404);

if ($r) {
    $v = ptw_validity($r);
    $tone = $v['tone'];
    $apx = null;   // ringkasan persetujuan digital (tanpa nama penanda tangan)
    try { if (approval_enabled()) { $apx = approval_state_for('permit', (int)$r['id'], $r, false); if (!$apx['rows']) $apx = null; } } catch (Throwable $ex) { $apx = null; }
    $iconName = ['green' => 'shieldcheck', 'amber' => 'shieldalert', 'red' => 'shieldx', 'gray' => 'shieldcheck'][$tone];
    $eyebrow = $tone === 'green' ? 'DOKUMEN TERVERIFIKASI' : 'DOKUMEN TERDAFTAR';
    $headline = $v['headline'];
    $login = user() ? 'ptw_view.php?id=' . (int)$r['id'] : 'login.php?next=' . rawurlencode('ptw_view.php?id=' . (int)$r['id']);
    $loginLabel = user() ? 'Buka detail lengkap' : 'Masuk untuk detail penuh';
} else {
    $tone = 'red'; $iconName = 'shieldx';
    $eyebrow = $svcErr ? 'LAYANAN BELUM SIAP' : 'DOKUMEN TIDAK DITEMUKAN';
    $headline = $svcErr ? 'Verifikasi belum tersedia' : 'Izin kerja tidak dikenali';
}
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Verifikasi Izin Kerja · <?= e(brand_title()) ?></title>
<?= brand_favicon() ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css"><?= theme_head() ?></head>
<body class="vf">
<main class="vf-card <?= e($tone) ?>">
  <div class="vf-brand"><?= brand_logo_html() ?><b><?= e(mb_strtoupper(brand_company())) ?></b></div>
  <div class="vf-ico"><?= icon($iconName, 38) ?></div>
  <p class="vf-eyebrow"><?= e($eyebrow) ?></p>
  <h1><?= e($headline) ?></h1>

  <?php if ($r): ?>
  <dl class="vf-rows">
    <div class="vf-row"><dt>Nomor</dt><dd><?= e($r['code']) ?></dd></div>
    <div class="vf-row"><dt>Jenis pekerjaan</dt><dd><?= e($r['work_type'] ?: '—') ?></dd></div>
    <div class="vf-row"><dt>Lokasi</dt><dd><?= e($r['location'] ?: '—') ?></dd></div>
    <div class="vf-row"><dt>Status</dt><dd><?= badge($r['status']) ?></dd></div>
    <?php if ($apx): ?><div class="vf-row"><dt>Persetujuan digital</dt><dd><?= e($apx['label']) ?></dd></div><?php endif ?>
    <?php if ($r['status'] === 'Disetujui'): ?><div class="vf-row"><dt>Masa berlaku</dt><dd><span class="vf-pill"><?= e($v['label']) ?></span></dd></div><?php endif ?>
    <div class="vf-row"><dt>Berlaku dari</dt><dd><?= e(fdate($r['start_date'])) ?></dd></div>
    <div class="vf-row"><dt>Berlaku sampai</dt><dd><?= e(fdate($r['end_date'])) ?></dd></div>
  </dl>
  <?php if ($v['note']): ?><p class="vf-state"><?= e($v['note']) ?></p><?php endif ?>
  <p class="vf-note">Informasi di atas hanya menampilkan ringkasan status. Untuk detail penuh (pemohon, uraian pekerjaan, tindakan pencegahan), silakan masuk ke sistem.</p>
  <a class="btn primary vf-btn" href="<?= e($login) ?>"><?= icon('login', 16) ?> <?= e($loginLabel) ?></a>
  <p class="vf-time">Diperiksa <?= e(fdate(date('Y-m-d'))) ?>, pukul <?= e(date('H.i')) ?> WIB</p>
  <?php else: ?>
  <p class="vf-note" style="margin-top:-6px"><?= $svcErr
      ? 'Layanan verifikasi sedang tidak dapat diakses. Silakan coba lagi nanti atau hubungi administrator.'
      : 'Kode pada QR ini tidak cocok dengan izin kerja mana pun di sistem kami. Dokumen mungkin tidak asli, atau kode sudah tidak berlaku.' ?></p>
  <?php endif ?>
</main>
</body></html>
