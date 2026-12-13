<?php
/**
 * Verifikasi harian rantai sidik jejak audit + titik jangkar di luar database.
 *     php /path/ke/qhses/cron_audit_verify.php            # verifikasi, catat jangkar, beri peringatan bila rusak
 *     php /path/ke/qhses/cron_audit_verify.php --quiet    # diam bila utuh (untuk cron)
 * Jadwalkan sekali sehari, mis. crontab:   30 6 * * *  php /path/qhses/cron_audit_verify.php --quiet >> /var/log/qhses-audit.log 2>&1
 *
 * Titik jangkar = baris "tanggal | id terakhir | sidik terakhir" yang ditambahkan ke AUDIT_ANCHOR_FILE (default: ../qhses_audit_anchor.log, di LUAR folder web;
 * ubah lewat .env) dan dikirim ke REMINDER_EMAIL. Run berikutnya memastikan semua jangkar lama masih cocok dengan database, sehingga penghapusan
 * ekor log atau penulisan ulang seluruh rantai (tanpa APP_KEY maupun dengannya) ketahuan selama berkas / email jangkar tidak ikut diubah.
 * Simpan salinan jangkar di tempat yang tidak bisa diubah admin database (server lain, email, penyimpanan terpisah).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/includes/bootstrap.php';
$quiet = in_array('--quiet', $argv ?? [], true);
$_SESSION = [];
if (!audit_ensure_schema()) { fwrite(STDERR, "Skema audit belum siap.\n"); exit(2); }
$file = (string)env('AUDIT_ANCHOR_FILE', '') ?: dirname(__DIR__) . '/qhses_audit_anchor.log';
$problems = [];

$v = audit_verify();
if (!$v['ok']) $problems[] = 'Rantai rusak di catatan #' . ($v['break']['id'] ?? '?') . ': ' . ($v['break']['reason'] ?? '');
if (!audit_chain_keyed()) $problems[] = 'APP_KEY kosong: sidik tidak berkunci.';

// jangkar lama harus masih ada dan cocok
$prevAnchors = is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
foreach ($prevAnchors as $line) {
    $f = array_map('trim', explode('|', $line));
    if (count($f) < 3 || !ctype_digit($f[1]) || !preg_match('/^[0-9a-f]{64}$/', $f[2])) continue;
    $h = audit_hash_of((int)$f[1]);
    if ($h === null) { $problems[] = "Jangkar {$f[0]}: catatan #{$f[1]} tidak ada lagi di database (log dihapus / dipangkas)."; break; }
    if (!hash_equals($f[2], $h)) { $problems[] = "Jangkar {$f[0]}: sidik catatan #{$f[1]} berbeda dengan yang dicatat (rantai ditulis ulang)."; break; }
}

// jangkar baru (hanya bila rantai utuh, agar kondisi rusak tidak "dibakukan")
$anchor = null;
if ($v['ok'] && $v['rows'] > 0) {
    $anchor = date('Y-m-d H:i:s') . ' | ' . $v['last_id'] . ' | ' . $v['last_hash'];
    if (@file_put_contents($file, $anchor . "\n", FILE_APPEND | LOCK_EX) === false) $problems[] = "Tidak bisa menulis berkas jangkar: $file";
}

$msgHead = brand_title() . ' · jejak audit (' . date('d-m-Y H:i') . ')';
if ($problems) {
    $body = $msgHead . "\n\nPERINGATAN INTEGRITAS JEJAK AUDIT:\n- " . implode("\n- ", $problems) . "\n\nSegera periksa akses database dan bandingkan dengan cadangan.\n";
    fwrite(STDERR, $body);
    foreach (array_filter(array_map('trim', explode(',', (string)env('REMINDER_EMAIL', ''))), fn($m) => filter_var($m, FILTER_VALIDATE_EMAIL)) as $m) sec_send_mail($m, 'PERINGATAN: integritas jejak audit', $body);
    audit_log('security', 'audit_log', null, null, 'Verifikasi terjadwal: ' . implode(' | ', $problems));
    exit(1);
}
if ($anchor) {
    foreach (array_filter(array_map('trim', explode(',', (string)env('REMINDER_EMAIL', ''))), fn($m) => filter_var($m, FILTER_VALIDATE_EMAIL)) as $m)
        sec_send_mail($m, 'Jangkar jejak audit ' . date('d-m-Y'), $msgHead . "\n\nJangkar (simpan, jangan diubah):\n" . $anchor . "\n");
}
if (!$quiet) echo "OK: {$v['rows']} catatan berantai utuh, {$v['legacy']} catatan lama tanpa sidik." . ($anchor ? "\nJangkar: $anchor" : '') . "\n";
