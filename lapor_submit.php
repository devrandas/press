<?php
// Penerima laporan near miss dari HP (multipart). Dipanggil langsung oleh form atau oleh antrean offline.
require_once __DIR__ . '/includes/mobile_api.php';
require_once __DIR__ . '/includes/mobile_report.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); api_send(405, ['ok' => false, 'error' => 'Metode tidak diizinkan.']); }
$anon = !user() && field_public();
$u = $anon ? ['id' => 0, 'name' => '', 'employee_id' => null, 'anon' => true] : api_require_user();
if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0)
    api_send(413, ['ok' => false, 'error' => 'Ukuran foto melebihi batas server (' . ini_get('post_max_size') . '). Kurangi jumlah foto.']);
if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['_csrf'] ?? ''))) api_send(419, ['ok' => false, 'retry' => true, 'error' => 'Token keamanan kedaluwarsa.']);

[$code, $payload] = lapor_submit($_POST, capa_files('photos'), $u);
api_send($code, $payload);
