<?php
/**
 * Cadangan database terjadwal (+ uji pemulihan).
 *     php /path/ke/qhses/cron_backup.php                 # buat cadangan
 *     php /path/ke/qhses/cron_backup.php --test          # buat cadangan lalu uji pemulihannya
 *     php /path/ke/qhses/cron_backup.php --test-only     # uji pemulihan cadangan terbaru (tanpa membuat baru)
 *     tambahkan --quiet agar diam bila berhasil.
 * Contoh crontab:
 *     15 1 * * *  php /path/qhses/cron_backup.php --quiet                       >> /var/log/qhses-backup.log 2>&1   # harian
 *     45 2 * * 0  php /path/qhses/cron_backup.php --test-only --quiet           >> /var/log/qhses-backup.log 2>&1   # uji pemulihan mingguan
 * Atur lewat .env: BACKUP_DIR (di luar web root), BACKUP_KEEP (jumlah berkas disimpan, default 14), BACKUP_TEST_DB (opsional, lihat README).
 * Gagal => keluar kode 1 dan email ke REMINDER_EMAIL. Salin folder cadangan ke tempat lain (server / penyimpanan terpisah) dan cadangkan folder uploads/ serta .env.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/cadangan.php';
$_SESSION = [];
$quiet = in_array('--quiet', $argv ?? [], true);
$doTest = in_array('--test', $argv ?? [], true); $testOnly = in_array('--test-only', $argv ?? [], true);
$problems = []; $lines = [];

$file = null;
if (!$testOnly) {
    $r = bk_run();
    if (!$r['ok']) $problems[] = 'Cadangan GAGAL: ' . ($r['error'] ?? '?');
    else { $file = $r['file']; $lines[] = "Cadangan {$r['file']}: " . count($r['tables']) . " tabel, {$r['rows']} baris, " . round($r['bytes'] / 1048576, 2) . ' MB.'; }
} else {
    $l = bk_list(); $file = $l[0]['file'] ?? null;
    if (!$file) $problems[] = 'Belum ada cadangan untuk diuji.';
}
if ($file && ($doTest || $testOnly)) {
    $t = bk_test($file);
    foreach ($t['steps'] as $s) $lines[] = ($s['ok'] ? '  [ok]   ' : '  [GAGAL] ') . $s['step'] . ': ' . $s['msg'];
    if ($t['status'] === 'fail') $problems[] = 'Uji pemulihan GAGAL untuk ' . $file;
    elseif ($t['status'] === 'partial') $problems[] = 'Uji pemulihan SEBAGIAN untuk ' . $file . ' (pemulihan penuh tidak dapat dijalankan; lihat langkah di atas)';
}

$head = brand_title() . ' · cadangan database (' . date('d-m-Y H:i') . ')';
if ($problems) {
    $body = $head . "\n\nMASALAH:\n- " . implode("\n- ", $problems) . "\n\n" . implode("\n", $lines) . "\n";
    fwrite(STDERR, $body);
    foreach (array_filter(array_map('trim', explode(',', (string)env('REMINDER_EMAIL', ''))), fn($m) => filter_var($m, FILTER_VALIDATE_EMAIL)) as $m) sec_send_mail($m, 'PERINGATAN: cadangan database QHSES', $body);
    exit(1);
}
if (!$quiet) echo implode("\n", $lines) . "\n";
