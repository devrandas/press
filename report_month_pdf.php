<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/records.php';
require_login();
rec_require_ready();

$e = (string)($_GET['e'] ?? 'incident');
if (!rec_def($e)) { http_response_code(404); exit('Jenis laporan tidak dikenal.'); }
$ym = (string)($_GET['month'] ?? date('Y-m'));
if (!rec_valid_month($ym)) { http_response_code(400); exit('Format bulan tidak valid (gunakan YYYY-MM).'); }

@ini_set('memory_limit', '512M');
@set_time_limit(300);
$recs = [];
foreach (rec_month_ids($e, $ym) as $id) { $r = rec_fetch($e, $id); if ($r) $recs[] = $r; }
try {
    $pdf = rec_build_month_pdf($e, $ym, $recs, user()['name']);
} catch (Throwable $ex) {
    http_response_code(500);
    exit('Gagal membuat PDF: ' . htmlspecialchars($ex->getMessage()));
}

$name = 'Rekap_' . ($e === 'incident' ? 'Insiden' : 'RCA') . '_' . $ym . '.pdf';
$disp = isset($_GET['inline']) ? 'inline' : 'attachment';
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disp . '; filename="' . $name . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
echo $pdf;
