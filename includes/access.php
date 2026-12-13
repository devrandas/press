<?php
/**
 * Hak akses berbasis data karyawan.
 *
 * 1. Pengguna (users) wajib tertaut ke satu karyawan aktif (users.employee_id). Nama akun diambil dari karyawan.
 * 2. Peran `foreman` (Pengawas Lapangan) berlaku untuk karyawan aktif di departemen mana pun. Foreman boleh membuat
 *    JSA dan PTW miliknya sendiri, dan hanya boleh MENGAJUKAN PTW bila PTW tersebut memuat JSA yang lengkap
 *    dan disusun olehnya sendiri. Di modul lain foreman hanya melihat (kecuali lapor near miss, terbuka bagi semua peran).
 * 3. Penanda tangan tiap tahap PTW ditentukan dari data karyawannya (lihat ptw_signer_problem):
 *    Pengaju = akun Pemohon sendiri; Supervisor = dari departemen pemohon; HSE = dari departemen HSE & Kualitas;
 *    Penyetuju = berjabatan Project Manager / Manajer Area (Area Manager) / Superintendent / Supervisor Fasilitas / Supervisor Operasional.
 *
 * 4. Hak MENGAJUKAN PTW diberikan admin per karyawan (tanda centang di menu Pengaturan > Akses Pengajuan PTW,
 *    kolom employees.ptw_submit). Tanpa centang, akun tidak dapat membuat / mengajukan PTW, apa pun peran akunnya.
 * 5. JSA: Departemen dan Disusun Oleh selalu diisi otomatis dari karyawan yang tertaut ke akun pembuat (access_jsa_force).
 *
 * Skema dibuat otomatis (users.employee_id, permits.jsa_id, employees.ptw_submit) atau jalankan migrate_foreman.sql
 * dan migrate_ptw_akses.sql.
 */

/** Modul yang boleh diisi foreman, beserta kolom pemilik datanya */
function access_foreman_tables(): array { return ['jsa' => 'prepared_by', 'permits' => 'requester_id']; }

// ---------------------------------------------------------------- skema

function access_ensure_schema(): bool
{
    if (!empty($_SESSION['_access_schema_v2'])) return true;
    try {
        $pdo = db();
        $has = [];
        foreach ($pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
                AND ((TABLE_NAME='users' AND COLUMN_NAME='employee_id') OR (TABLE_NAME='permits' AND COLUMN_NAME='jsa_id')
                  OR (TABLE_NAME='employees' AND COLUMN_NAME='ptw_submit'))")->fetchAll(PDO::FETCH_NUM) as [$t, $c]) $has[$t] = true;
        try {
            if (empty($has['users']))
                $pdo->exec('ALTER TABLE `users` ADD COLUMN `employee_id` INT NULL, ADD UNIQUE KEY `uq_users_employee` (`employee_id`),
                    ADD CONSTRAINT `fk_users_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE SET NULL');
            if (empty($has['permits']))
                $pdo->exec('ALTER TABLE `permits` ADD COLUMN `jsa_id` INT NULL AFTER `location`, ADD KEY `k_permits_jsa` (`jsa_id`),
                    ADD CONSTRAINT `fk_permits_jsa` FOREIGN KEY (`jsa_id`) REFERENCES `jsa`(`id`) ON DELETE SET NULL');
            if (empty($has['employees'])) {
                $pdo->exec('ALTER TABLE `employees` ADD COLUMN `ptw_submit` TINYINT(1) NOT NULL DEFAULT 0');
                // Peralihan dari aturan lama (semua foreman boleh mengajukan PTW): foreman yang sudah ada tetap diberi centang
                $pdo->exec("UPDATE `employees` e JOIN `users` u ON u.employee_id = e.id AND u.deleted_at IS NULL
                    SET e.ptw_submit = 1 WHERE u.role = 'foreman'");
            }
        } catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }   // diproses permintaan lain bersamaan
        $_SESSION['_access_schema_v2'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES access schema: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------- karyawan

function access_employee(int $id): ?array
{
    if ($id <= 0) return null;
    $s = db()->prepare("SELECT e.id, e.nik, e.name, e.position, e.status, e.ptw_submit, e.department_id, d.code AS dept_code, d.name AS dept_name
        FROM employees e LEFT JOIN departments d ON d.id = e.department_id AND d.deleted_at IS NULL
        WHERE e.id = ? AND e.deleted_at IS NULL");
    $s->execute([$id]);
    return $s->fetch() ?: null;
}
function access_employee_active(?array $e): bool { return $e !== null && ($e['status'] ?? '') !== 'Nonaktif'; }

/** Karyawan yang tertaut ke akun yang login (per permintaan di-cache) */
function user_employee(?array $u = null): ?array
{
    static $c = [];
    $u = $u ?? user();
    if (!$u) return null;
    $uid = (int)$u['id'];
    if (!array_key_exists($uid, $c)) {
        $s = db()->prepare('SELECT employee_id FROM users WHERE id = ?'); $s->execute([$uid]);
        $c[$uid] = access_employee((int)$s->fetchColumn());
    }
    return $c[$uid];
}

/** Foreman yang sah: peran foreman + tertaut ke karyawan aktif, departemen mana pun (dicek langsung, bukan dari sesi) */
function is_foreman(?array $u = null): bool
{
    $u = $u ?? user();
    if (!$u || ($u['role'] ?? '') !== 'foreman') return false;
    return access_employee_active(user_employee($u));
}
/** Foreman sedang bekerja pada modul yang dibatasi (hanya data milik sendiri) */
function access_scoped(string $table): bool { return isset(access_foreman_tables()[$table]) && is_foreman(); }

/** Boleh menambah / mengubah data di modul ini (admin, HSE manager, supervisor, atau foreman di JSA & PTW) */
function module_can_write(string $table): bool
{
    if (can_write()) return true;
    if (!access_scoped($table)) return false;
    return $table !== 'permits' || ptw_submit_allowed();   // foreman hanya boleh membuat PTW bila admin mencentangnya
}

/** Boleh mengubah baris ini. Foreman: hanya miliknya sendiri; JSA hanya selama masih Draft (tidak bisa menyetujui sendiri). */
function row_can_edit(string $table, array $row): bool
{
    if (can_write()) return true;
    if (!access_scoped($table)) return false;
    if ($table === 'permits' && !ptw_submit_allowed()) return false;
    $e = user_employee();
    if (!$e || (int)($row[access_foreman_tables()[$table]] ?? 0) !== (int)$e['id']) return false;
    if ($table === 'jsa' && ($row['status'] ?? 'Draft') !== 'Draft') return false;
    return true;
}

// ---------------------------------------------------------------- pengguna ↔ karyawan

/** Nama dari karyawan, untuk validasi password dan pengisian otomatis */
function access_employee_name(int $id): string { $e = access_employee($id); return $e ? (string)$e['name'] : ''; }

/** Galat validasi form Pengguna & Akses: [field => pesan] */
function access_user_errors(array $d, int $id): array
{
    $err = [];
    $eid = (int)($d['employee_id'] ?? 0);
    $e = access_employee($eid);
    if (!$e) return ['employee_id' => 'Pengguna harus berasal dari data Karyawan yang masih ada (menu Master > Karyawan).'];
    if (!access_employee_active($e) && ($d['is_active'] ?? 'Aktif') !== 'Nonaktif')
        $err['employee_id'] = 'Karyawan berstatus Nonaktif tidak dapat memiliki akun aktif.';
    $s = db()->prepare('SELECT id, name, deleted_at FROM users WHERE employee_id = ? AND id <> ? LIMIT 1');
    $s->execute([$eid, $id]);
    if ($o = $s->fetch())
        $err['employee_id'] = 'Karyawan ini sudah memiliki akun (' . $o['name'] . ')' . ($o['deleted_at'] ? '; akun itu terhapus, pulihkan lewat menu Data Terhapus.' : '.');
    if (($d['role'] ?? '') === 'foreman' && empty($e['department_id']))
        $err['role'] = 'Isi dulu departemen karyawan ini (Master > Karyawan). Supervisor PTW ditentukan dari departemen pengaju, jadi foreman wajib punya departemen.';
    return $err;
}
/** Dipanggil hook_before_save('users'): nama akun selalu mengikuti karyawan */
function access_users_before_save(array &$d): void
{
    $e = access_employee((int)($d['employee_id'] ?? 0));
    if ($e) $d['name'] = $e['name']; else unset($d['name']);   // akun lama tanpa tautan: nama tidak diubah
}
/** Setelah karyawan diubah / dihapus: samakan nama akun, nonaktifkan akun bila karyawan Nonaktif / dihapus */
function access_sync_employee(int $employeeId): void
{
    $pdo = db();
    $s = $pdo->prepare('SELECT name, status, deleted_at FROM employees WHERE id = ?'); $s->execute([$employeeId]);
    $e = $s->fetch();
    if (!$e) return;
    $pdo->prepare('UPDATE users SET name = ? WHERE employee_id = ? AND name <> ?')->execute([$e['name'], $employeeId, $e['name']]);
    if ($e['deleted_at'] !== null || $e['status'] === 'Nonaktif') {
        $s = $pdo->prepare("SELECT id, email FROM users WHERE employee_id = ? AND deleted_at IS NULL AND is_active = 'Aktif'"); $s->execute([$employeeId]);
        foreach ($s->fetchAll() as $u) {
            $pdo->prepare("UPDATE users SET is_active = 'Nonaktif' WHERE id = ?")->execute([$u['id']]);
            audit_log('security', 'users', (int)$u['id'], (string)$u['email'], 'Akun dinonaktifkan otomatis: karyawan Nonaktif / dihapus');
        }
    }
}
function access_unlinked_users(): int
{
    try { return (int)db()->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND employee_id IS NULL')->fetchColumn(); }
    catch (Throwable $e) { return 0; }
}

// ---------------------------------------------------------------- hak mengajukan PTW (diatur admin, per karyawan)

const PTW_SUBMIT_DENIED = 'Anda belum diberi akses untuk mengajukan PTW. Minta admin mencentang nama Anda di menu Pengaturan > Akses Pengajuan PTW.';

/** Karyawan yang tertaut ke akun ini aktif dan dicentang admin untuk mengajukan PTW (dicek langsung di database, bukan dari sesi) */
function ptw_submit_allowed(?array $u = null): bool
{
    $e = user_employee($u);
    return access_employee_active($e) && (int)($e['ptw_submit'] ?? 0) === 1;
}

/** Daftar karyawan aktif + akun + status centang, untuk halaman admin. Filter: departemen (id), kata kunci. */
function ptw_access_list(int $deptId = 0, string $q = ''): array
{
    $sql = "SELECT e.id, e.nik, e.name, e.position, e.ptw_submit, e.department_id, d.name AS dept_name,
                   u.id AS user_id, u.email, u.role, u.is_active
            FROM employees e
            LEFT JOIN departments d ON d.id = e.department_id AND d.deleted_at IS NULL
            LEFT JOIN users u ON u.employee_id = e.id AND u.deleted_at IS NULL
            WHERE e.deleted_at IS NULL AND COALESCE(e.status,'') <> 'Nonaktif'";
    $p = [];
    if ($deptId > 0) { $sql .= ' AND e.department_id = ?'; $p[] = $deptId; }
    if ($q !== '') { $sql .= ' AND (e.name LIKE ? OR e.nik LIKE ? OR e.position LIKE ? OR u.email LIKE ?)'; $like = '%' . $q . '%'; array_push($p, $like, $like, $like, $like); }
    $sql .= ' ORDER BY d.name IS NULL, d.name, e.name';
    $s = db()->prepare($sql); $s->execute($p);
    return $s->fetchAll();
}

/**
 * Simpan centang untuk karyawan yang sedang ditampilkan ($shown) - yang tidak ada di $allowed dicabut.
 * Hanya baris yang berubah ditulis dan dicatat di Jejak Audit. Mengembalikan [diberi, dicabut].
 */
function ptw_access_save(array $shown, array $allowed): array
{
    $pdo = db();
    $shown = array_values(array_unique(array_filter(array_map('intval', $shown), fn($i) => $i > 0)));
    $allowed = array_flip(array_map('intval', $allowed));
    $give = $revoke = 0;
    $get = $pdo->prepare("SELECT id, name, nik, ptw_submit FROM employees WHERE id = ? AND deleted_at IS NULL AND COALESCE(status,'') <> 'Nonaktif'");
    $set = $pdo->prepare('UPDATE employees SET ptw_submit = ? WHERE id = ?');
    foreach ($shown as $id) {
        $get->execute([$id]); $r = $get->fetch();
        if (!$r) continue;
        $new = isset($allowed[$id]) ? 1 : 0;
        if ((int)$r['ptw_submit'] === $new) continue;
        $set->execute([$new, $id]);
        audit_log('security', 'employees', $id, trim(($r['nik'] ? $r['nik'] . ' · ' : '') . $r['name']),
            $new ? 'Akses pengajuan PTW DIBERIKAN oleh admin' : 'Akses pengajuan PTW DICABUT oleh admin');
        $new ? $give++ : $revoke++;
    }
    return [$give, $revoke];
}

// ---------------------------------------------------------------- delegasi tanda tangan tahap HSE ke HSE Officer

/** Peran yang selalu boleh menandatangani tahap HSE dan boleh memberi / mencabut delegasi */
const PTW_HSE_SENIOR_ROLES = ['admin', 'hse_manager'];
function ptw_hse_can_manage(?array $u = null): bool { $u = $u ?? user(); return $u !== null && in_array((string)($u['role'] ?? ''), PTW_HSE_SENIOR_ROLES, true); }

/** Kolom employees.ptw_hse_sign / ptw_hse_by / ptw_hse_at (dibuat otomatis, atau jalankan migrate_ptw_hse_sign.sql) */
function ptw_hse_ensure_schema(): bool
{
    if (!empty($_SESSION['_ptw_hse_v1'])) return true;
    try {
        $pdo = db();
        $have = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='employees'
            AND COLUMN_NAME IN ('ptw_hse_sign','ptw_hse_by','ptw_hse_at')")->fetchAll(PDO::FETCH_COLUMN);
        try {
            if (!in_array('ptw_hse_sign', $have, true)) $pdo->exec('ALTER TABLE `employees` ADD COLUMN `ptw_hse_sign` TINYINT(1) NOT NULL DEFAULT 0');
            if (!in_array('ptw_hse_by', $have, true)) $pdo->exec('ALTER TABLE `employees` ADD COLUMN `ptw_hse_by` INT NULL');
            if (!in_array('ptw_hse_at', $have, true)) $pdo->exec('ALTER TABLE `employees` ADD COLUMN `ptw_hse_at` DATETIME NULL');
        } catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }
        $_SESSION['_ptw_hse_v1'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES ptw_hse schema: ' . $e->getMessage());
        return false;
    }
}

/** Jabatan yang boleh diberi delegasi (huruf kecil). Ubah lewat PTW_HSE_DELEGATE_POSITIONS di .env (dipisah koma). */
function ptw_hse_delegate_positions(): array
{
    $env = trim((string)env('PTW_HSE_DELEGATE_POSITIONS', ''));
    if ($env !== '') return array_values(array_filter(array_map('access_norm', explode(',', $env))));
    return ['hse officer', 'officer hse'];
}
/** Jabatan harus sama persis dengan salah satu daftar ("Assistant HSE Officer" TIDAK lolos). Isi kurung / garis miring dicocokkan juga. */
function ptw_is_hse_delegate_position(?string $pos): bool
{
    $pos = access_norm((string)$pos);
    if ($pos === '') return false;
    $list = ptw_hse_delegate_positions();
    if (in_array($pos, $list, true)) return true;
    foreach (preg_split('/[()\/,]+/u', $pos) as $seg) { $seg = access_norm($seg); if ($seg !== '' && in_array($seg, $list, true)) return true; }
    return false;
}
/** Karyawan aktif, dari departemen HSE & Kualitas, berjabatan HSE Officer: boleh DIBERI delegasi */
function ptw_hse_eligible(?array $e): bool
{
    return $e !== null && access_employee_active($e) && access_is_hse_dept($e) && ptw_is_hse_delegate_position($e['position'] ?? '');
}
/** Centang delegasi seorang karyawan (dibaca langsung dari database; false bila kolom belum ada) */
function ptw_hse_flag(int $employeeId): bool
{
    static $c = [];
    if (!array_key_exists($employeeId, $c)) {
        try { $s = db()->prepare('SELECT ptw_hse_sign FROM employees WHERE id = ?'); $s->execute([$employeeId]); $c[$employeeId] = (int)$s->fetchColumn() === 1; }
        catch (Throwable $e) { $c[$employeeId] = false; }
    }
    return $c[$employeeId];
}
/** Karyawan ini berhak menandatangani tahap HSE lewat delegasi: dicentang DAN masih memenuhi syarat (jabatan / departemen / status berubah = delegasi gugur otomatis) */
function ptw_hse_delegate_ok(?array $e): bool { return $e !== null && ptw_hse_eligible($e) && ptw_hse_flag((int)$e['id']); }
function ptw_hse_delegated(?array $u = null): bool { return ptw_hse_delegate_ok(user_employee($u)); }
/** Siapa yang memberi delegasi: [nama, waktu] atau null */
function ptw_hse_grant_info(int $employeeId): ?array
{
    try {
        $s = db()->prepare('SELECT g.name, e.ptw_hse_at FROM employees e LEFT JOIN users g ON g.id = e.ptw_hse_by WHERE e.id = ?'); $s->execute([$employeeId]);
        $r = $s->fetch();
        return $r && $r['name'] ? [(string)$r['name'], (string)$r['ptw_hse_at']] : null;
    } catch (Throwable $e) { return null; }
}

const PTW_HSE_SELECT = "SELECT e.id, e.nik, e.name, e.position, e.status, e.ptw_hse_sign, e.ptw_hse_by, e.ptw_hse_at, e.department_id, d.code AS dept_code, d.name AS dept_name,
        u.id AS user_id, u.email, u.role, u.is_active, g.name AS granter
    FROM employees e
    LEFT JOIN departments d ON d.id = e.department_id AND d.deleted_at IS NULL
    LEFT JOIN users u ON u.employee_id = e.id AND u.deleted_at IS NULL
    LEFT JOIN users g ON g.id = e.ptw_hse_by
    WHERE e.deleted_at IS NULL AND COALESCE(e.status,'') <> 'Nonaktif'";

/** Karyawan yang tampil di halaman delegasi: HSE Officer yang memenuhi syarat, dan yang masih tercentang walau sudah tidak memenuhi syarat. Tiap baris diberi 'eligible'. */
function ptw_hse_access_list(string $q = ''): array
{
    $sql = PTW_HSE_SELECT; $p = [];
    if ($q !== '') { $sql .= ' AND (e.name LIKE ? OR e.nik LIKE ? OR e.position LIKE ? OR u.email LIKE ?)'; $like = '%' . $q . '%'; array_push($p, $like, $like, $like, $like); }
    $sql .= ' ORDER BY e.name';
    $s = db()->prepare($sql); $s->execute($p);
    $out = [];
    foreach ($s->fetchAll() as $r) {
        $r['eligible'] = ptw_hse_eligible($r);
        if ($r['eligible'] || (int)$r['ptw_hse_sign'] === 1) $out[] = $r;
    }
    return $out;
}

/**
 * Simpan centang untuk karyawan yang sedang ditampilkan ($shown); yang tidak ada di $allowed dicabut. Memberi delegasi hanya sah untuk
 * HSE Officer yang memenuhi syarat (dicek ulang di server). Hanya admin / HSE Manager. Mengembalikan [diberi, dicabut, ditolak].
 */
function ptw_hse_access_save(array $shown, array $allowed): array
{
    if (!ptw_hse_can_manage()) return [0, 0, 0];
    $pdo = db(); $me = audit_actor();
    $shown = array_values(array_unique(array_filter(array_map('intval', $shown), fn($i) => $i > 0)));
    $allowed = array_flip(array_map('intval', $allowed));
    $give = $revoke = $deny = 0;
    $get = $pdo->prepare(PTW_HSE_SELECT . ' AND e.id = ?');
    $set = $pdo->prepare('UPDATE employees SET ptw_hse_sign = ?, ptw_hse_by = ?, ptw_hse_at = ? WHERE id = ?');
    foreach ($shown as $id) {
        $get->execute([$id]); $r = $get->fetch();
        if (!$r) continue;
        $new = isset($allowed[$id]) ? 1 : 0;
        if ((int)$r['ptw_hse_sign'] === $new) continue;
        if ($new === 1 && !ptw_hse_eligible($r)) { $deny++; continue; }
        $set->execute([$new, $new ? (int)$me['id'] : null, $new ? date('Y-m-d H:i:s') : null, $id]);
        audit_log('security', 'employees', $id, trim(($r['nik'] ? $r['nik'] . ' · ' : '') . $r['name']),
            $new ? 'Akses tanda tangan PTW tahap HSE DIBERIKAN kepada HSE Officer oleh ' . $me['role'] : 'Akses tanda tangan PTW tahap HSE DICABUT oleh ' . $me['role']);
        $new ? $give++ : $revoke++;
    }
    return [$give, $revoke, $deny];
}

// ---------------------------------------------------------------- JSA sebagai syarat PTW

/** JSA wajib pada semua peran pengaju (bawaan 0: hanya foreman) */
function ptw_jsa_all_roles(): bool { return (string)env('PTW_JSA_ALL_ROLES', '0') === '1'; }
/** JSA harus berstatus Disetujui (bawaan 0: Draft / Disetujui diterima, Kedaluwarsa ditolak) */
function ptw_jsa_must_be_approved(): bool { return (string)env('PTW_JSA_MUST_BE_APPROVED', '0') === '1'; }

/**
 * Alasan PTW belum memenuhi syarat JSA, atau null bila memenuhi.
 * $foremanId: bila diisi, JSA wajib disusun oleh karyawan tersebut.
 */
function ptw_jsa_problem(array $permit, ?int $foremanId = null): ?string
{
    $jid = (int)($permit['jsa_id'] ?? 0);
    if ($jid <= 0) return 'PTW wajib dilengkapi Job Safety Analysis (JSA). Buat JSA di menu Manajemen Risiko > JSA, lalu pilih pada kolom JSA di PTW.';
    $s = db()->prepare('SELECT * FROM jsa WHERE id = ? AND deleted_at IS NULL'); $s->execute([$jid]);
    $j = $s->fetch();
    if (!$j) return 'JSA yang dipilih tidak ditemukan atau sudah dihapus.';
    if ($foremanId !== null && (int)$j['prepared_by'] !== $foremanId)
        return 'JSA ' . $j['code'] . ' bukan disusun oleh Anda. Foreman wajib membuat JSA sendiri untuk PTW yang diajukannya.';
    foreach (['job_title' => 'Nama Pekerjaan', 'steps' => 'Langkah Kerja', 'hazards' => 'Bahaya per Langkah', 'controls' => 'Tindakan Pengendalian'] as $c => $l)
        if (trim((string)($j[$c] ?? '')) === '') return 'JSA ' . $j['code'] . ' belum lengkap: kolom ' . $l . ' masih kosong.';
    if (($j['status'] ?? '') === 'Kedaluwarsa') return 'JSA ' . $j['code'] . ' berstatus Kedaluwarsa. Buat JSA baru atau minta HSE memperbaruinya.';
    if (ptw_jsa_must_be_approved() && ($j['status'] ?? '') !== 'Disetujui') return 'JSA ' . $j['code'] . ' belum berstatus Disetujui (kebijakan perusahaan: JSA harus disetujui sebelum PTW diajukan).';
    return null;
}
/** Syarat foreman untuk mengajukan PTW: foreman sah, PTW miliknya, JSA lengkap miliknya */
function ptw_foreman_submit_problem(?array $permit, ?array $u = null): ?string
{
    $u = $u ?? user();
    if (!is_foreman($u)) return 'Akun foreman harus tertaut ke data karyawan yang masih aktif. Hubungi admin untuk memeriksa data karyawan Anda.';
    $e = user_employee($u);
    if ($w = ptw_signer_problem(1, $permit ?? [], $u)) return $w;   // Pemohon harus dirinya sendiri + departemen terisi
    return ptw_jsa_problem($permit, (int)$e['id']);
}

// ---------------------------------------------------------------- penanda tangan tiap tahap PTW (berdasarkan data karyawan)

function access_norm(string $s): string { return trim((string)preg_replace('/\s+/u', ' ', mb_strtolower($s))); }

/** Departemen HSE & Kualitas: kode HSE, atau nama yang memuat "hse" dan "kualitas" */
function access_is_hse_dept(?array $e): bool
{
    if (!$e) return false;
    $n = access_norm((string)($e['dept_name'] ?? ''));
    return strcasecmp((string)($e['dept_code'] ?? ''), 'HSE') === 0 || (strpos($n, 'hse') !== false && strpos($n, 'kualitas') !== false);
}

/** Jabatan yang boleh menjadi Penyetuju PTW (huruf kecil). Ubah lewat PTW_APPROVER_POSITIONS di .env (dipisah koma). */
function ptw_approver_positions(): array
{
    $env = trim((string)env('PTW_APPROVER_POSITIONS', ''));
    if ($env !== '') return array_values(array_filter(array_map('access_norm', explode(',', $env))));
    return ['project manager', 'manajer proyek', 'area manager', 'manajer area', 'superintendent', 'supervisor fasilitas', 'supervisor operasional'];
}
/** Jabatan harus sama persis dengan salah satu daftar (mis. "Assistant Project Manager" TIDAK lolos). Isi kurung / garis miring dicocokkan juga: "Manajer Area (Area Manager)". */
function ptw_is_approver_position(?string $pos): bool
{
    $pos = access_norm((string)$pos);
    if ($pos === '') return false;
    $list = ptw_approver_positions();
    if (in_array($pos, $list, true)) return true;
    foreach (preg_split('/[()\/,]+/u', $pos) as $seg) { $seg = access_norm($seg); if ($seg !== '' && in_array($seg, $list, true)) return true; }
    return false;
}
const PTW_APPROVER_TEXT = 'Project Manager, Manajer Area (Area Manager), Superintendent, Supervisor Fasilitas, atau Supervisor Operasional';
/** id karyawan aktif yang jabatannya boleh menjadi Penyetuju PTW */
function ptw_approver_employee_ids(): array
{
    $ids = [];
    foreach (db()->query("SELECT id, position FROM employees WHERE deleted_at IS NULL AND COALESCE(status,'') <> 'Nonaktif'")->fetchAll() as $r)
        if (ptw_is_approver_position($r['position'])) $ids[] = (int)$r['id'];
    return $ids;
}
/** Validasi kolom Penyetuju saat PTW disimpan (hanya bila diisi / diubah, agar PTW lama tetap bisa diedit) */
function ptw_approver_problem(array $d, ?array $before = null): ?string
{
    $aid = (int)($d['approver_id'] ?? 0);
    if ($aid <= 0 || ($before !== null && (int)($before['approver_id'] ?? 0) === $aid)) return null;
    $e = access_employee($aid);
    if (!$e || !access_employee_active($e)) return 'Penyetuju tidak ditemukan atau berstatus Nonaktif.';
    if (!ptw_is_approver_position($e['position']))
        return 'Penyetuju harus berjabatan ' . PTW_APPROVER_TEXT . ' (jabatan ' . $e['name'] . ': ' . ($e['position'] ?: 'belum diisi') . ').';
    return null;
}

/**
 * Alasan pengguna ini tidak berhak menandatangani tahap $step pada PTW $permit menurut data karyawannya, atau null bila berhak.
 *   1 Pengaju    : akun karyawan yang tercatat sebagai Pemohon (diri sendiri), departemen terisi
 *   2 Supervisor : karyawan dari departemen yang sama dengan Pemohon
 *   3 HSE        : karyawan dari departemen HSE & Kualitas
 *   4 Penyetuju  : karyawan berjabatan seperti ptw_approver_positions(); bila PTW menetapkan Penyetuju, harus orang itu
 * Dipakai bersama pembatasan hak akses (peran) di approval_can().
 */
function ptw_signer_problem(int $step, array $permit, array $u): ?string
{
    $e = user_employee($u);
    if (!$e) return 'Akun Anda belum tertaut ke data karyawan, sehingga tidak dapat menandatangani PTW. Minta admin menautkannya di menu Pengguna & Akses.';
    if (!access_employee_active($e)) return 'Data karyawan Anda berstatus Nonaktif.';
    $dept = fn(array $x): string => $x['dept_name'] ?: 'belum diisi';
    switch ($step) {
        case 1:
            if ((int)($e['ptw_submit'] ?? 0) !== 1) return PTW_SUBMIT_DENIED;
            if ((int)($permit['requester_id'] ?? 0) !== (int)$e['id']) return 'PTW hanya dapat diajukan oleh pemohonnya sendiri: Pemohon harus Anda (pengaju = akun pengguna yang bersangkutan).';
            if (empty($e['department_id'])) return 'Departemen Anda belum diisi di data Karyawan (Master > Karyawan). Supervisor PTW ditentukan dari departemen pengaju.';
            return ptw_standby_problem($permit);   // Ruang Terbatas: Standby Man wajib
        case 2:
            $req = access_employee((int)($permit['requester_id'] ?? 0));
            if (!$req || empty($req['department_id'])) return 'Departemen pemohon belum diisi, sehingga supervisor tidak dapat ditentukan.';
            if ((int)$e['department_id'] !== (int)$req['department_id'])
                return 'Tahap Supervisor harus ditandatangani supervisor dari departemen pemohon (' . $dept($req) . '). Departemen Anda: ' . $dept($e) . '.';
            return null;
        case 3:
            if (!ptw_hse_can_manage($u) && !ptw_hse_delegate_ok($e))
                return 'Tahap HSE hanya untuk HSE Manager / admin, atau HSE Officer yang diberi delegasi tanda tangan oleh admin / HSE Manager (Pengaturan > Akses TTD PTW HSE Officer).';
            if (!access_is_hse_dept($e)) return 'Tahap HSE harus ditandatangani pengguna dari departemen HSE & Kualitas. Departemen Anda: ' . $dept($e) . '.';
            return ptw_gas_problem($permit, $u);   // Ruang Terbatas: wajib ada Gas Testing Result Aman buatan HSE ini
        case 4:
            if (!ptw_is_approver_position($e['position']))
                return 'Tahap Penyetuju hanya untuk jabatan ' . PTW_APPROVER_TEXT . '. Jabatan Anda: ' . ($e['position'] ?: 'belum diisi') . '.';
            $aid = (int)($permit['approver_id'] ?? 0);
            if ($aid > 0 && $aid !== (int)$e['id']) {
                $a = access_employee($aid);
                return 'Penyetuju yang ditetapkan pada PTW ini adalah ' . ($a ? $a['name'] : 'karyawan lain') . '. Ubah kolom Penyetuju bila perlu digantikan.';
            }
            return null;
    }
    return null;
}

/** JSA lengkap + penyusunnya untuk ditampilkan di detail PTW */
function ptw_jsa_detail(array $permit): ?array
{
    if (empty($permit['jsa_id'])) return null;
    $s = db()->prepare('SELECT j.*, e.name AS prep_name FROM jsa j LEFT JOIN employees e ON e.id = j.prepared_by WHERE j.id = ? AND j.deleted_at IS NULL');
    $s->execute([(int)$permit['jsa_id']]);
    return $s->fetch() ?: null;
}

/** Kode PTW yang sedang diproses / disetujui dan memakai JSA ini (JSA terkunci), atau null */
function jsa_locked_by(int $jsaId): ?string
{
    if (!approval_enabled()) return null;
    $s = db()->prepare('SELECT * FROM permits WHERE jsa_id = ? AND deleted_at IS NULL'); $s->execute([$jsaId]);
    foreach ($s->fetchAll() as $p) {
        if (($p['status'] ?? '') === 'Selesai') continue;
        $st = approval_state_for('permit', (int)$p['id'], $p, false);
        if (in_array($st['status'], ['pending', 'approved'], true)) return (string)$p['code'];
    }
    return null;
}
/** Kode PTW mana pun (belum dihapus) yang memakai JSA ini, atau null */
function jsa_used_by(int $jsaId): ?string
{
    $s = db()->prepare('SELECT code FROM permits WHERE jsa_id = ? AND deleted_at IS NULL LIMIT 1'); $s->execute([$jsaId]);
    $c = $s->fetchColumn();
    return $c === false ? null : (string)$c;
}
/** Isi JSA tidak boleh berubah selama PTW yang memakainya diproses / disetujui */
function jsa_edit_block(int $id, ?array $before, array $after): ?string
{
    if (!$id || !$before) return null;
    $chg = [];
    foreach (['job_title' => 'Nama Pekerjaan', 'steps' => 'Langkah Kerja', 'hazards' => 'Bahaya per Langkah', 'controls' => 'Tindakan Pengendalian'] as $c => $l)
        if (array_key_exists($c, $after) && trim((string)($before[$c] ?? '')) !== trim((string)($after[$c] ?? ''))) $chg[] = $l;
    if (!$chg || !($code = jsa_locked_by($id))) return null;
    return 'JSA ini dipakai PTW ' . $code . ' yang sedang diproses / sudah disetujui, sehingga isinya terkunci (' . implode(', ', $chg)
        . '). Tarik persetujuan PTW tersebut dulu, ubah JSA, lalu ajukan ulang.';
}

// ---------------------------------------------------------------- JSA: Departemen & Disusun Oleh otomatis

/**
 * Kolom JSA bertanda "auto_user" di modules.json (department_id, prepared_by) tidak diisi dari form.
 * JSA baru: diisi dari karyawan yang tertaut ke akun pembuat (departemen + id karyawan sebagai penyusun).
 * JSA lama diubah: nilai tersimpan dipertahankan (admin yang mengubah tidak menjadi penyusun); kolom yang masih kosong diisi dari pengubah.
 * Mengembalikan pesan galat, atau null bila berhasil.
 */
function access_jsa_force(array &$d, ?array $before): ?string
{
    $e = user_employee();
    $prep = (int)($before['prepared_by'] ?? 0); $dept = (int)($before['department_id'] ?? 0);
    if ($prep <= 0 || $dept <= 0) {
        if (!$e) return 'Akun Anda belum tertaut ke data karyawan, sehingga JSA tidak dapat disusun. Minta admin menautkannya di menu Pengguna & Akses.';
        if (!access_employee_active($e)) return 'Data karyawan Anda berstatus Nonaktif.';
        if ($prep <= 0) $prep = (int)$e['id'];
        if ($dept <= 0) {
            if (empty($e['department_id'])) return 'Departemen Anda belum diisi di data Karyawan (Master > Karyawan), sehingga departemen JSA tidak dapat terisi otomatis.';
            $dept = (int)$e['department_id'];
        }
    }
    $d['prepared_by'] = $prep; $d['department_id'] = $dept;
    return null;
}
/** Teks tampilan kolom otomatis JSA pada form: pembuat saat ini (JSA baru) atau nilai tersimpan */
function access_jsa_auto_label(string $field, array $row): string
{
    $eid = $field === 'prepared_by' ? (int)($row['prepared_by'] ?? 0) : 0;
    $did = $field === 'department_id' ? (int)($row['department_id'] ?? 0) : 0;
    $me = null;
    if (empty($row['id'])) $me = user_employee();   // JSA baru: akan diisi dari pengguna ini
    if ($field === 'prepared_by') {
        $x = $eid > 0 ? access_employee($eid) : $me;
        return $x ? trim(($x['nik'] ? $x['nik'] . ' · ' : 'ID ' . $x['id'] . ' · ') . $x['name']) : 'Akun belum tertaut ke karyawan';
    }
    $dn = '';
    if ($did > 0) { $s = db()->prepare('SELECT name FROM departments WHERE id = ?'); $s->execute([$did]); $dn = (string)$s->fetchColumn(); }
    elseif ($me) $dn = (string)($me['dept_name'] ?? '');
    return $dn !== '' ? $dn : 'Departemen belum diisi pada data karyawan';
}

// ---------------------------------------------------------------- penjagaan form (module.php)

/** Foreman: isi paksa kolom pemilik, status JSA = Draft (tidak bisa dipalsukan lewat POST) */
function access_force_post(string $table): void
{
    $e = user_employee(); if (!$e) return;
    $_POST[access_foreman_tables()[$table]] = (string)$e['id'];
    if ($table === 'jsa') $_POST['status'] = 'Draft';
}
/** Filter pilihan dropdown referensi: [sql (alias r), params] atau null */
function access_ref_filter(string $table, string $field): ?array
{
    if ($table === 'users' && $field === 'employee_id')   // hanya karyawan aktif yang belum punya akun (akun yang sedang diubah tetap tampil)
        return ["COALESCE(r.status,'') <> 'Nonaktif' AND NOT EXISTS (SELECT 1 FROM users x WHERE x.employee_id = r.id)", []];
    if ($table === 'permits' && $field === 'approver_id') {   // hanya jabatan penyetuju yang sah
        $ids = ptw_approver_employee_ids();
        return [$ids ? 'r.id IN (' . implode(',', $ids) . ')' : 'r.id = 0', []];
    }
    $e = access_scoped($table) ? user_employee() : null;
    if ($table === 'permits' && $field === 'jsa_id') {
        $sql = "COALESCE(r.status,'') <> 'Kedaluwarsa'"; $p = [];
        if ($e) { $sql .= ' AND r.prepared_by = ?'; $p[] = (int)$e['id']; }
        return [$sql, $p];
    }
    if ($e && $field === access_foreman_tables()[$table]) return ['r.id = ?', [(int)$e['id']]];
    return null;
}
