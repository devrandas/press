<?php
/**
 * Audit ISO 14001:2026 (Sistem Manajemen Lingkungan, edisi keempat, terbit 15 April 2026): checklist butir per klausul dan ringkasan hasil.
 *
 * Berlaku untuk Audit Internal, Surveillance, Sertifikasi Ulang, dan Audit Transisi dari ISO 14001:2015. Butir bertanda N = baru atau berubah dibanding edisi 2015. Modul Audit (modules.json, tabel `audits`) tetap mencatat audit dan temuannya (`findings`). File ini menambahkan:
 *   audit_iso14001         satu baris per audit berstandar "ISO 14001": jenis audit, data sertifikasi (opsional untuk audit internal), status Draft / Final
 *   audit_iso14001_items   hasil per butir: Sesuai / OFI / Minor NC / Mayor NC / Tidak Berlaku / Tidak Diaudit, bukti, tautan temuan
 * Teks butir ada di includes/iso14001_data.php.
 *
 * Aturan (ISO/IEC 17021-1; keputusan sertifikasi tetap milik lembaga sertifikasi, halaman ini hanya alat bantu rekam dan persiapan):
 *   - Surveillance: butir bertanda W wajib diaudit, jadi tidak boleh "Tidak Diaudit". Sertifikasi Ulang: semua butir wajib diaudit.
 *   - Audit Internal: semua butir boleh disampel (sesuai program audit), alasan wajib diisi.
 *   - "Tidak Diaudit" = butir di luar sampel kunjungan ini (alasan / rencana kunjungan berikutnya wajib diisi). Tidak masuk pembagi.
 *   - Tingkat kesesuaian (informatif) = Sesuai / (butir - Tidak Berlaku - Tidak Diaudit) x 100%, dibulatkan ke bawah satu desimal.
 *     Butir belum dinilai ikut sebagai pembagi, jadi angkanya sementara.
 *   - Ada Mayor NC: sertifikasi tertahan sampai koreksi dan tindakan korektif diverifikasi lembaga sertifikasi.
 *     Hanya Minor NC: sertifikasi dapat dipertahankan dengan rencana tindakan korektif yang diverifikasi pada audit berikutnya.
 * Skema dibuat otomatis (iso14_ensure_schema), atau jalankan migrate_iso14001.sql (instalasi baru) / migrate_iso14001_2026.sql (peningkatan dari edisi 2015)
 * bila user MySQL tidak punya hak CREATE / ALTER. crit_ver = versi daftar butir: 1 = ISO 14001:2015, 2 = ISO 14001:2026.
 */

const ISO14_STANDARD = 'ISO 14001';
const ISO14_KINDS = [
    'internal'      => 'Audit Internal',
    'surveillance1' => 'Surveillance 1',
    'surveillance2' => 'Surveillance 2',
    'resertifikasi' => 'Sertifikasi Ulang',
    'transisi'      => 'Audit Transisi (ke edisi 2026)',
];
const ISO14_RESULTS = ['Sesuai', 'OFI', 'Minor NC', 'Mayor NC', 'Tidak Berlaku', 'Tidak Diaudit'];
const ISO14_NC = ['Minor NC', 'Mayor NC'];
const ISO14_FINDING = ['Minor NC', 'Mayor NC', 'OFI'];                          // hasil yang dapat dijadikan temuan
const ISO14_NEED_NOTE = ['OFI', 'Minor NC', 'Mayor NC', 'Tidak Berlaku', 'Tidak Diaudit'];   // wajib disertai uraian / alasan
const ISO14_GRADE = ['Minor NC' => 'Minor NC', 'Mayor NC' => 'Major NC', 'OFI' => 'OFI'];   // hasil => klasifikasi di modul Temuan Audit

function iso14_tables(): array { return ['audit_iso14001', 'audit_iso14001_items']; }

// ---------------------------------------------------------------- skema

function iso14_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `audit_iso14001` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `kind` VARCHAR(16) NOT NULL DEFAULT 'internal',
  `cert_body` VARCHAR(190) NULL,
  `cert_no` VARCHAR(120) NULL,
  `cert_scope` TEXT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'Draft',
  `crit_ver` TINYINT NOT NULL DEFAULT 2,
  `finalized_at` DATETIME NULL,
  `finalized_by` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_iso14001_audit` (`audit_id`),
  CONSTRAINT fk_audit_iso14001_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `audit_iso14001_items` (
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
  UNIQUE KEY `u_audit_iso14001_item` (`audit_id`, `criterion`),
  KEY `k_iso14001_item_finding` (`finding_id`),
  CONSTRAINT fk_iso14001_item_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE,
  CONSTRAINT fk_iso14001_item_finding FOREIGN KEY (`finding_id`) REFERENCES `findings`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

/**
 * Peningkatan satu kali dari checklist ISO 14001:2015 ke 2026. Menambah kolom crit_ver, memindahkan nomor butir yang berubah supaya
 * hasil penilaian lama tidak hilang, lalu menandai audit lama sebagai versi 2. Nomor lain tidak berubah.
 *   6.1.4-x (perencanaan tindakan) -> 6.1.5-x;  6.1.1-x (risiko dan peluang) -> 6.1.4-x;  10.3-1 (perbaikan berkelanjutan) -> 10.1-2
 * Butir yang baru di edisi 2026 (mis. 6.3-x, 9.2-5) tampil sebagai "Belum dinilai" pada audit lama.
 */
function iso14_migrate_2026(): void
{
    $pdo = db();
    if (!$pdo->query("SHOW COLUMNS FROM audit_iso14001 LIKE 'crit_ver'")->fetch()) {
        $pdo->exec("ALTER TABLE audit_iso14001 ADD COLUMN crit_ver TINYINT NOT NULL DEFAULT 1 AFTER status");
    }
    if ((int)$pdo->query('SELECT COUNT(*) FROM audit_iso14001 WHERE crit_ver = 1')->fetchColumn() === 0) return;
    $map = [['6.1.4-1', '6.1.5-1'], ['6.1.4-2', '6.1.5-2'], ['6.1.1-1', '6.1.4-1'], ['6.1.1-2', '6.1.4-2'], ['10.3-1', '10.1-2']];   // urutan penting
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('UPDATE audit_iso14001_items i JOIN audit_iso14001 s ON s.audit_id = i.audit_id AND s.crit_ver = 1 SET i.criterion = ? WHERE i.criterion = ?');
        foreach ($map as [$from, $to]) $st->execute([$to, $from]);
        $pdo->exec('UPDATE audit_iso14001 SET crit_ver = 2 WHERE crit_ver = 1');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    try { $pdo->exec('ALTER TABLE audit_iso14001 ALTER COLUMN crit_ver SET DEFAULT 2'); } catch (Throwable $e) { /* tidak kritis: sisipan baru selalu menyebut crit_ver = 2 */ }
}

/** Tabel siap? Membuat tabel bila belum ada (butuh hak CREATE). Kegagalan tidak memblokir aplikasi. */
function iso14_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_iso14_schema2'])) {
            foreach (iso14_ddl() as $sql) db()->exec($sql);
            iso14_migrate_2026();
            $_SESSION['_iso14_schema2'] = 1;
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES iso14001 schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function iso14_ready(): bool { return iso14_ensure_schema(); }

// ---------------------------------------------------------------- data butir

function iso14_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }

/** Struktur bersarang bagian > sub > butir (lihat iso14001_data.php) */
function iso14_data(): array
{
    static $d = null;
    if ($d === null) $d = require __DIR__ . '/iso14001_data.php';
    return $d;
}

/** Peta datar: nomor butir => detail, dalam urutan checklist */
function iso14_criteria(): array
{
    static $m = null;
    if ($m === null) {
        $m = [];
        foreach (iso14_data() as $sec => $e) {
            foreach ($e['subs'] as $sn => $s) {
                foreach ($s['items'] as $it) {
                    $m[$it[0]] = ['no' => $it[0], 'sec' => (string)$sec, 'sec_name' => $e['name'], 'sub' => (string)$sn, 'sub_name' => $s['name'], 'text' => $it[1], 'flag' => $it[2], 'new' => ($it[3] ?? '') === 'N'];
                }
            }
        }
    }
    return $m;
}

function iso14_kind_ok(string $kind): bool { return isset(ISO14_KINDS[$kind]); }

/** Apakah butir ini boleh dinyatakan "Tidak Diaudit" pada jenis audit tersebut? */
function iso14_can_skip(array $c, string $kind): bool
{
    if ($kind === 'internal') return true;
    if ($kind === 'resertifikasi') return false;
    if ($kind === 'transisi') return !$c['new'];   // audit transisi: butir baru / berubah wajib diaudit
    return $c['flag'] !== 'W';
}

// ---------------------------------------------------------------- pembaca data

function iso14_audit(int $auditId): ?array
{
    $r = iso14_q('SELECT * FROM audits WHERE id = ? AND deleted_at IS NULL', [$auditId]);
    return $r[0] ?? null;
}
function iso14_is_audit(array $audit): bool { return (string)($audit['standard'] ?? '') === ISO14_STANDARD; }

/** Baris audit_iso14001; $create = true membuatnya (Audit Internal, Draft) bila belum ada */
function iso14_session(int $auditId, bool $create = false): ?array
{
    $r = iso14_q('SELECT * FROM audit_iso14001 WHERE audit_id = ?', [$auditId]);
    if ($r) return $r[0];
    if (!$create) return null;
    db()->prepare('INSERT IGNORE INTO audit_iso14001 (audit_id, crit_ver) VALUES (?, 2)')->execute([$auditId]);
    $r = iso14_q('SELECT * FROM audit_iso14001 WHERE audit_id = ?', [$auditId]);
    return $r[0] ?? null;
}

/** Hasil tersimpan: nomor butir => baris */
function iso14_items(int $auditId): array
{
    $out = [];
    foreach (iso14_q('SELECT * FROM audit_iso14001_items WHERE audit_id = ?', [$auditId]) as $r) $out[$r['criterion']] = $r;
    return $out;
}

function iso14_user_name(?int $userId): string
{
    if (!$userId) return '—';
    $r = iso14_q('SELECT name FROM users WHERE id = ?', [$userId]);
    return $r ? (string)$r[0]['name'] : '—';
}

/** Temuan tertaut yang masih ada (belum dihapus): id => baris */
function iso14_findings_of(array $items): array
{
    $ids = array_values(array_unique(array_filter(array_map(fn($i) => (int)($i['finding_id'] ?? 0), $items))));
    if (!$ids) return [];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $out = [];
    foreach (iso14_q("SELECT id, code, grade, status, due_date FROM findings WHERE deleted_at IS NULL AND id IN ($ph)", $ids) as $r) $out[(int)$r['id']] = $r;
    return $out;
}

// ---------------------------------------------------------------- perhitungan

function iso14_pct_fmt(?int $tenths): string
{
    return $tenths === null ? '—' : number_format($tenths / 10, 1, ',', '.') . '%';
}

/**
 * Hitung ringkasan. Hasil: ['total' => blok keseluruhan, 'sec' => [id bagian => blok]]
 * Blok: total, dinilai, sesuai, ofi, minor, mayor, na, skip, applicable, nc, pending, pct10 (persen x10, dibulatkan ke bawah; null bila tak ada pembagi)
 */
function iso14_score(array $items): array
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
    foreach (array_keys(iso14_data()) as $k) $sec[(string)$k] = $blank;
    foreach (iso14_criteria() as $no => $c) {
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
function iso14_tone(?int $pct10): string
{
    if ($pct10 === null) return 'gray';
    return $pct10 >= 850 ? 'green' : ($pct10 >= 600 ? 'amber' : 'red');
}

/** Ringkasan hasil dan arah rekomendasi (indikatif; keputusan ada pada lembaga sertifikasi) */
function iso14_verdict(array $t, string $kind = 'internal'): array
{
    $int = $kind === 'internal';
    $v = ['label' => 'Belum dinilai', 'tone' => 'gray', 'provisional' => $t['pending'] > 0, 'note' => 'Belum ada butir yang dinilai.'];
    if ($t['dinilai'] === 0) return $v;
    $pend = $t['pending'] > 0 ? ' Angka sementara: ' . $t['pending'] . ' butir belum dinilai.' : '';
    if ($t['mayor'] > 0) {
        $v['tone'] = 'red';
        if ($int) {
            $v['label'] = 'Ada Mayor NC: perlu tindakan segera';
            $v['note'] = 'Terdapat ' . $t['mayor'] . ' Mayor NC. Laporkan kepada manajemen dan tutup lewat tindakan korektif sebelum audit surveillance atau sertifikasi; ketidaksesuaian ini berisiko menjadi temuan mayor lembaga sertifikasi.' . $pend;
        } else {
            $v['label'] = 'Ada Mayor NC: sertifikasi tertahan';
            $v['note'] = 'Terdapat ' . $t['mayor'] . ' Mayor NC. Umumnya lembaga sertifikasi menahan keputusan sampai koreksi dan tindakan korektif diverifikasi dalam batas waktu yang ditetapkannya (sering 90 hari), bila tidak sertifikat dapat ditangguhkan.' . $pend;
        }
    } elseif ($t['minor'] > 0) {
        $v['tone'] = 'amber';
        if ($int) {
            $v['label'] = 'Hanya Minor NC';
            $v['note'] = 'Terdapat ' . $t['minor'] . ' Minor NC. Susun koreksi dan tindakan korektif, lalu verifikasi efektivitasnya sebelum audit berikutnya.' . $pend;
        } else {
            $v['label'] = 'Hanya Minor NC: dapat dipertahankan';
            $v['note'] = 'Terdapat ' . $t['minor'] . ' Minor NC. Umumnya sertifikasi dapat dipertahankan dengan rencana koreksi dan tindakan korektif yang diverifikasi pada audit berikutnya.' . $pend;
        }
    } else {
        $v['label'] = 'Tidak ada ketidaksesuaian'; $v['tone'] = 'green';
        $v['note'] = ($t['ofi'] > 0 ? $t['ofi'] . ' peluang perbaikan (OFI) dicatat.' : 'Tidak ada ketidaksesuaian maupun OFI.') . $pend;
    }
    return $v;
}

// ---------------------------------------------------------------- penyimpanan

function iso14_desc(?string $result, ?string $evidence): string
{
    $r = ($result === null || $result === '') ? 'Belum dinilai' : $result;
    $e = trim((string)$evidence);
    return $r . ($e !== '' ? ' — ' . mb_strimwidth($e, 0, 160, '…') : '');
}

function iso14_code(int $auditId): ?string { return audit_code_of('audits', $auditId); }

/**
 * Simpan penilaian satu bagian. Mengembalikan [berhasil, pesan, galat per butir].
 * Semua butir bagian itu diproses; bila ada satu galat, tidak ada yang disimpan.
 */
function iso14_save_section(int $auditId, string $sec, array $res, array $note): array
{
    $sess = iso14_session($auditId, true);
    if (!$sess) return [false, 'Sesi audit ISO 14001 tidak dapat dibuat.', []];
    if ($sess['status'] === 'Final') return [false, 'Hasil audit sudah Final dan terkunci. Buka kembali dulu untuk mengubahnya.', []];
    $kind = (string)$sess['kind'];
    $items = iso14_items($auditId);
    $errs = []; $todo = [];
    foreach (iso14_criteria() as $no => $c) {
        if ($c['sec'] !== $sec) continue;
        $r = trim((string)($res[$no] ?? ''));
        $ev = mb_substr(trim((string)($note[$no] ?? '')), 0, 2000);
        if ($r !== '' && !in_array($r, ISO14_RESULTS, true)) { $errs[$no] = 'Hasil penilaian tidak valid.'; continue; }
        if ($r === 'Tidak Diaudit' && !iso14_can_skip($c, $kind)) {
            $errs[$no] = $kind === 'resertifikasi' ? 'Pada Sertifikasi Ulang semua butir wajib diaudit.' : ($kind === 'transisi' ? 'Butir baru / berubah wajib diaudit pada Audit Transisi.' : 'Butir wajib setiap surveillance tidak boleh dinyatakan Tidak Diaudit pada jenis audit ini.');
            continue;
        }
        if (in_array($r, ISO14_NEED_NOTE, true) && $ev === '') {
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
                $pdo->prepare('UPDATE audit_iso14001_items SET result = ?, evidence = ?, assessed_by = ?, assessed_at = ? WHERE audit_id = ? AND criterion = ?')
                    ->execute([$rv, $evv, $uid, $now, $auditId, $no]);
            } else {
                $pdo->prepare('INSERT INTO audit_iso14001_items (audit_id, criterion, result, evidence, assessed_by, assessed_at) VALUES (?,?,?,?,?,?)')
                    ->execute([$auditId, $no, $rv, $evv, $uid, $now]);
            }
            $ch['k' . $no] = ['label' => 'Butir ' . $no, 'old' => $old ? iso14_desc($old['result'] ?? null, $old['evidence'] ?? null) : null, 'new' => iso14_desc($rv, $evv)];
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, 'Gagal menyimpan: ' . (defined('APP_DEBUG') && APP_DEBUG ? $e->getMessage() : 'terjadi kesalahan database.'), []];
    }
    audit_log('update', 'audits', $auditId, iso14_code($auditId), 'Checklist ISO 14001 bagian ' . $sec . ': ' . count($todo) . ' butir dinilai / diubah', $ch);
    return [true, 'Bagian disimpan (' . count($todo) . ' butir diperbarui).', []];
}

/** Simpan jenis audit dan data sertifikasi (hanya saat Draft) */
function iso14_save_meta(int $auditId, string $kind, string $body, string $no, string $scope): array
{
    if (!iso14_kind_ok($kind)) return [false, 'Jenis audit tidak valid.'];
    $sess = iso14_session($auditId, true);
    if (!$sess) return [false, 'Sesi audit ISO 14001 tidak dapat dibuat.'];
    if ($sess['status'] === 'Final') return [false, 'Hasil audit sudah Final; data tidak dapat diubah.'];
    $body = mb_substr(trim($body), 0, 190); $no = mb_substr(trim($no), 0, 120); $scope = mb_substr(trim($scope), 0, 2000);
    if ($kind === 'resertifikasi' || $kind === 'transisi') {   // Sertifikasi Ulang: semua butir wajib; Audit Transisi: butir baru / berubah wajib
        $crit = iso14_criteria(); $n = 0;
        foreach (iso14_items($auditId) as $no2 => $it) {
            if (($it['result'] ?? '') !== 'Tidak Diaudit' || !isset($crit[$no2])) continue;
            if ($kind === 'resertifikasi' || $crit[$no2]['new']) $n++;
        }
        if ($n > 0) return [false, 'Tidak dapat memilih ' . ISO14_KINDS[$kind] . ': ' . $n . ' butir yang wajib diaudit masih bertanda Tidak Diaudit. Nilai ulang butir itu dulu.'];
    }
    $before = [$sess['kind'], (string)$sess['cert_body'], (string)$sess['cert_no'], (string)$sess['cert_scope']];
    if ($before === [$kind, $body, $no, $scope]) return [true, 'Tidak ada perubahan.'];
    db()->prepare('UPDATE audit_iso14001 SET kind = ?, cert_body = ?, cert_no = ?, cert_scope = ? WHERE audit_id = ?')
        ->execute([$kind, $body !== '' ? $body : null, $no !== '' ? $no : null, $scope !== '' ? $scope : null, $auditId]);
    audit_log('update', 'audits', $auditId, iso14_code($auditId), 'Data audit ISO 14001 diubah', [
        'iso_kind' => ['label' => 'Jenis audit', 'old' => ISO14_KINDS[$sess['kind']] ?? $sess['kind'], 'new' => ISO14_KINDS[$kind]],
        'iso_body' => ['label' => 'Lembaga sertifikasi', 'old' => (string)$sess['cert_body'], 'new' => $body],
        'iso_no'   => ['label' => 'Nomor sertifikat', 'old' => (string)$sess['cert_no'], 'new' => $no],
    ]);
    return [true, 'Data audit disimpan.'];
}

/**
 * Buat temuan (modul Temuan Audit) dari butir yang belum punya temuan.
 * $only = nomor butir tertentu (boleh Minor NC / Mayor NC / OFI), atau null untuk semua NC (OFI tidak ikut massal).
 * Mayor NC menjadi "Major NC", Minor NC menjadi "Minor NC", OFI menjadi "OFI".
 */
function iso14_make_findings(int $auditId, ?array $only = null): array
{
    $items = iso14_items($auditId);
    $crit = iso14_criteria();
    $linked = iso14_findings_of($items);
    $pdo = db(); $made = []; $year = date('Y');
    $pdo->beginTransaction();
    try {
        foreach ($items as $no => $it) {
            if (!isset($crit[$no])) continue;
            $r = (string)$it['result'];
            if ($only === null) { if (!in_array($r, ISO14_NC, true)) continue; }
            else { if (!in_array($no, $only, true) || !in_array($r, ISO14_FINDING, true)) continue; }
            if ($it['finding_id'] && isset($linked[(int)$it['finding_id']])) continue;   // sudah punya temuan yang masih ada
            $c = $crit[$no];
            $grade = ISO14_GRADE[$r];
            $desc = '[Audit ISO 14001, butir ' . $no . ', ' . $r . '] ' . $c['text'] . "\n\nUraian temuan: " . trim((string)$it['evidence']);
            $pdo->prepare('INSERT INTO findings (audit_id, clause, grade, description, status) VALUES (?,?,?,?,?)')
                ->execute([$auditId, mb_substr('ISO 14001 ' . $no, 0, 190), $grade, $desc, 'Open']);
            $fid = (int)$pdo->lastInsertId();
            $code = sprintf('NC-%s-%04d', $year, $fid);
            $pdo->prepare('UPDATE findings SET code = ? WHERE id = ?')->execute([$code, $fid]);
            $pdo->prepare('UPDATE audit_iso14001_items SET finding_id = ? WHERE id = ?')->execute([$fid, (int)$it['id']]);
            $made[] = [$no, $fid, $code, $grade];
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, 'Gagal membuat temuan: ' . (defined('APP_DEBUG') && APP_DEBUG ? $e->getMessage() : 'terjadi kesalahan database.'), 0];
    }
    foreach ($made as [$no, $fid, $code, $grade])
        audit_log('create', 'findings', $fid, $code, 'Dibuat dari checklist Audit ISO 14001, butir ' . $no, [
            'clause' => ['label' => 'Klausul', 'new' => 'ISO 14001 ' . $no],
            'grade'  => ['label' => 'Klasifikasi', 'new' => $grade],
        ]);
    if (!$made) return [true, 'Tidak ada ketidaksesuaian baru yang perlu dibuatkan temuan.', 0];
    return [true, count($made) . ' temuan dibuat di modul Temuan Audit (status Open). Lengkapi PIC dan target penyelesaian di sana.', count($made)];
}

/** Finalkan hasil: semua butir harus sudah dinilai */
function iso14_finalize(int $auditId): array
{
    $sess = iso14_session($auditId, true);
    if (!$sess) return [false, 'Sesi audit ISO 14001 tidak dapat dibuat.'];
    if ($sess['status'] === 'Final') return [false, 'Hasil audit sudah Final.'];
    $score = iso14_score(iso14_items($auditId));
    $t = $score['total'];
    if ($t['pending'] > 0) return [false, 'Belum bisa difinalkan: ' . $t['pending'] . ' butir belum dinilai.'];
    $v = iso14_verdict($t, (string)$sess['kind']);
    db()->prepare("UPDATE audit_iso14001 SET status = 'Final', finalized_at = ?, finalized_by = ? WHERE audit_id = ?")
        ->execute([date('Y-m-d H:i:s'), (int)(user()['id'] ?? 0) ?: null, $auditId]);
    audit_log('status', 'audits', $auditId, iso14_code($auditId), 'Hasil audit ISO 14001 difinalkan: ' . $v['label'],
        ['iso_status' => ['label' => 'Status hasil ISO 14001', 'old' => 'Draft', 'new' => 'Final'], 'iso_pct' => ['label' => 'Tingkat kesesuaian', 'new' => iso14_pct_fmt($t['pct10'])]]);
    return [true, 'Hasil audit difinalkan: ' . $v['label'] . '.'];
}

/** Buka kembali hasil Final (alasan wajib, tercatat di jejak audit) */
function iso14_reopen(int $auditId, string $reason): array
{
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) return [false, 'Alasan membuka kembali wajib diisi (minimal 5 karakter).'];
    $sess = iso14_session($auditId);
    if (!$sess || $sess['status'] !== 'Final') return [false, 'Hasil audit belum Final.'];
    db()->prepare("UPDATE audit_iso14001 SET status = 'Draft', finalized_at = NULL, finalized_by = NULL WHERE audit_id = ?")->execute([$auditId]);
    audit_log('status', 'audits', $auditId, iso14_code($auditId), 'Hasil audit ISO 14001 dibuka kembali: ' . mb_strimwidth($reason, 0, 200, '…'),
        ['iso_status' => ['label' => 'Status hasil ISO 14001', 'old' => 'Final', 'new' => 'Draft'], 'iso_reason' => ['label' => 'Alasan', 'new' => mb_substr($reason, 0, 500)]]);
    return [true, 'Hasil audit dibuka kembali (Draft). Final ulang setelah perbaikan selesai.'];
}

// ---------------------------------------------------------------- tampilan

/** Lencana hasil penilaian satu butir */
function iso14_result_badge(?string $r): string
{
    static $tone = ['Sesuai' => 'green', 'OFI' => 'blue', 'Minor NC' => 'amber', 'Mayor NC' => 'red', 'Tidak Berlaku' => 'gray', 'Tidak Diaudit' => 'gray'];
    if ($r === null || $r === '') return '<span class="muted">Belum dinilai</span>';
    return '<span class="badge b-' . ($tone[$r] ?? 'gray') . '">' . e($r) . '</span>';
}
