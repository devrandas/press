<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

// SDS wajib dapat dibaca pekerja yang menangani bahan: cukup punya menu Bahan Kimia (Papan atau Register). Wajib login.
if (!(menu_can('kimia') || menu_can('chemicals')) || !kim_ready()) { http_response_code(403); exit('Akses ditolak'); }

$r = kim_sds_fetch((int)($_GET['id'] ?? 0));
$path = $r ? kim_file_path($r['file_stored']) : null;
// Pengguna biasa hanya mendapat SDS yang masih aktif (agar versi lama tidak terpakai); penyusun melihat semua versi.
if (!$r || !$path || !is_file($path) || ($r['status'] === 'Digantikan' && !can_write())) { http_response_code(404); exit('Berkas tidak ditemukan atau Anda tidak berhak mengunduhnya.'); }

$c = kim_chem_fetch((int)$r['chemical_id']);
$ext = doc_ext((string)$r['file_orig']);
$mime = kim_mime($ext);
$inline = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg'], true);
// nama unduhan: kode bahan + versi + ekstensi asli (tanpa karakter berbahaya)
$dl = preg_replace('/[^A-Za-z0-9._-]+/', '_', 'SDS_' . ($c['code'] ?? 'bahan') . '_' . $r['version']) . '.' . $ext;

while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $dl . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
