<?php
/**
 * Pengingat harian (email + WhatsApp) untuk izin / sertifikat yang mendekati atau melewati masa berlaku
 * dan evaluasi kepatuhan hukum yang jatuh tempo. Juga memperbarui status tersimpan (Segera Berakhir / Kedaluwarsa /
 * Terlambat) setiap kali berjalan, sehingga status tidak bergantung pada ada-tidaknya yang login.
 * Hanya dapat dijalankan dari command line (cron), bukan dari browser:
 *     php /path/ke/qhses/cron_pengingat.php           # sinkron status + kirim
 *     php /path/ke/qhses/cron_pengingat.php --dry-run # hanya tampilkan, tidak mengirim / mengubah apa pun
 * Jadwalkan SEKALI SEHARI, mis. crontab:   0 7 * * *  php /path/ke/qhses/cron_pengingat.php >> /var/log/qhses-cron.log 2>&1
 *
 * Ambang pengingat: izin 90/60/30/14/7/3/1/0 hari (dan dibatasi "Ingatkan Sebelum Berakhir" tiap izin), evaluasi 30/14/7/0,
 * lalu tiap minggu selama lewat tempo. Pengiriman dicatat di tabel reminder_log (per item + ambang + tanggal jatuh tempo),
 * jadi bila cron terlewat beberapa hari, pengingat yang tertinggal tetap terkirim pada run berikutnya dan tidak pernah dobel.
 * Penerima: penanggung jawab (email dari akun users.employee_id; nomor WA dari employees.phone). Item tanpa kontak dikirim ke
 * REMINDER_EMAIL / REMINDER_WA di .env. Item yang tidak punya penerima sama sekali tidak dicatat, dicoba lagi besok.
 * Email butuh MAIL_FROM + server mail PHP. WhatsApp butuh WA_TOKEN (gateway pihak ketiga, lihat .env.example).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/includes/bootstrap.php';
$dry = in_array('--dry-run', $argv ?? [], true);
$_SESSION = [];   // CLI: paksa pemeriksaan skema + sinkron harian
if (!izn_ensure_schema() && !rg_ensure_schema()) { fwrite(STDERR, "Tabel belum siap.\n"); exit(1); }
if (!$dry) { try { izn_sync_all(); rg_sync_all(); } catch (Throwable $e) { fwrite(STDERR, 'Sinkron status gagal: ' . $e->getMessage() . "\n"); } }
db()->exec("CREATE TABLE IF NOT EXISTS reminder_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_type VARCHAR(20) NOT NULL, item_id INT NOT NULL, due_date DATE NOT NULL, bucket VARCHAR(8) NOT NULL,
    sent_at DATETIME NOT NULL, channels VARCHAR(40) NULL,
    UNIQUE KEY uq_rem (item_type, item_id, due_date, bucket)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$permitSteps = [0, 1, 3, 7, 14, 30, 60, 90]; $evalSteps = [0, 7, 14, 30];
/** Ambang yang sedang berlaku: terkecil >= sisa hari; lewat tempo = per minggu (L0, L1, ...). */
$bucket = function (int $d, array $steps): ?string {
    if ($d < 0) return 'L' . intdiv(-$d, 7);
    foreach ($steps as $s) if ($d <= $s) return 'D' . $s;
    return null;
};
$wasSent = function (string $type, int $id, string $due, string $b): bool {
    $s = db()->prepare('SELECT 1 FROM reminder_log WHERE item_type=? AND item_id=? AND due_date=? AND bucket=?'); $s->execute([$type, $id, $due, $b]);
    return (bool)$s->fetchColumn();
};
$waNorm = function (?string $p): ?string {   // 0812-... / +62812... / 62812... -> 62812...
    $p = preg_replace('/\D+/', '', (string)$p);
    if ($p === '') return null;
    if (strpos($p, '0') === 0) $p = '62' . substr($p, 1);
    elseif (strpos($p, '8') === 0) $p = '62' . $p;
    return (strlen($p) >= 10 && strlen($p) <= 15) ? $p : null;
};
$fbMail = array_values(array_filter(array_map('trim', explode(',', (string)env('REMINDER_EMAIL', ''))), fn($m) => filter_var($m, FILTER_VALIDATE_EMAIL)));
$fbWa = array_values(array_filter(array_map($waNorm, array_map('trim', explode(',', (string)env('REMINDER_WA', ''))))));
$contact = function (?int $emp) use ($waNorm, $fbMail, $fbWa): array {
    $mail = null; $wa = null;
    if ($emp) {
        $s = db()->prepare("SELECT email FROM users WHERE employee_id = ? AND is_active = 'Aktif' AND email IS NOT NULL LIMIT 1"); $s->execute([$emp]);
        $m = $s->fetchColumn(); if ($m && filter_var($m, FILTER_VALIDATE_EMAIL)) $mail = $m;
        $s = db()->prepare('SELECT phone FROM employees WHERE id = ?'); $s->execute([$emp]); $wa = $waNorm($s->fetchColumn() ?: null);
    }
    return ['mail' => $mail ? [$mail] : $fbMail, 'wa' => $wa ? [$wa] : $fbWa];
};

$mailBox = []; $waBox = []; $items = [];   // $items[key] = [type,id,due,bucket]
$base = (defined('APP_URL') && APP_URL !== '') ? rtrim(APP_URL, '/') : '';
$queue = function (string $type, int $id, string $due, string $b, ?int $emp, string $line) use (&$mailBox, &$waBox, &$items, $contact) {
    $c = $contact($emp);
    if (!$c['mail'] && !$c['wa']) return;   // tak ada penerima: jangan dicatat, coba lagi nanti
    $key = $type . ':' . $id; $items[$key] = [$type, $id, $due, $b, false];
    foreach ($c['mail'] as $m) $mailBox[$m][] = [$key, $line];
    foreach ($c['wa'] as $w) $waBox[$w][] = [$key, $line];
};

if (izn_ensure_schema()) {
    foreach (izn_q("SELECT id, code, title, doc_no, expiry_date, owner_id, remind_days FROM company_permits WHERE deleted_at IS NULL AND record_status = 'Aktif' AND expiry_date IS NOT NULL AND validity = 'Ada Masa Berlaku'") as $p) {
        $d = izn_days_left($p['expiry_date']);
        if ($d === null || $d > izn_remind_days($p) || !($b = $bucket($d, $permitSteps)) || $wasSent('izin', (int)$p['id'], $p['expiry_date'], $b)) continue;
        $queue('izin', (int)$p['id'], $p['expiry_date'], $b, $p['owner_id'] ? (int)$p['owner_id'] : null,
            '[IZIN] ' . $p['code'] . ' ' . $p['title'] . ($p['doc_no'] ? ' (' . $p['doc_no'] . ')' : '') . ': ' . ($d < 0 ? 'KEDALUWARSA, ' : '') . izn_days_text($d) . ', berakhir ' . fdate($p['expiry_date']) . ($base ? ' ' . $base . '/izin_berkas.php?id=' . (int)$p['id'] : ''));
    }
}
if (rg_ensure_schema()) {
    foreach (rg_q('SELECT o.id, o.code, o.next_eval_date, o.owner_id, r.number FROM reg_obligations o JOIN regulations r ON r.id = o.regulation_id WHERE ' . RG_LIVE . ' AND o.next_eval_date IS NOT NULL') as $o) {
        $d = izn_days_left($o['next_eval_date']);
        if ($d === null || $d > 30 || !($b = $bucket($d, $evalSteps)) || $wasSent('evaluasi', (int)$o['id'], $o['next_eval_date'], $b)) continue;
        $queue('evaluasi', (int)$o['id'], $o['next_eval_date'], $b, $o['owner_id'] ? (int)$o['owner_id'] : null,
            '[EVALUASI HUKUM] ' . $o['code'] . ' (' . $o['number'] . '): evaluasi kepatuhan ' . ($d < 0 ? 'TERLAMBAT ' . abs($d) . ' hari' : ($d === 0 ? 'jatuh tempo hari ini' : 'jatuh tempo ' . $d . ' hari lagi')) . ($base ? ' ' . $base . '/regulasi_eval.php?id=' . (int)$o['id'] : ''));
    }
}

/** Kirim WhatsApp lewat gateway HTTP. Default Fonnte (POST target+message, header Authorization: token). */
$sendWa = function (string $to, string $msg): bool {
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
};
$waReady = (string)env('WA_TOKEN', '') !== '';
$head = 'Pengingat otomatis ' . brand_title() . ' (' . date('d-m-Y') . ")\n\n";
$okMail = 0; $okWa = 0;
foreach ($mailBox as $to => $rows) {
    $body = $head . implode("\n", array_column($rows, 1)) . "\n\nPesan otomatis; tindak lanjuti di aplikasi.\n";
    if ($dry) { echo "== EMAIL $to ==\n$body\n"; continue; }
    if (sec_send_mail($to, 'Pengingat izin & kepatuhan hukum · ' . date('d-m-Y'), $body)) { $okMail++; foreach ($rows as $r) $items[$r[0]][4] = true; }
    else fwrite(STDERR, "Email gagal ke $to (cek MAIL_FROM / server mail)\n");
}
foreach ($waBox as $to => $rows) {
    $lines = array_column($rows, 1);
    if ($dry) { echo "== WA $to ==\n" . $head . implode("\n", $lines) . "\n\n"; continue; }
    if (!$waReady) { fwrite(STDERR, "WA dilewati: WA_TOKEN belum diisi\n"); break; }
    $chunks = []; $cur = $head;   // pecah agar tiap pesan WA tidak terlalu panjang
    foreach ($lines as $l) { if (strlen($cur) + strlen($l) > 1500 && $cur !== $head) { $chunks[] = $cur; $cur = $head; } $cur .= $l . "\n"; }
    $chunks[] = $cur; $all = true;
    foreach ($chunks as $c) $all = $sendWa($to, trim($c)) && $all;
    if ($all) { $okWa++; foreach ($rows as $r) $items[$r[0]][4] = true; } else fwrite(STDERR, "WA gagal ke $to (cek WA_TOKEN / WA_API_URL / nomor)\n");
}
if (!$dry) {
    $ins = db()->prepare('INSERT IGNORE INTO reminder_log (item_type, item_id, due_date, bucket, sent_at, channels) VALUES (?,?,?,?,NOW(),?)');
    foreach ($items as $it) if ($it[4]) $ins->execute([$it[0], $it[1], $it[2], $it[3], ($okMail ? 'email' : '') . ($okMail && $okWa ? ',' : '') . ($okWa ? 'wa' : '')]);
    db()->exec('DELETE FROM reminder_log WHERE sent_at < DATE_SUB(NOW(), INTERVAL 2 YEAR)');
}
echo $dry ? 'Dry-run: ' . count($items) . ' item, ' . count($mailBox) . ' penerima email, ' . count($waBox) . " penerima WA.\n"
          : 'Selesai: ' . count($items) . " item; email terkirim $okMail/" . count($mailBox) . "; WA terkirim $okWa/" . count($waBox) . ".\n";
