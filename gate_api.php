<?php
// API JSON Gerbang HP: ?a=ping (GET) | snapshot (GET) | lookup&t= (GET) | sync (POST JSON, header X-CSRF-Token).
require_once __DIR__ . '/includes/mobile_api.php';
require_once __DIR__ . '/includes/gate_offline.php';

$u = api_require_user();
if (!menu_can('gate') || !kont_gate_can_operate()) api_send(403, ['ok' => false, 'error' => 'Akun ini tidak punya akses Gerbang.']);
if (!gate_offline_enabled()) api_send(403, ['ok' => false, 'error' => 'Mode offline Gerbang dimatikan (GATE_OFFLINE=0).']);
if (!kont_ready() || !gate_ensure_schema()) api_send(500, ['ok' => false, 'error' => 'Database belum siap. Jalankan migrate_kontraktor.sql dan migrate_gerbang_offline.sql.']);

$a = (string)($_GET['a'] ?? '');
$base = ['ok' => true, 'csrf' => csrf(), 'uid' => (int)$u['id'], 'name' => (string)$u['name'], 'server_ts' => time(), 'tz' => gate_tz_offset_min()];

if ($a === 'ping' && $_SERVER['REQUEST_METHOD'] === 'GET') api_send(200, $base);

if ($a === 'snapshot' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $snap = gate_snapshot();
    audit_log('gate_roster', 'gate', null, null, 'Unduh daftar offline Gerbang (' . $snap['count'] . ' orang)');
    api_send(200, $base + $snap);
}

if ($a === 'lookup' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $t = strtolower(trim((string)($_GET['t'] ?? '')));
    if (!preg_match('/^[0-9a-f]{16,64}$/', $t)) api_send(400, ['ok' => false, 'found' => false, 'error' => 'Kode QR tidak valid.']);
    $p = gate_lookup($t);
    if (!$p) api_send(404, ['ok' => false, 'found' => false, 'error' => 'QR tidak dikenal.']);
    api_send(200, $base + ['found' => true, 'person' => $p]);
}

if ($a === 'sync' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) api_send(419, ['ok' => false, 'retry' => true, 'error' => 'Token keamanan basi.']);
    $raw = (string)file_get_contents('php://input', false, null, 0, 262145);
    if (strlen($raw) > 262144) api_send(413, ['ok' => false, 'error' => 'Permintaan terlalu besar.']);
    $body = json_decode($raw, true);
    if (!is_array($body) || !isset($body['events']) || !is_array($body['events'])) api_send(400, ['ok' => false, 'error' => 'Format permintaan tidak valid.']);
    $events = array_values(array_filter($body['events'], 'is_array'));
    $events = array_slice($events, 0, 200);
    usort($events, function ($x, $y) { return ((int)($x['ts'] ?? 0)) <=> ((int)($y['ts'] ?? 0)); });   // urut waktu scan: status akhir benar
    $results = []; $tally = ['ok' => 0, 'ok_warn' => 0, 'dup' => 0, 'skipped' => 0, 'late' => 0, 'rejected' => 0, 'foreign' => 0, 'error' => 0];
    foreach ($events as $ev) {
        $r = gate_process_event($ev, (int)$u['id']);
        $results[] = $r;
        $tally[$r['code']] = ($tally[$r['code']] ?? 0) + 1;
    }
    if ($results) audit_log('gate_sync', 'gate', null, null, 'Sinkron ' . count($results) . ' catatan gerbang offline: ' . $tally['ok'] . ' ok, ' . $tally['ok_warn'] . ' perlu diperiksa, '
        . $tally['dup'] . ' ganda, ' . $tally['skipped'] . ' dilewati, ' . $tally['late'] . ' urutan lampau, ' . $tally['rejected'] . ' ditolak');
    api_send(200, $base + ['results' => $results]);
}

api_send(400, ['ok' => false, 'error' => 'Permintaan tidak dikenal.']);
