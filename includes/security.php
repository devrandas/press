<?php
/**
 * Keamanan akun: kebijakan password, penguncian login, reset password, 2FA (TOTP).
 * Skema tambahan dibuat otomatis (atau jalankan migrate_security.sql bila user DB tanpa hak ALTER/CREATE).
 */

const SEC_MAX_FAILS = 5;        // gagal login per akun sebelum dikunci
const SEC_LOCK_SECONDS = 900;   // lama kunci (15 menit) & jendela hitung kegagalan
const SEC_IP_MAX_FAILS = 25;    // gagal per alamat IP sebelum diblokir sementara
const SEC_DEFAULT_PW = 'Qhses@123';

function sec_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45); }
function sec_now(): string { return date('Y-m-d H:i:s'); }

// ---------------------------------------------------------------- skema
function sec_ensure_schema(): bool
{
    if (!empty($_SESSION['_sec_schema'])) return true;
    try {
        $pdo = db();
        $cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users'")->fetchAll(PDO::FETCH_COLUMN);
        $need = [
            'must_change_password' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'password_changed_at'  => 'DATETIME NULL',
            'last_login_at'        => 'DATETIME NULL',
            'last_login_ip'        => 'VARCHAR(45) NULL',
            'totp_secret'          => 'VARCHAR(255) NULL',
            'totp_enabled'         => 'TINYINT(1) NOT NULL DEFAULT 0',
            'totp_last_step'       => 'BIGINT NULL',
            'recovery_codes'       => 'TEXT NULL',
        ];
        $added = false;
        foreach ($need as $c => $def) if (!in_array($c, $cols, true)) { $pdo->exec("ALTER TABLE `users` ADD COLUMN `$c` $def"); $added = true; }
        if ($added) $pdo->prepare('UPDATE `users` SET must_change_password=1 WHERE password=?')->execute(['$2b$12$1FFgG0ZFa4IxRb/Go/8qg.rM9o8p3bHRB2CN4PPJ13Ej7ZVCtyfEC']);
        $pdo->exec("CREATE TABLE IF NOT EXISTS `login_attempts` (
            id BIGINT AUTO_INCREMENT PRIMARY KEY, scope VARCHAR(10) NOT NULL, ident VARCHAR(190) NOT NULL, ip VARCHAR(45) NOT NULL,
            created_at DATETIME NOT NULL, locked_until DATETIME NULL,
            KEY k_ident (scope, ident, created_at), KEY k_lock (scope, ident, locked_until)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS `password_resets` (
            id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, token_hash CHAR(64) NOT NULL, expires_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL, created_ip VARCHAR(45) NULL, UNIQUE KEY uq_token (token_hash), KEY k_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $_SESSION['_sec_schema'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES security schema: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------- kebijakan password
function sec_password_issues(string $pw, string $email = '', string $name = ''): array
{
    $e = [];
    if (mb_strlen($pw) < 10) $e[] = 'minimal 10 karakter';
    if (!preg_match('/\p{Ll}/u', $pw)) $e[] = 'mengandung huruf kecil';
    if (!preg_match('/\p{Lu}/u', $pw)) $e[] = 'mengandung huruf besar';
    if (!preg_match('/\d/', $pw)) $e[] = 'mengandung angka';
    $low = mb_strtolower($pw);
    $local = mb_strtolower(strstr($email, '@', true) ?: $email);
    if (mb_strlen($local) >= 4 && strpos($low, $local) !== false) $e[] = 'tidak memuat nama akun (email)';
    if ($low === mb_strtolower(SEC_DEFAULT_PW) || preg_match('/^(password|qwerty|12345|admin|letmein|qhses)/i', $pw)) $e[] = 'tidak memakai kata umum / password bawaan';
    return $e;
}
function sec_password_rule_text(): string { return 'Minimal 10 karakter, mengandung huruf besar, huruf kecil, dan angka; tidak boleh memuat nama akun atau kata umum.'; }

// ---------------------------------------------------------------- penguncian (throttle)
function sec_ident(string $s): string { return mb_substr(mb_strtolower(trim($s)), 0, 190); }

/** Sisa detik penguncian untuk (scope, ident); 0 = tidak terkunci */
function sec_lock_remaining(string $scope, string $ident): int
{
    try {
        $s = db()->prepare('SELECT MAX(locked_until) FROM login_attempts WHERE scope=? AND ident=? AND locked_until>?');
        $s->execute([$scope, sec_ident($ident), sec_now()]);
        $t = $s->fetchColumn();
        return $t ? max(0, strtotime($t) - time()) : 0;
    } catch (Throwable $e) { return 0; }
}

/** Catat satu kegagalan; kunci bila sudah mencapai batas dalam jendela waktu */
function sec_fail(string $scope, string $ident, int $max = SEC_MAX_FAILS): void
{
    try {
        $pdo = db(); $ident = sec_ident($ident); $now = sec_now();
        $pdo->prepare('INSERT INTO login_attempts (scope, ident, ip, created_at) VALUES (?,?,?,?)')->execute([$scope, $ident, sec_ip(), $now]);
        $id = (int)$pdo->lastInsertId();
        $c = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE scope=? AND ident=? AND created_at>?');
        $c->execute([$scope, $ident, date('Y-m-d H:i:s', time() - SEC_LOCK_SECONDS)]);
        if ((int)$c->fetchColumn() >= $max)
            $pdo->prepare('UPDATE login_attempts SET locked_until=? WHERE id=?')->execute([date('Y-m-d H:i:s', time() + SEC_LOCK_SECONDS), $id]);
        if (random_int(1, 50) === 1) $pdo->prepare('DELETE FROM login_attempts WHERE created_at<?')->execute([date('Y-m-d H:i:s', time() - 7 * 86400)]);
    } catch (Throwable $e) { error_log('QHSES sec_fail: ' . $e->getMessage()); }
}
function sec_clear(string $scope, string $ident): void
{
    try { db()->prepare('DELETE FROM login_attempts WHERE scope=? AND ident=?')->execute([$scope, sec_ident($ident)]); } catch (Throwable $e) {}
}
function sec_wait_text(int $sec): string { return 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . max(1, (int)ceil($sec / 60)) . ' menit.'; }

// ---------------------------------------------------------------- enkripsi rahasia 2FA
function sec_2fa_available(): bool
{
    return (string)env('APP_KEY', '') !== '' && function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true);
}
function sec_key(): string { return hash('sha256', (string)env('APP_KEY', ''), true); }
function sec_encrypt(string $plain): string
{
    $iv = random_bytes(12); $tag = '';
    $c = openssl_encrypt($plain, 'aes-256-gcm', sec_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($c === false) throw new RuntimeException('Enkripsi gagal');
    return 'v1:' . base64_encode($iv . $tag . $c);
}
function sec_decrypt(?string $s): ?string
{
    if (!$s || strpos($s, 'v1:') !== 0) return null;
    $raw = base64_decode(substr($s, 3), true);
    if ($raw === false || strlen($raw) < 29) return null;
    $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', sec_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $p === false ? null : $p;
}

// ---------------------------------------------------------------- TOTP (RFC 6238)
const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
function totp_b32_encode(string $bin): string
{
    $bits = ''; foreach (str_split($bin) as $ch) $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
    $out = ''; foreach (str_split($bits, 5) as $chunk) $out .= B32[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}
function totp_b32_decode(string $s): string
{
    $s = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $s)); $bits = '';
    foreach (str_split($s) as $ch) $bits .= str_pad(decbin(strpos(B32, $ch)), 5, '0', STR_PAD_LEFT);
    $out = ''; foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}
function totp_secret_new(): string { return totp_b32_encode(random_bytes(20)); }
function totp_code(string $secretB32, int $step): string
{
    $h = hash_hmac('sha1', pack('N2', 0, $step), totp_b32_decode($secretB32), true);
    $o = ord($h[19]) & 0x0f;
    $v = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($v % 1000000), 6, '0', STR_PAD_LEFT);
}
/** Verifikasi kode 6 digit (toleransi ±1 langkah 30 dtk). Kode yang sama tidak bisa dipakai dua kali. */
function totp_verify(string $secretB32, string $code, ?int $lastStep, ?int &$usedStep = null): bool
{
    $code = preg_replace('/\s+/', '', $code);
    if (!preg_match('/^\d{6}$/', $code)) return false;
    $now = intdiv(time(), 30);
    for ($d = -1; $d <= 1; $d++) {
        $st = $now + $d;
        if ($lastStep !== null && $st <= $lastStep) continue;
        if (hash_equals(totp_code($secretB32, $st), $code)) { $usedStep = $st; return true; }
    }
    return false;
}
function totp_uri(string $secretB32, string $account): string
{
    $issuer = brand()['name'] ?: 'QHSES';
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . $secretB32
        . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
}

// ---------------------------------------------------------------- kode pemulihan
function sec_recovery_new(): array
{
    $al = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $codes = [];
    for ($i = 0; $i < 10; $i++) { $c = ''; for ($j = 0; $j < 10; $j++) $c .= $al[random_int(0, 31)]; $codes[] = substr($c, 0, 5) . '-' . substr($c, 5); }
    return $codes;
}
function sec_recovery_hash(string $code): string { return hash_hmac('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code)), sec_key()); }
function sec_recovery_save(int $uid, array $codes): void
{
    db()->prepare('UPDATE users SET recovery_codes=? WHERE id=?')->execute([json_encode(array_map('sec_recovery_hash', $codes)), $uid]);
}
function sec_recovery_count(?string $json): int { $a = json_decode((string)$json, true); return is_array($a) ? count($a) : 0; }
/** Pakai satu kode pemulihan (sekali pakai). */
function sec_recovery_use(array $u, string $code): bool
{
    $list = json_decode((string)($u['recovery_codes'] ?? ''), true);
    if (!is_array($list) || !$list) return false;
    $h = sec_recovery_hash($code); $hit = null;
    foreach ($list as $i => $x) if (hash_equals((string)$x, $h)) { $hit = $i; break; }
    if ($hit === null) return false;
    unset($list[$hit]);
    db()->prepare('UPDATE users SET recovery_codes=? WHERE id=?')->execute([json_encode(array_values($list)), $u['id']]);
    return true;
}

// ---------------------------------------------------------------- alur login
function sec_complete_login(array $u, string $via = ''): void
{
    session_regenerate_id(true);
    unset($_SESSION['pending2fa']);
    $_SESSION['user'] = ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'],
                         'pv' => (string)($u['password_changed_at'] ?? '')];
    $_SESSION['last_activity'] = time();
    db()->prepare('UPDATE users SET last_login_at=?, last_login_ip=? WHERE id=?')->execute([sec_now(), sec_ip(), $u['id']]);
    audit_log('login', 'auth', (int)$u['id'], (string)$u['email'], 'Login berhasil' . ($via !== '' ? ' (' . mb_substr($via, 0, 40) . ')' : ''));
}

function sec_logout_and_go(string $msg = ''): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: login.php' . ($msg !== '' ? '?msg=' . urlencode($msg) : '')); exit;
}

/** Dipanggil require_login(): segarkan data pengguna dari DB, terapkan batas diam & kewajiban ganti password / 2FA */
function sec_enforce(bool $gate = true): void
{
    $u = $_SESSION['user'];
    $idle = max(5, (int)env('SESSION_IDLE_MINUTES', 120)) * 60;
    if (time() - (int)($_SESSION['last_activity'] ?? time()) > $idle) sec_logout_and_go('idle');
    $_SESSION['last_activity'] = time();
    if (!sec_ensure_schema()) return;            // skema belum siap: jangan memblokir aplikasi
    if (!access_ensure_schema()) {               // kolom users.employee_id / permits.jsa_id (migrate_foreman.sql)
        if (!$gate) return;
        http_response_code(500);
        exit('<h3>Pembaruan database diperlukan</h3><p>Pengguna berbasis karyawan dan syarat JSA pada PTW membutuhkan kolom <code>users.employee_id</code>, <code>permits.jsa_id</code>, dan <code>employees.ptw_submit</code>. '
            . 'Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak ALTER). Jalankan <code>migrate_foreman.sql</code> dan <code>migrate_ptw_akses.sql</code> di phpMyAdmin (lewati baris yang menampilkan Duplicate column), lalu muat ulang halaman ini.</p>');
    }
    $s = db()->prepare('SELECT u.id, u.name, u.email, u.role, u.is_active, u.must_change_password, u.password_changed_at, u.totp_enabled, u.employee_id,
            e.status AS emp_status, e.deleted_at AS emp_deleted
        FROM users u LEFT JOIN employees e ON e.id = u.employee_id WHERE u.id=?');
    $s->execute([$u['id']]);
    $r = $s->fetch();
    if (!$r || $r['is_active'] !== 'Aktif') sec_logout_and_go('inactive');
    if ($r['employee_id'] !== null && ($r['emp_deleted'] !== null || $r['emp_status'] === 'Nonaktif')) sec_logout_and_go('inactive');   // karyawan nonaktif / dihapus
    if ((string)($r['password_changed_at'] ?? '') !== (string)($u['pv'] ?? '')) sec_logout_and_go('pwchanged');
    $_SESSION['user']['name'] = $r['name']; $_SESSION['user']['email'] = $r['email']; $_SESSION['user']['role'] = $r['role'];
    $_SESSION['user']['employee_id'] = $r['employee_id'] !== null ? (int)$r['employee_id'] : null;
    $_SESSION['sec'] = ['must_change' => (int)$r['must_change_password'] === 1, 'totp' => (int)$r['totp_enabled'] === 1];
    if (!$gate) return;
    if ($r['must_change_password']) { header('Location: change_password.php?forced=1'); exit; }
    if (sec_admin_needs_2fa($r) && !sso_session_trusted()) { header('Location: keamanan.php?setup=1'); exit; }   // sesi SSO: MFA dipegang penyedia identitas (SSO_TRUST_IDP_MFA)
}
function sec_admin_needs_2fa(array $u): bool
{
    return $u['role'] === 'admin' && !(int)$u['totp_enabled'] && env('ADMIN_2FA_REQUIRED', '1') === '1' && sec_2fa_available();
}

// ---------------------------------------------------------------- reset password
function sec_base_url(bool $strict = false): string
{
    if (APP_URL !== '') return APP_URL;
    if ($strict) return '';
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}
/** Buat token reset sekali pakai; kembalikan token mentah (hanya hash yang disimpan). */
function sec_reset_token(int $uid, int $ttlMinutes = 30): string
{
    $pdo = db(); $raw = bin2hex(random_bytes(32));
    $pdo->prepare('DELETE FROM password_resets WHERE user_id=? OR expires_at<?')->execute([$uid, sec_now()]);
    $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, created_at, created_ip) VALUES (?,?,?,?,?)')
        ->execute([$uid, hash('sha256', $raw), date('Y-m-d H:i:s', time() + $ttlMinutes * 60), sec_now(), sec_ip()]);
    return $raw;
}
function sec_reset_lookup(string $raw): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $raw)) return null;
    $s = db()->prepare('SELECT r.id AS rid, u.* FROM password_resets r JOIN users u ON u.id=r.user_id WHERE r.token_hash=? AND r.expires_at>? AND u.is_active=\'Aktif\' LIMIT 1');
    $s->execute([hash('sha256', $raw), sec_now()]);
    return $s->fetch() ?: null;
}
function sec_set_password(int $uid, string $newPw, bool $mustChange = false): string
{
    $at = sec_now();
    db()->prepare('UPDATE users SET password=?, password_changed_at=?, must_change_password=? WHERE id=?')
        ->execute([password_hash($newPw, PASSWORD_DEFAULT), $at, $mustChange ? 1 : 0, $uid]);
    try { db()->prepare('UPDATE users SET pw_local=1 WHERE id=?')->execute([$uid]); } catch (Throwable $e) { /* kolom pw_local belum ada (SSO tidak dipakai) */ }
    $s = db()->prepare('SELECT name, email, role FROM users WHERE id=?'); $s->execute([$uid]); $tu = $s->fetch() ?: ['name' => 'user #' . $uid, 'email' => null, 'role' => null];
    audit_log('password_change', 'users', $uid, $tu['email'], user() ? 'Password diganti oleh pengguna' : 'Password direset lewat tautan reset',
        null, ['id' => $uid, 'name' => $tu['name'], 'role' => $tu['role']]);   // pelaku = pemilik akun (juga saat reset tanpa login)
    return $at;
}
function sec_send_mail(string $to, string $subject, string $body): bool
{
    $from = (string)env('MAIL_FROM', '');
    if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL) || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $headers = "From: " . $from . "\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
}
