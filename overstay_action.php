<?php
// Simpan keterangan overtime pekerja yang berada di site melebihi batas jam (lihat includes/overstay.php). Mengembalikan JSON.
require_once __DIR__ . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function ovs_json(int $code, array $b): void { http_response_code($code); echo json_encode($b, JSON_UNESCAPED_UNICODE); exit; }

if (!user()) ovs_json(401, ['ok' => false, 'msg' => 'Sesi berakhir. Login ulang.']);
require_login(false);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') ovs_json(405, ['ok' => false, 'msg' => 'Metode tidak diizinkan.']);
if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['_csrf'] ?? ''))) ovs_json(419, ['ok' => false, 'msg' => 'Token keamanan basi. Muat ulang halaman.']);
if (!overstay_enabled() || !overstay_audience()) ovs_json(403, ['ok' => false, 'msg' => 'Akun ini tidak berwenang mengisi keterangan.']);

[$ok, $msg] = overstay_save_note((int)($_POST['id'] ?? 0), (string)($_POST['in'] ?? ''), (string)($_POST['overtime'] ?? ''), (string)($_POST['note'] ?? ''), audit_actor());
ovs_json($ok ? 200 : 422, ['ok' => $ok, 'msg' => $msg]);
