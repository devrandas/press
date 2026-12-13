<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/qr.php';
require_login(false);   // harus bisa dibuka saat aktivasi 2FA diwajibkan
$me = user(); $uid = (int)$me['id']; $errors = []; $newCodes = null;
$avail = sec_2fa_available();
$load = function () use ($uid) { $s = db()->prepare('SELECT * FROM users WHERE id=?'); $s->execute([$uid]); return $s->fetch(); };
$row = $load();
$required = env('ADMIN_2FA_REQUIRED', '1') === '1' && $row['role'] === 'admin';
// kewajiban ganti password lebih dulu
if (!empty($_SESSION['sec']['must_change'])) { header('Location: change_password.php?forced=1'); exit; }

$verifyPassword = function () use ($uid, &$errors): bool {
    $wait = sec_lock_remaining('pw', 'u' . $uid);
    if ($wait > 0) { $errors[] = sec_wait_text($wait); return false; }
    $s = db()->prepare('SELECT password FROM users WHERE id=?'); $s->execute([$uid]);
    if (password_verify((string)($_POST['password'] ?? ''), (string)$s->fetchColumn())) { sec_clear('pw', 'u' . $uid); return true; }
    sec_fail('pw', 'u' . $uid); $errors[] = 'Password salah.'; return false;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    if (!$avail) { $errors[] = '2FA belum bisa dipakai: isi APP_KEY di file .env (dan pastikan ekstensi OpenSSL aktif).'; }
    elseif ($act === 'enable' && !(int)$row['totp_enabled']) {
        $secret = $_SESSION['totp_setup'] ?? '';
        $used = null;
        if ($secret && totp_verify($secret, (string)($_POST['code'] ?? ''), null, $used)) {
            $codes = sec_recovery_new();
            db()->prepare('UPDATE users SET totp_secret=?, totp_enabled=1, totp_last_step=? WHERE id=?')->execute([sec_encrypt($secret), $used, $uid]);
            sec_recovery_save($uid, $codes);
            unset($_SESSION['totp_setup']); session_regenerate_id(true);
            audit_log('security', 'users', $uid, (string)$me['email'], '2FA diaktifkan oleh pemilik akun');
            $newCodes = $codes; $row = $load();
        } else { $errors[] = 'Kode tidak cocok. Pastikan jam ponsel akurat dan coba kode terbaru.'; }
    }
    elseif ($act === 'regen' && (int)$row['totp_enabled'] && $verifyPassword()) {
        $newCodes = sec_recovery_new(); sec_recovery_save($uid, $newCodes); $row = $load();
        audit_log('security', 'users', $uid, (string)$me['email'], 'Kode pemulihan 2FA dibuat ulang oleh pemilik akun');
    }
    elseif ($act === 'disable' && (int)$row['totp_enabled']) {
        if ($required) { $errors[] = 'Akun admin wajib memakai 2FA, jadi tidak dapat dinonaktifkan.'; }
        elseif ($verifyPassword()) {
            db()->prepare('UPDATE users SET totp_enabled=0, totp_secret=NULL, totp_last_step=NULL, recovery_codes=NULL WHERE id=?')->execute([$uid]);
            audit_log('security', 'users', $uid, (string)$me['email'], '2FA dinonaktifkan oleh pemilik akun');
            flash('Verifikasi dua langkah dinonaktifkan.'); header('Location: keamanan.php'); exit;
        }
    }
}

$enabled = (int)$row['totp_enabled'] === 1; $setup = null; $qr = '';
if (!$enabled && $avail) {
    if (empty($_SESSION['totp_setup']) || $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['new'])) $_SESSION['totp_setup'] = totp_secret_new();
    $setup = $_SESSION['totp_setup'];
    try { $qr = QrCode::svg(totp_uri($setup, (string)$me['email']), 180); } catch (Throwable $e) { $qr = ''; }
}
$fl = flash();
layout_top('Keamanan Akun', 'keamanan');
?>
<div class="page-head"><div><p class="mono eyebrow">AKUN SAYA</p><h1>Keamanan Akun</h1>
  <p class="muted">Kelola password dan verifikasi dua langkah (2FA) untuk akun <?= e($me['email']) ?>.</p></div></div>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<?php if (isset($_GET['setup']) && !$enabled): ?><div class="alert amber-note" style="margin-bottom:16px">Akun admin wajib mengaktifkan verifikasi dua langkah. Selesaikan pengaturan di bawah untuk melanjutkan.</div><?php endif ?>
<?php if (!$avail): ?><div class="alert red">2FA belum tersedia: isi <code>APP_KEY</code> di file <code>.env</code> (lihat <code>.env.example</code>) dan pastikan ekstensi OpenSSL aktif.</div><?php endif ?>
<?php foreach ($errors as $m): ?><div class="alert red"><?= e($m) ?></div><?php endforeach ?>

<div class="card pad">
  <h3>Password</h3>
  <p class="muted">Terakhir diganti: <?= $row['password_changed_at'] ? e(fdate($row['password_changed_at'])) : 'belum pernah (sejak akun dibuat)' ?>.</p>
  <p><a class="btn" href="change_password.php">Ganti password</a></p>
</div>

<div class="card pad">
  <h3>Verifikasi dua langkah (2FA) <?= $enabled ? '<span class="badge b-green">Aktif</span>' : '<span class="badge b-gray">Nonaktif</span>' ?></h3>

  <?php if ($newCodes): ?>
    <div class="alert amber-note" style="margin-bottom:12px"><b>Simpan kode pemulihan ini sekarang.</b> Tiap kode hanya bisa dipakai sekali bila ponsel hilang. Kode tidak akan ditampilkan lagi.</div>
    <div class="sec-codes"><?php foreach ($newCodes as $c): ?><code><?= e($c) ?></code><?php endforeach ?></div>
    <p><button class="btn" type="button" onclick="window.print()">Cetak</button></p>
  <?php endif ?>

  <?php if ($enabled): ?>
    <p class="muted">Setiap login meminta kode 6 digit dari aplikasi autentikator. Kode pemulihan tersisa: <b><?= sec_recovery_count($row['recovery_codes']) ?></b>.</p>
    <form method="post" class="sec-inline" autocomplete="off">
      <input type="hidden" name="_csrf" value="<?= csrf() ?>">
      <input type="password" name="password" placeholder="Password saat ini" autocomplete="current-password" required>
      <button class="btn" name="action" value="regen" onclick="return confirm('Kode pemulihan lama akan hangus. Lanjutkan?')">Buat ulang kode pemulihan</button>
      <?php if (!$required): ?><button class="btn" name="action" value="disable" onclick="return confirm('Nonaktifkan 2FA?')">Nonaktifkan 2FA</button><?php endif ?>
    </form>
    <?php if ($required): ?><p class="muted" style="margin-top:8px">2FA wajib untuk akun admin sehingga tidak dapat dinonaktifkan.</p><?php endif ?>
  <?php elseif ($setup): ?>
    <ol class="sec-steps">
      <li>Pasang aplikasi autentikator (Google Authenticator, Microsoft Authenticator, Authy, dsb.).</li>
      <li>Pindai kode QR ini, atau masukkan kunci manual.</li>
    </ol>
    <div class="sec-qr"><?= $qr ?: '<p class="muted">QR tidak dapat dibuat, gunakan kunci manual.</p>' ?>
      <div><p class="muted" style="margin-bottom:4px">Kunci manual (tipe: berbasis waktu)</p><code class="sec-key"><?= e(trim(chunk_split($setup, 4, ' '))) ?></code></div></div>
    <form method="post" class="sec-inline" autocomplete="off">
      <input type="hidden" name="_csrf" value="<?= csrf() ?>">
      <input type="text" name="code" inputmode="numeric" placeholder="Kode 6 digit" maxlength="7" autocomplete="one-time-code" required>
      <button class="btn primary" name="action" value="enable">Aktifkan 2FA</button>
    </form>
  <?php endif ?>
</div>
<?php layout_bottom();
