<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mobile.php';
$next = safe_next($_POST['next'] ?? $_GET['next'] ?? '');
if (!user() && field_public()) mobile_autoland();   // HP: buka beranda lapangan (publik) dulu; tombol Masuk ada di sana
if (user()) { header('Location: ' . $next); exit; }
$err = '';
$notes = ['idle' => 'Sesi berakhir karena tidak aktif. Silakan masuk kembali.', 'inactive' => 'Akun Anda tidak aktif.',
          'pwchanged' => 'Password akun berubah. Silakan masuk kembali.', 'reset' => 'Password berhasil diubah. Silakan masuk.',
          'bye' => 'Anda telah keluar.'];
$note = $notes[$_GET['msg'] ?? ''] ?? '';
$ready = sec_ensure_schema();
audit_ensure_schema();   // tabel jejak audit (kegagalan login juga dicatat)
$ssoOn = sso_enabled();
$ssoErr = (string)($_SESSION['sso_error'] ?? ''); unset($_SESSION['sso_error']);   // galat dari sso_login.php / sso_callback.php
if (!$ready) $err = 'Tabel keamanan belum siap dan tidak dapat dibuat otomatis. Jalankan migrate_security.sql di phpMyAdmin, lalu muat ulang.';
if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim((string)($_POST['email'] ?? '')); $pw = (string)($_POST['password'] ?? '');
    $wait = max(sec_lock_remaining('login', $email), sec_lock_remaining('ip', sec_ip()));
    if ($wait > 0) {
        $err = sec_wait_text($wait);
    } else {
        $s = db()->prepare("SELECT * FROM users WHERE email=? AND is_active='Aktif' LIMIT 1");
        $s->execute([$email]);
        $u = $s->fetch();
        // jika email tidak ada, tetap hitung hash agar waktu respons tidak membocorkan keberadaan akun
        $ok = false;
        if ($u) $ok = password_verify($pw, (string)$u['password']); else password_hash($pw, PASSWORD_DEFAULT);
        $ssoBlocked = false;
        if ($ok && sso_password_blocked($u)) {   // SSO diwajibkan: hanya admin (jalur darurat) boleh memakai password
            audit_log('login_failed', 'auth', (int)$u['id'], mb_substr($email, 0, 120), 'Login password ditolak: akun wajib masuk lewat SSO', null,
                ['id' => (int)$u['id'], 'name' => (string)$u['name'], 'role' => (string)$u['role']]);
            $err = 'Perusahaan mewajibkan masuk lewat SSO. Gunakan tombol "' . sso_label() . '".';
            $ok = false; $ssoBlocked = true;
        }
        if ($ok) {
            sec_clear('login', $email);
            if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) db()->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
            if (hash_equals(SEC_DEFAULT_PW, $pw) && !(int)$u['must_change_password']) {   // password bawaan: wajib diganti
                db()->prepare('UPDATE users SET must_change_password=1 WHERE id=?')->execute([$u['id']]);
            }
            if ((int)$u['totp_enabled'] === 1 && sec_2fa_available()) {
                session_regenerate_id(true);
                $_SESSION['pending2fa'] = ['id' => (int)$u['id'], 't' => time(), 'next' => $next];
                header('Location: login_2fa.php'); exit;
            }
            sec_complete_login($u);
            header('Location: ' . $next); exit;
        }
        if (!$ssoBlocked) {
            sec_fail('login', $email); sec_fail('ip', sec_ip(), SEC_IP_MAX_FAILS);
            audit_log('login_failed', 'auth', $u ? (int)$u['id'] : null, mb_substr($email, 0, 120), 'Login gagal: email atau password salah', null,
                ['id' => $u ? (int)$u['id'] : null, 'name' => $email !== '' ? mb_substr($email, 0, 150) : '(kosong)', 'role' => null]);
            $wait = max(sec_lock_remaining('login', $email), sec_lock_remaining('ip', sec_ip()));
            $err = $wait > 0 ? sec_wait_text($wait) : 'Email atau password salah.';
        }
    }
}
// jumlah modul data (punya tabel dan formulir sendiri) dihitung dari konfigurasi menu, bukan angka tetap; halaman papan / laporan tidak dihitung
$modCount = 0; foreach (cfg()['menu'] as $g) foreach ($g['items'] as $it) if (($it['type'] ?? '') === 'module' && isset(cfg()['modules'][$it['key']])) $modCount++;
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>Masuk · <?= e(brand_title()) ?></title>
<?= brand_favicon() ?><?= pwa_head() ?>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css"><?= theme_head() ?></head>
<body class="login">
<?= theme_toggle('float') ?>
<section class="l-left">
  <?= brand_logo_html('big') ?>
  <p class="mono eyebrow"><?= e(mb_strtoupper(brand_company())) ?> · <?= e(brand()['system']) ?></p>
  <h1>One safe system<br><span>for every site.</span></h1>
  <p class="lead">Kelola mutu, risiko, insiden, kesehatan kerja, lingkungan, dan kepatuhan (ISO 9001, 14001, 45001) dari satu ruang kerja yang terhubung.</p>
  <div class="stat"><b><?= (int)$modCount ?></b><span>modul terintegrasi<br>satu platform, satu database</span></div>
</section>
<section class="l-right"><div class="l-box">
  <p class="mono eyebrow dark">SECURE ACCESS</p>
  <h2>Selamat datang kembali</h2>
  <p class="muted">Masuk untuk melanjutkan ke workspace Anda.</p>
  <?php if ($note && !$err): ?><div class="alert green"><?= e($note) ?></div><?php endif ?>
  <?php if ($err): ?><div class="alert red"><?= e($err) ?></div><?php endif ?>
  <?php if ($ssoErr): ?><div class="alert red"><?= e($ssoErr) ?></div><?php endif ?>
  <?php $showForm = !($ssoOn && sso_enforced()) || isset($_GET['local']) || $_SERVER['REQUEST_METHOD'] === 'POST'; ?>
  <?php if ($ssoOn): ?>
    <a class="btn primary wide" href="sso_login.php?next=<?= e(rawurlencode($next)) ?>"><?= icon('shieldcheck', 16) ?> <?= e(sso_label()) ?></a>
    <?php if ($showForm): ?><p class="muted" style="text-align:center;margin:14px 0">atau masuk dengan password aplikasi</p>
    <?php else: ?><p class="forgot"><a href="login.php?local=1">Masuk dengan password (khusus admin)</a></p><?php endif ?>
  <?php endif ?>
  <?php if ($showForm): ?>
  <form method="post" autocomplete="on">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="next" value="<?= e($next) ?>">
    <label>Email / User ID<input type="text" name="email" id="email" value="<?= e($_POST['email'] ?? '') ?>" required autofocus></label>
    <label>Password<input type="password" name="password" id="pw" value="" placeholder="••••••••" autocomplete="current-password" required></label>
    <button class="btn primary wide">Masuk ke Sistem <?= icon('arrow', 15) ?></button>
    <p class="forgot"><a href="forgot_password.php">Lupa password?</a></p>
  </form>
  <?php endif ?>
</div></section>
<?= pwa_scripts() ?></body></html>
