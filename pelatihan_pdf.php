<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/pelatihan.php';
require_login();
menu_require('training_records');
if (!trn_ensure_schema()) { http_response_code(500); exit('Pembaruan database diperlukan: jalankan migrate_pelatihan.sql di phpMyAdmin.'); }

$r = trn_fetch_by_id((int)($_GET['id'] ?? 0));
if (!$r) { http_response_code(404); exit('Catatan pelatihan tidak ditemukan.'); }

@ini_set('memory_limit', '256M');
try { $pdf = trn_build_pdf($r, user()['name']); }
catch (Throwable $ex) { http_response_code(500); exit('Gagal membuat PDF: ' . htmlspecialchars($ex->getMessage())); }

$name = 'Sertifikat_' . preg_replace('/[^A-Za-z0-9._-]/', '_', trn_cert_no($r)) . '.pdf';
$disp = isset($_GET['inline']) ? 'inline' : 'attachment';
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disp . '; filename="' . $name . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
echo $pdf;
