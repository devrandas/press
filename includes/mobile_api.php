<?php
/** Pembantu endpoint JSON untuk aplikasi HP: tanpa redirect, balasan selalu JSON dan tidak disimpan cache. */
require_once __DIR__ . '/bootstrap.php';

function api_send(int $code, array $payload): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}
/** Wajib login. Mengembalikan data pengguna; 401 JSON bila sesi berakhir (HP menyimpan antrean dan meminta login ulang). */
function api_require_user(): array
{
    $u = user();
    if (!$u) api_send(401, ['ok' => false, 'login' => true, 'error' => 'Sesi berakhir. Masuk kembali; laporan tetap tersimpan di HP.']);
    sec_enforce(false);                       // segarkan akun; sesi basi / akun nonaktif -> sec_logout_and_go (redirect, dianggap login oleh klien)
    if (!empty($_SESSION['sec']['must_change'])) api_send(403, ['ok' => false, 'login' => true, 'error' => 'Anda harus mengganti password lebih dulu (buka aplikasi di browser).']);
    audit_ensure_schema();
    return user();
}
