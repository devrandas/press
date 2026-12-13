<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

// Berkas dokumen terkendali: wajib login. Penyusun melihat semua revisi; pengguna lain hanya revisi yang sedang berlaku.
$s = db()->prepare('SELECT r.*, d.status AS doc_status, d.doc_no FROM document_revisions r JOIN documents d ON d.id = r.document_id
    WHERE r.id = ? AND r.deleted_at IS NULL AND d.deleted_at IS NULL');
$s->execute([(int)($_GET['id'] ?? 0)]);
$r = $s->fetch();
$path = $r ? doc_file_path($r['file_stored']) : null;
if (!$r || !$path || !is_file($path) || !doc_file_visible(['status' => $r['doc_status']], $r, doc_can_write())) { http_response_code(404); exit('Berkas tidak ditemukan atau Anda tidak berhak mengunduhnya.'); }

$ext = doc_ext((string)$r['file_orig']);
$mime = DOC_EXT[$ext] ?? 'application/octet-stream';
$inline = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg'], true);
// nama unduhan: nomor dokumen + revisi + ekstensi asli (tanpa karakter berbahaya)
$dl = preg_replace('/[^A-Za-z0-9._-]+/', '_', $r['doc_no'] . '_' . doc_rev_label($r['rev_no'])) . '.' . $ext;

while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $dl . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
