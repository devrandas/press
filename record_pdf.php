<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/records.php';
require_login();
rec_require_ready();

$e = (string)($_GET['e'] ?? '');
if (!rec_def($e)) { http_response_code(404); exit('Jenis laporan tidak dikenal.'); }
$r = rec_fetch($e, (int)($_GET['id'] ?? 0));
if (!$r) { http_response_code(404); exit('Laporan tidak ditemukan.'); }

@ini_set('memory_limit', '512M');
@set_time_limit(120);
try {
    $pdf = rec_build_pdf($e, $r, user()['name']);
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
