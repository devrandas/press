<?php
/**
 * Kontraktor, Tamu & Induksi Keselamatan.
 *
 * Modul CRUD (didefinisikan di modules.json, mesin generik module.php):
 *   contractors            Kontraktor (data induk; ringkasan prakualifikasi & status akses DIHITUNG otomatis)
 *   contractor_evaluations Prakualifikasi (skor tertimbang, grade, hasil, masa berlaku)
 *   contractor_docs        Dokumen & sertifikat perusahaan kontraktor (NIB, SBU, BPJS, SMK3, asuransi, ...) + berkas
 *   contractor_workers     Pekerja kontraktor (QR kartu pekerja, induksi, status boleh masuk)
 *   contractor_certs       Sertifikat kompetensi pekerja (juru las, rigger, SIO, dsb.) + berkas
 *   visits                 Kunjungan tamu (pra-registrasi oleh staf, atau mendaftar sendiri lewat QR)
 *   induction_topics       Materi induksi (Indonesia / English)
 *   induction_questions    Soal kuis induksi
 * Tabel pendukung (hanya-tambah, bukan modul): site_access_log (check-in / check-out), induction_attempts.
 *
 * Aturan inti:
 *   - Status akses kontraktor dihitung dari: status kerja sama, masa kontrak, prakualifikasi terakhir (hasil &
 *     masa berlaku) dan dokumen wajib (kedaluwarsa / belum ada). Perpanjangan = tambah baris baru; yang terbaru dipakai.
 *   - Pekerja "Boleh Masuk" hanya bila: status Aktif, kontraktor tidak ditangguhkan, induksi masih berlaku, dan tidak
 *     ada sertifikat wajib yang kedaluwarsa. Tamu "Boleh Masuk" bila induksi lulus dan hari ini dalam masa kunjungan.
 *   - QR pada kartu pekerja / pass tamu membuka verify_akses.php; check-in / check-out dicatat di Gerbang (gate.php).
 *
 * Skema dibuat otomatis (kont_ensure_schema) atau jalankan migrate_kontraktor.sql bila user MySQL tak punya hak CREATE.
 */

require_once __DIR__ . '/ptw.php';   // ptw_base_url(), QrCode

const KONT_DOC_TYPES = [
    'NIB (OSS)', 'SBU / SIUJK', 'NPWP', 'BPJS Ketenagakerjaan', 'BPJS Kesehatan',
    'Sertifikat SMK3 / ISO 45001', 'ISO 9001', 'Asuransi (CAR / TPL / Tanggung Gugat)',
    'Penunjukan Ahli K3 / P2K3', 'Kebijakan & Manual K3', 'Surat Pernyataan Kepatuhan HSE', 'Lainnya',
];
const KONT_CERT_TYPES = [
    'Ahli K3 Umum', 'Operator Pesawat Angkat (Crane)', 'Operator Forklift', 'Juru Las (Welder)', 'Rigger / Juru Ikat',
    'Perancah (Scaffolding)', 'Kerja di Ketinggian', 'Ruang Terbatas (Confined Space)', 'H2S Awareness', 'BOSIET / HUET',
    'K3 Listrik', 'Pemadam Kebakaran / P3K', 'Surat Sehat (MCU)', 'Sertifikat Kompetensi BNSP', 'Lainnya',
];
const KONT_EVAL_W = ['score_sms' => 25, 'score_perf' => 20, 'score_legal' => 20, 'score_comp' => 15, 'score_risk' => 10, 'score_emerg' => 10];

const KONT_PURPOSES = [
    'Rapat / Kunjungan Bisnis' => 'Meeting / Business visit', 'Audit / Inspeksi' => 'Audit / Inspection',
    'Pengiriman / Pengambilan Barang' => 'Delivery / Pickup', 'Pekerjaan Teknis / Servis' => 'Technical work / Service',
    'Studi / Magang' => 'Study / Internship', 'Lainnya' => 'Other',
];
const KONT_AREAS = [
    'Area Umum (Kantor)' => 'General area (office)',
    'Area Operasional / Produksi' => 'Operational / production area',
    'Area Berisiko Tinggi' => 'High-risk area (yard, workshop, hot work)',
];

function kont_tables(): array
{
    return ['contractors', 'contractor_evaluations', 'contractor_docs', 'contractor_workers', 'contractor_certs', 'visits', 'induction_topics', 'induction_questions'];
}

// ---------------------------------------------------------------- pengaturan (.env)

function kont_pass_pct(): int { return max(50, min(100, (int)env('INDUCTION_PASS_PCT', '80'))); }
function kont_question_count(): int { return max(3, min(15, (int)env('INDUCTION_QUESTIONS', '5'))); }
function kont_worker_induction_months(): int { return max(1, min(36, (int)env('WORKER_INDUCTION_MONTHS', '12'))); }
function kont_self_register(): bool { return (string)env('GUEST_SELF_REGISTER', '1') === '1'; }
function kont_daily_cap(): int { return max(10, (int)env('GUEST_DAILY_MAX', '300')); }
function kont_gate_can_operate(): bool
{
    $u = user();
    if (!$u) return false;
    $roles = array_filter(array_map('trim', explode(',', (string)env('GATE_ROLES', 'admin,hse_manager,supervisor,foreman,viewer'))));
    return in_array($u['role'] ?? '', $roles, true);
}
/** Dokumen wajib dasar menurut tingkat risiko kontraktor (ubah lewat .env: KONT_REQUIRED_DOCS, KONT_REQUIRED_DOCS_HIGH) */
function kont_required_docs(string $risk): array
{
    $split = fn(string $s): array => array_values(array_filter(array_map('trim', explode('|', $s))));
    $base = $split((string)env('KONT_REQUIRED_DOCS', 'NIB (OSS)|BPJS Ketenagakerjaan|Asuransi (CAR / TPL / Tanggung Gugat)'));
    if ($risk === 'Tinggi') $base = array_merge($base, $split((string)env('KONT_REQUIRED_DOCS_HIGH', 'Sertifikat SMK3 / ISO 45001')));
    return array_values(array_unique($base));
}

// ---------------------------------------------------------------- skema

function kont_ddl(): array
{
    $s = [];
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `contractors` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `business_field` VARCHAR(100) NULL,
  `scope` VARCHAR(255) NULL,
  `risk_level` VARCHAR(30) NULL DEFAULT 'Sedang',
  `npwp` VARCHAR(40) NULL,
  `address` VARCHAR(255) NULL,
  `pic_name` VARCHAR(190) NULL,
  `phone` VARCHAR(60) NULL,
  `email` VARCHAR(190) NULL,
  `contract_no` VARCHAR(190) NULL,
  `contract_start` DATE NULL,
  `contract_end` DATE NULL,
  `sponsor_id` INT NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Aktif',
  `status_note` TEXT NULL,
  `last_prequal_date` DATE NULL,
  `last_score` DECIMAL(5,1) NULL,
  `last_grade` VARCHAR(5) NULL,
  `last_result` VARCHAR(60) NULL,
  `prequal_expiry` DATE NULL,
  `docs_status` VARCHAR(60) NULL,
  `access_status` VARCHAR(60) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_ktr_access` (`access_status`),
  CONSTRAINT fk_ktr_sponsor FOREIGN KEY (`sponsor_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `contractor_evaluations` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `contractor_id` INT NULL,
  `eval_date` DATE NULL,
  `evaluator_id` INT NULL,
  `ltifr` DECIMAL(8,2) NULL,
  `trir` DECIMAL(8,2) NULL,
  `fatalities_3y` INT NULL DEFAULT 0,
  `score_sms` DECIMAL(5,1) NULL,
  `score_perf` DECIMAL(5,1) NULL,
  `score_legal` DECIMAL(5,1) NULL,
  `score_comp` DECIMAL(5,1) NULL,
  `score_risk` DECIMAL(5,1) NULL,
  `score_emerg` DECIMAL(5,1) NULL,
  `total_score` DECIMAL(5,1) NULL,
  `grade` VARCHAR(5) NULL,
  `result` VARCHAR(60) NULL,
  `valid_until` DATE NULL,
  `conditions` TEXT NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_ce_contractor` (`contractor_id`),
  CONSTRAINT fk_ce_contractor FOREIGN KEY (`contractor_id`) REFERENCES `contractors`(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ce_evaluator FOREIGN KEY (`evaluator_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `contractor_docs` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `contractor_id` INT NULL,
  `doc_type` VARCHAR(100) NULL,
  `doc_no` VARCHAR(190) NULL,
  `issuer` VARCHAR(190) NULL,
  `issue_date` DATE NULL,
  `expiry_date` DATE NULL,
  `is_required` VARCHAR(10) NULL DEFAULT 'Ya',
  `status` VARCHAR(40) NULL,
  `notes` TEXT NULL,
  `file_stored` VARCHAR(60) NULL,
  `file_orig` VARCHAR(190) NULL,
  `file_size` INT NULL,
  `file_sha256` CHAR(64) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_cd_contractor` (`contractor_id`),
  KEY `k_cd_expiry` (`expiry_date`),
  CONSTRAINT fk_cd_contractor FOREIGN KEY (`contractor_id`) REFERENCES `contractors`(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `contractor_workers` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `contractor_id` INT NULL,
  `name` VARCHAR(190) NULL,
  `id_no` VARCHAR(60) NULL,
  `position` VARCHAR(120) NULL,
  `phone` VARCHAR(60) NULL,
  `status` VARCHAR(40) NULL DEFAULT 'Aktif',
  `induction_date` DATE NULL,
  `induction_expiry` DATE NULL,
  `induction_score` INT NULL,
  `induction_method` VARCHAR(40) NULL,
  `induction_status` VARCHAR(40) NULL,
  `cert_status` VARCHAR(40) NULL,
  `pass_status` VARCHAR(40) NULL,
  `token` CHAR(32) NULL,
  `on_site` TINYINT(1) NOT NULL DEFAULT 0,
  `last_in_at` DATETIME NULL,
  `last_out_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  UNIQUE KEY `uq_cw_token` (`token`),
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_cw_contractor` (`contractor_id`),
  KEY `k_cw_onsite` (`on_site`),
  CONSTRAINT fk_cw_contractor FOREIGN KEY (`contractor_id`) REFERENCES `contractors`(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `contractor_certs` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `worker_id` INT NULL,
  `cert_type` VARCHAR(100) NULL,
  `cert_no` VARCHAR(190) NULL,
  `issuer` VARCHAR(190) NULL,
  `issue_date` DATE NULL,
  `expiry_date` DATE NULL,
  `is_required` VARCHAR(10) NULL DEFAULT 'Ya',
  `status` VARCHAR(40) NULL,
  `notes` TEXT NULL,
  `file_stored` VARCHAR(60) NULL,
  `file_orig` VARCHAR(190) NULL,
  `file_size` INT NULL,
  `file_sha256` CHAR(64) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_cc_worker` (`worker_id`),
  KEY `k_cc_expiry` (`expiry_date`),
  CONSTRAINT fk_cc_worker FOREIGN KEY (`worker_id`) REFERENCES `contractor_workers`(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `visits` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `visitor_name` VARCHAR(190) NULL,
  `company` VARCHAR(190) NULL,
  `id_last4` VARCHAR(10) NULL,
  `phone` VARCHAR(60) NULL,
  `purpose` VARCHAR(100) NULL,
  `host_id` INT NULL,
  `host_name` VARCHAR(190) NULL,
  `area_risk` VARCHAR(60) NULL,
  `visit_date` DATE NULL,
  `valid_until` DATE NULL,
  `vehicle_no` VARCHAR(30) NULL,
  `source` VARCHAR(30) NULL DEFAULT 'Pra-registrasi',
  `status` VARCHAR(40) NULL DEFAULT 'Menunggu Induksi',
  `induction_status` VARCHAR(20) NULL DEFAULT 'Belum',
  `induction_score` INT NULL,
  `induction_method` VARCHAR(40) NULL,
  `induction_at` DATETIME NULL,
  `lang` CHAR(2) NULL DEFAULT 'id',
  `consent_at` DATETIME NULL,
  `reg_ip` VARCHAR(45) NULL,
  `notes` TEXT NULL,
  `token` CHAR(32) NULL,
  `on_site` TINYINT(1) NOT NULL DEFAULT 0,
  `last_in_at` DATETIME NULL,
  `last_out_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  UNIQUE KEY `uq_visits_token` (`token`),
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_visits_date` (`visit_date`),
  KEY `k_visits_onsite` (`on_site`),
  CONSTRAINT fk_visits_host FOREIGN KEY (`host_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `induction_topics` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audience` VARCHAR(30) NULL DEFAULT 'Semua',
  `lang` CHAR(2) NULL DEFAULT 'id',
  `title` VARCHAR(190) NULL,
  `body` TEXT NULL,
  `sort_order` INT NULL DEFAULT 10,
  `is_active` VARCHAR(20) NULL DEFAULT 'Aktif',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `induction_questions` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audience` VARCHAR(30) NULL DEFAULT 'Semua',
  `lang` CHAR(2) NULL DEFAULT 'id',
  `question` VARCHAR(500) NULL,
  `opt_a` VARCHAR(255) NULL,
  `opt_b` VARCHAR(255) NULL,
  `opt_c` VARCHAR(255) NULL,
  `opt_d` VARCHAR(255) NULL,
  `correct` CHAR(1) NULL,
  `explanation` TEXT NULL,
  `is_active` VARCHAR(20) NULL DEFAULT 'Aktif',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `site_access_log` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL,
  subject_type VARCHAR(10) NOT NULL,
  subject_id INT NOT NULL,
  subject_code VARCHAR(60) NULL,
  subject_name VARCHAR(190) NULL,
  company VARCHAR(190) NULL,
  action VARCHAR(10) NOT NULL,
  user_id INT NULL,
  user_name VARCHAR(150) NULL,
  note VARCHAR(255) NULL,
  KEY k_sal_time (created_at),
  KEY k_sal_subject (subject_type, subject_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    $s[] = <<<'SQL'
CREATE TABLE IF NOT EXISTS `induction_attempts` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL,
  subject_type VARCHAR(10) NOT NULL,
  subject_id INT NOT NULL,
  lang CHAR(2) NULL,
  score INT NOT NULL,
  total INT NOT NULL,
  passed TINYINT(1) NOT NULL DEFAULT 0,
  ip VARCHAR(45) NULL,
  KEY k_ia_subject (subject_type, subject_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
    return $s;
}

/** Tabel siap? Membuat tabel bila belum ada (butuh hak CREATE), mengisi materi induksi bawaan, dan sekali sehari menyelaraskan status turunan. */
function kont_ensure_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (empty($_SESSION['_kont_schema'])) {
            foreach (kont_ddl() as $sql) db()->exec($sql);
            kont_seed();
            kfoto_ensure_column();
            $_SESSION['_kont_schema'] = 1;
        }
        if (user() && ($_SESSION['_kont_day'] ?? '') !== date('Y-m-d')) {   // status kedaluwarsa bergantung tanggal hari ini
            kont_sync_all();
            $_SESSION['_kont_day'] = date('Y-m-d');
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES kontraktor schema: ' . $e->getMessage());
        return $ok = false;
    }
}

/** Pemeriksaan ringan untuk halaman publik (tanpa DDL berulang bila tabel sudah ada) */
function kont_ready(): bool
{
    static $r = null;
    if ($r !== null) return $r;
    try {
        db()->query('SELECT 1 FROM visits LIMIT 1');
        db()->query('SELECT 1 FROM contractor_workers LIMIT 1');
        db()->query('SELECT 1 FROM induction_topics LIMIT 1');
        db()->query('SELECT 1 FROM site_access_log LIMIT 1');
        return $r = true;
    } catch (Throwable $e) {
        return $r = kont_ensure_schema();
    }
}

// ---------------------------------------------------------------- materi & soal bawaan (dapat diubah HSE di menu Materi / Soal Induksi)

function kont_seed_topics(): array
{
    return [
        ['Semua', 'id', 'Aturan umum di lokasi',
            "- Lapor di pos keamanan, tukarkan identitas, dan kenakan kartu / pass tamu di tempat yang terlihat.\n- Ikuti arahan petugas keamanan, HSE, dan tuan rumah Anda.\n- Dilarang merokok di luar area merokok; dilarang membawa atau memakai alkohol dan narkotika.\n- Dilarang memotret atau merekam di area kerja tanpa izin.\n- Patuhi rambu dan batas kecepatan kendaraan; utamakan pejalan kaki."],
        ['Semua', 'id', 'Alat pelindung diri (APD)',
            "- Area operasional / produksi: helm, sepatu keselamatan, dan rompi / pakaian berwarna mencolok.\n- Area bising atau kerja panas: tambahkan penyumbat telinga dan kacamata pelindung sesuai rambu.\n- Dilarang memakai sandal, sepatu terbuka, atau celana pendek di area operasional.\n- APD tamu dipinjamkan oleh tuan rumah atau pos keamanan; kembalikan saat keluar."],
        ['Semua', 'id', 'Keadaan darurat, jalur evakuasi, dan titik kumpul',
            "- Saat alarm berbunyi atau ada pengumuman evakuasi: hentikan aktivitas dan jangan mengambil barang.\n- Jangan memakai lift; ikuti papan hijau jalur evakuasi menuju titik kumpul.\n- Titik kumpul ditandai papan hijau 'Titik Kumpul / Assembly Point'; tanyakan lokasinya kepada tuan rumah sebelum masuk.\n- Tetap bersama tuan rumah dan lapor agar Anda terhitung dalam daftar hadir darurat.\n- Jangan kembali ke bangunan sebelum petugas menyatakan aman."],
        ['Semua', 'id', 'Bahaya umum dan larangan di area kerja',
            "- Jauhi forklift, kendaraan, dan beban yang sedang diangkat atau menggantung.\n- Jangan menatap cahaya las dan jangan masuk area kerja panas tanpa izin.\n- Dilarang masuk ruang terbatas, area bertanda larangan, atau area yang diberi garis pembatas.\n- Jangan menyentuh panel listrik, mesin, tombol, atau peralatan yang bukan milik Anda.\n- Waspadai lantai licin, tumpahan, dan kabel di jalur jalan; baca rambu bahan kimia."],
        ['Semua', 'id', 'Melaporkan insiden dan kondisi tidak aman',
            "- Segera laporkan cedera, kejadian nyaris celaka (near miss), kebakaran, tumpahan, atau kondisi tidak aman kepada tuan rumah, petugas keamanan, atau HSE.\n- Kotak P3K dan nomor darurat internal tersedia di pos keamanan; nomor darurat nasional: 112.\n- Anda berhak dan wajib menghentikan aktivitas yang terlihat tidak aman dan melaporkannya."],
        ['Pekerja Kontraktor', 'id', 'Kewajiban pekerja kontraktor',
            "- Pekerjaan berisiko (kerja panas, ketinggian, ruang terbatas, listrik, galian) hanya boleh dimulai setelah ada Izin Kerja (PTW) yang berlaku dan JSA dipahami seluruh tim.\n- Ikuti rapat keselamatan (toolbox meeting) sebelum bekerja.\n- Jangan melepas kunci / tanda LOTO milik orang lain.\n- Bawa kartu pekerja dan sertifikat kompetensi yang masih berlaku; jangan mengoperasikan alat tanpa lisensi / SIO.\n- Jaga kebersihan area kerja dan kelola limbah sesuai ketentuan.\n- Hak Hentikan Pekerjaan (Stop Work): hentikan dan laporkan bila kondisi tidak aman."],
        ['Semua', 'en', 'General site rules',
            "- Report to the security post, exchange your ID, and wear your visitor / contractor pass visibly.\n- Follow instructions from security, HSE, and your host.\n- No smoking outside designated areas; alcohol and drugs are strictly prohibited.\n- No photography or recording in work areas without permission.\n- Obey signs and vehicle speed limits; pedestrians have priority."],
        ['Semua', 'en', 'Personal protective equipment (PPE)',
            "- Operational / production areas: hard hat, safety shoes, and a high-visibility vest or clothing.\n- Noisy or hot-work areas: add hearing protection and eye protection as signposted.\n- No sandals, open shoes, or shorts in operational areas.\n- Visitor PPE is lent by your host or the security post; return it when you leave."],
        ['Semua', 'en', 'Emergencies, evacuation routes, and assembly point',
            "- When the alarm sounds or an evacuation is announced: stop what you are doing and do not collect belongings.\n- Do not use lifts; follow the green evacuation signs to the assembly point.\n- The assembly point is marked with a green 'Assembly Point' sign; ask your host where it is before you enter.\n- Stay with your host and report so that you are counted on the emergency roll call.\n- Do not return to the building until the all-clear is given."],
        ['Semua', 'en', 'Common hazards and prohibitions',
            "- Keep away from forklifts, vehicles, and suspended or lifted loads.\n- Do not look at welding arcs and do not enter hot-work areas without permission.\n- Never enter confined spaces, prohibited areas, or barricaded zones.\n- Do not touch electrical panels, machinery, switches, or equipment that is not yours.\n- Watch for slippery floors, spills, and cables on walkways; read chemical signs."],
        ['Semua', 'en', 'Reporting incidents and unsafe conditions',
            "- Report injuries, near misses, fires, spills, or unsafe conditions immediately to your host, security, or HSE.\n- First-aid kits and internal emergency numbers are available at the security post; national emergency number: 112.\n- You have the right and duty to stop any activity that looks unsafe and report it."],
        ['Pekerja Kontraktor', 'en', 'Duties of contractor workers',
            "- High-risk work (hot work, working at height, confined space, electrical, excavation) may only start after a valid Permit to Work (PTW) is issued and the JSA is understood by the whole team.\n- Attend the toolbox meeting before work.\n- Never remove another person's LOTO lock or tag.\n- Carry your worker pass and valid competency certificates; never operate equipment without the licence / operator permit.\n- Keep the work area tidy and manage waste as required.\n- Stop Work Authority: stop and report whenever conditions are unsafe."],
    ];
}

function kont_seed_questions(): array
{
    // [audience, lang, pertanyaan, A, B, C, D, benar, penjelasan]
    return [
        ['Semua', 'id', 'Apa yang pertama kali harus dilakukan ketika alarm evakuasi berbunyi?', 'Menyelesaikan pekerjaan dulu', 'Menghentikan aktivitas dan menuju titik kumpul lewat jalur evakuasi', 'Naik lift agar lebih cepat', 'Mengambil kendaraan dan pulang', 'B', 'Hentikan aktivitas, jangan memakai lift, dan ikuti jalur evakuasi ke titik kumpul.'],
        ['Semua', 'id', 'Manakah APD dasar untuk area operasional / produksi?', 'Helm, sepatu keselamatan, dan rompi', 'Sandal dan topi biasa', 'Hanya masker', 'Tidak perlu APD bila hanya sebentar', 'A', 'APD wajib dikenakan sejak memasuki area operasional, sependek apa pun kunjungannya.'],
        ['Semua', 'id', 'Anda melihat tumpahan oli di jalur jalan. Apa tindakan yang tepat?', 'Diabaikan karena bukan tanggung jawab Anda', 'Dilompati saja', 'Menjauh dan segera memberi tahu tuan rumah / petugas / HSE', 'Membersihkan dengan tangan kosong', 'C', 'Laporkan agar area diamankan dan dibersihkan dengan cara yang benar.'],
        ['Semua', 'id', 'Kapan Anda boleh memotret atau merekam di area kerja?', 'Kapan saja', 'Hanya dengan izin dari pihak berwenang', 'Bila tidak ada orang', 'Bila memakai ponsel pribadi', 'B', 'Foto dan rekaman di area kerja memerlukan izin.'],
        ['Semua', 'id', 'Apa yang harus dilakukan bila terjadi cedera atau kejadian nyaris celaka?', 'Menunggu sampai kunjungan selesai', 'Segera melapor ke tuan rumah, petugas keamanan, atau HSE', 'Tidak perlu dilaporkan bila ringan', 'Mengunggahnya ke media sosial', 'B', 'Pelaporan segera memungkinkan penanganan dan pencegahan kejadian berulang.'],
        ['Tamu', 'id', 'Bagaimana aturan bagi tamu di area operasional?', 'Boleh berjalan sendiri ke mana saja', 'Harus didampingi tuan rumah atau pendamping', 'Boleh mengikuti siapa saja', 'Boleh masuk area apa pun yang terbuka', 'B', 'Tamu hanya boleh berada di area yang disetujui dan wajib didampingi.'],
        ['Pekerja Kontraktor', 'id', 'Pekerjaan berisiko tinggi (mis. kerja panas atau ruang terbatas) boleh dimulai bila...', 'Atasan menyetujui secara lisan', 'Izin Kerja (PTW) berlaku dan JSA sudah dipahami tim', 'Pekerjaannya singkat', 'Dilakukan di luar jam kerja', 'B', 'PTW dan JSA wajib ada sebelum pekerjaan berisiko dimulai.'],
        ['Pekerja Kontraktor', 'id', 'Anda menemukan kunci / tag LOTO milik orang lain pada panel. Apa yang Anda lakukan?', 'Melepasnya bila mendesak', 'Tidak melepasnya; hubungi pemilik kunci atau pengawas', 'Memindahkannya ke panel lain', 'Mengabaikannya', 'B', 'Hanya pemilik kunci (atau prosedur resmi) yang boleh melepas LOTO.'],
        ['Pekerja Kontraktor', 'id', 'Sertifikat / SIO operator alat angkat Anda sudah kedaluwarsa. Bolehkah mengoperasikan alat?', 'Boleh asalkan hati-hati', 'Tidak, sampai sertifikat diperpanjang dan berlaku', 'Boleh bila diawasi rekan', 'Boleh bila hanya sebentar', 'B', 'Operator wajib memiliki lisensi yang berlaku.'],
        ['Pekerja Kontraktor', 'id', 'Kondisi kerja terlihat tidak aman dan Anda ragu. Apa hak Anda?', 'Melanjutkan agar target tercapai', 'Menghentikan pekerjaan (Stop Work) dan melapor ke pengawas', 'Pindah ke area lain diam-diam', 'Menunggu sampai terjadi kecelakaan', 'B', 'Setiap pekerja berhak menghentikan pekerjaan yang tidak aman.'],
        ['Semua', 'en', 'What must you do first when the evacuation alarm sounds?', 'Finish your work first', 'Stop and go to the assembly point via the evacuation route', 'Take the lift to be faster', 'Get your vehicle and leave', 'B', 'Stop, do not use lifts, and follow the evacuation route to the assembly point.'],
        ['Semua', 'en', 'Which is the basic PPE for operational / production areas?', 'Hard hat, safety shoes, and a vest', 'Sandals and an ordinary cap', 'A mask only', 'No PPE is needed for a short visit', 'A', 'PPE is required from the moment you enter an operational area, however short the visit.'],
        ['Semua', 'en', 'You see an oil spill on a walkway. What is the right action?', 'Ignore it; it is not your responsibility', 'Just step over it', 'Keep away and tell your host / security / HSE immediately', 'Wipe it up with your bare hands', 'C', 'Report it so that the area is secured and cleaned correctly.'],
        ['Semua', 'en', 'When may you take photos or record video in a work area?', 'Any time', 'Only with permission from the authorised person', 'When nobody is around', 'When using a personal phone', 'B', 'Photography and recording in work areas require permission.'],
        ['Semua', 'en', 'What should you do after an injury or a near miss?', 'Wait until the visit ends', 'Report it immediately to your host, security, or HSE', 'No need to report minor events', 'Post it on social media', 'B', 'Prompt reporting allows treatment and prevents recurrence.'],
        ['Tamu', 'en', 'What is the rule for visitors in operational areas?', 'You may walk anywhere alone', 'You must be accompanied by your host or an escort', 'You may follow anyone', 'You may enter any open area', 'B', 'Visitors may only be in approved areas and must be escorted.'],
        ['Pekerja Kontraktor', 'en', 'High-risk work (e.g. hot work or confined space) may start when...', 'The supervisor agrees verbally', 'A valid PTW is issued and the JSA is understood by the team', 'The job is short', 'It is done after working hours', 'B', 'A PTW and JSA are required before high-risk work starts.'],
        ['Pekerja Kontraktor', 'en', "You find someone else's LOTO lock / tag on a panel. What do you do?", 'Remove it if urgent', 'Do not remove it; contact the lock owner or supervisor', 'Move it to another panel', 'Ignore it', 'B', 'Only the lock owner (or the formal procedure) may remove a LOTO lock.'],
        ['Pekerja Kontraktor', 'en', 'Your crane operator certificate / permit has expired. May you operate the equipment?', 'Yes, if you are careful', 'No, not until it is renewed and valid', 'Yes, if a colleague watches', 'Yes, if only briefly', 'B', 'Operators must hold a valid licence.'],
        ['Pekerja Kontraktor', 'en', 'Working conditions look unsafe and you are unsure. What is your right?', 'Continue to meet the target', 'Stop the work (Stop Work) and report to your supervisor', 'Quietly move to another area', 'Wait for an accident to happen', 'B', 'Every worker has the right to stop unsafe work.'],
    ];
}

function kont_seed(): void
{
    $pdo = db();
    if ((int)$pdo->query('SELECT COUNT(*) FROM induction_topics')->fetchColumn() === 0) {
        $st = $pdo->prepare('INSERT INTO induction_topics (audience, lang, title, body, sort_order, is_active) VALUES (?,?,?,?,?,?)');
        $n = 0;
        foreach (kont_seed_topics() as $r) { $n += 10; $st->execute([$r[0], $r[1], $r[2], $r[3], $n, 'Aktif']); }
    }
    if ((int)$pdo->query('SELECT COUNT(*) FROM induction_questions')->fetchColumn() === 0) {
        $st = $pdo->prepare('INSERT INTO induction_questions (audience, lang, question, opt_a, opt_b, opt_c, opt_d, correct, explanation, is_active) VALUES (?,?,?,?,?,?,?,?,?,?)');
        foreach (kont_seed_questions() as $r) $st->execute([$r[0], $r[1], $r[2], $r[3], $r[4], $r[5], $r[6], $r[7], $r[8], 'Aktif']);
    }
}

// ---------------------------------------------------------------- tanggal & status berbasis masa berlaku

/** Status satu tanggal berlaku: Berlaku | Segera Berakhir (<= 30 hari) | Kedaluwarsa | Tanpa Batas Waktu */
function kont_date_status(?string $exp): string
{
    if (!$exp) return 'Tanpa Batas Waktu';
    if ($exp < date('Y-m-d')) return 'Kedaluwarsa';
    if ($exp <= date('Y-m-d', strtotime('+30 days'))) return 'Segera Berakhir';
    return 'Berlaku';
}
function kont_induction_label(array $w): string
{
    $exp = $w['induction_expiry'] ?? null;
    if (!$exp) return 'Belum Induksi';
    return kont_date_status($exp) === 'Tanpa Batas Waktu' ? 'Berlaku' : kont_date_status($exp);
}

/**
 * Kelompokkan catatan per jenis: perpanjangan = baris baru, yang paling akhir masa berlakunya dipakai.
 * Jenis "Lainnya" dianggap berdiri sendiri per baris. Mengembalikan expired[], soon[], present[] (jenis yang ada).
 */
function kont_group(array $rows, string $typeCol, array $baseline = []): array
{
    $today = date('Y-m-d'); $soonD = date('Y-m-d', strtotime('+30 days')); $g = [];
    foreach ($rows as $r) {
        $t = (string)$r[$typeCol]; $key = $t === 'Lainnya' ? 'x' . $r['id'] : $t;
        $exp = !empty($r['expiry_date']) ? (string)$r['expiry_date'] : '9999-12-31';
        $req = (($r['is_required'] ?? 'Ya') !== 'Tidak') || in_array($t, $baseline, true);
        if (!isset($g[$key])) $g[$key] = ['type' => $t, 'exp' => $exp, 'real' => $r['expiry_date'] ?: null, 'req' => $req];
        else {
            if ($exp > $g[$key]['exp']) { $g[$key]['exp'] = $exp; $g[$key]['real'] = $r['expiry_date'] ?: null; }
            $g[$key]['req'] = $g[$key]['req'] || $req;
        }
    }
    $out = ['expired' => [], 'soon' => [], 'present' => [], 'count' => count($g)];
    foreach ($g as $x) {
        $out['present'][] = $x['type'];
        $label = $x['type'] . ($x['real'] ? ' (' . fdate($x['real']) . ')' : '');
        if ($x['exp'] < $today) { if ($x['req']) $out['expired'][] = $label; }
        elseif ($x['real'] && $x['exp'] <= $soonD && $x['req']) $out['soon'][] = $label;
    }
    return $out;
}

// ---------------------------------------------------------------- perhitungan otomatis (hook_before_save)

function kont_eval_compute(array &$d, string $risk = 'Sedang'): void
{
    $t = 0.0; $low = false;
    foreach (KONT_EVAL_W as $k => $w) {
        $v = (float)($d[$k] ?? 0);
        $t += $v * $w / 100;
        if ($v < 40) $low = true;
    }
    $t = round($t, 1);
    $d['total_score'] = $t;
    $d['grade'] = $t >= 85 ? 'A' : ($t >= 75 ? 'B' : ($t >= 60 ? 'C' : 'D'));
    $res = $t >= 75 ? 'Lulus' : ($t >= 60 ? 'Bersyarat' : 'Tidak Lulus');
    // gerbang: kecelakaan fatal 3 tahun terakhir atau kriteria mana pun < 40 menahan hasil paling tinggi di Bersyarat
    if ($res === 'Lulus' && ((int)($d['fatalities_3y'] ?? 0) > 0 || $low)) $res = 'Bersyarat';
    if ($res === 'Lulus' && csms_perf_gate($d['contractor_id'] ?? null)) $res = 'Bersyarat';   // CSMS: evaluasi kinerja Final terakhir (<= 12 bulan) grade D
    $d['result'] = $res;
    $d['valid_until'] = null;
    if (!empty($d['eval_date']) && $res !== 'Tidak Lulus') {
        try { $d['valid_until'] = doc_add_months((string)$d['eval_date'], $res === 'Bersyarat' ? 6 : ($risk === 'Tinggi' ? 12 : 24)); }
        catch (Throwable $e) { $d['valid_until'] = null; }
    }
}
function kont_contractor_risk($contractorId): string
{
    if (empty($contractorId)) return 'Sedang';
    $s = db()->prepare('SELECT risk_level FROM contractors WHERE id = ?');
    $s->execute([(int)$contractorId]);
    return (string)($s->fetchColumn() ?: 'Sedang');
}

function kont_before_save(string $t, array &$d, ?int $id): void
{
    switch ($t) {
        case 'contractor_evaluations':
            kont_eval_compute($d, kont_contractor_risk($d['contractor_id'] ?? null));
            break;
        case 'contractor_docs':
        case 'contractor_certs':
            $d['status'] = kont_date_status($d['expiry_date'] ?? null);
            break;
        case 'contractor_workers':
            if (!empty($d['induction_date'])) {
                if (empty($d['induction_expiry'])) {
                    try { $d['induction_expiry'] = doc_add_months((string)$d['induction_date'], kont_worker_induction_months()); } catch (Throwable $e) { /* tanggal tidak valid: biarkan */ }
                }
                if (empty($d['induction_method'])) $d['induction_method'] = 'Tatap Muka';
            }
            break;
        case 'visits':
            if (empty($d['valid_until']) && !empty($d['visit_date'])) $d['valid_until'] = $d['visit_date'];
            if (empty($d['host_name']) && !empty($d['host_id'])) {
                $s = db()->prepare('SELECT name FROM employees WHERE id = ?'); $s->execute([(int)$d['host_id']]);
                $d['host_name'] = (string)$s->fetchColumn() ?: null;
            }
            if (empty($d['status'])) $d['status'] = 'Menunggu Induksi';
            if (empty($d['induction_status'])) $d['induction_status'] = 'Belum';
            if (empty($d['source'])) $d['source'] = 'Pra-registrasi';
            break;
    }
}

function kont_after_insert(string $t, array $d, int $id): void
{
    if (in_array($t, ['contractor_workers', 'visits'], true)) {   // kode acak untuk QR (tidak bisa ditebak)
        db()->prepare("UPDATE `$t` SET token = ? WHERE id = ? AND token IS NULL")->execute([bin2hex(random_bytes(16)), $id]);
    }
}

// ---------------------------------------------------------------- validasi & hapus

function kont_validate(string $t, array $d, ?array $before): array
{
    $e = [];
    $blank = fn(string $k): bool => trim((string)($d[$k] ?? '')) === '';
    $dateBefore = function (string $a, string $b, string $field, string $msg) use ($d, &$e): void {
        if (!empty($d[$a]) && !empty($d[$b]) && (string)$d[$b] < (string)$d[$a]) $e[$field] = $msg;
    };
    switch ($t) {
        case 'contractors':
            $dateBefore('contract_start', 'contract_end', 'contract_end', 'Tanggal akhir kontrak tidak boleh sebelum tanggal mulai.');
            if (($d['status'] ?? '') === 'Blacklist' && $blank('status_note')) $e['status_note'] = 'Alasan wajib diisi bila kontraktor di-blacklist.';
            break;
        case 'contractor_evaluations':
            $tmp = $d; kont_eval_compute($tmp, kont_contractor_risk($d['contractor_id'] ?? null));
            if ($tmp['result'] === 'Bersyarat' && $blank('conditions'))
                $e['conditions'] = 'Hasil Bersyarat (skor ' . $tmp['total_score'] . '): tuliskan syarat yang harus dipenuhi kontraktor dan batas waktunya.';
            if (!empty($d['eval_date']) && (string)$d['eval_date'] > date('Y-m-d', strtotime('+7 days'))) $e['eval_date'] = 'Tanggal prakualifikasi tidak boleh di masa depan.';
            break;
        case 'contractor_docs':
        case 'contractor_certs':
            $dateBefore('issue_date', 'expiry_date', 'expiry_date', 'Tanggal berakhir tidak boleh sebelum tanggal terbit.');
            break;
        case 'contractor_workers':
            if (!empty($d['induction_date']) && (string)$d['induction_date'] > date('Y-m-d')) $e['induction_date'] = 'Tanggal induksi tidak boleh di masa depan.';
            $dateBefore('induction_date', 'induction_expiry', 'induction_expiry', 'Masa berlaku induksi tidak boleh sebelum tanggal induksi.');
            break;
        case 'visits':
            $dateBefore('visit_date', 'valid_until', 'valid_until', 'Berlaku sampai tidak boleh sebelum tanggal kunjungan.');
            if (!empty($d['visit_date']) && !empty($d['valid_until']) && strtotime((string)$d['valid_until']) - strtotime((string)$d['visit_date']) > 31 * 86400)
                $e['valid_until'] = 'Masa kunjungan maksimal 31 hari. Untuk pekerjaan jangka panjang daftarkan sebagai pekerja kontraktor.';
            if ($blank('host_id') && $blank('host_name')) $e['host_id'] = 'Pilih tuan rumah (karyawan) atau isi nama tuan rumah.';
            $new = (string)($d['status'] ?? ''); $old = (string)($before['status'] ?? '');
            if (in_array($new, ['Di Lokasi', 'Selesai'], true) && $new !== $old) $e['status'] = 'Status Di Lokasi / Selesai diatur otomatis lewat menu Gerbang (check-in / check-out).';
            elseif ($old === 'Di Lokasi' && $new !== 'Di Lokasi') $e['status'] = 'Tamu masih tercatat berada di lokasi: lakukan check-out di menu Gerbang lebih dulu.';
            break;
        case 'induction_questions':
            $c = (string)($d['correct'] ?? '');
            if (!in_array($c, ['A', 'B', 'C', 'D'], true)) $e['correct'] = 'Pilih jawaban benar (A-D).';
            elseif ($blank('opt_' . strtolower($c))) $e['correct'] = 'Pilihan ' . $c . ' kosong; pilih jawaban benar yang terisi.';
            break;
    }
    return $e;
}

/** Alasan data tidak boleh dihapus, atau null */
function kont_delete_block(string $t, int $id): ?string
{
    if (!in_array($t, kont_tables(), true)) return null;
    $n = function (string $sql) use ($id): int { $s = db()->prepare($sql); $s->execute([$id]); return (int)$s->fetchColumn(); };
    try {
        if ($t === 'contractors' && ($n('SELECT COUNT(*) FROM contractor_workers WHERE contractor_id = ? AND deleted_at IS NULL') || $n('SELECT COUNT(*) FROM contractor_evaluations WHERE contractor_id = ? AND deleted_at IS NULL') || $n('SELECT COUNT(*) FROM contractor_docs WHERE contractor_id = ? AND deleted_at IS NULL')))
            return 'Kontraktor ini sudah punya pekerja, dokumen, atau prakualifikasi sehingga tidak dapat dihapus (jejak audit). Ubah Status Kerja Sama menjadi Nonaktif.';
        if ($t === 'contractor_workers') {
            if ($n('SELECT COUNT(*) FROM contractor_workers WHERE id = ? AND on_site = 1')) return 'Pekerja ini masih tercatat berada di lokasi. Lakukan check-out di menu Gerbang lebih dulu.';
            if ($n('SELECT COUNT(*) FROM contractor_certs WHERE worker_id = ? AND deleted_at IS NULL') || $n("SELECT COUNT(*) FROM site_access_log WHERE subject_type = 'worker' AND subject_id = ?"))
                return 'Pekerja ini sudah punya sertifikat atau riwayat keluar-masuk sehingga tidak dapat dihapus (jejak audit). Ubah Status menjadi Nonaktif.';
        }
        if ($t === 'visits' && $n('SELECT COUNT(*) FROM visits WHERE id = ? AND on_site = 1')) return 'Tamu ini masih tercatat berada di lokasi. Lakukan check-out di menu Gerbang lebih dulu.';
    } catch (Throwable $e) { error_log('QHSES kont_delete_block: ' . $e->getMessage()); }
    return null;
}

// ---------------------------------------------------------------- pengambilan data & sinkronisasi turunan

function kont_row(string $t, int $id): array
{
    if (!in_array($t, kont_tables(), true)) return [];
    $s = db()->prepare("SELECT * FROM `$t` WHERE id = ?"); $s->execute([$id]);
    return $s->fetch() ?: [];
}
function kont_contractor_docs(int $cid): array
{
    $s = db()->prepare('SELECT id, doc_type, doc_no, expiry_date, is_required FROM contractor_docs WHERE contractor_id = ? AND deleted_at IS NULL ORDER BY expiry_date DESC, id DESC');
    $s->execute([$cid]);
    return $s->fetchAll();
}
function kont_worker_certs(int $wid): array
{
    $s = db()->prepare('SELECT id, cert_type, cert_no, expiry_date, is_required FROM contractor_certs WHERE worker_id = ? AND deleted_at IS NULL ORDER BY expiry_date DESC, id DESC');
    $s->execute([$wid]);
    return $s->fetchAll();
}
function kont_contractor_fetch(int $id): ?array
{
    $s = db()->prepare('SELECT * FROM contractors WHERE id = ? AND deleted_at IS NULL'); $s->execute([$id]);
    return $s->fetch() ?: null;
}

/** Analisis dokumen wajib kontraktor: expired[], soon[], missing[], label ringkasan */
function kont_docs_analyze(array $c, array $docs): array
{
    $base = kont_required_docs((string)($c['risk_level'] ?? ''));
    $g = kont_group($docs, 'doc_type', $base);
    $missing = array_values(array_diff($base, $g['present']));
    $label = $g['expired'] ? 'Ada yang Kedaluwarsa' : ($missing ? 'Tidak Lengkap' : ($g['soon'] ? 'Segera Berakhir' : 'Lengkap'));
    return ['expired' => $g['expired'], 'soon' => $g['soon'], 'missing' => $missing, 'label' => $label, 'baseline' => $base];
}

/** Status akses kontraktor beserta alasan. $c harus sudah memuat ringkasan prakualifikasi terkini. */
function kont_contractor_state(array $c, ?array $docs = null): array
{
    $today = date('Y-m-d'); $soonD = date('Y-m-d', strtotime('+30 days'));
    if ($docs === null) $docs = kont_contractor_docs((int)$c['id']);
    $an = kont_docs_analyze($c, $docs);
    $st = (string)($c['status'] ?? 'Aktif');
    if ($st === 'Blacklist') {
        return ['access' => 'Blacklist', 'reasons' => ['Kontraktor masuk daftar hitam (blacklist).' . (!empty($c['status_note']) ? ' ' . $c['status_note'] : '')], 'warnings' => [], 'docs' => $an];
    }
    $reasons = []; $warn = []; $noPre = false;
    if ($st === 'Nonaktif') $reasons[] = 'Status kerja sama Nonaktif.';
    if (!empty($c['contract_end']) && $c['contract_end'] < $today) $reasons[] = 'Kontrak berakhir pada ' . fdate($c['contract_end']) . '.';
    $res = $c['last_result'] ?? null;
    if (!$res) { $noPre = true; $reasons[] = 'Belum menjalani prakualifikasi.'; }
    elseif ($res === 'Tidak Lulus') $reasons[] = 'Prakualifikasi terakhir tidak lulus.';
    elseif (!empty($c['prequal_expiry']) && $c['prequal_expiry'] < $today) $reasons[] = 'Masa berlaku prakualifikasi berakhir pada ' . fdate($c['prequal_expiry']) . '.';
    else {
        if ($res === 'Bersyarat') $warn[] = 'Lulus bersyarat: penuhi syarat yang tercatat pada prakualifikasi.';
        if (!empty($c['prequal_expiry']) && $c['prequal_expiry'] <= $soonD) $warn[] = 'Prakualifikasi berakhir ' . fdate($c['prequal_expiry']) . ': jadwalkan prakualifikasi ulang.';
    }
    if ($an['expired']) $reasons[] = 'Dokumen wajib kedaluwarsa: ' . implode(', ', $an['expired']) . '.';
    if ($an['missing']) $reasons[] = 'Dokumen wajib belum ada: ' . implode(', ', $an['missing']) . '.';
    if ($an['soon']) $warn[] = 'Dokumen berakhir dalam 30 hari: ' . implode(', ', $an['soon']) . '.';
    [$cr, $cw] = csms_state_extra($c);   // CSMS: skorsing kontraktor aktif, Stop Work, evaluasi kinerja, penutupan kontrak
    $reasons = array_merge($reasons, $cr); $warn = array_merge($warn, $cw);
    if ($reasons) $access = ($noPre && $st !== 'Nonaktif') ? 'Belum Prakualifikasi' : 'Ditangguhkan';
    else $access = $res === 'Bersyarat' ? 'Bersyarat' : 'Diizinkan';
    return ['access' => $access, 'reasons' => $reasons, 'warnings' => $warn, 'docs' => $an];
}

/** Hitung ulang ringkasan satu kontraktor dari prakualifikasi & dokumen. Mengembalikan baris terbaru (atau null). */
function kont_sync_contractor(int $id, bool $withWorkers = true): ?array
{
    if ($id < 1) return null;
    $pdo = db();
    $c = kont_contractor_fetch($id);
    if (!$c) return null;
    $s = $pdo->prepare('SELECT eval_date, total_score, grade, result, valid_until FROM contractor_evaluations WHERE contractor_id = ? AND deleted_at IS NULL ORDER BY eval_date DESC, id DESC LIMIT 1');
    $s->execute([$id]); $ev = $s->fetch();
    $c['last_prequal_date'] = $ev['eval_date'] ?? null; $c['last_score'] = $ev['total_score'] ?? null;
    $c['last_grade'] = $ev['grade'] ?? null; $c['last_result'] = $ev['result'] ?? null; $c['prequal_expiry'] = $ev['valid_until'] ?? null;
    $state = kont_contractor_state($c);
    $c['docs_status'] = $state['docs']['label']; $c['access_status'] = $state['access'];
    $pdo->prepare('UPDATE contractors SET last_prequal_date=?, last_score=?, last_grade=?, last_result=?, prequal_expiry=?, docs_status=?, access_status=? WHERE id=?')
        ->execute([$c['last_prequal_date'], $c['last_score'], $c['last_grade'], $c['last_result'], $c['prequal_expiry'], $c['docs_status'], $c['access_status'], $id]);
    if ($withWorkers) {
        $ids = $pdo->prepare('SELECT id FROM contractor_workers WHERE contractor_id = ? AND deleted_at IS NULL');
        $ids->execute([$id]);
        foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $wid) kont_sync_worker((int)$wid, $c);
    }
    return $c;
}

function kont_sync_worker(int $id, ?array $contractor = null): void
{
    if ($id < 1) return;
    $s = db()->prepare('SELECT * FROM contractor_workers WHERE id = ? AND deleted_at IS NULL'); $s->execute([$id]);
    $w = $s->fetch();
    if (!$w) return;
    $certs = kont_worker_certs($id);
    $g = kont_group($certs, 'cert_type');
    $cert = !$g['count'] ? 'Belum Ada Sertifikat' : ($g['expired'] ? 'Ada yang Kedaluwarsa' : ($g['soon'] ? 'Segera Berakhir' : 'Lengkap'));
    $dec = kont_worker_decision($w, $contractor, $certs);
    $pass = !$dec['ok'] ? 'Tidak Boleh Masuk' : ($dec['conditional'] ? 'Bersyarat' : 'Boleh Masuk');
    db()->prepare('UPDATE contractor_workers SET induction_status=?, cert_status=?, pass_status=? WHERE id=?')
        ->execute([kont_induction_label($w), $cert, $pass, $id]);
}

function kont_sync_visit(int $id): void
{
    if ($id < 1) return;
    $pdo = db();
    $s = $pdo->prepare('SELECT * FROM visits WHERE id = ? AND deleted_at IS NULL'); $s->execute([$id]);
    $v = $s->fetch();
    if (!$v) return;
    if (($v['induction_status'] ?? '') === 'Lulus') {
        $pdo->prepare("UPDATE visits SET induction_at = COALESCE(induction_at, ?), induction_method = COALESCE(induction_method, 'Tatap Muka'), status = IF(status = 'Menunggu Induksi', 'Siap Masuk', status) WHERE id = ?")
            ->execute([date('Y-m-d H:i:s'), $id]);
    } else {
        $pdo->prepare("UPDATE visits SET status = IF(status = 'Siap Masuk', 'Menunggu Induksi', status) WHERE id = ?")->execute([$id]);
    }
}

/** Status Kedaluwarsa dokumen / sertifikat (bergantung tanggal hari ini) */
function kont_refresh_dates(): void
{
    $case = "CASE WHEN expiry_date IS NULL THEN 'Tanpa Batas Waktu' WHEN expiry_date < CURDATE() THEN 'Kedaluwarsa'
             WHEN expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'Segera Berakhir' ELSE 'Berlaku' END";
    foreach (['contractor_docs', 'contractor_certs'] as $t) db()->exec("UPDATE `$t` SET status = $case WHERE deleted_at IS NULL");
}

function kont_sync_all(): void
{
    $pdo = db();
    kont_refresh_dates();
    $cmap = [];
    foreach ($pdo->query('SELECT id FROM contractors WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        $c = kont_sync_contractor((int)$cid, false);
        if ($c) $cmap[(int)$cid] = $c;
    }
    foreach ($pdo->query('SELECT id, contractor_id FROM contractor_workers WHERE deleted_at IS NULL')->fetchAll() as $w)
        kont_sync_worker((int)$w['id'], $cmap[(int)$w['contractor_id']] ?? null);
    foreach ($pdo->query("SELECT id FROM visits WHERE deleted_at IS NULL AND induction_status = 'Lulus' AND status = 'Menunggu Induksi'")->fetchAll(PDO::FETCH_COLUMN) as $vid) kont_sync_visit((int)$vid);
}

/** Dipanggil setelah data disimpan atau dihapus ($before = kondisi sebelum diubah) */
function kont_after_change(string $table, int $id, ?array $before = null): void
{
    if (!in_array($table, kont_tables(), true) || !kont_ready()) return;
    try {
        switch ($table) {
            case 'contractors':
                kont_sync_contractor($id);
                break;
            case 'contractor_evaluations':
            case 'contractor_docs':
                $r = kont_row($table, $id);
                foreach (array_unique(array_filter([(int)($r['contractor_id'] ?? 0), (int)($before['contractor_id'] ?? 0)])) as $c) kont_sync_contractor($c);
                break;
            case 'contractor_workers':
                kont_sync_worker($id);
                break;
            case 'contractor_certs':
                $r = kont_row($table, $id);
                foreach (array_unique(array_filter([(int)($r['worker_id'] ?? 0), (int)($before['worker_id'] ?? 0)])) as $w) kont_sync_worker($w);
                break;
            case 'visits':
                kont_sync_visit($id);
                break;
        }
    } catch (Throwable $e) { error_log('QHSES kont_after_change: ' . $e->getMessage()); }
}

// ---------------------------------------------------------------- keputusan boleh masuk

/** Keputusan boleh masuk seorang pekerja kontraktor: ok, conditional, tone, label, reasons[], warnings[] */
function kont_worker_decision(array $w, ?array $c = null, ?array $certs = null): array
{
    $today = date('Y-m-d'); $soonD = date('Y-m-d', strtotime('+30 days'));
    $reasons = []; $warn = []; $cond = false;
    if ($c === null) $c = kont_sync_contractor_readonly((int)($w['contractor_id'] ?? 0));
    if ($certs === null) $certs = kont_worker_certs((int)$w['id']);
    if (($w['status'] ?? 'Aktif') !== 'Aktif') $reasons[] = 'Status pekerja: ' . ($w['status'] ?: '—') . '.';
    if (($sb = csms_worker_block((int)($w['id'] ?? 0)))) $reasons[] = $sb;   // CSMS: skorsing pekerja
    if (!$c) $reasons[] = 'Kontraktor tidak ditemukan.';
    else {
        $st = kont_contractor_state($c);
        if (in_array($st['access'], ['Blacklist', 'Ditangguhkan', 'Belum Prakualifikasi'], true))
            $reasons[] = 'Kontraktor ' . $c['name'] . ' berstatus ' . $st['access'] . '.' . ($st['reasons'] ? ' ' . $st['reasons'][0] : '');
        elseif ($st['access'] === 'Bersyarat') { $cond = true; $warn[] = 'Kontraktor lulus bersyarat: batasi pekerjaan sesuai syarat prakualifikasi.'; }
    }
    if (kfoto_required() && array_key_exists('photo_file', $w) && !kfoto_has($w)) $reasons[] = 'Foto pekerja belum diunggah (wajib untuk kartu QR dan verifikasi wajah).';
    $exp = $w['induction_expiry'] ?? null;
    if (!$exp) $reasons[] = 'Belum menjalani induksi keselamatan.';
    elseif ($exp < $today) $reasons[] = 'Induksi keselamatan berakhir pada ' . fdate($exp) . '.';
    elseif ($exp <= $soonD) $warn[] = 'Induksi keselamatan berakhir ' . fdate($exp) . '.';
    $g = kont_group($certs, 'cert_type');
    if ($g['expired']) $reasons[] = 'Sertifikat wajib kedaluwarsa: ' . implode(', ', $g['expired']) . '.';
    if ($g['soon']) $warn[] = 'Sertifikat berakhir dalam 30 hari: ' . implode(', ', $g['soon']) . '.';
    $ok = !$reasons;
    return [
        'ok' => $ok, 'conditional' => $ok && $cond, 'tone' => !$ok ? 'red' : (($warn || $cond) ? 'amber' : 'green'),
        'label' => !$ok ? 'Tidak Boleh Masuk' : ($cond ? 'Bersyarat' : 'Boleh Masuk'), 'reasons' => $reasons, 'warnings' => $warn,
    ];
}
function kont_sync_contractor_readonly(int $id): ?array
{
    $c = kont_contractor_fetch($id);
    if (!$c) return null;
    $s = db()->prepare('SELECT result, valid_until FROM contractor_evaluations WHERE contractor_id = ? AND deleted_at IS NULL ORDER BY eval_date DESC, id DESC LIMIT 1');
    $s->execute([$id]); $ev = $s->fetch();
    $c['last_result'] = $ev['result'] ?? null; $c['prequal_expiry'] = $ev['valid_until'] ?? null;
    return $c;
}

/** Keputusan boleh masuk seorang tamu */
function kont_visit_decision(array $v): array
{
    $today = date('Y-m-d'); $reasons = []; $warn = []; $hard = false;
    $from = (string)($v['visit_date'] ?? ''); $to = (string)(($v['valid_until'] ?? '') ?: $from);
    if (($v['status'] ?? '') === 'Dibatalkan') { $reasons[] = 'Kunjungan dibatalkan.'; $hard = true; }
    if (($v['induction_status'] ?? '') !== 'Lulus') $reasons[] = 'Induksi keselamatan belum diselesaikan.';
    if ($from !== '' && $today < $from) $reasons[] = 'Kunjungan dijadwalkan ' . fdate($from) . ' (belum berlaku).';
    if ($to !== '' && $today > $to) { $reasons[] = 'Masa kunjungan berakhir pada ' . fdate($to) . ' (pass kedaluwarsa).'; $hard = true; }
    if (($v['source'] ?? '') === 'Mandiri') $warn[] = 'Pendaftaran mandiri: cocokkan identitas (KTP / paspor) dan konfirmasi ke tuan rumah sebelum mengizinkan masuk.';
    if (($v['area_risk'] ?? '') !== 'Area Umum (Kantor)' && !empty($v['area_risk'])) $warn[] = 'Area ' . mb_strtolower((string)$v['area_risk']) . ': wajib didampingi dan memakai APD.';
    $ok = !$reasons;
    return ['ok' => $ok, 'conditional' => false, 'tone' => !$ok ? ($hard ? 'red' : 'amber') : ($warn ? 'amber' : 'green'),
            'label' => $ok ? 'Boleh Masuk' : 'Tidak Boleh Masuk', 'reasons' => $reasons, 'warnings' => $warn];
}

// ---------------------------------------------------------------- QR, token, pencarian

function kont_token_valid(string $t): bool { return (bool)preg_match('/^[a-f0-9]{32}$/', $t); }
function kont_pass_url(string $token): string { return ptw_base_url() . '/verify_akses.php?t=' . $token; }
function kont_induct_url(string $token, string $lang = ''): string { return ptw_base_url() . '/induksi.php?t=' . $token . ($lang !== '' ? '&lang=' . $lang : ''); }
function kont_register_url(): string { return ptw_base_url() . '/tamu.php'; }

/** Pastikan baris punya token (data lama / dibuat lewat impor) */
function kont_ensure_token(string $table, array $row): string
{
    if (!in_array($table, ['visits', 'contractor_workers'], true)) return '';
    if (!empty($row['token'])) return (string)$row['token'];
    $t = bin2hex(random_bytes(16));
    db()->prepare("UPDATE `$table` SET token = ? WHERE id = ? AND token IS NULL")->execute([$t, (int)$row['id']]);
    $s = db()->prepare("SELECT token FROM `$table` WHERE id = ?"); $s->execute([(int)$row['id']]);
    return (string)$s->fetchColumn();
}

/** Cari pemilik token: ['type' => 'visit'|'worker', 'row' => [...]] atau null */
function kont_find_by_token(string $t): ?array
{
    $t = strtolower(trim($t));
    if (!kont_token_valid($t)) return null;
    $s = db()->prepare('SELECT * FROM visits WHERE token = ? AND deleted_at IS NULL'); $s->execute([$t]);
    if ($r = $s->fetch()) return ['type' => 'visit', 'row' => $r];
    $s = db()->prepare('SELECT w.*, c.name AS contractor_name FROM contractor_workers w LEFT JOIN contractors c ON c.id = w.contractor_id WHERE w.token = ? AND w.deleted_at IS NULL');
    $s->execute([$t]);
    if ($r = $s->fetch()) return ['type' => 'worker', 'row' => $r];
    return null;
}

/** "Budi Santoso" -> "Budi S." (tampilan publik) */
function kont_mask_name(string $n): string
{
    $p = preg_split('/\s+/u', trim($n)) ?: [];
    if (count($p) < 2) return $n;
    return $p[0] . ' ' . mb_strtoupper(mb_substr(end($p), 0, 1)) . '.';
}

// ---------------------------------------------------------------- induksi (materi, kuis, penilaian)

function kont_audience(string $type): string { return $type === 'worker' ? 'Pekerja Kontraktor' : 'Tamu'; }

function kont_topics(string $audience, string $lang): array
{
    foreach ([$lang, 'id'] as $l) {
        $s = db()->prepare("SELECT title, body FROM induction_topics WHERE deleted_at IS NULL AND is_active = 'Aktif' AND lang = ? AND audience IN ('Semua', ?) ORDER BY sort_order, id");
        $s->execute([$l, $audience]);
        $rows = $s->fetchAll();
        if ($rows) return $rows;
    }
    return [];
}
/** Soal acak untuk satu percobaan (kembali ke bahasa Indonesia bila belum ada soal pada bahasa yang dipilih) */
function kont_questions(string $audience, string $lang, int $n): array
{
    foreach ([$lang, 'id'] as $l) {
        $s = db()->prepare("SELECT id, question, opt_a, opt_b, opt_c, opt_d FROM induction_questions WHERE deleted_at IS NULL AND is_active = 'Aktif' AND lang = ? AND audience IN ('Semua', ?)");
        $s->execute([$l, $audience]);
        $rows = $s->fetchAll();
        if ($rows) { shuffle($rows); return array_slice($rows, 0, $n); }
    }
    return [];
}
/** Nilai jawaban. $ids = soal yang disajikan (dari sesi), $ans = [id => 'A'..'D']. Mengembalikan [persen, benar, total, salah[]] */
function kont_grade(array $ids, array $ans): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) return [0, 0, 0, []];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $s = db()->prepare("SELECT id, question, opt_a, opt_b, opt_c, opt_d, correct, explanation FROM induction_questions WHERE id IN ($ph)");
    $s->execute($ids);
    $ok = 0; $wrong = [];
    foreach ($s->fetchAll() as $q) {
        $given = strtoupper((string)($ans[$q['id']] ?? ''));
        if ($given === $q['correct']) $ok++; else $wrong[] = $q + ['given' => $given];
    }
    return [(int)round(100 * $ok / count($ids)), $ok, count($ids), $wrong];
}

/** Teks materi: baris berawalan "- " jadi butir daftar (aman XSS) */
function kont_render_body(string $b): string
{
    $out = ''; $inList = false;
    foreach (preg_split('/\R/u', $b) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (strncmp($line, '- ', 2) === 0) { if (!$inList) { $out .= '<ul>'; $inList = true; } $out .= '<li>' . e(substr($line, 2)) . '</li>'; }
        else { if ($inList) { $out .= '</ul>'; $inList = false; } $out .= '<p>' . e($line) . '</p>'; }
    }
    return $out . ($inList ? '</ul>' : '');
}

/** Catat induksi lulus (online) dan perbarui status */
function kont_induction_complete(string $type, array $row, int $pct, string $lang): void
{
    $now = date('Y-m-d H:i:s'); $pdo = db();
    if ($type === 'visit') {
        $pdo->prepare("UPDATE visits SET induction_status='Lulus', induction_score=?, induction_at=?, induction_method='Online (QR)', lang=?, status=IF(status='Menunggu Induksi','Siap Masuk',status) WHERE id=?")
            ->execute([$pct, $now, $lang, (int)$row['id']]);
        $tbl = 'visits'; $name = (string)$row['visitor_name'];
    } else {
        $pdo->prepare("UPDATE contractor_workers SET induction_date=?, induction_expiry=?, induction_score=?, induction_method='Online (QR)' WHERE id=?")
            ->execute([date('Y-m-d'), doc_add_months(date('Y-m-d'), kont_worker_induction_months()), $pct, (int)$row['id']]);
        kont_sync_worker((int)$row['id']);
        $tbl = 'contractor_workers'; $name = (string)$row['name'];
    }
    audit_log('induction', $tbl, (int)$row['id'], (string)($row['code'] ?? ''), 'Induksi keselamatan lulus (nilai ' . $pct . '%, bahasa ' . strtoupper($lang) . ')', null,
        ['id' => null, 'name' => $name . ' (induksi mandiri)', 'role' => null]);
}
function kont_attempt_log(string $type, int $id, string $lang, int $score, int $total, bool $passed): void
{
    try {
        db()->prepare('INSERT INTO induction_attempts (created_at, subject_type, subject_id, lang, score, total, passed, ip) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([date('Y-m-d H:i:s'), $type, $id, $lang, $score, $total, $passed ? 1 : 0, sec_ip()]);
    } catch (Throwable $e) { error_log('QHSES induction_attempts: ' . $e->getMessage()); }
}

// ---------------------------------------------------------------- gerbang: check-in / check-out

/** Catat check-in / check-out. Mengembalikan [berhasil, pesan]. */
function kont_gate_action(string $type, int $id, string $action, ?string $note = null, ?array $off = null): array
{
    // $off (mode offline, dipakai gate_offline.php): ['when' => 'Y-m-d H:i:s' waktu scan di HP, 'uuid' => anti ganda]. Hasil: [berhasil, pesan, kode].
    if (!in_array($type, ['visit', 'worker'], true) || !in_array($action, ['in', 'out'], true)) return [false, 'Permintaan tidak valid.', 'rejected'];
    $tbl = $type === 'visit' ? 'visits' : 'contractor_workers';
    $pdo = db(); $u = audit_actor(); $offline = $off !== null;
    $now = $offline ? (string)$off['when'] : date('Y-m-d H:i:s');
    $cols = 'created_at, subject_type, subject_id, subject_code, subject_name, company, action, user_id, user_name, note' . ($offline ? ', client_uuid, source, synced_at' : '');
    $log = $pdo->prepare('INSERT INTO site_access_log (' . $cols . ') VALUES (?,?,?,?,?,?,?,?,?,?' . ($offline ? ',?,?,?' : '') . ')');
    try {
        if ($offline) {   // idempotensi: UUID yang sama tidak dicatat dua kali
            $d = $pdo->prepare('SELECT 1 FROM site_access_log WHERE client_uuid = ?'); $d->execute([$off['uuid']]);
            if ($d->fetchColumn()) return [true, 'Catatan ini sudah tercatat sebelumnya.', 'dup'];
        }
        $pdo->beginTransaction();
        $s = $pdo->prepare("SELECT * FROM `$tbl` WHERE id = ? AND deleted_at IS NULL FOR UPDATE"); $s->execute([$id]);
        $r = $s->fetch();
        if (!$r) { $pdo->rollBack(); return [false, 'Data tidak ditemukan atau sudah dihapus.', 'rejected']; }
        $name = (string)($type === 'visit' ? $r['visitor_name'] : $r['name']);
        $company = $type === 'visit' ? (string)$r['company'] : (string)($pdo->query('SELECT name FROM contractors WHERE id = ' . (int)$r['contractor_id'])->fetchColumn() ?: '');
        $code = (string)($r['code'] ?? '');
        $mk = function (string $act, ?string $n, ?string $uuid = null) use ($log, $now, $type, $id, $code, $name, $company, $u, $offline): void {
            $p = [$now, $type, $id, $code, mb_substr($name, 0, 190), mb_substr($company, 0, 190), $act, $u['id'], mb_substr((string)$u['name'], 0, 150), $n !== null ? mb_substr($n, 0, 255) : null];
            if ($offline) { $p[] = $uuid; $p[] = 'offline'; $p[] = date('Y-m-d H:i:s'); }
            $log->execute($p);
        };
        $tag = $offline ? ' [offline ' . $now . ']' : '';
        $lastIn = (string)($r['last_in_at'] ?? ''); $lastOut = (string)($r['last_out_at'] ?? '');
        $latest = max($lastIn !== '' ? (int)strtotime($lastIn) : 0, $lastOut !== '' ? (int)strtotime($lastOut) : 0);
        if ($offline && (int)strtotime($now) < $latest) {   // sudah ada catatan lebih baru (mis. dicatat satpam lain): hanya masuk riwayat, status tidak diubah
            $mk($action, trim($note . '; urutan lampau, status tidak diubah', '; '), $off['uuid']);
            $pdo->commit();
            audit_log($action === 'in' ? 'gate_in' : 'gate_out', $tbl, $id, $code, ($action === 'in' ? 'Check-in' : 'Check-out') . ': ' . $name . ' (urutan lampau, status tidak diubah)' . $tag);
            return [true, $name . ': dicatat di riwayat, status tidak diubah karena sudah ada catatan yang lebih baru.', 'late'];
        }
        $warn = null;
        if ($action === 'in') {
            $chk = $r;
            if ($offline && $type === 'visit') {   // nilai masa berlaku pada TANGGAL SCAN, bukan tanggal sinkron
                $ed = substr($now, 0, 10); $f0 = (string)($r['visit_date'] ?? ''); $t0 = (string)(($r['valid_until'] ?? '') ?: $f0);
                if (($f0 === '' || $ed >= $f0) && ($t0 === '' || $ed <= $t0)) { $chk['visit_date'] = date('Y-m-d'); $chk['valid_until'] = date('Y-m-d'); }
            }
            $dec = $type === 'visit' ? kont_visit_decision($chk) : kont_worker_decision($r);
            if (!$dec['ok']) {
                if (!$offline) { $pdo->rollBack(); return [false, 'Check-in ditolak. ' . implode(' ', $dec['reasons']), 'rejected']; }
                $warn = 'PERIKSA: saat sinkron status tidak lagi boleh masuk. ' . implode(' ', $dec['reasons']);   // orang sudah terlanjur masuk: tetap dicatat
            }
            if ((int)$r['on_site'] === 1) {
                if (substr($lastIn, 0, 10) === substr($now, 0, 10)) {
                    $pdo->rollBack();
                    if (function_exists('gate_flag_raise')) gate_flag_raise($type, $id, 'masuk_ganda', 'Check-in diminta padahal ' . $name . ' sudah tercatat di lokasi sejak ' . date('H.i', strtotime($lastIn)) . ' WIB (QR mungkin dipakai orang lain).', $offline ? (int)strtotime($now) : null);
                    $m = $name . ' sudah tercatat berada di lokasi sejak ' . date('H.i', strtotime($lastIn)) . ' WIB.';
                    return [$offline, $m, $offline ? 'skipped' : 'rejected'];
                }
                $mk('out', 'Ditutup otomatis: lupa check-out sebelum check-in baru');
            }
            if ($type === 'visit') $pdo->prepare("UPDATE visits SET on_site = 1, last_in_at = ?, status = 'Di Lokasi' WHERE id = ?")->execute([$now, $id]);
            else $pdo->prepare('UPDATE contractor_workers SET on_site = 1, last_in_at = ? WHERE id = ?')->execute([$now, $id]);
            $inNote = trim((string)$note . ($warn ? '; ' . $warn : ''), '; ');
            $mk('in', $inNote !== '' ? $inNote : null, $offline ? $off['uuid'] : null);
            $msg = 'Check-in berhasil: ' . $name . ' (' . date('H.i', strtotime($now)) . ' WIB).' . ($warn ? ' ' . $warn : '');
        } else {
            if ((int)$r['on_site'] !== 1) { $pdo->rollBack(); return [$offline, $name . ' tidak tercatat berada di lokasi.', $offline ? 'skipped' : 'rejected']; }
            if ($type === 'visit') {
                $end = (string)(($r['valid_until'] ?? '') ?: $r['visit_date']);
                $pdo->prepare('UPDATE visits SET on_site = 0, last_out_at = ?, status = ? WHERE id = ?')->execute([$now, substr($now, 0, 10) >= $end ? 'Selesai' : 'Siap Masuk', $id]);
            } else $pdo->prepare('UPDATE contractor_workers SET on_site = 0, last_out_at = ? WHERE id = ?')->execute([$now, $id]);
            $mk('out', $note, $offline ? $off['uuid'] : null);
            $msg = 'Check-out berhasil: ' . $name . ' (' . date('H.i', strtotime($now)) . ' WIB).';
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($offline && $e instanceof PDOException && (string)$e->getCode() === '23000') return [true, 'Catatan ini sudah tercatat sebelumnya.', 'dup'];   // balapan UUID ganda
        error_log('QHSES kont_gate_action: ' . $e->getMessage());
        return [false, 'Gagal mencatat: terjadi kesalahan database.', 'error'];
    }
    audit_log($action === 'in' ? 'gate_in' : 'gate_out', $tbl, $id, $code, ($action === 'in' ? 'Check-in: ' : 'Check-out: ') . $name . ($note && !$offline ? ' (' . $note . ')' : '') . $tag . ($warn ? ' — ' . $warn : ''));
    return [true, $msg, $warn ? 'ok_warn' : 'ok'];
}

/** Semua orang yang tercatat sedang di lokasi (tamu + pekerja kontraktor), terlama dulu */
function kont_onsite(): array
{
    $pdo = db();
    $v = $pdo->query("SELECT 'visit' AS type, id, code, visitor_name AS name, company, host_name AS detail, area_risk, phone, last_in_at, token FROM visits WHERE deleted_at IS NULL AND on_site = 1")->fetchAll();
    $w = $pdo->query("SELECT 'worker' AS type, w.id, w.code, w.name, c.name AS company, w.position AS detail, NULL AS area_risk, w.phone, w.last_in_at, w.token
        FROM contractor_workers w LEFT JOIN contractors c ON c.id = w.contractor_id WHERE w.deleted_at IS NULL AND w.on_site = 1")->fetchAll();
    $all = array_merge($v, $w);
    usort($all, fn($a, $b) => strcmp((string)$a['last_in_at'], (string)$b['last_in_at']));
    return $all;
}

// ---------------------------------------------------------------- dashboard & pengingat

function kont_stats(): array
{
    $pdo = db();
    $one = function (string $sql) use ($pdo): int { return (int)$pdo->query($sql)->fetchColumn(); };
    return [
        'ctr_total'  => $one("SELECT COUNT(*) FROM contractors WHERE deleted_at IS NULL AND status = 'Aktif'"),
        'ctr_ok'     => $one("SELECT COUNT(*) FROM contractors WHERE deleted_at IS NULL AND status = 'Aktif' AND access_status IN ('Diizinkan','Bersyarat')"),
        'ctr_block'  => $one("SELECT COUNT(*) FROM contractors WHERE deleted_at IS NULL AND status = 'Aktif' AND access_status IN ('Ditangguhkan','Belum Prakualifikasi')"),
        'docs_bad'   => $one("SELECT COUNT(*) FROM contractors WHERE deleted_at IS NULL AND status = 'Aktif' AND docs_status = 'Ada yang Kedaluwarsa'"),
        'docs_soon'  => $one("SELECT COUNT(*) FROM contractors WHERE deleted_at IS NULL AND status = 'Aktif' AND docs_status = 'Segera Berakhir'"),
        'cert_bad'   => $one("SELECT COUNT(*) FROM contractor_workers WHERE deleted_at IS NULL AND status = 'Aktif' AND cert_status = 'Ada yang Kedaluwarsa'"),
        'cert_soon'  => $one("SELECT COUNT(*) FROM contractor_workers WHERE deleted_at IS NULL AND status = 'Aktif' AND cert_status = 'Segera Berakhir'"),
        'onsite_v'   => $one('SELECT COUNT(*) FROM visits WHERE deleted_at IS NULL AND on_site = 1'),
        'onsite_w'   => $one('SELECT COUNT(*) FROM contractor_workers WHERE deleted_at IS NULL AND on_site = 1'),
        'stale'      => $one("SELECT (SELECT COUNT(*) FROM visits WHERE deleted_at IS NULL AND on_site = 1 AND last_in_at < CURDATE()) + (SELECT COUNT(*) FROM contractor_workers WHERE deleted_at IS NULL AND on_site = 1 AND last_in_at < CURDATE())"),
        'visit_today' => $one('SELECT COUNT(*) FROM visits WHERE deleted_at IS NULL AND visit_date <= CURDATE() AND COALESCE(valid_until, visit_date) >= CURDATE()'),
        'visit_wait' => $one("SELECT COUNT(*) FROM visits WHERE deleted_at IS NULL AND status = 'Menunggu Induksi' AND COALESCE(valid_until, visit_date) >= CURDATE()"),
    ];
}

/** Pengingat dashboard (format sama dengan reminders() di bootstrap.php) */
function kont_reminders(): array
{
    if (!kont_ready()) return [];
    $out = []; $today = date('Y-m-d');
    try {
        $pdo = db();
        $q = function (string $sql, array $p = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); };
        foreach ($q("SELECT id, code, name, access_status, docs_status, prequal_expiry FROM contractors WHERE deleted_at IS NULL AND status = 'Aktif' AND (docs_status IN ('Ada yang Kedaluwarsa','Segera Berakhir') OR (prequal_expiry IS NOT NULL AND prequal_expiry <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)))") as $r) {
            $bad = $r['docs_status'] === 'Ada yang Kedaluwarsa';
            if ($bad || $r['docs_status'] === 'Segera Berakhir')
                $out[] = ['lvl' => $bad ? 'red' : 'amber', 'title' => 'Dokumen kontraktor · ' . $r['name'], 'sub' => $bad ? 'Ada dokumen wajib kedaluwarsa: kontraktor ditangguhkan' : 'Dokumen berakhir dalam 30 hari', 'date' => null, 'href' => 'kontraktor_view.php?id=' . (int)$r['id']];
            if (!empty($r['prequal_expiry']) && $r['prequal_expiry'] <= date('Y-m-d', strtotime('+30 days')))
                $out[] = ['lvl' => $r['prequal_expiry'] < $today ? 'red' : 'amber', 'title' => 'Prakualifikasi ulang · ' . $r['name'], 'sub' => $r['prequal_expiry'] < $today ? 'Masa berlaku prakualifikasi sudah berakhir' : 'Berakhir dalam 30 hari', 'date' => $r['prequal_expiry'], 'href' => 'kontraktor_view.php?id=' . (int)$r['id']];
        }
        foreach ($q("SELECT c.id, c.name, SUM(w.cert_status = 'Ada yang Kedaluwarsa') AS bad, SUM(w.cert_status = 'Segera Berakhir') AS soon
            FROM contractor_workers w JOIN contractors c ON c.id = w.contractor_id
            WHERE w.deleted_at IS NULL AND c.deleted_at IS NULL AND w.status = 'Aktif' GROUP BY c.id, c.name HAVING bad > 0 OR soon > 0") as $r) {
            if ((int)$r['bad'] > 0) $out[] = ['lvl' => 'red', 'title' => 'Sertifikat pekerja · ' . $r['name'], 'sub' => (int)$r['bad'] . ' pekerja punya sertifikat wajib kedaluwarsa', 'date' => null, 'href' => 'module.php?m=contractor_workers'];
            elseif ((int)$r['soon'] > 0) $out[] = ['lvl' => 'amber', 'title' => 'Sertifikat pekerja · ' . $r['name'], 'sub' => (int)$r['soon'] . ' pekerja punya sertifikat berakhir ≤ 30 hari', 'date' => null, 'href' => 'module.php?m=contractor_workers'];
        }
        $stale = (int)$pdo->query("SELECT (SELECT COUNT(*) FROM visits WHERE deleted_at IS NULL AND on_site = 1 AND last_in_at < CURDATE()) + (SELECT COUNT(*) FROM contractor_workers WHERE deleted_at IS NULL AND on_site = 1 AND last_in_at < CURDATE())")->fetchColumn();
        if ($stale > 0) $out[] = ['lvl' => 'amber', 'title' => 'Belum check-out · ' . $stale . ' orang', 'sub' => 'Tercatat masuk sebelum hari ini: periksa daftar hadir di Gerbang', 'date' => null, 'href' => 'gate.php'];
    } catch (Throwable $e) { error_log('QHSES kont_reminders: ' . $e->getMessage()); }
    return $out;
}

// ---------------------------------------------------------------- terjemahan halaman publik (Indonesia / English)

function kont_lang(string $l): string { return $l === 'en' ? 'en' : 'id'; }
function kont_t(string $k, string $lang = 'id', array $r = []): string
{
    static $T = [
        'reg_title'   => ['Pendaftaran Tamu', 'Visitor Registration'],
        'reg_intro'   => ['Isi data singkat, pelajari aturan keselamatan, lalu jawab kuis. Setelah lulus, Anda mendapat QR pass untuk ditunjukkan kepada petugas keamanan.', 'Fill in a few details, read the safety rules, then take a short quiz. After passing you will receive a QR pass to show to security.'],
        'f_name'      => ['Nama lengkap', 'Full name'],
        'f_company'   => ['Perusahaan / instansi', 'Company / organisation'],
        'f_phone'     => ['No. HP', 'Mobile number'],
        'f_id4'       => ['4 digit terakhir KTP / paspor', 'Last 4 digits of ID / passport'],
        'f_host'      => ['Yang dikunjungi (nama / bagian)', 'Person / department visited'],
        'f_purpose'   => ['Keperluan', 'Purpose of visit'],
        'f_area'      => ['Area yang akan dikunjungi', 'Area to be visited'],
        'f_vehicle'   => ['No. kendaraan (opsional)', 'Vehicle plate (optional)'],
        'f_consent'   => ['Saya setuju data saya dipakai untuk keperluan keamanan dan keselamatan lokasi selama masa penyimpanan yang ditetapkan perusahaan.', 'I agree that my data is used for site security and safety purposes for the retention period set by the company.'],
        'btn_register' => ['Daftar & mulai induksi', 'Register & start induction'],
        'err_required' => ['Lengkapi semua kolom bertanda * dan setujui pernyataan data.', 'Please complete all fields marked * and accept the data statement.'],
        'err_id4'     => ['Isi tepat 4 karakter terakhir identitas.', 'Enter exactly the last 4 characters of your ID.'],
        'err_rate'    => ['Terlalu banyak pendaftaran dari jaringan ini. Coba lagi beberapa menit lagi atau lapor ke resepsionis.', 'Too many registrations from this network. Try again in a few minutes or see reception.'],
        'err_cap'     => ['Kuota pendaftaran mandiri hari ini penuh. Silakan lapor ke resepsionis.', "Today's self-registration quota is full. Please see reception."],
        'closed'      => ['Pendaftaran mandiri sedang ditutup. Silakan lapor ke resepsionis / pos keamanan.', 'Self-registration is closed. Please see reception / the security post.'],
        'ind_title'   => ['Induksi Keselamatan', 'Safety Induction'],
        'ind_read'    => ['Baca semua materi berikut, lalu jawab kuis di bagian bawah.', 'Read all the material below, then answer the quiz at the bottom.'],
        'ind_quiz'    => ['Kuis', 'Quiz'],
        'ind_mark'    => ['Nilai lulus: {n}%', 'Pass mark: {n}%'],
        'ind_declare' => ['Saya telah membaca dan memahami aturan keselamatan di atas dan akan mematuhinya.', 'I have read and understood the safety rules above and will comply with them.'],
        'ind_submit'  => ['Kirim jawaban', 'Submit answers'],
        'ind_failed'  => ['Belum lulus (nilai {s}%, minimal {n}%). Pelajari ulang materi, lalu coba lagi.', 'Not passed yet (score {s}%, minimum {n}%). Review the material and try again.'],
        'ind_review'  => ['Jawaban yang perlu diperbaiki', 'Answers to review'],
        'ind_yours'   => ['Jawaban Anda', 'Your answer'],
        'ind_correct' => ['Jawaban benar', 'Correct answer'],
        'ind_locked'  => ['Terlalu banyak percobaan. Silakan menemui petugas HSE / resepsionis untuk induksi tatap muka.', 'Too many attempts. Please see the HSE officer / reception for a face-to-face induction.'],
        'ind_none'    => ['Materi atau soal induksi belum tersedia. Silakan menemui petugas HSE.', 'Induction material or questions are not available. Please see the HSE officer.'],
        'ind_answerall' => ['Jawab semua pertanyaan dan centang pernyataan.', 'Answer every question and tick the declaration.'],
        'ind_passed'  => ['Induksi selesai', 'Induction completed'],
        'ind_score'   => ['Nilai', 'Score'],
        'pass_show'   => ['Tunjukkan QR ini kepada petugas keamanan', 'Show this QR to security'],
        'pass_valid'  => ['Berlaku', 'Valid'],
        'pass_host'   => ['Tuan rumah', 'Host'],
        'pass_area'   => ['Area', 'Area'],
        'pass_ppe'    => ['APD wajib', 'Required PPE'],
        'pass_note'   => ['QR ini berlaku hanya pada masa kunjungan. Petugas akan mencocokkan identitas Anda sebelum mengizinkan masuk.', 'This QR is valid only during your visit. Security will match your ID before letting you in.'],
        'worker_done' => ['Induksi Anda tercatat. Kartu pekerja (QR) tetap dipakai di gerbang; pastikan sertifikat Anda masih berlaku.', 'Your induction is recorded. Keep using your worker card (QR) at the gate and make sure your certificates are still valid.'],
        'unknown'     => ['Tautan tidak dikenali', 'Link not recognised'],
        'unknown_sub' => ['Tautan ini tidak cocok dengan data mana pun, atau sudah tidak berlaku. Hubungi resepsionis / petugas HSE.', 'This link does not match any record or is no longer valid. Please contact reception / the HSE officer.'],
        'lang_switch' => ['English', 'Bahasa Indonesia'],
        'cancelled'   => ['Kunjungan ini dibatalkan. Hubungi tuan rumah atau resepsionis.', 'This visit was cancelled. Please contact your host or reception.'],
    ];
    $s = $T[$k][$lang === 'en' ? 1 : 0] ?? $k;
    foreach ($r as $a => $b) $s = str_replace('{' . $a . '}', (string)$b, $s);
    return $s;
}
/** Label dua bahasa untuk keperluan / area */
function kont_label(array $map, string $value, string $lang): string { return $lang === 'en' ? ($map[$value] ?? $value) : $value; }
/** Ketentuan APD menurut area (ditampilkan di pass) */
function kont_ppe_text(string $area, string $lang): string
{
    if ($area === 'Area Umum (Kantor)') return $lang === 'en' ? 'None for office areas; follow signs.' : 'Tidak wajib di area kantor; ikuti rambu.';
    if ($area === 'Area Berisiko Tinggi') return $lang === 'en' ? 'Hard hat, safety shoes, vest, safety glasses, hearing protection. Escort required.' : 'Helm, sepatu keselamatan, rompi, kacamata pelindung, penyumbat telinga. Wajib didampingi.';
    return $lang === 'en' ? 'Hard hat, safety shoes, high-visibility vest. Escort required.' : 'Helm, sepatu keselamatan, rompi. Wajib didampingi.';
}

// ---------------------------------------------------------------- kerangka halaman publik (tamu / induksi / verifikasi akses)

function kont_pub_headers(): void
{
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
}
function kont_pub_top(string $title, string $lang = 'id', bool $wide = false): void { ?><!doctype html>
<html lang="<?= e($lang) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="referrer" content="no-referrer"><meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> · <?= e(brand_title()) ?></title>
<?= brand_favicon() ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css"><?= theme_head() ?></head>
<body class="pub">
<main class="pub-card<?= $wide ? ' wide' : '' ?>">
  <div class="vf-brand"><?= brand_logo_html() ?><b><?= e(mb_strtoupper(brand_company())) ?></b></div>
<?php }
function kont_pub_bottom(): void { ?>
</main>
</body></html>
<?php }
