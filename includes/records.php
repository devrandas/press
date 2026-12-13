<?php
/**
 * Foto dokumentasi, cetak, dan PDF untuk Laporan Insiden (incident) dan Investigasi / RCA (investigation).
 * Memakai ulang pemrosesan gambar dan penulis PDF dari capa.php / pdf.php.
 */
require_once __DIR__ . '/capa.php';

const REC_MAX_PHOTOS = 20;   // maksimum foto per laporan

/** Kolom koordinat pada incidents dibuat otomatis (atau jalankan migrate_lokasi.sql bila user MySQL tak punya hak ALTER) */
function geo_ensure_schema(): bool
{
    if (!empty($_SESSION['_geo_schema_v1'])) return true;
    try {
        $pdo = db();
        $n = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='incidents' AND COLUMN_NAME IN ('latitude','longitude','geo_accuracy','geo_source')")->fetchColumn();
        if ($n < 4) {
            foreach (['latitude' => 'DECIMAL(10,7) NULL', 'longitude' => 'DECIMAL(10,7) NULL', 'geo_accuracy' => 'INT NULL', 'geo_source' => 'VARCHAR(10) NULL'] as $col => $def) {
                $h = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='incidents' AND COLUMN_NAME='$col'")->fetchColumn();
                if (!$h) { try { $pdo->exec("ALTER TABLE `incidents` ADD COLUMN `$col` $def"); } catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; } }
            }
        }
        $_SESSION['_geo_schema_v1'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES geo schema: ' . $e->getMessage());
        return false;
    }
}
function geo_num(float $v): string { return number_format($v, 6, '.', ''); }
function geo_maps_url($lat, $lng): string { return 'https://www.google.com/maps?q=' . geo_num((float)$lat) . ',' . geo_num((float)$lng); }
function geo_embed_url($lat, $lng): string { return 'https://www.google.com/maps?q=' . geo_num((float)$lat) . ',' . geo_num((float)$lng) . '&z=18&output=embed'; }
/** Ringkasan koordinat sebuah baris incidents, atau '' bila belum ada */
function geo_text(array $r): string
{
    if (!isset($r['latitude'], $r['longitude']) || $r['latitude'] === '' || $r['longitude'] === '') return '';
    $t = geo_num((float)$r['latitude']) . ', ' . geo_num((float)$r['longitude']);
    if (!empty($r['geo_accuracy'])) $t .= ' (±' . (int)$r['geo_accuracy'] . ' m)';
    elseif (($r['geo_source'] ?? '') === 'manual') $t .= ' (dipilih manual di peta)';
    return $t;
}


/** Definisi dua jenis laporan */
function rec_def(string $e): ?array
{
    static $d = [
        'incident' => [
            'table' => 'incidents', 'module' => 'incidents', 'date' => 'incident_date',
            'label' => 'Laporan Insiden', 'eyebrow' => 'MANAJEMEN INSIDEN · LAPORAN INSIDEN',
            'kinds' => ['Lokasi Kejadian', 'Kondisi / Dampak', 'Tindakan Segera'],
        ],
        'investigation' => [
            'table' => 'investigations', 'module' => 'investigations', 'date' => 'inv_date',
            'label' => 'Investigasi / RCA', 'eyebrow' => 'MANAJEMEN INSIDEN · INVESTIGASI / RCA',
            'kinds' => ['Bukti Lapangan', 'Diagram RCA', 'Akar Penyebab'],
        ],
    ];
    return $d[$e] ?? null;
}
function rec_entity_for_table(string $t): ?string
{
    foreach (['incident' => 'incidents', 'investigation' => 'investigations'] as $e => $tb) if ($tb === $t) return $e;
    return null;
}

/** Tabel record_photos sudah ada? (instalasi lama harus menjalankan migrate_records.sql) */
function rec_ready(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try { db()->query('SELECT 1 FROM record_photos LIMIT 1'); $ok = true; } catch (Throwable $e) { $ok = false; }
    return $ok;
}
function rec_require_ready(): void
{
    if (!rec_ready()) {
        http_response_code(500);
        exit('Database belum dimigrasi untuk foto Laporan Insiden / RCA. Jalankan migrate_records.sql di phpMyAdmin (lihat README).');
    }
}

function rec_dir(): string { return dirname(__DIR__) . '/uploads/rec'; }
function rec_path(string $filename): ?string
{
    return preg_match('/^[a-f0-9]{32}\.jpg$/', $filename) ? rec_dir() . '/' . $filename : null;
}

// ---------------------------------------------------------------- data

function rec_person(?string $nik, ?string $name, ?string $pos): string
{
    if (!$name) return '—';
    return ($nik ? $nik . ' - ' : '') . $name . ($pos ? ' · ' . $pos : '');
}

function rec_incident(int $id): ?array
{
    $s = db()->prepare("SELECT i.*, d.name AS dept_name,
            p.nik AS person_nik, p.name AS person_name, p.position AS person_pos, p.join_date AS person_join,
            rp.nik AS rep_nik, rp.name AS rep_name, rp.position AS rep_pos
        FROM incidents i
        LEFT JOIN departments d ON d.id = i.department_id
        LEFT JOIN employees p ON p.id = i.person_id
        LEFT JOIN employees rp ON rp.id = i.reporter_id
        WHERE i.id = ? AND i.deleted_at IS NULL LIMIT 1");
    $s->execute([$id]);
    return $s->fetch() ?: null;
}
function rec_investigation(int $id): ?array
{
    $s = db()->prepare("SELECT v.*, i.code AS inc_code, i.location AS inc_loc, i.incident_date AS inc_date,
            i.category AS inc_cat, i.severity AS inc_sev,
            l.nik AS lead_nik, l.name AS lead_name, l.position AS lead_pos
        FROM investigations v
        LEFT JOIN incidents i ON i.id = v.incident_id
        LEFT JOIN employees l ON l.id = v.lead_id
        WHERE v.id = ? AND v.deleted_at IS NULL LIMIT 1");
    $s->execute([$id]);
    return $s->fetch() ?: null;
}
function rec_fetch(string $e, int $id): ?array
{
    if ($e === 'incident') return rec_incident($id);
    if ($e === 'investigation') return rec_investigation($id);
    return null;
}
/** Investigasi / RCA yang terkait ke satu insiden (lengkap) */
function rec_rcas(int $incidentId): array
{
    $s = db()->prepare('SELECT id FROM investigations WHERE incident_id = ? AND deleted_at IS NULL ORDER BY id');
    $s->execute([$incidentId]);
    $out = [];
    foreach ($s->fetchAll() as $row) { $v = rec_investigation((int)$row['id']); if ($v) $out[] = $v; }
    return $out;
}

function rec_valid_month(string $ym): bool { return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym); }
function rec_month_label(string $ym): string { return BULAN_PANJANG[(int)substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4); }
/** ID laporan pada satu bulan (berdasarkan tanggal kejadian / tanggal investigasi) */
function rec_month_ids(string $e, string $ym): array
{
    $def = rec_def($e); $col = '`' . $def['date'] . '`';
    $from = $ym . '-01'; $to = date('Y-m-d', strtotime($from . ' +1 month'));
    $s = db()->prepare('SELECT id FROM `' . $def['table'] . "` WHERE $col >= ? AND $col < ? AND deleted_at IS NULL ORDER BY $col, id");
    $s->execute([$from, $to]);
    return array_map('intval', array_column($s->fetchAll(), 'id'));
}

/** Baris informasi (label, nilai teks) */
function rec_rows(string $e, array $r): array
{
    if ($e === 'incident') { $rows = rec_rows_incident($r); if ($g = geo_text($r)) array_splice($rows, 3, 0, [['Koordinat GPS', $g]]); return $rows; }
    return rec_rows_other($e, $r);
}
function rec_rows_incident(array $r): array
{
    return [
        ['No. Laporan', (string)$r['code']],
        ['Tanggal kejadian', fdate($r['incident_date']) . (trim((string)($r['incident_time'] ?? '')) !== '' ? ' pukul ' . substr((string)$r['incident_time'], 0, 5) : '')],
        ['Lokasi', (string)($r['location'] ?: '—')],
        ['Departemen', (string)($r['dept_name'] ?: '—')],
        ['Kategori', (string)($r['category'] ?: '—')],
        ['Tingkat keparahan', (string)($r['severity'] ?: '—')],
        ['Korban / pihak terlibat', rec_person($r['person_nik'], $r['person_name'], $r['person_pos'])],
        ['Hari kerja hilang', (string)(int)$r['lost_days']],
        ...rec_rows_victim($r),
        ['Pelapor', rec_person($r['rep_nik'], $r['rep_name'], $r['rep_pos'])],
        ['Status', (string)($r['status'] ?: '—')],
    ];
}
/** Data korban untuk laporan eksternal: masa kerja, bagian tubuh, jenis luka, penyebab, hasil akhir */
function rec_rows_victim(array $r): array
{
    $has = in_array((string)($r['category'] ?? ''), ext_injury_categories(), true) || trim((string)($r['injury_type'] ?? '') . ($r['body_part'] ?? '') . ($r['immediate_cause'] ?? '')) !== '';
    if (!$has) return [];
    $o = (string)($r['outcome'] ?? '');
    return [
        ['Masa kerja korban', ext_tenure($r) ?? '—'],
        ['Bagian tubuh', (string)(($r['body_part'] ?? '') ?: '—')],
        ['Jenis luka', (string)(($r['injury_type'] ?? '') ?: '—')],
        ['Penyebab langsung', (string)(($r['immediate_cause'] ?? '') ?: '—')],
        ['Penyebab dasar', (string)(($r['basic_cause'] ?? '') ?: '—')],
        ['Hasil akhir korban', $o !== '' ? $o . (!empty($r['outcome_date']) ? ' (' . fdate($r['outcome_date']) . ')' : '') : '—'],
    ];
}
function rec_rows_other(string $e, array $r): array
{
    $inc = $r['inc_code'] ? $r['inc_code'] . ($r['inc_loc'] ? ' · ' . $r['inc_loc'] : '') : '—';
    return [
        ['Kode', (string)$r['code']],
        ['Insiden terkait', $inc],
        ['Tanggal insiden', fdate($r['inc_date'])],
        ['Metode', (string)($r['method'] ?: '—')],
        ['Ketua tim', rec_person($r['lead_nik'], $r['lead_name'], $r['lead_pos'])],
        ['Tanggal investigasi', fdate($r['inv_date'])],
        ['Status', (string)($r['status'] ?: '—')],
    ];
}
/** Bagian teks panjang (judul, isi) */
function rec_sections(string $e, array $r): array
{
    if ($e === 'incident') return [
        ['Kronologi kejadian', trim((string)$r['description'])],
        ['Tindakan segera', trim((string)$r['immediate_action'])],
    ];
    return [
        ['Akar penyebab', trim((string)$r['root_cause'])],
        ['Temuan & faktor kontribusi', trim((string)$r['findings'])],
    ];
}
/** Nada status: [label, hex, nama-nada] */
function rec_state(string $e, array $r): array
{
    $st = (string)($r['status'] ?? '');
    if (in_array($st, ['Ditutup', 'Selesai'], true)) return [$st, '#0f766e', 'green'];
    if ($st === '' || $st === 'Dilaporkan') return [$st ?: 'Dilaporkan', '#5b706c', 'gray'];
    return [$st, '#b7791f', 'amber'];
}
function rec_title(string $e, array $r): string
{
    if ($e === 'incident') {
        $a = trim((string)$r['category']); $b = trim((string)$r['location']);
        return ($a !== '' && $b !== '') ? $a . ' · ' . $b : $a . $b;
    }
    return (string)($r['method'] ?: 'RCA') . ($r['inc_code'] ? ' · ' . $r['inc_code'] : '');
}

// ---------------------------------------------------------------- foto

function rec_photos(string $e, int $id): array
{
    $s = db()->prepare('SELECT * FROM record_photos WHERE entity = ? AND record_id = ? AND deleted_at IS NULL ORDER BY id');
    $s->execute([$e, $id]);
    return $s->fetchAll();
}
/** Kelompokkan per jenis foto sesuai urutan definisi; jenis kosong dibuang */
function rec_group(string $e, array $photos): array
{
    $def = rec_def($e); $g = [];
    foreach ($def['kinds'] as $k) $g[$k] = [];
    foreach ($photos as $ph) {
        $k = in_array($ph['kind'], $def['kinds'], true) ? $ph['kind'] : $def['kinds'][0];
        $g[$k][] = $ph;
    }
    return array_filter($g);
}
function rec_counts(string $e): array
{
    $o = []; $s = db()->prepare('SELECT record_id, COUNT(*) n FROM record_photos WHERE entity = ? AND deleted_at IS NULL GROUP BY record_id');
    $s->execute([$e]);
    foreach ($s->fetchAll() as $r) $o[(int)$r['record_id']] = (int)$r['n'];
    return $o;
}
function rec_filenames(string $e, int $id): array
{
    $s = db()->prepare('SELECT filename FROM record_photos WHERE entity = ? AND record_id = ? AND deleted_at IS NULL');
    $s->execute([$e, $id]);
    return array_column($s->fetchAll(), 'filename');
}
function rec_unlink(array $filenames): void
{
    foreach ($filenames as $f) { $p = rec_path((string)$f); if ($p && is_file($p)) @unlink($p); }
}
/** Hapus lunak foto laporan: baris ditandai dihapus, berkas tetap di server agar dapat dipulihkan */
function rec_delete_photos(string $e, array $ids, int $recordId): int
{
    $n = 0; $names = [];
    [$at, $by] = audit_del_params();
    foreach ($ids as $pid) {
        $pid = (int)$pid; if ($pid <= 0) continue;
        $s = db()->prepare('SELECT orig_name FROM record_photos WHERE id = ? AND entity = ? AND record_id = ? AND deleted_at IS NULL');
        $s->execute([$pid, $e, $recordId]);
        $nm = $s->fetchColumn();
        if ($nm === false) continue;
        db()->prepare('UPDATE record_photos SET deleted_at = ?, deleted_by = ? WHERE id = ? AND deleted_at IS NULL')->execute([$at, $by, $pid]);
        $n++; $names[] = (string)$nm;
    }
    if ($n) { $t = (string)(rec_def($e)['table'] ?? ''); audit_log('photo_delete', $t, $recordId, audit_code_of($t, $recordId), $n . ' foto dihapus (dapat dipulihkan dari Data Terhapus)', ['files' => ['label' => 'Berkas', 'old' => implode(', ', $names)]]); }
    return $n;
}
/** Simpan file unggahan ke satu laporan. Mengembalikan [jumlah tersimpan, daftar pesan kesalahan]. */
function rec_save_uploads(string $e, int $id, string $kind, array $files, string $caption, string $by): array
{
    $def = rec_def($e); $saved = 0; $errs = []; $names = [];
    if (!$def || !in_array($kind, $def['kinds'], true)) return [0, ['jenis foto tidak valid']];
    $dir = rec_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return [0, ['folder uploads/rec tidak dapat dibuat, periksa izin tulis']];
    $have = count(rec_photos($e, $id));
    $ins = db()->prepare('INSERT INTO record_photos (entity, record_id, kind, filename, orig_name, caption, uploaded_by) VALUES (?,?,?,?,?,?,?)');
    foreach ($files as $f) {
        $nm = mb_strimwidth($f['name'], 0, 60, '…');
        if ($f['error'] !== UPLOAD_ERR_OK) { $errs[] = $nm . ': ' . capa_upload_error($f['error']); continue; }
        if ($have + $saved >= REC_MAX_PHOTOS) { $errs[] = 'maksimum ' . REC_MAX_PHOTOS . ' foto per laporan, sisanya dilewati'; break; }
        if (!is_uploaded_file($f['tmp'])) { $errs[] = $nm . ': bukan file unggahan yang sah'; continue; }
        [$data, $err] = capa_process_image($f['tmp']);
        if ($err) { $errs[] = $nm . ': ' . $err; continue; }
        $fn = bin2hex(random_bytes(16)) . '.jpg';
        if (@file_put_contents($dir . '/' . $fn, $data) === false) { $errs[] = $nm . ': gagal menulis file'; continue; }
        $ins->execute([$e, $id, $kind, $fn, mb_substr($f['name'], 0, 190), $caption !== '' ? mb_substr($caption, 0, 255) : null, mb_substr($by, 0, 190)]);
        $saved++; $names[] = mb_substr($f['name'], 0, 80);
    }
    if ($saved) { $t = (string)$def['table']; audit_log('photo_add', $t, $id, audit_code_of($t, $id), $saved . ' foto "' . $kind . '" diunggah', ['files' => ['label' => 'Berkas', 'new' => implode(', ', $names)]]); }
    return [$saved, $errs];
}
/** Dipanggil dari module.php setelah laporan tersimpan. $uploads = [jenis => daftar file] */
function rec_after_save(string $e, int $id, array $delIds, array $uploads): array
{
    $warn = [];
    if ($delIds) rec_delete_photos($e, $delIds, $id);
    $by = user()['name'] ?? '';
    foreach ($uploads as $kind => $files) {
        if (!$files) continue;
        [, $errs] = rec_save_uploads($e, $id, (string)$kind, $files, '', $by);
        foreach ($errs as $x) $warn[] = $x;
    }
    return $warn;
}

/** Data JPEG untuk PDF (diperkecil bila perlu agar berkas PDF tidak membengkak) */
function rec_jpeg_data(string $filename, int $side = 900): string
{
    $path = rec_path($filename);
    if (!$path || !is_file($path)) return '';
    $raw = (string)file_get_contents($path);
    if (!function_exists('imagecreatefromstring')) return $raw;
    $i = @getimagesizefromstring($raw);
    if (!$i || max($i[0], $i[1]) <= $side) return $raw;
    $im = @imagecreatefromstring($raw);
    if (!$im) return $raw;
    $sc = $side / max($i[0], $i[1]); $nw = max(1, (int)round($i[0] * $sc)); $nh = max(1, (int)round($i[1] * $sc));
    $o = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($o, $im, 0, 0, 0, 0, $nw, $nh, $i[0], $i[1]);
    ob_start(); imagejpeg($o, null, 80); $d = (string)ob_get_clean();
    imagedestroy($im); imagedestroy($o);
    return $d !== '' ? $d : $raw;
}

// ---------------------------------------------------------------- statistik bulanan

/** Ringkasan satu bulan: ['rows' => [[label, nilai]], 'lines' => [[judul, "A: 1 · B: 2"]]] */
function rec_month_stats(string $e, array $recs): array
{
    $cnt = rec_counts($e); $noPhoto = 0;
    foreach ($recs as $r) if (empty($cnt[(int)$r['id']])) $noPhoto++;
    $tally = function (string $col) use ($recs): string {
        $t = [];
        foreach ($recs as $r) { $k = (string)($r[$col] ?: '—'); $t[$k] = ($t[$k] ?? 0) + 1; }
        arsort($t);
        $o = [];
        foreach ($t as $k => $n) $o[] = $k . ': ' . $n;
        return $o ? implode(' · ', $o) : '—';
    };
    if ($e === 'incident') {
        $lost = 0; $victims = 0; $rca = 0;
        foreach ($recs as $r) {
            $lost += (int)$r['lost_days']; if (!empty($r['person_id'])) $victims++;
            $c = db()->prepare('SELECT COUNT(*) FROM investigations WHERE incident_id = ? AND deleted_at IS NULL'); $c->execute([(int)$r['id']]); $rca += (int)$c->fetchColumn();
        }
        return [
            'rows' => [['Total laporan', (string)count($recs)], ['Korban / pihak terlibat', (string)$victims], ['Hari kerja hilang', (string)$lost], ['Investigasi / RCA terkait', (string)$rca], ['Laporan tanpa foto', (string)$noPhoto]],
            'lines' => [['Per kategori', $tally('category')], ['Per tingkat keparahan', $tally('severity')], ['Per status', $tally('status')]],
        ];
    }
    return [
        'rows' => [['Total investigasi / RCA', (string)count($recs)], ['Selesai', (string)count(array_filter($recs, fn($r) => $r['status'] === 'Selesai'))], ['RCA tanpa foto', (string)$noPhoto]],
        'lines' => [['Per metode', $tally('method')], ['Per status', $tally('status')]],
    ];
}

// ---------------------------------------------------------------- PDF

final class RecPdf
{
    public const TEAL = '#0f766e';
    public const INK = '#10302c';
    public const MUT = '#6b7f7b';
    public const LINE = '#e3eae8';
    public const LIMIT = 792.0;

    public SimplePdf $p;
    public float $y = 0;
    public string $runHead;
    public string $runRight;

    public function __construct(string $runHead, string $runRight)
    {
        $this->p = new SimplePdf();
        $this->runHead = $runHead; $this->runRight = $runRight;
    }

    /** Header halaman pertama */
    public function cover(string $codeLabel, string $code, string $title, string $sub, ?array $badge): void
    {
        $p = $this->p;
        $p->rect(0, 0, SimplePdf::W, 120, self::TEAL);
        brand_pdf_mark($p, 40, 28, 34, self::TEAL);
        $p->text(86, 42, mb_strtoupper(brand_company()), 11, true, '#ffffff', 1.6);
        $p->text(86, 55, mb_strtoupper(brand()['system']), 7, false, '#a7ddd5', 1.6);
        $p->text(555, 40, $codeLabel, 7, true, '#a7ddd5', 1.4, 'r');
        $p->text(555, 58, $code, 15, true, '#ffffff', 0, 'r');
        $p->text(40, 96, $title, 24, true, '#ffffff');
        $p->text(40, 111, $sub, 8, true, '#a7ddd5', 1.6);
        if ($badge) {
            [$label, $color] = $badge;
            $pw = $p->width($label, 9, true) + 36;
            $p->rect(555 - $pw, 88, $pw, 24, '#ffffff'); $p->rect(555 - $pw + 11, 97.5, 6, 6, $color);
            $p->text(555 - $pw + 23, 104, $label, 9, true, $color);
        }
        $this->y = 148;
    }
    public function newPage(): void
    {
        $p = $this->p;
        $p->addPage();
        $p->rect(0, 0, SimplePdf::W, 34, self::TEAL);
        $p->text(40, 21, $this->runHead, 8, true, '#ffffff', 1.2);
        $p->text(555, 21, $this->runRight, 9, true, '#ffffff', 0, 'r');
        $this->y = 62;
    }
    public function need(float $h): void { if ($this->y + $h > self::LIMIT) $this->newPage(); }
    public function gap(float $h): void { $this->y += $h; }
    public function section(string $title): void
    {
        $this->need(44);
        $this->p->text(40, $this->y, mb_strtoupper($title), 7.5, true, self::TEAL, 1.4);
        $this->p->line(40, $this->y + 7, 555, $this->y + 7, self::LINE);
        $this->y += 22;
    }
    /** Pita judul satu laporan (dipakai pada rekap bulanan) */
    public function band(string $code, string $title, string $right): void
    {
        $p = $this->p;
        $this->need(60);
        $p->rect(40, $this->y - 12, 515, 28, '#eef6f4'); $p->rect(40, $this->y - 12, 4, 28, self::TEAL);
        $p->text(54, $this->y + 6, $code, 12, true, self::INK);
        $p->text(54 + $p->width($code, 12, true) + 10, $this->y + 6, $this->fit($title, 300, 9), 9, false, self::MUT);
        $p->text(547, $this->y + 6, $right, 8, true, self::MUT, 0, 'r');
        $this->y += 38;
    }
    /** Potong teks agar muat dalam $w */
    public function fit(string $t, float $w, float $size, bool $bold = false): string
    {
        if ($this->p->width($t, $size, $bold) <= $w) return $t;
        while (mb_strlen($t) > 1 && $this->p->width($t . '…', $size, $bold) > $w) $t = mb_substr($t, 0, -1);
        return rtrim($t) . '…';
    }
    public function rows(array $rows, float $valX = 170): void
    {
        $p = $this->p;
        foreach ($rows as $row) {
            $lines = $p->wrap((string)$row[1], 555 - $valX, 10);
            $this->need(count($lines) * 13 + 12);
            $p->text(40, $this->y, mb_strtoupper((string)$row[0]), 7, true, self::MUT, .6);
            foreach ($lines as $i => $l) $p->text($valX, $this->y + $i * 13, $l, 10, false, self::INK);
            $this->y += count($lines) * 13 + 9;
            $p->line(40, $this->y - 5.5, 555, $this->y - 5.5, '#eef3f2');
        }
    }
    public function para(string $text, float $size = 10, string $color = self::INK, float $lh = 14): void
    {
        $text = trim($text); if ($text === '') $text = '—';
        foreach ($this->p->wrap($text, 515, $size) as $l) {
            $this->need($lh + 2);
            $this->p->text(40, $this->y, $l, $size, false, $color);
            $this->y += $lh;
        }
    }
    /** Tabel ringkas. $cols = [[judul, lebar, 'l'|'r'], ...]; $rows = daftar baris berisi teks per kolom */
    public function table(array $cols, array $rows): void
    {
        $p = $this->p;
        $head = function () use ($cols, $p): void {
            $p->rect(40, $this->y - 10, 515, 16, '#eef6f4');
            $x = 40;
            foreach ($cols as $c) {
                $p->text($c[2] === 'r' ? $x + $c[1] - 4 : $x + 4, $this->y + 1, mb_strtoupper($c[0]), 6.5, true, self::TEAL, .4, $c[2] === 'r' ? 'r' : 'l');
                $x += $c[1];
            }
            $this->y += 16;
        };
        $this->need(60);
        $head();
        foreach ($rows as $row) {
            if ($this->y + 16 > self::LIMIT) { $this->newPage(); $head(); }
            $x = 40;
            foreach ($cols as $i => $c) {
                $t = $this->fit((string)($row[$i] ?? ''), $c[1] - 8, 8);
                $p->text($c[2] === 'r' ? $x + $c[1] - 4 : $x + 4, $this->y + 1, $t, 8, false, self::INK, 0, $c[2] === 'r' ? 'r' : 'l');
                $x += $c[1];
            }
            $p->line(40, $this->y + 6, 555, $this->y + 6, '#eef3f2');
            $this->y += 15;
        }
        $this->y += 6;
    }
    /** Foto dua kolom per jenis. $groups = [jenis => daftar foto] */
    public function photos(array $groups, string $empty): void
    {
        $p = $this->p;
        $colW = 250.0; $gap = 15.0; $boxH = 168.0; $capH = 40.0; $cellH = $boxH + $capH;
        $palette = ['#c98324', '#0f766e', '#2563eb', '#7c3aed'];
        if (!$groups) {
            $this->need(46);
            $p->rect(40, $this->y - 8, 515, 34, '#fbf0de', '#f1dfba');
            $p->text(52, $this->y + 12, $empty, 9.5, true, '#8a5a0b');
            $this->y += 46;
            return;
        }
        $gi = 0;
        foreach ($groups as $kind => $list) {
            $this->need(22 + $cellH);
            $p->rect(40, $this->y - 9, 4, 12, $palette[$gi % 4]); $gi++;
            $p->text(50, $this->y, mb_strtoupper((string)$kind) . '  (' . count($list) . ' foto)', 8.5, true, self::INK, .6);
            $this->y += 14;
            $n = count($list); $rowY = $this->y;
            foreach (array_values($list) as $i => $ph) {
                $col = $i % 2;
                if ($col === 0) { $this->need($cellH + 10); $rowY = $this->y; }
                $x = 40 + $col * ($colW + $gap);
                $p->rect($x, $rowY, $colW, $cellH, '#ffffff', self::LINE, .8);
                $p->rect($x + .4, $rowY + .4, $colW - .8, $boxH - .8, '#f3f6f5');
                $data = rec_jpeg_data((string)$ph['filename']);
                if (!$data || !$p->imageFit($data, $x + 4, $rowY + 4, $colW - 8, $boxH - 8))
                    $p->text($x + $colW / 2, $rowY + $boxH / 2, 'Foto tidak dapat dimuat', 8.5, false, self::MUT, 0, 'c');
                $data = '';
                $p->line($x, $rowY + $boxH, $x + $colW, $rowY + $boxH, self::LINE, .8);
                $p->text($x + 8, $rowY + $boxH + 13, mb_strtoupper((string)$kind) . ' · FOTO ' . ($i + 1), 7, true, self::TEAL, .8);
                $cap = trim((string)($ph['caption'] ?? ''));
                if ($cap !== '') {
                    foreach (array_slice($p->wrap($cap, $colW - 16, 8.5), 0, 2) as $k => $l) $p->text($x + 8, $rowY + $boxH + 25 + $k * 10.5, $l, 8.5, false, self::INK);
                } else {
                    $p->text($x + 8, $rowY + $boxH + 25, fdate(substr((string)$ph['created_at'], 0, 10)), 8, false, self::MUT);
                }
                if ($col === 1 || $i === $n - 1) $this->y = $rowY + $cellH + 10;
            }
            $this->y += 6;
        }
    }
    /** Kotak pengesahan. $boxes = [[peran, nama, keterangan], ...] */
    public function sign(array $boxes): void
    {
        $p = $this->p; $bh = 96.0;
        $this->gap(4); $this->need(22 + $bh + 10);
        $this->section('Pengesahan');
        $bw = (515 - 12 * (count($boxes) - 1)) / count($boxes);
        foreach ($boxes as $i => $b) {
            $x = 40 + $i * ($bw + 12); $y = $this->y;
            $p->rect($x, $y - 4, $bw, $bh, null, self::LINE);
            $p->text($x + 10, $y + 9, mb_strtoupper($b[0]), 7, true, self::TEAL, 1);
            $p->text($x + 10, $y + 24, 'Tanggal : ...... / ...... / ..........', 7.5, false, self::MUT);
            $p->line($x + 10, $y + $bh - 30, $x + $bw - 10, $y + $bh - 30, '#8da09c', .7);
            $p->text($x + 10, $y + $bh - 18, $this->fit($b[1] !== '' ? $b[1] : '(................................)', $bw - 20, 9, true), 9, true, self::INK);
            $p->text($x + 10, $y + $bh - 8, $this->fit((string)$b[2], $bw - 20, 7.5), 7.5, false, self::MUT);
        }
        $this->y += $bh + 6;
    }
    /** Footer semua halaman; panggil sekali di akhir */
    public function finish(string $printedBy, string $label, string $title): string
    {
        $p = $this->p; $n = $p->pageCount();
        for ($i = 0; $i < $n; $i++) {
            $p->setPage($i);
            $p->line(40, 805, 555, 805, self::LINE);
            $p->text(40, 820, 'Dicetak oleh ' . $printedBy . ' · ' . fdate(date('Y-m-d')) . ' ' . date('H.i'), 7, false, self::MUT);
            $p->text(555, 820, $label . ' · Halaman ' . ($i + 1) . ' dari ' . $n, 7, false, self::MUT, 0, 'r');
        }
        return $p->output($title);
    }
}

/** Isi satu laporan (info, uraian, foto; untuk insiden ditambah RCA terkait) */
function rec_pdf_record(RecPdf $d, string $e, array $r): void
{
    $d->section($e === 'incident' ? 'Informasi insiden' : 'Informasi investigasi');
    $rows = rec_rows($e, $r);
    if ($e === 'incident' && geo_text($r) !== '') $rows[] = ['Google Maps', geo_maps_url($r['latitude'], $r['longitude'])];
    $d->rows($rows);
    $d->gap(8);
    if ($e === 'incident' && ($ext = rec_ext_rows($r))) { $d->section('Pelaporan eksternal (Disnaker / BPJS Ketenagakerjaan)'); $d->rows($ext, 230); $d->gap(8); }
    foreach (rec_sections($e, $r) as $s) { $d->section($s[0]); $d->para($s[1]); $d->gap(10); }
    $d->gap(4);
    $d->section('Dokumentasi foto');
    $d->photos(rec_group($e, rec_photos($e, (int)$r['id'])), $e === 'incident' ? 'Belum ada foto yang dilampirkan pada laporan ini.' : 'Belum ada foto yang dilampirkan pada RCA ini.');
    if ($e === 'incident') {
        foreach (rec_rcas((int)$r['id']) as $v) {
            $d->gap(14);
            $d->need(80);
            $d->section('Investigasi / RCA terkait · ' . $v['code']);
            $d->rows([['Metode', (string)($v['method'] ?: '—')], ['Ketua tim', rec_person($v['lead_nik'], $v['lead_name'], $v['lead_pos'])], ['Tanggal', fdate($v['inv_date'])], ['Status', (string)($v['status'] ?: '—')]]);
            $d->gap(6);
            foreach (rec_sections('investigation', $v) as $s) { $d->section($s[0]); $d->para($s[1]); $d->gap(8); }
            $d->photos(rec_group('investigation', rec_photos('investigation', (int)$v['id'])), 'Belum ada foto yang dilampirkan pada RCA ini.');
        }
    }
}

/** Baris ringkasan pelaporan eksternal untuk PDF */
function rec_ext_rows(array $r): array
{
    $req = ext_requirements($r); if (!$req) return [];
    $rep = ext_reports((int)$r['id']); $rows = [];
    foreach ($req as $a => $rq) {
        $st = ext_state($rq, $rep[$a] ?? null); $rp = $rep[$a] ?? null;
        $txt = $st['label'];
        if ($rq['deadline']) $txt .= ' · batas ' . date('d/m/Y H.i', $rq['deadline']) . ($rq['approx'] ? ' (perkiraan)' : '');
        if ($rp) $txt .= ' · No. ' . $rp['report_no'] . ' · ' . date('d/m/Y H.i', strtotime($rp['reported_at']));
        $rows[] = [EXT_AUTHORITIES[$a], $txt];
    }
    return $rows;
}

function rec_signers(string $e, array $r): array
{
    if ($e === 'incident') return [
        ['Pelapor', (string)($r['rep_name'] ?? ''), (string)(($r['rep_pos'] ?? '') ?: 'Pelapor kejadian')],
        ['Diperiksa · Supervisor / HSE', '', 'Petugas HSE'],
        ['Disetujui', '', 'HSE Manager'],
    ];
    return [
        ['Ketua Tim Investigasi', (string)($r['lead_name'] ?? ''), (string)(($r['lead_pos'] ?? '') ?: 'Ketua tim')],
        ['Verifikator HSE', '', 'Petugas HSE'],
        ['Disetujui', '', 'HSE Manager'],
    ];
}

/** PDF satu laporan. Mengembalikan isi berkas PDF. */
function rec_build_pdf(string $e, array $r, string $printedBy): string
{
    $def = rec_def($e); $code = (string)$r['code']; $st = rec_state($e, $r);
    $d = new RecPdf(mb_strtoupper(brand_company()) . ' · ' . mb_strtoupper($def['label']) . ' (LANJUTAN)', $code);
    if ($e === 'incident') $d->cover('NOMOR LAPORAN', $code, 'Laporan Insiden', 'INCIDENT REPORT', [$st[0], $st[1]]);
    else $d->cover('KODE INVESTIGASI', $code, 'Investigasi Insiden', 'ROOT CAUSE ANALYSIS (RCA)', [$st[0], $st[1]]);
    rec_pdf_record($d, $e, $r);
    if ($e === 'incident') {   // alur persetujuan 4 tahap dengan stempel tanda tangan digital
        $ap = approval_state_for('incident', (int)$r['id'], $r);
        $d->gap(4); $d->need(22 + APPROVAL_PDF_H);
        $d->section('Persetujuan');
        $d->y += approval_pdf_boxes($d->p, $d->y - 4, $ap, [1 => (string)($r['rep_name'] ?? '')]);
    } else {
        $d->sign(rec_signers($e, $r));
    }
    return $d->finish($printedBy, $code, $code);
}

/** PDF rekap satu bulan (ringkasan, daftar, lalu satu halaman baru per laporan lengkap dengan foto) */
function rec_build_month_pdf(string $e, string $ym, array $recs, string $printedBy): string
{
    $def = rec_def($e); $label = rec_month_label($ym);
    $d = new RecPdf(mb_strtoupper(brand_company()) . ' · REKAP BULANAN ' . mb_strtoupper($def['label']), $label);
    $d->cover('PERIODE', $label, 'Rekap Bulanan', mb_strtoupper($def['label']) . ' · MONTHLY REPORT', null);

    $stats = rec_month_stats($e, $recs);
    $d->section('Ringkasan bulan ' . $label);
    $d->rows($stats['rows']);
    foreach ($stats['lines'] as $ln) { $d->rows([$ln]); }
    $d->gap(14);

    $cnt = rec_counts($e);
    $d->section('Daftar ' . mb_strtolower($def['label']));
    if (!$recs) {
        $d->para('Tidak ada data pada periode ini.', 10, RecPdf::MUT);
    } elseif ($e === 'incident') {
        $rows = []; $no = 0;
        foreach ($recs as $r) $rows[] = [++$no, $r['code'], fdate($r['incident_date']), $r['location'], $r['category'], $r['severity'], $r['status'], ($cnt[(int)$r['id']] ?? 0) . ' foto'];
        $d->table([['No', 24, 'l'], ['Nomor', 78, 'l'], ['Tanggal', 56, 'l'], ['Lokasi', 120, 'l'], ['Kategori', 78, 'l'], ['Keparahan', 54, 'l'], ['Status', 63, 'l'], ['Foto', 42, 'r']], $rows);
    } else {
        $rows = []; $no = 0;
        foreach ($recs as $r) $rows[] = [++$no, $r['code'], $r['inc_code'], fdate($r['inv_date']), $r['method'], rec_person(null, $r['lead_name'], null), $r['status'], ($cnt[(int)$r['id']] ?? 0) . ' foto'];
        $d->table([['No', 24, 'l'], ['Kode', 78, 'l'], ['Insiden', 78, 'l'], ['Tanggal', 56, 'l'], ['Metode', 60, 'l'], ['Ketua tim', 120, 'l'], ['Status', 55, 'l'], ['Foto', 44, 'r']], $rows);
    }

    foreach ($recs as $r) {
        $d->newPage();
        $d->band((string)$r['code'], rec_title($e, $r), $e === 'incident' ? fdate($r['incident_date']) : fdate($r['inv_date']));
        rec_pdf_record($d, $e, $r);
    }
    $d->gap(14);
    $d->sign([['Disusun oleh', '', 'Petugas HSE'], ['Diperiksa', '', 'Supervisor / HSE'], ['Disetujui', '', 'HSE Manager']]);
    return $d->finish($printedBy, 'Rekap ' . $label, 'Rekap ' . $def['label'] . ' ' . $label);
}

// ---------------------------------------------------------------- HTML

/** Kartu foto (nilai $edit = true menampilkan form keterangan dan hapus) */
function rec_html_photos(string $e, array $groups, bool $edit, string $self): void
{
    foreach ($groups as $kind => $list): ?>
    <h4 class="pkind before"><?= e($kind) ?> <small>(<?= count($list) ?>)</small></h4>
    <div class="pgrid">
    <?php foreach (array_values($list) as $i => $ph): ?>
      <figure class="pfig">
        <a href="record_photo.php?id=<?= (int)$ph['id'] ?>" target="_blank" rel="noopener" title="Buka ukuran penuh"><img src="record_photo.php?id=<?= (int)$ph['id'] ?>" alt="<?= e($kind . ' ' . ($i + 1)) ?>" loading="lazy"></a>
        <figcaption>
          <span class="pk"><?= e($kind) ?> · Foto <?= $i + 1 ?></span>
          <?php if (!empty($ph['caption'])): ?><span class="pcap"><?= e($ph['caption']) ?></span><?php endif ?>
          <span class="pmeta"><?= e(fdate(substr((string)$ph['created_at'], 0, 10))) ?><?= $ph['uploaded_by'] ? ' · ' . e($ph['uploaded_by']) : '' ?></span>
          <?php if ($edit): ?>
          <form method="post" class="pcap-form no-print">
            <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="caption"><input type="hidden" name="photo_id" value="<?= (int)$ph['id'] ?>">
            <input type="text" name="caption" value="<?= e($ph['caption'] ?? '') ?>" maxlength="255" placeholder="Keterangan foto">
            <button class="btn sm" title="Simpan keterangan">Simpan</button>
          </form>
          <form method="post" class="no-print" onsubmit="return confirm('Hapus foto ini?')">
            <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="delete_photo"><input type="hidden" name="photo_id" value="<?= (int)$ph['id'] ?>">
            <button class="pdel" title="Hapus foto"><?= icon('trash', 14) ?> Hapus</button>
          </form>
          <?php endif ?>
        </figcaption>
      </figure>
    <?php endforeach ?>
    </div>
    <?php endforeach;
}
/** Informasi + uraian (tanpa foto) */
function rec_html_info(string $e, array $r): void
{ ?>
  <dl class="dl">
    <?php foreach (rec_rows($e, $r) as $row): ?>
      <div><dt><?= e($row[0]) ?></dt><dd><?= $row[0] === 'Status' ? badge($row[1]) : e($row[1]) ?><?php if ($row[0] === 'Koordinat GPS'): ?> <a class="no-print" href="<?= e(geo_maps_url($r['latitude'], $r['longitude'])) ?>" target="_blank" rel="noopener">Buka di Google Maps →</a><?php endif ?></dd></div>
    <?php endforeach ?>
  </dl>
  <?php if ($e === 'incident' && geo_text($r) !== ''): ?>
    <div class="rec-map no-print"><iframe title="Peta lokasi kejadian" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="<?= e(geo_embed_url($r['latitude'], $r['longitude'])) ?>"></iframe></div>
  <?php endif ?>
  <?php foreach (rec_sections($e, $r) as $s): ?>
    <h3 class="sub"><?= e($s[0]) ?></h3><p class="prose"><?= $s[1] !== '' ? nl2br(e($s[1])) : '<span class="muted">—</span>' ?></p>
  <?php endforeach;
}

/** Satu laporan lengkap, hanya baca (dipakai pada rekap bulanan); insiden menyertakan RCA terkait */
function rec_html_record(string $e, array $r): void
{
    $groups = rec_group($e, rec_photos($e, (int)$r['id']));
    rec_html_info($e, $r); ?>
    <h3 class="sub">Dokumentasi foto</h3>
    <?php if (!$groups): ?><div class="alert amber-note">Belum ada foto yang dilampirkan.</div><?php endif;
    rec_html_photos($e, $groups, false, '');
    if ($e === 'incident') foreach (rec_rcas((int)$r['id']) as $v):
        $vg = rec_group('investigation', rec_photos('investigation', (int)$v['id'])); ?>
        <div class="rca-box">
          <h3 class="sub">Investigasi / RCA terkait · <span class="mono code"><?= e($v['code']) ?></span> <?= badge($v['status']) ?></h3>
          <p class="muted" style="margin:0 0 8px"><?= e(($v['method'] ?: '—') . ' · Ketua tim: ' . rec_person($v['lead_nik'], $v['lead_name'], $v['lead_pos']) . ' · ' . fdate($v['inv_date'])) ?></p>
          <?php foreach (rec_sections('investigation', $v) as $s): ?>
            <h4 class="pkind before"><?= e($s[0]) ?></h4><p class="prose"><?= $s[1] !== '' ? nl2br(e($s[1])) : '<span class="muted">—</span>' ?></p>
          <?php endforeach ?>
          <?php if (!$vg): ?><div class="alert amber-note" style="margin-top:10px">RCA ini belum dilengkapi foto.</div><?php endif;
          rec_html_photos('investigation', $vg, false, ''); ?>
        </div>
    <?php endforeach;
}
