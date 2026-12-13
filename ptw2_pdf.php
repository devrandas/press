<?php
// PDF PTW Kontraktor untuk pengguna internal (wajib login + akses menu PTW Kontraktor). Pekerja kontraktor memakai portal (a=pdf).
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
menu_require('ptw2');
if (!ptw2_ready()) { http_response_code(500); exit('Tabel PTW Kontraktor belum ada.'); }
$p = ptw2_permit((int)($_GET['id'] ?? 0));
if (!$p) { http_response_code(404); exit('Izin tidak ditemukan.'); }
ptw2_pdf_send($p, (string)(user()['name'] ?? ''));
