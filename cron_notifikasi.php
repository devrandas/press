<?php
/**
 * Notifikasi harian (email + WhatsApp) untuk CAPA, NCR, keluhan pelanggan, temuan audit, kalibrasi, tindak lanjut
 * (tinjauan manajemen / P2K3 / MOC), uji berkala PJK3, SIO, sertifikasi karyawan, serta sertifikat & dokumen kontraktor,
 * ditambah RINGKASAN HARIAN untuk Admin & HSE Manager (eskalasi item yang paling lama terlambat).
 * Izin / sertifikat perusahaan dan evaluasi kepatuhan hukum tetap dikirim oleh cron_pengingat.php (jadwalkan keduanya).
 * Hanya dapat dijalankan dari command line (cron), bukan dari browser:
 *     php /path/ke/qhses/cron_notifikasi.php            # kirim
 *     php /path/ke/qhses/cron_notifikasi.php --dry-run  # hanya tampilkan, tidak mengirim / mencatat apa pun
 * Jadwalkan SEKALI SEHARI, mis. crontab:   15 7 * * *  php /path/ke/qhses/cron_notifikasi.php >> /var/log/qhses-notif.log 2>&1
 * Aturan, penerima, dan pengaturan .env dijelaskan di includes/notifikasi.php dan .env.example.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/notifikasi.php';
$dry = in_array('--dry-run', $argv ?? [], true);
$_SESSION = [];

try { notif_ensure_log(); } catch (Throwable $e) { fwrite(STDERR, 'Tabel reminder_log tidak dapat disiapkan: ' . $e->getMessage() . "\n"); exit(1); }
if (!$dry) { try { mutu_ensure_schema(); mutu_refresh_calibration(); } catch (Throwable $e) { /* status kalibrasi dihitung ulang bila bisa */ } }

$errors = [];
$items = notif_collect($errors);
foreach ($errors as $k => $m) fwrite(STDERR, "Jenis '$k' dilewati: $m\n");

$plan = notif_plan($items);
$head = 'Pengingat ' . brand_title() . ' (' . date('d-m-Y') . ")\n\n";
$waReady = (string)env('WA_TOKEN', '') !== '';
$okMail = 0; $okWa = 0;

foreach ($plan['mail'] as $to => $rows) {
    $body = $head . implode("\n", array_column($rows, 1)) . "\n\nPesan otomatis; tindak lanjuti di aplikasi.\n";
    if ($dry) { echo "== EMAIL $to ==\n$body\n"; continue; }
    if (sec_send_mail($to, 'Pengingat tindak lanjut & kepatuhan · ' . date('d-m-Y'), $body)) { $okMail++; foreach ($rows as $r) $plan['items'][$r[0]]['mail'] = true; }
    else fwrite(STDERR, "Email gagal ke $to (cek MAIL_FROM / server mail)\n");
}
foreach ($plan['wa'] as $to => $rows) {
    if ($dry) { echo "== WA $to ==\n" . $head . implode("\n", array_column($rows, 1)) . "\n\n"; continue; }
    if (!$waReady) { fwrite(STDERR, "WA dilewati: WA_TOKEN belum diisi\n"); break; }
    $all = true;
    foreach (notif_wa_chunks($head, array_column($rows, 1)) as $c) $all = notif_send_wa($to, trim($c)) && $all;
    if ($all) { $okWa++; foreach ($rows as $r) $plan['items'][$r[0]]['wa'] = true; } else fwrite(STDERR, "WA gagal ke $to (cek WA_TOKEN / WA_API_URL / nomor)\n");
}
$logged = 0;
if (!$dry) {
    foreach ($plan['items'] as $it) {
        $ch = implode(',', array_filter([!empty($it['mail']) ? 'email' : '', !empty($it['wa']) ? 'wa' : '']));
        if ($ch !== '') { notif_log($it['rule'], $it['id'], $it['due'], $it['bucket'], $ch); $logged++; }
    }
}

// ---- ringkasan manajemen (sekali sehari, hari kerja)
$digestInfo = 'dimatikan';
if (notif_digest_enabled()) {
    if (!notif_digest_today()) $digestInfo = 'bukan hari ringkasan';
    else {
        $text = notif_digest_text($items);
        if ($text === null) $digestInfo = 'tidak ada yang terlambat / segera jatuh tempo';
        else {
            $sent = 0;
            foreach (notif_digest_users() as $u) {
                if (notif_was_sent('digest', (int)$u['id'], date('Y-m-d'), 'DG')) continue;
                $c = notif_contact($u['employee_id'] ? (int)$u['employee_id'] : null);
                $to = filter_var($u['email'], FILTER_VALIDATE_EMAIL) ? [$u['email']] : [];
                $wa = $c['own'] ? $c['wa'] : [];   // nomor cadangan tidak dipakai di sini agar tidak dobel per penerima
                if (!$to && !$wa) continue;
                if ($dry) { echo "== RINGKASAN untuk {$u['name']} (" . implode(',', array_merge($to, $wa)) . ") ==\n$text\n"; continue; }
                $ok = false;
                foreach ($to as $m) if (sec_send_mail($m, 'Ringkasan QHSES · ' . date('d-m-Y'), $text)) $ok = true;
                foreach ($wa as $w) {
                    if (!$waReady) continue;
                    $all = true;
                    foreach (notif_wa_chunks('', explode("\n", rtrim($text))) as $chunk) $all = notif_send_wa($w, trim($chunk)) && $all;
                    if ($all) $ok = true;
                }
                if ($ok) { notif_log('digest', (int)$u['id'], date('Y-m-d'), 'DG', 'digest'); $sent++; }
                else fwrite(STDERR, "Ringkasan gagal terkirim ke {$u['name']}\n");
            }
            $digestInfo = $dry ? 'pratinjau di atas' : $sent . ' penerima';
        }
    }
}

if (!$dry) {
    notif_heartbeat();
    db()->exec("DELETE FROM reminder_log WHERE sent_at < DATE_SUB(NOW(), INTERVAL 2 YEAR)");
}
echo ($dry ? 'Dry-run: ' : 'Selesai: ') . count($plan['items']) . ' item akan/dikirim ke ' . count($plan['mail']) . ' email + ' . count($plan['wa']) . ' WA'
    . ($dry ? '' : "; terkirim email $okMail, WA $okWa, tercatat $logged")
    . '; tanpa penerima: ' . count($plan['no_recipient']) . '; sudah pernah dikirim: ' . $plan['skipped_sent'] . '; ringkasan: ' . $digestInfo . ".\n";
