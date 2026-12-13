<?php
// Endpoint JSON pemindai Gerbang (gate.php): satu QR dipindai = check-in atau check-out otomatis. Lihat includes/gate_auto.php.
// POST JSON {t: token QR, do?: 'in'|'out' (hanya untuk Batalkan)}, header X-CSRF-Token.
require_once __DIR__ . '/includes/mobile_api.php';

$u = api_require_user();
if (!menu_can('gate') || !kont_gate_can_operate()) api_send(403, ['ok' => false, 'tone' => 'red', 'title' => 'AKSES DITOLAK', 'message' => 'Akun ini tidak punya akses Gerbang.']);
if (!gate_auto_enabled()) api_send(403, ['ok' => false, 'tone' => 'red', 'title' => 'NONAKTIF', 'message' => 'Check-in otomatis dimatikan (GATE_AUTO=0). Gunakan halaman verifikasi.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_send(405, ['ok' => false, 'message' => 'Gunakan POST.']);
if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) api_send(419, ['ok' => false, 'tone' => 'red', 'title' => 'SESI BASI', 'message' => 'Muat ulang halaman Gerbang.', 'reload' => true]);
if (!kont_ready()) api_send(500, ['ok' => false, 'tone' => 'red', 'title' => 'DATABASE', 'message' => 'Database belum dimigrasi.']);

$body = json_decode((string)file_get_contents('php://input', false, null, 0, 2049), true);
$t = strtolower(trim((string)($body['t'] ?? '')));
$force = in_array($body['do'] ?? '', ['in', 'out'], true) ? (string)$body['do'] : null;
$confirm = !empty($body['confirm']);   // petugas sudah verifikasi ulang identitas setelah peringatan QR ganda
$hit = preg_match('/^[a-f0-9]{32}$/', $t) ? kont_find_by_token($t) : null;
if (!$hit) api_send(404, ['ok' => false, 'tone' => 'red', 'title' => 'QR TIDAK DIKENAL', 'message' => 'QR tidak cocok dengan pass atau kartu mana pun. Tolak masuk dan hubungi HSE.']);

$type = $hit['type']; $r = $hit['row']; $worker = $type === 'worker';
[$ok, $msg, $code, $action, $info] = gate_auto_run($type, $r, $t, $force, $confirm);

$tbl = $worker ? 'contractor_workers' : 'visits';
$s = db()->prepare("SELECT on_site, last_in_at FROM `$tbl` WHERE id = ?"); $s->execute([(int)$r['id']]); $st = $s->fetch() ?: ['on_site' => 0, 'last_in_at' => null];
$dec = $worker ? kont_worker_decision($r) : kont_visit_decision($r);
$verify = $code === 'verify';
$tone = $ok ? ($action === 'in' ? 'green' : 'gray') : ($verify ? 'amber' : 'red');
$title = $ok ? ($action === 'in' ? 'CHECK-IN BERHASIL' : 'CHECK-OUT BERHASIL') : ($verify ? 'QR SUDAH DIPINDAI SEBELUMNYA' : 'DITOLAK');
api_send(200, [
    'ok' => $ok, 'action' => $action, 'code' => $code, 'tone' => $tone, 'title' => $title, 'message' => $msg,
    'name' => (string)($worker ? $r['name'] : $r['visitor_name']), 'company' => (string)($worker ? ($r['contractor_name'] ?? '') : ($r['company'] ?? '')),
    'detail' => (string)($worker ? ($r['position'] ?? '') : ($r['host_name'] ?? '')), 'kind' => $worker ? 'Pekerja kontraktor' : 'Tamu',
    'photo' => $worker && kfoto_has($r) ? kfoto_url($r) : null, 'on_site' => (int)$st['on_site'],
    'needs_verify' => $verify, 'flag' => $info, 'flagged' => $verify || (bool)gate_flag_open($type, (int)$r['id']),
    'reasons' => $ok ? [] : ($verify ? array_values($info['reasons'] ?? []) : array_values($dec['reasons'])), 'warnings' => array_values($dec['warnings']), 'can_undo' => $ok && !$force,
    'csrf' => csrf(),
]);
