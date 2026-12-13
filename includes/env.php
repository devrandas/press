<?php
/**
 * Pemuat file .env mandiri (tanpa library).
 *
 * Lokasi file dicari berurutan:
 *   1. Variabel lingkungan QHSES_ENV_FILE (mis. `SetEnv QHSES_ENV_FILE /home/user/.env` di Apache,
 *      atau `fastcgi_param QHSES_ENV_FILE ...` di Nginx)
 *   2. <satu tingkat di atas document root>/.env
 *      XAMPP : C:\xampp\.env           (document root = C:\xampp\htdocs)
 *      cPanel: /home/<user>/.env       (document root = /home/<user>/public_html)
 *
 * Saat diakses lewat web, file yang berada DI DALAM document root ditolak, supaya password
 * database tidak pernah bisa diunduh lewat URL.
 */

function env_norm(string $p): string
{
    $r = @realpath($p);
    $p = str_replace('\\', '/', $r !== false ? $r : $p);
    return strtolower(rtrim($p, '/'));
}

function env_file_path(): ?string
{
    $cands = [];
    $custom = getenv('QHSES_ENV_FILE') ?: ($_SERVER['QHSES_ENV_FILE'] ?? ($_SERVER['REDIRECT_QHSES_ENV_FILE'] ?? ''));
    if ($custom) $cands[] = $custom;
    $root = $_SERVER['DOCUMENT_ROOT'] ?? '';
    $cands[] = ($root !== '' ? dirname(rtrim($root, '/\\')) : dirname(__DIR__, 2)) . DIRECTORY_SEPARATOR . '.env';
    foreach ($cands as $c) if (is_file($c) && is_readable($c)) return $c;
    return null;
}

function env_fail(string $msg): void
{
    if (PHP_SAPI !== 'cli') http_response_code(500);
    exit($msg);
}

function env_parse(string $text): array
{
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (stripos($line, 'export ') === 0) $line = ltrim(substr($line, 7));
        $eq = strpos($line, '=');
        if ($eq === false) continue;
        $k = trim(substr($line, 0, $eq));
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $k)) continue;
        $v = ltrim(substr($line, $eq + 1));
        if ($v !== '' && ($v[0] === '"' || $v[0] === "'")) {
            $q = $v[0]; $end = strpos($v, $q, 1);
            $v = $end === false ? substr($v, 1) : substr($v, 1, $end - 1);
            if ($q === '"') $v = str_replace(['\\n', '\\"', '\\\\'], ["\n", '"', '\\'], $v);
        } else {
            $v = trim(preg_replace('/\s+#.*$/', '', $v));
        }
        $out[$k] = $v;
    }
    return $out;
}

function env_load(): void
{
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;
    $f = env_file_path();
    if ($f === null) {
        $root = $_SERVER['DOCUMENT_ROOT'] ?? '';
        $hint = ($root !== '' ? dirname(rtrim($root, '/\\')) : dirname(__DIR__, 2)) . DIRECTORY_SEPARATOR . '.env';
        env_fail('Konfigurasi belum ditemukan. Buat file .env (salin dari .env.example) di luar folder web, mis. di: ' . htmlspecialchars($hint)
            . ' - atau tunjuk lokasinya lewat variabel lingkungan QHSES_ENV_FILE.');
    }
    $root = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if ($root !== '' && PHP_SAPI !== 'cli') {
        $r = env_norm($root); $p = env_norm($f);
        if ($r !== '' && ($p === $r || strpos($p, $r . '/') === 0)) {
            env_fail('File .env berada di dalam folder web (document root) dan bisa diunduh lewat URL. Pindahkan ke luar folder web, lalu muat ulang.');
        }
    }
    $GLOBALS['__ENV'] = env_parse((string)file_get_contents($f));
}

function env(string $key, $default = null)
{
    $v = $GLOBALS['__ENV'][$key] ?? null;
    if ($v === null) { $g = getenv($key); $v = $g === false ? null : $g; }
    return $v === null ? $default : $v;
}
