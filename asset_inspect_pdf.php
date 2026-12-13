<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/inspeksi.php';
require_login();
insp_require_ready();

$id = (int)($_GET['id'] ?? 0);
$r = insp_fetch($id);
if (!$r) { http_response_code(404); exit('Inspeksi tidak ditemukan.'); }

try {
    $pdf = insp_build_pdf($r, insp_items($id), insp_photos($id), user()['name']);
} catch (Throwable $ex) {
    http_response_code(500);
    exit('Gagal membuat PDF: ' . htmlspecialchars($ex->getMessage()));
}

$name = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$r['code']) . '.pdf';
$disp = isset($_GET['inline']) ? 'inline' : 'attachment';
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disp . '; filename="' . $name . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
echo $pdf;
