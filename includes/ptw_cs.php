<?php
/**
 * PTW Ruang Terbatas (Confined Space).
 *
 *  1. Foreman wajib menyediakan Standby Man (permits.standby_man) sebelum PTW diajukan / disimpan.
 *  2. HSE yang menyetujui (tahap HSE) wajib membuat form Gas Testing Result (tabel ptw_gas_tests) yang dilampirkan
 *     pada PTW tersebut. Tahap HSE tidak dapat ditandatangani sebelum ada hasil uji gas BERHASIL (Aman) yang dibuat
 *     oleh penanda tangan itu sendiri.
 *
 * Batas aman bawaan dapat diubah di .env: PTW_GAS_O2_MIN, PTW_GAS_O2_MAX, PTW_GAS_LEL_MAX, PTW_GAS_H2S_MAX, PTW_GAS_CO_MAX.
 * Skema dibuat otomatis, atau jalankan migrate_ptw_cs.sql.
 */

const PTW_CS_TYPE = 'Ruang Terbatas';

function ptw_is_confined(?array $p): bool { return trim((string)($p['work_type'] ?? '')) === PTW_CS_TYPE; }

// ---------------------------------------------------------------- skema

function ptw_cs_ensure_schema(): bool
{
    if (!empty($_SESSION['_ptwcs_schema_v1'])) return true;
    try {
        $pdo = db();
        $hasCol = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='permits' AND COLUMN_NAME='standby_man'")->fetchColumn();
        try {
            if (!$hasCol) $pdo->exec('ALTER TABLE `permits` ADD COLUMN `standby_man` VARCHAR(190) NULL AFTER `approver_id`');
            $pdo->exec("CREATE TABLE IF NOT EXISTS `ptw_gas_tests` (
                id INT AUTO_INCREMENT PRIMARY KEY,
                permit_id INT NOT NULL,
                tested_at DATETIME NOT NULL,
                tester_user_id INT NULL,
                tester_name VARCHAR(190) NULL,
                test_point VARCHAR(190) NULL,
                instrument VARCHAR(190) NULL,
                calibration_date DATE NULL,
                o2 DECIMAL(5,2) NULL,
                lel DECIMAL(5,2) NULL,
                h2s DECIMAL(7,2) NULL,
                co DECIMAL(7,2) NULL,
                result VARCHAR(20) NOT NULL DEFAULT 'Tidak Aman',
                notes TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY k_gas_permit (permit_id),
                CONSTRAINT fk_gas_permit FOREIGN KEY (permit_id) REFERENCES permits(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }
        return $_SESSION['_ptwcs_schema_v1'] = true;
    } catch (Throwable $e) {
        error_log('QHSES ptw confined space schema: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------- batas & penilaian

function ptw_gas_limits(): array
{
    $f = fn(string $k, float $d): float => is_numeric(env($k, '')) ? (float)env($k, '') : $d;
    return ['o2_min' => $f('PTW_GAS_O2_MIN', 19.5), 'o2_max' => $f('PTW_GAS_O2_MAX', 23.5), 'lel_max' => $f('PTW_GAS_LEL_MAX', 10),
            'h2s_max' => $f('PTW_GAS_H2S_MAX', 10), 'co_max' => $f('PTW_GAS_CO_MAX', 25)];
}

/** Hasil ditentukan server dari bacaan: Aman hanya bila keempat gas terisi dan semuanya dalam batas. [hasil, daftar alasan] */
function ptw_gas_verdict(?float $o2, ?float $lel, ?float $h2s, ?float $co): array
{
    $L = ptw_gas_limits(); $why = [];
    if ($o2 === null || $lel === null || $h2s === null || $co === null) $why[] = 'bacaan O2, LEL, H2S, dan CO harus terisi semua';
    if ($o2 !== null && ($o2 < $L['o2_min'] || $o2 > $L['o2_max'])) $why[] = 'O2 ' . $o2 . '% di luar ' . $L['o2_min'] . '-' . $L['o2_max'] . '%';
    if ($lel !== null && $lel > $L['lel_max']) $why[] = 'LEL ' . $lel . '% melebihi ' . $L['lel_max'] . '%';
    if ($h2s !== null && $h2s > $L['h2s_max']) $why[] = 'H2S ' . $h2s . ' ppm melebihi ' . $L['h2s_max'] . ' ppm';
    if ($co !== null && $co > $L['co_max']) $why[] = 'CO ' . $co . ' ppm melebihi ' . $L['co_max'] . ' ppm';
    return [$why ? 'Tidak Aman' : 'Aman', $why];
}

// ---------------------------------------------------------------- data

function ptw_gas_list(int $permitId): array
{
    if ($permitId <= 0 || !ptw_cs_ensure_schema()) return [];
    $s = db()->prepare('SELECT * FROM ptw_gas_tests WHERE permit_id = ? ORDER BY tested_at, id'); $s->execute([$permitId]);
    return $s->fetchAll();
}

// ---------------------------------------------------------------- aturan

const PTW_STANDBY_MSG = 'PTW Ruang Terbatas wajib mencantumkan Standby Man. Foreman harus menyediakan dan mengisi nama Standby Man sebelum PTW diajukan.';

/** Standby Man wajib terisi pada PTW Ruang Terbatas */
function ptw_standby_problem(?array $permit): ?string
{
    if (!ptw_is_confined($permit)) return null;
    return trim((string)($permit['standby_man'] ?? '')) === '' ? PTW_STANDBY_MSG : null;
}

/** Tahap HSE: harus ada Gas Testing Result Aman yang dibuat oleh penanda tangan HSE ini pada PTW ini */
function ptw_gas_problem(?array $permit, ?array $u = null): ?string
{
    if (!ptw_is_confined($permit)) return null;
    $u = $u ?? user();
    $rows = ptw_gas_list((int)($permit['id'] ?? 0));
    $mine = array_values(array_filter($rows, fn($r) => (int)$r['tester_user_id'] === (int)($u['id'] ?? 0)));
    if (!$mine) return 'PTW Ruang Terbatas wajib dilampiri form Gas Testing Result yang dibuat oleh HSE yang menyetujui. Buat dulu di halaman detail PTW (bagian Gas Testing Result), lalu tandatangani tahap HSE.';
    $last = end($mine);
    if (($last['result'] ?? '') !== 'Aman') return 'Gas Testing Result terakhir Anda berhasil "Tidak Aman". Ruang tidak boleh dimasuki dan tahap HSE tidak dapat ditandatangani sampai ada uji ulang yang Aman.';
    return null;
}

/** Hak membuat Gas Testing Result: pengguna dari departemen HSE & Kualitas, PTW Ruang Terbatas yang belum selesai / ditolak */
function ptw_gas_create_problem(array $permit, ?array $u = null): ?string
{
    $u = $u ?? user();
    if (!ptw_is_confined($permit)) return 'Gas Testing Result hanya untuk PTW Ruang Terbatas.';
    if (in_array($permit['status'] ?? '', ['Selesai', 'Ditolak'], true)) return 'PTW ini sudah ' . strtolower((string)$permit['status']) . '; hasil uji gas tidak dapat ditambahkan.';
    $e = user_employee($u);
    if (!$e || !access_employee_active($e)) return 'Akun Anda belum tertaut ke data karyawan aktif.';
    if (!access_is_hse_dept($e)) return 'Gas Testing Result hanya dapat dibuat oleh HSE (departemen HSE & Kualitas).';
    if (!in_array($u['role'] ?? '', approval_step(3)['roles'], true)) return 'Peran akun Anda tidak boleh menandatangani tahap HSE.';
    return null;
}

/** Simpan satu hasil uji gas. Mengembalikan [id|null, galat|null] */
function ptw_gas_save(array $permit, array $in): array
{
    if (!ptw_cs_ensure_schema()) return [null, 'Tabel Gas Testing Result belum ada. Jalankan migrate_ptw_cs.sql di phpMyAdmin.'];
    if ($w = ptw_gas_create_problem($permit)) return [null, $w];
    $num = function ($v): ?float { $v = trim(str_replace(',', '.', (string)$v)); return $v === '' || !is_numeric($v) ? null : (float)$v; };
    $at = trim((string)($in['tested_at'] ?? ''));
    $ts = $at !== '' ? strtotime(str_replace('T', ' ', $at)) : false;
    if (!$ts) return [null, 'Waktu pengujian wajib diisi.'];
    if ($ts > time() + 300) return [null, 'Waktu pengujian tidak boleh di masa depan.'];
    $point = trim((string)($in['test_point'] ?? '')); $instr = trim((string)($in['instrument'] ?? ''));
    if ($point === '') return [null, 'Titik pengujian wajib diisi (mis. pintu masuk, tengah, dasar tangki).'];
    if ($instr === '') return [null, 'Alat gas detector (merek / nomor seri) wajib diisi.'];
    $cal = trim((string)($in['calibration_date'] ?? ''));
    if ($cal === '' || !strtotime($cal)) return [null, 'Tanggal kalibrasi alat wajib diisi.'];
    if (strtotime($cal) < strtotime('-1 year', $ts)) return [null, 'Kalibrasi alat lebih dari 1 tahun sebelum pengujian; gunakan alat yang masih terkalibrasi.'];
    $v = [];
    foreach (['o2', 'lel', 'h2s', 'co'] as $k) {
        $v[$k] = $num($in[$k] ?? '');
        if ($v[$k] !== null && ($v[$k] < 0 || $v[$k] > 100000)) return [null, 'Bacaan ' . strtoupper($k) . ' tidak masuk akal.'];
    }
    [$result, $why] = ptw_gas_verdict($v['o2'], $v['lel'], $v['h2s'], $v['co']);
    $u = user(); $e = user_employee($u);
    $pdo = db();
    $pdo->prepare('INSERT INTO ptw_gas_tests (permit_id, tested_at, tester_user_id, tester_name, test_point, instrument, calibration_date, o2, lel, h2s, co, result, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([(int)$permit['id'], date('Y-m-d H:i:s', $ts), (int)$u['id'], (string)($e['name'] ?? $u['name'] ?? ''), mb_substr($point, 0, 190), mb_substr($instr, 0, 190),
            date('Y-m-d', strtotime($cal)), $v['o2'], $v['lel'], $v['h2s'], $v['co'], $result, trim((string)($in['notes'] ?? '')) ?: null]);
    $id = (int)$pdo->lastInsertId();
    audit_log('create', 'ptw_gas_tests', $id, (string)$permit['code'], 'Gas Testing Result ' . $result . ' pada ' . $permit['code'] . ' (' . $point . ')');
    return [$id, null, $result, $why];
}
