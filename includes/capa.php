<?php
require_once __DIR__ . '/pdf.php';

const CAPA_KINDS = ['Sebelum', 'Sesudah'];
const CAPA_MAX_BYTES = 12 * 1024 * 1024;   // batas per file sebelum diperkecil
const CAPA_MAX_SIDE = 1600;                // sisi terpanjang foto tersimpan (px)
const CAPA_MAX_PHOTOS = 20;                // maksimum foto per CAPA

/** Tabel capa_photos sudah ada? (instalasi lama harus menjalankan migrate_capa.sql) */
function capa_ready(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try { db()->query('SELECT 1 FROM capa_photos LIMIT 1'); $ok = true; } catch (Throwable $e) { $ok = false; }
    return $ok;
}
function capa_require_ready(): void
{
    if (!capa_ready()) {
        http_response_code(500);
        exit('Database belum dimigrasi untuk fitur foto CAPA. Jalankan migrate_capa.sql di phpMyAdmin (lihat README).');
    }
}

/** Kolom tautan inspeksi pada tabel capa sudah ada? (migrate_inspeksi.sql) */
function capa_has_insp(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try { db()->query('SELECT inspection_id, equipment_id FROM capa LIMIT 1'); $ok = true; } catch (Throwable $e) { $ok = false; }
    return $ok;
}

function capa_dir(): string { return dirname(__DIR__) . '/uploads/capa'; }
function capa_path(string $filename): ?string
{
    return preg_match('/^[a-f0-9]{32}\.jpg$/', $filename) ? capa_dir() . '/' . $filename : null;
}

/** Satu CAPA beserta data PIC dan insiden terkait */
function capa_fetch(int $id): ?array
{
    $x = capa_has_insp() ? ', ai.code AS insp_code, eq.code AS eq_code, eq.name AS eq_name' : '';
    $j = capa_has_insp() ? ' LEFT JOIN asset_inspections ai ON ai.id = c.inspection_id LEFT JOIN equipment eq ON eq.id = c.equipment_id' : '';
    if (function_exists('cft_ready') && cft_ready()) {   // Temuan Audit terkait (capa_temuan.php)
        $x .= ', f.code AS fnd_code, f.clause AS fnd_clause, f.grade AS fnd_grade, f.status AS fnd_status, f.description AS fnd_desc, au.code AS fnd_audit';
        $j .= ' LEFT JOIN findings f ON f.id = c.finding_id LEFT JOIN audits au ON au.id = f.audit_id';
    }
    $s = db()->prepare("SELECT c.*, i.code AS inc_code, i.location AS inc_loc, i.description AS inc_desc,
            e.nik AS pic_nik, e.name AS pic_name, e.position AS pic_pos, d.name AS pic_dept$x
        FROM capa c
        LEFT JOIN incidents i ON i.id = c.incident_id$j
        LEFT JOIN employees e ON e.id = c.pic_id
        LEFT JOIN departments d ON d.id = e.department_id
        WHERE c.id = ? AND c.deleted_at IS NULL LIMIT 1");
    $s->execute([$id]);
    return $s->fetch() ?: null;
}
function capa_photos(int $capaId): array
{
    $s = db()->prepare("SELECT * FROM capa_photos WHERE capa_id = ? AND deleted_at IS NULL ORDER BY (kind = 'Sebelum') DESC, id");
    $s->execute([$capaId]);
    return $s->fetchAll();
}
function capa_photo_counts(): array
{
    $o = [];
    foreach (db()->query('SELECT capa_id, COUNT(*) n FROM capa_photos WHERE deleted_at IS NULL GROUP BY capa_id') as $r) $o[(int)$r['capa_id']] = (int)$r['n'];
    return $o;
}
function capa_filenames(int $capaId): array
{
    $s = db()->prepare('SELECT filename FROM capa_photos WHERE capa_id = ? AND deleted_at IS NULL');
    $s->execute([$capaId]);
    return array_column($s->fetchAll(), 'filename');
}
function capa_unlink(array $filenames): void
{
    foreach ($filenames as $f) { $p = capa_path((string)$f); if ($p && is_file($p)) @unlink($p); }
}

/** Status tampilan CAPA: label, nada warna, catatan keterlambatan */
function capa_state(array $r): array
{
    $today = date('Y-m-d'); $st = $r['status'] ?? '';
    if ($st === 'Selesai' || !empty($r['completed_date'])) {
        $note = 'Diselesaikan pada ' . fdate($r['completed_date']) . '.';
        if (!empty($r['due_date']) && !empty($r['completed_date']) && $r['completed_date'] > $r['due_date']) $note .= ' Melewati target ' . fdate($r['due_date']) . '.';
        return ['tone' => 'green', 'label' => 'Selesai', 'note' => $note, 'late' => 0];
    }
    if (!empty($r['due_date']) && $r['due_date'] < $today) {
        $d = (int)floor((strtotime($today) - strtotime($r['due_date'])) / 86400);
        return ['tone' => 'red', 'label' => 'Terlambat', 'note' => 'Lewat target ' . $d . ' hari (target ' . fdate($r['due_date']) . ').', 'late' => $d];
    }
    $tone = $st === 'Progress' ? 'amber' : 'gray';
    return ['tone' => $tone, 'label' => $st ?: 'Open', 'note' => !empty($r['due_date']) ? 'Target selesai ' . fdate($r['due_date']) . '.' : '', 'late' => 0];
}

// ---------------------------------------------------------------- unggah foto

/** Ratakan $_FILES['nama'][] menjadi daftar file (file kosong dilewati) */
function capa_files(string $field): array
{
    if (empty($_FILES[$field])) return [];
    $f = $_FILES[$field]; $out = [];
    if (!is_array($f['name'])) $f = array_map(fn($v) => [$v], $f);
    foreach ($f['name'] as $i => $n) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['name' => (string)$n, 'tmp' => $f['tmp_name'][$i], 'error' => (int)$f['error'][$i], 'size' => (int)$f['size'][$i]];
    }
    return $out;
}
function capa_upload_error(int $code): string
{
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) return 'melebihi batas ukuran unggah server (' . ini_get('upload_max_filesize') . ')';
    if ($code === UPLOAD_ERR_PARTIAL) return 'terunggah sebagian, coba lagi';
    return 'gagal diunggah (kode ' . $code . ')';
}

/**
 * Validasi gambar lalu ubah menjadi JPEG (EXIF diputar sesuai orientasi, metadata dibuang, diperkecil).
 * Mengembalikan [data JPEG, null] atau [null, pesan kesalahan].
 */
function capa_process_image(string $tmp): array
{
    if (!is_file($tmp)) return [null, 'file tidak ditemukan'];
    if (filesize($tmp) > CAPA_MAX_BYTES) return [null, 'ukuran melebihi ' . (CAPA_MAX_BYTES / 1048576) . ' MB'];
    $info = @getimagesize($tmp);
    if (!$info) return [null, 'bukan file gambar yang valid'];
    $type = $info[2];
    $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
    if (defined('IMAGETYPE_WEBP')) $allowed[] = IMAGETYPE_WEBP;
    if (!in_array($type, $allowed, true)) return [null, 'format harus JPG, PNG, GIF, atau WebP'];

    $raw = file_get_contents($tmp);
    if (!function_exists('imagecreatefromstring')) { // tanpa GD: hanya JPEG yang bisa dipakai apa adanya
        if ($type !== IMAGETYPE_JPEG) return [null, 'ekstensi GD PHP belum aktif, hanya JPG yang diterima'];
        if (!SimplePdf::jpegInfo($raw)) return [null, 'JPG tidak didukung (mode warna CMYK)'];
        return [$raw, null];
    }
    if ($info[0] * $info[1] > 50000000) return [null, 'resolusi terlalu besar'];
    $img = @imagecreatefromstring($raw);
    if (!$img) return [null, 'gambar rusak atau tidak dapat dibaca'];

    if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $ex = @exif_read_data($tmp);
        $deg = [3 => 180, 6 => -90, 8 => 90][(int)($ex['Orientation'] ?? 1)] ?? 0;
        if ($deg) { $rot = imagerotate($img, $deg, 0); if ($rot) { imagedestroy($img); $img = $rot; } }
    }
    $w = imagesx($img); $h = imagesy($img);
    $sc = min(1, CAPA_MAX_SIDE / max($w, $h));
    $nw = max(1, (int)round($w * $sc)); $nh = max(1, (int)round($h * $sc));
    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // latar putih untuk PNG transparan
    imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    ob_start(); imagejpeg($out, null, 82); $data = (string)ob_get_clean();
    imagedestroy($img); imagedestroy($out);
    return $data !== '' ? [$data, null] : [null, 'gagal memproses gambar'];
}

/** Simpan sekumpulan file ke satu CAPA. Mengembalikan [jumlah tersimpan, daftar pesan kesalahan]. */
function capa_save_uploads(int $capaId, string $kind, array $files, string $caption, string $by): array
{
    $saved = 0; $errs = []; $names = [];
    if (!in_array($kind, CAPA_KINDS, true)) return [0, ['jenis foto tidak valid']];
    $dir = capa_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return [0, ['folder uploads/capa tidak dapat dibuat, periksa izin tulis']];
    $have = count(capa_photos($capaId));
    $ins = db()->prepare('INSERT INTO capa_photos (capa_id, kind, filename, orig_name, caption, uploaded_by) VALUES (?,?,?,?,?,?)');
    foreach ($files as $f) {
        $nm = mb_strimwidth($f['name'], 0, 60, '…');
        if ($f['error'] !== UPLOAD_ERR_OK) { $errs[] = $nm . ': ' . capa_upload_error($f['error']); continue; }
        if ($have + $saved >= CAPA_MAX_PHOTOS) { $errs[] = 'maksimum ' . CAPA_MAX_PHOTOS . ' foto per CAPA, sisanya dilewati'; break; }
        if (!is_uploaded_file($f['tmp'])) { $errs[] = $nm . ': bukan file unggahan yang sah'; continue; }
        [$data, $err] = capa_process_image($f['tmp']);
        if ($err) { $errs[] = $nm . ': ' . $err; continue; }
        $fn = bin2hex(random_bytes(16)) . '.jpg';
        if (@file_put_contents($dir . '/' . $fn, $data) === false) { $errs[] = $nm . ': gagal menulis file'; continue; }
        $ins->execute([$capaId, $kind, $fn, mb_substr($f['name'], 0, 190), $caption !== '' ? mb_substr($caption, 0, 255) : null, mb_substr($by, 0, 190)]);
        $saved++; $names[] = mb_substr($f['name'], 0, 80);
    }
    if ($saved) audit_log('photo_add', 'capa', $capaId, audit_code_of('capa', $capaId), $saved . ' foto "' . $kind . '" diunggah', ['files' => ['label' => 'Berkas', 'new' => implode(', ', $names)]]);
    return [$saved, $errs];
}
/** Hapus lunak foto (opsional dibatasi ke satu CAPA): baris ditandai dihapus, berkas tetap di server agar dapat dipulihkan */
function capa_delete_photos(array $ids, ?int $capaId = null): int
{
    $n = 0; $names = []; $owner = $capaId;
    [$at, $by] = audit_del_params();
    foreach ($ids as $pid) {
        $pid = (int)$pid; if ($pid <= 0) continue;
        $s = db()->prepare('SELECT orig_name, capa_id FROM capa_photos WHERE id = ? AND deleted_at IS NULL' . ($capaId ? ' AND capa_id = ?' : ''));
        $s->execute($capaId ? [$pid, $capaId] : [$pid]);
        $row = $s->fetch();
        if (!$row) continue;
        db()->prepare('UPDATE capa_photos SET deleted_at = ?, deleted_by = ? WHERE id = ? AND deleted_at IS NULL')->execute([$at, $by, $pid]);
        $n++; $names[] = (string)$row['orig_name']; $owner = $owner ?: (int)$row['capa_id'];
    }
    if ($n && $owner) audit_log('photo_delete', 'capa', $owner, audit_code_of('capa', $owner), $n . ' foto dihapus (dapat dipulihkan dari Data Terhapus)', ['files' => ['label' => 'Berkas', 'old' => implode(', ', $names)]]);
    return $n;
}
/** Dipanggil dari module.php setelah CAPA tersimpan: hapus foto terpilih lalu simpan unggahan baru */
function capa_after_save(int $id, array $delIds, array $upBefore, array $upAfter): array
{
    $warn = [];
    if ($delIds) capa_delete_photos($delIds, $id);
    $by = user()['name'] ?? '';
    foreach ([['Sebelum', $upBefore], ['Sesudah', $upAfter]] as [$k, $files]) {
        if (!$files) continue;
        [, $errs] = capa_save_uploads($id, $k, $files, '', $by);
        foreach ($errs as $e) $warn[] = $e;
    }
    return $warn;
}

// ---------------------------------------------------------------- PDF

/** Bangun PDF laporan CAPA (A4, beberapa halaman bila foto banyak). Mengembalikan isi file PDF. */
function capa_build_pdf(array $r, array $photos, string $printedBy): string
{
    $TEAL = '#0f766e'; $INK = '#10302c'; $MUT = '#6b7f7b'; $LINE = '#e3eae8';
    $TONE = ['green' => '#0f766e', 'amber' => '#b7791f', 'red' => '#dc2626', 'gray' => '#5b706c'];
    $st = capa_state($r); $tone = $TONE[$st['tone']];
    $code = (string)$r['code'];
    $p = new SimplePdf();
    $LIMIT = 792.0;

    // header halaman pertama
    $p->rect(0, 0, SimplePdf::W, 120, $TEAL);
    brand_pdf_mark($p, 40, 28, 34, $TEAL);
    $p->text(86, 42, mb_strtoupper(brand_company()), 11, true, '#ffffff', 1.6);
    $p->text(86, 55, mb_strtoupper(brand()['system']), 7, false, '#a7ddd5', 1.6);
    $p->text(555, 40, 'NOMOR CAPA', 7, true, '#a7ddd5', 1.4, 'r');
    $p->text(555, 58, $code, 15, true, '#ffffff', 0, 'r');
    $p->text(40, 96, 'Tindakan Korektif', 24, true, '#ffffff');
    $p->text(40, 111, 'CORRECTIVE & PREVENTIVE ACTION (CAPA)', 8, true, '#a7ddd5', 1.6);
    $pw = $p->width($st['label'], 9, true) + 36;
    $p->rect(555 - $pw, 88, $pw, 24, '#ffffff'); $p->rect(555 - $pw + 11, 97.5, 6, 6, $tone);
    $p->text(555 - $pw + 23, 104, $st['label'], 9, true, $tone);

    // halaman lanjutan: pita tipis
    $newPage = function () use ($p, $TEAL, $code): float {
        $p->addPage();
        $p->rect(0, 0, SimplePdf::W, 34, $TEAL);
        $p->text(40, 21, mb_strtoupper(brand_company()) . ' · LAPORAN CAPA (LANJUTAN)', 8, true, '#ffffff', 1.2);
        $p->text(555, 21, $code, 9, true, '#ffffff', 0, 'r');
        return 62;
    };
    $need = function (float $y, float $h) use ($newPage, $LIMIT): float { return ($y + $h <= $LIMIT) ? $y : $newPage(); };
    $section = function (string $title, float $y) use ($p, $TEAL, $LINE): float {
        $p->text(40, $y, $title, 7.5, true, $TEAL, 1.4); $p->line(40, $y + 7, 555, $y + 7, $LINE); return $y + 22;
    };

    // informasi
    $pic = $r['pic_name'] ? (($r['pic_nik'] ? $r['pic_nik'] . ' - ' : '') . $r['pic_name']) : '—';
    $picSub = implode(' · ', array_filter([$r['pic_pos'] ?? '', $r['pic_dept'] ?? '']));
    if ($r['pic_name'] && $picSub) $pic .= "\n" . $picSub;
    $inc = $r['inc_code'] ? $r['inc_code'] . ($r['inc_loc'] ? ' · ' . $r['inc_loc'] : '') : '—';
    $statusTxt = $st['label'] . ($st['note'] ? "\n" . $st['note'] : '');
    $rows = [
        ['Sumber', (string)($r['source'] ?: '—')], ['Insiden terkait', $inc],
        ['Temuan audit', !empty($r['fnd_code']) ? $r['fnd_code'] . ' · ' . implode(' · ', array_filter([$r['fnd_grade'], $r['fnd_clause'] ? 'Klausul ' . $r['fnd_clause'] : '', $r['fnd_audit']])) . "\nStatus temuan: " . $r['fnd_status'] : '—'],
        ['Inspeksi / aset', !empty($r['insp_code']) ? $r['insp_code'] . ' · ' . trim(($r['eq_code'] ?? '') . ' ' . ($r['eq_name'] ?? '')) : '—'], ['PIC', $pic],
        ['Target selesai', fdate($r['due_date'])], ['Tanggal selesai', fdate($r['completed_date'])], ['Status', $statusTxt],
    ];
    $y = 148;
    $p->text(40, $y, 'INFORMASI CAPA', 7.5, true, $TEAL, 1.4); $p->line(40, $y + 7, 555, $y + 7, $LINE);
    $y += 26;
    foreach ($rows as [$lbl, $val]) {
        $lines = $p->wrap($val, 385, 10);
        $y = $need($y, count($lines) * 13 + 12);
        $p->text(40, $y, mb_strtoupper($lbl), 7, true, $MUT, .6);
        foreach ($lines as $i => $l) $p->text(170, $y + $i * 13, $l, 10, $i === 0 && $lbl === 'Status', $i === 0 && $lbl === 'Status' ? $tone : $INK);
        $y += count($lines) * 13 + 9; $p->line(40, $y - 5.5, 555, $y - 5.5, '#eef3f2');
    }
    $y += 12;

    // uraian tindakan
    $y = $need($y, 60);
    $y = $section('TINDAKAN KOREKTIF', $y);
    foreach ($p->wrap((string)$r['action'], 515, 10) as $l) { $y = $need($y, 16); $p->text(40, $y, $l, 10, false, $INK); $y += 14; }
    if (!empty($r['fnd_desc'])) {
        $y += 10; $y = $need($y, 60);
        $y = $section('URAIAN TEMUAN AUDIT TERKAIT', $y);
        foreach (array_slice($p->wrap((string)$r['fnd_desc'], 515, 9), 0, 8) as $l) { $y = $need($y, 14); $p->text(40, $y, $l, 9, false, $MUT); $y += 12.5; }
    }
    if (!empty($r['inc_desc'])) {
        $y += 10; $y = $need($y, 60);
        $y = $section('URAIAN INSIDEN TERKAIT', $y);
        foreach (array_slice($p->wrap((string)$r['inc_desc'], 515, 9), 0, 8) as $l) { $y = $need($y, 14); $p->text(40, $y, $l, 9, false, $MUT); $y += 12.5; }
    }
    $y += 16;

    // dokumentasi foto
    $colW = 250.0; $gap = 15.0; $boxH = 168.0; $capH = 40.0; $cellH = $boxH + $capH;
    $y = $need($y, 40 + $cellH);
    $y = $section('DOKUMENTASI FOTO', $y);
    if (!$photos) {
        $p->rect(40, $y - 8, 515, 34, '#fbf0de', '#f1dfba');
        $p->text(52, $y + 12, 'Belum ada foto yang dilampirkan pada CAPA ini.', 9.5, true, '#8a5a0b');
        $y += 46;
    } else {
        $groups = ['Sebelum' => [], 'Sesudah' => []];
        foreach ($photos as $ph) $groups[$ph['kind'] === 'Sesudah' ? 'Sesudah' : 'Sebelum'][] = $ph;
        $titles = ['Sebelum' => 'SEBELUM · KONDISI TEMUAN', 'Sesudah' => 'SESUDAH · BUKTI PENYELESAIAN'];
        foreach ($groups as $kind => $list) {
            if (!$list) continue;
            $y = $need($y, 22 + $cellH);
            $p->rect(40, $y - 9, 4, 12, $kind === 'Sesudah' ? '#16a34a' : '#c98324');
            $p->text(50, $y, $titles[$kind] . '  (' . count($list) . ' foto)', 8.5, true, $INK, .6);
            $y += 14;
            foreach ($list as $i => $ph) {
                $col = $i % 2;
                if ($col === 0) { $y = $need($y, $cellH + 10); $rowY = $y; }
                $x = 40 + $col * ($colW + $gap);
                $p->rect($x, $rowY, $colW, $cellH, '#ffffff', $LINE, .8);
                $p->rect($x + .4, $rowY + .4, $colW - .8, $boxH - .8, '#f3f6f5');
                $path = capa_path((string)$ph['filename']);
                $data = $path && is_file($path) ? (string)file_get_contents($path) : '';
                if (!$data || !$p->imageFit($data, $x + 4, $rowY + 4, $colW - 8, $boxH - 8))
                    $p->text($x + $colW / 2, $rowY + $boxH / 2, 'Foto tidak dapat dimuat', 8.5, false, $MUT, 0, 'c');
                $p->line($x, $rowY + $boxH, $x + $colW, $rowY + $boxH, $LINE, .8);
                $p->text($x + 8, $rowY + $boxH + 13, mb_strtoupper($kind) . ' · FOTO ' . ($i + 1), 7, true, $TEAL, .8);
                $cap = trim((string)($ph['caption'] ?? ''));
                if ($cap !== '') foreach (array_slice($p->wrap($cap, $colW - 16, 8.5), 0, 2) as $k => $l) $p->text($x + 8, $rowY + $boxH + 25 + $k * 10.5, $l, 8.5, false, $INK);
                else $p->text($x + 8, $rowY + $boxH + 25, fdate(substr((string)$ph['created_at'], 0, 10)), 8, false, $MUT);
                if ($col === 1 || $i === count($list) - 1) $y = $rowY + $cellH + 10;
            }
            $y += 6;
        }
    }

    // pengesahan: alur persetujuan 4 tahap dengan stempel tanda tangan digital
    $ap = approval_state_for('capa', (int)$r['id'], $r);
    $y += 4;
    $y = $need($y, 22 + APPROVAL_PDF_H);
    $y = $section('PERSETUJUAN', $y);
    approval_pdf_boxes($p, $y - 4, $ap, [1 => (string)$r['pic_name']]);

    // footer semua halaman
    $n = $p->pageCount();
    for ($i = 0; $i < $n; $i++) {
        $p->setPage($i);
        $p->line(40, 805, 555, 805, $LINE);
        $p->text(40, 820, 'Dicetak oleh ' . $printedBy . ' · ' . fdate(date('Y-m-d')) . ' ' . date('H.i'), 7, false, $MUT);
        $p->text(555, 820, $code . ' · Halaman ' . ($i + 1) . ' dari ' . $n, 7, false, $MUT, 0, 'r');
    }
    return $p->output($code);
}
