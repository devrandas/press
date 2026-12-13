<?php
/**
 * Header keamanan HTTP untuk semua halaman PHP (dipanggil dari bootstrap.php sebelum ada output).
 *
 *  - X-Frame-Options / frame-ancestors : halaman tidak boleh ditanam di iframe situs lain (cegah clickjacking pada form pengesahan).
 *  - X-Content-Type-Options            : browser tidak menebak jenis berkas.
 *  - Referrer-Policy, Permissions-Policy: kamera (scan QR) dan lokasi (lapor near miss) hanya untuk halaman sendiri.
 *  - Strict-Transport-Security         : hanya dikirim bila permintaan lewat HTTPS.
 *  - Content-Security-Policy           : membatasi sumber skrip / gaya / frame ke daftar yang dipakai aplikasi ini.
 *      Kebijakan masih mengizinkan 'unsafe-inline' karena banyak halaman memakai <script> / <style> / onclick sebaris;
 *      manfaat utamanya: object-src, base-uri, form-action, frame-ancestors, dan skrip hanya dari asal yang dikenal.
 *
 * Pengaturan di .env:
 *   SECURITY_CSP  = on (bawaan, ditegakkan) | report (hanya dilaporkan di konsol browser, tidak memblokir) | off
 *   SECURITY_HSTS = 1 (bawaan; hanya efektif di HTTPS) | 0 (matikan)
 *   SECURITY_HSTS_SUBDOMAINS = 0 (bawaan) | 1 (tambahkan includeSubDomains; pastikan SEMUA subdomain sudah HTTPS)
 * Halaman yang perlu header berbeda cukup memanggil header() lagi setelah bootstrap (nilai terakhir yang dipakai).
 */
function sec_csp_policy(): string
{
    $maps = 'https://maps.googleapis.com https://*.googleapis.com https://maps.gstatic.com https://*.gstatic.com';
    return implode('; ', [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline' $maps",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
        "font-src 'self' data: https://fonts.gstatic.com",
        "img-src 'self' data: blob: https:",
        "media-src 'self' blob:",
        "connect-src 'self' https://*.googleapis.com",
        "frame-src https://www.google.com",
        "worker-src 'self' blob:",
        "manifest-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'none'",
    ]);
}

function sec_send_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(self), geolocation=(self), microphone=(), payment=(), usb=(), interest-cohort=()');
    header('X-Permitted-Cross-Domain-Policies: none');
    header_remove('X-Powered-By');

    if ($https && (string)env('SECURITY_HSTS', '1') !== '0') {
        header('Strict-Transport-Security: max-age=15552000' . ((string)env('SECURITY_HSTS_SUBDOMAINS', '0') === '1' ? '; includeSubDomains' : ''));
    }

    $csp = strtolower(trim((string)env('SECURITY_CSP', 'on')));
    if ($csp === 'report') header('Content-Security-Policy-Report-Only: ' . sec_csp_policy());
    elseif ($csp !== 'off' && $csp !== '0') header('Content-Security-Policy: ' . sec_csp_policy());

    // CSP hanya berguna untuk halaman HTML. Pada PDF / gambar / JSON / unduhan, pembaca PDF di sebagian browser gagal
    // menampilkan berkas bila ada CSP (mis. object-src 'none'), jadi dicabut tepat sebelum header dikirim.
    header_register_callback(function (): void {
        foreach (headers_list() as $h) {
            if (stripos($h, 'Content-Type:') === 0 && stripos($h, 'text/html') === false) {
                header_remove('Content-Security-Policy'); header_remove('Content-Security-Policy-Report-Only');
                return;
            }
        }
    });
}
