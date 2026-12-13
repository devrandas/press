<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/laporan.php';
require_login();
if (!sasaran_ready()) { http_response_code(500); exit('Tabel modul Sasaran belum ada. Jalankan migrate_sasaran.sql.'); }

@ini_set('memory_limit', '512M'); @set_time_limit(120);
$rid = (int)($_GET['review'] ?? 0); $rev = null; $actions = []; $integrity = null;
if ($rid) {
    $s = db()->prepare('SELECT m.*, e.name AS chair_name FROM management_reviews m LEFT JOIN employees e ON e.id = m.chair_id AND e.deleted_at IS NULL WHERE m.id = ? AND m.deleted_at IS NULL');
    $s->execute([$rid]); $rev = $s->fetch();
    if (!$rev) { http_response_code(404); exit('Tinjauan tidak ditemukan.'); }
    $actions = tm_actions($rid); $pkg = tm_package_for($rev); $integrity = tm_integrity($rev); $name = 'Laporan_Direksi_' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)$rev['code']) . '.pdf';
} else {
    $yr = (int)($_GET['y'] ?? date('Y'));
    if ($yr < 2000 || $yr > 2100) $yr = (int)date('Y');
    $pkg = tm_package($yr, $yr . '-01-01', $yr . '-12-31', null); $name = 'Laporan_Direksi_HSE_' . $yr . '.pdf';
}
try { $pdf = lap_build_pdf($pkg, $rev, $actions, user()['name'], $integrity); }
catch (Throwable $e) { error_log('QHSES laporan pdf: ' . $e->getMessage()); http_response_code(500); exit('Gagal membuat PDF: ' . htmlspecialchars(APP_DEBUG ? $e->getMessage() : 'terjadi kesalahan.')); }
audit_log('export', 'management_reviews', $rev ? (int)$rev['id'] : null, $rev ? $rev['code'] : null, 'Unduh PDF laporan direksi ' . ($rev ? $rev['code'] : 'tahun ' . $yr));
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/pdf');
header('Content-Disposition: ' . (isset($_GET['inline']) ? 'inline' : 'attachment') . '; filename="' . $name . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
echo $pdf;
