<?php
// Foto inspeksi PTW Kontraktor untuk pengguna internal (wajib login). Pekerja kontraktor memakai portal.
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
menu_require('ptw2');
if (!ptw2_ready()) { http_response_code(404); exit('Tidak tersedia.'); }
ptw2_photo_stream((int)($_GET['id'] ?? 0));
