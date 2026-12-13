<?php
/**
 * Notifikasi pengingat (email + WhatsApp) untuk item Tindakan / Kepatuhan yang jatuh tempo atau terlambat.
 * Dipakai oleh cron_notifikasi.php (pengiriman nyata) dan notifikasi.php (pratinjau & pesan uji, tidak mengirim pengingat).
 *
 * Melengkapi cron_pengingat.php (izin, sertifikat perusahaan, evaluasi kepatuhan hukum) tanpa mengubahnya:
 * jenis item di bawah TIDAK mencakup izin / evaluasi hukum. Memakai tabel reminder_log yang sama, jadi pengingat
 * tidak pernah dobel walau cron terlewat beberapa hari.
 *
 * Penerima : penanggung jawab (PIC) item -> email dari akun users.employee_id, nomor WA dari employees.phone.
 *            Tanpa kontak -> REMINDER_EMAIL / REMINDER_WA. Tanpa penerima sama sekali -> tidak dicatat, dicoba lagi besok.
 * Ringkasan: satu email / WA per hari (hari kerja) untuk Admin & HSE Manager berisi jumlah terlambat per jenis dan
 *            item paling lama terlambat (eskalasi). Atur lewat NOTIF_DIGEST* di .env (lihat .env.example).
 */

const NOTIF_DEFAULT_OVERDUE_WEEKS = 8;

/** Aturan: kunci (<= 20 huruf, dipakai di reminder_log) => definisi. SQL mengembalikan: id, ref, txt, due, emp (id karyawan PIC / null) */
function notif_rules(): array
{
    $renew = fn(string $tbl, string $alias, string $key, string $col) =>
        "AND NOT EXISTS (SELECT 1 FROM `$tbl` n WHERE n.`$key` = $alias.`$key` AND n.`$col` = $alias.`$col` AND n.deleted_at IS NULL AND (n.expiry_date IS NULL OR n.expiry_date > $alias.expiry_date))";
    return [
        'capa' => ['tag' => 'CAPA', 'title' => 'CAPA', 'steps' => [0, 1, 3], 'href' => 'module.php?m=capa', 'menu' => 'capa', 'verb' => 'batas penyelesaian',
            'sql' => "SELECT id, code ref, action txt, due_date due, pic_id emp FROM capa WHERE deleted_at IS NULL AND status <> 'Selesai' AND due_date IS NOT NULL"],
        'ncr' => ['tag' => 'NCR', 'title' => 'NCR (Ketidaksesuaian)', 'steps' => [0, 1, 3], 'href' => 'module.php?m=ncr', 'menu' => 'ncr', 'verb' => 'target penyelesaian',
            'sql' => "SELECT id, code ref, item txt, due_date due, pic_id emp FROM ncr WHERE deleted_at IS NULL AND status <> 'Ditutup' AND due_date IS NOT NULL"],
        'keluhan' => ['tag' => 'KELUHAN', 'title' => 'Keluhan pelanggan', 'steps' => [0, 1, 2], 'href' => 'module.php?m=complaints', 'menu' => 'complaints', 'verb' => 'batas tanggapan pertama',
            'sql' => "SELECT id, code ref, subject txt, response_due due, handler_id emp FROM complaints WHERE deleted_at IS NULL AND status <> 'Ditutup' AND first_response_date IS NULL AND response_due IS NOT NULL"],
        'temuan' => ['tag' => 'TEMUAN', 'title' => 'Temuan audit', 'steps' => [0, 1, 3, 7], 'href' => 'module.php?m=findings', 'menu' => 'findings', 'verb' => 'batas tindak lanjut',
            'sql' => "SELECT id, code ref, description txt, due_date due, pic_id emp FROM findings WHERE deleted_at IS NULL AND status <> 'Selesai' AND due_date IS NOT NULL"],
        'kalibrasi' => ['tag' => 'KALIBRASI', 'title' => 'Kalibrasi alat ukur', 'steps' => [0, 3, 7, 14, 30], 'href' => 'module.php?m=measuring_instruments', 'menu' => 'measuring_instruments', 'verb' => 'jatuh tempo kalibrasi',
            'sql' => "SELECT m.id, m.code ref, m.name txt, m.next_calibration due, (SELECT c.pic_id FROM calibration_records c WHERE c.instrument_id = m.id AND c.deleted_at IS NULL ORDER BY c.cal_date DESC, c.id DESC LIMIT 1) emp
                      FROM measuring_instruments m WHERE m.deleted_at IS NULL AND m.next_calibration IS NOT NULL AND (m.cal_status IS NULL OR m.cal_status <> 'Dipensiunkan')"],
        'tindak_tm' => ['tag' => 'TINJAUAN MANAJEMEN', 'title' => 'Tindak lanjut tinjauan manajemen', 'steps' => [0, 1, 3, 7], 'href' => 'module.php?m=review_actions', 'menu' => 'review_actions', 'verb' => 'batas tindak lanjut',
            'sql' => "SELECT id, code ref, decision txt, due_date due, pic_id emp FROM review_actions WHERE deleted_at IS NULL AND status NOT IN ('Selesai','Dibatalkan') AND completed_date IS NULL AND due_date IS NOT NULL"],
        'tindak_p2k3' => ['tag' => 'P2K3', 'title' => 'Tindak lanjut P2K3', 'steps' => [0, 1, 3, 7], 'href' => 'module.php?m=p2k3_actions', 'menu' => 'p2k3_actions', 'verb' => 'batas tindak lanjut',
            'sql' => "SELECT id, code ref, item txt, due_date due, pic_id emp FROM p2k3_actions WHERE deleted_at IS NULL AND status NOT IN ('Selesai','Dibatalkan') AND completed_date IS NULL AND due_date IS NOT NULL"],
        'tindak_moc' => ['tag' => 'MOC', 'title' => 'Tindak lanjut MOC', 'steps' => [0, 1, 3], 'href' => 'module.php?m=moc_tasks', 'menu' => 'moc_tasks', 'verb' => 'batas tindak lanjut',
            'sql' => "SELECT id, code ref, action txt, due_date due, pic_id emp FROM moc_tasks WHERE deleted_at IS NULL AND status <> 'Selesai' AND completed_date IS NULL AND due_date IS NOT NULL"],
        'uji_pjk3' => ['tag' => 'PJK3', 'title' => 'Uji berkala pesawat & instalasi', 'steps' => [0, 7, 14, 30, 60], 'href' => 'pjk3.php#jadwal', 'menu' => 'pjk3', 'verb' => 'jatuh tempo uji',
            'sql' => "SELECT id, code ref, name txt, next_due due, NULL emp FROM reg_equipment WHERE deleted_at IS NULL AND status = 'Beroperasi' AND next_due IS NOT NULL"],
        'sio' => ['tag' => 'SIO', 'title' => 'SIO operator', 'steps' => [0, 7, 14, 30, 60], 'href' => 'pjk3.php#operator', 'menu' => 'pjk3', 'verb' => 'SIO berakhir',
            'sql' => "SELECT id, code ref, name txt, expiry_date due, employee_id emp FROM equipment_operators WHERE deleted_at IS NULL AND status = 'Aktif' AND expiry_date IS NOT NULL"],
        'insp_aset' => ['tag' => 'INSPEKSI ASET', 'title' => 'Inspeksi aset', 'steps' => [0, 1, 3, 7], 'href' => 'inspeksi_aset.php', 'menu' => 'asset_insp', 'verb' => 'jadwal inspeksi',
            'sql' => "SELECT id, code ref, name txt, next_inspection due, NULL emp FROM equipment WHERE deleted_at IS NULL AND next_inspection IS NOT NULL"],
        'sertifikasi' => ['tag' => 'SERTIFIKASI', 'title' => 'Sertifikasi / pelatihan karyawan', 'steps' => [0, 7, 14, 30, 60], 'href' => 'module.php?m=training_records', 'menu' => 'training_records', 'verb' => 'sertifikat berakhir',
            'sql' => "SELECT r.id, e.name ref, t.title txt, r.expiry_date due, r.employee_id emp FROM training_records r JOIN employees e ON e.id = r.employee_id JOIN trainings t ON t.id = r.training_id
                      WHERE r.deleted_at IS NULL AND e.deleted_at IS NULL AND e.status = 'Aktif' AND r.result = 'Lulus' AND r.expiry_date IS NOT NULL
                      AND NOT EXISTS (SELECT 1 FROM training_records n WHERE n.employee_id = r.employee_id AND n.training_id = r.training_id AND n.deleted_at IS NULL AND n.result = 'Lulus' AND (n.expiry_date IS NULL OR n.expiry_date > r.expiry_date))"],
        'sert_pekerja' => ['tag' => 'SERTIFIKAT PEKERJA KONTRAKTOR', 'title' => 'Sertifikat pekerja kontraktor', 'steps' => [0, 7, 14, 30], 'href' => 'module.php?m=contractor_certs', 'menu' => 'contractor_certs', 'verb' => 'sertifikat berakhir',
            'sql' => "SELECT cc.id, w.name ref, CONCAT(cc.cert_type, ' · ', c.name) txt, cc.expiry_date due, c.sponsor_id emp
                      FROM contractor_certs cc JOIN contractor_workers w ON w.id = cc.worker_id JOIN contractors c ON c.id = w.contractor_id
                      WHERE cc.deleted_at IS NULL AND w.deleted_at IS NULL AND c.deleted_at IS NULL AND w.status = 'Aktif' AND c.status = 'Aktif' AND cc.is_required = 'Ya' AND cc.expiry_date IS NOT NULL "
                      . $renew('contractor_certs', 'cc', 'worker_id', 'cert_type')],
        'dok_kontraktor' => ['tag' => 'DOKUMEN KONTRAKTOR', 'title' => 'Dokumen kontraktor', 'steps' => [0, 7, 14, 30], 'href' => 'module.php?m=contractor_docs', 'menu' => 'contractor_docs', 'verb' => 'dokumen berakhir',
            'sql' => "SELECT d.id, c.name ref, d.doc_type txt, d.expiry_date due, c.sponsor_id emp
                      FROM contractor_docs d JOIN contractors c ON c.id = d.contractor_id
                      WHERE d.deleted_at IS NULL AND c.deleted_at IS NULL AND c.status = 'Aktif' AND d.is_required = 'Ya' AND d.expiry_date IS NOT NULL "
                      . $renew('contractor_docs', 'd', 'contractor_id', 'doc_type')],
    ];
}

/** Jenis yang aktif: semua, atau subset dari NOTIF_RULES (pisahkan koma) */
function notif_enabled(): array
{
    $all = array_keys(notif_rules());
    $sel = array_values(array_filter(array_map('trim', explode(',', (string)env('NOTIF_RULES', '')))));
    return $sel ? array_values(array_intersect($all, $sel)) : $all;
}

function notif_ensure_log(): void
{
    db()->exec("CREATE TABLE IF NOT EXISTS reminder_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        item_type VARCHAR(20) NOT NULL, item_id INT NOT NULL, due_date DATE NOT NULL, bucket VARCHAR(8) NOT NULL,
        sent_at DATETIME NOT NULL, channels VARCHAR(40) NULL,
        UNIQUE KEY uq_rem (item_type, item_id, due_date, bucket)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function notif_days_left(string $due): int
{
    return (int)(new DateTime(date('Y-m-d')))->diff(new DateTime($due))->format('%r%a');
}
function notif_days_text(int $d): string { return $d === 0 ? 'hari ini' : ($d > 0 ? $d . ' hari lagi' : 'TERLAMBAT ' . abs($d) . ' hari'); }

/** Ambang yang berlaku: terkecil >= sisa hari (D3, D1, D0); lewat tempo = mingguan (L0, L1, ...); null = belum waktunya */
function notif_bucket(int $d, array $steps): ?string
{
    if ($d < 0) return 'L' . intdiv(-$d, 7);
    sort($steps);
    foreach ($steps as $s) if ($d <= $s) return 'D' . $s;
    return null;
}

function notif_wa_norm(?string $p): ?string
{
    $p = preg_replace('/\D+/', '', (string)$p);
    if ($p === '') return null;
    if (strpos($p, '0') === 0) $p = '62' . substr($p, 1);
    elseif (strpos($p, '8') === 0) $p = '62' . $p;
    return (strlen($p) >= 10 && strlen($p) <= 15) ? $p : null;
}
function notif_fallback(): array
{
    $mail = array_values(array_filter(array_map('trim', explode(',', (string)env('REMINDER_EMAIL', ''))), fn($m) => filter_var($m, FILTER_VALIDATE_EMAIL)));
    $wa = array_values(array_filter(array_map('notif_wa_norm', array_map('trim', explode(',', (string)env('REMINDER_WA', ''))))));
    return ['mail' => $mail, 'wa' => $wa];
}
/** Kontak satu karyawan: ['mail' => [..], 'wa' => [..], 'own' => bool]. own = kontak milik PIC (bukan cadangan) */
function notif_contact(?int $emp): array
{
    static $cache = [];
    $k = (int)$emp;
    if (isset($cache[$k])) return $cache[$k];
    $fb = notif_fallback(); $mail = null; $wa = null;
    if ($emp) {
        $s = db()->prepare("SELECT email FROM users WHERE employee_id = ? AND is_active = 'Aktif' AND deleted_at IS NULL AND email IS NOT NULL LIMIT 1"); $s->execute([$emp]);
        $m = $s->fetchColumn(); if ($m && filter_var($m, FILTER_VALIDATE_EMAIL)) $mail = $m;
        $s = db()->prepare('SELECT phone FROM employees WHERE id = ? AND deleted_at IS NULL'); $s->execute([$emp]); $wa = notif_wa_norm($s->fetchColumn() ?: null);
    }
    return $cache[$k] = ['mail' => $mail ? [$mail] : $fb['mail'], 'wa' => $wa ? [$wa] : $fb['wa'], 'own' => (bool)($mail || $wa)];
}
function notif_emp_names(): array
{
    static $n = null;
    if ($n === null) $n = db()->query('SELECT id, name FROM employees WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_KEY_PAIR);
    return $n;
}

function notif_base(): string { return (defined('APP_URL') && APP_URL !== '') ? rtrim(APP_URL, '/') : ''; }

/**
 * Kumpulkan seluruh item yang relevan. Tiap elemen:
 *   rule, tag, title, id, ref, txt, due, days, bucket (null = di luar jendela pengingat), emp, href, label
 * $errors diisi pesan bila satu jenis gagal dibaca (tabel belum ada dsb.); jenis lain tetap diproses.
 */
function notif_collect(?array &$errors = null): array
{
    $errors = []; $out = []; $rules = notif_rules(); $base = notif_base();
    foreach (notif_enabled() as $key) {
        $r = $rules[$key];
        try {
            foreach (db()->query($r['sql'])->fetchAll() as $row) {
                if (empty($row['due'])) continue;
                $d = notif_days_left((string)$row['due']);
                $bucket = notif_bucket($d, $r['steps']);
                $txt = trim(preg_replace('/\s+/', ' ', (string)$row['txt']));
                $label = '[' . $r['tag'] . '] ' . $row['ref'] . ($txt !== '' ? ' · ' . mb_strimwidth($txt, 0, 70, '…') : '') . ': ' . $r['verb'] . ' ' . date('d-m-Y', strtotime($row['due'])) . ' (' . notif_days_text($d) . ')'
                    . ($base ? ' ' . $base . '/' . $r['href'] : '');
                $out[] = ['rule' => $key, 'tag' => $r['tag'], 'title' => $r['title'], 'id' => (int)$row['id'], 'ref' => (string)$row['ref'], 'txt' => $txt, 'due' => (string)$row['due'],
                    'days' => $d, 'bucket' => $bucket, 'emp' => $row['emp'] !== null ? (int)$row['emp'] : null, 'href' => $r['href'], 'label' => $label];
            }
        } catch (Throwable $e) { $errors[$key] = $e->getMessage(); }
    }
    return $out;
}

function notif_was_sent(string $type, int $id, string $due, string $bucket): bool
{
    $s = db()->prepare('SELECT 1 FROM reminder_log WHERE item_type = ? AND item_id = ? AND due_date = ? AND bucket = ?'); $s->execute([$type, $id, $due, $bucket]);
    return (bool)$s->fetchColumn();
}

/**
 * Rencana pengiriman PIC dari hasil notif_collect().
 * Mengembalikan ['mail' => [alamat => [[kunci, baris]]], 'wa' => [...], 'items' => [kunci => item], 'no_recipient' => [item], 'skipped_sent' => n]
 */
function notif_plan(array $items): array
{
    $maxWeeks = max(1, (int)env('NOTIF_MAX_OVERDUE_WEEKS', (string)NOTIF_DEFAULT_OVERDUE_WEEKS));
    $plan = ['mail' => [], 'wa' => [], 'items' => [], 'no_recipient' => [], 'skipped_sent' => 0];
    foreach ($items as $it) {
        if ($it['bucket'] === null) continue;
        if ($it['days'] < 0 && intdiv(-$it['days'], 7) > $maxWeeks) continue;   // sudah terlalu lama: hanya muncul di ringkasan manajemen
        if (notif_was_sent($it['rule'], $it['id'], $it['due'], $it['bucket'])) { $plan['skipped_sent']++; continue; }
        $c = notif_contact($it['emp']);
        if (!$c['mail'] && !$c['wa']) { $plan['no_recipient'][] = $it; continue; }
        $key = $it['rule'] . ':' . $it['id'];
        $plan['items'][$key] = $it + ['sent' => false];
        foreach ($c['mail'] as $m) $plan['mail'][$m][] = [$key, $it['label']];
        foreach ($c['wa'] as $w) $plan['wa'][$w][] = [$key, $it['label']];
    }
    return $plan;
}

// ---------------------------------------------------------------- ringkasan manajemen

function notif_digest_enabled(): bool { return (string)env('NOTIF_DIGEST', '1') !== '0'; }
function notif_digest_today(): bool
{
    $days = array_filter(array_map('trim', explode(',', (string)env('NOTIF_DIGEST_DAYS', '1,2,3,4,5'))), 'ctype_digit');
    return in_array((string)date('N'), $days ?: ['1', '2', '3', '4', '5'], true);   // 1 = Senin ... 7 = Minggu
}
/** Penerima ringkasan: akun aktif berperan NOTIF_DIGEST_ROLES (bawaan admin, hse_manager) */
function notif_digest_users(): array
{
    $roles = array_values(array_filter(array_map('trim', explode(',', (string)env('NOTIF_DIGEST_ROLES', 'admin,hse_manager')))));
    if (!$roles) return [];
    $in = implode(',', array_fill(0, count($roles), '?'));
    $s = db()->prepare("SELECT id, name, email, employee_id FROM users WHERE is_active = 'Aktif' AND deleted_at IS NULL AND role IN ($in)");
    $s->execute($roles);
    return $s->fetchAll();
}
/** Isi ringkasan, atau null bila tidak ada yang terlambat / segera jatuh tempo */
function notif_digest_text(array $items): ?string
{
    $late = array_values(array_filter($items, fn($i) => $i['days'] < 0));
    $soon = array_values(array_filter($items, fn($i) => $i['days'] >= 0 && $i['days'] <= 7));
    if (!$late && !$soon) return null;
    usort($late, fn($a, $b) => $a['days'] <=> $b['days']);   // paling lama terlambat dulu
    $per = []; foreach ($late as $i) $per[$i['title']] = ($per[$i['title']] ?? 0) + 1;
    arsort($per);
    $names = notif_emp_names(); $base = notif_base();
    $t = 'Ringkasan QHSES ' . brand_title() . ' · ' . date('d-m-Y') . "\n\n";
    $t .= 'TERLAMBAT: ' . count($late) . ' item' . ($per ? ' (' . implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($per), $per)) . ')' : '') . "\n";
    $t .= 'Jatuh tempo ≤ 7 hari: ' . count($soon) . " item\n";
    if ($late) {
        $t .= "\nPaling lama terlambat:\n";
        foreach (array_slice($late, 0, 10) as $n => $i)
            $t .= ($n + 1) . '. [' . $i['tag'] . '] ' . $i['ref'] . ' · ' . mb_strimwidth($i['txt'], 0, 50, '…') . ' — ' . notif_days_text($i['days']) . ' — PIC: ' . ($i['emp'] && isset($names[$i['emp']]) ? $names[$i['emp']] : 'belum ditetapkan') . "\n";
    }
    if ($base) $t .= "\nDashboard: $base/dashboard_terpadu.php\n";
    return $t . "\nPesan otomatis; tindak lanjuti di aplikasi.\n";
}

// ---------------------------------------------------------------- pengiriman

/** WhatsApp lewat gateway HTTP (default Fonnte: POST target+message, header Authorization: token) */
function notif_send_wa(string $to, string $msg): bool
{
    $token = (string)env('WA_TOKEN', ''); $url = (string)env('WA_API_URL', 'https://api.fonnte.com/send');
    if ($token === '' || !preg_match('#^https://#i', $url) || !function_exists('curl_init')) return false;
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: ' . $token],
        CURLOPT_POSTFIELDS => ['target' => $to, 'message' => $msg, 'countryCode' => '62']]);
    $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($res === false || $code < 200 || $code >= 300) return false;
    $j = json_decode((string)$res, true);
    return !is_array($j) || !array_key_exists('status', $j) || $j['status'] === true || $j['status'] === 'true' || $j['status'] === 1;
}
/** Pecah pesan panjang agar tiap pesan WA tidak terlalu panjang */
function notif_wa_chunks(string $head, array $lines): array
{
    $chunks = []; $cur = $head;
    foreach ($lines as $l) { if (strlen($cur) + strlen($l) > 1500 && $cur !== $head) { $chunks[] = $cur; $cur = $head; } $cur .= $l . "\n"; }
    $chunks[] = $cur;
    return $chunks;
}
function notif_log(string $type, int $id, string $due, string $bucket, string $channels): void
{
    db()->prepare('INSERT IGNORE INTO reminder_log (item_type, item_id, due_date, bucket, sent_at, channels) VALUES (?,?,?,?,NOW(),?)')->execute([$type, $id, $due, $bucket, $channels]);
}
/** Denyut cron: kapan terakhir berjalan (dibaca notifikasi.php agar cron yang tak terjadwal ketahuan) */
function notif_heartbeat(): void
{
    db()->prepare("INSERT INTO reminder_log (item_type, item_id, due_date, bucket, sent_at, channels) VALUES ('heartbeat', 1, CURDATE(), 'R', NOW(), 'cron')
        ON DUPLICATE KEY UPDATE sent_at = NOW()")->execute();
}
function notif_last_run(): ?string
{
    try { $v = db()->query("SELECT MAX(sent_at) FROM reminder_log WHERE item_type = 'heartbeat'")->fetchColumn(); return $v ?: null; } catch (Throwable $e) { return null; }
}
