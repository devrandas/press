<?php
// Halaman verifikasi PUBLIK untuk QR Code Kartu ID Karyawan - sengaja tanpa require_login().
// Hanya menampilkan foto, nama, jabatan, departemen, NIK tersamar, dan status. No. HP, tanggal masuk,
// dan data lain tidak ditampilkan. Foto hanya bisa diambil dengan kode QR yang sah.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/idcard.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$token = strtolower(trim((string)($_GET['t'] ?? '')));
$r = null; $svcErr = false;
audit_ensure_schema();   // kolom deleted_at dibutuhkan agar kartu karyawan yang sudah dihapus tidak lagi dianggap sah
try { $r = emp_fetch_by_token($token); }
catch (PDOException $ex) { $svcErr = true; } // mis. migrasi database belum dijalankan

if (isset($_GET['photo'])) { // foto untuk halaman ini: wajib kode QR yang sah
    if (!$r) { http_response_code(404); exit('Foto tidak ditemukan.'); }
    emp_send_photo($r['photo_file'] ?? null, false);
}
if (!$r) http_response_code($svcErr ? 503 : 404);

if ($r) {
    $v = emp_validity($r);
    $tone = $v['tone'];
    $iconName = $tone === 'green' ? 'shieldcheck' : 'shieldx';
    $eyebrow = $tone === 'green' ? 'KARTU TERVERIFIKASI' : 'KARTU TERDAFTAR';
    $headline = $v['headline'];
    $hasPhoto = !empty($r['photo_file']) && is_file((string)emp_path($r['photo_file']));
    $login = user() ? 'karyawan_view.php?id=' . (int)$r['id'] : 'login.php?next=' . rawurlencode('karyawan_view.php?id=' . (int)$r['id']);
    $loginLabel = user() ? 'Buka detail lengkap' : 'Masuk untuk detail penuh';
} else {
    $tone = 'red'; $iconName = 'shieldx';
    $eyebrow = $svcErr ? 'LAYANAN BELUM SIAP' : 'KARTU TIDAK DITEMUKAN';
    $headline = $svcErr ? 'Verifikasi belum tersedia' : 'Kartu tidak dikenali';
}
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Verifikasi Kartu ID · <?= e(brand_title()) ?></title>
<?= brand_favicon() ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css"><?= theme_head() ?></head>
<body class="vf">
<main class="vf-card <?= e($tone) ?>">
  <div class="vf-brand"><?= brand_logo_html() ?><b><?= e(mb_strtoupper(brand_company())) ?></b></div>
  <?php if ($r): ?>
  <div class="vf-photo <?= e($tone) ?>">
    <?php if ($hasPhoto): ?><img src="verify_karyawan.php?t=<?= e($token) ?>&amp;photo=1" alt="Foto <?= e($r['name']) ?>">
    <?php else: ?><span><?= e(emp_initials((string)$r['name'])) ?></span><?php endif ?>
    <i class="vf-photo-badge"><?= icon($iconName, 18) ?></i>
  </div>
  <?php else: ?>
  <div class="vf-ico"><?= icon($iconName, 38) ?></div>
  <?php endif ?>
  <p class="vf-eyebrow"><?= e($eyebrow) ?></p>
  <h1><?= e($headline) ?></h1>

  <?php if ($r): ?>
  <dl class="vf-rows">
    <div class="vf-row"><dt>Nama</dt><dd><?= e($r['name']) ?></dd></div>
    <div class="vf-row"><dt>NIK</dt><dd><?= e(emp_mask_nik($r['nik'])) ?></dd></div>
    <div class="vf-row"><dt>Jabatan</dt><dd><?= e($r['position'] ?: '—') ?></dd></div>
    <div class="vf-row"><dt>Departemen</dt><dd><?= e($r['dept_name'] ?: '—') ?></dd></div>
    <div class="vf-row"><dt>Status</dt><dd><span class="vf-pill"><?= e($v['label']) ?></span></dd></div>
  </dl>
  <p class="vf-state"><?= e($v['note']) ?></p>
  <p class="vf-note">Cocokkan wajah pada foto di atas dengan pemegang kartu. Informasi ini hanya ringkasan identitas; untuk detail lengkap, silakan masuk ke sistem.</p>
  <a class="btn primary vf-btn" href="<?= e($login) ?>"><?= icon('login', 16) ?> <?= e($loginLabel) ?></a>
  <p class="vf-time">Diperiksa <?= e(fdate(date('Y-m-d'))) ?>, pukul <?= e(date('H.i')) ?> WIB</p>
  <?php else: ?>
  <p class="vf-note" style="margin-top:-6px"><?= $svcErr
      ? 'Layanan verifikasi sedang tidak dapat diakses. Silakan coba lagi nanti atau hubungi administrator.'
      : 'Kode pada QR ini tidak cocok dengan kartu karyawan mana pun di sistem kami. Kartu mungkin palsu, sudah diganti, atau dinonaktifkan.' ?></p>
  <?php endif ?>
</main>
</body></html>
