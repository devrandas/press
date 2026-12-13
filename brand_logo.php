<?php
// Logo publik (dipakai halaman login & halaman verifikasi QR, jadi tanpa login). Hanya melayani PNG logo yang tersimpan.
require_once __DIR__ . '/includes/bootstrap.php';
$b = brand();
$f = $b['image'] !== '' ? brand_path($b['image'], 'png') : null;
if (!$f || !is_file($f)) { http_response_code(404); exit; }
header_remove('Pragma');
header('Content-Type: image/png');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=31536000, immutable'); // URL berversi (?v=kode), ganti logo = URL baru
header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 31536000) . ' GMT');
header('Content-Length: ' . filesize($f));
readfile($f);
