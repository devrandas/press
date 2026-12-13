<?php
/**
 * Register Bahan Kimia & SDS (LDKB): inventaris, SDS dengan masa berlaku, lokasi simpan, dan kompatibilitas penyimpanan.
 * Rujukan: Kepmenaker KEP.187/MEN/1999 (pengendalian bahan kimia berbahaya di tempat kerja) dan Permenaker 5/2018 (K3 lingkungan kerja).
 * Verifikasi pasal dan ketentuan terbaru dengan Disnaker / ahli K3 setempat; angka kebijakan yang dapat diatur ada di `.env`.
 *
 * Tabel:
 *   chem_locations  : lokasi simpan (gudang, lemari, rak, bay) beserta fasilitas pengaman. Modul di modules.json (CRUD generik).
 *                     facility_status / facility_note DIHITUNG dari bahan yang disimpan di sana (kim_sync_location).
 *   chemicals       : register / inventaris bahan kimia (nama, CAS, bahaya GHS, kelas kompatibilitas, NAB). Modul di modules.json.
 *                     total_qty, sds_version, sds_expiry, sds_status DIHITUNG (kim_sync_chemical), bukan diisi di form.
 *   chemical_sds    : riwayat versi SDS per bahan beserta masa berlaku dan berkas. BUKAN modul CRUD generik: dikelola di
 *                     kimia_view.php (unggah berkas). SDS terbaru (tanggal terbit) = SDS aktif; versi lama = Digantikan.
 *   chemical_stock  : stok per bahan per lokasi (modul di modules.json). Satuan mengikuti bahan. compat_status / compat_note
 *                     DIHITUNG dari bahan lain di lokasi yang sama (matriks KIM_RULES).
 *
 * Skema dibuat otomatis (kim_ensure_schema) atau jalankan migrate_kimia.sql bila user MySQL tak punya hak CREATE.
 * Opsi .env: KIMIA_SDS_VALID_YEARS (masa berlaku SDS bila tidak diisi; bawaan 5), KIMIA_SDS_WARN_DAYS (peringatan sebelum
 * kedaluwarsa; bawaan 90). Keduanya KEBIJAKAN INTERNAL, bukan angka dari regulasi: sesuaikan dengan prosedur perusahaan.
 */

const KIM_CLASS_NONE = 'Lainnya / Tidak Berbahaya';
/** Kelas kompatibilitas penyimpanan (harus sama persis dengan opsi di modules.json) */
const KIM_CLASSES = ['Mudah Terbakar', 'Pengoksidasi', 'Asam', 'Basa / Alkali', 'Beracun', 'Reaktif terhadap Air', 'Peroksida Organik', 'Gas Bertekanan', KIM_CLASS_NONE];

/**
 * Pasangan kelas yang TIDAK BOLEH disimpan di lokasi yang sama: [kelas A, kelas B, alasan].
 * Ini pedoman umum tingkat kelas, bukan pengganti SDS bagian 7 (penanganan & penyimpanan) dan bagian 10 (stabilitas & reaktivitas).
 * Bahan dengan dua sifat (mis. asam nitrat = Asam + Pengoksidasi) diberi kelas kedua. Perketat / sesuaikan di sini bila kebijakan berubah.
 */
const KIM_RULES = [
    ['Mudah Terbakar', 'Pengoksidasi', 'Pengoksidasi mempercepat pembakaran bahan mudah terbakar (risiko kebakaran / ledakan).'],
    ['Asam', 'Basa / Alkali', 'Asam dan basa bereaksi dengan melepas panas hebat (percikan, uap korosif).'],
    ['Asam', 'Pengoksidasi', 'Asam dapat bereaksi dengan pengoksidasi dan melepas gas beracun / korosif (mis. klorin dari hipoklorit + asam).'],
    ['Asam', 'Reaktif terhadap Air', 'Bahan reaktif air bereaksi hebat dengan larutan asam (panas, gas mudah terbakar).'],
    ['Basa / Alkali', 'Reaktif terhadap Air', 'Bahan reaktif air bereaksi hebat dengan larutan basa (panas, gas mudah terbakar).'],
    ['Pengoksidasi', 'Reaktif terhadap Air', 'Bahan reaktif air bersama pengoksidasi berisiko menyala atau meledak.'],
];
/** Peroksida organik: tidak stabil terhadap panas & kontaminasi, jadi dipisahkan dari kelas lain mana pun */
const KIM_PEROXIDE_REASON = 'Peroksida organik tidak stabil terhadap panas dan kontaminasi: simpan terpisah dari kelas bahan lain (suhu terkendali).';

/** Fasilitas pengaman lokasi simpan (kolom => label) */
const KIM_FAC = [
    'has_containment'     => 'penampung tumpahan (secondary containment)',
    'has_spill_kit'       => 'spill kit',
    'has_eyewash'         => 'pencuci mata / shower darurat',
    'has_fire_protection' => 'proteksi kebakaran (APAR)',
    'has_ventilation'     => 'ventilasi',
];
const KIM_NEEDS_EYEWASH = ['Asam', 'Basa / Alkali', 'Beracun'];
const KIM_NEEDS_FIRE    = ['Mudah Terbakar', 'Pengoksidasi', 'Peroksida Organik', 'Gas Bertekanan'];

const KIM_SDS_LANG   = ['Indonesia', 'Inggris', 'Dwibahasa (Indonesia - Inggris)'];
const KIM_SDS_SOURCE = ['Pemasok', 'Produsen', 'Internal'];
const KIM_SDS_EXT    = ['pdf', 'doc', 'docx', 'png', 'jpg', 'jpeg'];   // subset DOC_EXT (includes/dokumen.php); isi berkas divalidasi doc_check_file()

function kim_tables(): array { return ['chem_locations', 'chemicals', 'chemical_sds', 'chemical_stock']; }
function kim_sds_years(): int { return max(1, (int)env('KIMIA_SDS_VALID_YEARS', 5)); }
function kim_warn_days(): int { return max(0, (int)env('KIMIA_SDS_WARN_DAYS', 90)); }

// ---------------------------------------------------------------- skema

/** Pernyataan CREATE TABLE IF NOT EXISTS, berurutan menurut ketergantungan kunci asing */
function kim_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `chem_locations` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `loc_type` VARCHAR(60) NULL,
  `area` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `has_containment` VARCHAR(5) NULL DEFAULT 'Tidak',
  `has_spill_kit` VARCHAR(5) NULL DEFAULT 'Tidak',
  `has_eyewash` VARCHAR(5) NULL DEFAULT 'Tidak',
  `has_fire_protection` VARCHAR(5) NULL DEFAULT 'Tidak',
  `has_ventilation` VARCHAR(5) NULL DEFAULT 'Tidak',
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  `facility_status` VARCHAR(30) NULL,
  `facility_note` TEXT NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_chl_status` (`status`, `facility_status`),
  CONSTRAINT fk_chl_dept FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `chemicals` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `cas_no` VARCHAR(30) NULL,
  `supplier_id` INT NULL,
  `manufacturer` VARCHAR(190) NULL,
  `physical_state` VARCHAR(20) NULL,
  `compat_class` VARCHAR(40) NULL,
  `compat_class2` VARCHAR(40) NULL,
  `signal_word` VARCHAR(20) NULL,
  `ghs_codes` VARCHAR(190) NULL,
  `hazard_stmt` TEXT NULL,
  `is_b3` VARCHAR(5) NULL DEFAULT 'Tidak',
  `un_no` VARCHAR(12) NULL,
  `nab_value` DECIMAL(12,3) NULL,
  `nab_unit` VARCHAR(10) NULL,
  `ppe_required` VARCHAR(255) NULL,
  `incompat_note` TEXT NULL,
  `department_id` INT NULL,
  `use_desc` VARCHAR(255) NULL,
  `unit` VARCHAR(10) NULL DEFAULT 'kg',
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  `total_qty` DECIMAL(14,2) NULL,
  `sds_version` VARCHAR(60) NULL,
  `sds_expiry` DATE NULL,
  `sds_status` VARCHAR(30) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_chem_status` (`status`, `sds_status`),
  CONSTRAINT fk_chem_supplier FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(id) ON DELETE SET NULL,
  CONSTRAINT fk_chem_dept FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `chemical_sds` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `chemical_id` INT NULL,
  `version` VARCHAR(60) NULL,
  `issue_date` DATE NULL,
  `expiry_date` DATE NULL,
  `language` VARCHAR(40) NULL,
  `source` VARCHAR(20) NULL,
  `status` VARCHAR(30) NULL,
  `file_stored` VARCHAR(64) NULL,
  `file_orig` VARCHAR(190) NULL,
  `file_size` INT NULL,
  `file_sha256` CHAR(64) NULL,
  `notes` VARCHAR(500) NULL,
  `uploaded_by_id` INT NULL,
  `uploaded_by` VARCHAR(150) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_sds_chemical` (`chemical_id`, `issue_date`),
  CONSTRAINT fk_sds_chemical FOREIGN KEY (`chemical_id`) REFERENCES `chemicals`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `chemical_stock` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `chemical_id` INT NULL,
  `location_id` INT NULL,
  `quantity` DECIMAL(12,2) NULL,
  `unit` VARCHAR(10) NULL,
  `container` VARCHAR(40) NULL,
  `batch_no` VARCHAR(120) NULL,
  `received_date` DATE NULL,
  `expiry_date` DATE NULL,
  `compat_status` VARCHAR(20) NULL,
  `compat_note` TEXT NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_chs_chemical` (`chemical_id`),
  KEY `k_chs_location` (`location_id`, `compat_status`),
  CONSTRAINT fk_chs_chemical FOREIGN KEY (`chemical_id`) REFERENCES `chemicals`(id) ON DELETE SET NULL,
  CONSTRAINT fk_chs_location FOREIGN KEY (`location_id`) REFERENCES `chem_locations`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

/** Tabel siap? Membuat tabel bila belum ada (butuh hak CREATE) dan, sekali per hari per sesi, menyelaraskan status SDS yang bergantung tanggal. */
function kim_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (!mutu_ensure_schema()) throw new RuntimeException('tabel suppliers (modul Mutu) belum ada');   // chemicals.supplier_id merujuk suppliers
        if (empty($_SESSION['_kim_schema'])) {
            foreach (kim_ddl() as $sql) db()->exec($sql);
            $_SESSION['_kim_schema'] = 1;
        }
        if (($_SESSION['_kim_day'] ?? '') !== date('Y-m-d')) {   // "Segera Kedaluwarsa" / "Kedaluwarsa" bergantung tanggal hari ini
            kim_sync_all();
            $_SESSION['_kim_day'] = date('Y-m-d');
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES kimia schema: ' . $e->getMessage());
        return $ok = false;
    }
}
function kim_ready(): bool { return kim_ensure_schema(); }

/** Jumlah tanpa nol di belakang koma: 12,50 -> "12,5"; 1000,00 -> "1.000" */
function kim_qty($v): string { return rtrim(rtrim(number_format((float)$v, 2, ',', '.'), '0'), ','); }

function kim_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function kim_v(string $sql, array $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetchColumn(); }

// ---------------------------------------------------------------- kompatibilitas

/** Kelas bahaya efektif sebuah bahan (kelas utama + kelas kedua, tanpa "Lainnya") */
function kim_chem_classes(array $c): array
{
    $o = [];
    foreach (['compat_class', 'compat_class2'] as $k) {
        $v = trim((string)($c[$k] ?? ''));
        if ($v !== '' && $v !== KIM_CLASS_NONE) $o[$v] = true;
    }
    return array_keys($o);
}

/** Alasan dua kelas tidak boleh bersama, atau null bila boleh */
function kim_pair_reason(string $a, string $b): ?string
{
    if ($a === $b) return null;
    if ($a === 'Peroksida Organik' || $b === 'Peroksida Organik') return KIM_PEROXIDE_REASON;
    foreach (KIM_RULES as [$x, $y, $why]) {
        if (($a === $x && $b === $y) || ($a === $y && $b === $x)) return $why;
    }
    return null;
}

/** Konflik pertama antara dua bahan: [kelas bahan 1, kelas bahan 2, alasan] atau null */
function kim_chem_conflict(array $c1, array $c2): ?array
{
    foreach (kim_chem_classes($c1) as $a) {
        foreach (kim_chem_classes($c2) as $b) {
            $why = kim_pair_reason($a, $b);
            if ($why !== null) return [$a, $b, $why];
        }
    }
    return null;
}

/** Bahan yang benar-benar tersimpan (stok > 0) di satu lokasi, satu baris per bahan */
function kim_location_chems(int $locId): array
{
    return kim_q('SELECT c.id, c.code, c.name, c.physical_state, c.compat_class, c.compat_class2, SUM(s.quantity) AS qty
        FROM chemical_stock s JOIN chemicals c ON c.id = s.chemical_id
        WHERE s.location_id = ? AND s.deleted_at IS NULL AND c.deleted_at IS NULL AND s.quantity > 0
        GROUP BY c.id, c.code, c.name, c.physical_state, c.compat_class, c.compat_class2
        ORDER BY c.name, c.id', [$locId]);
}

/** Semua pasangan bahan yang bertentangan di satu lokasi: [['a' => bahan, 'b' => bahan, 'ca' => kelas, 'cb' => kelas, 'why' => alasan], ...] */
function kim_location_conflicts(int $locId): array
{
    $chems = kim_location_chems($locId); $out = []; $n = count($chems);
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $x = kim_chem_conflict($chems[$i], $chems[$j]);
            if ($x) $out[] = ['a' => $chems[$i], 'b' => $chems[$j], 'ca' => $x[0], 'cb' => $x[1], 'why' => $x[2]];
        }
    }
    return $out;
}

// ---------------------------------------------------------------- status SDS & sinkronisasi turunan

function kim_add_years(string $date, int $years): ?string
{
    try { $d = new DateTime($date); $d->modify('+' . $years . ' years'); return $d->format('Y-m-d'); }
    catch (Throwable $e) { return null; }
}

/** Status SDS aktif dari tanggal kedaluwarsanya */
function kim_sds_status(?string $expiry): string
{
    if (!$expiry) return 'Berlaku';
    if ($expiry < date('Y-m-d')) return 'Kedaluwarsa';
    if ($expiry <= date('Y-m-d', strtotime('+' . kim_warn_days() . ' days'))) return 'Segera Kedaluwarsa';
    return 'Berlaku';
}

/** Bahan mengikuti SDS terbaru (tanggal terbit terbaru; bila sama, yang dibuat terakhir) dan total stok; versi lama menjadi Digantikan */
function kim_sync_chemical(int $id): void
{
    if ($id < 1) return;
    $rows = kim_q('SELECT id, version, issue_date, expiry_date FROM chemical_sds
        WHERE chemical_id = ? AND deleted_at IS NULL ORDER BY issue_date DESC, id DESC', [$id]);
    $up = db()->prepare('UPDATE chemical_sds SET status = ? WHERE id = ?');
    foreach ($rows as $i => $r) $up->execute([$i === 0 ? kim_sds_status($r['expiry_date']) : 'Digantikan', (int)$r['id']]);
    $cur = $rows[0] ?? null;
    $total = (float)kim_v('SELECT COALESCE(SUM(quantity), 0) FROM chemical_stock WHERE chemical_id = ? AND deleted_at IS NULL', [$id]);
    db()->prepare('UPDATE chemicals SET sds_version = ?, sds_expiry = ?, sds_status = ?, total_qty = ? WHERE id = ?')
        ->execute([$cur['version'] ?? null, $cur['expiry_date'] ?? null, $cur ? kim_sds_status($cur['expiry_date']) : 'Belum Ada SDS', $total, $id]);
}

/** Status kompatibilitas tiap baris stok di lokasi, dan kelengkapan fasilitas lokasi, dihitung dari bahan yang tersimpan */
function kim_sync_location(int $id): void
{
    if ($id < 1) return;
    $chems = kim_location_chems($id);

    // 1) kompatibilitas
    $notes = []; $n = count($chems);
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $x = kim_chem_conflict($chems[$i], $chems[$j]);
            if (!$x) continue;
            $notes[(int)$chems[$i]['id']][] = 'Tidak boleh disimpan bersama ' . $chems[$j]['code'] . ' ' . $chems[$j]['name'] . ' (' . $x[0] . ' × ' . $x[1] . '): ' . $x[2];
            $notes[(int)$chems[$j]['id']][] = 'Tidak boleh disimpan bersama ' . $chems[$i]['code'] . ' ' . $chems[$i]['name'] . ' (' . $x[1] . ' × ' . $x[0] . '): ' . $x[2];
        }
    }
    $up = db()->prepare('UPDATE chemical_stock SET compat_status = ?, compat_note = ? WHERE id = ?');
    foreach (kim_q('SELECT id, chemical_id, quantity FROM chemical_stock WHERE location_id = ? AND deleted_at IS NULL', [$id]) as $l) {
        $nt = ((float)$l['quantity'] > 0) ? ($notes[(int)$l['chemical_id']] ?? []) : [];
        $up->execute([$nt ? 'Tidak Sesuai' : 'Sesuai', $nt ? mb_substr(implode("\n", $nt), 0, 2000) : null, (int)$l['id']]);
    }

    // 2) fasilitas yang dibutuhkan oleh bahan yang tersimpan
    $loc = kim_q('SELECT * FROM chem_locations WHERE id = ?', [$id])[0] ?? null;
    if (!$loc) return;
    $need = [];
    foreach ($chems as $c) {
        $cl = kim_chem_classes($c);
        if (!$cl) continue;
        $need['has_ventilation'] = true;
        if ((string)$c['physical_state'] === 'Cair') { $need['has_containment'] = true; $need['has_spill_kit'] = true; }
        if (array_intersect($cl, KIM_NEEDS_EYEWASH)) $need['has_eyewash'] = true;
        if (array_intersect($cl, KIM_NEEDS_FIRE)) $need['has_fire_protection'] = true;
    }
    $miss = [];
    foreach (KIM_FAC as $col => $label) if (!empty($need[$col]) && (string)($loc[$col] ?? '') !== 'Ya') $miss[] = $label;
    $status = !$chems ? 'Belum Ada Stok' : ($miss ? 'Tidak Lengkap' : 'Lengkap');
    db()->prepare('UPDATE chem_locations SET facility_status = ?, facility_note = ? WHERE id = ?')
        ->execute([$status, $miss ? 'Belum ada: ' . implode(', ', $miss) . '.' : null, $id]);
}

function kim_sync_all(): void
{
    foreach (db()->query('SELECT id FROM chemicals WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $i) kim_sync_chemical((int)$i);
}

/** Dipanggil setelah data disimpan, dihapus, atau SDS berubah ($before = kondisi sebelum diubah, untuk kasus stok dipindah bahan / lokasi) */
function kim_after_change(string $table, int $id, ?array $before = null): void
{
    if (!in_array($table, kim_tables(), true) || !kim_ensure_schema()) return;
    try {
        switch ($table) {
            case 'chemical_stock':
                $r = kim_q('SELECT chemical_id, location_id FROM chemical_stock WHERE id = ?', [$id])[0] ?? [];
                foreach (array_unique(array_filter([(int)($r['chemical_id'] ?? 0), (int)($before['chemical_id'] ?? 0)])) as $i) kim_sync_chemical($i);
                foreach (array_unique(array_filter([(int)($r['location_id'] ?? 0), (int)($before['location_id'] ?? 0)])) as $i) kim_sync_location($i);
                break;
            case 'chemicals':
                db()->prepare('UPDATE chemical_stock s JOIN chemicals c ON c.id = s.chemical_id SET s.unit = c.unit WHERE s.chemical_id = ?')->execute([$id]);   // satuan stok mengikuti bahan
                kim_sync_chemical($id);
                foreach (kim_q('SELECT DISTINCT location_id FROM chemical_stock WHERE chemical_id = ? AND location_id IS NOT NULL', [$id]) as $l) kim_sync_location((int)$l['location_id']);   // kelas / wujud berubah
                break;
            case 'chem_locations':
                kim_sync_location($id);
                break;
            case 'chemical_sds':
                $r = kim_q('SELECT chemical_id FROM chemical_sds WHERE id = ?', [$id])[0] ?? [];
                foreach (array_unique(array_filter([(int)($r['chemical_id'] ?? 0), (int)($before['chemical_id'] ?? 0)])) as $i) kim_sync_chemical($i);
                break;
        }
    } catch (Throwable $e) { error_log('QHSES kim_after_change: ' . $e->getMessage()); }
}

// ---------------------------------------------------------------- perhitungan sebelum simpan (hook_before_save)

function kim_before_save(string $table, array &$d, ?int $id): void
{
    if ($table === 'chemical_stock') {   // satuan selalu mengikuti bahan (tidak ada campuran satuan dalam satu bahan)
        $u = !empty($d['chemical_id']) ? kim_v('SELECT unit FROM chemicals WHERE id = ?', [(int)$d['chemical_id']]) : null;
        $d['unit'] = ($u === false || $u === '') ? null : $u;
    }
    if ($table === 'chemicals') {
        if (!empty($d['cas_no'])) $d['cas_no'] = trim((string)$d['cas_no']);
        if (!empty($d['un_no']) && preg_match('/(\d{4})/', (string)$d['un_no'], $m)) $d['un_no'] = 'UN' . $m[1];
    }
}

/** Nomor CAS valid? Format dan digit pemeriksa (jumlah digit kiri-ke-kanan dari belakang × 1, 2, 3, ... mod 10) */
function kim_cas_valid(string $cas): bool
{
    if (!preg_match('/^(\d{2,7})-(\d{2})-(\d)$/', $cas, $m)) return false;
    $digits = strrev($m[1] . $m[2]); $sum = 0;
    for ($i = 0, $n = strlen($digits); $i < $n; $i++) $sum += (int)$digits[$i] * ($i + 1);
    return $sum % 10 === (int)$m[3];
}

// ---------------------------------------------------------------- aturan (validasi & hapus)

/** Galat validasi sebelum simpan: [field => pesan] */
function kim_validate(string $t, array $d, ?array $before): array
{
    $e = [];
    $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    $bid = (int)($before['id'] ?? 0);
    switch ($t) {
        case 'chemicals':
            if (!$blank('cas_no') && !kim_cas_valid(trim((string)$d['cas_no'])))
                $e['cas_no'] = 'Nomor CAS tidak valid (format 1234-56-7 dengan digit pemeriksa yang benar). Kosongkan untuk produk campuran / nama dagang.';
            if (!$blank('un_no') && !preg_match('/^(UN)?\s*\d{4}$/i', trim((string)$d['un_no'])))
                $e['un_no'] = 'Nomor UN terdiri dari 4 digit (mis. UN1170).';
            if (!$blank('compat_class2')) {
                if (($d['compat_class2'] ?? '') === ($d['compat_class'] ?? ''))
                    $e['compat_class2'] = 'Kelas kedua harus berbeda dari kelas utama; kosongkan bila tidak ada.';
                elseif (($d['compat_class'] ?? '') === KIM_CLASS_NONE || ($d['compat_class2'] ?? '') === KIM_CLASS_NONE)
                    $e['compat_class2'] = 'Kelas "' . KIM_CLASS_NONE . '" tidak dapat dikombinasikan dengan kelas lain.';
            }
            if (!$blank('nab_value') && $blank('nab_unit')) $e['nab_unit'] = 'Satuan NAB wajib diisi bila nilai NAB diisi.';
            if (($d['status'] ?? '') === 'Tidak Digunakan' && $bid) {
                $q = (float)kim_v('SELECT COALESCE(SUM(quantity), 0) FROM chemical_stock WHERE chemical_id = ? AND deleted_at IS NULL', [$bid]);
                if ($q > 0) $e['status'] = 'Masih ada stok (' . kim_qty($q) . ' ' . ($d['unit'] ?? '') . '). Nolkan atau pindahkan stok di menu Stok Bahan Kimia sebelum menandai Tidak Digunakan.';
            }
            break;
        case 'chem_locations':
            if (($d['status'] ?? '') === 'Nonaktif' && $bid && (int)kim_v('SELECT COUNT(*) FROM chemical_stock WHERE location_id = ? AND deleted_at IS NULL AND quantity > 0', [$bid]))
                $e['status'] = 'Lokasi masih menyimpan bahan (stok > 0). Pindahkan atau nolkan stoknya dulu.';
            break;
        case 'chemical_stock':
            if (!empty($d['chemical_id']) && (int)$d['chemical_id'] !== (int)($before['chemical_id'] ?? 0)
                && kim_v('SELECT status FROM chemicals WHERE id = ?', [(int)$d['chemical_id']]) === 'Tidak Digunakan')
                $e['chemical_id'] = 'Bahan ini berstatus Tidak Digunakan. Ubah status bahan menjadi Aktif bila akan disimpan kembali.';
            if (!empty($d['location_id']) && (int)$d['location_id'] !== (int)($before['location_id'] ?? 0)
                && kim_v('SELECT status FROM chem_locations WHERE id = ?', [(int)$d['location_id']]) === 'Nonaktif')
                $e['location_id'] = 'Lokasi ini Nonaktif. Pilih lokasi aktif atau aktifkan lokasinya.';
            if (!empty($d['received_date']) && !empty($d['expiry_date']) && (string)$d['expiry_date'] < (string)$d['received_date'])
                $e['expiry_date'] = 'Tanggal kedaluwarsa bahan tidak boleh sebelum tanggal diterima.';
            break;
    }
    return $e;
}

/** Alasan data tidak boleh dihapus (sudah punya riwayat), atau null */
function kim_delete_block(string $t, int $id): ?string
{
    if (!in_array($t, kim_tables(), true)) return null;
    $n = fn(string $sql): int => (int)kim_v($sql, [$id]);
    if ($t === 'chemicals' && ($n('SELECT COUNT(*) FROM chemical_sds WHERE chemical_id = ? AND deleted_at IS NULL') || $n('SELECT COUNT(*) FROM chemical_stock WHERE chemical_id = ? AND deleted_at IS NULL')))
        return 'Bahan ini sudah punya SDS atau catatan stok sehingga tidak dapat dihapus (jejak audit). Ubah statusnya menjadi Tidak Digunakan.';
    if ($t === 'chem_locations' && $n('SELECT COUNT(*) FROM chemical_stock WHERE location_id = ? AND deleted_at IS NULL'))
        return 'Lokasi ini masih punya catatan stok sehingga tidak dapat dihapus. Pindahkan / hapus catatan stoknya, atau ubah status lokasi menjadi Nonaktif.';
    return null;
}

// ---------------------------------------------------------------- berkas SDS

function kim_dir(): string { return dirname(__DIR__) . '/uploads/chem'; }
function kim_file_path(?string $stored): ?string
{
    return ($stored && preg_match('/^[a-f0-9]{32}\.dat$/', $stored)) ? kim_dir() . '/' . $stored : null;
}
function kim_mime(string $ext): string { return DOC_EXT[$ext] ?? 'application/octet-stream'; }

/** Simpan berkas SDS ke uploads/chem dengan nama acak. [data kolom|null, galat|null] */
function kim_store_file(array $f): array
{
    $ext = doc_ext($f['name']);
    if (!in_array($ext, KIM_SDS_EXT, true)) return [null, 'Jenis berkas .' . ($ext ?: '?') . ' tidak diterima. Gunakan: ' . implode(', ', KIM_SDS_EXT) . ' (disarankan PDF).'];
    [$ok, $err] = doc_check_file($f);   // ukuran, tanda tangan byte, bukan hanya ekstensi
    if (!$ok) return [null, $err];
    $dir = kim_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return [null, 'Folder uploads/chem tidak dapat dibuat. Pastikan uploads/ dapat ditulis web server.'];
    $guard = "# Berkas SDS hanya boleh diakses lewat kimia_sds_file.php (wajib login). Blokir akses langsung.\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\nOptions -Indexes\n";
    foreach (['index.html' => '', '.htaccess' => $guard] as $n => $c) if (!is_file("$dir/$n")) @file_put_contents("$dir/$n", $c);
    $stored = bin2hex(random_bytes(16)) . '.dat';
    if (!@move_uploaded_file($f['tmp'], "$dir/$stored")) return [null, 'Berkas tidak dapat disimpan. Pastikan folder uploads/chem dapat ditulis web server.'];
    @chmod("$dir/$stored", 0644);
    $orig = preg_replace('/[^\p{L}\p{N}._ ()\-]+/u', '_', basename(str_replace('\\', '/', $f['name'])));
    return [[
        'file_stored' => $stored, 'file_orig' => mb_substr($orig, 0, 190), 'file_size' => (int)filesize("$dir/$stored"),
        'file_sha256' => hash_file('sha256', "$dir/$stored"),
    ], null];
}

// ---------------------------------------------------------------- pembaca data

function kim_chem_fetch(int $id): ?array
{
    $r = kim_q('SELECT c.*, s.name AS supplier_name, d.name AS dept_name
        FROM chemicals c LEFT JOIN suppliers s ON s.id = c.supplier_id LEFT JOIN departments d ON d.id = c.department_id
        WHERE c.id = ? AND c.deleted_at IS NULL', [$id]);
    return $r[0] ?? null;
}
function kim_sds_list(int $chemId): array
{
    return kim_q('SELECT * FROM chemical_sds WHERE chemical_id = ? AND deleted_at IS NULL ORDER BY issue_date DESC, id DESC', [$chemId]);
}
function kim_sds_fetch(int $id): ?array
{
    return kim_q('SELECT * FROM chemical_sds WHERE id = ? AND deleted_at IS NULL', [$id])[0] ?? null;
}
function kim_stock_rows(int $chemId): array
{
    return kim_q('SELECT s.*, l.code AS loc_code, l.name AS loc_name, l.status AS loc_status
        FROM chemical_stock s LEFT JOIN chem_locations l ON l.id = s.location_id
        WHERE s.chemical_id = ? AND s.deleted_at IS NULL ORDER BY l.name, s.id', [$chemId]);
}

/** Baris register (cetak): bahan beserta lokasi simpannya */
function kim_register_rows(bool $activeOnly = true, bool $b3Only = false): array
{
    $w = 'c.deleted_at IS NULL' . ($activeOnly ? " AND (c.status = 'Aktif' OR c.total_qty > 0)" : '') . ($b3Only ? " AND c.is_b3 = 'Ya'" : '');
    $rows = kim_q("SELECT c.*, s.name AS supplier_name FROM chemicals c LEFT JOIN suppliers s ON s.id = c.supplier_id WHERE $w ORDER BY c.name, c.id");
    $locs = [];
    foreach (kim_q('SELECT st.chemical_id, l.name AS loc, SUM(st.quantity) AS qty FROM chemical_stock st JOIN chem_locations l ON l.id = st.location_id
        WHERE st.deleted_at IS NULL AND l.deleted_at IS NULL AND st.quantity > 0 GROUP BY st.chemical_id, l.id, l.name ORDER BY l.name') as $r)
        $locs[(int)$r['chemical_id']][] = $r['loc'] . ' (' . kim_qty($r['qty']) . ')';
    foreach ($rows as &$r) $r['locs'] = implode('; ', $locs[(int)$r['id']] ?? []);
    unset($r);
    return $rows;
}

// ---------------------------------------------------------------- dashboard & pengingat

function kim_stats(): array
{
    if (!kim_ensure_schema()) return [];
    $one = fn(string $sql, array $p = []): int => (int)kim_v($sql, $p);
    $rel = "deleted_at IS NULL AND (status = 'Aktif' OR total_qty > 0)";   // bahan yang masih beredar
    return [
        'active'     => $one("SELECT COUNT(*) FROM chemicals WHERE deleted_at IS NULL AND status = 'Aktif'"),
        'b3'         => $one("SELECT COUNT(*) FROM chemicals WHERE deleted_at IS NULL AND status = 'Aktif' AND is_b3 = 'Ya'"),
        'no_sds'     => $one("SELECT COUNT(*) FROM chemicals WHERE $rel AND sds_status = 'Belum Ada SDS'"),
        'sds_exp'    => $one("SELECT COUNT(*) FROM chemicals WHERE $rel AND sds_status = 'Kedaluwarsa'"),
        'sds_soon'   => $one("SELECT COUNT(*) FROM chemicals WHERE $rel AND sds_status = 'Segera Kedaluwarsa'"),
        'conf_loc'   => $one("SELECT COUNT(DISTINCT s.location_id) FROM chemical_stock s JOIN chem_locations l ON l.id = s.location_id AND l.deleted_at IS NULL WHERE s.deleted_at IS NULL AND s.compat_status = 'Tidak Sesuai'"),
        'fac_bad'    => $one("SELECT COUNT(*) FROM chem_locations WHERE deleted_at IS NULL AND status = 'Aktif' AND facility_status = 'Tidak Lengkap'"),
        'stock_exp'  => $one('SELECT COUNT(*) FROM chemical_stock WHERE deleted_at IS NULL AND quantity > 0 AND expiry_date IS NOT NULL AND expiry_date < ?', [date('Y-m-d')]),
        'warn_days'  => kim_warn_days(),
    ];
}

/** Data Papan Bahan Kimia: daftar yang perlu tindakan */
function kim_overview(): array
{
    $conf = [];
    foreach (kim_q("SELECT DISTINCT l.id, l.code, l.name FROM chemical_stock s JOIN chem_locations l ON l.id = s.location_id
        WHERE s.deleted_at IS NULL AND l.deleted_at IS NULL AND s.compat_status = 'Tidak Sesuai' ORDER BY l.name") as $l)
        $conf[] = ['loc' => $l, 'pairs' => kim_location_conflicts((int)$l['id'])];
    return [
        'sds' => kim_q("SELECT id, code, name, status, total_qty, unit, sds_version, sds_expiry, sds_status FROM chemicals
            WHERE deleted_at IS NULL AND (status = 'Aktif' OR total_qty > 0) AND sds_status IN ('Belum Ada SDS', 'Kedaluwarsa', 'Segera Kedaluwarsa')
            ORDER BY FIELD(sds_status, 'Belum Ada SDS', 'Kedaluwarsa', 'Segera Kedaluwarsa'), sds_expiry, name"),
        'conflicts' => $conf,
        'facility' => kim_q("SELECT id, code, name, facility_note FROM chem_locations
            WHERE deleted_at IS NULL AND status = 'Aktif' AND facility_status = 'Tidak Lengkap' ORDER BY name"),
        'expired' => kim_q('SELECT s.id, ch.id AS chem_id, ch.code, ch.name, l.name AS loc_name, s.quantity, s.unit, s.expiry_date
            FROM chemical_stock s JOIN chemicals ch ON ch.id = s.chemical_id LEFT JOIN chem_locations l ON l.id = s.location_id
            WHERE s.deleted_at IS NULL AND ch.deleted_at IS NULL AND s.quantity > 0 AND s.expiry_date IS NOT NULL AND s.expiry_date < ?
            ORDER BY s.expiry_date', [date('Y-m-d')]),
    ];
}

/** Pengingat untuk dashboard (format sama dengan reminders() di bootstrap.php) */
function kim_reminders(): array
{
    if (!can_write() || !kim_ensure_schema()) return [];
    $out = [];
    try {
        foreach (kim_q("SELECT id, code, name, sds_status, sds_expiry FROM chemicals
            WHERE deleted_at IS NULL AND (status = 'Aktif' OR total_qty > 0) AND sds_status IN ('Belum Ada SDS', 'Kedaluwarsa', 'Segera Kedaluwarsa')") as $r) {
            $href = 'kimia_view.php?id=' . (int)$r['id'] . '#sds';
            if ($r['sds_status'] === 'Belum Ada SDS')
                $out[] = ['lvl' => 'red', 'title' => 'Bahan kimia tanpa SDS · ' . $r['code'], 'sub' => $r['name'] . ': unggah SDS sebelum bahan dipakai / disimpan', 'date' => null, 'href' => $href];
            elseif ($r['sds_status'] === 'Kedaluwarsa')
                $out[] = ['lvl' => 'red', 'title' => 'SDS kedaluwarsa · ' . $r['code'], 'sub' => $r['name'] . ': minta SDS revisi terbaru dari pemasok', 'date' => $r['sds_expiry'], 'href' => $href];
            else
                $out[] = ['lvl' => 'amber', 'title' => 'SDS segera kedaluwarsa · ' . $r['code'], 'sub' => $r['name'] . ': jatuh tempo ≤ ' . kim_warn_days() . ' hari', 'date' => $r['sds_expiry'], 'href' => $href];
        }
        foreach (kim_q("SELECT DISTINCT l.id, l.name FROM chemical_stock s JOIN chem_locations l ON l.id = s.location_id
            WHERE s.deleted_at IS NULL AND l.deleted_at IS NULL AND s.compat_status = 'Tidak Sesuai'") as $l)
            $out[] = ['lvl' => 'red', 'title' => 'Penyimpanan bahan kimia tidak sesuai · ' . $l['name'], 'sub' => 'Ada bahan yang tidak boleh disimpan bersama: pisahkan', 'date' => null, 'href' => 'kimia.php#konflik'];
        foreach (kim_q("SELECT id, name, facility_note FROM chem_locations WHERE deleted_at IS NULL AND status = 'Aktif' AND facility_status = 'Tidak Lengkap'") as $l)
            $out[] = ['lvl' => 'amber', 'title' => 'Fasilitas lokasi simpan kurang · ' . $l['name'], 'sub' => (string)$l['facility_note'], 'date' => null, 'href' => 'kimia.php#fasilitas'];
        foreach (kim_q('SELECT ch.code, ch.name, l.name AS loc_name, s.expiry_date FROM chemical_stock s JOIN chemicals ch ON ch.id = s.chemical_id
            LEFT JOIN chem_locations l ON l.id = s.location_id
            WHERE s.deleted_at IS NULL AND ch.deleted_at IS NULL AND s.quantity > 0 AND s.expiry_date IS NOT NULL AND s.expiry_date < ?', [date('Y-m-d')]) as $r)
            $out[] = ['lvl' => 'red', 'title' => 'Bahan kimia kedaluwarsa masih disimpan · ' . $r['code'], 'sub' => $r['name'] . ($r['loc_name'] ? ' di ' . $r['loc_name'] : '') . ': tangani sebagai limbah B3 bila tidak layak pakai', 'date' => $r['expiry_date'], 'href' => 'kimia.php#kedaluwarsa'];
    } catch (Throwable $e) { error_log('QHSES kim_reminders: ' . $e->getMessage()); }
    return $out;
}
