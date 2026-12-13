<?php
/**
 * Kelompok textarea untuk Job Safety Analysis (JSA) dan Register Risiko (HIRA).
 *
 * - Isi form disimpan per kelompok di kolom `groups_json` (JSON). Satu kelompok = satu baris tabel:
 *     JSA : Langkah Kerja | Bahaya per Langkah | Tindakan Pengendalian
 *     HIRA: Sumber Bahaya | Potensi Konsekuensi | Pengendalian Risiko (Hierarki)
 * - Kolom teks lama (steps / hazards / controls pada JSA; hazard / consequence / controls pada HIRA) TETAP diisi
 *   otomatis dari kelompok (bernomor), sehingga PTW, dasbor, pencarian, dan jejak audit berjalan seperti biasa.
 * - Data lama tanpa groups_json dipecah per baris saat dibuka untuk diubah / dicetak.
 * - Cetak (window.print), PDF, Word (.doc) dan Excel (.xls) lewat grup_view.php, grup_pdf.php, grup_export.php.
 */
const GRP_MAX = 100;        // maksimum kelompok per dokumen
const GRP_MAX_CHARS = 4000; // maksimum karakter per textarea

/** Definisi dua dokumen. Kunci = nama tabel = kunci modul. */
function grp_def(string $t): ?array
{
    static $defs = null;
    if ($defs === null) $defs = [
        'jsa' => [
            'table' => 'jsa', 'module' => 'jsa', 'label' => 'Job Safety Analysis (JSA)',
            'print' => 'JOB SAFETY ANALYSIS (JSA)', 'eyebrow' => 'MANAJEMEN RISIKO · JSA',
            'pdfTitle' => 'Job Safety Analysis', 'pdfSub' => 'JSA · ANALISIS KESELAMATAN KERJA',
            'section' => 'Langkah Kerja, Bahaya & Pengendalian', 'unit' => 'Kelompok',
            'hint' => 'Satu kelompok = satu langkah kerja beserta bahaya dan tindakan pengendaliannya. Klik “Tambah Kelompok” untuk menambah langkah berikutnya.',
            'cols' => [
                ['k' => 'step',    'label' => 'Langkah Kerja',          'field' => 'steps',    'ph' => 'mis. Menyiapkan alat dan material'],
                ['k' => 'hazard',  'label' => 'Bahaya per Langkah',     'field' => 'hazards',  'ph' => 'mis. Tertimpa material, terpeleset'],
                ['k' => 'control', 'label' => 'Tindakan Pengendalian',  'field' => 'controls', 'ph' => 'mis. Gunakan APD lengkap, area kerja dipagari'],
            ],
        ],
        'hira' => [
            'table' => 'hira', 'module' => 'hira', 'label' => 'Register Risiko (HIRA)',
            'print' => 'REGISTER RISIKO (HIRA)', 'eyebrow' => 'MANAJEMEN RISIKO · HIRA',
            'pdfTitle' => 'Register Risiko', 'pdfSub' => 'HAZARD IDENTIFICATION & RISK ASSESSMENT (HIRA)',
            'section' => 'Sumber Bahaya, Konsekuensi & Pengendalian', 'unit' => 'Kelompok',
            'hint' => 'Satu kelompok = satu sumber bahaya beserta potensi konsekuensi dan pengendaliannya. Isi pengendalian dari tingkat paling efektif (eliminasi) sampai APD. Kemungkinan dan Keparahan awal di atas, serta risiko residual di bawah, berlaku untuk risiko tertinggi pada register ini.',
            'cols' => [
                ['k' => 'hazard',      'label' => 'Sumber Bahaya',                      'field' => 'hazard',      'ph' => 'mis. Pekerjaan di ketinggian'],
                ['k' => 'consequence', 'label' => 'Potensi Konsekuensi',                'field' => 'consequence', 'ph' => 'mis. Jatuh, cedera berat'],
                ['k' => 'control',     'label' => 'Pengendalian Risiko (Hierarki)',     'field' => 'controls',    'ph' => '', 'w' => 2, 'parts' => hira_parts()],   // lima tingkat hierarki; kunci 'control' = teks lama yang belum dipilah
            ],
        ],
    ];
    return $defs[$t] ?? null;
}

// ---------------------------------------------------------------- skema

/** Pastikan kolom groups_json ada (dibuat otomatis; bila user MySQL tak punya hak ALTER, jalankan migrate_grup.sql) */
function grp_ready(string $t): bool
{
    if (!grp_def($t)) return false;
    if (!empty($_SESSION['_grp_schema_' . $t])) return true;
    try {
        $pdo = db();
        $s = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='groups_json'");
        $s->execute([$t]);
        if ((int)$s->fetchColumn() === 0) {
            try { $pdo->exec('ALTER TABLE `' . $t . '` ADD COLUMN `groups_json` MEDIUMTEXT NULL'); }
            catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }   // dibuat permintaan lain bersamaan
        }
        $_SESSION['_grp_schema_' . $t] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES grup schema: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------- data kelompok

/** Semua kunci penyimpanan satu kelompok: kolom biasa, bagian hierarki, dan kunci teks lama (kolom bergabung) */
function grp_keys(array $def): array
{
    $k = [];
    foreach ($def['cols'] as $c) {
        $k[] = $c['k'];
        foreach ($c['parts'] ?? [] as $p) $k[] = $p['k'];
    }
    return $k;
}

/** Teks sel (PDF, kolom turunan): kolom biasa apa adanya; kolom hierarki sebagai baris berlabel per tingkat */
function grp_cell_text(array $c, array $g): string
{
    if (empty($c['parts'])) return trim((string)($g[$c['k']] ?? ''));
    $lines = [];
    foreach ($c['parts'] as $p) {
        $v = trim((string)($g[$p['k']] ?? ''));
        if ($v !== '') $lines[] = $p['label'] . ': ' . str_replace("\n", "\n   ", $v);
    }
    $old = trim((string)($g[$c['k']] ?? ''));
    if ($old !== '') $lines[] = 'Belum dipilah: ' . str_replace("\n", "\n   ", $old);
    return implode("\n", $lines);
}

/** HTML sel (layar, cetak, Word, Excel); $dash = tampilkan tanda hubung bila kosong */
function grp_cell_html(array $c, array $g, bool $dash = true): string
{
    $empty = $dash ? '<span class="muted">—</span>' : '';
    if (empty($c['parts'])) { $v = trim((string)($g[$c['k']] ?? '')); return $v !== '' ? nl2br(e($v)) : $empty; }
    $out = [];
    foreach ($c['parts'] as $p) {
        $v = trim((string)($g[$p['k']] ?? ''));
        if ($v !== '') $out[] = '<div class="grp-tier"><b>' . e($p['label']) . '</b> ' . nl2br(e($v)) . '</div>';
    }
    $old = trim((string)($g[$c['k']] ?? ''));
    if ($old !== '') $out[] = '<div class="grp-tier"><b>Belum dipilah</b> ' . nl2br(e($old)) . '</div>';
    return $out ? implode('', $out) : $empty;
}

function grp_text($v): string
{
    return is_string($v) ? mb_substr(trim(str_replace("\r", '', $v)), 0, GRP_MAX_CHARS) : '';
}

/** Kelompok dari POST (g[i][kolom]); kelompok yang seluruh kolomnya kosong dibuang */
function grp_from_post(string $t): array
{
    $def = grp_def($t); $raw = $_POST['g'] ?? [];
    if (!$def || !is_array($raw)) return [];
    $out = [];
    foreach ($raw as $g) {
        if (!is_array($g)) continue;
        $row = []; $any = false;
        foreach (grp_keys($def) as $k) { $v = grp_text($g[$k] ?? ''); $row[$k] = $v; if ($v !== '') $any = true; }
        if ($any) $out[] = $row;
        if (count($out) >= GRP_MAX) break;
    }
    return $out;
}

/** Data lama (teks biasa): pecah per baris, baris ke-i tiap kolom menjadi kelompok ke-i */
function grp_legacy(string $t, array $row): array
{
    $def = grp_def($t); if (!$def) return [];
    $cols = []; $max = 0;
    foreach ($def['cols'] as $c) {
        $txt = trim((string)($row[$c['field']] ?? ''));
        $lines = [];
        if ($txt !== '') foreach (preg_split('/\R/u', $txt) as $l) {
            $l = trim((string)preg_replace('/^\s*\d+\s*[.)]\s*/u', '', $l));
            if ($l !== '') $lines[] = $l;
        }
        $cols[$c['k']] = $lines; $max = max($max, count($lines));
    }
    $out = [];
    for ($i = 0; $i < $max && $i < GRP_MAX; $i++) {
        $g = array_fill_keys(grp_keys($def), ''); foreach ($def['cols'] as $c) $g[$c['k']] = $cols[$c['k']][$i] ?? '';
        $out[] = $g;
    }
    return $out;
}

/** Kelompok sebuah baris: dari groups_json, atau dipecah dari teks lama */
function grp_rows(string $t, array $row): array
{
    $def = grp_def($t); if (!$def) return [];
    $j = $row['groups_json'] ?? null;
    if (!is_string($j) || $j === '') return grp_legacy($t, $row);
    $a = json_decode($j, true);
    if (!is_array($a)) return grp_legacy($t, $row);
    $out = [];
    foreach ($a as $g) {
        if (!is_array($g)) continue;
        $r = []; foreach (grp_keys($def) as $k) $r[$k] = trim((string)($g[$k] ?? ''));
        $out[] = $r;
    }
    return $out;
}

/** Teks turunan untuk kolom lama: [kolom => teks bernomor]. HIRA: kolom hazard (maks. 190 huruf) berisi daftar sumber bahaya. */
function grp_aggregate(string $t, array $groups): array
{
    $def = grp_def($t); $res = [];
    foreach ($def['cols'] as $c) {
        $parts = []; $n = 0;
        foreach ($groups as $g) {
            $n++;
            $v = grp_cell_text($c, $g);
            if ($v === '') continue;
            $parts[] = $n . '. ' . str_replace("\n", "\n   ", $v);
        }
        $res[$c['field']] = $parts ? implode("\n", $parts) : null;
    }
    if ($t === 'hira') {
        $hz = [];
        foreach ($groups as $g) { $v = trim((string)preg_replace('/\s+/u', ' ', (string)($g['hazard'] ?? ''))); if ($v !== '') $hz[] = $v; }
        $s = implode('; ', $hz);
        $res['hazard'] = $s === '' ? null : (mb_strlen($s) > 190 ? mb_substr($s, 0, 187) . '…' : $s);
    }
    return $res;
}

/**
 * Dipanggil module.php saat simpan: baca kelompok dari POST, isi kolom turunan + groups_json ke $d.
 * Bila data lama dibuka lalu disimpan tanpa mengubah kelompok, teks aslinya dipertahankan (tidak dianggap berubah).
 */
function grp_apply(string $t, array &$d, array &$errors, ?array $before): void
{
    $groups = grp_from_post($t);
    if ($t === 'hira' && !array_filter($groups, fn($g) => trim((string)($g['hazard'] ?? '')) !== ''))
        $errors['_g'] = 'Isi minimal satu Sumber Bahaya.';
    if ($t === 'hira') foreach (hira_apply_residual($d, $groups, $before) as $k => $m) if (!isset($errors[$k])) $errors[$k] = $m;   // risiko residual & aturan status (includes/hira.php)
    $agg = grp_aggregate($t, $groups);
    $hadJson = $before && is_string($before['groups_json'] ?? null) && $before['groups_json'] !== '';
    if ($before && !$hadJson && $groups === grp_legacy($t, $before))
        foreach ($agg as $f => $_) $agg[$f] = $before[$f] ?? null;
    foreach ($agg as $f => $v) $d[$f] = $v;
    $d['groups_json'] = $groups ? json_encode($groups, JSON_UNESCAPED_UNICODE) : null;
}

// ---------------------------------------------------------------- editor di form

function grp_item(array $def, int $no, array $g): void
{
    $simple = array_values(array_filter($def['cols'], fn($c) => empty($c['parts'])));
    $comp = array_values(array_filter($def['cols'], fn($c) => !empty($c['parts'])));
    $nm = fn(string $k): string => $no > 0 ? ' name="g[' . ($no - 1) . '][' . e($k) . ']"' : '';
    ?>
<div class="grp-item">
  <div class="grp-bar"><b><?= e($def['unit']) ?> <span class="grp-no"><?= $no > 0 ? $no : '#' ?></span></b>
    <span class="grp-acts"><button type="button" class="grp-up" title="Naikkan" aria-label="Naikkan">↑</button><button type="button" class="grp-down" title="Turunkan" aria-label="Turunkan">↓</button><button type="button" class="grp-del" title="Hapus kelompok" aria-label="Hapus kelompok"><?= icon('trash', 14) ?></button></span></div>
  <div class="grp-cols" style="grid-template-columns:repeat(<?= count($simple) ?>,minmax(0,1fr))">
  <?php foreach ($simple as $c): ?>
    <label><span><?= e($c['label']) ?></span><textarea data-k="<?= e($c['k']) ?>"<?= $nm($c['k']) ?> rows="4" maxlength="<?= GRP_MAX_CHARS ?>" placeholder="<?= e($c['ph']) ?>"><?= e($g[$c['k']] ?? '') ?></textarea></label>
  <?php endforeach ?>
  </div>
  <?php foreach ($comp as $c): ?>
    <div class="grp-ctl-wrap">
      <span class="grp-ctl-h"><?= e($c['label']) ?> <small class="muted">isi dari tingkat paling efektif; kosongkan tingkat yang tidak berlaku</small></span>
      <div class="grp-ctl">
      <?php foreach ($c['parts'] as $i => $p): ?>
        <label><span><b><?= $i + 1 ?></b> <?= e($p['label']) ?> <small><?= e($p['hint']) ?></small></span><textarea data-k="<?= e($p['k']) ?>"<?= $nm($p['k']) ?> rows="3" maxlength="<?= GRP_MAX_CHARS ?>" placeholder="<?= e($p['ph']) ?>"><?= e($g[$p['k']] ?? '') ?></textarea></label>
      <?php endforeach ?>
      </div>
      <?php if (trim((string)($g[$c['k']] ?? '')) !== ''): ?>
        <label class="grp-legacy"><span>Pengendalian lama (belum dipilah) <small>pindahkan ke tingkat di atas, lalu kosongkan kolom ini</small></span><textarea data-k="<?= e($c['k']) ?>"<?= $nm($c['k']) ?> rows="3" maxlength="<?= GRP_MAX_CHARS ?>"><?= e($g[$c['k']]) ?></textarea></label>
      <?php endif ?>
    </div>
  <?php endforeach ?>
</div>
<?php }

/** Blok kelompok textarea pada form; $groups = kelompok yang sudah ada (kosong = satu kelompok kosong) */
function grp_editor(string $t, array $groups, ?string $err = null, array $vals = [], ?string $errR = null): void
{
    $def = grp_def($t);
    if (!$groups) $groups = [array_fill_keys(array_column($def['cols'], 'k'), '')];
    ?>
    <section class="grp-editor" data-grp>
      <h3 class="sub" style="margin:0 0 4px"><?= e($def['section']) ?></h3>
      <small class="muted"><?= e($def['hint']) ?></small>
      <?php if ($err): ?><small class="err" style="display:block;margin-top:6px"><?= e($err) ?></small><?php endif ?>
      <div class="grp-list">
        <?php foreach (array_values($groups) as $i => $g) grp_item($def, $i + 1, $g); ?>
      </div>
      <template class="grp-tpl"><?php grp_item($def, 0, []); ?></template>
      <button type="button" class="btn grp-add"><?= icon('plus', 15) ?> Tambah Kelompok</button>
    </section>
    <?php if ($t === 'hira') hira_residual_panel($vals, $errR); ?>
<?php }

// ---------------------------------------------------------------- baca satu dokumen (detail, PDF, ekspor)

function grp_fetch(string $e, int $id): ?array
{
    if (!grp_def($e) || $id <= 0) return null;
    $emp = $e === 'jsa' ? 't.prepared_by' : 't.pic_id';
    $s = db()->prepare('SELECT t.*, (SELECT name FROM departments WHERE id = t.department_id) AS dept_name,'
        . " (SELECT nik FROM employees WHERE id = $emp) AS emp_nik, (SELECT name FROM employees WHERE id = $emp) AS emp_name,"
        . " (SELECT position FROM employees WHERE id = $emp) AS emp_pos FROM `$e` t WHERE t.id = ? AND t.deleted_at IS NULL");
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function grp_person(array $r): string
{
    $n = trim((string)($r['emp_name'] ?? '')); if ($n === '') return '—';
    $nik = trim((string)($r['emp_nik'] ?? ''));
    return ($nik !== '' ? $nik . ' · ' : '') . $n;
}

function grp_title(string $e, array $r): string { return (string)($e === 'jsa' ? ($r['job_title'] ?? '') : ($r['activity'] ?? '')); }

/** Label + warna status: [teks, hex warna PDF, kelas CSS] */
function grp_state(string $e, array $r): array
{
    if ($e === 'jsa') {
        $s = (string)($r['status'] ?? 'Draft');
        return ['JSA ' . $s, $s === 'Disetujui' ? '#0f766e' : ($s === 'Kedaluwarsa' ? '#b42318' : '#6b7f7b'), $s === 'Disetujui' ? 'green' : ($s === 'Kedaluwarsa' ? 'red' : 'gray')];
    }
    $lv = (string)($r['risk_level'] ?? '');
    $txt = 'Risiko awal ' . ($lv ?: '—') . ' · Skor ' . ($r['risk_score'] ?? '—');
    if ($red = hira_reduction($r)) {   // sudah dinilai residual: status mengikuti risiko residual
        $lv = (string)(($r['residual_level'] ?? '') ?: hira_level($red['res']));
        $txt .= ' → residual ' . $lv . ' · Skor ' . $red['res'];
    }
    $c = $lv === 'Rendah' ? ['#0f766e', 'green'] : ($lv === 'Sedang' ? ['#c98324', 'amber'] : (in_array($lv, ['Tinggi', 'Ekstrem'], true) ? ['#b42318', 'red'] : ['#6b7f7b', 'gray']));
    return [$txt, $c[0], $c[1]];
}

/** Baris informasi [label, nilai] */
function grp_info(string $e, array $r): array
{
    if ($e === 'jsa') return [
        ['Kode', (string)$r['code']], ['Nama Pekerjaan', (string)$r['job_title']], ['Departemen', (string)(($r['dept_name'] ?? '') ?: '—')],
        ['Disusun Oleh', grp_person($r)], ['Tanggal', fdate($r['jsa_date'] ?? null)], ['Status', (string)(($r['status'] ?? '') ?: '—')],
    ];
    return array_merge(
        [['Kode', (string)$r['code']], ['Aktivitas / Proses', (string)$r['activity']], ['Departemen', (string)(($r['dept_name'] ?? '') ?: '—')]],
        hira_info_rows($r, grp_rows($e, $r)),   // risiko awal, residual, penurunan, hierarki yang dipakai (includes/hira.php)
        [['PIC', grp_person($r)], ['Jadwal Review', fdate($r['review_date'] ?? null)], ['Status', (string)(($r['status'] ?? '') ?: '—')]]
    );
}

/** Kotak pengesahan [peran, nama, keterangan] */
function grp_signers(string $e, array $r): array
{
    $pos = trim((string)($r['emp_pos'] ?? ''));
    return [
        [$e === 'jsa' ? 'Disusun oleh' : 'PIC / Penyusun', trim((string)($r['emp_name'] ?? '')), $pos !== '' ? $pos : ($e === 'jsa' ? 'Penyusun JSA' : 'PIC risiko')],
        ['Diperiksa · Supervisor / HSE', '', 'Petugas HSE'],
        ['Disetujui', '', 'HSE Manager'],
    ];
}

// ---------------------------------------------------------------- HTML

/** Tabel kelompok (layar & cetak) */
function grp_html_table(string $e, array $groups): void
{
    $def = grp_def($e);
    if (!$groups) { echo '<div class="alert amber-note">Belum ada isi.</div>'; return; } ?>
    <div class="tbl-wrap"><table class="tbl grp-tbl">
      <thead><tr><th style="width:44px">No</th><?php foreach ($def['cols'] as $c): ?><th><?= e($c['label']) ?></th><?php endforeach ?></tr></thead>
      <tbody>
      <?php foreach (array_values($groups) as $i => $g): ?>
        <tr><td class="muted"><?= $i + 1 ?></td>
        <?php foreach ($def['cols'] as $c): ?><td><?= grp_cell_html($c, $g) ?></td><?php endforeach ?>
        </tr>
      <?php endforeach ?>
      </tbody></table></div>
<?php }

// ---------------------------------------------------------------- PDF

/** Tabel kelompok pada PDF: sel membungkus teks, baris panjang dipotong antarhalaman; lebar kolom menurut bobot 'w' (bawaan 1) */
function grp_pdf_table(RecPdf $d, array $def, array $groups): void
{
    $p = $d->p; $cols = $def['cols'];
    if (!$groups) { $d->para('Belum ada isi.', 10, RecPdf::MUT); return; }
    $noW = 28.0; $size = 8.5; $lh = 11.0; $pad = 6.0; $line = '#cdd8d5';
    $wt = array_map(fn($c) => (float)($c['w'] ?? 1), $cols); $tw = array_sum($wt);
    $ws = []; $xs = []; $acc = 40 + $noW;
    foreach ($wt as $i => $x) { $ws[$i] = (515.0 - $noW) * $x / $tw; $xs[$i] = $acc; $acc += $ws[$i]; }
    $head = function () use ($d, $p, $cols, $noW, $xs): void {
        $p->rect(40, $d->y - 10, 515, 17, RecPdf::TEAL);
        $p->text(40 + $noW / 2, $d->y + 1.5, 'NO', 6.5, true, '#ffffff', .4, 'c');
        foreach ($cols as $i => $c) $p->text($xs[$i] + 6, $d->y + 1.5, mb_strtoupper($c['label']), 6.5, true, '#ffffff', .4);
        $d->y += 7;
    };
    $d->need(70);
    $head();
    foreach (array_values($groups) as $gi => $g) {
        $cells = [];
        foreach ($cols as $ci => $c) { $t = grp_cell_text($c, $g); $cells[] = $t === '' ? ['—'] : $p->wrap($t, $ws[$ci] - 12, $size); }
        $n = max(array_map('count', $cells)); $i = 0;
        while ($i < $n) {
            $left = $n - $i;
            $space = (int)floor((RecPdf::LIMIT - $d->y - 2 * $pad) / $lh);
            if ($space < min(2, $left)) { $d->newPage(); $head(); continue; }
            $take = max(1, min($left, $space));
            $h = $take * $lh + 2 * $pad;
            $p->rect(40, $d->y, $noW, $h, null, $line, .5);
            if ($i === 0) $p->text(40 + $noW / 2, $d->y + $pad + 8, (string)($gi + 1), $size, true, RecPdf::INK, 0, 'c');
            foreach ($cells as $ci => $lines) {
                $x = $xs[$ci];
                $p->rect($x, $d->y, $ws[$ci], $h, null, $line, .5);
                foreach (array_slice($lines, $i, $take) as $k => $l) $p->text($x + 6, $d->y + $pad + 8 + $k * $lh, $l, $size, false, RecPdf::INK);
            }
            $d->y += $h; $i += $take;
            if ($i < $n) { $d->newPage(); $head(); }
        }
    }
    $d->gap(10);
}

function grp_build_pdf(string $e, array $r, string $printedBy): string
{
    require_once __DIR__ . '/records.php';   // RecPdf + SimplePdf
    $def = grp_def($e); $code = (string)$r['code']; $st = grp_state($e, $r);
    $d = new RecPdf(mb_strtoupper(brand_company()) . ' · ' . mb_strtoupper($def['label']) . ' (LANJUTAN)', $code);
    $d->cover('KODE DOKUMEN', $code, $def['pdfTitle'], $def['pdfSub'], [$st[0], $st[1]]);
    $d->section('Informasi');
    $d->rows(grp_info($e, $r));
    $d->gap(10);
    $d->section($def['section']);
    grp_pdf_table($d, $def, grp_rows($e, $r));
    $d->sign(grp_signers($e, $r));
    return $d->finish($printedBy, $code, $code);
}

// ---------------------------------------------------------------- Word / Excel (HTML yang dibuka Word / Excel)

function grp_export_html(string $e, array $r, string $f, string $printedBy): string
{
    $def = grp_def($e); $groups = grp_rows($e, $r);
    $h = fn($v) => nl2br(htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'));
    ob_start(); ?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">
<head><meta charset="utf-8"><title><?= e($r['code']) ?></title>
<style>
body{font-family:Calibri,Arial,sans-serif;font-size:11pt;color:#10302c}
h1{font-size:16pt;margin:0}h2{font-size:12pt;margin:14pt 0 4pt;color:#0f766e}
table{border-collapse:collapse}
.inf td{border:0;padding:2pt 8pt 2pt 0;vertical-align:top}.inf td.l{color:#6b7f7b;width:150pt}
.grp th{background:#0f766e;color:#ffffff;text-align:left;border:1px solid #0b5e57;padding:5pt 7pt}
.grp td{border:1px solid #9fb3af;padding:5pt 7pt;vertical-align:top}
.sg td{border:1px solid #9fb3af;width:170pt;height:80pt;vertical-align:top;padding:6pt}
</style></head>
<body>
<h1><?= e(mb_strtoupper(brand_company())) ?></h1>
<p><?= e(brand()['system']) ?><br><b><?= e($def['print']) ?> · <?= e($r['code']) ?></b></p>
<table class="inf">
<?php foreach (grp_info($e, $r) as $row): ?><tr><td class="l"><?= e($row[0]) ?></td><td><b><?= $h($row[1]) ?></b></td></tr><?php endforeach ?>
</table>
<h2><?= e($def['section']) ?></h2>
<table class="grp" border="1" cellspacing="0" cellpadding="4">
<tr><th style="width:30pt">No</th><?php foreach ($def['cols'] as $c): ?><th><?= e($c['label']) ?></th><?php endforeach ?></tr>
<?php if (!$groups): ?><tr><td colspan="<?= count($def['cols']) + 1 ?>">Belum ada isi.</td></tr><?php endif ?>
<?php foreach ($groups as $i => $g): ?><tr><td><?= $i + 1 ?></td><?php foreach ($def['cols'] as $c): ?><td><?= grp_cell_html($c, $g, false) ?></td><?php endforeach ?></tr><?php endforeach ?>
</table>
<?php if ($f === 'doc'): ?>
<h2>Pengesahan</h2>
<table class="sg"><tr>
<?php foreach (grp_signers($e, $r) as $b): ?><td><b><?= e(mb_strtoupper($b[0])) ?></b><br>Tanggal : ...... / ...... / ..........<br><br><br><br><b><?= e($b[1] !== '' ? $b[1] : '(................................)') ?></b><br><?= e($b[2]) ?></td><?php endforeach ?>
</tr></table>
<?php endif ?>
<p style="font-size:9pt;color:#6b7f7b">Dicetak oleh <?= e($printedBy) ?> · <?= e(fdate(date('Y-m-d')) . ' ' . date('H.i')) ?> · <?= e(brand_company()) ?> · QHSES ERP</p>
</body></html>
<?php return (string)ob_get_clean(); }
