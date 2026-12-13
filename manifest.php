<?php
// Manifest PWA: nama mengikuti pengaturan Branding. Tanpa login (browser mengambilnya tanpa cookie).
// Semua alamat relatif, jadi aplikasi boleh dipasang di subfolder (mis. /qhses/).
require_once __DIR__ . '/includes/bootstrap.php';
$name = 'QHSES ERP'; $short = 'QHSES';
try { $b = brand(); $name = trim($b['name'] . ' ' . $b['system']) ?: $name; $short = mb_substr(trim($b['name']) ?: $short, 0, 12); } catch (Throwable $e) {}
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo json_encode([
    'id' => './m.php',
    'name' => $name,
    'short_name' => $short,
    'description' => 'Lapor near miss dan inspeksi aset K3 dari lapangan.',
    'lang' => 'id',
    'start_url' => 'm.php?src=pwa',
    'scope' => './',
    'display' => 'standalone',
    'orientation' => 'portrait',
    'background_color' => '#f5f7f6',
    'theme_color' => '#0f766e',
    'icons' => [
        ['src' => 'assets/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'assets/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'assets/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    'shortcuts' => [
        ['name' => 'Lapor Near Miss', 'short_name' => 'Near Miss', 'url' => 'lapor.php?src=pwa', 'icons' => [['src' => 'assets/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png']]],
        ['name' => 'Scan QR Aset', 'short_name' => 'Scan QR', 'url' => 'scan.php?src=pwa', 'icons' => [['src' => 'assets/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png']]],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
