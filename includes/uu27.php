<?php
/**
 * Audit Kepatuhan K3 dan SMK3 menurut UU No. 27 Tahun 2026 tentang Pelindungan Ketenagakerjaan (diundangkan 28 Oktober 2026).
 *
 * Checklist kepatuhan hukum untuk Audit Internal dan Penilaian Kesenjangan (gap assessment) terhadap Pasal 126-133 dan pasal terkait K3.
 * MELENGKAPI audit SMK3 PP 50/2012 (166 kriteria, modul Audit SMK3) dan dihitung terpisah: PP 50/2012 tetap menjadi rujukan teknis
 * sepanjang tidak bertentangan dengan UU baru, sampai peraturan pelaksana UU 27/2026 terbit (paling lambat 28 Oktober 2027).
 * Modul Audit (modules.json, tabel `audits`) tetap mencatat audit dan temuannya (`findings`). File ini menambahkan:
 *   audit_uu27         satu baris per audit berstandar "UU 27/2026 (K3)": jenis audit, penilai (opsional), lingkup, status Draft / Final
 *   audit_uu27_items   hasil per butir: Sesuai / OFI / Minor NC / Mayor NC / Tidak Berlaku / Tidak Diaudit, bukti, tautan temuan
 * Teks butir ada di includes/uu27_data.php. Kolom cert_body = penilai independen (opsional), cert_scope = lingkup yang diaudit; cert_no tidak dipakai.
 *
 * Aturan:
 *   - "Tidak Diaudit" = butir di luar lingkup audit ini (alasan wajib diisi). Tidak masuk pembagi.
 *   - Tingkat kesesuaian (informatif) = Sesuai / (butir - Tidak Berlaku - Tidak Diaudit) x 100%, dibulatkan ke bawah satu desimal.
 *     Butir belum dinilai ikut sebagai pembagi, jadi angkanya sementara. Bukan penilaian resmi pengawas ketenagakerjaan.
 * Skema dibuat otomatis (uu27_ensure_schema), atau jalankan migrate_uu27.sql bila user MySQL tidak punya hak CREATE.
 */

const UU27_STANDARD = 'UU 27/2026 (K3)';
const UU27_KINDS = [
    'internal'      => 'Audit Internal',
    'kesenjangan'   => 'Penilaian Kesenjangan (Gap Assessment)',
];
const UU27_RESULTS = ['Sesuai', 'OFI', 'Minor NC', 'Mayor NC', 'Tidak Berlaku', 'Tidak Diaudit'];
const UU27_NC = ['Minor NC', 'Mayor NC'];
const UU27_FINDING = ['Minor NC', 'Mayor NC', 'OFI'];                          // hasil yang dapat dijadikan temuan
const UU27_NEED_NOTE = ['OFI', 'Minor NC', 'Mayor NC', 'Tidak Berlaku', 'Tidak Diaudit'];   // wajib disertai uraian / alasan
const UU27_GRADE = ['Minor NC' => 'Minor NC', 'Mayor NC' => 'Major NC', 'OFI' => 'OFI'];   // hasil => klasifikasi di modul Temuan Audit

function uu27_tables(): array { return ['audit_uu27', 'audit_uu27_items']; }

// ---------------------------------------------------------------- skema

function uu27_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `audit_uu27` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `kind` VARCHAR(16) NOT NULL DEFAULT 'internal',
  `cert_body` VARCHAR(190) NULL,
  `cert_no` VARCHAR(120) NULL,
  `cert_scope` TEXT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'Draft',
  `finalized_at` DATETIME NULL,
  `finalized_by` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_uu27_audit` (`audit_id`),
  CONSTRAINT fk_audit_uu27_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `audit_uu27_items` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `criterion` VARCHAR(16) NOT NULL,
  `result` VARCHAR(16) NULL,
  `evidence` TEXT NULL,
  `finding_id` INT NULL,
  `assessed_by` INT NULL,
  `assessed_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_uu27_item` (`audit_id`, `criterion`),
  KEY `k_uu27_item_finding` (`finding_id`),
  CONSTRAINT fk_uu27_item_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE,
  CONSTRAINT fk_uu27_item_finding FOREIGN KEY (`finding_id`) REFERENCES `findings`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

/** Tabel siap? Membuat tabel bila belum ada (butuh hak CREATE). Kegagalan tidak memblokir aplikasi. */
function uu27_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_uu27_schema'])) {
            foreach (uu27_ddl() as $sql) db()->exec($sql);
            $_SESSION['_uu27_schema'] = 1;
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES uu27 schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function uu27_ready(): bool { return uu27_ensure_schema(); }

// ---------------------------------------------------------------- data butir

function uu27_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }

/** Struktur bersarang bagian > sub > butir (lihat uu27_data.php) */
function uu27_data(): array
{
    static $d = null;
    if ($d === null) $d = require __DIR__ . '/uu27_data.php';
    return $d;
}

/** Peta datar: nomor butir => detail, dalam urutan checklist */
function uu27_criteria(): array
{
    static $m = null;
    if ($m === null) {
        $m = [];
        foreach (uu27_data() as $sec => $e) {
            foreach ($e['subs'] as $sn => $s) {
                foreach ($s['items'] as $it) {
                    $m[$it[0]] = ['no' => $it[0], 'sec' => (string)$sec, 'sec_name' => $e['name'], 'sub' => (string)$sn, 'sub_name' => $s['name'], 'text' => $it[1], 'flag' => $it[2], 'new' => ($it[3] ?? '') === 'N'];
                }
            }
        }
    }
    return $m;
}

function uu27_kind_ok(string $kind): bool { return isset(UU27_KINDS[$kind]); }

/** Apakah butir ini boleh dinyatakan "Tidak Diaudit" pada jenis audit tersebut? */
function uu27_can_skip(array $c, string $kind): bool { return true; }   // tanpa butir wajib: lingkup audit boleh sebagian

// ---------------------------------------------------------------- pembaca data

function uu27_audit(int $auditId): ?array
{
    $r = uu27_q('SELECT * FROM audits WHERE id = ? AND deleted_at IS NULL', [$auditId]);
    return $r[0] ?? null;
}
function uu27_is_audit(array $audit): bool { return (string)($audit['standard'] ?? '') === UU27_STANDARD; }

/** Baris audit_uu27; $create = true membuatnya (Audit Internal, Draft) bila belum ada */
function uu27_session(int $auditId, bool $create = false): ?array
{
    $r = uu27_q('SELECT * FROM audit_uu27 WHERE audit_id = ?', [$auditId]);
    if ($r) return $r[0];
    if (!$create) return null;
    db()->prepare('INSERT IGNORE INTO audit_uu27 (audit_id) VALUES (?)')->execute([$auditId]);
    $r = uu27_q('SELECT * FROM audit_uu27 WHERE audit_id = ?', [$auditId]);
    return $r[0] ?? null;
}

/** Hasil tersimpan: nomor butir => baris */
function uu27_items(int $auditId): array
{
    $out = [];
    foreach (uu27_q('SELECT * FROM audit_uu27_items WHERE audit_id = ?', [$auditId]) as $r) $out[$r['criterion']] = $r;
    return $out;
}

function uu27_user_name(?int $userId): string
{
    if (!$userId) return '—';
    $r = uu27_q('SELECT name FROM users WHERE id = ?', [$userId]);
    return $r ? (string)$r[0]['name'] : '—';
}

/** Temuan tertaut yang masih ada (belum dihapus): id => baris */
function uu27_findings_of(array $items): array
{
    $ids = array_values(array_unique(array_filter(array_map(fn($i) => (int)($i['finding_id'] ?? 0), $items))));
    if (!$ids) return [];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $out = [];
    foreach (uu27_q("SELECT id, code, grade, status, due_date FROM findings WHERE deleted_at IS NULL AND id IN ($ph)", $ids) as $r) $out[(int)$r['id']] = $r;
    return $out;
}

// ---------------------------------------------------------------- perhitungan

function uu27_pct_fmt(?int $tenths): string
{
    return $tenths === null ? '—' : number_format($tenths / 10, 1, ',', '.') . '%';
}

/**
 * Hitung ringkasan. Hasil: ['total' => blok keseluruhan, 'sec' => [id bagian => blok]]
 * Blok: total, dinilai, sesuai, ofi, minor, mayor, na, skip, applicable, nc, pending, pct10 (persen x10, dibulatkan ke bawah; null bila tak ada pembagi)
 */
function uu27_score(array $items): array
{
    $blank = ['total' => 0, 'dinilai' => 0, 'sesuai' => 0, 'ofi' => 0, 'minor' => 0, 'mayor' => 0, 'na' => 0, 'skip' => 0];
    $add = function (array &$b, ?string $r): void {
        $b['total']++;
        if ($r === null || $r === '') return;
        $b['dinilai']++;
        if ($r === 'Sesuai') $b['sesuai']++;
        elseif ($r === 'OFI') $b['ofi']++;
        elseif ($r === 'Minor NC') $b['minor']++;
        elseif ($r === 'Mayor NC') $b['mayor']++;
        elseif ($r === 'Tidak Berlaku') $b['na']++;
        elseif ($r === 'Tidak Diaudit') $b['skip']++;
    };
    $tot = $blank; $sec = [];
    foreach (array_keys(uu27_data()) as $k) $sec[(string)$k] = $blank;
    foreach (uu27_criteria() as $no => $c) {
        $r = $items[$no]['result'] ?? null;
        $add($tot, $r);
        $add($sec[$c['sec']], $r);
    }
    $fin = function (array $b): array {
        $b['applicable'] = $b['total'] - $b['na'] - $b['skip'];
        $b['nc'] = $b['minor'] + $b['mayor'];
        $b['pending'] = $b['total'] - $b['dinilai'];
        $b['pct10'] = $b['applicable'] > 0 ? intdiv($b['sesuai'] * 1000, $b['applicable']) : null;   // bilangan bulat: tanpa galat pembulatan float
        return $b;
    };
    $tot = $fin($tot);
    foreach ($sec as $k => $b) $sec[$k] = $fin($b);
    return ['total' => $tot, 'sec' => $sec];
}

/** Nada warna persen: >= 85 hijau, >= 60 kuning, lainnya merah */
function uu27_tone(?int $pct10): string
{
    if ($pct10 === null) return 'gray';
    return $pct10 >= 850 ? 'green' : ($pct10 >= 600 ? 'amber' : 'red');
}

/** Ringkasan hasil (indikatif). $kind dipertahankan demi keseragaman pemanggilan. */
function uu27_verdict(array $t, string $kind = 'internal'): array
{
    $v = ['label' => 'Belum dinilai', 'tone' => 'gray', 'provisional' => $t['pending'] > 0, 'note' => 'Belum ada butir yang dinilai.'];
    if ($t['dinilai'] === 0) return $v;
    $pend = $t['pending'] > 0 ? ' Angka sementara: ' . $t['pending'] . ' butir belum dinilai.' : '';
    if ($t['mayor'] > 0) {
        $v['label'] = 'Ada Mayor NC: risiko sanksi, perlu tindakan segera'; $v['tone'] = 'red';
        $v['note'] = 'Terdapat ' . $t['mayor'] . ' Mayor NC, yaitu ketidakpatuhan material terhadap kewajiban K3 atau SMK3. Kegagalan seperti ini berisiko sanksi administratif (Pasal 132) dan, bila berakibat disabilitas total tetap atau kematian, pidana (Pasal 286). Laporkan kepada manajemen puncak dan tutup lewat tindakan korektif yang ditetapkan.' . $pend;
    } elseif ($t['minor'] > 0) {
        $v['label'] = 'Hanya Minor NC'; $v['tone'] = 'amber';
        $v['note'] = 'Terdapat ' . $t['minor'] . ' Minor NC. Susun koreksi dan tindakan korektif, tetapkan penanggung jawab dan tenggat, lalu verifikasi efektivitasnya pada audit berikutnya.' . $pend;
    } else {
        $v['label'] = 'Tidak ada ketidaksesuaian'; $v['tone'] = 'green';
        $v['note'] = ($t['ofi'] > 0 ? $t['ofi'] . ' peluang perbaikan (OFI) dicatat.' : 'Tidak ada ketidaksesuaian maupun OFI.') . $pend;
    }
    return $v;
}

// ---------------------------------------------------------------- penyimpanan

function uu27_desc(?string $result, ?string $evidence): string
{
    $r = ($result === null || $result === '') ? 'Belum dinilai' : $result;
    $e = trim((string)$evidence);
    return $r . ($e !== '' ? ' — ' . mb_strimwidth($e, 0, 160, '…') : '');
}

function uu27_code(int $auditId): ?string { return audit_code_of('audits', $auditId); }

/**
 * Simpan penilaian satu bagian. Mengembalikan [berhasil, pesan, galat per butir].
 * Semua butir bagian itu diproses; bila ada satu galat, tidak ada yang disimpan.
 */
function uu27_save_section(int $auditId, string $sec, array $res, array $note): array
{
    $sess = uu27_session($auditId, true);
    if (!$sess) return [false, 'Sesi audit UU 27/2026 tidak dapat dibuat.', []];
    if ($sess['status'] === 'Final') return [false, 'Hasil audit sudah Final dan terkunci. Buka kembali dulu untuk mengubahnya.', []];
    $kind = (string)$sess['kind'];
    $items = uu27_items($auditId);
    $errs = []; $todo = [];
    foreach (uu27_criteria() as $no => $c) {
        if ($c['sec'] !== $sec) continue;
        $r = trim((string)($res[$no] ?? ''));
        $ev = mb_substr(trim((string)($note[$no] ?? '')), 0, 2000);
        if ($r !== '' && !in_array($r, UU27_RESULTS, true)) { $errs[$no] = 'Hasil penilaian tidak valid.'; continue; }
        if ($r === 'Tidak Diaudit' && !uu27_can_skip($c, $kind)) {
            $errs[$no] = 'Butir ini tidak dapat dinyatakan Tidak Diaudit.';
            continue;
        }
        if (in_array($r, UU27_NEED_NOTE, true) && $ev === '') {
            $errs[$no] = $r === 'Tidak Berlaku' ? 'Alasan butir tidak berlaku wajib diisi.'
                : ($r === 'Tidak Diaudit' ? 'Alasan atau rencana audit berikutnya wajib diisi untuk butir yang tidak diaudit.'
                : 'Uraian wajib diisi untuk hasil ' . $r . '.');
            continue;
        }
        $old = $items[$no] ?? null;
        $oldR = $old ? (string)($old['result'] ?? '') : '';
        $oldE = $old ? trim((string)($old['evidence'] ?? '')) : '';
        if ($r === $oldR && $ev === $oldE) continue;   // tidak berubah
        $todo[$no] = [$r, $ev, $old];
    }
    if ($errs) return [false, count($errs) . ' butir belum lengkap (' . implode(', ', array_slice(array_keys($errs), 0, 6)) . (count($errs) > 6 ? ', …' : '') . '). Perbaiki lalu simpan lagi; tidak ada yang tersimpan.', $errs];
    if (!$todo) return [true, 'Tidak ada perubahan pada bagian ini.', []];

    $pdo = db(); $uid = (int)(user()['id'] ?? 0) ?: null; $now = date('Y-m-d H:i:s'); $ch = [];
    $pdo->beginTransaction();
    try {
        foreach ($todo as $no => [$r, $ev, $old]) {
            $rv = $r === '' ? null : $r; $evv = $ev === '' ? null : $ev;
            if ($old) {
                $pdo->prepare('UPDATE audit_uu27_items SET result = ?, evidence = ?, assessed_by = ?, assessed_at = ? WHERE audit_id = ? AND criterion = ?')
                    ->execute([$rv, $evv, $uid, $now, $auditId, $no]);
            } else {
                $pdo->prepare('INSERT INTO audit_uu27_items (audit_id, criterion, result, evidence, assessed_by, assessed_at) VALUES (?,?,?,?,?,?)')
                    ->execute([$auditId, $no, $rv, $evv, $uid, $now]);
            }
            $ch['k' . $no] = ['label' => 'Butir ' . $no, 'old' => $old ? uu27_desc($old['result'] ?? null, $old['evidence'] ?? null) : null, 'new' => uu27_desc($rv, $evv)];
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, 'Gagal menyimpan: ' . (defined('APP_DEBUG') && APP_DEBUG ? $e->getMessage() : 'terjadi kesalahan database.'), []];
    }
    audit_log('update', 'audits', $auditId, uu27_code($auditId), 'Checklist UU 27/2026 bagian ' . $sec . ': ' . count($todo) . ' butir dinilai / diubah', $ch);
    return [true, 'Bagian disimpan (' . count($todo) . ' butir diperbarui).', []];
}

/** Simpan jenis audit, penilai independen (cert_body), dan lingkup (cert_scope); hanya saat Draft */
function uu27_save_meta(int $auditId, string $kind, string $body, string $no, string $scope): array
{
    if (!uu27_kind_ok($kind)) return [false, 'Jenis audit tidak valid.'];
    $sess = uu27_session($auditId, true);
    if (!$sess) return [false, 'Sesi audit UU 27/2026 tidak dapat dibuat.'];
    if ($sess['status'] === 'Final') return [false, 'Hasil audit sudah Final; data tidak dapat diubah.'];
    $body = mb_substr(trim($body), 0, 190); $no = mb_substr(trim($no), 0, 120); $scope = mb_substr(trim($scope), 0, 2000);
    $before = [$sess['kind'], (string)$sess['cert_body'], (string)$sess['cert_no'], (string)$sess['cert_scope']];
    if ($before === [$kind, $body, $no, $scope]) return [true, 'Tidak ada perubahan.'];
    db()->prepare('UPDATE audit_uu27 SET kind = ?, cert_body = ?, cert_no = ?, cert_scope = ? WHERE audit_id = ?')
        ->execute([$kind, $body !== '' ? $body : null, $no !== '' ? $no : null, $scope !== '' ? $scope : null, $auditId]);
    audit_log('update', 'audits', $auditId, uu27_code($auditId), 'Data audit UU 27/2026 diubah', [
        'iso_kind' => ['label' => 'Jenis audit', 'old' => UU27_KINDS[$sess['kind']] ?? $sess['kind'], 'new' => UU27_KINDS[$kind]],
        'iso_body' => ['label' => 'Penilai independen', 'old' => (string)$sess['cert_body'], 'new' => $body],
    ]);
    return [true, 'Data audit disimpan.'];
}

/**
 * Buat temuan (modul Temuan Audit) dari butir yang belum punya temuan.
 * $only = nomor butir tertentu (boleh Minor NC / Mayor NC / OFI), atau null untuk semua NC (OFI tidak ikut massal).
 * Mayor NC menjadi "Major NC", Minor NC menjadi "Minor NC", OFI menjadi "OFI".
 */
function uu27_make_findings(int $auditId, ?array $only = null): array
{
    $items = uu27_items($auditId);
    $crit = uu27_criteria();
    $linked = uu27_findings_of($items);
    $pdo = db(); $made = []; $year = date('Y');
    $pdo->beginTransaction();
    try {
        foreach ($items as $no => $it) {
            if (!isset($crit[$no])) continue;
            $r = (string)$it['result'];
            if ($only === null) { if (!in_array($r, UU27_NC, true)) continue; }
            else { if (!in_array($no, $only, true) || !in_array($r, UU27_FINDING, true)) continue; }
            if ($it['finding_id'] && isset($linked[(int)$it['finding_id']])) continue;   // sudah punya temuan yang masih ada
            $c = $crit[$no];
            $grade = UU27_GRADE[$r];
            $desc = '[Audit UU 27/2026, butir ' . $no . ', ' . $r . '] ' . $c['text'] . "\n\nUraian temuan: " . trim((string)$it['evidence']);
            $pdo->prepare('INSERT INTO findings (audit_id, clause, grade, description, status) VALUES (?,?,?,?,?)')
                ->execute([$auditId, mb_substr('UU 27/2026 ' . $no, 0, 190), $grade, $desc, 'Open']);
            $fid = (int)$pdo->lastInsertId();
            $code = sprintf('NC-%s-%04d', $year, $fid);
            $pdo->prepare('UPDATE findings SET code = ? WHERE id = ?')->execute([$code, $fid]);
            $pdo->prepare('UPDATE audit_uu27_items SET finding_id = ? WHERE id = ?')->execute([$fid, (int)$it['id']]);
            $made[] = [$no, $fid, $code, $grade];
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, 'Gagal membuat temuan: ' . (defined('APP_DEBUG') && APP_DEBUG ? $e->getMessage() : 'terjadi kesalahan database.'), 0];
    }
    foreach ($made as [$no, $fid, $code, $grade])
        audit_log('create', 'findings', $fid, $code, 'Dibuat dari checklist Audit UU 27/2026, butir ' . $no, [
            'clause' => ['label' => 'Pasal / butir', 'new' => 'UU 27/2026 ' . $no],
            'grade'  => ['label' => 'Klasifikasi', 'new' => $grade],
        ]);
    if (!$made) return [true, 'Tidak ada ketidaksesuaian baru yang perlu dibuatkan temuan.', 0];
    return [true, count($made) . ' temuan dibuat di modul Temuan Audit (status Open). Lengkapi PIC dan target penyelesaian di sana.', count($made)];
}

/** Finalkan hasil: semua butir harus sudah dinilai */
function uu27_finalize(int $auditId): array
{
    $sess = uu27_session($auditId, true);
    if (!$sess) return [false, 'Sesi audit UU 27/2026 tidak dapat dibuat.'];
    if ($sess['status'] === 'Final') return [false, 'Hasil audit sudah Final.'];
    $score = uu27_score(uu27_items($auditId));
    $t = $score['total'];
    if ($t['pending'] > 0) return [false, 'Belum bisa difinalkan: ' . $t['pending'] . ' butir belum dinilai.'];
    $v = uu27_verdict($t, (string)$sess['kind']);
    db()->prepare("UPDATE audit_uu27 SET status = 'Final', finalized_at = ?, finalized_by = ? WHERE audit_id = ?")
        ->execute([date('Y-m-d H:i:s'), (int)(user()['id'] ?? 0) ?: null, $auditId]);
    audit_log('status', 'audits', $auditId, uu27_code($auditId), 'Hasil audit UU 27/2026 difinalkan: ' . $v['label'],
        ['iso_status' => ['label' => 'Status hasil UU 27/2026', 'old' => 'Draft', 'new' => 'Final'], 'iso_pct' => ['label' => 'Tingkat kesesuaian', 'new' => uu27_pct_fmt($t['pct10'])]]);
    return [true, 'Hasil audit difinalkan: ' . $v['label'] . '.'];
}

/** Buka kembali hasil Final (alasan wajib, tercatat di jejak audit) */
function uu27_reopen(int $auditId, string $reason): array
{
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) return [false, 'Alasan membuka kembali wajib diisi (minimal 5 karakter).'];
    $sess = uu27_session($auditId);
    if (!$sess || $sess['status'] !== 'Final') return [false, 'Hasil audit belum Final.'];
    db()->prepare("UPDATE audit_uu27 SET status = 'Draft', finalized_at = NULL, finalized_by = NULL WHERE audit_id = ?")->execute([$auditId]);
    audit_log('status', 'audits', $auditId, uu27_code($auditId), 'Hasil audit UU 27/2026 dibuka kembali: ' . mb_strimwidth($reason, 0, 200, '…'),
        ['iso_status' => ['label' => 'Status hasil UU 27/2026', 'old' => 'Final', 'new' => 'Draft'], 'iso_reason' => ['label' => 'Alasan', 'new' => mb_substr($reason, 0, 500)]]);
    return [true, 'Hasil audit dibuka kembali (Draft). Final ulang setelah perbaikan selesai.'];
}

// ---------------------------------------------------------------- tampilan

/** Lencana hasil penilaian satu butir */
function uu27_result_badge(?string $r): string
{
    static $tone = ['Sesuai' => 'green', 'OFI' => 'blue', 'Minor NC' => 'amber', 'Mayor NC' => 'red', 'Tidak Berlaku' => 'gray', 'Tidak Diaudit' => 'gray'];
    if ($r === null || $r === '') return '<span class="muted">Belum dinilai</span>';
    return '<span class="badge b-' . ($tone[$r] ?? 'gray') . '">' . e($r) . '</span>';
}
