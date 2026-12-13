<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

// Laporan / SKP boleh dibaca semua yang punya menu Pesawat & Instalasi (pekerja berhak tahu status kelayakan alat). Wajib login.
if (!(menu_can('pjk3') || menu_can('reg_equipment')) || !pjk_ready()) { http_response_code(403); exit('Akses ditolak'); }

$r = pjk_insp_fetch((int)($_GET['id'] ?? 0));
$path = $r ? pjk_file_path($r['file_stored']) : null;
// Pengguna biasa hanya mendapat pemeriksaan yang masih aktif (bukan yang sudah Digantikan); penyusun melihat semua.
if (!$r || !$path || !is_file($path) || ($r['status'] === 'Digantikan' && !can_write())) { http_response_code(404); exit('Berkas tidak ditemukan atau Anda tidak berhak mengunduhnya.'); }

$e = pjk_equipment_fetch((int)$r['equipment_id']);
$ext = doc_ext((string)$r['file_orig']);
$inline = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg'], true);
$dl = preg_replace('/[^A-Za-z0-9._-]+/', '_', 'Uji_' . ($e['code'] ?? 'alat') . '_' . $r['test_date']) . '.' . $ext;

while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . (DOC_EXT[$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $dl . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
