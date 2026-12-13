<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_layout.php';
$p = $_SESSION['pending2fa'] ?? null;
if (user() || !$p || time() - (int)$p['t'] > 600) { unset($_SESSION['pending2fa']); header('Location: login.php'); exit; }
$ident = 'u' . (int)$p['id']; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (isset($_POST['cancel'])) { unset($_SESSION['pending2fa']); header('Location: login.php'); exit; }
    $wait = max(sec_lock_remaining('2fa', $ident), sec_lock_remaining('ip', sec_ip()));
    if ($wait > 0) { $err = sec_wait_text($wait); }
    else {
        $s = db()->prepare("SELECT * FROM users WHERE id=? AND is_active='Aktif'"); $s->execute([$p['id']]); $u = $s->fetch();
        $code = trim((string)($_POST['code'] ?? '')); $ok = false;
        if ($u && (int)$u['totp_enabled'] === 1) {
            $secret = sec_decrypt($u['totp_secret']);
            if (preg_match('/^\d{3}\s?\d{3}$/', $code) && $secret) {
                $used = null;
                if (totp_verify($secret, $code, $u['totp_last_step'] !== null ? (int)$u['totp_last_step'] : null, $used)) {
                    db()->prepare('UPDATE users SET totp_last_step=? WHERE id=?')->execute([$used, $u['id']]); $ok = true;
                }
            } elseif ($code !== '') {
                $ok = sec_recovery_use($u, $code);
            }
        }
        if ($ok) {
            sec_clear('2fa', $ident);
            $next = safe_next($p['next'] ?? '');
            sec_complete_login($u);
            header('Location: ' . $next); exit;
        }
        sec_fail('2fa', $ident); sec_fail('ip', sec_ip(), SEC_IP_MAX_FAILS);
        audit_log('login_failed', 'auth', (int)$p['id'], $u ? (string)$u['email'] : null, 'Login gagal: kode 2FA tidak valid', null,
            ['id' => (int)$p['id'], 'name' => $u ? (string)$u['name'] : ('user #' . (int)$p['id']), 'role' => null]);
        $wait = max(sec_lock_remaining('2fa', $ident), sec_lock_remaining('ip', sec_ip()));
        $err = $wait > 0 ? sec_wait_text($wait) : 'Kode tidak valid atau sudah dipakai.';
    }
}
auth_top('Verifikasi 2 langkah', 'Verifikasi dua langkah', 'Masukkan kode 6 digit dari aplikasi autentikator, atau salah satu kode pemulihan.');
?>
  <?php if ($err): ?><div class="alert red"><?= e($err) ?></div><?php endif ?>
  <form method="post" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>">
    <label>Kode verifikasi<input type="text" name="code" inputmode="text" autocomplete="one-time-code" placeholder="123 456" maxlength="16" required autofocus></label>
    <button class="btn primary wide">Verifikasi</button>
    <p class="forgot"><button class="linklike" name="cancel" value="1" formnovalidate>Kembali ke halaman masuk</button></p>
  </form>
<?php auth_bottom();
