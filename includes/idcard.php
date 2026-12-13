<?php
require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/pdf.php';
require_once __DIR__ . '/capa.php';   // memakai capa_files() dan capa_upload_error()
require_once __DIR__ . '/ptw.php';    // memakai ptw_base_url()

const EMP_MAX_BYTES = 12 * 1024 * 1024; // batas file sebelum diperkecil
const EMP_PHOTO_W = 480;                // foto tersimpan: potret 3:4, 480 x 640 px
const EMP_PHOTO_H = 640;
const EMP_BG_MAX_BYTES = 10 * 1024 * 1024; // batas file latar kartu sebelum diperkecil
const EMP_BG_W = 638;                       // latar kartu tersimpan: CR80 potret (54 x 85,6 mm) @300 dpi
const EMP_BG_H = 1011;

/** Kolom photo_file & verify_token sudah ada? (instalasi lama harus menjalankan migrate_idcard.sql) */
function emp_ready(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try { db()->query('SELECT photo_file, verify_token FROM employees LIMIT 1'); $ok = true; } catch (Throwable $e) { $ok = false; }
    return $ok;
}
function emp_require_ready(): void
{
    if (!emp_ready()) {
        http_response_code(500);
        exit('Database belum dimigrasi untuk fitur Kartu ID karyawan. Jalankan migrate_idcard.sql di phpMyAdmin (lihat README).');
    }
}

function emp_dir(): string { return dirname(__DIR__) . '/uploads/emp'; }
function emp_path(?string $filename): ?string
{
    return $filename !== null && preg_match('/^[a-f0-9]{32}\.jpg$/', $filename) ? emp_dir() . '/' . $filename : null;
}
function emp_verify_url(string $token): string { return ptw_base_url() . '/verify_karyawan.php?t=' . $token; }

function emp_fetch(string $where, array $params): ?array
{
    $s = db()->prepare("SELECT e.*, d.name AS dept_name FROM employees e LEFT JOIN departments d ON d.id = e.department_id WHERE ($where) AND e.deleted_at IS NULL LIMIT 1");
    $s->execute($params);
    return $s->fetch() ?: null;
}
/** Ambil karyawan; karyawan lama yang belum punya kode verifikasi otomatis diberi satu */
function emp_fetch_by_id(int $id): ?array
{
    $r = emp_fetch('e.id = ?', [$id]);
    if ($r && empty($r['verify_token'])) {
        db()->prepare('UPDATE employees SET verify_token=? WHERE id=? AND verify_token IS NULL')->execute([bin2hex(random_bytes(16)), $id]);
        $r = emp_fetch('e.id = ?', [$id]);
    }
    return $r;
}
function emp_fetch_by_token(string $t): ?array
{
    return preg_match('/^[a-f0-9]{32}$/', $t) ? emp_fetch('e.verify_token = ?', [$t]) : null;
}
/** Terbitkan ulang kode QR (kartu hilang / disalahgunakan): QR lama langsung tidak berlaku */
function emp_regen_token(int $id): void
{
    db()->prepare('UPDATE employees SET verify_token=? WHERE id=?')->execute([bin2hex(random_bytes(16)), $id]);
    audit_log('qr_reissue', 'employees', $id, audit_code_of('employees', $id), 'Kode QR Kartu ID diterbitkan ulang; QR lama tidak berlaku');
}

/** Status keabsahan kartu */
function emp_validity(array $r): array
{
    if (($r['status'] ?? '') === 'Aktif') return ['tone' => 'green', 'label' => 'Karyawan aktif', 'headline' => 'Karyawan terverifikasi',
        'note' => 'Kartu identitas ini sah dan pemiliknya tercatat sebagai karyawan aktif.', 'wm' => null];
    return ['tone' => 'red', 'label' => 'Tidak aktif', 'headline' => 'Kartu tidak berlaku',
        'note' => 'Pemilik kartu ini tidak lagi tercatat sebagai karyawan aktif. Jangan beri akses atas dasar kartu ini.', 'wm' => 'NONAKTIF'];
}
/** NIK disamarkan untuk halaman publik: hanya 3 karakter terakhir yang terlihat */
function emp_mask_nik(?string $nik): string
{
    $nik = trim((string)$nik); $n = mb_strlen($nik);
    if ($n === 0) return '—';
    return $n <= 3 ? $nik : str_repeat('•', $n - 3) . mb_substr($nik, -3);
}
function emp_initials(string $name): string
{
    $w = preg_split('/\s+/', trim($name)) ?: [];
    return mb_strtoupper(mb_substr($w[0] ?? '?', 0, 1) . (count($w) > 1 ? mb_substr(end($w), 0, 1) : ''));
}

// ---------------------------------------------------------------- foto

/** Validasi gambar lalu potong tengah 3:4 dan ubah ke JPEG 480x640. Mengembalikan [data, null] atau [null, pesan]. */
function emp_process_photo(string $tmp): array
{
    if (!is_file($tmp)) return [null, 'file tidak ditemukan'];
    if (filesize($tmp) > EMP_MAX_BYTES) return [null, 'ukuran melebihi ' . (EMP_MAX_BYTES / 1048576) . ' MB'];
    $info = @getimagesize($tmp);
    if (!$info) return [null, 'bukan file gambar yang valid'];
    $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
    if (defined('IMAGETYPE_WEBP')) $allowed[] = IMAGETYPE_WEBP;
    if (!in_array($info[2], $allowed, true)) return [null, 'format harus JPG, PNG, GIF, atau WebP'];
    if (!function_exists('imagecreatefromstring')) return [null, 'ekstensi GD PHP belum aktif (dibutuhkan untuk memotong foto)'];
    if ($info[0] * $info[1] > 50000000) return [null, 'resolusi terlalu besar'];
    $img = @imagecreatefromstring((string)file_get_contents($tmp));
    if (!$img) return [null, 'gambar rusak atau tidak dapat dibaca'];
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $ex = @exif_read_data($tmp);
        $deg = [3 => 180, 6 => -90, 8 => 90][(int)($ex['Orientation'] ?? 1)] ?? 0;
        if ($deg) { $rot = imagerotate($img, $deg, 0); if ($rot) { imagedestroy($img); $img = $rot; } }
    }
    $w = imagesx($img); $h = imagesy($img);
    // potong tengah ke rasio 3:4 (potret); wajah di foto selfie umumnya sedikit di atas tengah
    if ($w / $h > EMP_PHOTO_W / EMP_PHOTO_H) { $cw = (int)round($h * EMP_PHOTO_W / EMP_PHOTO_H); $ch = $h; $sx = (int)(($w - $cw) / 2); $sy = 0; }
    else { $cw = $w; $ch = (int)round($w * EMP_PHOTO_H / EMP_PHOTO_W); $sx = 0; $sy = (int)max(0, ($h - $ch) * 0.35); }
    $out = imagecreatetruecolor(EMP_PHOTO_W, EMP_PHOTO_H);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $img, 0, 0, $sx, $sy, EMP_PHOTO_W, EMP_PHOTO_H, $cw, $ch);
    ob_start(); imagejpeg($out, null, 85); $data = (string)ob_get_clean();
    imagedestroy($img); imagedestroy($out);
    return $data !== '' ? [$data, null] : [null, 'gagal memproses gambar'];
}
function emp_unlink(?string $filename): void { $p = emp_path($filename); if ($p && is_file($p)) @unlink($p); }
function emp_filename(int $id): ?string
{
    $s = db()->prepare('SELECT photo_file FROM employees WHERE id = ? AND deleted_at IS NULL'); $s->execute([$id]);
    $f = $s->fetchColumn();
    return $f ? (string)$f : null;
}
/** Simpan satu foto (mengganti yang lama) atau hapus foto. Mengembalikan pesan kesalahan atau null. */
function emp_set_photo(int $id, ?array $file, bool $delete = false): ?string
{
    $old = emp_filename($id);
    if ($file) {
        $nm = mb_strimwidth($file['name'], 0, 60, '…');
        if ($file['error'] !== UPLOAD_ERR_OK) return $nm . ': ' . capa_upload_error($file['error']);
        if (!is_uploaded_file($file['tmp'])) return $nm . ': bukan file unggahan yang sah';
        [$data, $err] = emp_process_photo($file['tmp']);
        if ($err) return $nm . ': ' . $err;
        $dir = emp_dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return 'folder uploads/emp tidak dapat dibuat, periksa izin tulis';
        $fn = bin2hex(random_bytes(16)) . '.jpg';
        if (@file_put_contents($dir . '/' . $fn, $data) === false) return $nm . ': gagal menulis file';
        db()->prepare('UPDATE employees SET photo_file=? WHERE id=?')->execute([$fn, $id]);
        // file lama sengaja tidak dihapus dari disk (bukti / dapat dipulihkan); nama berkasnya tercatat di jejak audit
        audit_log('photo_add', 'employees', $id, audit_code_of('employees', $id), $old ? 'Foto karyawan diganti' : 'Foto karyawan diunggah',
            ['photo_file' => ['label' => 'Berkas foto', 'old' => $old, 'new' => $fn]]);
    } elseif ($delete && $old) {
        db()->prepare('UPDATE employees SET photo_file=NULL WHERE id=?')->execute([$id]);
        audit_log('photo_delete', 'employees', $id, audit_code_of('employees', $id), 'Foto karyawan dilepas dari kartu (berkas tetap tersimpan di server)',
            ['photo_file' => ['label' => 'Berkas foto', 'old' => $old, 'new' => null]]);
    }
    return null;
}
/** Dipanggil dari module.php setelah karyawan tersimpan */
function emp_after_save(int $id, bool $delete, array $files): array
{
    $f = null; foreach ($files as $x) { $f = $x; break; }
    $err = emp_set_photo($id, $f, $delete);
    return $err ? [$err] : [];
}
/** Kirim file foto ke browser */
function emp_send_photo(?string $filename, bool $private = true): void
{
    $path = emp_path($filename);
    if (!$path || !is_file($path)) { http_response_code(404); exit('Foto tidak ditemukan.'); }
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: ' . ($private ? 'private, max-age=86400' : 'no-store'));
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    readfile($path);
    exit;
}

// ---------------------------------------------------------------- latar kartu (desain kartu, berlaku untuk semua karyawan)

/** Pengaturan latar kartu dari app_settings: ['front' => nama berkas|null, 'back' => ..., 'text' => auto|dark|light] */
function emp_bg(bool $fresh = false): array
{
    static $c = null;
    if ($c !== null && !$fresh) return $c;
    $c = ['front' => null, 'back' => null, 'text' => 'auto'];
    try {
        foreach (db()->query("SELECT k, v FROM app_settings WHERE k IN ('idcard_bg_front','idcard_bg_back','idcard_text')") as $r) {
            $v = $r['v'] === null ? '' : (string)$r['v'];
            if ($r['k'] === 'idcard_text') { if (in_array($v, ['auto', 'dark', 'light'], true)) $c['text'] = $v; }
            else { $c[substr($r['k'], 10)] = ($pp = emp_path($v)) && is_file($pp) ? $v : null; }
        }
    } catch (Throwable $e) { /* tabel app_settings belum ada: tanpa latar */ }
    return $c;
}
function emp_bg_side(string $side): string { return $side === 'back' ? 'back' : 'front'; }
function emp_bg_save_setting(string $k, ?string $v): void
{
    db()->prepare('INSERT INTO app_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$k, $v ?? '']);
}

/** Validasi gambar, potong tengah ke rasio kartu CR80 potret, ubah ke JPEG 638x1011. [data, null] atau [null, pesan]. */
function emp_bg_process(string $tmp): array
{
    if (!is_file($tmp)) return [null, 'file tidak ditemukan'];
    if (filesize($tmp) > EMP_BG_MAX_BYTES) return [null, 'ukuran melebihi ' . (EMP_BG_MAX_BYTES / 1048576) . ' MB'];
    $info = @getimagesize($tmp);
    if (!$info) return [null, 'bukan file gambar yang valid'];
    $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
    if (defined('IMAGETYPE_WEBP')) $allowed[] = IMAGETYPE_WEBP;
    if (!in_array($info[2], $allowed, true)) return [null, 'format harus JPG, PNG, GIF, atau WebP'];
    if (!function_exists('imagecreatefromstring')) return [null, 'ekstensi GD PHP belum aktif (dibutuhkan untuk memotong gambar)'];
    if ($info[0] * $info[1] > 50000000) return [null, 'resolusi terlalu besar'];
    $img = @imagecreatefromstring((string)file_get_contents($tmp));
    if (!$img) return [null, 'gambar rusak atau tidak dapat dibaca'];
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $ex = @exif_read_data($tmp);
        $deg = [3 => 180, 6 => -90, 8 => 90][(int)($ex['Orientation'] ?? 1)] ?? 0;
        if ($deg) { $rot = imagerotate($img, $deg, 0); if ($rot) { imagedestroy($img); $img = $rot; } }
    }
    $w = imagesx($img); $h = imagesy($img); $ratio = EMP_BG_W / EMP_BG_H;
    if ($w / $h > $ratio) { $sh = $h; $sw = (int)round($h * $ratio); $sx = (int)(($w - $sw) / 2); $sy = 0; }
    else { $sw = $w; $sh = (int)round($w / $ratio); $sx = 0; $sy = (int)(($h - $sh) / 2); }
    $out = imagecreatetruecolor(EMP_BG_W, EMP_BG_H);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));   // PNG transparan menjadi putih
    imagecopyresampled($out, $img, 0, 0, $sx, $sy, EMP_BG_W, EMP_BG_H, max(1, $sw), max(1, $sh));
    ob_start(); imagejpeg($out, null, 88); $data = (string)ob_get_clean();
    imagedestroy($img); imagedestroy($out);
    return $data !== '' ? [$data, null] : [null, 'gagal memproses gambar'];
}

/** Unggah / hapus latar satu sisi kartu. Mengembalikan pesan galat atau null. */
function emp_bg_set(string $side, ?array $file, bool $delete = false): ?string
{
    $side = emp_bg_side($side);
    if (!brand_ensure_table()) return 'tabel pengaturan (app_settings) belum ada dan tidak dapat dibuat. Jalankan migrate_branding.sql di phpMyAdmin';
    $old = emp_bg(true)[$side]; $new = $old;
    if ($file) {
        $nm = mb_strimwidth($file['name'], 0, 60, '…');
        if ($file['error'] !== UPLOAD_ERR_OK) return $nm . ': ' . capa_upload_error($file['error']);
        if (!is_uploaded_file($file['tmp'])) return $nm . ': bukan file unggahan yang sah';
        [$data, $err] = emp_bg_process($file['tmp']);
        if ($err) return $nm . ': ' . $err;
        $dir = emp_dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return 'folder uploads/emp tidak dapat dibuat, periksa izin tulis';
        $new = bin2hex(random_bytes(16)) . '.jpg';
        if (@file_put_contents($dir . '/' . $new, $data, LOCK_EX) === false) return $nm . ': gagal menulis file (periksa izin tulis folder uploads/emp)';
    } elseif ($delete) $new = null;
    if ($new === $old) return null;
    emp_bg_save_setting('idcard_bg_' . $side, $new);
    if ($old && ($pp = emp_path($old)) && is_file($pp)) @unlink($pp);
    audit_log('update', 'app_settings', null, 'Desain Kartu ID',
        'Latar Kartu ID sisi ' . ($side === 'back' ? 'belakang' : 'depan') . ($new ? ($old ? ' diganti' : ' diunggah') : ' dihapus'),
        ['idcard_bg_' . $side => ['label' => 'Latar kartu ' . ($side === 'back' ? 'belakang' : 'depan'), 'old' => $old, 'new' => $new]]);
    emp_bg(true);
    return null;
}
/** Pilihan warna teks pada kartu ber-latar: auto (dari kecerahan gambar) | dark | light */
function emp_bg_set_text(string $mode): void
{
    if (!in_array($mode, ['auto', 'dark', 'light'], true) || !brand_ensure_table()) return;
    $old = emp_bg(true)['text'];
    if ($mode === $old) return;
    emp_bg_save_setting('idcard_text', $mode);
    audit_log('update', 'app_settings', null, 'Desain Kartu ID', 'Warna teks pada kartu ber-latar diubah',
        ['idcard_text' => ['label' => 'Warna teks kartu', 'old' => $old, 'new' => $mode]]);
    emp_bg(true);
}
/** Kecerahan rata-rata gambar latar (0-255), null bila tidak terbaca */
function emp_bg_luma(string $jpegData): ?float
{
    if (!function_exists('imagecreatefromstring')) return null;
    $im = @imagecreatefromstring($jpegData); if (!$im) return null;
    $t = imagecreatetruecolor(1, 1); imagecopyresampled($t, $im, 0, 0, 0, 0, 1, 1, imagesx($im), imagesy($im));
    $c = imagecolorat($t, 0, 0); imagedestroy($im); imagedestroy($t);
    return 0.2126 * (($c >> 16) & 255) + 0.7152 * (($c >> 8) & 255) + 0.0722 * ($c & 255);
}
/** true = teks gelap (latar terang), false = teks putih (latar gelap) */
function emp_bg_dark_text(string $side, ?string $jpegData = null): bool
{
    $b = emp_bg();
    if ($b['text'] === 'dark') return true;
    if ($b['text'] === 'light') return false;
    $f = $b[emp_bg_side($side)] ?? null; $pp = emp_path($f);
    if ($jpegData === null && $pp && is_file($pp)) $jpegData = (string)@file_get_contents($pp);
    $l = $jpegData ? emp_bg_luma($jpegData) : null;
    return $l === null || $l >= 140;
}
/** Data JPEG latar satu sisi untuk PDF: [data, teksGelap] atau null bila tidak ada latar */
function emp_bg_pdf(string $side): ?array
{
    $f = emp_bg()[emp_bg_side($side)] ?? null; $pp = emp_path($f);
    if (!$pp || !is_file($pp)) return null;
    $d = @file_get_contents($pp);
    return $d !== false && $d !== '' ? [$d, emp_bg_dark_text($side, $d)] : null;
}
/** Kelas CSS & atribut style untuk pratinjau kartu di layar: [kelas, style] */
function emp_bg_css(string $side): array
{
    $side = emp_bg_side($side); $f = emp_bg()[$side] ?? null;
    if (!$f) return ['', ''];
    return [' hasbg' . (emp_bg_dark_text($side) ? '' : ' tl'), ' style="background-image:url(\'karyawan_bg.php?k=' . $side . '&amp;v=' . substr($f, 0, 8) . '\')"'];
}
/** Kirim gambar latar ke browser */
function emp_bg_send(string $side): void
{
    $f = emp_bg()[emp_bg_side($side)] ?? null; $path = emp_path($f);
    if (!$path || !is_file($path)) { http_response_code(404); exit('Latar tidak ditemukan.'); }
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    readfile($path);
    exit;
}

// ---------------------------------------------------------------- PDF

/** Gambar satu sisi kartu depan pada (x0,y0), ukuran CR80 potret 153 x 242.6 pt (54 x 85.6 mm) */
function emp_pdf_front(SimplePdf $p, array $r, float $x0, float $y0, ?string $photo, ?array $bg = null): void
{
    $TEAL = '#0f766e'; $INK = '#10302c'; $MUT = '#6b7f7b'; $LINE = '#cfdad7';
    $W = 153.0; $H = 242.6; $cx = $x0 + $W / 2;
    // Latar: bila ada gambar, ia mengisi seluruh kartu (tanpa pita teal) dan warna teks menyesuaikan kecerahannya
    $hasBg = false;
    if ($bg) { $p->rect($x0, $y0, $W, $H, '#ffffff'); $hasBg = $p->imageFit($bg[0], $x0, $y0, $W, $H); }
    if ($hasBg) {
        $p->rect($x0, $y0, $W, $H, null, $LINE, .6);
        $dk = (bool)$bg[1];
        $cHead = $dk ? $INK : '#ffffff'; $cSub = $dk ? $MUT : '#e6f0ee'; $cAcc = $dk ? $TEAL : '#ffffff';
    } else {
        $p->rect($x0, $y0, $W, $H, '#ffffff', $LINE, .6);
        $p->rect($x0, $y0, $W, 50, $TEAL);
        $cHead = '#ffffff'; $cSub = '#a7ddd5'; $cAcc = $TEAL; $dk = true;
    }
    brand_pdf_mark($p, $x0 + 12, $y0 + 13, 24, $TEAL);
    $p->text($x0 + 44, $y0 + 22, mb_strtoupper(mb_strimwidth(brand_company(), 0, 20, '')), 7.5, true, $cHead, 1);
    $p->text($x0 + 44, $y0 + 32, 'KARTU IDENTITAS KARYAWAN', 4.6, false, $cSub, .7);
    $p->text($x0 + 44, $y0 + 40, 'EMPLOYEE ID CARD', 4.6, false, $cSub, .7);

    // foto potret 3:4
    $pw = 81.0; $ph = 108.0; $px = $cx - $pw / 2; $py = $y0 + 58;
    $p->rect($px - 2, $py - 2, $pw + 4, $ph + 4, '#ffffff', $TEAL, 1);
    $p->rect($px, $py, $pw, $ph, '#e6f3f1');
    $ok = false;
    if ($photo !== null) { $d = @file_get_contents($photo); $ok = $d !== false && $p->imageFit($d, $px, $py, $pw, $ph); }
    if (!$ok) { $p->text($cx, $py + $ph / 2 + 12, emp_initials((string)$r['name']), 34, true, '#7fb8b0', 0, 'c'); }

    $cName = $hasBg ? $cHead : $INK; $cPos = $hasBg ? $cSub : $MUT;
    $y = $y0 + 183;
    foreach (array_slice($p->wrap((string)$r['name'], $W - 18, 10.5, true), 0, 2) as $l) { $p->text($cx, $y, $l, 10.5, true, $cName, 0, 'c'); $y += 12; }
    $pos = $p->wrap((string)($r['position'] ?: '—'), $W - 18, 7.5)[0] ?? '';
    $p->text($cx, $y, $pos, 7.5, false, $cPos, 0, 'c'); $y += 9.5;
    if (!empty($r['dept_name'])) $p->text($cx, $y, ($p->wrap((string)$r['dept_name'], $W - 18, 7)[0] ?? ''), 7, false, $cPos, 0, 'c');
    $p->text($cx, $y0 + 227, 'NIK ' . ($r['nik'] ?: '—'), 8.5, true, $cAcc, .6, 'c');
    if (!$hasBg) $p->rect($x0, $y0 + $H - 9, $W, 9, $TEAL);
}
function emp_pdf_back(SimplePdf $p, array $r, float $x0, float $y0, string $url, ?array $bg = null): void
{
    $TEAL = '#0f766e'; $INK = '#10302c'; $MUT = '#6b7f7b'; $LINE = '#cfdad7';
    $W = 153.0; $H = 242.6; $cx = $x0 + $W / 2;
    $hasBg = false;
    if ($bg) { $p->rect($x0, $y0, $W, $H, '#ffffff'); $hasBg = $p->imageFit($bg[0], $x0, $y0, $W, $H); }
    if ($hasBg) {
        $p->rect($x0, $y0, $W, $H, null, $LINE, .6);
        $dk = (bool)$bg[1];
        $cHead = $dk ? $INK : '#ffffff'; $cSub = $dk ? $MUT : '#e6f0ee'; $cAcc = $dk ? $TEAL : '#ffffff'; $cLine = $dk ? '#97a8a5' : '#e6f0ee';
    } else {
        $p->rect($x0, $y0, $W, $H, '#ffffff', $LINE, .6);
        $p->rect($x0, $y0, $W, 24, $TEAL);
        $cHead = '#ffffff'; $cSub = $MUT; $cAcc = $TEAL; $cLine = $LINE;
    }
    $p->text($cx, $y0 + 15, 'VERIFIKASI KARTU', 7.5, true, $cHead, 1.2, 'c');
    $p->rect($cx - 56, $y0 + 36, 112, 112, '#ffffff', $LINE);   // kotak QR selalu putih agar terbaca pemindai
    $p->qr(QrCode::matrix($url), $cx - 50, $y0 + 42, 100);
    $p->text($cx, $y0 + 161, 'PINDAI UNTUK VERIFIKASI', 6.5, true, $cAcc, .9, 'c');
    $y = $y0 + 173;
    foreach ($p->wrap('Halaman verifikasi terbuka untuk umum, tanpa login.', $W - 28, 6.5) as $l) { $p->text($cx, $y, $l, 6.5, false, $cSub, 0, 'c'); $y += 8; }
    foreach ($p->wrap($url, $W - 20, 4.6) as $l) { $p->text($cx, $y + 2, $l, 4.6, false, $hasBg ? $cSub : '#97a8a5', 0, 'c'); $y += 6; }
    $p->line($x0 + 14, $y0 + 204, $x0 + $W - 14, $y0 + 204, $cLine);
    $y = $y0 + 214;
    foreach ($p->wrap('Kartu ini milik ' . brand_company() . '. Bila ditemukan, mohon kembalikan kepada bagian HSE / HR.', $W - 24, 5.8) as $l) { $p->text($cx, $y, $l, 5.8, false, $cSub, 0, 'c'); $y += 7.5; }
    if (!$hasBg) $p->rect($x0, $y0 + $H - 9, $W, 9, $TEAL);
}
/** PDF A4: kartu depan & belakang berukuran asli (54 x 85,6 mm) siap dipotong */
function emp_build_pdf(array $r, string $printedBy): string
{
    $TEAL = '#0f766e'; $MUT = '#6b7f7b'; $LINE = '#e3eae8';
    $v = emp_validity($r); $url = emp_verify_url($r['verify_token']);
    $p = new SimplePdf();
    $photo = emp_path($r['photo_file'] ?? null); if ($photo && !is_file($photo)) $photo = null;

    $p->rect(0, 0, SimplePdf::W, 110, $TEAL);
    brand_pdf_mark($p, 40, 28, 34, $TEAL);
    $p->text(86, 42, mb_strtoupper(brand_company()), 11, true, '#ffffff', 1.6);
    $p->text(86, 55, mb_strtoupper(brand()['system']), 7, false, '#a7ddd5', 1.6);
    $p->text(555, 40, 'NIK', 7, true, '#a7ddd5', 1.4, 'r');
    $p->text(555, 58, (string)($r['nik'] ?: '—'), 15, true, '#ffffff', 0, 'r');
    $p->text(40, 92, 'Kartu ID Karyawan', 24, true, '#ffffff');
    $p->text(40, 105, 'EMPLOYEE IDENTITY CARD', 8, true, '#a7ddd5', 1.6);

    $W = 153.0; $H = 242.6; $gap = 44.0;
    $x0 = (SimplePdf::W - (2 * $W + $gap)) / 2; $y0 = 170.0;
    $p->text($x0, $y0 - 14, 'TAMPAK DEPAN', 7.5, true, $TEAL, 1.4);
    $p->text($x0 + $W + $gap, $y0 - 14, 'TAMPAK BELAKANG', 7.5, true, $TEAL, 1.4);
    emp_pdf_front($p, $r, $x0, $y0, $photo, emp_bg_pdf('front'));
    emp_pdf_back($p, $r, $x0 + $W + $gap, $y0, $url, emp_bg_pdf('back'));
    // tanda potong
    foreach ([$x0, $x0 + $W + $gap] as $cx0) foreach ([[0, 0], [$W, 0], [0, $H], [$W, $H]] as [$dx, $dy]) {
        $px = $cx0 + $dx; $py = $y0 + $dy; $sx = $dx ? 1 : -1; $sy = $dy ? 1 : -1;
        $p->line($px + $sx * 3, $py, $px + $sx * 10, $py, '#8da09c', .5); $p->line($px, $py + $sy * 3, $px, $py + $sy * 10, '#8da09c', .5);
    }
    $y = $y0 + $H + 40;
    $p->text(40, $y, 'PETUNJUK CETAK', 7.5, true, $TEAL, 1.4); $p->line(40, $y + 7, 555, $y + 7, $LINE); $y += 24;
    foreach ([
        'Cetak pada ukuran 100% (Actual size), jangan "Fit to page". Kartu berukuran 54 x 85,6 mm (CR80), sama dengan kartu ATM.',
        'Gunakan kertas PVC / kertas foto tebal lalu laminasi, atau cetak langsung pada kartu PVC. Potong mengikuti tanda sudut.',
        'Keaslian kartu diperiksa dengan memindai QR di bagian belakang. Status "Karyawan aktif" harus tampil di ponsel pemindai.',
        'Bila kartu hilang, terbitkan ulang kode QR dari halaman detail karyawan; QR pada kartu lama otomatis tidak berlaku.',
    ] as $t) foreach ($p->wrap('•  ' . $t, 515, 9) as $i => $l) { $p->text($i ? 49 : 40, $y, $l, 9, false, '#10302c'); $y += 13; }
    if ($v['wm']) $p->text(40, $y + 14, 'Perhatian: karyawan ini berstatus ' . $r['status'] . '. Jangan cetak kartu untuk dipakai.', 9, true, '#dc2626');

    $p->line(40, 805, 555, 805, $LINE);
    $p->text(40, 820, 'Dicetak oleh ' . $printedBy . ' · ' . fdate(date('Y-m-d')) . ' ' . date('H.i'), 7, false, $MUT);
    $p->text(555, 820, brand_company() . ' · QHSES ERP', 7, false, $MUT, 0, 'r');
    return $p->output('Kartu ID ' . $r['name']);
}
