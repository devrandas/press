<?php
/**
 * Notifikasi email + WhatsApp: pekerja kontraktor yang berada di site >= OVERSTAY_HOURS (bawaan 8 jam) sejak check-in, dan
 * eskalasi >= OVERSTAY_CRITICAL_HOURS (bawaan 24 jam), kepada Safety Officer, Foreman, Supervisor, dan Penjaga Gerbang.
 * Tiap pekerja per check-in per tahap hanya dikirim sekali (reminder_log). Pekerja yang keterangan overtime-nya sudah diisi
 * tidak dikirim untuk tahap 8 jam. Jadwalkan tiap 15-30 menit (berbeda dari cron_notifikasi.php yang harian), mis. crontab:

 *     0,15,30,45 * * * *  php /path/ke/qhses/cron_overstay.php >> /var/log/qhses-overstay.log 2>&1
 *     php cron_overstay.php --dry-run   # hanya tampilkan
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/notifikasi.php';
$dry = in_array('--dry-run', $argv ?? [], true);
$_SESSION = [];
if (!overstay_enabled()) { echo "OVERSTAY=0: dimatikan.\n"; exit; }
try { notif_ensure_log(); } catch (Throwable $e) { fwrite(STDERR, 'reminder_log: ' . $e->getMessage() . "\n"); exit(1); }

$todo = [];   // key => [row, stage, bucket]
foreach (overstay_rows() as $r) {
    $stage = $r['critical'] ? 24 : 8;
    if ($stage === 8 && $r['has_overtime'] !== null) continue;
    $bucket = 'H' . $stage . date('Hi', strtotime((string)$r['last_in_at']));
    $due = substr((string)$r['last_in_at'], 0, 10);
    if (notif_was_sent('overstay', (int)$r['id'], $due, $bucket)) continue;
    $todo[(int)$r['id']] = [$r, $stage, $bucket, $due];
}
if (!$todo) { echo "Tidak ada pekerja baru yang melewati batas.\n"; exit; }

$lines = [];
foreach ($todo as [$r, $stage]) {
    $lines[] = ($stage === 24 ? '[> ' . overstay_critical_hours() . ' JAM] ' : '[> ' . overstay_hours() . ' jam] ') . $r['name'] . ' (' . ($r['company'] ?: '—') . ') — di site ' . overstay_fmt((int)$r['secs'])
        . ', check-in ' . date('d-m-Y H.i', strtotime((string)$r['last_in_at'])) . ' — overtime: ' . ($r['has_overtime'] === null ? 'BELUM DIISI' : $r['has_overtime']);
}
$base = notif_base();
$head = 'Peringatan durasi di site · ' . brand_title() . ' (' . date('d-m-Y H.i') . ")\n\n";
$tail = "\n\nSafety Officer / Foreman / Supervisor / Penjaga Gerbang: isi keterangan ada pekerjaan overtime atau tidak" . ($base ? " di $base/gate.php#muster" : ' di menu Gerbang') . ".\nPesan otomatis.\n";
$waReady = (string)env('WA_TOKEN', '') !== '';
$sent = 0;
foreach (overstay_users() as $u) {
    $c = notif_contact($u['employee_id'] ? (int)$u['employee_id'] : null);
    $to = filter_var((string)$u['email'], FILTER_VALIDATE_EMAIL) ? [$u['email']] : [];
    $wa = $c['own'] ? $c['wa'] : [];
    if (!$to && !$wa) continue;
    $body = $head . implode("\n", $lines) . $tail;
    if ($dry) { echo "== " . $u['name'] . ' (' . implode(',', array_merge($to, $wa)) . ") ==\n$body\n"; $sent++; continue; }
    $ok = false;
    foreach ($to as $m) if (sec_send_mail($m, 'Peringatan: pekerja di site > ' . overstay_hours() . ' jam · ' . date('d-m-Y H.i'), $body)) $ok = true;
    if ($waReady) foreach ($wa as $w) {
        $all = true;
        foreach (notif_wa_chunks($head, $lines) as $ch) $all = notif_send_wa($w, trim($ch . $tail)) && $all;
        if ($all) $ok = true;
    }
    if ($ok) $sent++; else fwrite(STDERR, "Gagal terkirim ke {$u['name']}\n");
}
if (!$dry && $sent > 0) foreach ($todo as [$r, $stage, $bucket, $due]) notif_log('overstay', (int)$r['id'], $due, $bucket, 'email/wa');
echo ($dry ? 'Dry-run: ' : 'Selesai: ') . count($todo) . " pekerja, penerima berhasil: $sent.\n";
