<?php
// Foto Hazard Observation untuk pengguna internal (wajib login). Pekerja kontraktor memakai portal (hazard_kontraktor.php).
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
menu_require('hazard');
if (!hazard_ready()) { http_response_code(404); exit('Tidak tersedia.'); }
hazard_photo_stream((int)($_GET['id'] ?? 0), (($_GET['k'] ?? '') === 'after') ? 'after' : 'before');
