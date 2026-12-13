<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_layout.php';
header('Referrer-Policy: no-referrer');
if (user()) { header('Location: index.php'); exit; }
sec_ensure_schema();
$token = (string)($_POST['t'] ?? $_GET['t'] ?? ''); $errors = []; $u = null;
$wait = sec_lock_remaining('ip', sec_ip());
if ($wait > 0) { $errors[] = sec_wait_text($wait); }
else {
    $u = sec_reset_lookup($token);
    if (!$u) sec_fail('ip', sec_ip(), SEC_IP_MAX_FAILS);   // tebak-tebak token dibatasi per IP
}
if ($u && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $new = (string)($_POST['new'] ?? ''); $conf = (string)($_POST['confirm'] ?? '');
    if ($new !== $conf) $errors[] = 'Konfirmasi password tidak sama.';
    $iss = sec_password_issues($new, (string)$u['email'], (string)$u['name']);
    if ($iss) $errors[] = 'Password baru harus ' . implode(', ', $iss) . '.';
    if (!$errors) {
        sec_set_password((int)$u['id'], $new, false);
        db()->prepare('DELETE FROM password_resets WHERE user_id=?')->execute([$u['id']]);
        sec_clear('login', (string)$u['email']);   // buka kunci akun
        header('Location: login.php?msg=reset'); exit;
    }
}
auth_top('Reset password', 'Buat password baru', $u ? sec_password_rule_text() : '');
?>
  <?php foreach ($errors as $m): ?><div class="alert red"><?= e($m) ?></div><?php endforeach ?>
  <?php if (!$u): ?>
    <?php if (!$errors): ?><div class="alert red">Tautan reset tidak valid atau sudah kedaluwarsa.</div><?php endif ?>
    <p class="forgot"><a href="forgot_password.php">Minta tautan baru</a> · <a href="login.php">Masuk</a></p>
  <?php else: ?>
  <form method="post" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="t" value="<?= e($token) ?>">
    <label>Password baru<input type="password" name="new" autocomplete="new-password" minlength="10" required autofocus></label>
    <label>Ulangi password baru<input type="password" name="confirm" autocomplete="new-password" minlength="10" required></label>
    <button class="btn primary wide">Simpan password</button>
  </form>
  <?php endif ?>
<?php auth_bottom();
