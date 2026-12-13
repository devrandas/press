<?php
// Memulai login SSO: simpan state / nonce / PKCE di sesi lalu alihkan ke penyedia identitas (Google Workspace, Microsoft Entra ID, OIDC lain).
require_once __DIR__ . '/includes/bootstrap.php';
header('Cache-Control: no-store');
$next = safe_next($_GET['next'] ?? '');
if (user()) { header('Location: ' . $next); exit; }

if (!sso_enabled()) {
    $_SESSION['sso_error'] = 'SSO belum diaktifkan atau konfigurasinya belum lengkap. Hubungi admin.';
    header('Location: login.php'); exit;
}
if (!sec_ensure_schema()) { $_SESSION['sso_error'] = 'Tabel keamanan belum siap. Jalankan migrate_security.sql.'; header('Location: login.php'); exit; }
$wait = sec_lock_remaining('ip', sec_ip());
if ($wait > 0) { $_SESSION['sso_error'] = sec_wait_text($wait); header('Location: login.php'); exit; }

$url = sso_begin($next);
if (!$url) {
    $_SESSION['sso_error'] = 'Tidak dapat menghubungi penyedia identitas. Coba lagi sebentar, atau masuk dengan password.';
    header('Location: login.php'); exit;
}
header('Location: ' . $url); exit;
