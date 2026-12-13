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

$f = ($_GET['f'] ?? 'doc') === 'xls' ? 'xls' : 'doc';
$html = "\xEF\xBB\xBF" . grp_export_html($e, $r, $f, user()['name']);
$name = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$r['code']) . '.' . $f;
while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . ($f === 'xls' ? 'application/vnd.ms-excel' : 'application/msword') . '; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . strlen($html));
header('Cache-Control: private, no-store');
echo $html;
