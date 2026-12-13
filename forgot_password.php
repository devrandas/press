<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_layout.php';
if (user()) { header('Location: index.php'); exit; }
$done = false; $err = '';
if (!sec_ensure_schema()) $err = 'Tabel keamanan belum siap. Jalankan migrate_security.sql lalu muat ulang.';
if (!$err && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim((string)($_POST['email'] ?? ''));
    $wait = max(sec_lock_remaining('reset', $email), sec_lock_remaining('ip', sec_ip()));
    if ($wait > 0) { $err = sec_wait_text($wait); }
    else {
        // setiap permintaan dihitung (batas 5 per 15 menit per email) agar tidak bisa dipakai membanjiri email
        sec_fail('reset', $email);
        $s = db()->prepare("SELECT id, name, email FROM users WHERE email=? AND is_active='Aktif' LIMIT 1"); $s->execute([$email]); $u = $s->fetch();
        if ($u) {
            $base = sec_base_url(true);   // tautan email hanya memakai APP_URL (bukan header Host yang bisa dipalsukan)
            $raw = sec_reset_token((int)$u['id'], 30);
            if ($base !== '') {
                $link = $base . '/reset_password.php?t=' . $raw;
                $ok = sec_send_mail($u['email'], 'Reset password ' . brand_title(),
                    "Halo " . $u['name'] . ",\n\nKami menerima permintaan reset password untuk akun Anda.\nBuka tautan berikut (berlaku 30 menit, sekali pakai):\n\n" . $link
                    . "\n\nJika bukan Anda yang meminta, abaikan email ini - password Anda tidak berubah.\n");
                if (!$ok) error_log('QHSES: email reset password tidak terkirim (cek MAIL_FROM & konfigurasi mail PHP).');
            } else {
                error_log('QHSES: APP_URL belum diisi di .env, email reset password tidak dikirim.');
            }
        }
        $done = true;   // jawaban sama untuk email terdaftar maupun tidak
    }
}
auth_top('Lupa password', 'Lupa password', 'Masukkan email akun Anda. Kami kirim tautan untuk membuat password baru.');
?>
  <?php if ($err): ?><div class="alert red"><?= e($err) ?></div><?php endif ?>
  <?php if ($done): ?>
    <div class="alert green">Jika email terdaftar, tautan reset sudah dikirim (berlaku 30 menit). Belum menerima? Periksa folder spam atau minta administrator membuatkan tautan reset.</div>
    <p class="forgot"><a href="login.php">Kembali ke halaman masuk</a></p>
  <?php else: ?>
  <form method="post" autocomplete="on">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>">
    <label>Email / User ID<input type="text" name="email" required autofocus></label>
    <button class="btn primary wide">Kirim tautan reset</button>
    <p class="forgot"><a href="login.php">Kembali ke halaman masuk</a></p>
  </form>
  <?php endif ?>
<?php auth_bottom();
