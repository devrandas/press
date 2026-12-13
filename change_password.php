<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_login(false);   // halaman ini harus bisa dibuka saat ganti password diwajibkan
$me = user(); $forced = !empty($_SESSION['sec']['must_change']); $errors = [];
$noLocal = !sso_user_has_local_pw((int)$me['id']);   // akun hasil SSO: belum punya password aplikasi (dipakai untuk konfirmasi tanda tangan digital)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cur = (string)($_POST['current'] ?? ''); $new = (string)($_POST['new'] ?? ''); $conf = (string)($_POST['confirm'] ?? '');
    $wait = sec_lock_remaining('pw', 'u' . $me['id']);
    if ($wait > 0) { $errors[] = sec_wait_text($wait); }
    else {
        $s = db()->prepare('SELECT password FROM users WHERE id=?'); $s->execute([$me['id']]); $hash = (string)$s->fetchColumn();
        if (!$noLocal && !password_verify($cur, $hash)) { $errors[] = 'Password saat ini salah.'; sec_fail('pw', 'u' . $me['id']); }
        else {
            if ($new !== $conf) $errors[] = 'Konfirmasi password baru tidak sama.';
            if (!$noLocal && hash_equals($cur, $new)) $errors[] = 'Password baru harus berbeda dari password saat ini.';
            $iss = sec_password_issues($new, (string)$me['email'], (string)$me['name']);
            if ($iss) $errors[] = 'Password baru harus ' . implode(', ', $iss) . '.';
            if (!$errors) {
                sec_clear('pw', 'u' . $me['id']);
                $at = sec_set_password((int)$me['id'], $new, false);
                session_regenerate_id(true);
                $_SESSION['user']['pv'] = $at;
                flash('Password berhasil diubah.');
                header('Location: index.php'); exit;
            }
        }
    }
}
$fl = flash();
layout_top('Ganti Password', 'chpw');
?>
<div class="page-head"><div><p class="mono eyebrow">AKUN SAYA</p><h1><?= $noLocal ? 'Buat Password Aplikasi' : 'Ganti Password' ?></h1>
  <p class="muted"><?= e(sec_password_rule_text()) ?></p></div></div>
<?php if ($noLocal): ?><div class="alert amber-note" style="margin-bottom:16px">Anda masuk lewat SSO. Password aplikasi hanya dipakai untuk mengonfirmasi tanda tangan digital (PTW, CAPA, laporan insiden). Login tetap lewat SSO.</div><?php endif ?>
<?php if ($forced): ?><div class="alert amber-note" style="margin-bottom:16px">Anda wajib mengganti password sebelum dapat memakai aplikasi (akun baru, password direset, atau masih memakai password bawaan).</div><?php endif ?>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<?php foreach ($errors as $m): ?><div class="alert red"><?= e($m) ?></div><?php endforeach ?>
<form method="post" class="card form" autocomplete="off" style="max-width:520px">
  <input type="hidden" name="_csrf" value="<?= csrf() ?>">
  <div class="fgrid" style="grid-template-columns:1fr">
    <?php if (!$noLocal): ?><label>Password saat ini<input type="password" name="current" autocomplete="current-password" required autofocus></label><?php endif ?>
    <label>Password baru<input type="password" name="new" autocomplete="new-password" minlength="10" required></label>
    <label>Ulangi password baru<input type="password" name="confirm" autocomplete="new-password" minlength="10" required></label>
  </div>
  <div class="form-foot"><button class="btn primary">Simpan password</button></div>
</form>
<?php layout_bottom();
