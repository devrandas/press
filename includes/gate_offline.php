<?php
/**
 * Mode offline Gerbang (gate_hp.php): daftar orang yang boleh/tidak boleh masuk diunduh ke HP satpam (IndexedDB),
 * check-in / check-out dicatat di HP saat tak ada sinyal lalu disinkronkan oleh gate_api.php.
 *
 * Keamanan data di HP: token QR TIDAK disimpan (hanya sidik SHA-256-nya), tanpa No. HP / ID / kendaraan, daftar kedaluwarsa
 * otomatis (GATE_OFFLINE_MAX_HOURS: check-in offline ditolak; GATE_OFFLINE_PURGE_HOURS: dihapus) dan dihapus saat keluar akun.
 * Catatan offline hanya diterima dari akun yang sama dengan yang mencatatnya, dan setiap catatan punya UUID (anti ganda).
 */

function gate_offline_enabled(): bool { return (string)env('GATE_OFFLINE', '1') === '1'; }
function gate_max_hours(): int { return max(1, min(168, (int)env('GATE_OFFLINE_MAX_HOURS', '36'))); }
function gate_purge_hours(): int { return max(gate_max_hours(), min(336, (int)env('GATE_OFFLINE_PURGE_HOURS', '96'))); }
function gate_event_max_age(): int { return max(1, min(720, (int)env('GATE_OFFLINE_EVENT_MAX_AGE_HOURS', '96'))); }
function gate_snapshot_cap(): int { return max(100, min(20000, (int)env('GATE_SNAPSHOT_MAX', '3000'))); }
function gate_tz_offset_min(): int { return (int)round((int)date('Z') / 60); }
function gate_token_hash(string $t): string { return hash('sha256', strtolower($t)); }

function gate_ensure_schema(): bool
{
    if (!empty($_SESSION['_gate_schema_v1'])) return true;
    try {
        $pdo = db();
        $has = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='site_access_log'
            AND COLUMN_NAME IN ('client_uuid','source','synced_at')")->fetchAll(PDO::FETCH_COLUMN);
        try {
            if (!in_array('client_uuid', $has, true)) $pdo->exec('ALTER TABLE `site_access_log` ADD COLUMN `client_uuid` CHAR(36) NULL, ADD UNIQUE KEY `uq_sal_uuid` (`client_uuid`)');
            if (!in_array('source', $has, true)) $pdo->exec("ALTER TABLE `site_access_log` ADD COLUMN `source` VARCHAR(10) NOT NULL DEFAULT 'online'");
            if (!in_array('synced_at', $has, true)) $pdo->exec('ALTER TABLE `site_access_log` ADD COLUMN `synced_at` DATETIME NULL');
        } catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }
        $_SESSION['_gate_schema_v1'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES gate offline schema: ' . $e->getMessage());
        return false;
    }
}

/** Entri tamu. Alasan karena TANGGAL dinetralkan di server; HP menilai tanggal sendiri (from / until) agar tetap benar lewat tengah malam. */
function gate_visit_entry(array $r): array
{
    $today = date('Y-m-d');
    $from = (string)($r['visit_date'] ?? ''); $to = (string)(($r['valid_until'] ?? '') ?: $from);
    $n = $r; $n['visit_date'] = $today; $n['valid_until'] = $today;
    $dec = kont_visit_decision($n);
    return [
        'k' => 'v' . (int)$r['id'], 'h' => !empty($r['token']) ? gate_token_hash((string)$r['token']) : null, 't' => 'v', 'id' => (int)$r['id'], 'fl' => isset(gate_flag_open_set()['v' . (int)$r['id']]) ? 1 : 0,
        'c' => (string)($r['code'] ?? ''), 'n' => (string)($r['visitor_name'] ?? ''), 'co' => (string)($r['company'] ?? ''),
        'rs' => array_values($dec['reasons']), 'wr' => array_values($dec['warnings']), 'hd' => ($r['status'] ?? '') === 'Dibatalkan',
        'on' => (int)$r['on_site'], 'in' => $r['last_in_at'] ?: null, 'ar' => (string)($r['area_risk'] ?? ''),
        'from' => $from !== '' ? $from : null, 'until' => $to !== '' ? $to : null,
    ];
}

/** Entri pekerja kontraktor. 'until' = tanggal terakhir induksi / sertifikat wajib masih berlaku. */
function gate_worker_entry(array $w, array $certs, ?array $contractor): array
{
    $dec = kont_worker_decision($w, $contractor, $certs);
    $cand = [];
    if (!empty($w['induction_expiry'])) $cand[] = (string)$w['induction_expiry'];
    $byType = [];
    foreach ($certs as $c) {
        if (($c['is_required'] ?? 'Ya') === 'Tidak') continue;
        $key = ($c['cert_type'] ?? '') === 'Lainnya' ? 'x' . $c['id'] : (string)$c['cert_type'];
        $exp = !empty($c['expiry_date']) ? (string)$c['expiry_date'] : '9999-12-31';
        if (!isset($byType[$key]) || $exp > $byType[$key]) $byType[$key] = $exp;   // perpanjangan = baris baru; yang terpanjang dipakai
    }
    foreach ($byType as $exp) if ($exp !== '9999-12-31') $cand[] = $exp;
    return [
        'k' => 'w' . (int)$w['id'], 'h' => !empty($w['token']) ? gate_token_hash((string)$w['token']) : null, 't' => 'w', 'id' => (int)$w['id'], 'fl' => isset(gate_flag_open_set()['w' . (int)$w['id']]) ? 1 : 0,
        'c' => (string)($w['code'] ?? ''), 'n' => (string)($w['name'] ?? ''), 'co' => (string)($w['contractor_name'] ?? ''),
        'rs' => array_values($dec['reasons']), 'wr' => array_values($dec['warnings']), 'hd' => false,
        'on' => (int)$w['on_site'], 'in' => $w['last_in_at'] ?: null, 'ar' => '', 'from' => null, 'until' => $cand ? min($cand) : null,
    ];
}

/** Daftar untuk HP: tamu pada jendela [kemarin, besok] atau yang masih di lokasi, dan pekerja kontraktor aktif. */
function gate_snapshot(): array
{
    $pdo = db(); $cap = gate_snapshot_cap(); $people = [];
    $s = $pdo->prepare('SELECT * FROM visits WHERE deleted_at IS NULL AND (on_site = 1 OR (visit_date <= ? AND COALESCE(valid_until, visit_date) >= ?)) ORDER BY id DESC LIMIT ' . $cap);
    $s->execute([date('Y-m-d', strtotime('+1 day')), date('Y-m-d', strtotime('-1 day'))]);
    foreach ($s->fetchAll() as $r) {
        if (empty($r['token'])) $r['token'] = kont_ensure_token('visits', $r);
        $people[] = gate_visit_entry($r);
    }
    $left = max(0, $cap - count($people));
    if ($left > 0) {
        $ws = $pdo->query("SELECT w.*, c.name AS contractor_name FROM contractor_workers w LEFT JOIN contractors c ON c.id = w.contractor_id AND c.deleted_at IS NULL
            WHERE w.deleted_at IS NULL AND (w.status = 'Aktif' OR w.on_site = 1) ORDER BY w.id DESC LIMIT " . $left)->fetchAll();
        $certs = [];
        foreach (array_chunk(array_map(fn($w) => (int)$w['id'], $ws), 400) as $chunk) {
            $q = $pdo->prepare('SELECT id, worker_id, cert_type, cert_no, expiry_date, is_required FROM contractor_certs WHERE deleted_at IS NULL AND worker_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')');
            $q->execute($chunk);
            foreach ($q->fetchAll() as $c) $certs[(int)$c['worker_id']][] = $c;
        }
        $cc = [];
        foreach ($ws as $w) {
            if (empty($w['token'])) $w['token'] = kont_ensure_token('contractor_workers', $w);
            $cid = (int)($w['contractor_id'] ?? 0);
            if (!array_key_exists($cid, $cc)) $cc[$cid] = kont_sync_contractor_readonly($cid);
            $people[] = gate_worker_entry($w, $certs[(int)$w['id']] ?? [], $cc[$cid]);
        }
    }
    return ['server_ts' => time(), 'today' => date('Y-m-d'), 'tz' => gate_tz_offset_min(), 'max_hours' => gate_max_hours(), 'purge_hours' => gate_purge_hours(),
            'count' => count($people), 'capped' => count($people) >= $cap, 'people' => $people];
}

/** Satu orang berdasarkan token QR (pencarian langsung ke server), atau null */
function gate_lookup(string $token): ?array
{
    $hit = kont_find_by_token($token);
    if (!$hit) return null;
    $r = $hit['row'];
    if ($hit['type'] === 'visit') return gate_visit_entry($r);
    $e = gate_worker_entry($r, kont_worker_certs((int)$r['id']), null);
    if (kfoto_has($r)) $e['ph'] = kfoto_url($r);   // hanya lewat lookup online (login); tidak ikut daftar offline
    return $e;
}

function gate_state(string $type, int $id): ?array
{
    $tbl = $type === 'visit' ? 'visits' : 'contractor_workers';
    $s = db()->prepare("SELECT on_site, last_in_at FROM `$tbl` WHERE id = ?"); $s->execute([$id]);
    $r = $s->fetch();
    return $r ? ['on' => (int)$r['on_site'], 'in' => $r['last_in_at'] ?: null] : null;
}

/** Proses satu catatan offline. Kode hasil: ok, ok_warn, dup, skipped, late, rejected, foreign. */
function gate_process_event(array $ev, int $uid): array
{
    $uuid = strtolower((string)($ev['uuid'] ?? ''));
    $res = ['uuid' => $uuid, 'code' => 'rejected', 'msg' => 'Catatan tidak valid.'];
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid)) return $res;
    $t = (string)($ev['type'] ?? '');
    $type = $t === 'v' ? 'visit' : ($t === 'w' ? 'worker' : '');
    $action = (string)($ev['action'] ?? ''); $id = (int)($ev['id'] ?? 0);
    if ($type === '' || $id <= 0 || !in_array($action, ['in', 'out'], true)) return $res;
    if ((int)($ev['uid'] ?? 0) !== $uid) return ['uuid' => $uuid, 'code' => 'foreign', 'msg' => 'Dicatat oleh akun lain. Masuk dengan akun tersebut untuk mengirim.'];
    $ts = (int)($ev['ts'] ?? 0); $now = time(); $note = 'Offline';
    if ($ts <= 0 || $ts > $now + 300 || $ts < $now - gate_event_max_age() * 3600) { $ts = $now; $note .= '; jam HP di luar batas, dipakai jam server'; }
    try {   // QR ganda: sudah dipindai sebelumnya / dipakai di gerbang lain (uuid yang sudah tercatat tidak dihitung lagi)
        $seen = db()->prepare('SELECT 1 FROM site_access_log WHERE client_uuid = ?'); $seen->execute([$uuid]);
        if (!$seen->fetchColumn() && ($dup = gate_dup_check($type, $id, $ts, $uid))) { gate_flag_raise($type, $id, $dup['reason'], $dup['detail'], $ts); $note .= '; QR ganda terdeteksi'; }
    } catch (Throwable $e) { error_log('QHSES gate dup: ' . $e->getMessage()); }
    [$ok, $msg, $code] = kont_gate_action($type, $id, $action, $note, ['when' => date('Y-m-d H:i:s', $ts), 'uuid' => $uuid]);
    $out = ['uuid' => $uuid, 'code' => $code, 'msg' => $msg];
    if ($ok) $out['p'] = gate_state($type, $id);
    return $out;
}
