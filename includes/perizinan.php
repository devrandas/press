<?php
/**
 * Register Perizinan & Sertifikasi perusahaan: NIB, perizinan berusaha, SLO, izin / persetujuan limbah B3, persetujuan lingkungan,
 * sertifikat SMK3, ISO 9001 / 14001 / 45001, dan izin lain, lengkap dengan masa berlaku, penanggung jawab, berkas scan, dan pengingat
 * kedaluwarsa. Mendukung ISO 45001 6.1.3 / 9.1.2 (bukti pemenuhan persyaratan hukum) dan dapat ditautkan dari Kewajiban Hukum (regulasi.php).
 *
 * Tabel:
 *   company_permits : register izin / sertifikat (modul di modules.json). validity_status DIHITUNG (izn_status), bukan diisi di form.
 *                     Berkas scan dikelola di izin_berkas.php (uploads/perizinan, nama acak, SHA-256 dicatat).
 *
 * Status: Berlaku | Segera Berakhir (<= remind_days hari; bawaan PERIZINAN_WARN_DAYS = 90, sesuaikan per izin karena lama proses
 * perpanjangan berbeda-beda) | Kedaluwarsa. Izin bertanda "Berlaku Selama Kegiatan Usaha" (mis. NIB) tidak punya tanggal berakhir.
 * Catatan status data: Aktif | Digantikan | Dicabut | Tidak Digunakan; selain Aktif, tidak dipantau masa berlakunya.
 * Riwayat perpanjangan = Jejak Audit (setiap perubahan nomor / tanggal tercatat). Izin pihak ketiga pengelola limbah B3
 * dikelola terpisah di Limbah B3 > Izin Pengangkut / Pengolah / Pemanfaat.
 * Skema dibuat otomatis (izn_ensure_schema) atau jalankan migrate_perizinan.sql bila user MySQL tak punya hak CREATE.
 */

const IZN_TYPES = [
    'NIB (Nomor Induk Berusaha)',
    'Perizinan Berusaha (Sertifikat Standar / Izin)',
    'SLO (Sertifikat / Surat Laik Operasi)',
    'Izin / Persetujuan Limbah B3',
    'Persetujuan Lingkungan / Persetujuan Teknis',
    'Sertifikat SMK3',
    'ISO 9001 (Manajemen Mutu)',
    'ISO 14001 (Manajemen Lingkungan)',
    'ISO 45001 (Manajemen K3)',
    'Sertifikasi / Izin Lainnya',
];
/** Jenis utama yang diperiksa kelengkapannya di papan (informasi, bukan kewajiban: tidak semua usaha memerlukannya) */
const IZN_CORE  = ['NIB (Nomor Induk Berusaha)', 'SLO (Sertifikat / Surat Laik Operasi)', 'Izin / Persetujuan Limbah B3', 'Sertifikat SMK3', 'ISO 9001 (Manajemen Mutu)', 'ISO 14001 (Manajemen Lingkungan)', 'ISO 45001 (Manajemen K3)'];
const IZN_VALIDITY = ['Ada Masa Berlaku', 'Berlaku Selama Kegiatan Usaha'];
const IZN_RECORD   = ['Aktif', 'Digantikan', 'Dicabut', 'Tidak Digunakan'];
const IZN_RENEWAL  = ['Belum Diproses', 'Sedang Diproses'];
const IZN_EXT      = ['pdf', 'png', 'jpg', 'jpeg', 'doc', 'docx'];

function izn_tables(): array { return ['company_permits']; }
function izn_warn_days(): int { return max(0, (int)env('PERIZINAN_WARN_DAYS', 90)); }
function izn_remind_days(array $p): int { return isset($p['remind_days']) && $p['remind_days'] !== '' && $p['remind_days'] !== null ? max(0, (int)$p['remind_days']) : izn_warn_days(); }

// ---------------------------------------------------------------- skema

function izn_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `company_permits` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `title` VARCHAR(190) NULL,
  `doc_type` VARCHAR(80) NULL,
  `doc_no` VARCHAR(190) NULL,
  `issuer` VARCHAR(190) NULL,
  `scope` TEXT NULL,
  `legal_basis` VARCHAR(255) NULL,
  `issue_date` DATE NULL,
  `validity` VARCHAR(40) NULL DEFAULT 'Ada Masa Berlaku',
  `expiry_date` DATE NULL,
  `remind_days` INT NULL,
  `audit_date` DATE NULL,
  `owner_id` INT NULL,
  `department_id` INT NULL,
  `renewal_status` VARCHAR(30) NULL DEFAULT 'Belum Diproses',
  `record_status` VARCHAR(30) NULL DEFAULT 'Aktif',
  `validity_status` VARCHAR(30) NULL,
  `file_stored` VARCHAR(64) NULL,
  `file_orig` VARCHAR(190) NULL,
  `file_size` INT NULL,
  `file_sha256` CHAR(64) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_cpm_expiry` (`record_status`, `expiry_date`),
  KEY `k_cpm_type` (`doc_type`),
  CONSTRAINT fk_cpm_owner FOREIGN KEY (`owner_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cpm_dept FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

function izn_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_izn_schema_v1'])) {
            foreach (izn_ddl() as $sql) db()->exec($sql);
            $_SESSION['_izn_schema_v1'] = 1;
        }
        if (($_SESSION['_izn_day'] ?? '') !== date('Y-m-d')) {   // Segera Berakhir / Kedaluwarsa bergantung tanggal hari ini
            izn_sync_all();
            $_SESSION['_izn_day'] = date('Y-m-d');
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES perizinan schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function izn_ready(): bool { return izn_ensure_schema(); }

function izn_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function izn_v(string $sql, array $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetchColumn(); }

// ---------------------------------------------------------------- status

/** Status masa berlaku dari kolom data. Catatan selain Aktif mengembalikan status catatannya. */
function izn_status(array $p, ?string $today = null): string
{
    $today = $today ?? date('Y-m-d');
    $rs = (string)($p['record_status'] ?? '') ?: 'Aktif';
    if ($rs !== 'Aktif') return $rs;
    $exp = (string)($p['expiry_date'] ?? '');
    if (($p['validity'] ?? '') === 'Berlaku Selama Kegiatan Usaha' || $exp === '') return 'Berlaku';
    if ($exp < $today) return 'Kedaluwarsa';
    if ($exp <= date('Y-m-d', strtotime($today . ' +' . izn_remind_days($p) . ' days'))) return 'Segera Berakhir';
    return 'Berlaku';
}

/** Sisa hari sampai berakhir (negatif = sudah lewat); null bila tanpa tanggal berakhir */
function izn_days_left(?string $expiry, ?string $today = null): ?int
{
    if (!$expiry) return null;
    $a = new DateTime($today ?? date('Y-m-d')); $b = new DateTime($expiry);
    return (int)$a->diff($b)->format('%r%a');
}

function izn_days_text(?int $d): string
{
    if ($d === null) return 'tanpa batas waktu';
    if ($d === 0) return 'berakhir hari ini';
    return $d > 0 ? $d . ' hari lagi' : 'lewat ' . abs($d) . ' hari';
}

function izn_sync(int $id): void
{
    if ($id < 1) return;
    $p = izn_q('SELECT id, record_status, validity, expiry_date, remind_days FROM company_permits WHERE id = ?', [$id])[0] ?? null;
    if (!$p) return;
    db()->prepare('UPDATE company_permits SET validity_status = ? WHERE id = ?')->execute([izn_status($p), $id]);
}
function izn_sync_all(): void
{
    foreach (db()->query('SELECT id FROM company_permits WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $i) izn_sync((int)$i);
}
function izn_after_change(string $table, int $id, ?array $before = null): void
{
    if ($table !== 'company_permits' || !izn_ensure_schema()) return;
    try { izn_sync($id); } catch (Throwable $e) { error_log('QHSES izn_after_change: ' . $e->getMessage()); }
}

// ---------------------------------------------------------------- sebelum simpan, validasi, hapus

function izn_before_save(string $table, array &$d, ?int $id): void
{
    if ($table !== 'company_permits') return;
    if (empty($d['validity'])) $d['validity'] = 'Ada Masa Berlaku';
    if (empty($d['record_status'])) $d['record_status'] = 'Aktif';
    if (empty($d['renewal_status'])) $d['renewal_status'] = 'Belum Diproses';
    if ($d['validity'] === 'Berlaku Selama Kegiatan Usaha') $d['expiry_date'] = null;
    // izin diperpanjang (tanggal berakhir bergeser ke depan): status perpanjangan kembali Belum Diproses
    if ($id) {
        $old = izn_v('SELECT expiry_date FROM company_permits WHERE id = ?', [$id]);
        if ($old && !empty($d['expiry_date']) && (string)$d['expiry_date'] > (string)$old && ($d['renewal_status'] ?? '') === 'Sedang Diproses') $d['renewal_status'] = 'Belum Diproses';
    }
    $d['validity_status'] = izn_status($d);
}

function izn_validate(string $t, array $d, ?array $before): array
{
    $e = [];
    $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    $bid = (int)($before['id'] ?? 0);
    if ($t !== 'company_permits') return $e;
    if (($d['validity'] ?? 'Ada Masa Berlaku') === 'Ada Masa Berlaku' && ($d['record_status'] ?? 'Aktif') === 'Aktif' && $blank('expiry_date'))
        $e['expiry_date'] = 'Isi tanggal berakhir, atau pilih "Berlaku Selama Kegiatan Usaha" bila izin ini tidak punya masa berlaku.';
    if (!$blank('issue_date') && !$blank('expiry_date') && (string)$d['expiry_date'] < (string)$d['issue_date'])
        $e['expiry_date'] = 'Tanggal berakhir tidak boleh sebelum tanggal terbit.';
    if (!$blank('remind_days') && ((int)$d['remind_days'] < 0 || (int)$d['remind_days'] > 730)) $e['remind_days'] = 'Pengingat 0 sampai 730 hari.';
    if (!$blank('doc_no') && !$blank('doc_type') && ($d['record_status'] ?? 'Aktif') === 'Aktif'
        && izn_v("SELECT COUNT(*) FROM company_permits WHERE deleted_at IS NULL AND record_status = 'Aktif' AND id <> ? AND doc_type = ? AND LOWER(TRIM(doc_no)) = LOWER(TRIM(?))", [$bid, (string)$d['doc_type'], (string)$d['doc_no']]))
        $e['doc_no'] = 'Nomor ini sudah terdaftar aktif pada jenis yang sama. Bila ini perpanjangan, ubah data yang lama; bila izin lama diganti, ubah catatan lamanya menjadi Digantikan.';
    return $e;
}

function izn_delete_block(string $t, int $id): ?string
{
    if ($t !== 'company_permits') return null;
    try {
        $n = (int)izn_v('SELECT COUNT(*) FROM reg_obligations WHERE permit_id = ? AND deleted_at IS NULL', [$id]);
        if ($n > 0) return 'Izin / sertifikat ini ditautkan ke ' . $n . ' kewajiban hukum. Lepaskan tautannya di Kewajiban Hukum lebih dulu, atau ubah catatan menjadi Digantikan / Tidak Digunakan.';
    } catch (Throwable $e) { /* tabel kewajiban belum ada */ }
    return null;
}

// ---------------------------------------------------------------- pembaca data

function izn_fetch(int $id): ?array
{
    return izn_q('SELECT p.*, e.name AS owner_name, d.name AS dept_name FROM company_permits p LEFT JOIN employees e ON e.id = p.owner_id LEFT JOIN departments d ON d.id = p.department_id
        WHERE p.id = ? AND p.deleted_at IS NULL', [$id])[0] ?? null;
}
/** Kewajiban hukum yang menautkan izin ini sebagai bukti */
function izn_linked_obligations(int $id): array
{
    try {
        return izn_q('SELECT o.id, o.code, o.clause, o.compliance, r.number AS reg_number, r.title AS reg_title FROM reg_obligations o LEFT JOIN regulations r ON r.id = o.regulation_id
            WHERE o.permit_id = ? AND o.deleted_at IS NULL ORDER BY o.id', [$id]);
    } catch (Throwable $e) { return []; }
}

// ---------------------------------------------------------------- dashboard & pengingat

function izn_stats(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;
    if (!izn_ensure_schema()) return [];
    $one = fn(string $sql, array $p = []): int => (int)izn_v($sql, $p);
    $on = "deleted_at IS NULL AND record_status = 'Aktif'";
    return $cache = [
        'active'   => $one("SELECT COUNT(*) FROM company_permits WHERE $on"),
        'expired'  => $one("SELECT COUNT(*) FROM company_permits WHERE $on AND validity_status = 'Kedaluwarsa'"),
        'soon'     => $one("SELECT COUNT(*) FROM company_permits WHERE $on AND validity_status = 'Segera Berakhir'"),
        'no_file'  => $one("SELECT COUNT(*) FROM company_permits WHERE $on AND file_stored IS NULL"),
        'no_owner' => $one("SELECT COUNT(*) FROM company_permits WHERE $on AND owner_id IS NULL"),
        'audit_due' => $one("SELECT COUNT(*) FROM company_permits WHERE $on AND audit_date IS NOT NULL AND audit_date <= ?", [date('Y-m-d', strtotime('+' . izn_warn_days() . ' days'))]),
        'renewing' => $one("SELECT COUNT(*) FROM company_permits WHERE $on AND validity_status IN ('Kedaluwarsa', 'Segera Berakhir') AND renewal_status = 'Sedang Diproses'"),
        'core_missing' => count(izn_core_missing()),
        'warn_days' => izn_warn_days(),
    ];
}

/** Jenis utama yang belum punya catatan Aktif (informasi: abaikan bila tidak berlaku bagi usaha Anda) */
function izn_core_missing(): array
{
    $have = izn_q("SELECT DISTINCT doc_type FROM company_permits WHERE deleted_at IS NULL AND record_status = 'Aktif'");
    $have = array_column($have, 'doc_type');
    return array_values(array_diff(IZN_CORE, $have));
}

function izn_overview(): array
{
    $on = "p.deleted_at IS NULL AND p.record_status = 'Aktif'";
    return [
        'attention' => izn_q("SELECT p.id, p.code, p.title, p.doc_type, p.doc_no, p.expiry_date, p.validity_status, p.renewal_status, p.file_stored, e.name AS owner_name
            FROM company_permits p LEFT JOIN employees e ON e.id = p.owner_id
            WHERE $on AND p.validity_status IN ('Kedaluwarsa', 'Segera Berakhir') ORDER BY FIELD(p.validity_status, 'Kedaluwarsa', 'Segera Berakhir'), p.expiry_date, p.id"),
        'audits' => izn_q("SELECT p.id, p.code, p.title, p.doc_type, p.audit_date, e.name AS owner_name FROM company_permits p LEFT JOIN employees e ON e.id = p.owner_id
            WHERE $on AND p.audit_date IS NOT NULL AND p.audit_date <= ? ORDER BY p.audit_date", [date('Y-m-d', strtotime('+' . izn_warn_days() . ' days'))]),
        'all' => izn_q("SELECT p.id, p.code, p.title, p.doc_type, p.doc_no, p.issuer, p.issue_date, p.expiry_date, p.validity, p.validity_status, p.renewal_status, p.file_stored, p.audit_date, e.name AS owner_name
            FROM company_permits p LEFT JOIN employees e ON e.id = p.owner_id WHERE $on ORDER BY FIELD(p.doc_type, " . implode(',', array_map(fn($t) => db()->quote($t), IZN_TYPES)) . "), p.expiry_date IS NULL, p.expiry_date, p.id"),
        'core_missing' => izn_core_missing(),
    ];
}

function izn_register_rows(bool $activeOnly = true): array
{
    return izn_q('SELECT p.*, e.name AS owner_name, d.name AS dept_name FROM company_permits p LEFT JOIN employees e ON e.id = p.owner_id LEFT JOIN departments d ON d.id = p.department_id
        WHERE p.deleted_at IS NULL' . ($activeOnly ? " AND p.record_status = 'Aktif'" : '') . ' ORDER BY p.doc_type, p.expiry_date IS NULL, p.expiry_date, p.id');
}

/** Pengingat untuk dashboard (format sama dengan reminders() di bootstrap.php) */
function izn_reminders(): array
{
    if (!can_write() || !izn_ensure_schema()) return [];
    $out = [];
    try {
        foreach (izn_q("SELECT id, code, title, doc_type, expiry_date, validity_status, renewal_status FROM company_permits
            WHERE deleted_at IS NULL AND record_status = 'Aktif' AND validity_status IN ('Kedaluwarsa', 'Segera Berakhir') ORDER BY expiry_date") as $r) {
            $left = izn_days_text(izn_days_left($r['expiry_date']));
            $proc = $r['renewal_status'] === 'Sedang Diproses' ? ' · perpanjangan sedang diproses' : '';
            $href = 'izin_berkas.php?id=' . (int)$r['id'];
            $out[] = $r['validity_status'] === 'Kedaluwarsa'
                ? ['lvl' => 'red', 'title' => 'Izin / sertifikat kedaluwarsa · ' . $r['code'], 'sub' => $r['title'] . ' (' . $left . ')' . $proc . ': tanpa izin berlaku, kegiatan terkait berisiko melanggar', 'date' => $r['expiry_date'], 'href' => $href]
                : ['lvl' => 'amber', 'title' => 'Izin / sertifikat segera berakhir · ' . $r['code'], 'sub' => $r['title'] . ' (' . $left . ')' . $proc, 'date' => $r['expiry_date'], 'href' => $href];
        }
        foreach (izn_q("SELECT id, code, title, audit_date FROM company_permits WHERE deleted_at IS NULL AND record_status = 'Aktif' AND audit_date IS NOT NULL AND audit_date <= ? ORDER BY audit_date",
            [date('Y-m-d', strtotime('+' . izn_warn_days() . ' days'))]) as $r)
            $out[] = ['lvl' => $r['audit_date'] < date('Y-m-d') ? 'red' : 'amber', 'title' => ($r['audit_date'] < date('Y-m-d') ? 'Audit surveilans / evaluasi terlewat · ' : 'Audit surveilans / evaluasi mendekat · ') . $r['code'],
                      'sub' => $r['title'], 'date' => $r['audit_date'], 'href' => 'izin_berkas.php?id=' . (int)$r['id']];
        $st = izn_stats();
        if (($st['no_file'] ?? 0) > 0) $out[] = ['lvl' => 'amber', 'title' => $st['no_file'] . ' izin / sertifikat belum dilampiri berkas scan', 'sub' => 'Unggah salinan sebagai bukti pemenuhan (ISO 45001 9.1.2)', 'date' => null, 'href' => 'izin.php#semua'];
    } catch (Throwable $e) { error_log('QHSES izn_reminders: ' . $e->getMessage()); }
    return $out;
}
