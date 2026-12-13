<?php
// Penerima aksi alur persetujuan (ajukan / tanda tangan / tolak / tarik) dari halaman detail dokumen.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/approval.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Metode tidak diizinkan.'); }
csrf_check();

$entity = (string)($_POST['entity'] ?? '');
$id = (int)($_POST['id'] ?? 0);
if (!isset(approval_entities()[$entity]) || $id < 1) { http_response_code(400); exit('Permintaan tidak valid.'); }

[$ok, $msg] = approval_act($entity, $id, (string)($_POST['do'] ?? ''), [
    'password' => (string)($_POST['sign_password'] ?? ''),
    'totp'     => (string)($_POST['sign_totp'] ?? ''),
    'note'     => (string)($_POST['note'] ?? ''),
]);
flash($msg, $ok ? 'ok' : 'red');
header('Location: ' . approval_view_url($entity, $id));
exit;
