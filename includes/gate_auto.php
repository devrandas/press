<?php
/**
 * Check-in / check-out OTOMATIS saat QR dipindai oleh petugas gerbang.
 *
 * Aturan: orang yang belum tercatat di lokasi -> check-in; yang sudah di lokasi -> check-out. Check-in tetap melewati keputusan
 * kont_worker_decision / kont_visit_decision (induksi, sertifikat, foto, status kontraktor), jadi QR yang tidak boleh masuk TIDAK dicatat.
 * QR yang sudah dipindai sebelumnya (atau ber-flag) tidak dicatat otomatis: petugas harus verifikasi ulang identitas dan mengonfirmasi
 * (lihat includes/gate_dup.php); salah catat dikoreksi lewat tombol Batalkan. Matikan dengan GATE_AUTO=0 di .env (kembali ke konfirmasi manual).
 */

function gate_auto_enabled(): bool { return (string)env('GATE_AUTO', '1') !== '0'; }

/**
 * Jalankan toggle otomatis untuk satu baris pekerja / tamu. $force = 'in' | 'out' hanya untuk Batalkan; $confirm = petugas sudah
 * memverifikasi ulang identitas setelah peringatan QR ganda. Mengembalikan [berhasil, pesan, kode, aksi, info]; kode 'verify' = QR
 * mencurigakan (sudah dipindai sebelumnya atau ber-flag terbuka): TIDAK dicatat sampai petugas memverifikasi ulang dan mengonfirmasi.
 */
function gate_auto_run(string $type, array $r, string $token, ?string $force = null, bool $confirm = false): array
{
    $id = (int)$r['id']; $action = $force ?? ((int)($r['on_site'] ?? 0) === 1 ? 'out' : 'in'); $note = 'Pindai QR otomatis';
    if ($force === null) {
        $dup = gate_dup_check($type, $id, time(), (int)(user()['id'] ?? 0));
        if ($dup && !$confirm) gate_flag_raise($type, $id, $dup['reason'], $dup['detail']);   // flag otomatis saat terdeteksi
        $open = gate_flag_open($type, $id);
        if (($dup || $open) && !$confirm) {
            $why = $dup['detail'] ?? 'QR ini ber-flag dan menunggu keputusan admin.';
            return [false, 'QR ini sudah dipindai sebelumnya. ' . $why . ' Verifikasi ulang identitas (cocokkan foto / ID) sebelum melanjutkan.', 'verify', $action,
                ['reasons' => $open ? array_map(fn($c) => gate_flag_reasons()[$c] ?? $c, explode(',', (string)$open['reasons'])) : [], 'hits' => (int)($open['hits'] ?? 1), 'detail' => $why, 'prev_by' => $dup['prev_by'] ?? null]];
        }
        if ($confirm && ($dup || $open)) { gate_flag_confirm($type, $id); $note = 'Pindai QR otomatis; QR ganda, identitas diverifikasi ulang petugas'; }
    }
    [$ok, $msg, $code] = kont_gate_action($type, $id, $action, $force !== null ? 'Koreksi (batal catatan otomatis)' : $note);
    return [$ok, $msg, $code, $action, null];
}
