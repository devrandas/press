<?php
/**
 * Deteksi QR ganda / dipakai bersamaan di Gerbang + flag otomatis untuk keputusan admin.
 *
 * Sinyal yang dianggap mencurigakan (satu QR hanya milik satu orang):
 *   rescan       QR dipindai lagi dalam GATE_DUP_WINDOW detik (bawaan 120) sejak pindai sebelumnya.
 *   gerbang_lain QR dipindai oleh petugas lain dalam GATE_DUP_OTHER_WINDOW detik (bawaan 900 = 15 menit): dipakai di dua gerbang?
 *   masuk_ganda  Check-in ditolak / dilewati karena orang itu sudah tercatat di lokasi (QR dipakai orang kedua).
 *
 * Akibatnya: (1) petugas melihat peringatan "QR sudah dipindai sebelumnya" dan harus memverifikasi ulang identitas (foto / ID) sebelum
 * check-in / check-out dicatat; (2) QR diberi flag di tabel qr_flags (status Terbuka) dan setiap pindai berikutnya wajib verifikasi ulang
 * sampai admin memutuskan di qr_flag.php: "Sah" (tutup flag) atau "Ganti QR" (token baru; QR lama otomatis tidak dikenal).
 * Tabel dibuat otomatis, atau jalankan migrate_qr_flag.sql.
 */

function gate_dup_window(): int { return max(10, min(3600, (int)env('GATE_DUP_WINDOW', '120'))); }
function gate_dup_other_window(): int { return max(gate_dup_window(), min(86400, (int)env('GATE_DUP_OTHER_WINDOW', '900'))); }

function gate_flag_reasons(): array
{
    return ['rescan' => 'Dipindai ulang beruntun', 'gerbang_lain' => 'Dipakai di gerbang / petugas lain', 'masuk_ganda' => 'Check-in padahal sudah tercatat di lokasi'];
}

function gate_flag_ready(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_qrflag_schema1'])) {
            db()->exec("CREATE TABLE IF NOT EXISTS `qr_flags` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `subject_type` VARCHAR(10) NOT NULL,
  `subject_id` INT NOT NULL,
  `subject_code` VARCHAR(60) NULL,
  `subject_name` VARCHAR(190) NULL,
  `company` VARCHAR(190) NULL,
  `reasons` VARCHAR(120) NOT NULL,
  `detail` VARCHAR(500) NULL,
  `hits` INT NOT NULL DEFAULT 1,
  `status` VARCHAR(20) NOT NULL DEFAULT 'Terbuka',
  `first_at` DATETIME NOT NULL,
  `last_at` DATETIME NOT NULL,
  `last_user` VARCHAR(150) NULL,
  `reviewed_by` VARCHAR(150) NULL,
  `reviewed_at` DATETIME NULL,
  `review_note` VARCHAR(500) NULL,
  KEY `k_qf_subject` (`subject_type`, `subject_id`, `status`),
  KEY `k_qf_status` (`status`, `last_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $_SESSION['_qrflag_schema1'] = 1;
        }
        return $ok = true;
    } catch (Throwable $e) { error_log('QHSES qr_flags: ' . $e->getMessage()); return $ok = false; }
}

function gate_flag_open(string $type, int $id): ?array
{
    if (!gate_flag_ready()) return null;
    $s = db()->prepare("SELECT * FROM qr_flags WHERE subject_type = ? AND subject_id = ? AND status = 'Terbuka' ORDER BY id DESC LIMIT 1");
    $s->execute([$type, $id]);
    return $s->fetch() ?: null;
}

/** Himpunan subjek ber-flag terbuka, kunci 'w12' / 'v7' (untuk daftar offline HP) */
function gate_flag_open_set(): array
{
    static $set = null;
    if ($set !== null) return $set;
    $set = [];
    if (!gate_flag_ready()) return $set;
    foreach (db()->query("SELECT subject_type, subject_id FROM qr_flags WHERE status = 'Terbuka'")->fetchAll() as $f) $set[($f['subject_type'] === 'visit' ? 'v' : 'w') . (int)$f['subject_id']] = true;
    return $set;
}

function gate_flag_open_count(): int
{
    if (!gate_flag_ready()) return 0;
    return (int)db()->query("SELECT COUNT(*) FROM qr_flags WHERE status = 'Terbuka'")->fetchColumn();
}

/**
 * Apakah pindai pada waktu $ts (epoch) mencurigakan? Bandingkan dengan catatan terakhir orang itu di site_access_log.
 * Mengembalikan ['reason', 'detail', 'prev_at', 'prev_by'] atau null.
 */
function gate_dup_check(string $type, int $id, int $ts, int $uid): ?array
{
    try {
        $s = db()->prepare('SELECT created_at, action, user_id, user_name FROM site_access_log WHERE subject_type = ? AND subject_id = ? AND created_at <= ? ORDER BY created_at DESC, id DESC LIMIT 1');
        $s->execute([$type, $id, date('Y-m-d H:i:s', $ts)]);
        $p = $s->fetch();
    } catch (Throwable $e) { return null; }
    if (!$p) return null;
    $delta = $ts - (int)strtotime((string)$p['created_at']);
    if ($delta < 0) return null;
    $what = ($p['action'] === 'in' ? 'check-in' : 'check-out') . ' oleh ' . ($p['user_name'] ?: '—') . ' pukul ' . date('H.i', strtotime((string)$p['created_at']));
    if ($delta <= gate_dup_window()) return ['reason' => 'rescan', 'detail' => 'QR dipindai lagi ' . $delta . ' detik setelah ' . $what . '.', 'prev_at' => $p['created_at'], 'prev_by' => $p['user_name']];
    if ((int)$p['user_id'] !== $uid && $delta <= gate_dup_other_window())
        return ['reason' => 'gerbang_lain', 'detail' => 'QR dipindai ' . (int)round($delta / 60) . ' menit setelah ' . $what . ' (petugas berbeda).', 'prev_at' => $p['created_at'], 'prev_by' => $p['user_name']];
    return null;
}

/** Beri / tambah flag untuk satu QR. Pindai ulang beruntun dalam 30 detik tidak menambah hitungan. Mengembalikan id flag. */
function gate_flag_raise(string $type, int $id, string $reason, string $detail, ?int $ts = null): ?int
{
    if (!gate_flag_ready() || !isset(gate_flag_reasons()[$reason])) return null;
    $tbl = $type === 'visit' ? 'visits' : 'contractor_workers';
    $s = db()->prepare("SELECT * FROM `$tbl` WHERE id = ?"); $s->execute([$id]); $r = $s->fetch();
    if (!$r) return null;
    $name = (string)($type === 'visit' ? $r['visitor_name'] : $r['name']);
    $company = $type === 'visit' ? (string)$r['company'] : (string)(db()->query('SELECT name FROM contractors WHERE id = ' . (int)($r['contractor_id'] ?? 0))->fetchColumn() ?: '');
    $now = date('Y-m-d H:i:s', $ts ?? time()); $by = (string)(user()['name'] ?? '');
    $open = gate_flag_open($type, $id);
    if ($open) {
        $reasons = array_values(array_unique(array_merge(explode(',', (string)$open['reasons']), [$reason])));
        $recent = $ts === null && strtotime((string)$open['last_at']) > time() - 30;
        db()->prepare('UPDATE qr_flags SET reasons = ?, detail = ?, hits = hits + ?, last_at = ?, last_user = ? WHERE id = ?')
            ->execute([implode(',', $reasons), mb_substr($detail, 0, 500), $recent ? 0 : 1, $now, mb_substr($by, 0, 150), (int)$open['id']]);
        return (int)$open['id'];
    }
    db()->prepare('INSERT INTO qr_flags (subject_type, subject_id, subject_code, subject_name, company, reasons, detail, first_at, last_at, last_user) VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([$type, $id, (string)($r['code'] ?? ''), mb_substr($name, 0, 190), mb_substr($company, 0, 190), $reason, mb_substr($detail, 0, 500), $now, $now, mb_substr($by, 0, 150)]);
    $fid = (int)db()->lastInsertId();
    audit_log('qr_flag', $tbl, $id, (string)($r['code'] ?? ''), 'QR di-flag otomatis (' . gate_flag_reasons()[$reason] . '): ' . $name . '. ' . $detail);
    return $fid;
}

/** Catat bahwa petugas memverifikasi ulang identitas dan melanjutkan */
function gate_flag_confirm(string $type, int $id): void
{
    if (!($f = gate_flag_open($type, $id))) return;
    $note = 'Diverifikasi ulang petugas ' . (user()['name'] ?? '—') . ' ' . date('H.i') . ', dilanjutkan.';
    db()->prepare("UPDATE qr_flags SET detail = ? WHERE id = ?")->execute([mb_substr(trim((string)$f['detail'] . ' ' . $note), -500), (int)$f['id']]);
}

/** Keputusan admin: 'sah' (tutup flag) atau 'ganti' (token baru; QR lama tidak dikenal). [ok, pesan] */
function gate_flag_decide(int $flagId, string $decision, string $note): array
{
    if (!gate_flag_ready()) return [false, 'Tabel flag belum ada.'];
    if (!ptw_hse_can_manage() && (user()['role'] ?? '') !== 'admin') return [false, 'Hanya HSE Manager atau admin yang dapat memutuskan flag QR.'];
    $s = db()->prepare('SELECT * FROM qr_flags WHERE id = ?'); $s->execute([$flagId]); $f = $s->fetch();
    if (!$f || $f['status'] !== 'Terbuka') return [false, 'Flag tidak ditemukan atau sudah diputuskan.'];
    $note = trim($note);
    if ($decision === 'ganti' && $note === '') return [false, 'Isi catatan alasan penggantian QR.'];
    $tbl = $f['subject_type'] === 'visit' ? 'visits' : 'contractor_workers';
    $status = 'Sah';
    if ($decision === 'ganti') {
        db()->prepare("UPDATE `$tbl` SET token = ? WHERE id = ?")->execute([bin2hex(random_bytes(16)), (int)$f['subject_id']]);
        $status = 'QR Diganti';
    } elseif ($decision !== 'sah') return [false, 'Keputusan tidak dikenal.'];
    // semua flag terbuka milik subjek yang sama ikut ditutup
    db()->prepare("UPDATE qr_flags SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE subject_type = ? AND subject_id = ? AND status = 'Terbuka'")
        ->execute([$status, mb_substr((string)user()['name'], 0, 150), mb_substr($note, 0, 500), $f['subject_type'], (int)$f['subject_id']]);
    audit_log('qr_flag_review', $tbl, (int)$f['subject_id'], (string)$f['subject_code'], 'Keputusan flag QR ' . $f['subject_name'] . ': ' . $status . ($note !== '' ? ' — ' . $note : ''));
    return [true, $decision === 'ganti' ? 'QR ' . $f['subject_name'] . ' diganti. QR lama tidak berlaku lagi; cetak ulang kartu / kirim ulang pass.' : 'Flag ' . $f['subject_name'] . ' ditutup: QR dinyatakan sah.'];
}
