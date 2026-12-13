<?php
/**
 * Branding aplikasi: nama, logo (inisial / ikon / gambar) dan warna.
 * Disimpan di tabel app_settings (k, v). Bila tabel belum ada, aplikasi memakai nilai default
 * sehingga tidak ada halaman yang rusak - menu Branding akan membuat tabelnya otomatis.
 */
const BRAND_DEFAULTS = [
    'name'     => 'PADLI',             // teks tebal di sidebar & halaman login
    'system'   => 'QHSES ERP SYSTEM',  // subjudul di bawah nama
    'company'  => '',                  // nama di dokumen/PDF/kartu ID; kosong = APP_COMPANY (config.php)
    'mode'     => 'initials',          // initials | icon | image
    'initials' => 'QH',
    'icon'     => 'shield',
    'image'    => '',                  // 32 hex (nama dasar file di uploads/brand/)
    'color'    => '',                  // #rrggbb; kosong = hijau-teal bawaan
];
const BRAND_MODES = ['initials', 'icon', 'image'];
/** Ikon yang boleh dipilih (semuanya ada di icon() pada bootstrap.php) */
const BRAND_ICONS = ['shield', 'shieldcheck', 'flame', 'leaf', 'heart', 'activity', 'alert', 'building', 'tool', 'award',
                     'target', 'clipboard', 'droplet', 'users', 'zap', 'star', 'globe', 'anchor', 'sun', 'layers'];
const BRAND_MAX_BYTES = 5 * 1024 * 1024;  // batas unggahan logo
const BRAND_IMG_MAX   = 512;              // sisi terpanjang logo tersimpan (px)

function brand_dir(): string { return dirname(__DIR__) . '/uploads/brand'; }
function brand_path(?string $token, string $ext): ?string
{
    return $token !== null && preg_match('/^[a-f0-9]{32}$/', $token) && in_array($ext, ['png', 'jpg'], true)
        ? brand_dir() . '/' . $token . '.' . $ext : null;
}

function brand_table_ready(): bool
{
    static $ok = null;
    if ($ok === true) return true;
    try { db()->query('SELECT k FROM app_settings LIMIT 1'); return $ok = true; } catch (Throwable $e) { return false; }
}
/** Buat tabel bila belum ada (butuh hak CREATE; bila ditolak, jalankan migrate_branding.sql). */
function brand_ensure_table(): bool
{
    if (brand_table_ready()) return true;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS app_settings (
            k VARCHAR(40) NOT NULL PRIMARY KEY,
            v TEXT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { return false; }
    return brand_table_ready();
}

/** Pengaturan branding (sudah divalidasi). $fresh = true untuk membaca ulang dari database. */
function brand(bool $fresh = false): array
{
    static $b = null;
    if ($b !== null && !$fresh) return $b;
    $b = BRAND_DEFAULTS;
    try {
        foreach (db()->query("SELECT k, v FROM app_settings WHERE k LIKE 'brand\\_%'") as $r) {
            $k = substr($r['k'], 6);
            if (array_key_exists($k, $b) && $r['v'] !== null) $b[$k] = (string)$r['v'];
        }
    } catch (Throwable $e) { /* tabel belum ada: pakai default */ }
    if (trim($b['name']) === '')   $b['name'] = BRAND_DEFAULTS['name'];
    if (trim($b['system']) === '') $b['system'] = BRAND_DEFAULTS['system'];
    if (!in_array($b['mode'], BRAND_MODES, true)) $b['mode'] = 'initials';
    if (!in_array($b['icon'], BRAND_ICONS, true)) $b['icon'] = 'shield';
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $b['color'])) $b['color'] = '';
    if (trim($b['initials']) === '') $b['initials'] = BRAND_DEFAULTS['initials'];
    $png = brand_path($b['image'], 'png');
    if (!$png || !is_file($png)) { $b['image'] = ''; if ($b['mode'] === 'image') $b['mode'] = 'initials'; }
    return $b;
}
function brand_company(): string { $c = trim(brand()['company']); return $c !== '' ? $c : APP_COMPANY; }
/** Judul tab browser */
function brand_title(): string { $b = brand(); return trim($b['name'] . ' ' . $b['system']); }

/** Tanda logo: <span class="logo"> berisi inisial, ikon SVG, atau gambar. $cls = kelas tambahan (mis. 'big'). */
function brand_logo_html(string $cls = ''): string
{
    $b = brand();
    $style = $b['color'] !== '' ? ' style="--bc:' . $b['color'] . '"' : '';
    $c = trim('logo ' . $cls);
    if ($b['mode'] === 'image' && $b['image'] !== '')
        return '<span class="' . $c . ' has-img"' . $style . '><img src="brand_logo.php?v=' . $b['image'] . '" alt=""></span>';
    if ($b['mode'] === 'icon')
        return '<span class="' . $c . ' is-icon"' . $style . '>' . icon($b['icon'], 20) . '</span>';
    return '<span class="' . $c . '"' . $style . '>' . e($b['initials']) . '</span>';
}
/** Favicon dari gambar logo (hanya bila mode gambar) */
function brand_favicon(): string
{
    $b = brand();
    return $b['mode'] === 'image' && $b['image'] !== '' ? '<link rel="icon" type="image/png" href="brand_logo.php?v=' . $b['image'] . '">' . "\n" : '';
}

/**
 * Kotak logo putih pada PDF di (x,y) berukuran $s pt, mengikuti menu Branding & Logo:
 *  - mode gambar  : logo unggahan (versi JPEG berlatar putih)
 *  - mode ikon    : ikon pilihan digambar vektor (garis), berwarna branding bila diatur, selain itu $color
 *  - mode inisial : teks inisial
 * Bila gambar tak terbaca, jatuh ke ikon / inisial sesuai mode, tidak langsung ke inisial bawaan "QH".
 */
function brand_pdf_mark(SimplePdf $p, float $x, float $y, float $s, string $color): void
{
    $b = brand();
    $col = $b['color'] !== '' ? $b['color'] : $color;
    $p->rect($x, $y, $s, $s, '#ffffff');
    if ($b['mode'] === 'image') {
        $jpg = brand_path($b['image'], 'jpg');
        $d = $jpg && is_file($jpg) ? @file_get_contents($jpg) : false;
        if ($d !== false && $p->imageFit($d, $x + $s * .08, $y + $s * .08, $s * .84, $s * .84)) return;
    }
    if ($b['mode'] === 'icon') {
        $pad = $s * .16;
        $p->icon(icon_markup($b['icon']), $x + $pad, $y + $pad, $s - 2 * $pad, $col, 2.0);
        return;
    }
    $t = $b['initials']; $fs = $s * (mb_strlen($t) > 2 ? .31 : .385);
    $p->text($x + $s / 2, $y + $s / 2 + $fs * .35, $t, $fs, true, $col, 0, 'c');
}

// ---------------------------------------------------------------- unggah gambar

function brand_upload_error(int $code): string
{
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) return 'melebihi batas ukuran unggah server (' . ini_get('upload_max_filesize') . ')';
    if ($code === UPLOAD_ERR_PARTIAL) return 'terunggah sebagian, coba lagi';
    return 'gagal diunggah (kode ' . $code . ')';
}

/**
 * Validasi gambar logo lalu hasilkan dua berkas: PNG (transparansi dipertahankan, untuk layar)
 * dan JPEG berlatar putih (untuk PDF). Sisi terpanjang diperkecil ke BRAND_IMG_MAX, tidak diperbesar.
 * Mengembalikan [png, jpg, null] atau [null, null, pesan kesalahan].
 */
function brand_process_logo(string $tmp): array
{
    if (!is_file($tmp)) return [null, null, 'file tidak ditemukan'];
    if (filesize($tmp) > BRAND_MAX_BYTES) return [null, null, 'ukuran melebihi ' . (BRAND_MAX_BYTES / 1048576) . ' MB'];
    $info = @getimagesize($tmp);
    if (!$info) return [null, null, 'bukan file gambar yang valid (SVG tidak didukung, gunakan PNG/JPG)'];
    $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
    if (defined('IMAGETYPE_WEBP')) $allowed[] = IMAGETYPE_WEBP;
    if (!in_array($info[2], $allowed, true)) return [null, null, 'format harus PNG, JPG, GIF, atau WebP'];
    if (!function_exists('imagecreatefromstring') || !function_exists('imagepng')) return [null, null, 'ekstensi GD PHP belum aktif (dibutuhkan untuk memproses logo)'];
    if ($info[0] * $info[1] > 50000000) return [null, null, 'resolusi terlalu besar'];
    $src = @imagecreatefromstring((string)file_get_contents($tmp));
    if (!$src) return [null, null, 'gambar rusak atau tidak dapat dibaca'];
    $w = imagesx($src); $h = imagesy($src);
    $sc = min(1, BRAND_IMG_MAX / max($w, $h));
    $nw = max(1, (int)round($w * $sc)); $nh = max(1, (int)round($h * $sc));

    $png = imagecreatetruecolor($nw, $nh);
    imagealphablending($png, false); imagesavealpha($png, true);
    imagefill($png, 0, 0, imagecolorallocatealpha($png, 255, 255, 255, 127));
    imagecopyresampled($png, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    ob_start(); imagepng($png, null, 6); $pngData = (string)ob_get_clean();

    $jpg = imagecreatetruecolor($nw, $nh);
    imagefill($jpg, 0, 0, imagecolorallocate($jpg, 255, 255, 255));
    imagealphablending($jpg, true);
    imagecopyresampled($jpg, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    ob_start(); imagejpeg($jpg, null, 90); $jpgData = (string)ob_get_clean();

    imagedestroy($src); imagedestroy($png); imagedestroy($jpg);
    return $pngData !== '' && $jpgData !== '' ? [$pngData, $jpgData, null] : [null, null, 'gagal memproses gambar'];
}
function brand_unlink_image(?string $token): void
{
    foreach (['png', 'jpg'] as $x) { $p = brand_path($token, $x); if ($p && is_file($p)) @unlink($p); }
}

function brand_save(array $kv): void
{
    $cur = brand(true); $ch = [];
    $st = db()->prepare('INSERT INTO app_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    foreach ($kv as $k => $v) {
        if (!array_key_exists($k, BRAND_DEFAULTS)) continue;
        $st->execute(['brand_' . $k, (string)$v]);
        if ((string)($cur[$k] ?? '') !== (string)$v) $ch['brand_' . $k] = ['label' => 'Branding: ' . $k, 'old' => (string)($cur[$k] ?? '') !== '' ? (string)$cur[$k] : null, 'new' => (string)$v !== '' ? (string)$v : null];
    }
    if ($ch) audit_log('update', 'app_settings', null, 'Branding & Logo', 'Pengaturan branding diubah (memengaruhi kop dokumen, PDF, dan Kartu ID)', $ch);
}
function brand_reset(): void
{
    $cur = brand(true); brand_unlink_image($cur['image']);
    db()->exec("DELETE FROM app_settings WHERE k LIKE 'brand\\_%'");
    audit_log('update', 'app_settings', null, 'Branding & Logo', 'Pengaturan branding dikembalikan ke bawaan', ['brand' => ['label' => 'Branding sebelumnya', 'old' => json_encode($cur, JSON_UNESCAPED_UNICODE)]]);
}
