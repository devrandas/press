<?php
// Alamat pengalihan (redirect URI) SSO: daftarkan  APP_URL/sso_callback.php  di Google Cloud Console / Entra ID / penyedia OIDC.
require_once __DIR__ . '/includes/bootstrap.php';
header('Cache-Control: no-store');
if (user()) { header('Location: index.php'); exit; }

$ready = sec_ensure_schema() && access_ensure_schema() && sso_ensure_schema();
audit_ensure_schema();   // kegagalan login juga dicatat di Jejak Audit

$r = null;
if (!$ready) {
    $r = ['ok' => false, 'error' => 'Tabel pendukung SSO belum siap. Jalankan migrate_security.sql, migrate_foreman.sql, dan migrate_sso.sql.', 'email' => ''];
} elseif (($wait = sec_lock_remaining('ip', sec_ip())) > 0) {
    $r = ['ok' => false, 'error' => sec_wait_text($wait), 'email' => ''];
} else {
    $r = sso_finish($_GET);
}

if (empty($r['ok'])) {
    $who = (string)($r['email'] ?? '');
    audit_log('login_failed', 'auth', null, mb_substr($who !== '' ? $who : '(SSO)', 0, 120), 'Login SSO gagal: ' . mb_substr((string)$r['error'], 0, 300), null,
        ['id' => null, 'name' => $who !== '' ? mb_substr($who, 0, 150) : '(SSO)', 'role' => null]);
    $_SESSION['sso_error'] = (string)$r['error'];
    header('Location: login.php'); exit;
}

$u = $r['user'];
if ((int)$u['totp_enabled'] === 1 && sec_2fa_available() && !sso_trust_idp_mfa()) {   // kebijakan: tetap minta 2FA aplikasi
    session_regenerate_id(true);
    $_SESSION['pending2fa'] = ['id' => (int)$u['id'], 't' => time(), 'next' => $r['next']];
    header('Location: login_2fa.php'); exit;
}
sec_complete_login($u, 'SSO ' . sso_provider());
$_SESSION['sso_login'] = 1;
header('Location: ' . $r['next']); exit;
