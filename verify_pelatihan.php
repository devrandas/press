<?php
// Halaman verifikasi PUBLIK untuk QR Code sertifikat pelatihan - sengaja tanpa require_login().
// Hanya menampilkan nama peserta, NIK tersamar, judul pelatihan, tanggal, hasil, dan status keabsahan.
// Nilai, penyelenggara, jabatan, dan departemen tidak ditampilkan.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/idcard.php';      // emp_mask_nik()
require_once __DIR__ . '/includes/pelatihan.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$token = strtolower(trim((string)($_GET['t'] ?? '')));
$r = null; $svcErr = false;
audit_ensure_schema();   // kolom deleted_at dibutuhkan agar catatan yang sudah dihapus tidak lagi dianggap sah
try { trn_ensure_schema(); $r = trn_fetch_by_token($token); }
catch (PDOException $ex) { $svcErr = true; }
if (!$r) http_response_code($svcErr ? 503 : 404);

if ($r) {
    $v = trn_validity($r); $tone = $v['tone'];
    $iconName = ['green' => 'shieldcheck', 'amber' => 'shieldalert', 'red' => 'shieldx'][$tone] ?? 'shieldcheck';
    $eyebrow = $tone === 'green' ? 'SERTIFIKAT TERVERIFIKASI' : 'SERTIFIKAT TERDAFTAR';
    $headline = $v['headline'];
    $login = user() ? 'pelatihan_view.php?id=' . (int)$r['id'] : 'login.php?next=' . rawurlencode('pelatihan_view.php?id=' . (int)$r['id']);
    $loginLabel = user() ? 'Buka detail lengkap' : 'Masuk untuk detail penuh';
} else {
    $tone = 'red'; $iconName = 'shieldx';
    $eyebrow = $svcErr ? 'LAYANAN BELUM SIAP' : 'SERTIFIKAT TIDAK DITEMUKAN';
    $headline = $svcErr ? 'Verifikasi belum tersedia' : 'Sertifikat tidak dikenali';
}
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Verifikasi Sertifikat Pelatihan · <?= e(brand_title()) ?></title>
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
    <div class="vf-row"><dt>No. sertifikat</dt><dd><?= e(trn_cert_no($r)) ?></dd></div>
    <div class="vf-row"><dt>Nama</dt><dd><?= e($r['emp_name'] ?: '—') ?></dd></div>
    <div class="vf-row"><dt>NIK</dt><dd><?= e(emp_mask_nik($r['nik'])) ?></dd></div>
    <div class="vf-row"><dt>Pelatihan</dt><dd><?= e($r['t_title'] ?: '—') ?></dd></div>
    <div class="vf-row"><dt>Tanggal</dt><dd><?= e(fdate($r['training_date'])) ?></dd></div>
    <div class="vf-row"><dt>Hasil</dt><dd><?= badge($r['result']) ?></dd></div>
    <div class="vf-row"><dt>Status</dt><dd><span class="vf-pill"><?= e($v['label']) ?></span></dd></div>
  </dl>
  <p class="vf-state"><?= e($v['note']) ?></p>
  <p class="vf-note">Informasi di atas hanya ringkasan. Untuk detail lengkap, silakan masuk ke sistem.</p>
  <a class="btn primary vf-btn" href="<?= e($login) ?>"><?= icon('login', 16) ?> <?= e($loginLabel) ?></a>
  <p class="vf-time">Diperiksa <?= e(fdate(date('Y-m-d'))) ?>, pukul <?= e(date('H.i')) ?> WIB</p>
  <?php else: ?>
  <p class="vf-note" style="margin-top:-6px"><?= $svcErr
      ? 'Layanan verifikasi sedang tidak dapat diakses. Silakan coba lagi nanti atau hubungi administrator.'
      : 'Kode pada QR ini tidak cocok dengan sertifikat mana pun di sistem kami. Dokumen mungkin palsu atau sudah dihapus.' ?></p>
  <?php endif ?>
</main>
</body></html>
