<?php
/**
 * Catatan Pelatihan: sertifikat PDF (lanskap) ber-QR, verifikasi publik, dan latar sertifikat per judul pelatihan.
 *  - training_records.verify_token : kode acak 32 hex untuk QR (halaman publik verify_pelatihan.php)
 *  - trainings.cert_bg_color / cert_bg_image / cert_text : latar & warna teks sertifikat (diatur Admin di Program Pelatihan)
 *  - trainings.cert_logo_image / cert_logo_pos / cert_logo_size : logo khusus & letaknya pada sertifikat (kosong = ikut menu Branding & Logo)
 * Kolom dibuat otomatis; bila user MySQL tak punya hak ALTER, jalankan migrate_pelatihan.sql.
 */
require_once __DIR__ . '/ptw.php';    // QrCode, SimplePdf, ptw_base_url()
require_once __DIR__ . '/capa.php';   // capa_files(), capa_upload_error()

const TRN_BG_MAX_BYTES = 10 * 1024 * 1024;
const TRN_BG_W = 1754;   // A4 lanskap @150 dpi
const TRN_BG_H = 1240;
const TRN_LOGO_POS  = ['Tengah', 'Kiri', 'Kanan', 'Sembunyikan'];            // letak logo pada kepala sertifikat
const TRN_LOGO_SIZE = ['Kecil' => 28.0, 'Sedang' => 34.0, 'Besar' => 44.0];   // sisi kotak logo (pt)

// ---------------------------------------------------------------- skema

function trn_ensure_schema(): bool
{
    if (!empty($_SESSION['_trn_schema_v2'])) return true;
    try {
        $pdo = db();
        $has = [];
        foreach ($pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
                AND ((TABLE_NAME='trainings' AND COLUMN_NAME IN ('cert_bg_color','cert_bg_image','cert_text','cert_logo_image','cert_logo_pos','cert_logo_size'))
                  OR (TABLE_NAME='training_records' AND COLUMN_NAME='verify_token'))")->fetchAll(PDO::FETCH_NUM) as [$t, $c]) $has[$t . '.' . $c] = true;
        $run = function (string $sql) use ($pdo): void {
            try { $pdo->exec($sql); } catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }
        };
        if (empty($has['trainings.cert_bg_color'])) $run('ALTER TABLE `trainings` ADD COLUMN `cert_bg_color` VARCHAR(7) NULL');
        if (empty($has['trainings.cert_bg_image'])) $run('ALTER TABLE `trainings` ADD COLUMN `cert_bg_image` CHAR(36) NULL');
        if (empty($has['trainings.cert_text']))     $run("ALTER TABLE `trainings` ADD COLUMN `cert_text` VARCHAR(10) NULL DEFAULT 'Otomatis'");
        if (empty($has['trainings.cert_logo_image'])) $run('ALTER TABLE `trainings` ADD COLUMN `cert_logo_image` CHAR(36) NULL');
        if (empty($has['trainings.cert_logo_pos']))   $run("ALTER TABLE `trainings` ADD COLUMN `cert_logo_pos` VARCHAR(12) NULL DEFAULT 'Tengah'");
        if (empty($has['trainings.cert_logo_size']))  $run("ALTER TABLE `trainings` ADD COLUMN `cert_logo_size` VARCHAR(10) NULL DEFAULT 'Sedang'");
        if (empty($has['training_records.verify_token'])) $run('ALTER TABLE `training_records` ADD COLUMN `verify_token` CHAR(32) NULL, ADD UNIQUE KEY `uq_training_records_token` (`verify_token`)');
        $_SESSION['_trn_schema_v2'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES pelatihan schema: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------- data

function trn_verify_url(string $token): string { return ptw_base_url() . '/verify_pelatihan.php?t=' . $token; }

function trn_fetch(string $where, array $params): ?array
{
    $s = db()->prepare('SELECT r.*, e.nik, e.name AS emp_name, e.position AS emp_pos, d.name AS emp_dept,
            t.code AS t_code, t.title AS t_title, t.category AS t_cat, t.provider AS t_provider, t.duration AS t_duration,
            t.validity_months AS t_validity, t.cert_bg_color, t.cert_bg_image, t.cert_text,
            t.cert_logo_image, t.cert_logo_pos, t.cert_logo_size
        FROM training_records r
        LEFT JOIN employees e ON e.id = r.employee_id
        LEFT JOIN departments d ON d.id = e.department_id
        LEFT JOIN trainings t ON t.id = r.training_id
        WHERE r.deleted_at IS NULL AND ' . $where);
    $s->execute($params);
    return $s->fetch() ?: null;
}
function trn_fetch_by_id(int $id): ?array
{
    $r = trn_fetch('r.id = ?', [$id]);
    if ($r && empty($r['verify_token'])) {   // catatan lama / baru: buat kode verifikasi saat pertama dibutuhkan
        try {
            db()->prepare('UPDATE training_records SET verify_token=? WHERE id=? AND verify_token IS NULL')->execute([bin2hex(random_bytes(16)), $id]);
            $r = trn_fetch('r.id = ?', [$id]);
        } catch (PDOException $e) { /* diproses permintaan lain */ }
    }
    return $r;
}
function trn_fetch_by_token(string $t): ?array
{
    return preg_match('/^[a-f0-9]{32}$/', $t) ? trn_fetch('r.verify_token = ?', [$t]) : null;
}

function trn_cert_no(array $r): string
{
    $n = trim((string)($r['certificate_no'] ?? ''));
    if ($n !== '') return $n;
    return sprintf('TRN-%s-%04d', substr((string)($r['training_date'] ?? date('Y-m-d')), 0, 4), (int)$r['id']);
}

/** Status keabsahan sertifikat: ['tone','label','headline','note'] */
function trn_validity(array $r): array
{
    if (($r['result'] ?? '') === 'Tidak Lulus')
        return ['tone' => 'red', 'label' => 'Tidak lulus', 'headline' => 'Peserta tidak lulus', 'note' => 'Peserta tercatat mengikuti pelatihan ini tetapi dinyatakan tidak lulus. Dokumen ini bukan sertifikat kelulusan.'];
    $exp = (string)($r['expiry_date'] ?? '');
    if ($exp !== '' && $exp < date('Y-m-d'))
        return ['tone' => 'amber', 'label' => 'Kedaluwarsa', 'headline' => 'Sertifikat kedaluwarsa', 'note' => 'Sertifikat ini asli, tetapi masa berlakunya berakhir pada ' . fdate($exp) . '. Pemegang perlu mengikuti pelatihan ulang.'];
    return ['tone' => 'green', 'label' => $exp !== '' ? 'Berlaku sampai ' . fdate($exp) : 'Berlaku (tanpa batas waktu)', 'headline' => 'Sertifikat terverifikasi',
        'note' => 'Sertifikat ini tercatat di sistem dan peserta dinyatakan lulus.'];
}

// ---------------------------------------------------------------- latar sertifikat

function trn_dir(): string { return dirname(__DIR__) . '/uploads/cert'; }
function trn_path(?string $filename): ?string
{
    return ($filename && preg_match('/^[a-f0-9]{32}\.jpg$/', $filename)) ? trn_dir() . '/' . $filename : null;
}
function trn_color_ok(?string $c): bool { return (bool)preg_match('/^#[0-9a-fA-F]{6}$/', (string)$c); }

/** Validasi gambar lalu potong tengah ke rasio A4 lanskap dan jadikan JPEG. [data, null] atau [null, pesan]. */
function trn_process_bg(string $tmp): array
{
    if (!is_file($tmp)) return [null, 'file tidak ditemukan'];
    if (filesize($tmp) > TRN_BG_MAX_BYTES) return [null, 'ukuran melebihi ' . (TRN_BG_MAX_BYTES / 1048576) . ' MB'];
    $info = @getimagesize($tmp);
    if (!$info) return [null, 'bukan file gambar yang valid'];
    $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
    if (defined('IMAGETYPE_WEBP')) $allowed[] = IMAGETYPE_WEBP;
    if (!in_array($info[2], $allowed, true)) return [null, 'format harus JPG, PNG, GIF, atau WebP'];
    if (!function_exists('imagecreatefromstring')) return [null, 'ekstensi GD PHP belum aktif'];
    if ($info[0] * $info[1] > 50000000) return [null, 'resolusi terlalu besar'];
    $img = @imagecreatefromstring((string)file_get_contents($tmp));
    if (!$img) return [null, 'gambar rusak atau tidak dapat dibaca'];
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $ex = @exif_read_data($tmp);
        $deg = [3 => 180, 6 => -90, 8 => 90][(int)($ex['Orientation'] ?? 1)] ?? 0;
        if ($deg) { $rot = imagerotate($img, $deg, 0); if ($rot) { imagedestroy($img); $img = $rot; } }
    }
    $w = imagesx($img); $h = imagesy($img);
    $ratio = TRN_BG_W / TRN_BG_H;
    if ($w / $h > $ratio) { $sh = $h; $sw = (int)round($h * $ratio); $sx = (int)(($w - $sw) / 2); $sy = 0; }
    else { $sw = $w; $sh = (int)round($w / $ratio); $sx = 0; $sy = (int)(($h - $sh) / 2); }
    $out = imagecreatetruecolor(TRN_BG_W, TRN_BG_H);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $img, 0, 0, $sx, $sy, TRN_BG_W, TRN_BG_H, max(1, $sw), max(1, $sh));
    ob_start(); imagejpeg($out, null, 85); $data = (string)ob_get_clean();
    imagedestroy($img); imagedestroy($out);
    return $data !== '' ? [$data, null] : [null, 'gagal memproses gambar'];
}

/** Simpan / hapus gambar latar satu pelatihan. Mengembalikan pesan galat atau null. */
function trn_set_bg(int $trainingId, ?array $file, bool $delete): ?string
{
    $s = db()->prepare('SELECT cert_bg_image FROM trainings WHERE id=?'); $s->execute([$trainingId]);
    $old = $s->fetchColumn();
    $old = $old === false ? null : (string)$old;
    $name = $old; $err = null;
    if ($file && $file['error'] === UPLOAD_ERR_OK) {
        [$data, $e] = trn_process_bg($file['tmp']);
        if ($e) $err = 'Gambar latar ditolak: ' . $e . '.';
        else {
            if (!is_dir(trn_dir())) @mkdir(trn_dir(), 0755, true);
            $new = bin2hex(random_bytes(16)) . '.jpg';
            if (@file_put_contents(trn_path($new), $data, LOCK_EX) === false) $err = 'Gambar latar tidak dapat disimpan (periksa izin tulis folder uploads/cert).';
            else $name = $new;
        }
    } elseif ($file && $file['error'] !== UPLOAD_ERR_OK) {
        $err = 'Gambar latar ' . capa_upload_error($file['error']) . '.';
    } elseif ($delete) $name = null;
    if ($name !== $old) {
        db()->prepare('UPDATE trainings SET cert_bg_image=? WHERE id=?')->execute([$name, $trainingId]);
        if ($old && ($p = trn_path($old)) && is_file($p)) @unlink($p);
    }
    return $err;
}

/** Simpan / hapus logo khusus satu pelatihan (JPEG berlatar putih, karena PDF hanya memuat JPEG). Mengembalikan pesan galat atau null. */
function trn_set_logo(int $trainingId, ?array $file, bool $delete): ?string
{
    $s = db()->prepare('SELECT cert_logo_image FROM trainings WHERE id=?'); $s->execute([$trainingId]);
    $old = $s->fetchColumn();
    $old = $old === false ? null : (string)$old;
    $name = $old; $err = null;
    if ($file && $file['error'] === UPLOAD_ERR_OK) {
        [, $jpg, $e] = brand_process_logo($file['tmp']);   // pemrosesan sama dengan menu Branding & Logo
        if ($e) $err = 'Logo ditolak: ' . $e . '.';
        else {
            if (!is_dir(trn_dir())) @mkdir(trn_dir(), 0755, true);
            $new = bin2hex(random_bytes(16));
            if (@file_put_contents(trn_dir() . '/' . $new . '.jpg', $jpg, LOCK_EX) === false) $err = 'Logo tidak dapat disimpan (periksa izin tulis folder uploads/cert).';
            else $name = $new;
        }
    } elseif ($file && $file['error'] !== UPLOAD_ERR_OK) {
        $err = 'Logo ' . capa_upload_error($file['error']) . '.';
    } elseif ($delete) $name = null;
    if ($name !== $old) {
        db()->prepare('UPDATE trainings SET cert_logo_image=? WHERE id=?')->execute([$name, $trainingId]);
        if ($old && ($p = trn_path($old . '.jpg')) && is_file($p)) @unlink($p);
    }
    return $err;
}

/** Berkas logo khusus (JPEG) bila ada dan terbaca, selain itu null → sertifikat memakai logo dari Branding & Logo. */
function trn_logo_data(array $r): ?string
{
    $t = (string)($r['cert_logo_image'] ?? '');
    $p = preg_match('/^[a-f0-9]{32}$/', $t) ? trn_path($t . '.jpg') : null;
    $d = $p && is_file($p) ? @file_get_contents($p) : false;
    return $d !== false && $d !== '' ? $d : null;
}

/** Gambar mark logo di kepala sertifikat sesuai letak & ukuran yang diatur Admin. */
function trn_draw_logo(SimplePdf $p, array $r, float $W, float $cx): void
{
    $pos = (string)($r['cert_logo_pos'] ?? 'Tengah');
    if ($pos === 'Sembunyikan') return;
    $s = TRN_LOGO_SIZE[(string)($r['cert_logo_size'] ?? 'Sedang')] ?? TRN_LOGO_SIZE['Sedang'];
    $x = $pos === 'Kiri' ? 52.0 : ($pos === 'Kanan' ? $W - 52.0 - $s : $cx - $s / 2);
    $y = 52.0;
    if (($d = trn_logo_data($r)) !== null) {
        $p->rect($x, $y, $s, $s, '#ffffff');
        if ($p->imageFit($d, $x + $s * .08, $y + $s * .08, $s * .84, $s * .84)) return;
    }
    brand_pdf_mark($p, $x, $y, $s, '#0f766e');   // bawaan: mengikuti menu Branding & Logo
}

/** Teks sertifikat gelap? (Otomatis: latar gambar = gelap; latar warna = menurut kecerahan warna) */
function trn_text_dark(array $r): bool
{
    $m = (string)($r['cert_text'] ?? 'Otomatis');
    if ($m === 'Gelap') return true;
    if ($m === 'Terang') return false;
    $hasImg = !empty($r['cert_bg_image']) && ($p = trn_path($r['cert_bg_image'])) && is_file($p);
    if ($hasImg || !trn_color_ok($r['cert_bg_color'] ?? null)) return true;
    $c = ltrim((string)$r['cert_bg_color'], '#');
    $lum = (0.299 * hexdec(substr($c, 0, 2)) + 0.587 * hexdec(substr($c, 2, 2)) + 0.114 * hexdec(substr($c, 4, 2))) / 255;
    return $lum >= 0.55;
}

// ---------------------------------------------------------------- penandatangan sertifikat (diatur di aplikasi, bukan .env)

const TRN_SIGNER_KEY = 'cert_signer_user';

/** Akun HSE Manager aktif yang dapat dipilih sebagai pengesah sertifikat */
function trn_signer_candidates(): array
{
    try {
        return db()->query("SELECT u.id, u.name, u.email, e.position FROM users u LEFT JOIN employees e ON e.id = u.employee_id
            WHERE u.role = 'hse_manager' AND u.is_active = 'Aktif' AND u.deleted_at IS NULL AND u.name IS NOT NULL AND u.name <> ''
            ORDER BY u.name, u.id")->fetchAll();
    } catch (Throwable $e) { return []; }
}

/** ID akun yang dipilih admin / HSE Manager; 0 = otomatis (HSE Manager aktif dengan id terkecil) */
function trn_signer_setting(): int
{
    try {
        $s = db()->prepare('SELECT v FROM app_settings WHERE k = ?'); $s->execute([TRN_SIGNER_KEY]);
        return max(0, (int)$s->fetchColumn());
    } catch (Throwable $e) { return 0; }
}

/** Nama HSE Manager yang tercetak di sertifikat: akun pilihan di Pelatihan > Penandatangan Sertifikat bila masih HSE Manager aktif; selain itu otomatis akun HSE Manager aktif dengan id terkecil. */
function trn_signer_name(): string
{
    $c = trn_signer_candidates();
    if (!$c) return '';
    $pick = trn_signer_setting();
    if ($pick > 0) foreach ($c as $r) if ((int)$r['id'] === $pick) return trim((string)$r['name']);
    usort($c, fn($a, $b) => (int)$a['id'] <=> (int)$b['id']);
    return trim((string)$c[0]['name']);
}

/** Simpan pilihan penandatangan (0 = otomatis). [ok, pesan]. Perubahan dicatat di Jejak Audit. */
function trn_signer_save(int $userId): array
{
    $c = trn_signer_candidates(); $names = [];
    foreach ($c as $r) $names[(int)$r['id']] = (string)$r['name'];
    if ($userId !== 0 && !isset($names[$userId])) return [false, 'Akun yang dipilih bukan HSE Manager aktif.'];
    if (!brand_ensure_table()) return [false, 'Tabel pengaturan (app_settings) belum ada dan tidak dapat dibuat. Jalankan migrate_branding.sql di phpMyAdmin.'];
    $old = trn_signer_setting();
    if ($old === $userId) return [true, 'Tidak ada perubahan.'];
    db()->prepare('INSERT INTO app_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([TRN_SIGNER_KEY, (string)$userId]);
    $lbl = fn(int $i) => $i === 0 ? 'Otomatis' : ($names[$i] ?? ('akun #' . $i));
    audit_log('update', 'app_settings', null, 'Penandatangan Sertifikat', 'Pengesah sertifikat pelatihan diubah', ['signer' => ['label' => 'HSE Manager pengesah', 'old' => $lbl($old), 'new' => $lbl($userId)]]);
    return [true, 'Penandatangan sertifikat disimpan.'];
}

// ---------------------------------------------------------------- PDF sertifikat (A4 lanskap)

function trn_build_pdf(array $r, string $printedBy): string
{
    $p = new SimplePdf(); $p->landscape = true;
    $W = SimplePdf::H; $H = SimplePdf::W; $cx = $W / 2;
    $dark = trn_text_dark($r);
    $ink = $dark ? '#10302c' : '#ffffff'; $mut = $dark ? '#4d625e' : '#e6f0ee'; $acc = $dark ? '#0f766e' : '#ffffff';
    $pass = ($r['result'] ?? '') !== 'Tidak Lulus';

    // latar
    $bgFile = !empty($r['cert_bg_image']) ? trn_path($r['cert_bg_image']) : null;
    $img = $bgFile && is_file($bgFile) ? @file_get_contents($bgFile) : false;
    if ($img !== false && $img !== '' && $p->imageFit($img, 0, 0, $W, $H)) {
        // gambar penuh; tanpa bingkai agar desain admin tidak tertutup
    } else {
        $p->rect(0, 0, $W, $H, trn_color_ok($r['cert_bg_color'] ?? null) ? (string)$r['cert_bg_color'] : '#ffffff');
        $p->rect(24, 24, $W - 48, $H - 48, null, $acc, 1.6);
        $p->rect(32, 32, $W - 64, $H - 64, null, $acc, .5);
    }

    // kepala
    trn_draw_logo($p, $r, $W, $cx);
    $p->text($cx, 106, mb_strtoupper(brand_company()), 10, true, $ink, 1.8, 'c');
    $p->text($cx, 156, $pass ? 'SERTIFIKAT PELATIHAN' : 'KETERANGAN PELATIHAN', 28, true, $acc, 3, 'c');
    $p->text($cx, 182, $pass ? 'Diberikan kepada' : 'Dicatat atas nama', 11, false, $mut, 0, 'c');

    // nama peserta
    $name = (string)($r['emp_name'] ?: '—'); $fs = 30.0;
    while ($fs > 16 && $p->width($name, $fs, true) > $W - 180) $fs -= 1;
    $p->text($cx, 226, $name, $fs, true, $ink, 0, 'c');
    $p->line($cx - 180, 238, $cx + 180, 238, $acc, .8);
    $who = array_filter([trim((string)$r['nik']) !== '' ? 'NIK ' . $r['nik'] : '', (string)$r['emp_pos'], (string)$r['emp_dept']]);
    if ($who) $p->text($cx, 256, implode('  ·  ', $who), 9.5, false, $mut, 0, 'c');

    // pelatihan
    $p->text($cx, 288, $pass ? 'telah mengikuti pelatihan dan dinyatakan LULUS' : 'telah mengikuti pelatihan dengan hasil TIDAK LULUS', 11, false, $mut, 0, 'c');
    $y = 322;
    foreach (array_slice($p->wrap((string)($r['t_title'] ?: '—'), $W - 200, 21, true), 0, 2) as $l) { $p->text($cx, $y, $l, 21, true, $ink, 0, 'c'); $y += 26; }
    $meta = array_filter([(string)$r['t_cat'], (string)$r['t_provider'], $r['t_duration'] ? $r['t_duration'] . ' jam' : '']);
    if ($meta) { $p->text($cx, $y + 2, implode('  ·  ', $meta), 9.5, false, $mut, 0, 'c'); $y += 18; }
    $det = ['Tanggal ' . fdate($r['training_date'])];
    if ($r['score'] !== null && $r['score'] !== '') $det[] = 'Nilai ' . $r['score'];
    if (!empty($r['expiry_date'])) $det[] = 'Berlaku sampai ' . fdate($r['expiry_date']) . ($pass && $r['expiry_date'] < date('Y-m-d') ? ' (kedaluwarsa)' : '');
    $p->text($cx, $y + 4, implode('  ·  ', $det), 10, true, $ink, 0, 'c');

    // QR + nomor
    $url = trn_verify_url((string)$r['verify_token']);
    $p->rect(52, 418, 108, 108, '#ffffff', '#cfdad7');
    $p->qr(QrCode::matrix($url), 60, 426, 92);
    $p->text(106, 540, 'PINDAI UNTUK VERIFIKASI', 6.5, true, $ink, .9, 'c');
    $p->text(176, 438, 'NO. SERTIFIKAT', 6.5, true, $mut, .9);
    $p->text(176, 453, trn_cert_no($r), 11, true, $ink);
    $yy = 472;
    foreach ($p->wrap('Keaslian dapat diperiksa tanpa login lewat QR atau tautan berikut:', 250, 7) as $l) { $p->text(176, $yy, $l, 7, false, $mut); $yy += 9; }
    foreach ($p->wrap($url, 250, 6) as $l) { $p->text(176, $yy + 1, $l, 6, false, $mut); $yy += 8; }

    // pengesahan
    $sx = $W - 190;
    $p->text($sx, 438, 'Disahkan oleh,', 9, false, $mut, 0, 'c');
    $p->line($sx - 80, 500, $sx + 80, 500, $acc, .8);
    $sn = trn_signer_name(); $sfs = 10.5;
    while ($sfs > 7 && $p->width($sn, $sfs, true) > 170) $sfs -= .5;
    if ($sn !== '') $p->text($sx, 514, $sn, $sfs, true, $ink, 0, 'c');
    $p->text($sx, $sn !== '' ? 527 : 514, 'HSE Manager', $sn !== '' ? 8.5 : 10, $sn === '', $sn !== '' ? $mut : $ink, 0, 'c');
    $p->text($sx, $sn !== '' ? 539 : 527, brand_company(), 7.5, false, $mut, 0, 'c');

    $p->text($cx, 575, 'Dicetak oleh ' . $printedBy . ' · ' . fdate(date('Y-m-d')) . ' ' . date('H.i'), 6.5, false, $mut, 0, 'c');
    return $p->output('Sertifikat ' . trn_cert_no($r));
}

/** Kirim gambar latar / logo ke browser (admin saja; untuk pratinjau pada form pelatihan) */
function trn_send_bg(?string $filename): void
{
    $path = trn_path($filename);
    if (!$path || !is_file($path)) { http_response_code(404); exit('Gambar tidak ditemukan.'); }
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}
