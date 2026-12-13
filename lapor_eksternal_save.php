<?php
// Simpan nomor dan tanggal laporan kecelakaan kerja ke Disnaker / BPJS Ketenagakerjaan.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/records.php';
require_login();
menu_require('incidents');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: lapor_eksternal.php'); exit; }
csrf_check();
$id = (int)($_POST['incident_id'] ?? 0);
$inc = rec_incident($id);
if (!$inc) { http_response_code(404); exit('Laporan insiden tidak ditemukan.'); }
[$ok, $msg] = ext_save($inc, $_POST);
flash($msg, $ok ? 'ok' : 'red');
header('Location: record_view.php?e=incident&id=' . $id . '#lapor-eksternal'); exit;
