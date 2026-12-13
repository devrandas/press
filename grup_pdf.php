<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/grup.php';
require_login();

$e = (string)($_GET['e'] ?? '');
$def = grp_def($e);
if (!$def) { http_response_code(404); exit('Jenis dokumen tidak dikenal.'); }
menu_require($def['module']);
$r = grp_fetch($e, (int)($_GET['id'] ?? 0));
if (!$r) { http_response_code(404); exit('Data tidak ditemukan.'); }

@ini_set('memory_limit', '256M');
@set_time_limit(60);
try {
    $pdf = grp_build_pdf($e, $r, user()['name']);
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
