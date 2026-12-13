<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/capa.php';
require_login();
capa_require_ready();

$id = (int)($_GET['id'] ?? 0);
$r = capa_fetch($id);
if (!$r) { http_response_code(404); exit('CAPA tidak ditemukan.'); }

try {
    $pdf = capa_build_pdf($r, capa_photos($id), user()['name']);
} catch (Throwable $ex) {
    http_response_code(500);
    exit('Gagal membuat PDF: ' . htmlspecialchars($ex->getMessage()));
}

$name = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$r['code']) . '.pdf';
$disp = isset($_GET['inline']) ? 'inline' : 'attachment'; // ?inline=1 untuk pratinjau di browser
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disp . '; filename="' . $name . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
echo $pdf;
