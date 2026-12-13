<?php
// Kredensial & pengaturan sensitif TIDAK lagi disimpan di sini.
// Semuanya dibaca dari file .env di luar folder web (lihat .env.example & README).
require_once __DIR__ . '/includes/env.php';
env_load();

define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_NAME', env('DB_NAME', 'qhses_erp'));
define('DB_USER', env('DB_USER', ''));
define('DB_PASS', env('DB_PASS', ''));

define('APP_ENV', env('APP_ENV', 'production'));      // production | local
define('APP_DEBUG', env('APP_DEBUG', '0') === '1');   // true = tampilkan detail error DB (jangan di produksi)

define('APP_NAME', 'Padli QHSES');
define('APP_COMPANY', 'Padli Batam');
define('PER_PAGE', 15);
// Alamat publik aplikasi (tanpa garis miring di akhir), dibaca dari .env. WAJIB diisi di produksi:
// dipakai untuk isi QR Code verifikasi dan tautan reset password di email.
define('APP_URL', rtrim((string)env('APP_URL', ''), '/'));
// Kunci Google Maps JavaScript API (opsional): bila diisi, peta di Lapor Near Miss bisa digeser / diketuk untuk mengoreksi titik
define('GMAPS_API_KEY', trim((string)env('GMAPS_API_KEY', '')));
date_default_timezone_set('Asia/Jakarta');
