<?php
/**
 * Single Sign-On (OpenID Connect, alur authorization code + PKCE).
 *
 * Mendukung Google Workspace, Microsoft Entra ID (Azure AD / Microsoft 365, juga Active Directory lewat sinkronisasi
 * Entra Connect atau AD FS) dan penyedia OIDC lain (Keycloak, Okta, dsb.). Tanpa library tambahan: hanya PHP + OpenSSL + cURL.
 *
 * Prinsip "satu sumber data": akun TIDAK dikelola terpisah dari data karyawan.
 *   - Kunci pemetaan = kolom Email pada Master > Karyawan (employees.email).
 *   - Login pertama: bila email dari penyedia identitas cocok dengan SATU karyawan aktif, akun dibuat otomatis
 *     (SSO_JIT=1) atau ditautkan ke akun karyawan itu yang sudah ada. Nama akun mengikuti karyawan.
 *   - Karyawan Nonaktif / dihapus otomatis tidak bisa masuk (aturan lama di sec_enforce / access_sync_employee tetap berlaku).
 *   - Hak akses (peran) TIDAK diambil dari penyedia identitas: akun baru berperan SSO_DEFAULT_ROLE (bawaan viewer, tidak
 *     pernah admin); admin menaikkannya di Pengguna & Akses seperti biasa.
 *
 * Keamanan: state + nonce + PKCE (S256), tanda tangan id_token (RS256) diverifikasi dengan JWKS penyedia, iss / aud / exp / nonce
 * dicek, email wajib terverifikasi (Google), pembatasan domain (hd / SSO_ALLOWED_DOMAINS), TLS selalu diverifikasi.
 *
 * Skema (tabel sso_identities, kolom employees.email, users.pw_local) dibuat otomatis oleh sso_ensure_schema(),
 * atau jalankan migrate_sso.sql bila user MySQL tidak punya hak CREATE / ALTER.
 */

const SSO_STATE_TTL = 600;   // detik: batas waktu dari klik "Masuk dengan SSO" sampai kembali dari penyedia identitas

// ---------------------------------------------------------------- konfigurasi (.env)

function sso_provider(): string
{
    $p = strtolower(trim((string)env('SSO_PROVIDER', '')));
    return in_array($p, ['google', 'microsoft', 'oidc'], true) ? $p : '';
}
function sso_jit(): bool { return (string)env('SSO_JIT', '1') === '1'; }
function sso_enforced(): bool { return (string)env('SSO_ENFORCE', '0') === '1'; }
function sso_trust_idp_mfa(): bool { return (string)env('SSO_TRUST_IDP_MFA', '1') === '1'; }
function sso_default_role(): string
{
    $r = trim((string)env('SSO_DEFAULT_ROLE', 'viewer'));
    return in_array($r, ['viewer', 'foreman', 'supervisor', 'hse_manager'], true) ? $r : 'viewer';   // tidak pernah admin
}
function sso_scopes(): string
{
    $s = preg_replace('/[^A-Za-z0-9_.:\- ]/', '', (string)env('SSO_SCOPES', 'openid email profile'));
    $s = trim((string)$s);
    if (!preg_match('/(^| )openid( |$)/', $s)) $s = 'openid ' . $s;
    return trim($s);
}
function sso_client_id(): string { return trim((string)env('SSO_CLIENT_ID', '')); }
function sso_redirect_uri(): string { return APP_URL . '/sso_callback.php'; }
function sso_allowed_domains(): array
{
    $d = preg_split('/[\s,;]+/', strtolower((string)env('SSO_ALLOWED_DOMAINS', '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $hd = strtolower(trim((string)env('SSO_GOOGLE_HD', '')));
    if (sso_provider() === 'google' && $hd !== '') $d[] = $hd;
    return array_values(array_unique($d));
}

/** Penerbit (issuer) yang dipakai untuk mencari dokumen discovery */
function sso_issuer_url(): string
{
    switch (sso_provider()) {
        case 'google': return 'https://accounts.google.com';
        case 'microsoft': return 'https://login.microsoftonline.com/' . rawurlencode(trim((string)env('SSO_TENANT', ''))) . '/v2.0';
        default: return rtrim(trim((string)env('SSO_ISSUER', '')), '/');
    }
}

/** Alasan konfigurasi belum lengkap, atau null bila siap */
function sso_config_problem(): ?string
{
    if (sso_provider() === '') return 'SSO_PROVIDER belum diisi (google, microsoft, atau oidc).';
    if (sso_client_id() === '' || trim((string)env('SSO_CLIENT_SECRET', '')) === '') return 'SSO_CLIENT_ID dan SSO_CLIENT_SECRET belum diisi.';
    if (APP_URL === '') return 'APP_URL belum diisi. Alamat pengalihan SSO harus alamat publik aplikasi yang persis sama dengan yang didaftarkan di penyedia identitas.';
    $local = APP_ENV === 'local' && preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?(/|$)#i', APP_URL);
    if (!preg_match('#^https://#i', APP_URL) && !$local) return 'APP_URL harus memakai HTTPS (penyedia identitas menolak alamat pengalihan HTTP kecuali localhost).';
    if (!function_exists('openssl_verify')) return 'Ekstensi PHP OpenSSL belum aktif (dibutuhkan untuk memverifikasi tanda tangan token).';
    if (!function_exists('curl_init') && !ini_get('allow_url_fopen')) return 'Aktifkan ekstensi PHP cURL (atau allow_url_fopen) agar server dapat menghubungi penyedia identitas.';
    if (sso_provider() === 'microsoft') {
        $t = strtolower(trim((string)env('SSO_TENANT', '')));
        if ($t === '' || in_array($t, ['common', 'organizations', 'consumers'], true))
            return 'SSO_TENANT harus diisi ID direktori (tenant) perusahaan, bukan common / organizations / consumers.';
    }
    if (sso_provider() === 'oidc' && !preg_match('#^https://#i', sso_issuer_url()) && !(APP_ENV === 'local' && preg_match('#^http://(localhost|127\.0\.0\.1)#i', sso_issuer_url())))
        return 'SSO_ISSUER harus berupa alamat HTTPS penerbit OIDC (tanpa /.well-known/...).';
    return null;
}
function sso_enabled(): bool { return (string)env('SSO_ENABLED', '0') === '1' && sso_config_problem() === null; }

function sso_label(): string
{
    $l = trim((string)env('SSO_BUTTON_LABEL', ''));
    if ($l !== '') return mb_substr($l, 0, 60);
    $m = ['google' => 'Masuk dengan Google Workspace', 'microsoft' => 'Masuk dengan Microsoft (Entra ID / Active Directory)', 'oidc' => 'Masuk dengan SSO perusahaan'];
    return $m[sso_provider()] ?? 'Masuk dengan SSO';
}

/** Akun ini dilarang masuk dengan password karena SSO diwajibkan (admin tetap boleh: jalur darurat / break-glass) */
function sso_password_blocked(array $u): bool { return sso_enabled() && sso_enforced() && ($u['role'] ?? '') !== 'admin'; }
/** Sesi ini berasal dari SSO dan MFA diserahkan ke penyedia identitas */
function sso_session_trusted(): bool { return !empty($_SESSION['sso_login']) && sso_trust_idp_mfa(); }

// ---------------------------------------------------------------- skema

function sso_ensure_schema(): bool
{
    if (!empty($_SESSION['_sso_schema_v1'])) return true;
    try {
        $pdo = db();
        $pdo->exec("CREATE TABLE IF NOT EXISTS `sso_identities` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            issuer VARCHAR(190) NOT NULL,
            sub VARCHAR(190) NOT NULL,
            email VARCHAR(190) NULL,
            created_at DATETIME NOT NULL,
            last_login_at DATETIME NULL,
            UNIQUE KEY uq_sso_issuer_sub (issuer, sub),
            KEY k_sso_user (user_id),
            CONSTRAINT fk_sso_user FOREIGN KEY (user_id) REFERENCES `users`(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $has = [];
        $rows = $pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
            AND ((TABLE_NAME='employees' AND COLUMN_NAME='email') OR (TABLE_NAME='users' AND COLUMN_NAME='pw_local'))")->fetchAll(PDO::FETCH_NUM);
        foreach ($rows as $r) $has[$r[0] . '.' . $r[1]] = true;
        try {
            if (empty($has['employees.email'])) $pdo->exec('ALTER TABLE `employees` ADD COLUMN `email` VARCHAR(190) NULL, ADD KEY `k_employees_email` (`email`)');
            if (empty($has['users.pw_local'])) $pdo->exec('ALTER TABLE `users` ADD COLUMN `pw_local` TINYINT(1) NOT NULL DEFAULT 1');
        } catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }   // diproses permintaan lain bersamaan
        $_SESSION['_sso_schema_v1'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES SSO schema: ' . $e->getMessage());
        return false;
    }
}

/** Akun punya password aplikasi (dipakai untuk konfirmasi tanda tangan digital)? Akun hasil SSO belum, sampai membuatnya. */
function sso_user_has_local_pw(int $uid): bool
{
    try {
        $s = db()->prepare('SELECT pw_local FROM users WHERE id = ?'); $s->execute([$uid]);
        $v = $s->fetchColumn();
        return $v === false || $v === null || (int)$v === 1;
    } catch (Throwable $e) { return true; }   // kolom belum ada: semua akun punya password lokal
}

// ---------------------------------------------------------------- HTTP & cache

/** Permintaan HTTP(S) ke penyedia identitas. Mengembalikan [kode status, isi]; kode 0 = gagal terhubung. */
function sso_http(string $method, string $url, ?array $form = null): array
{
    $local = APP_ENV === 'local' && preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?/#i', $url);
    if (!$local && !preg_match('#^https://#i', $url)) return [0, ''];
    $headers = ['Accept: application/json'];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opt = [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_HTTPHEADER => $headers, CURLOPT_USERAGENT => 'QHSES-SSO/1.0',
        ];
        if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = http_build_query($form ?? [], '', '&'); }
        curl_setopt_array($ch, $opt);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($body === false) { error_log('QHSES SSO http: ' . curl_error($ch)); return [0, '']; }
        return [$code, substr((string)$body, 0, 1048576)];
    }
    $ctx = ['http' => ['method' => $method, 'timeout' => 12, 'ignore_errors' => true, 'follow_location' => 0, 'header' => implode("\r\n", $headers)],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]];
    if ($method === 'POST') {
        $ctx['http']['content'] = http_build_query($form ?? [], '', '&');
        $ctx['http']['header'] .= "\r\nContent-Type: application/x-www-form-urlencoded";
    }
    $body = @file_get_contents($url, false, stream_context_create($ctx));
    if ($body === false) return [0, ''];
    $code = 0;
    foreach (($http_response_header ?? []) as $h) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $code = (int)$m[1];
    return [$code, substr($body, 0, 1048576)];
}
function sso_http_json(string $method, string $url): ?array
{
    [$st, $body] = sso_http($method, $url);
    if ($st < 200 || $st >= 300) return null;
    $j = json_decode($body, true);
    return is_array($j) ? $j : null;
}

function sso_cache_file(string $key): string { return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'qhses_sso_' . substr(hash('sha256', $key), 0, 32) . '.json'; }
function sso_cache_get(string $key, int $ttl): ?array
{
    $f = sso_cache_file($key);
    if (!is_file($f) || time() - (int)@filemtime($f) > $ttl) return null;
    $j = json_decode((string)@file_get_contents($f), true);
    return is_array($j) ? $j : null;
}
function sso_cache_put(string $key, array $data): void { @file_put_contents(sso_cache_file($key), json_encode($data), LOCK_EX); }

// ---------------------------------------------------------------- discovery & JWKS

function sso_url_ok(string $u): bool
{
    return (bool)preg_match('#^https://#i', $u) || (APP_ENV === 'local' && preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?/#i', $u));
}

/** Dokumen konfigurasi OpenID (endpoint, jwks_uri, issuer) atau null bila tidak dapat diambil / tidak aman */
function sso_discovery(bool $force = false): ?array
{
    $url = sso_issuer_url() . '/.well-known/openid-configuration';
    if (!$force && ($c = sso_cache_get('disc|' . $url, 3600))) return $c;
    $d = sso_http_json('GET', $url);
    if (!$d) return null;
    foreach (['issuer', 'authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $k) if (empty($d[$k]) || !is_string($d[$k])) return null;
    foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $k) if (!sso_url_ok($d[$k])) return null;
    if (strpos($d['issuer'], '{') !== false) return null;   // penerbit bertemplat (mis. endpoint "common"): tidak aman
    if (sso_provider() === 'microsoft') {
        if (!preg_match('#^https://login\.microsoftonline\.com/[^/]+/v2\.0$#', $d['issuer'])) return null;
    } elseif (rtrim($d['issuer'], '/') !== sso_issuer_url()) return null;   // OIDC Discovery 4.3: issuer harus sama dengan alamat yang dipakai
    sso_cache_put('disc|' . $url, $d);
    return $d;
}
function sso_jwks(string $uri, bool $force = false): ?array
{
    if (!$force && ($c = sso_cache_get('jwks|' . $uri, 3600))) return $c;
    $j = sso_http_json('GET', $uri);
    if (!$j || empty($j['keys']) || !is_array($j['keys'])) return null;
    sso_cache_put('jwks|' . $uri, $j);
    return $j;
}

// ---------------------------------------------------------------- JWT (RS256)

function sso_b64u_enc(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function sso_b64u_dec(string $s): string
{
    $s = strtr($s, '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad === 1) return '';
    if ($pad) $s .= str_repeat('=', 4 - $pad);
    $r = base64_decode($s, true);
    return $r === false ? '' : $r;
}
function sso_der_len(int $n): string
{
    if ($n < 128) return chr($n);
    $b = ltrim(pack('N', $n), "\x00");
    return chr(0x80 | strlen($b)) . $b;
}
function sso_der_uint(string $bin): string
{
    $bin = ltrim($bin, "\x00");
    if ($bin === '') $bin = "\x00";
    if (ord($bin[0]) > 0x7f) $bin = "\x00" . $bin;
    return "\x02" . sso_der_len(strlen($bin)) . $bin;
}
/** Kunci publik RSA dalam format JWK -> PEM (SubjectPublicKeyInfo) untuk openssl_verify */
function sso_jwk_to_pem(array $jwk): ?string
{
    if (($jwk['kty'] ?? '') !== 'RSA' || empty($jwk['n']) || empty($jwk['e'])) return null;
    $n = sso_b64u_dec((string)$jwk['n']); $e = sso_b64u_dec((string)$jwk['e']);
    if ($n === '' || $e === '') return null;
    $rsaKey = "\x30" . sso_der_len(strlen(sso_der_uint($n) . sso_der_uint($e))) . sso_der_uint($n) . sso_der_uint($e);
    $algId = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";   // rsaEncryption + NULL
    $bitStr = "\x03" . sso_der_len(strlen($rsaKey) + 1) . "\x00" . $rsaKey;
    $spki = "\x30" . sso_der_len(strlen($algId . $bitStr)) . $algId . $bitStr;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** Verifikasi tanda tangan id_token. Mengembalikan [klaim, galat]. */
function sso_jwt_verify(string $jwt, array $disc): array
{
    $parts = explode('.', $jwt);
    if (count($parts) !== 3 || strlen($jwt) > 16384) return [null, 'Format id_token tidak valid.'];
    $h = json_decode(sso_b64u_dec($parts[0]), true);
    $p = json_decode(sso_b64u_dec($parts[1]), true);
    $sig = sso_b64u_dec($parts[2]);
    if (!is_array($h) || !is_array($p) || $sig === '') return [null, 'Isi id_token tidak valid.'];
    if (($h['alg'] ?? '') !== 'RS256') return [null, 'Algoritma tanda tangan token tidak didukung (hanya RS256).'];
    $kid = isset($h['kid']) && is_string($h['kid']) ? $h['kid'] : '';
    $key = null;
    foreach ([false, true] as $force) {   // kunci tidak ketemu: muat ulang JWKS sekali (rotasi kunci)
        $jwks = sso_jwks((string)$disc['jwks_uri'], $force);
        foreach (($jwks['keys'] ?? []) as $k) {
            if (!is_array($k) || ($k['kty'] ?? '') !== 'RSA' || (isset($k['use']) && $k['use'] !== 'sig')) continue;
            if ($kid === '' || ($k['kid'] ?? '') === $kid) { $key = $k; break; }
        }
        if ($key) break;
    }
    if (!$key) return [null, 'Kunci penandatangan token tidak ditemukan di penyedia identitas.'];
    $pem = sso_jwk_to_pem($key);
    if (!$pem) return [null, 'Kunci penandatangan token tidak dapat dibaca.'];
    if (openssl_verify($parts[0] . '.' . $parts[1], $sig, $pem, OPENSSL_ALGO_SHA256) !== 1) return [null, 'Tanda tangan token tidak valid.'];
    return [$p, null];
}

/** Periksa klaim wajib id_token (OIDC Core 3.1.3.7). Mengembalikan pesan galat atau null. */
function sso_claims_check(array $p, array $disc, string $nonce, ?int $now = null): ?string
{
    $now = $now ?? time(); $leeway = 120;
    if (($p['iss'] ?? '') !== $disc['issuer']) return 'Penerbit token (iss) tidak cocok.';
    $aud = $p['aud'] ?? null;
    $aud = is_array($aud) ? $aud : [$aud];
    if (!in_array(sso_client_id(), $aud, true)) return 'Token ini bukan untuk aplikasi ini (aud).';
    if (count($aud) > 1 && ($p['azp'] ?? '') !== sso_client_id()) return 'Pihak yang diberi token (azp) tidak cocok.';
    if (!isset($p['exp']) || (int)$p['exp'] < $now - $leeway) return 'Token sudah kedaluwarsa.';
    if (isset($p['iat']) && (int)$p['iat'] > $now + $leeway) return 'Waktu token (iat) tidak wajar. Periksa jam server aplikasi.';
    if (isset($p['nbf']) && (int)$p['nbf'] > $now + $leeway) return 'Token belum berlaku (nbf). Periksa jam server aplikasi.';
    if ($nonce === '' || !hash_equals($nonce, (string)($p['nonce'] ?? ''))) return 'Nonce tidak cocok.';
    if (empty($p['sub']) || !is_string($p['sub'])) return 'Token tanpa identitas pengguna (sub).';
    return null;
}

function sso_email_from(array $p): string
{
    $claim = trim((string)env('SSO_EMAIL_CLAIM', ''));
    $cands = $claim !== '' ? [$claim] : (sso_provider() === 'microsoft' ? ['email', 'preferred_username', 'upn'] : ['email']);
    foreach ($cands as $c) {
        $v = isset($p[$c]) && is_string($p[$c]) ? strtolower(trim($p[$c])) : '';
        if ($v !== '' && filter_var($v, FILTER_VALIDATE_EMAIL)) return $v;
    }
    return '';
}

// ---------------------------------------------------------------- alur login

/** Mulai login: simpan state / nonce / PKCE di sesi lalu kembalikan alamat penyedia identitas (atau null bila gagal). */
function sso_begin(string $next): ?string
{
    if (!sso_enabled()) return null;
    $d = sso_discovery();
    if (!$d) return null;
    $state = bin2hex(random_bytes(16)); $nonce = bin2hex(random_bytes(16));
    $verifier = sso_b64u_enc(random_bytes(32));
    $challenge = sso_b64u_enc(hash('sha256', $verifier, true));
    $_SESSION['sso_flow'] = ['state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'next' => $next, 't' => time()];
    $q = [
        'response_type' => 'code', 'client_id' => sso_client_id(), 'redirect_uri' => sso_redirect_uri(), 'scope' => sso_scopes(),
        'state' => $state, 'nonce' => $nonce, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
    ];
    if (sso_provider() === 'google') {
        $q['prompt'] = 'select_account';
        $hd = strtolower(trim((string)env('SSO_GOOGLE_HD', '')));
        if ($hd !== '') $q['hd'] = $hd;
    } elseif (sso_provider() === 'microsoft') {
        $q['prompt'] = 'select_account';
    }
    $ep = (string)$d['authorization_endpoint'];
    return $ep . (strpos($ep, '?') === false ? '?' : '&') . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
}

/**
 * Selesaikan login setelah kembali dari penyedia identitas ($q = $_GET).
 * Mengembalikan ['ok' => bool, 'user' => ?array, 'next' => string, 'error' => string, 'email' => string].
 */
function sso_finish(array $q): array
{
    $flow = $_SESSION['sso_flow'] ?? null;
    unset($_SESSION['sso_flow']);   // sekali pakai
    $fail = function (string $m, string $email = ''): array { return ['ok' => false, 'user' => null, 'next' => 'index.php', 'error' => $m, 'email' => $email]; };
    if (!sso_enabled()) return $fail('SSO belum diaktifkan atau konfigurasinya belum lengkap.');
    if (!is_array($flow) || time() - (int)($flow['t'] ?? 0) > SSO_STATE_TTL) return $fail('Sesi masuk SSO kedaluwarsa atau tidak dikenal. Ulangi dari halaman masuk.');
    if (!empty($q['error'])) {
        $why = isset($q['error_description']) && is_string($q['error_description']) ? mb_substr(strip_tags($q['error_description']), 0, 160) : (string)$q['error'];
        return $fail('Penyedia identitas menolak permintaan masuk: ' . $why);
    }
    $state = isset($q['state']) && is_string($q['state']) ? $q['state'] : '';
    if ($state === '' || !hash_equals((string)$flow['state'], $state)) { sec_fail('ip', sec_ip(), SEC_IP_MAX_FAILS); return $fail('Verifikasi state SSO gagal. Ulangi dari halaman masuk.'); }
    $code = isset($q['code']) && is_string($q['code']) ? $q['code'] : '';
    if ($code === '' || strlen($code) > 4096) return $fail('Kode otorisasi dari penyedia identitas tidak ada.');
    $d = sso_discovery();
    if (!$d) return $fail('Tidak dapat memuat konfigurasi penyedia identitas. Coba lagi nanti.');

    [$st, $body] = sso_http('POST', (string)$d['token_endpoint'], [
        'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => sso_redirect_uri(),
        'client_id' => sso_client_id(), 'client_secret' => (string)env('SSO_CLIENT_SECRET', ''), 'code_verifier' => (string)$flow['verifier'],
    ]);
    $tok = json_decode($body, true);
    if ($st !== 200 || !is_array($tok) || empty($tok['id_token']) || !is_string($tok['id_token'])) {
        error_log('QHSES SSO token endpoint: HTTP ' . $st . (is_array($tok) && isset($tok['error']) && is_string($tok['error']) ? ' ' . $tok['error'] : ''));
        return $fail('Gagal menukar kode dengan penyedia identitas. Periksa Client ID / Secret dan alamat pengalihan yang didaftarkan.');
    }
    [$claims, $err] = sso_jwt_verify($tok['id_token'], $d);
    if ($err) return $fail($err);
    if ($err = sso_claims_check($claims, $d, (string)$flow['nonce'])) return $fail($err);

    $email = sso_email_from($claims);
    if ($email === '') return $fail('Penyedia identitas tidak mengirim alamat email. Pastikan cakupan "email" diizinkan.');
    $ev = $claims['email_verified'] ?? null;
    if (sso_provider() === 'google' && !in_array($ev, [true, 'true', 1, '1'], true)) return $fail('Email Google belum terverifikasi.', $email);
    if ($ev !== null && in_array($ev, [false, 'false', 0, '0'], true)) return $fail('Email belum terverifikasi di penyedia identitas.', $email);
    $hd = strtolower(trim((string)env('SSO_GOOGLE_HD', '')));
    if (sso_provider() === 'google' && $hd !== '' && strtolower((string)($claims['hd'] ?? '')) !== $hd) return $fail('Akun Google ini bukan bagian dari domain Workspace ' . $hd . '.', $email);
    $doms = sso_allowed_domains();
    if ($doms && !in_array(substr(strrchr($email, '@'), 1), $doms, true)) return $fail('Domain email ' . $email . ' tidak diizinkan masuk ke aplikasi ini.', $email);

    [$user, $msg] = sso_resolve($claims, $email, (string)$d['issuer']);
    if (!$user) return $fail($msg, $email);
    return ['ok' => true, 'user' => $user, 'next' => safe_next($flow['next'] ?? ''), 'error' => '', 'email' => $email];
}

// ---------------------------------------------------------------- pemetaan identitas -> akun -> karyawan

/** Cari / tautkan / buat akun untuk identitas SSO. Mengembalikan [akun|null, pesan galat]. */
function sso_resolve(array $claims, string $email, string $issuer): array
{
    $pdo = db();
    $sub = mb_substr((string)$claims['sub'], 0, 190);

    // 1) identitas yang sudah pernah ditautkan (kunci tetap = sub, bukan email)
    $s = $pdo->prepare('SELECT u.* FROM sso_identities i JOIN users u ON u.id = i.user_id WHERE i.issuer = ? AND i.sub = ? AND u.deleted_at IS NULL LIMIT 1');
    $s->execute([$issuer, $sub]);
    if ($u = $s->fetch()) return sso_user_gate($u, $email, $issuer, $sub, false);

    // 2) pasangkan lewat email pada data karyawan (satu sumber data)
    $s = $pdo->prepare("SELECT id, name, status FROM employees WHERE deleted_at IS NULL AND email IS NOT NULL AND LOWER(TRIM(email)) = ?");
    $s->execute([$email]);
    $emps = $s->fetchAll();
    if (!$emps) return [null, 'Email ' . $email . ' belum tercatat pada data Karyawan. Minta HSE / admin mengisi kolom Email di Master > Karyawan, lalu coba masuk lagi.'];
    if (count($emps) > 1) return [null, 'Email ' . $email . ' tercatat pada lebih dari satu karyawan. Hubungi admin untuk merapikan data karyawan.'];
    $emp = $emps[0];
    if (($emp['status'] ?? '') === 'Nonaktif') return [null, 'Karyawan berstatus Nonaktif tidak dapat masuk.'];

    $s = $pdo->prepare('SELECT * FROM users WHERE employee_id = ? AND deleted_at IS NULL LIMIT 1');
    $s->execute([(int)$emp['id']]);
    $u = $s->fetch();
    $created = false;
    if (!$u) {
        if (!sso_jit()) return [null, 'Akun Anda belum dibuat. Minta admin membuatnya di Master > Pengguna & Akses.'];
        [$u, $err] = sso_provision($emp, $email);
        if (!$u) return [null, $err];
        $created = true;
    }
    [$u2, $err2] = sso_user_gate($u, $email, $issuer, $sub, true);
    if ($u2 && !$created) audit_log('security', 'users', (int)$u2['id'], (string)$u2['email'], 'Akun ditautkan ke identitas SSO (' . $email . ')', null, ['id' => (int)$u2['id'], 'name' => (string)$u2['name'], 'role' => (string)$u2['role']]);
    return [$u2, $err2];
}

/** Pemeriksaan akhir sebelum login: akun aktif, karyawan aktif; catat / perbarui tautan identitas. */
function sso_user_gate(array $u, string $email, string $issuer, string $sub, bool $link): array
{
    $pdo = db();
    if (($u['is_active'] ?? '') !== 'Aktif') return [null, 'Akun Anda dinonaktifkan. Hubungi admin.'];
    if (!empty($u['employee_id'])) {
        $s = $pdo->prepare('SELECT status, deleted_at FROM employees WHERE id = ?'); $s->execute([(int)$u['employee_id']]);
        $e = $s->fetch();
        if (!$e || $e['deleted_at'] !== null || ($e['status'] ?? '') === 'Nonaktif') return [null, 'Karyawan yang tertaut ke akun ini sudah nonaktif.'];
    }
    $now = date('Y-m-d H:i:s');
    try {
        if ($link) {
            $pdo->prepare('DELETE FROM sso_identities WHERE issuer = ? AND sub = ?')->execute([$issuer, $sub]);   // tautan lama yang menggantung (akun terhapus)
            $pdo->prepare('INSERT INTO sso_identities (user_id, issuer, sub, email, created_at, last_login_at) VALUES (?,?,?,?,?,?)')
                ->execute([(int)$u['id'], $issuer, $sub, mb_substr($email, 0, 190), $now, $now]);
        } else {
            $pdo->prepare('UPDATE sso_identities SET email = ?, last_login_at = ? WHERE issuer = ? AND sub = ?')->execute([mb_substr($email, 0, 190), $now, $issuer, $sub]);
        }
    } catch (Throwable $e) {
        error_log('QHSES SSO identity: ' . $e->getMessage());
        return [null, 'Gagal menyimpan tautan identitas SSO. Coba lagi.'];
    }
    return [$u, ''];
}

/** Buat akun dari data karyawan (peran SSO_DEFAULT_ROLE, tanpa password lokal) */
function sso_provision(array $emp, string $email): array
{
    $pdo = db();
    $s = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1'); $s->execute([$email]);
    if ($s->fetch()) return [null, 'Email ' . $email . ' sudah dipakai akun lain yang belum tertaut ke karyawan ini. Minta admin menautkannya di Master > Pengguna & Akses.'];
    $role = sso_default_role();
    $now = date('Y-m-d H:i:s');
    try {
        $pdo->prepare("INSERT INTO users (name, email, password, role, is_active, must_change_password, password_changed_at, employee_id, pw_local) VALUES (?,?,?,?,'Aktif',0,?,?,0)")
            ->execute([(string)$emp['name'], $email, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $role, $now, (int)$emp['id']]);
    } catch (Throwable $e) {
        error_log('QHSES SSO provision: ' . $e->getMessage());
        return [null, 'Akun otomatis gagal dibuat. Hubungi admin.'];
    }
    $id = (int)$pdo->lastInsertId();
    audit_log('security', 'users', $id, $email, 'Akun dibuat otomatis lewat SSO dari data karyawan (peran ' . $role . ')', null, ['id' => $id, 'name' => (string)$emp['name'], 'role' => $role]);
    $s = $pdo->prepare('SELECT * FROM users WHERE id = ?'); $s->execute([$id]);
    $u = $s->fetch();
    return $u ? [$u, ''] : [null, 'Akun otomatis gagal dibaca setelah dibuat.'];
}
