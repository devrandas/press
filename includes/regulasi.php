<?php
/**
 * Kepatuhan Hukum: register regulasi, daftar kewajiban hukum, dan evaluasi kepatuhan berkala.
 * Acuan: ISO 45001 klausul 6.1.3 (menentukan persyaratan hukum & persyaratan lain, bagaimana berlakunya bagi organisasi,
 * dan memeliharanya tetap mutakhir) dan 9.1.2 (mengevaluasi pemenuhan: frekuensi terencana, tindakan bila belum patuh,
 * pengetahuan atas status kepatuhan, informasi terdokumentasi). Berlaku sama untuk ISO 14001 (6.1.3 / 9.1.2) dan elemen kepatuhan SMK3.
 *
 * Tiga lapis data:
 *   regulations      : peraturan / persyaratan (modul di modules.json). Kolom baru: jenis, status berlaku-dicabut, keberlakuan bagi organisasi
 *                      beserta alasannya, penanggung jawab, sumber, tanggal terakhir dicek pembaruannya. `compliance` DIHITUNG dari kewajiban
 *                      (rg_sync_regulation) bila peraturan sudah punya kewajiban; tanpa kewajiban nilai manual lama dipertahankan.
 *   reg_obligations  : kewajiban hukum per pasal / butir (modul di modules.json): penanggung jawab, bukti yang diperlukan, siklus evaluasi.
 *                      last_eval_date, next_eval_date, compliance, eval_status DIHITUNG dari evaluasi (rg_sync_obligation).
 *   reg_evaluations  : riwayat evaluasi kepatuhan (hanya-tambah dalam praktik): tanggal, metode, evaluator, hasil, bukti, berkas, temuan,
 *                      tindak lanjut, tautan CAPA. BUKAN modul CRUD generik: dikelola di regulasi_eval.php. Evaluasi terbaru = Terkini.
 *
 * Siklus evaluasi (frequency_months) adalah KEBIJAKAN INTERNAL, bukan angka hukum: ISO 9.1.2 meminta frekuensi yang ditetapkan organisasi.
 * Daftar awal (rg_starter) hanyalah USULAN untuk dikaji: nomor, status berlaku, dan penerapannya wajib diverifikasi ke JDIH / ahli hukum / ahli K3.
 * Skema dibuat otomatis (rg_ensure_schema) atau jalankan migrate_regulasi.sql bila user MySQL tak punya hak CREATE / ALTER.
 */

const RG_TYPES    = ['Undang-Undang / Perppu', 'Peraturan Pemerintah', 'Peraturan Presiden', 'Peraturan / Keputusan Menteri', 'Peraturan Daerah / Kepala Daerah', 'SNI / Standar', 'Persyaratan Lain (kontrak, pelanggan, kode praktik)'];
const RG_RESULTS  = ['Patuh', 'Sebagian', 'Tidak Patuh'];
const RG_METHODS  = ['Inspeksi / Observasi Lapangan', 'Tinjauan Dokumen / Rekaman', 'Audit Internal', 'Pengukuran / Pengujian', 'Wawancara', 'Laporan Pihak Ketiga / Instansi', 'Lainnya'];
const RG_EXT      = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'png', 'jpg', 'jpeg'];   // subset DOC_EXT (includes/dokumen.php); isi berkas divalidasi doc_check_file()
const RG_COLUMNS  = [   // kolom tambahan pada tabel regulations yang sudah ada (database lama hanya punya 8 kolom)
    'reg_type'           => 'VARCHAR(60) NULL',
    'law_status'         => "VARCHAR(20) NULL DEFAULT 'Berlaku'",
    'amended_by'         => 'VARCHAR(190) NULL',
    'applicability'      => "VARCHAR(20) NULL DEFAULT 'Berlaku'",
    'applicability_note' => 'TEXT NULL',
    'owner_id'           => 'INT NULL',
    'source_url'         => 'VARCHAR(255) NULL',
    'checked_date'       => 'DATE NULL',
];

function rg_tables(): array { return ['regulations', 'reg_obligations', 'reg_evaluations']; }
function rg_warn_days(): int { return max(0, (int)env('REG_WARN_DAYS', 30)); }

// ---------------------------------------------------------------- skema

function rg_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `reg_obligations` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `regulation_id` INT NULL,
  `clause` VARCHAR(190) NULL,
  `obligation` TEXT NULL,
  `applies_to` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `owner_id` INT NULL,
  `applicability` VARCHAR(20) NULL DEFAULT 'Berlaku',
  `na_reason` TEXT NULL,
  `evidence_required` TEXT NULL,
  `evidence_ref` VARCHAR(255) NULL,
  `frequency_months` INT NULL DEFAULT 12,
  `permit_id` INT NULL,
  `last_eval_date` DATE NULL,
  `next_eval_date` DATE NULL,
  `compliance` VARCHAR(30) NULL,
  `eval_status` VARCHAR(30) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_rgobl_reg` (`regulation_id`),
  KEY `k_rgobl_next` (`next_eval_date`),
  KEY `k_rgobl_owner` (`owner_id`),
  CONSTRAINT fk_rgobl_reg FOREIGN KEY (`regulation_id`) REFERENCES `regulations`(id) ON DELETE SET NULL,
  CONSTRAINT fk_rgobl_dept FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL,
  CONSTRAINT fk_rgobl_owner FOREIGN KEY (`owner_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `reg_evaluations` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `obligation_id` INT NULL,
  `eval_date` DATE NULL,
  `method` VARCHAR(60) NULL,
  `evaluator` VARCHAR(150) NULL,
  `result` VARCHAR(30) NULL,
  `evidence` TEXT NULL,
  `gap` TEXT NULL,
  `action` TEXT NULL,
  `action_due` DATE NULL,
  `capa_id` INT NULL,
  `status` VARCHAR(20) NULL,
  `file_stored` VARCHAR(64) NULL,
  `file_orig` VARCHAR(190) NULL,
  `file_size` INT NULL,
  `file_sha256` CHAR(64) NULL,
  `uploaded_by_id` INT NULL,
  `uploaded_by` VARCHAR(150) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_rgev_obl` (`obligation_id`, `eval_date`),
  CONSTRAINT fk_rgev_obl FOREIGN KEY (`obligation_id`) REFERENCES `reg_obligations`(id) ON DELETE SET NULL,
  CONSTRAINT fk_rgev_capa FOREIGN KEY (`capa_id`) REFERENCES `capa`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

/** Lengkapi kolom baru pada tabel regulations (butuh hak ALTER; aman dijalankan ulang) */
function rg_alter_regulations(): void
{
    $have = db()->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'regulations'")->fetchAll(PDO::FETCH_COLUMN);
    foreach (RG_COLUMNS as $c => $def) {
        if (in_array($c, $have, true)) continue;
        try { db()->exec("ALTER TABLE `regulations` ADD COLUMN `$c` $def"); }
        catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }   // diproses permintaan lain bersamaan
    }
}

/** Skema siap? Membuat tabel / kolom bila belum ada dan, sekali per hari per sesi, menyelaraskan status yang bergantung tanggal. */
function rg_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_rg_schema_v1'])) {
            rg_alter_regulations();
            foreach (rg_ddl() as $sql) db()->exec($sql);
            $_SESSION['_rg_schema_v1'] = 1;
        }
        if (($_SESSION['_rg_day'] ?? '') !== date('Y-m-d')) {   // jadwal evaluasi Terlambat / Segera bergantung tanggal hari ini
            rg_sync_all();
            $_SESSION['_rg_day'] = date('Y-m-d');
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES regulasi schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function rg_ready(): bool { return rg_ensure_schema(); }
/** Filter peraturan yang masih berlaku untuk kueri dasbor lama (kosong bila kolom baru belum ada) */
function rg_live_where(): string { return rg_ensure_schema() ? " AND COALESCE(applicability, 'Berlaku') <> 'Tidak Berlaku' AND COALESCE(law_status, 'Berlaku') <> 'Dicabut'" : ''; }

function rg_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function rg_v(string $sql, array $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetchColumn(); }

// ---------------------------------------------------------------- tanggal & status

/** Tambah bulan tanpa meluap ke bulan berikutnya (31 Jan + 1 bulan = 28/29 Feb) */
function rg_add_months(string $date, int $months): ?string
{
    try {
        $d = new DateTime($date); $day = (int)$d->format('j');
        $d->modify('first day of +' . $months . ' months');
        $d->modify('+' . (min($day, (int)$d->format('t')) - 1) . ' days');
        return $d->format('Y-m-d');
    } catch (Throwable $e) { return null; }
}

/** Status jadwal evaluasi sebuah kewajiban */
function rg_eval_status(?string $last, ?string $next, string $applicability): string
{
    if ($applicability === 'Tidak Berlaku') return 'Tidak Berlaku';
    if (!$last || !$next) return 'Belum Dievaluasi';
    $today = date('Y-m-d');
    if ($next < $today) return 'Terlambat';
    if ($next <= date('Y-m-d', strtotime('+' . rg_warn_days() . ' days'))) return 'Segera Dievaluasi';
    return 'Sesuai Jadwal';
}

/** Status kepatuhan peraturan dari kumpulan kewajibannya: yang terburuk menentukan. Null = tanpa kewajiban (pertahankan nilai manual). */
function rg_roll_up(array $reg, array $obligations): ?string
{
    if (!$obligations) return null;
    if (($reg['applicability'] ?? 'Berlaku') === 'Tidak Berlaku' || ($reg['law_status'] ?? 'Berlaku') === 'Dicabut') return 'Tidak Berlaku';
    $rank = ['Tidak Patuh' => 3, 'Sebagian' => 2, 'Belum Dievaluasi' => 1, 'Patuh' => 0];
    $worst = null;
    foreach ($obligations as $o) {
        if (($o['applicability'] ?? 'Berlaku') === 'Tidak Berlaku') continue;
        $c = isset($rank[$o['compliance'] ?? '']) ? $o['compliance'] : 'Belum Dievaluasi';
        if ($worst === null || $rank[$c] > $rank[$worst]) $worst = $c;
    }
    return $worst ?? 'Tidak Berlaku';
}

// ---------------------------------------------------------------- sinkronisasi turunan

/** Evaluasi terbaru = Terkini; kewajiban mengikuti hasil, tanggal, dan jadwalnya. Lalu peraturan induk dihitung ulang. */
function rg_sync_obligation(int $id, bool $syncParent = true): void
{
    if ($id < 1) return;
    $o = rg_q('SELECT * FROM reg_obligations WHERE id = ?', [$id])[0] ?? null;
    if (!$o) return;
    $ev = rg_q('SELECT id, eval_date, result FROM reg_evaluations WHERE obligation_id = ? AND deleted_at IS NULL ORDER BY eval_date DESC, id DESC', [$id]);
    $up = db()->prepare('UPDATE reg_evaluations SET status = ? WHERE id = ?');
    foreach ($ev as $i => $r) $up->execute([$i === 0 ? 'Terkini' : 'Digantikan', (int)$r['id']]);
    $cur = $ev[0] ?? null;
    $appl = (string)($o['applicability'] ?: 'Berlaku');
    $freq = max(1, (int)($o['frequency_months'] ?: 12));
    $last = $cur['eval_date'] ?? null;
    $next = $last ? rg_add_months($last, $freq) : null;
    $comp = $appl === 'Tidak Berlaku' ? 'Tidak Berlaku' : ($cur['result'] ?? 'Belum Dievaluasi');
    db()->prepare('UPDATE reg_obligations SET last_eval_date = ?, next_eval_date = ?, compliance = ?, eval_status = ? WHERE id = ?')
        ->execute([$last, $next, $comp, rg_eval_status($last, $next, $appl), $id]);
    if ($syncParent && (int)$o['regulation_id'] > 0) rg_sync_regulation((int)$o['regulation_id']);
}

function rg_sync_regulation(int $id): void
{
    if ($id < 1) return;
    $r = rg_q('SELECT id, applicability, law_status FROM regulations WHERE id = ?', [$id])[0] ?? null;
    if (!$r) return;
    $obl = rg_q('SELECT applicability, compliance FROM reg_obligations WHERE regulation_id = ? AND deleted_at IS NULL', [$id]);
    $c = rg_roll_up($r, $obl);
    if ($c !== null) db()->prepare('UPDATE regulations SET compliance = ? WHERE id = ?')->execute([$c, $id]);
}

function rg_sync_all(): void
{
    foreach (db()->query('SELECT id FROM reg_obligations WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $i) rg_sync_obligation((int)$i, false);
    foreach (db()->query('SELECT id FROM regulations WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $i) rg_sync_regulation((int)$i);
}

/** Dipanggil setelah data disimpan, dihapus, dipulihkan, atau evaluasi berubah ($before = kondisi sebelum diubah) */
function rg_after_change(string $table, int $id, ?array $before = null): void
{
    if (!in_array($table, rg_tables(), true) || !rg_ensure_schema()) return;
    try {
        switch ($table) {
            case 'regulations':
                rg_sync_regulation($id);
                break;
            case 'reg_obligations':
                rg_sync_obligation($id);
                $r = rg_q('SELECT regulation_id FROM reg_obligations WHERE id = ?', [$id])[0] ?? [];
                foreach (array_unique(array_filter([(int)($r['regulation_id'] ?? 0), (int)($before['regulation_id'] ?? 0)])) as $i) rg_sync_regulation($i);
                break;
            case 'reg_evaluations':
                $r = rg_q('SELECT obligation_id FROM reg_evaluations WHERE id = ?', [$id])[0] ?? [];
                foreach (array_unique(array_filter([(int)($r['obligation_id'] ?? 0), (int)($before['obligation_id'] ?? 0)])) as $i) rg_sync_obligation($i);
                break;
        }
    } catch (Throwable $e) { error_log('QHSES rg_after_change: ' . $e->getMessage()); }
}

// ---------------------------------------------------------------- sebelum simpan, validasi, hapus

function rg_before_save(string $table, array &$d, ?int $id): void
{
    if ($table === 'reg_obligations') {
        if (empty($d['frequency_months'])) $d['frequency_months'] = 12;
        if (($d['applicability'] ?? 'Berlaku') !== 'Tidak Berlaku') $d['na_reason'] = null;   // alasan hanya relevan bila Tidak Berlaku
        if (empty($d['applicability'])) $d['applicability'] = 'Berlaku';
    }
    if ($table === 'regulations') {
        if (empty($d['law_status'])) $d['law_status'] = 'Berlaku';
        if (empty($d['applicability'])) $d['applicability'] = 'Dalam Kajian';
    }
}

/** Tautan sumber hanya boleh http(s): dipakai juga saat menampilkan tautan (cegah javascript:) */
function rg_safe_url(?string $u): ?string
{
    $u = trim((string)$u);
    return preg_match('#^https?://[^\s<>"\']+$#i', $u) ? $u : null;
}

/** Galat validasi sebelum simpan: [field => pesan] */
function rg_validate(string $t, array $d, ?array $before): array
{
    $e = [];
    $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    $bid = (int)($before['id'] ?? 0);
    switch ($t) {
        case 'regulations':
            if (!$blank('number') && rg_v('SELECT COUNT(*) FROM regulations WHERE deleted_at IS NULL AND id <> ? AND LOWER(TRIM(number)) = LOWER(TRIM(?))', [$bid, (string)$d['number']]))
                $e['number'] = 'Nomor peraturan ini sudah terdaftar.';
            if (in_array((string)($d['law_status'] ?? ''), ['Diubah', 'Dicabut'], true) && $blank('amended_by'))
                $e['amended_by'] = 'Isi peraturan yang mengubah / mencabut agar persyaratan terbaru tidak terlewat.';
            if (($d['applicability'] ?? '') === 'Tidak Berlaku' && $blank('applicability_note'))
                $e['applicability_note'] = 'Jelaskan mengapa peraturan ini tidak berlaku bagi organisasi (ISO 45001 6.1.3).';
            if (!$blank('source_url') && !rg_safe_url((string)$d['source_url'])) $e['source_url'] = 'Tautan harus diawali http:// atau https://.';
            if (!$blank('checked_date') && (string)$d['checked_date'] > date('Y-m-d')) $e['checked_date'] = 'Tanggal pengecekan tidak boleh di masa depan.';
            break;
        case 'reg_obligations':
            if (!$blank('regulation_id') && !rg_v('SELECT COUNT(*) FROM regulations WHERE id = ? AND deleted_at IS NULL', [(int)$d['regulation_id']]))
                $e['regulation_id'] = 'Peraturan tidak ditemukan.';
            if (($d['applicability'] ?? '') === 'Tidak Berlaku' && $blank('na_reason'))
                $e['na_reason'] = 'Jelaskan mengapa kewajiban ini tidak berlaku (ISO 45001 6.1.3).';
            if (!$blank('frequency_months') && ((int)$d['frequency_months'] < 1 || (int)$d['frequency_months'] > 60))
                $e['frequency_months'] = 'Siklus evaluasi 1 sampai 60 bulan.';
            if (!$blank('permit_id')) {
                try { if (!rg_v('SELECT COUNT(*) FROM company_permits WHERE id = ? AND deleted_at IS NULL', [(int)$d['permit_id']])) $e['permit_id'] = 'Izin / sertifikat tidak ditemukan.'; }
                catch (Throwable $x) { /* tabel perizinan belum ada: abaikan tautan */ }
            }
            break;
    }
    return $e;
}

function rg_delete_block(string $t, int $id): ?string
{
    if ($t === 'regulations' && ($n = (int)rg_v('SELECT COUNT(*) FROM reg_obligations WHERE regulation_id = ? AND deleted_at IS NULL', [$id])))
        return 'Peraturan ini masih punya ' . $n . ' kewajiban hukum. Hapus kewajibannya lebih dulu, atau ubah status peraturan menjadi Dicabut / Tidak Berlaku agar riwayat evaluasi tetap terjaga.';
    if ($t === 'reg_obligations' && (int)rg_v('SELECT COUNT(*) FROM reg_evaluations WHERE obligation_id = ? AND deleted_at IS NULL', [$id]))
        return 'Kewajiban ini sudah punya riwayat evaluasi sehingga tidak dapat dihapus (jejak audit). Ubah keberlakuannya menjadi Tidak Berlaku dan isi alasannya.';
    return null;
}

// ---------------------------------------------------------------- berkas (dipakai juga oleh modul Perizinan)

function rg_upload_dir(string $sub): string { return dirname(__DIR__) . '/uploads/' . $sub; }
function rg_upload_path(string $sub, ?string $stored): ?string
{
    return ($stored && preg_match('/^[a-f0-9]{32}\.dat$/', $stored)) ? rg_upload_dir($sub) . '/' . $stored : null;
}

/** Simpan berkas ke uploads/$sub dengan nama acak (isi diperiksa, folder diblokir dari akses langsung). [data kolom|null, galat|null] */
function rg_store_upload(array $f, string $sub, array $exts, string $viaScript): array
{
    $ext = doc_ext($f['name']);
    if (!in_array($ext, $exts, true)) return [null, 'Jenis berkas .' . ($ext ?: '?') . ' tidak diterima. Gunakan: ' . implode(', ', $exts) . ' (disarankan PDF).'];
    [$ok, $err] = doc_check_file($f);   // ukuran, tanda tangan byte, bukan hanya ekstensi
    if (!$ok) return [null, $err];
    $dir = rg_upload_dir($sub);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return [null, 'Folder uploads/' . $sub . ' tidak dapat dibuat. Pastikan uploads/ dapat ditulis web server.'];
    $guard = "# Berkas hanya boleh diakses lewat $viaScript (wajib login). Blokir akses langsung.\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\nOptions -Indexes\n";
    foreach (['index.html' => '', '.htaccess' => $guard] as $n => $c) if (!is_file("$dir/$n")) @file_put_contents("$dir/$n", $c);
    $stored = bin2hex(random_bytes(16)) . '.dat';
    if (!@move_uploaded_file($f['tmp'], "$dir/$stored")) return [null, 'Berkas tidak dapat disimpan. Pastikan folder uploads/' . $sub . ' dapat ditulis web server.'];
    @chmod("$dir/$stored", 0644);
    $orig = preg_replace('/[^\p{L}\p{N}._ ()\-]+/u', '_', basename(str_replace('\\', '/', $f['name'])));
    return [[
        'file_stored' => $stored, 'file_orig' => mb_substr($orig, 0, 190), 'file_size' => (int)filesize("$dir/$stored"),
        'file_sha256' => hash_file('sha256', "$dir/$stored"),
    ], null];
}

/** Kirim berkas ke browser (PDF / gambar tampil langsung, lainnya diunduh) */
function rg_send_file(string $path, string $origName, string $downloadBase): void
{
    $ext = doc_ext($origName);
    $inline = in_array($ext, ['pdf', 'png', 'jpg', 'jpeg'], true);
    $dl = preg_replace('/[^A-Za-z0-9._-]+/', '_', $downloadBase) . '.' . $ext;
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . (DOC_EXT[$ext] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $dl . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
}

// ---------------------------------------------------------------- pembaca data

function rg_regulation_fetch(int $id): ?array
{
    return rg_q('SELECT r.*, e.name AS owner_name FROM regulations r LEFT JOIN employees e ON e.id = r.owner_id WHERE r.id = ? AND r.deleted_at IS NULL', [$id])[0] ?? null;
}
function rg_obligation_fetch(int $id): ?array
{
    return rg_q('SELECT o.*, e.name AS owner_name, d.name AS dept_name, r.title AS reg_title, r.number AS reg_number, r.applicability AS reg_applicability, r.law_status AS reg_law_status
        FROM reg_obligations o LEFT JOIN employees e ON e.id = o.owner_id LEFT JOIN departments d ON d.id = o.department_id LEFT JOIN regulations r ON r.id = o.regulation_id
        WHERE o.id = ? AND o.deleted_at IS NULL', [$id])[0] ?? null;
}
function rg_obligation_list(int $regId): array
{
    return rg_q('SELECT o.*, e.name AS owner_name FROM reg_obligations o LEFT JOIN employees e ON e.id = o.owner_id
        WHERE o.regulation_id = ? AND o.deleted_at IS NULL ORDER BY o.id', [$regId]);
}
function rg_eval_list(int $oblId): array
{
    return rg_q('SELECT * FROM reg_evaluations WHERE obligation_id = ? AND deleted_at IS NULL ORDER BY eval_date DESC, id DESC', [$oblId]);
}
function rg_eval_fetch(int $id): ?array
{
    return rg_q('SELECT * FROM reg_evaluations WHERE id = ? AND deleted_at IS NULL', [$id])[0] ?? null;
}

// ---------------------------------------------------------------- dashboard & pengingat

/** Kewajiban yang dihitung: kewajiban dan peraturannya sama-sama berlaku (bukan Tidak Berlaku / Dicabut) */
const RG_LIVE = "o.deleted_at IS NULL AND o.applicability <> 'Tidak Berlaku' AND r.deleted_at IS NULL AND r.applicability <> 'Tidak Berlaku' AND r.law_status <> 'Dicabut'";
const RG_REG_LIVE = "r.deleted_at IS NULL AND r.applicability <> 'Tidak Berlaku' AND r.law_status <> 'Dicabut'";

function rg_stats(): array
{
    static $cache = null;   // dipakai pengingat, dasbor, dan papan dalam satu permintaan
    if ($cache !== null) return $cache;
    if (!rg_ensure_schema()) return [];
    $one = fn(string $sql, array $p = []): int => (int)rg_v($sql, $p);
    $j = 'FROM reg_obligations o JOIN regulations r ON r.id = o.regulation_id WHERE ' . RG_LIVE;
    $obl = $one("SELECT COUNT(*) $j");
    $ok = $one("SELECT COUNT(*) $j AND o.compliance = 'Patuh'");
    $never = $one("SELECT COUNT(*) $j AND o.compliance = 'Belum Dievaluasi'");
    return $cache = [
        'regs'       => $one('SELECT COUNT(*) FROM regulations r WHERE ' . RG_REG_LIVE),
        'regs_all'   => $one('SELECT COUNT(*) FROM regulations r WHERE r.deleted_at IS NULL'),
        'regs_study' => $one("SELECT COUNT(*) FROM regulations r WHERE r.deleted_at IS NULL AND r.applicability = 'Dalam Kajian' AND r.law_status <> 'Dicabut'"),
        'regs_no_obl' => $one('SELECT COUNT(*) FROM regulations r WHERE ' . RG_REG_LIVE . ' AND NOT EXISTS (SELECT 1 FROM reg_obligations o WHERE o.regulation_id = r.id AND o.deleted_at IS NULL)'),
        'regs_stale' => $one('SELECT COUNT(*) FROM regulations r WHERE ' . RG_REG_LIVE . ' AND r.review_date IS NOT NULL AND r.review_date < ?', [date('Y-m-d')]),
        'obl'        => $obl,
        'ok'         => $ok,
        'partial'    => $one("SELECT COUNT(*) $j AND o.compliance = 'Sebagian'"),
        'bad'        => $one("SELECT COUNT(*) $j AND o.compliance = 'Tidak Patuh'"),
        'never'      => $never,
        'overdue'    => $one("SELECT COUNT(*) $j AND o.eval_status = 'Terlambat'"),
        'soon'       => $one("SELECT COUNT(*) $j AND o.eval_status = 'Segera Dievaluasi'"),
        'no_owner'   => $one("SELECT COUNT(*) $j AND o.owner_id IS NULL"),
        'actions_late' => $one("SELECT COUNT(*) FROM reg_evaluations v JOIN reg_obligations o ON o.id = v.obligation_id JOIN regulations r ON r.id = o.regulation_id
            WHERE v.deleted_at IS NULL AND v.status = 'Terkini' AND v.result <> 'Patuh' AND v.action_due IS NOT NULL AND v.action_due < ? AND " . RG_LIVE, [date('Y-m-d')]),
        'pct_ok'     => $obl > 0 ? (int)round(100 * $ok / $obl) : null,                       // patuh terbukti / semua kewajiban berlaku
        'pct_eval'   => $obl > 0 ? (int)round(100 * ($obl - $never) / $obl) : null,           // cakupan evaluasi
        'warn_days'  => rg_warn_days(),
    ];
}

/** Data Papan: kewajiban perlu tindakan, ringkasan per peraturan, per penanggung jawab, peraturan perlu dicek pembaruannya */
function rg_overview(): array
{
    $j = 'FROM reg_obligations o JOIN regulations r ON r.id = o.regulation_id LEFT JOIN employees e ON e.id = o.owner_id WHERE ' . RG_LIVE;
    return [
        'attention' => rg_q("SELECT o.id, o.code, o.clause, o.obligation, o.compliance, o.eval_status, o.next_eval_date, o.last_eval_date, o.owner_id, e.name AS owner_name, r.id AS reg_id, r.title AS reg_title, r.number AS reg_number
            $j AND (o.compliance IN ('Tidak Patuh', 'Sebagian') OR o.eval_status IN ('Belum Dievaluasi', 'Terlambat', 'Segera Dievaluasi') OR o.owner_id IS NULL)
            ORDER BY FIELD(o.compliance, 'Tidak Patuh', 'Sebagian', 'Belum Dievaluasi', 'Patuh'), FIELD(o.eval_status, 'Terlambat', 'Belum Dievaluasi', 'Segera Dievaluasi', 'Sesuai Jadwal'), o.next_eval_date, o.id LIMIT 200"),
        'by_reg' => rg_q("SELECT r.id, r.title, r.number, r.category, r.applicability, r.compliance, COUNT(o.id) AS total, COALESCE(SUM(o.compliance = 'Patuh'), 0) AS ok,
                COALESCE(SUM(o.compliance IN ('Sebagian', 'Tidak Patuh')), 0) AS gap, COALESCE(SUM(o.compliance = 'Belum Dievaluasi'), 0) AS never, COALESCE(SUM(o.eval_status = 'Terlambat'), 0) AS overdue
            FROM regulations r LEFT JOIN reg_obligations o ON o.regulation_id = r.id AND o.deleted_at IS NULL AND o.applicability <> 'Tidak Berlaku'
            WHERE r.deleted_at IS NULL AND r.law_status <> 'Dicabut' AND r.applicability <> 'Tidak Berlaku' GROUP BY r.id, r.title, r.number, r.category, r.applicability, r.compliance
            ORDER BY FIELD(r.compliance, 'Tidak Patuh', 'Sebagian', 'Belum Dievaluasi', 'Patuh'), r.title"),
        'by_owner' => rg_q("SELECT COALESCE(e.name, 'Belum ditetapkan') AS owner_name, COUNT(*) AS total, COALESCE(SUM(o.compliance = 'Patuh'), 0) AS ok,
                COALESCE(SUM(o.compliance IN ('Sebagian', 'Tidak Patuh')), 0) AS gap, COALESCE(SUM(o.compliance = 'Belum Dievaluasi'), 0) AS never, COALESCE(SUM(o.eval_status = 'Terlambat'), 0) AS overdue
            $j GROUP BY e.id, e.name ORDER BY (e.id IS NULL) DESC, total DESC, owner_name"),
        'stale' => rg_q('SELECT r.id, r.title, r.number, r.checked_date, r.review_date FROM regulations r WHERE ' . RG_REG_LIVE . ' AND r.review_date IS NOT NULL AND r.review_date < ? ORDER BY r.review_date', [date('Y-m-d')]),
        'no_obl' => rg_q('SELECT r.id, r.title, r.number FROM regulations r WHERE ' . RG_REG_LIVE . ' AND NOT EXISTS (SELECT 1 FROM reg_obligations o WHERE o.regulation_id = r.id AND o.deleted_at IS NULL) ORDER BY r.title'),
        'study' => rg_q("SELECT r.id, r.title, r.number FROM regulations r WHERE r.deleted_at IS NULL AND r.applicability = 'Dalam Kajian' AND r.law_status <> 'Dicabut' ORDER BY r.title"),
    ];
}

/** Baris register cetak: tiap kewajiban beserta peraturannya (peraturan tanpa kewajiban tetap muncul satu baris) */
function rg_register_rows(): array
{
    return rg_q("SELECT r.id AS reg_id, r.title, r.number, r.issuer, r.reg_type, r.category, r.law_status, r.amended_by, r.applicability, r.applicability_note, r.compliance AS reg_compliance, r.review_date, r.checked_date,
            ro.name AS reg_owner, o.id AS obl_id, o.code, o.clause, o.obligation, o.applicability AS obl_applicability, o.na_reason, o.evidence_required, o.evidence_ref, o.frequency_months, o.last_eval_date, o.next_eval_date, o.compliance, o.eval_status, eo.name AS owner_name
        FROM regulations r LEFT JOIN employees ro ON ro.id = r.owner_id
        LEFT JOIN reg_obligations o ON o.regulation_id = r.id AND o.deleted_at IS NULL LEFT JOIN employees eo ON eo.id = o.owner_id
        WHERE r.deleted_at IS NULL ORDER BY r.category, r.title, r.id, o.id");
}

/** Pengingat untuk dashboard (format sama dengan reminders() di bootstrap.php) */
function rg_reminders(): array
{
    if (!can_write() || !rg_ensure_schema()) return [];
    $out = [];
    try {
        $j = 'FROM reg_obligations o JOIN regulations r ON r.id = o.regulation_id LEFT JOIN employees e ON e.id = o.owner_id WHERE ' . RG_LIVE;
        foreach (rg_q("SELECT o.id, o.code, o.clause, o.compliance, o.eval_status, o.next_eval_date, e.name AS owner_name, r.number AS reg_number $j
            AND (o.compliance IN ('Tidak Patuh', 'Sebagian') OR o.eval_status IN ('Terlambat', 'Segera Dievaluasi')) ORDER BY o.next_eval_date") as $r) {
            $href = 'regulasi_eval.php?id=' . (int)$r['id'] . '#evaluasi';
            $who = trim(($r['reg_number'] ?: '') . ($r['clause'] ? ' ' . $r['clause'] : '') . ($r['owner_name'] ? ' · PJ ' . $r['owner_name'] : ''));
            if ($r['compliance'] === 'Tidak Patuh')
                $out[] = ['lvl' => 'red', 'title' => 'Kewajiban hukum Tidak Patuh · ' . $r['code'], 'sub' => $who . ': selesaikan tindak lanjut / CAPA', 'date' => $r['next_eval_date'], 'href' => $href];
            elseif ($r['eval_status'] === 'Terlambat')
                $out[] = ['lvl' => 'red', 'title' => 'Evaluasi kepatuhan terlambat · ' . $r['code'], 'sub' => $who, 'date' => $r['next_eval_date'], 'href' => $href];
            elseif ($r['compliance'] === 'Sebagian')
                $out[] = ['lvl' => 'amber', 'title' => 'Kewajiban hukum Sebagian Patuh · ' . $r['code'], 'sub' => $who . ': lengkapi pemenuhan', 'date' => $r['next_eval_date'], 'href' => $href];
            else
                $out[] = ['lvl' => 'amber', 'title' => 'Evaluasi kepatuhan segera jatuh tempo · ' . $r['code'], 'sub' => $who . ': ≤ ' . rg_warn_days() . ' hari', 'date' => $r['next_eval_date'], 'href' => $href];
        }
        foreach (rg_q("SELECT o.id, o.code, r.number AS reg_number, v.action_due FROM reg_evaluations v JOIN reg_obligations o ON o.id = v.obligation_id JOIN regulations r ON r.id = o.regulation_id
            WHERE v.deleted_at IS NULL AND v.status = 'Terkini' AND v.result <> 'Patuh' AND v.action_due IS NOT NULL AND v.action_due < ? AND " . RG_LIVE . ' ORDER BY v.action_due', [date('Y-m-d')]) as $r)
            $out[] = ['lvl' => 'red', 'title' => 'Tindak lanjut ketidakpatuhan terlambat · ' . $r['code'], 'sub' => $r['reg_number'] . ': batas ' . fdate($r['action_due']), 'date' => $r['action_due'], 'href' => 'regulasi_eval.php?id=' . (int)$r['id'] . '#evaluasi'];
        $st = rg_stats();
        if (($st['never'] ?? 0) > 0) $out[] = ['lvl' => 'amber', 'title' => $st['never'] . ' kewajiban hukum belum pernah dievaluasi', 'sub' => 'ISO 45001 9.1.2: evaluasi pemenuhan dan simpan buktinya', 'date' => null, 'href' => 'regulasi.php#tindakan'];
        if (($st['no_owner'] ?? 0) > 0) $out[] = ['lvl' => 'amber', 'title' => $st['no_owner'] . ' kewajiban hukum belum punya penanggung jawab', 'sub' => 'Tetapkan penanggung jawab di Kewajiban Hukum', 'date' => null, 'href' => 'regulasi.php#tindakan'];
        if (($st['regs_study'] ?? 0) > 0) $out[] = ['lvl' => 'amber', 'title' => $st['regs_study'] . ' regulasi belum ditetapkan keberlakuannya', 'sub' => 'Kaji bagaimana peraturan berlaku bagi organisasi (ISO 45001 6.1.3)', 'date' => null, 'href' => 'regulasi.php#kajian'];
        if (($st['regs_no_obl'] ?? 0) > 0) $out[] = ['lvl' => 'amber', 'title' => $st['regs_no_obl'] . ' regulasi berlaku belum diuraikan kewajibannya', 'sub' => 'Uraikan kewajiban per pasal agar kepatuhan dapat dievaluasi', 'date' => null, 'href' => 'regulasi.php#kewajiban'];
        foreach (rg_q('SELECT r.id, r.title, r.number, r.review_date FROM regulations r WHERE ' . RG_REG_LIVE . ' AND r.review_date IS NOT NULL AND r.review_date < ? ORDER BY r.review_date', [date('Y-m-d')]) as $r)
            $out[] = ['lvl' => 'amber', 'title' => 'Cek pembaruan peraturan · ' . ($r['number'] ?: $r['title']), 'sub' => 'Pastikan belum diubah / dicabut, lalu isi tanggal pengecekan', 'date' => $r['review_date'], 'href' => 'regulasi_view.php?id=' . (int)$r['id']];
    } catch (Throwable $e) { error_log('QHSES rg_reminders: ' . $e->getMessage()); }
    return $out;
}

// ---------------------------------------------------------------- daftar awal (usulan, WAJIB diverifikasi)

function rg_norm_number(string $n): string { return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($n)); }

/**
 * Daftar awal peraturan K3 / lingkungan yang lazim dan kewajiban umumnya. USULAN untuk dikaji, bukan nasihat hukum:
 * nomor, status berlaku (perubahan / pencabutan), dan penerapannya WAJIB diverifikasi ke JDIH / ahli hukum / ahli K3.
 * Pasal hanya diisi bila yakin; selebihnya dikosongkan. Siklus evaluasi adalah usulan kebijakan internal.
 */
function rg_starter(): array
{
    $P = 'Pemerintah RI'; $M = 'Kemnaker'; $L = 'KLHK';
    return [
        ['title' => 'Keselamatan Kerja', 'number' => 'UU No. 1 Tahun 1970', 'issuer' => $P, 'type' => RG_TYPES[0], 'cat' => 'K3', 'eff' => '1970-01-12', 'obl' => [
            ['Pasal 8', 'Memeriksakan kesehatan tenaga kerja sebelum bekerja, saat dipindahkan, dan berkala.', 'Hasil MCU awal / berkala dan rekap pemeriksaan (modul MCU).', 12],
            ['Pasal 9', 'Membina tenaga kerja baru: menjelaskan kondisi bahaya, APD, dan cara kerja aman.', 'Rekaman induksi / pelatihan K3 (modul Pelatihan, Induksi).', 12],
            ['Pasal 11', 'Melaporkan setiap kecelakaan kerja kepada pegawai pengawas ketenagakerjaan.', 'Laporan kecelakaan ke Disnaker beserta tanda terima (modul Lapor Eksternal).', 12],
            ['Pasal 14', 'Memasang syarat K3 dan bahan pembinaan di tempat yang mudah dilihat, serta menyediakan APD cuma-cuma.', 'Foto rambu / poster K3, berita acara pembagian APD.', 12],
        ]],
        ['title' => 'Ketenagakerjaan', 'number' => 'UU No. 13 Tahun 2003', 'issuer' => $P, 'type' => RG_TYPES[0], 'cat' => 'Ketenagakerjaan', 'eff' => '2003-03-25', 'status' => 'Dicabut', 'amended' => 'Dicabut seluruhnya oleh UU No. 27 Tahun 2026 tentang Pelindungan Ketenagakerjaan (Pasal 310-313); kewajiban K3 kini pada UU 27/2026 Pasal 126-133', 'y2026' => 'revoke', 'obl' => []],
        ['title' => 'Sistem Manajemen K3 (SMK3)', 'number' => 'PP No. 50 Tahun 2012', 'issuer' => $P, 'type' => RG_TYPES[1], 'cat' => 'K3', 'eff' => '2012-06-12', 'note' => 'Tetap berlaku sepanjang tidak bertentangan dengan UU No. 27 Tahun 2026 (Pasal 310); peraturan pelaksana baru paling lambat 28 Oktober 2027. 166 kriteria audit SMK3 tetap dipakai sampai ada pengganti.', 'y2026' => 'note', 'obl' => [
            ['', 'Menerapkan SMK3 (kewajiban berlaku bagi perusahaan dengan jumlah pekerja dan / atau potensi bahaya sesuai ketentuan: verifikasi kriteria).', 'Manual SMK3, kebijakan K3, rencana K3, hasil pemantauan dan tinjauan manajemen.', 12],
            ['', 'Audit SMK3 internal berkala dan, bila termasuk perusahaan berpotensi bahaya tinggi, audit oleh lembaga audit independen; tindak lanjuti temuan.', 'Laporan audit SMK3, sertifikat SMK3 (Register Perizinan), tindak lanjut temuan.', 12],
        ]],
        ['title' => 'Pelindungan Ketenagakerjaan', 'number' => 'UU No. 27 Tahun 2026', 'issuer' => $P, 'type' => RG_TYPES[0], 'cat' => 'Ketenagakerjaan', 'eff' => '2026-10-28', 'note' => 'Diundangkan 28 Oktober 2026; ketentuan utama K3 pada Pasal 126-133. Peraturan pelaksana ditetapkan paling lambat 28 Oktober 2027. Verifikasi nomor pasal ke JDIH Kemnaker / BPK.', 'y2026' => true, 'obl' => rg_uu27_obligations()],
        ['title' => 'Panitia Pembina Keselamatan dan Kesehatan Kerja', 'number' => 'Permenaker No. 13 Tahun 2025', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'K3', 'eff' => '2025-11-19', 'note' => 'Menggantikan PER.04/MEN/1987. Istilah Komite K3 pada UU 27/2026 Pasal 131 dan 307; harmonisasi ambang pembentukan menunggu peraturan pelaksana.', 'y2026' => true, 'obl' => [
            ['', 'Membentuk P2K3 / Komite K3 bila memenuhi kriteria (paling sedikit 100 pekerja atau risiko tinggi menurut Permenaker 13/2025; UU 27/2026 Pasal 131 tidak menyebut ambang eksplisit), dengan unsur pengusaha dan pekerja, dan melaporkan kegiatannya sesuai ketentuan (verifikasi frekuensi dan sistem pelaporan pada teks resmi).', 'SK Komite K3 / P2K3, notulen rapat, laporan kegiatan (modul P2K3).', 6],
        ]],
        ['title' => 'Pembinaan Ahli Keselamatan dan Kesehatan Kerja', 'number' => 'Kepdirjen PPK dan K3 No. 5/94/2026', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'K3', 'eff' => '2026-05-20', 'note' => 'Mencabut KEP.69/PPK&K3/XII/2015. Verifikasi nomor dan isi ke JDIH Kemnaker.', 'y2026' => true, 'obl' => []],
        ['title' => 'Penyelenggaraan Perlindungan dan Pengelolaan Lingkungan Hidup', 'number' => 'PP No. 22 Tahun 2021', 'issuer' => $P, 'type' => RG_TYPES[1], 'cat' => 'Lingkungan', 'eff' => '2021-02-02', 'obl' => [
            ['', 'Memiliki persetujuan lingkungan dan persetujuan teknis yang berlaku untuk kegiatan usaha, serta melaksanakan pemantauan sesuai dokumen lingkungan.', 'Persetujuan lingkungan / persetujuan teknis (Register Perizinan), laporan pemantauan lingkungan.', 12],
        ]],
        ['title' => 'Tata Cara dan Persyaratan Pengelolaan Limbah B3', 'number' => 'Permen LHK No. 6 Tahun 2021', 'issuer' => $L, 'type' => RG_TYPES[3], 'cat' => 'Lingkungan', 'eff' => null, 'obl' => [
            ['', 'Menyimpan limbah B3 di tempat penyimpanan yang memenuhi persyaratan dan tidak melewati batas waktu simpan.', 'Logbook limbah B3, inspeksi TPS, izin / persetujuan penyimpanan (modul Limbah B3).', 6],
            ['', 'Menyerahkan limbah B3 hanya kepada pengangkut, pengolah, atau pemanfaat yang berizin dan melengkapi manifes / dokumen limbah B3.', 'Manifes, izin pihak ketiga yang berlaku (modul Limbah B3 > Penyerahan).', 6],
            ['', 'Mencatat neraca limbah B3 dan melaporkan pengelolaannya secara berkala melalui SIMPEL.', 'Neraca, laporan SIMPEL, tanda terima kirim (modul Limbah B3 > Laporan SIMPEL).', 3],
        ]],
        ['title' => 'Tata Cara Penerbitan Persetujuan Teknis dan Surat Kelayakan Operasional bidang Pengendalian Pencemaran Lingkungan', 'number' => 'Permen LHK No. 5 Tahun 2021', 'issuer' => $L, 'type' => RG_TYPES[3], 'cat' => 'Lingkungan', 'eff' => null, 'obl' => [
            ['', 'Memiliki persetujuan teknis dan Surat Kelayakan Operasional (SLO) yang berlaku untuk pengendalian pencemaran (air limbah, emisi) bila kegiatan usaha mewajibkannya.', 'Persetujuan teknis dan SLO (Register Perizinan).', 12],
        ]],
        ['title' => 'Perizinan Berusaha Berbasis Risiko', 'number' => 'PP No. 5 Tahun 2021', 'issuer' => $P, 'type' => RG_TYPES[1], 'cat' => 'Perizinan', 'eff' => '2021-02-02', 'obl' => [
            ['', 'Memiliki NIB dan perizinan berusaha (sertifikat standar / izin) yang sesuai KBLI dan tingkat risiko kegiatan usaha, serta memperbarui data bila ada perubahan.', 'NIB dan perizinan berusaha (Register Perizinan).', 12],
        ]],
        ['title' => 'Ketenagalistrikan', 'number' => 'UU No. 30 Tahun 2009', 'issuer' => $P, 'type' => RG_TYPES[0], 'cat' => 'Perizinan', 'eff' => '2009-09-23', 'obl' => [
            ['', 'Instalasi tenaga listrik yang beroperasi wajib memiliki Sertifikat Laik Operasi (SLO) yang berlaku (verifikasi ketentuan turunan).', 'SLO instalasi listrik (Register Perizinan).', 12],
        ]],
        ['title' => 'Keselamatan dan Kesehatan Kerja Lingkungan Kerja', 'number' => 'Permenaker No. 5 Tahun 2018', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'K3', 'eff' => null, 'obl' => [
            ['', 'Mengukur faktor fisika dan kimia lingkungan kerja (kebisingan, iklim kerja, pencahayaan, getaran, bahan kimia) secara berkala dan membandingkan dengan NAB.', 'Laporan pengukuran oleh personel kompeten, perbandingan terhadap NAB (modul Paparan Kerja).', 12],
            ['', 'Mengendalikan lingkungan kerja yang hasil pengukurannya melebihi NAB.', 'Rencana pengendalian dan hasil ukur ulang.', 12],
        ]],
        ['title' => 'Alat Pelindung Diri', 'number' => 'Permenaker No. 8 Tahun 2010', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'K3', 'eff' => null, 'obl' => [
            ['', 'Menyediakan APD yang sesuai bahaya secara cuma-cuma, melatih pemakaiannya, dan memastikan APD digunakan serta dirawat.', 'Matriks APD dari HIRA, catatan penerimaan APD (modul APD), rekaman pelatihan.', 12],
        ]],
        ['title' => 'Syarat-syarat Pemasangan dan Pemeliharaan Alat Pemadam Api Ringan', 'number' => 'Permenaker No. 4 Tahun 1980', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'Kebakaran', 'eff' => null, 'obl' => [
            ['', 'Memasang APAR sesuai jenis dan jumlah yang dibutuhkan serta memeriksa dan memelihara secara berkala (kartu pemeriksaan).', 'Inspeksi APAR (modul Inspeksi Aset), kartu pemeriksaan, bukti isi ulang.', 6],
        ]],
        ['title' => 'Unit Penanggulangan Kebakaran di Tempat Kerja', 'number' => 'Kepmenaker No. 186 Tahun 1999', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'Kebakaran', 'eff' => null, 'obl' => [
            ['', 'Membentuk unit penanggulangan kebakaran sesuai klasifikasi risiko tempat kerja, melatih petugas, dan melakukan latihan.', 'SK regu penanggulangan kebakaran, rekaman latihan / simulasi (modul Tanggap Darurat).', 12],
        ]],
        ['title' => 'Panitia Pembina Keselamatan dan Kesehatan Kerja serta Tata Cara Penunjukan Ahli Keselamatan Kerja', 'number' => 'Permenaker No. 4 Tahun 1987', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'K3', 'eff' => '1987-01-01', 'status' => 'Dicabut', 'amended' => 'Dicabut dan diganti Permenaker No. 13 Tahun 2025 tentang Panitia Pembina Keselamatan dan Kesehatan Kerja', 'y2026' => 'revoke', 'obl' => []],
        ['title' => 'Pengendalian Bahan Kimia Berbahaya di Tempat Kerja', 'number' => 'Kepmenaker No. 187 Tahun 1999', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'Bahan Berbahaya (B3)', 'eff' => null, 'obl' => [
            ['', 'Menyusun daftar bahan kimia berbahaya, menyediakan lembar data keselamatan (SDS) dan label, serta melatih pekerja yang menanganinya.', 'Register bahan kimia dan SDS berlaku (modul Bahan Kimia & SDS), rekaman pelatihan.', 12],
        ]],
        ['title' => 'Kesehatan Kerja', 'number' => 'PP No. 88 Tahun 2019', 'issuer' => $P, 'type' => RG_TYPES[1], 'cat' => 'Kesehatan Kerja', 'eff' => null, 'obl' => [
            ['', 'Menyelenggarakan upaya kesehatan kerja (promotif, preventif, kuratif, rehabilitatif) bagi pekerja.', 'Program kesehatan kerja, hasil MCU, catatan penyakit akibat kerja (modul Kesehatan Kerja).', 12],
        ]],
        ['title' => 'K3 Pesawat Angkat dan Pesawat Angkut', 'number' => 'Permenaker No. 8 Tahun 2020', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'K3', 'eff' => null, 'obl' => [
            ['', 'Memeriksa dan menguji pesawat angkat / angkut secara berkala oleh PJK3 / pengawas dan mengoperasikannya hanya dengan operator ber-SIO.', 'SKP dan laporan uji, SIO operator (modul Pesawat & Instalasi PJK3).', 12],
        ]],
        ['title' => 'K3 Bejana Tekanan dan Tangki Timbun', 'number' => 'Permenaker No. 37 Tahun 2016', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'K3', 'eff' => null, 'obl' => [
            ['', 'Memeriksa dan menguji bejana tekanan dan tangki timbun secara berkala oleh PJK3 / pengawas.', 'SKP dan laporan uji (modul Pesawat & Instalasi PJK3).', 12],
        ]],
        ['title' => 'K3 Pesawat Tenaga dan Produksi', 'number' => 'Permenaker No. 38 Tahun 2016', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'K3', 'eff' => null, 'obl' => [
            ['', 'Memeriksa dan menguji pesawat tenaga dan produksi secara berkala dan memastikan operator berkompeten.', 'SKP dan laporan uji, SIO operator (modul Pesawat & Instalasi PJK3).', 12],
        ]],
        ['title' => 'K3 Elevator dan Eskalator', 'number' => 'Permenaker No. 6 Tahun 2017', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'K3', 'eff' => null, 'obl' => [
            ['', 'Memeriksa dan menguji elevator / eskalator secara berkala oleh PJK3 / pengawas.', 'SKP dan laporan uji (modul Pesawat & Instalasi PJK3).', 12],
        ]],
        ['title' => 'K3 Listrik di Tempat Kerja', 'number' => 'Permenaker No. 12 Tahun 2015', 'issuer' => $M, 'type' => RG_TYPES[3], 'cat' => 'K3', 'eff' => null, 'obl' => [
            ['', 'Memeriksa dan menguji instalasi listrik dan penyalur petir secara berkala dan menempatkan personel yang kompeten.', 'SKP dan laporan uji instalasi listrik / penyalur petir (modul Pesawat & Instalasi PJK3).', 12],
        ]],
    ];
}

/**
 * Muat daftar awal: peraturan yang nomornya belum ada ditambahkan (keberlakuan = Dalam Kajian); kewajiban awal hanya ditambahkan ke
 * peraturan yang BELUM punya kewajiban. Tidak menimpa data yang ada selain status kepatuhan yang kemudian dihitung dari kewajiban.
 * @return array{regs:int,obl:int,skipped:int}
 */
function rg_load_starter(): array { return rg_insert_starter(rg_starter()); }

/** Sisipkan daftar peraturan awal (lihat rg_load_starter). Kunci opsional: status (law_status), note (catatan keberlakuan). */
function rg_insert_starter(array $items): array
{
    $pdo = db();
    $have = [];
    foreach (rg_q('SELECT id, number FROM regulations WHERE deleted_at IS NULL') as $r) $have[rg_norm_number((string)$r['number'])] = (int)$r['id'];
    $nReg = 0; $nObl = 0; $skip = 0; $touched = [];
    $pdo->beginTransaction();
    try {
        foreach ($items as $s) {
            $key = rg_norm_number($s['number']);
            if (isset($have[$key])) { $rid = $have[$key]; $skip++; }
            else {
                $pdo->prepare('INSERT INTO regulations (title, number, issuer, category, effective_date, compliance, reg_type, law_status, amended_by, applicability, applicability_note, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$s['title'], $s['number'], $s['issuer'], $s['cat'], $s['eff'], 'Belum Dievaluasi', $s['type'], $s['status'] ?? (!empty($s['amended']) ? 'Diubah' : 'Berlaku'), $s['amended'] ?? null, 'Dalam Kajian',
                        $s['note'] ?? null, 'Daftar awal (usulan): verifikasi nomor, status berlaku, dan penerapannya ke JDIH / ahli hukum / ahli K3.']);
                $rid = (int)$pdo->lastInsertId(); $have[$key] = $rid; $nReg++;
            }
            if ((int)rg_v('SELECT COUNT(*) FROM reg_obligations WHERE regulation_id = ? AND deleted_at IS NULL', [$rid]) > 0) continue;
            foreach ($s['obl'] as [$clause, $text, $evidence, $freq]) {
                $pdo->prepare('INSERT INTO reg_obligations (regulation_id, clause, obligation, evidence_required, frequency_months, applicability, compliance, eval_status, notes) VALUES (?,?,?,?,?,?,?,?,?)')
                    ->execute([$rid, $clause ?: null, $text, $evidence, $freq, 'Berlaku', 'Belum Dievaluasi', 'Belum Dievaluasi', 'Kewajiban awal (usulan): sesuaikan dengan kondisi dan bunyi pasal yang berlaku, tetapkan penanggung jawab.']);
                $oid = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE reg_obligations SET code = ? WHERE id = ?')->execute([sprintf('KW-%s-%04d', date('Y'), $oid), $oid]);
                $nObl++;
            }
            $touched[] = $rid;
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    foreach (array_unique($touched) as $rid) rg_sync_regulation((int)$rid);
    return ['regs' => $nReg, 'obl' => $nObl, 'skipped' => $skip];
}


// ---------------------------------------------------------------- pembaruan 2026 (UU No. 27 Tahun 2026)

/**
 * Kewajiban hukum K3 dan SMK3 menurut UU No. 27 Tahun 2026 (Pasal 128-133, 259-264, 286), disusun ulang dengan kalimat sendiri.
 * Nomor pasal berasal dari teks dan ringkasan publik: verifikasi ke JDIH. Siklus evaluasi adalah usulan kebijakan internal.
 */
function rg_uu27_obligations(): array
{
    return [
        ['Pasal 128 ayat (1)', 'Menerapkan K3 untuk mencegah kecelakaan kerja dan penyakit akibat kerja, mengacu pada peraturan dan standar K3.', 'Program K3, SOP, hasil inspeksi, daftar bahaya dan pengendalian (modul HIRA, Inspeksi K3).', 12],
        ['Pasal 129', 'Menyelenggarakan upaya K3 yang melindungi kesehatan fisik dan mental pekerja, termasuk risiko psikososial.', 'Penilaian risiko psikososial, program kesehatan kerja, mekanisme konseling dan pengaduan internal.', 12],
        ['Pasal 130 ayat (1)-(5)', 'Menerapkan SMK3 terintegrasi dengan sistem manajemen perusahaan bila mempekerjakan paling sedikit 100 pekerja atau berisiko tinggi, mencakup kebijakan, perencanaan, pelaksanaan, pemantauan dan evaluasi, serta peninjauan dan peningkatan kinerja.', 'Manual SMK3, hasil audit SMK3 PP 50/2012, tinjauan manajemen (modul Audit, Tinjauan Manajemen).', 12],
        ['Pasal 130 ayat (6) huruf a', 'Menyediakan tempat kerja yang memenuhi standar K3.', 'Inspeksi tempat kerja, uji peralatan, pengukuran lingkungan kerja (modul Inspeksi K3, Paparan Kerja, Pesawat & Instalasi PJK3).', 12],
        ['Pasal 130 ayat (6) huruf b', 'Melaksanakan identifikasi bahaya dan penilaian manajemen risiko secara berkala.', 'HIRA terbaru, tinjauan risiko berkala (modul HIRA).', 12],
        ['Pasal 130 ayat (6) huruf c', 'Menyediakan alat pelindung diri atas biaya perusahaan.', 'Matriks APD, catatan distribusi (modul APD).', 12],
        ['Pasal 130 ayat (6) huruf d', 'Menyediakan fasilitas pertolongan pertama, ruang kesehatan kerja, dan sarana transportasi darurat.', 'Inspeksi fasilitas P3K, ruang kesehatan, sarana transportasi darurat (modul Inspeksi Aset, Tanggap Darurat).', 12],
        ['Pasal 130 ayat (6) huruf e', 'Memberikan pelatihan K3 secara rutin.', 'Matriks kompetensi, jadwal dan daftar hadir pelatihan (modul Pelatihan).', 12],
        ['Pasal 130 ayat (6) huruf f', 'Memeriksa kesehatan pekerja secara berkala paling sedikit satu kali dalam satu tahun, dan menindaklanjuti hasilnya.', 'Hasil MCU berkala dan tindak lanjut (modul Kesehatan Kerja / MCU).', 12],
        ['Pasal 130 ayat (6) huruf g', 'Melaporkan kecelakaan kerja, penyakit akibat kerja, dan situasi berbahaya kepada instansi terkait.', 'Laporan ke Disnaker / BPJS beserta tanda terima (modul Insiden, Lapor Eksternal).', 3],
        ['Pasal 130 ayat (7)', 'Memiliki program pencegahan kecelakaan kerja dan penyakit akibat kerja (berlaku bagi setiap perusahaan).', 'Program pencegahan tahunan dan evaluasinya.', 12],
        ['Pasal 131 dan 307', 'Membentuk Komite K3 dengan unsur pengusaha dan pekerja (P2K3 yang sudah ada disebut Komite K3), dan menjalankan tugasnya.', 'SK Komite K3, notulen rapat, tindak lanjut (modul P2K3).', 6],
        ['Pasal 259 dan 264', 'Memberi akses dan data kepada pengawas ketenagakerjaan, menyampaikan laporan yang diwajibkan, dan menindaklanjuti rekomendasi hasil pemeriksaan.', 'Laporan pemeriksaan pengawas dan register tindak lanjut (modul Temuan Audit, CAPA).', 6],
        ['Pasal 286', 'Tidak mengabaikan kewajiban K3 yang dapat berakibat disabilitas total tetap atau kematian; mampu membuktikan pengendalian risiko dan pengawasan manajemen.', 'Register risiko kritis, verifikasi pengendalian kritis, rekaman tindakan perbaikan (modul HIRA, CAPA).', 12],
    ];
}

/** Status register terhadap pembaruan 2026: [kunci => ['label' => ..., 'ok' => bool, 'note' => ...]] */
function rg_2026_status(): array
{
    $find = function (string $num): ?array {
        $k = rg_norm_number($num);
        foreach (rg_q('SELECT id, number, law_status, applicability_note FROM regulations WHERE deleted_at IS NULL') as $r) if (rg_norm_number((string)$r['number']) === $k) return $r;
        return null;
    };
    $uu = $find('UU No. 27 Tahun 2026'); $old = $find('UU No. 13 Tahun 2003'); $pm = $find('Permenaker No. 13 Tahun 2025'); $p4 = $find('Permenaker No. 4 Tahun 1987'); $kd = $find('Kepdirjen PPK dan K3 No. 5/94/2026');
    $pp = $find('PP No. 50 Tahun 2012');
    return [
        ['label' => 'UU No. 27 Tahun 2026 tercatat di register', 'ok' => $uu !== null, 'note' => $uu ? 'Sudah ada' : 'Belum ada: akan ditambahkan beserta 14 kewajiban hukumnya'],
        ['label' => 'UU No. 13 Tahun 2003 berstatus Dicabut', 'ok' => $old === null || ($old['law_status'] ?? '') === 'Dicabut', 'note' => $old === null ? 'Tidak ada di register' : (($old['law_status'] ?? '') === 'Dicabut' ? 'Sudah dicabut' : 'Status masih ' . ($old['law_status'] ?: 'Berlaku'))],
        ['label' => 'Permenaker No. 13 Tahun 2025 (P2K3) tercatat', 'ok' => $pm !== null, 'note' => $pm ? 'Sudah ada' : 'Belum ada: akan ditambahkan'],
        ['label' => 'Permenaker No. 4 Tahun 1987 berstatus Dicabut', 'ok' => $p4 === null || ($p4['law_status'] ?? '') === 'Dicabut', 'note' => $p4 === null ? 'Tidak ada di register' : (($p4['law_status'] ?? '') === 'Dicabut' ? 'Sudah dicabut' : 'Status masih ' . ($p4['law_status'] ?: 'Berlaku'))],
        ['label' => 'Kepdirjen PPK dan K3 No. 5/94/2026 (pembinaan Ahli K3) tercatat', 'ok' => $kd !== null, 'note' => $kd ? 'Sudah ada' : 'Belum ada: akan ditambahkan'],
        ['label' => 'PP No. 50 Tahun 2012 memuat catatan status 2026', 'ok' => $pp === null || (strpos((string)($pp['applicability_note'] ?? ''), '27 Tahun 2026') !== false), 'note' => $pp === null ? 'Tidak ada di register' : ((strpos((string)($pp['applicability_note'] ?? ''), '27 Tahun 2026') !== false) ? 'Sudah ada catatan' : 'Catatan keberlakuan belum diperbarui')],
    ];
}

/**
 * Terapkan pembaruan register ke UU No. 27 Tahun 2026 (idempotent): tambah peraturan baru, tandai yang dicabut, dan beri catatan pada PP 50/2012.
 * Hanya mengubah status / catatan peraturan yang sudah ada; tidak menghapus apa pun. Jejak audit dicatat oleh pemanggil.
 * @return array{regs:int,obl:int,updated:int}
 */
function rg_apply_2026(): array
{
    $pdo = db();
    $new = rg_insert_starter(array_values(array_filter(rg_starter(), fn($x) => ($x['y2026'] ?? null) === true)));
    $upd = 0;
    $have = [];
    foreach (rg_q('SELECT id, number, law_status, applicability_note FROM regulations WHERE deleted_at IS NULL') as $r) $have[rg_norm_number((string)$r['number'])] = $r;
    foreach (rg_starter() as $x) {
        $mode = $x['y2026'] ?? null; if ($mode !== 'revoke' && $mode !== 'note') continue;
        $r = $have[rg_norm_number($x['number'])] ?? null; if (!$r) continue;
        if ($mode === 'revoke' && ($r['law_status'] ?? '') !== 'Dicabut') {
            $pdo->prepare("UPDATE regulations SET law_status = 'Dicabut', amended_by = ? WHERE id = ?")->execute([$x['amended'], (int)$r['id']]);
            rg_sync_regulation((int)$r['id']); $upd++;
        } elseif ($mode === 'note' && !(strpos((string)($r['applicability_note'] ?? ''), '27 Tahun 2026') !== false)) {
            $cur = trim((string)($r['applicability_note'] ?? ''));
            $pdo->prepare('UPDATE regulations SET applicability_note = ? WHERE id = ?')->execute([($cur !== '' ? $cur . "\n" : '') . $x['note'], (int)$r['id']]);
            $upd++;
        }
    }
    return ['regs' => $new['regs'], 'obl' => $new['obl'], 'updated' => $upd];
}
