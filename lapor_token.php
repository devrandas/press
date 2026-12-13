<?php
// Token CSRF segar untuk pengiriman laporan dari antrean offline (token di halaman yang tersimpan bisa basi).
require_once __DIR__ . '/includes/mobile_api.php';
if (!user() && field_public()) api_send(200, ['ok' => true, 'csrf' => csrf(), 'name' => '']);   // pelapor tanpa login
$u = api_require_user();
api_send(200, ['ok' => true, 'csrf' => csrf(), 'name' => (string)$u['name']]);
