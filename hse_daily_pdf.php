<?php
// Unduh Formulir HSE Harian (per site per tanggal) sebagai PDF. Data diambil dari yang tersimpan; laporan yang sudah disahkan memakai snapshot beku.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/hse_report.php';
require_once __DIR__ . '/includes/hse_mandat.php';
require_once __DIR__ . '/includes/hse_daily.php';
require_login();
if (!menu_can('hse_daily') && !hse_is_mandatee()) menu_require('hse_daily');   // sama dengan halaman formulir
if (!hse_mandat_ensure_schema()) { http_response_code(503); exit('Tabel site / mandat belum tersedia.'); }

$date = (string)($_GET['d'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) { http_response_code(400); exit('Format tanggal tidak valid (YYYY-MM-DD).'); }
$site = hse_site((int)($_GET['s'] ?? 0));
if (!$site) { http_response_code(404); exit('Site tidak ditemukan.'); }

try {
    $row = hse_daily_get((int)$site['id'], $date);
    $final = $row && in_array($row['status'], ['Disahkan', 'Diperiksa'], true);
    $D = [
        'area' => $row['area'] ?? '', 'weather' => hse_j($row['weather'] ?? ''), 'activities' => hse_j($row['activities'] ?? ''), 'manpower' => hse_j($row['manpower'] ?? ''),
        'housekeeping' => hse_j($row['housekeeping'] ?? ''), 'findings' => hse_j($row['findings'] ?? ''), 'incident_status' => hse_j($row['incident_status'] ?? ''),
    ];
    $D['manpower'] += ['rows' => [], 'overtime' => ['hse' => 0, 'office' => 0, 'site' => 0, 'hours' => 0], 'night' => ['hse' => 0, 'office' => 0, 'site' => 0, 'hours' => 0]];
    $auto = $final && !empty($row['snapshot']) ? hse_j($row['snapshot']) : hse_daily_auto($site, $date);
    $signer = $row && $row['signed_employee_id'] ? access_employee((int)$row['signed_employee_id']) : null;
    $checker = $row && $row['checked_by'] ? (string)(hse_one('SELECT name FROM users WHERE id = ?', [(int)$row['checked_by']]) ?: '') : '';
    $pdf = hse_daily_build_pdf($site, $date, $row, $D, $auto, $signer, $checker, $row ? hse_daily_intact($row) : null, user()['name']);
} catch (Throwable $ex) {
    error_log('QHSES hse_daily_pdf: ' . $ex->getMessage());
    http_response_code(500);
    exit('Gagal membuat PDF.');
}

$name = 'HSE_Harian_' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$site['name']) . '_' . $date . '.pdf';
$disp = isset($_GET['inline']) ? 'inline' : 'attachment';   // ?inline=1 untuk pratinjau di browser
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disp . '; filename="' . $name . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
echo $pdf;
