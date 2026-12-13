<?php
/**
 * Audit SMK3 (PP No. 50 Tahun 2012 Lampiran II): checklist 12 elemen / 166 kriteria dan perhitungan tingkat pencapaian.
 *
 * Modul Audit (modules.json, tabel `audits`) tetap mencatat audit dan temuannya (`findings`). File ini menambahkan:
 *   audit_smk3         satu baris per audit berstandar "SMK3 (PP 50/2012)": tingkat audit (Awal / Transisi / Lanjutan) dan status Draft / Final
 *   audit_smk3_items   hasil penilaian per kriteria: Sesuai / Minor / Mayor / Kritikal / Tidak Berlaku, bukti atau uraian, tautan ke temuan
 * Teks 166 kriteria dan penempatannya pada tiga tingkat (Tabel 1) ada di includes/smk3_data.php (data peraturan, bukan data pengguna).
 *
 * Aturan perhitungan (Lampiran II bagian B dan C; format laporan Lampiran III):
 *   - Cakupan: Tingkat Awal 64 kriteria, Transisi 122 (awal + transisi), Lanjutan 166 (semuanya).
 *   - Tingkat pencapaian = kriteria Sesuai / (kriteria dalam cakupan - kriteria Tidak Berlaku) x 100%.
 *     Kriteria yang belum dinilai ikut sebagai pembagi, sehingga angkanya berstatus sementara sampai semua kriteria dinilai.
 *   - Pita nilai (Tabel 2): 0-59% Kurang, 60-84% Baik, 85-100% Memuaskan. Persen dibulatkan KE BAWAH satu desimal (aritmetika
 *     bilangan bulat) agar 84,96% tidak tampil dan tergolong 85%.
 *   - Bila ada temuan Kritikal atau Mayor, perusahaan dinilai belum berhasil menerapkan SMK3 dan pita Tabel 2 tidak dipakai.
 *   - Hasil yang sudah Final terkunci; membuka kembali butuh alasan dan tercatat di jejak audit.
 * Skema dibuat otomatis (smk3_ensure_schema), atau jalankan migrate_smk3.sql bila user MySQL tidak punya hak CREATE.
 */

const SMK3_STANDARD = 'SMK3 (PP 50/2012)';
const SMK3_LEVELS = [
    'awal'     => ['label' => 'Tingkat Awal',     'total' => 64,  'scope' => ['awal']],
    'transisi' => ['label' => 'Tingkat Transisi', 'total' => 122, 'scope' => ['awal', 'transisi']],
    'lanjutan' => ['label' => 'Tingkat Lanjutan', 'total' => 166, 'scope' => ['awal', 'transisi', 'lanjutan']],
];
const SMK3_LEVEL_SHORT = ['awal' => 'Awal', 'transisi' => 'Transisi', 'lanjutan' => 'Lanjutan'];
const SMK3_RESULTS = ['Sesuai', 'Minor', 'Mayor', 'Kritikal', 'Tidak Berlaku'];
const SMK3_NC = ['Minor', 'Mayor', 'Kritikal'];
const SMK3_NEED_NOTE = ['Minor', 'Mayor', 'Kritikal', 'Tidak Berlaku'];   // wajib disertai uraian / alasan (Lampiran III butir 9 dan 10)

function smk3_tables(): array { return ['audit_smk3', 'audit_smk3_items']; }

// ---------------------------------------------------------------- skema

function smk3_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `audit_smk3` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `level` VARCHAR(12) NOT NULL DEFAULT 'lanjutan',
  `status` VARCHAR(12) NOT NULL DEFAULT 'Draft',
  `finalized_at` DATETIME NULL,
  `finalized_by` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_smk3_audit` (`audit_id`),
  CONSTRAINT fk_audit_smk3_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `audit_smk3_items` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `criterion` VARCHAR(8) NOT NULL,
  `result` VARCHAR(14) NULL,
  `evidence` TEXT NULL,
  `finding_id` INT NULL,
  `assessed_by` INT NULL,
  `assessed_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_smk3_item` (`audit_id`, `criterion`),
  KEY `k_smk3_item_finding` (`finding_id`),
  CONSTRAINT fk_smk3_item_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE,
  CONSTRAINT fk_smk3_item_finding FOREIGN KEY (`finding_id`) REFERENCES `findings`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

/** Tabel siap? Membuat tabel bila belum ada (butuh hak CREATE). Kegagalan tidak memblokir aplikasi. */
function smk3_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_smk3_schema'])) {
            foreach (smk3_ddl() as $sql) db()->exec($sql);
            $_SESSION['_smk3_schema'] = 1;
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES smk3 schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function smk3_ready(): bool { return smk3_ensure_schema(); }

// ---------------------------------------------------------------- data kriteria

function smk3_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }

/** Struktur bersarang elemen > sub-elemen > kriteria (lihat smk3_data.php) */
function smk3_data(): array
{
    static $d = null;
    if ($d === null) $d = require __DIR__ . '/smk3_data.php';
    return $d;
}

/** Peta datar: nomor kriteria => detail, dalam urutan peraturan */
function smk3_criteria(): array
{
    static $m = null;
    if ($m === null) {
        $m = [];
        foreach (smk3_data() as $en => $e) {
            foreach ($e['subs'] as $sn => $s) {
                foreach ($s['items'] as $it) {
                    $m[$it[0]] = ['no' => $it[0], 'el' => (int)$en, 'el_name' => $e['name'], 'sub' => (string)$sn, 'sub_name' => $s['name'], 'text' => $it[1], 'level' => $it[2]];
                }
            }
        }
    }
    return $m;
}

function smk3_level_ok(string $level): bool { return isset(SMK3_LEVELS[$level]); }

/** Kriteria yang masuk cakupan sebuah tingkat audit */
function smk3_scope(string $level): array
{
    $lv = SMK3_LEVELS[$level]['scope'] ?? SMK3_LEVELS['lanjutan']['scope'];
    return array_filter(smk3_criteria(), fn($c) => in_array($c['level'], $lv, true));
}

// ---------------------------------------------------------------- pembaca data

function smk3_audit(int $auditId): ?array
{
    $r = smk3_q('SELECT * FROM audits WHERE id = ? AND deleted_at IS NULL', [$auditId]);
    return $r[0] ?? null;
}
function smk3_is_smk3_audit(array $audit): bool { return (string)($audit['standard'] ?? '') === SMK3_STANDARD; }

/** Baris audit_smk3 untuk sebuah audit; $create = true membuatnya (tingkat Lanjutan, Draft) bila belum ada */
function smk3_session(int $auditId, bool $create = false): ?array
{
    $r = smk3_q('SELECT * FROM audit_smk3 WHERE audit_id = ?', [$auditId]);
    if ($r) return $r[0];
    if (!$create) return null;
    db()->prepare('INSERT IGNORE INTO audit_smk3 (audit_id) VALUES (?)')->execute([$auditId]);
    $r = smk3_q('SELECT * FROM audit_smk3 WHERE audit_id = ?', [$auditId]);
    return $r[0] ?? null;
}

/** Hasil penilaian tersimpan: nomor kriteria => baris */
function smk3_items(int $auditId): array
{
    $out = [];
    foreach (smk3_q('SELECT * FROM audit_smk3_items WHERE audit_id = ?', [$auditId]) as $r) $out[$r['criterion']] = $r;
    return $out;
}

function smk3_user_name(?int $userId): string
{
    if (!$userId) return '—';
    $r = smk3_q('SELECT name FROM users WHERE id = ?', [$userId]);
    return $r ? (string)$r[0]['name'] : '—';
}

/** Temuan tertaut yang masih ada (belum dihapus): id => baris */
function smk3_findings_of(array $items): array
{
    $ids = array_values(array_unique(array_filter(array_map(fn($i) => (int)($i['finding_id'] ?? 0), $items))));
    if (!$ids) return [];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $out = [];
    foreach (smk3_q("SELECT id, code, grade, status, due_date FROM findings WHERE deleted_at IS NULL AND id IN ($ph)", $ids) as $r) $out[(int)$r['id']] = $r;
    return $out;
}

// ---------------------------------------------------------------- perhitungan

function smk3_pct_fmt(?int $tenths): string
{
    return $tenths === null ? '—' : number_format($tenths / 10, 1, ',', '.') . '%';
}

/**
 * Hitung capaian untuk tingkat tertentu.
 * Hasil: ['total' => blok keseluruhan, 'el' => [no elemen => blok], 'lv' => [awal|transisi|lanjutan => blok]]
 * Blok: total (dalam cakupan), dinilai, sesuai, minor, mayor, kritikal, na, applicable, nc, pending, pct10 (persen x10, dibulatkan ke bawah, null bila tak ada pembagi), pct
 */
function smk3_score(string $level, array $items): array
{
    $blank = ['total' => 0, 'dinilai' => 0, 'sesuai' => 0, 'minor' => 0, 'mayor' => 0, 'kritikal' => 0, 'na' => 0];
    $add = function (array &$b, ?string $r): void {
        $b['total']++;
        if ($r === null || $r === '') return;
        $b['dinilai']++;
        if ($r === 'Sesuai') $b['sesuai']++;
        elseif ($r === 'Minor') $b['minor']++;
        elseif ($r === 'Mayor') $b['mayor']++;
        elseif ($r === 'Kritikal') $b['kritikal']++;
        elseif ($r === 'Tidak Berlaku') $b['na']++;
    };
    $tot = $blank; $el = []; $lv = ['awal' => $blank, 'transisi' => $blank, 'lanjutan' => $blank];
    foreach (array_keys(smk3_data()) as $en) $el[(int)$en] = $blank;
    foreach (smk3_scope($level) as $no => $c) {
        $r = $items[$no]['result'] ?? null;
        $add($tot, $r);
        $add($el[$c['el']], $r);
        $add($lv[$c['level']], $r);
    }
    $fin = function (array $b): array {
        $b['applicable'] = $b['total'] - $b['na'];
        $b['nc'] = $b['minor'] + $b['mayor'] + $b['kritikal'];
        $b['pending'] = $b['total'] - $b['dinilai'];
        $b['pct10'] = $b['applicable'] > 0 ? intdiv($b['sesuai'] * 1000, $b['applicable']) : null;   // bilangan bulat: tanpa galat pembulatan float
        $b['pct'] = $b['pct10'] === null ? null : $b['pct10'] / 10;
        return $b;
    };
    $tot = $fin($tot);
    foreach ($el as $k => $b) $el[$k] = $fin($b);
    foreach ($lv as $k => $b) $lv[$k] = $fin($b);
    return ['total' => $tot, 'el' => $el, 'lv' => $lv];
}

/** Nada warna persen (bilah elemen): >= 85 hijau, >= 60 kuning, lainnya merah */
function smk3_tone(?int $pct10): string
{
    if ($pct10 === null) return 'gray';
    return $pct10 >= 850 ? 'green' : ($pct10 >= 600 ? 'amber' : 'red');
}

/** Putusan keseluruhan menurut Lampiran II bagian C. Kritikal / Mayor => belum berhasil; selain itu pita Tabel 2. */
function smk3_verdict(array $t): array
{
    $v = ['label' => 'Belum dinilai', 'tone' => 'gray', 'band' => null, 'blocked' => false, 'provisional' => $t['pending'] > 0, 'note' => 'Belum ada kriteria yang dinilai.'];
    if ($t['dinilai'] === 0 || $t['pct10'] === null) return $v;
    if ($t['mayor'] + $t['kritikal'] > 0) {
        $v['label'] = 'Belum berhasil menerapkan SMK3'; $v['tone'] = 'red'; $v['blocked'] = true;
        $v['note'] = 'Terdapat temuan ' . ($t['kritikal'] > 0 ? 'Kritikal' : 'Mayor') . '. Menurut PP 50/2012 Lampiran II bagian C, perusahaan dinilai belum berhasil menerapkan SMK3 dan pita Tabel 2 (Kurang / Baik / Memuaskan) tidak dipakai.';
        return $v;
    }
    if ($t['pct10'] < 600) { $v['band'] = 'Kurang'; $v['tone'] = 'red'; }
    elseif ($t['pct10'] < 850) { $v['band'] = 'Baik'; $v['tone'] = 'blue'; }
    else { $v['band'] = 'Memuaskan'; $v['tone'] = 'green'; }
    $v['label'] = 'Tingkat penerapan ' . $v['band'];
    $v['note'] = $v['provisional']
        ? 'Angka sementara: ' . $t['pending'] . ' kriteria belum dinilai dan dihitung belum sesuai.'
        : 'Seluruh kriteria dalam cakupan sudah dinilai.';
    return $v;
}

// ---------------------------------------------------------------- penyimpanan

/** Ringkasan satu penilaian untuk jejak audit */
function smk3_desc(?string $result, ?string $evidence): string
{
    $r = ($result === null || $result === '') ? 'Belum dinilai' : $result;
    $e = trim((string)$evidence);
    return $r . ($e !== '' ? ' — ' . mb_strimwidth($e, 0, 160, '…') : '');
}

function smk3_code(int $auditId): ?string { return audit_code_of('audits', $auditId); }

/**
 * Simpan penilaian satu elemen. Mengembalikan [berhasil, pesan, galat per kriteria].
 * Semua kriteria elemen itu (dalam cakupan) diproses; bila ada satu galat, tidak ada yang disimpan.
 */
function smk3_save_element(int $auditId, int $el, array $res, array $note): array
{
    $sess = smk3_session($auditId, true);
    if (!$sess) return [false, 'Sesi audit SMK3 tidak dapat dibuat.', []];
    if ($sess['status'] === 'Final') return [false, 'Hasil audit sudah Final dan terkunci. Buka kembali dulu untuk mengubahnya.', []];
    $scope = smk3_scope((string)$sess['level']);
    $items = smk3_items($auditId);
    $errs = []; $todo = [];
    foreach ($scope as $no => $c) {
        if ($c['el'] !== $el) continue;
        $r = trim((string)($res[$no] ?? ''));
        $ev = mb_substr(trim((string)($note[$no] ?? '')), 0, 2000);
        if ($r !== '' && !in_array($r, SMK3_RESULTS, true)) { $errs[$no] = 'Hasil penilaian tidak valid.'; continue; }
        if (in_array($r, SMK3_NEED_NOTE, true) && $ev === '') {
            $errs[$no] = $r === 'Tidak Berlaku' ? 'Alasan kriteria tidak berlaku wajib diisi.' : 'Uraian temuan wajib diisi untuk ketidaksesuaian ' . $r . '.';
            continue;
        }
        $old = $items[$no] ?? null;
        $oldR = $old ? (string)($old['result'] ?? '') : '';
        $oldE = $old ? trim((string)($old['evidence'] ?? '')) : '';
        if ($r === $oldR && $ev === $oldE) continue;   // tidak berubah
        $todo[$no] = [$r, $ev, $old];
    }
    if ($errs) return [false, count($errs) . ' kriteria belum lengkap (' . implode(', ', array_slice(array_keys($errs), 0, 6)) . (count($errs) > 6 ? ', …' : '') . '). Perbaiki lalu simpan lagi; tidak ada yang tersimpan.', $errs];
    if (!$todo) return [true, 'Tidak ada perubahan pada elemen ini.', []];

    $pdo = db(); $uid = (int)(user()['id'] ?? 0) ?: null; $now = date('Y-m-d H:i:s'); $ch = [];
    $pdo->beginTransaction();
    try {
        foreach ($todo as $no => [$r, $ev, $old]) {
            $rv = $r === '' ? null : $r; $evv = $ev === '' ? null : $ev;
            if ($old) {
                $pdo->prepare('UPDATE audit_smk3_items SET result = ?, evidence = ?, assessed_by = ?, assessed_at = ? WHERE audit_id = ? AND criterion = ?')
                    ->execute([$rv, $evv, $uid, $now, $auditId, $no]);
            } else {
                $pdo->prepare('INSERT INTO audit_smk3_items (audit_id, criterion, result, evidence, assessed_by, assessed_at) VALUES (?,?,?,?,?,?)')
                    ->execute([$auditId, $no, $rv, $evv, $uid, $now]);
            }
            $ch['k' . $no] = ['label' => 'Kriteria ' . $no, 'old' => $old ? smk3_desc($old['result'] ?? null, $old['evidence'] ?? null) : null, 'new' => smk3_desc($rv, $evv)];
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, 'Gagal menyimpan: ' . (defined('APP_DEBUG') && APP_DEBUG ? $e->getMessage() : 'terjadi kesalahan database.'), []];
    }
    audit_log('update', 'audits', $auditId, smk3_code($auditId), 'Checklist SMK3 elemen ' . $el . ': ' . count($todo) . ' kriteria dinilai / diubah', $ch);
    return [true, 'Elemen ' . $el . ' disimpan (' . count($todo) . ' kriteria diperbarui).', []];
}

/** Ubah tingkat audit (hanya saat Draft) */
function smk3_set_level(int $auditId, string $level): array
{
    if (!smk3_level_ok($level)) return [false, 'Tingkat audit tidak valid.'];
    $sess = smk3_session($auditId, true);
    if (!$sess) return [false, 'Sesi audit SMK3 tidak dapat dibuat.'];
    if ($sess['status'] === 'Final') return [false, 'Hasil audit sudah Final; tingkat tidak dapat diubah.'];
    if ($sess['level'] === $level) return [true, 'Tingkat audit tidak berubah.'];
    db()->prepare('UPDATE audit_smk3 SET level = ? WHERE audit_id = ?')->execute([$level, $auditId]);
    audit_log('update', 'audits', $auditId, smk3_code($auditId), 'Tingkat audit SMK3 diubah', ['smk3_level' => ['label' => 'Tingkat audit SMK3', 'old' => SMK3_LEVELS[$sess['level']]['label'] ?? $sess['level'], 'new' => SMK3_LEVELS[$level]['label']]]);
    return [true, 'Tingkat audit menjadi ' . SMK3_LEVELS[$level]['label'] . ' (' . SMK3_LEVELS[$level]['total'] . ' kriteria). Hasil kriteria di luar cakupan tetap tersimpan tetapi tidak dihitung.'];
}

/**
 * Buat temuan (modul Temuan Audit) dari kriteria berstatus Minor / Mayor / Kritikal yang belum punya temuan.
 * $only = nomor kriteria tertentu, atau null untuk semuanya. Mayor dan Kritikal menjadi "Major NC", Minor menjadi "Minor NC".
 */
function smk3_make_findings(int $auditId, ?array $only = null): array
{
    $sess = smk3_session($auditId);
    $level = $sess ? (string)$sess['level'] : 'lanjutan';
    $scope = smk3_scope($level);
    $items = smk3_items($auditId);
    $linked = smk3_findings_of($items);
    $pdo = db(); $made = []; $year = date('Y');
    $pdo->beginTransaction();
    try {
        foreach ($items as $no => $it) {
            if (!isset($scope[$no]) || !in_array((string)$it['result'], SMK3_NC, true)) continue;
            if ($only !== null && !in_array($no, $only, true)) continue;
            if ($it['finding_id'] && isset($linked[(int)$it['finding_id']])) continue;   // sudah punya temuan yang masih ada
            $c = $scope[$no];
            $grade = $it['result'] === 'Minor' ? 'Minor NC' : 'Major NC';
            $desc = '[Audit SMK3 PP 50/2012, kriteria ' . $no . ', ' . $it['result'] . '] ' . $c['text'] . "\n\nUraian temuan: " . trim((string)$it['evidence']);
            $pdo->prepare('INSERT INTO findings (audit_id, clause, grade, description, status) VALUES (?,?,?,?,?)')
                ->execute([$auditId, mb_substr('SMK3 ' . $no, 0, 190), $grade, $desc, 'Open']);
            $fid = (int)$pdo->lastInsertId();
            $code = sprintf('NC-%s-%04d', $year, $fid);
            $pdo->prepare('UPDATE findings SET code = ? WHERE id = ?')->execute([$code, $fid]);
            $pdo->prepare('UPDATE audit_smk3_items SET finding_id = ? WHERE id = ?')->execute([$fid, (int)$it['id']]);
            $made[] = [$no, $fid, $code, $grade];
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, 'Gagal membuat temuan: ' . (defined('APP_DEBUG') && APP_DEBUG ? $e->getMessage() : 'terjadi kesalahan database.'), 0];
    }
    foreach ($made as [$no, $fid, $code, $grade])
        audit_log('create', 'findings', $fid, $code, 'Dibuat dari checklist Audit SMK3, kriteria ' . $no, [
            'clause' => ['label' => 'Klausul', 'new' => 'SMK3 ' . $no],
            'grade'  => ['label' => 'Klasifikasi', 'new' => $grade],
        ]);
    if (!$made) return [true, 'Tidak ada ketidaksesuaian baru yang perlu dibuatkan temuan.', 0];
    return [true, count($made) . ' temuan dibuat di modul Temuan Audit (status Open). Lengkapi PIC dan target penyelesaian di sana.', count($made)];
}

/** Finalkan hasil: semua kriteria dalam cakupan harus sudah dinilai */
function smk3_finalize(int $auditId): array
{
    $sess = smk3_session($auditId, true);
    if (!$sess) return [false, 'Sesi audit SMK3 tidak dapat dibuat.'];
    if ($sess['status'] === 'Final') return [false, 'Hasil audit sudah Final.'];
    $score = smk3_score((string)$sess['level'], smk3_items($auditId));
    $t = $score['total'];
    if ($t['pending'] > 0) return [false, 'Belum bisa difinalkan: ' . $t['pending'] . ' kriteria dalam cakupan belum dinilai.'];
    $v = smk3_verdict($t);
    db()->prepare("UPDATE audit_smk3 SET status = 'Final', finalized_at = ?, finalized_by = ? WHERE audit_id = ?")
        ->execute([date('Y-m-d H:i:s'), (int)(user()['id'] ?? 0) ?: null, $auditId]);
    audit_log('status', 'audits', $auditId, smk3_code($auditId), 'Hasil audit SMK3 difinalkan: ' . smk3_pct_fmt($t['pct10']) . ' · ' . $v['label'],
        ['smk3_status' => ['label' => 'Status hasil SMK3', 'old' => 'Draft', 'new' => 'Final'], 'smk3_pct' => ['label' => 'Tingkat pencapaian', 'new' => smk3_pct_fmt($t['pct10'])]]);
    return [true, 'Hasil audit difinalkan: ' . smk3_pct_fmt($t['pct10']) . ' · ' . $v['label'] . '.'];
}

/** Buka kembali hasil Final (alasan wajib, tercatat di jejak audit) */
function smk3_reopen(int $auditId, string $reason): array
{
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) return [false, 'Alasan membuka kembali wajib diisi (minimal 5 karakter).'];
    $sess = smk3_session($auditId);
    if (!$sess || $sess['status'] !== 'Final') return [false, 'Hasil audit belum Final.'];
    db()->prepare("UPDATE audit_smk3 SET status = 'Draft', finalized_at = NULL, finalized_by = NULL WHERE audit_id = ?")->execute([$auditId]);
    audit_log('status', 'audits', $auditId, smk3_code($auditId), 'Hasil audit SMK3 dibuka kembali: ' . mb_strimwidth($reason, 0, 200, '…'),
        ['smk3_status' => ['label' => 'Status hasil SMK3', 'old' => 'Final', 'new' => 'Draft'], 'smk3_reason' => ['label' => 'Alasan', 'new' => mb_substr($reason, 0, 500)]]);
    return [true, 'Hasil audit dibuka kembali (Draft). Final ulang setelah perbaikan selesai.'];
}

// ---------------------------------------------------------------- tampilan

/** Lencana hasil penilaian satu kriteria */
function smk3_result_badge(?string $r): string
{
    static $tone = ['Sesuai' => 'green', 'Minor' => 'amber', 'Mayor' => 'red', 'Kritikal' => 'red', 'Tidak Berlaku' => 'gray'];
    if ($r === null || $r === '') return '<span class="muted">Belum dinilai</span>';
    return '<span class="badge b-' . ($tone[$r] ?? 'gray') . '">' . e($r) . '</span>';
}

/** Lencana putusan (Kurang / Baik / Memuaskan / Belum berhasil) */
function smk3_verdict_badge(array $v): string
{
    return '<span class="badge b-' . e($v['tone']) . '">' . e($v['blocked'] ? 'Belum berhasil' : ($v['band'] ?? 'Belum dinilai')) . '</span>';
}
