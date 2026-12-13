<?php
// Simpan form Gas Testing Result untuk PTW Ruang Terbatas. Hanya HSE (departemen HSE & Kualitas) yang boleh membuat.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/ptw.php';
require_login();
menu_require('permits');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: module.php?m=permits'); exit; }
csrf_check();
$id = (int)($_POST['permit_id'] ?? 0);
$r = ptw_fetch_by_id($id);
if (!$r) { http_response_code(404); exit('Izin kerja tidak ditemukan.'); }
$back = 'ptw_view.php?id=' . $id . '#gas';
[$gid, $err, $result, $why] = ptw_gas_save($r, $_POST) + [null, null, null, []];
if ($err) flash($err, 'red');
elseif ($result === 'Aman') flash('Gas Testing Result tersimpan: AMAN. Anda kini dapat menandatangani tahap HSE.');
else flash('Gas Testing Result tersimpan: TIDAK AMAN (' . implode('; ', $why) . '). Ruang tidak boleh dimasuki; lakukan ventilasi dan uji ulang.', 'red');
header('Location: ' . $back); exit;
