<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/inspeksi.php';
require_login();
insp_require_ready();

$s = db()->prepare('SELECT filename FROM asset_inspection_photos WHERE id = ? AND deleted_at IS NULL');
$s->execute([(int)($_GET['id'] ?? 0)]);
$fn = $s->fetchColumn();
$path = $fn ? insp_path((string)$fn) : null;
if (!$path || !is_file($path)) { http_response_code(404); exit('Foto tidak ditemukan.'); }

while (ob_get_level()) ob_end_clean();
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
