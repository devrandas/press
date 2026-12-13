<?php
/**
 * Baca & tulis berkas Excel (.xlsx) sederhana tanpa library tambahan.
 * Syarat server: ekstensi PHP zip (ZipArchive) dan dom (umumnya aktif bawaan).
 *
 *   xlsx_available()                      -> bool
 *   xlsx_read($path, $sheetName = null)   -> array baris (tiap baris = array sel bertipe string, indeks 0..n)
 *   xlsx_write($sheets, $downloadName)    -> kirim berkas .xlsx ke peramban
 *   csv_read($path)                       -> array baris dari CSV (pemisah , atau ; terdeteksi otomatis)
 *   xlsx_col($i)                          -> huruf kolom (0 => A)
 *
 * Sel tanggal (format tanggal Excel) dikembalikan sebagai 'Y-m-d'. Angka dikembalikan sebagai teks
 * tanpa notasi ilmiah (mis. 6281234567890, bukan 6.28E+12).
 */

const XLSX_NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

function xlsx_available(): bool { return class_exists('ZipArchive') && class_exists('DOMDocument'); }

// Batas pengaman saat MEMBACA .xlsx (cegah "zip bomb" dan serangan entitas XML): ukuran isi setelah dibuka, bukan ukuran unggahan.
const XLSX_MAX_ENTRY_BYTES = 41943040;    // 40 MB per komponen (lembar, sharedStrings, dst.)
const XLSX_MAX_TOTAL_BYTES = 125829120;   // 120 MB seluruh komponen
const XLSX_MAX_ENTRIES     = 2000;        // jumlah komponen dalam zip

/** Periksa daftar isi zip sebelum ada yang dibaca. Melempar RuntimeException bila tidak wajar. */
function xlsx_guard(ZipArchive $z): void
{
    if ($z->numFiles > XLSX_MAX_ENTRIES) throw new RuntimeException('Berkas Excel tidak wajar (terlalu banyak komponen di dalamnya).');
    $total = 0;
    for ($i = 0; $i < $z->numFiles; $i++) {
        $st = $z->statIndex($i);
        if (!$st) continue;
        $name = (string)$st['name'];
        if (strpos($name, '..') !== false || substr($name, 0, 1) === '/' || strpos($name, '\\') !== false)
            throw new RuntimeException('Berkas Excel tidak valid (nama komponen mencurigakan).');
        $size = (int)$st['size']; $total += $size;
        if ($size > XLSX_MAX_ENTRY_BYTES || $total > XLSX_MAX_TOTAL_BYTES)
            throw new RuntimeException('Isi berkas Excel terlalu besar setelah dibuka (maksimal ' . (int)(XLSX_MAX_ENTRY_BYTES / 1048576) . ' MB per lembar). Kurangi jumlah baris atau pakai CSV.');
    }
}

function xlsx_col(int $i): string
{
    $s = '';
    for ($n = $i + 1; $n > 0; $n = intdiv($n - 1, 26)) $s = chr(65 + ($n - 1) % 26) . $s;
    return $s;
}
function xlsx_col_index(string $letters): int
{
    $n = 0; $letters = strtoupper($letters);
    for ($i = 0, $l = strlen($letters); $i < $l; $i++) $n = $n * 26 + (ord($letters[$i]) - 64);
    return $n - 1;
}

// ------------------------------------------------------------------ BACA

function xlsx_dom(ZipArchive $z, string $name): ?DOMDocument
{
    $x = $z->getFromName($name, XLSX_MAX_ENTRY_BYTES + 1);   // dibatasi saat dibaca, tidak percaya ukuran yang tertulis di header zip
    if ($x === false || $x === '') return null;
    if (strlen($x) > XLSX_MAX_ENTRY_BYTES) throw new RuntimeException('Isi berkas Excel terlalu besar setelah dibuka.');
    // Dokumen Office tidak memakai DTD / entitas. Menolaknya menutup XXE dan "billion laughs".
    if (stripos($x, '<!DOCTYPE') !== false || stripos($x, '<!ENTITY') !== false) throw new RuntimeException('Berkas Excel ditolak: mengandung deklarasi DTD / entitas XML.');
    $d = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $ok = $d->loadXML($x, LIBXML_NONET | LIBXML_COMPACT);   // tanpa LIBXML_PARSEHUGE: batas bawaan libxml2 tetap aktif
    libxml_clear_errors(); libxml_use_internal_errors($prev);
    if ($ok && $d->doctype !== null) throw new RuntimeException('Berkas Excel ditolak: mengandung DTD.');
    return $ok ? $d : null;
}

/** Teks seluruh <t> di bawah satu simpul (untuk shared string & inline string, termasuk rich text) */
function xlsx_node_text(DOMNode $n): string
{
    $out = '';
    foreach ($n->childNodes as $c) {
        if (!($c instanceof DOMElement)) continue;
        if ($c->localName === 't') $out .= $c->textContent;
        elseif ($c->localName === 'r') { foreach ($c->childNodes as $t) if ($t instanceof DOMElement && $t->localName === 't') $out .= $t->textContent; }
        // rPh (furigana) sengaja diabaikan
    }
    return $out;
}

/** Indeks format sel (cellXfs) yang berformat tanggal / waktu */
function xlsx_date_styles(ZipArchive $z): array
{
    $d = xlsx_dom($z, 'xl/styles.xml');
    if (!$d) return [];
    $custom = [];
    foreach ($d->getElementsByTagNameNS('*', 'numFmt') as $nf) $custom[(int)$nf->getAttribute('numFmtId')] = (string)$nf->getAttribute('formatCode');
    $builtin = [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47];
    $isDate = function (int $id) use ($custom, $builtin): bool {
        if (in_array($id, $builtin, true)) return true;
        if (!isset($custom[$id])) return false;
        $f = preg_replace('/"[^"]*"|\\\\.|\[[^\]]*\]|_.|\*./', '', $custom[$id]);   // buang teks bertanda kutip, [Red], padding
        return (bool)preg_match('/[dmyhs]/i', (string)$f);
    };
    $out = []; $i = 0;
    foreach ($d->getElementsByTagNameNS('*', 'cellXfs') as $xfs) {
        foreach ($xfs->childNodes as $xf) {
            if (!($xf instanceof DOMElement) || $xf->localName !== 'xf') continue;
            if ($isDate((int)$xf->getAttribute('numFmtId'))) $out[$i] = true;
            $i++;
        }
        break;
    }
    return $out;
}

function xlsx_serial_to_date(float $v): string
{
    // sistem tanggal 1900 (Excel menganggap 1900 kabisat: serial >= 61 digeser 1 hari); 25569 = 1970-01-01
    $days = (int)floor($v);
    if ($days < 1) return '';
    $ts = ($days - ($days >= 61 ? 25569 : 25568)) * 86400;
    return gmdate('Y-m-d', $ts);
}

function xlsx_num_text(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '' || !is_numeric($raw)) return $raw;
    if (preg_match('/^-?\d+$/', $raw)) return $raw;
    $f = (float)$raw;
    if (abs($f) < 1e15 && floor($f) == $f) return number_format($f, 0, '.', '');   // 6.28E+12 / 5.0 -> bilangan bulat
    return rtrim(rtrim(sprintf('%.10F', $f), '0'), '.');
}

/**
 * Baca satu lembar. $sheetName null = lembar bernama "Data" bila ada, selain itu lembar pertama.
 * Melempar RuntimeException bila berkas tidak dapat dibaca.
 */
function xlsx_read(string $path, ?string $sheetName = 'Data', int $maxRows = 5000): array
{
    if (!xlsx_available()) throw new RuntimeException('Ekstensi PHP zip belum aktif di server. Unggah dalam format CSV, atau aktifkan ekstensi zip.');
    $z = new ZipArchive();
    if ($z->open($path) !== true) throw new RuntimeException('Berkas bukan Excel .xlsx yang valid (atau rusak).');
    try {
        xlsx_guard($z);
        $wb = xlsx_dom($z, 'xl/workbook.xml');
        if (!$wb) throw new RuntimeException('Berkas bukan Excel .xlsx yang valid. File .xls lama harus disimpan ulang sebagai .xlsx.');
        $rels = [];
        if ($rd = xlsx_dom($z, 'xl/_rels/workbook.xml.rels'))
            foreach ($rd->getElementsByTagNameNS('*', 'Relationship') as $r) $rels[$r->getAttribute('Id')] = (string)$r->getAttribute('Target');
        $sheets = [];
        foreach ($wb->getElementsByTagNameNS('*', 'sheet') as $s)
            $sheets[] = ['name' => (string)$s->getAttribute('name'), 'rid' => (string)$s->getAttributeNS(XLSX_NS_REL, 'id')];
        if (!$sheets) throw new RuntimeException('Berkas Excel tidak berisi lembar kerja.');
        $pick = $sheets[0];
        if ($sheetName !== null) foreach ($sheets as $s) if (strcasecmp($s['name'], $sheetName) === 0) { $pick = $s; break; }
        $target = $rels[$pick['rid']] ?? 'worksheets/sheet1.xml';
        $target = ltrim($target, '/');
        $file = strpos($target, 'xl/') === 0 ? $target : 'xl/' . $target;

        $sst = [];
        if ($sd = xlsx_dom($z, 'xl/sharedStrings.xml'))
            foreach ($sd->getElementsByTagNameNS('*', 'si') as $si) $sst[] = xlsx_node_text($si);
        $dateXf = xlsx_date_styles($z);

        $sh = xlsx_dom($z, $file);
        if (!$sh) throw new RuntimeException('Lembar kerja tidak dapat dibaca.');
        $rows = []; $seq = 0;
        foreach ($sh->getElementsByTagNameNS('*', 'row') as $row) {
            $rn = $row->hasAttribute('r') ? (int)$row->getAttribute('r') - 1 : $seq;
            $seq = $rn + 1;
            if ($rn >= $maxRows + 20) break;
            $cells = []; $ci = 0;
            foreach ($row->childNodes as $c) {
                if (!($c instanceof DOMElement) || $c->localName !== 'c') continue;
                if ($c->hasAttribute('r') && preg_match('/^([A-Z]+)/i', $c->getAttribute('r'), $m)) $ci = xlsx_col_index($m[1]);
                $t = (string)$c->getAttribute('t'); $val = '';
                $vNode = null; $isNode = null;
                foreach ($c->childNodes as $k) {
                    if (!($k instanceof DOMElement)) continue;
                    if ($k->localName === 'v') $vNode = $k; elseif ($k->localName === 'is') $isNode = $k;
                }
                if ($t === 'inlineStr' && $isNode) $val = xlsx_node_text($isNode);
                elseif ($vNode) {
                    $raw = $vNode->textContent;
                    if ($t === 's') $val = $sst[(int)$raw] ?? '';
                    elseif ($t === 'b') $val = $raw === '1' ? '1' : '0';
                    elseif ($t === 'str' || $t === 'e') $val = $t === 'e' ? '' : $raw;
                    else {   // angka (t kosong / n) atau tanggal bergaya
                        $sid = (int)$c->getAttribute('s');
                        $val = (isset($dateXf[$sid]) && is_numeric($raw)) ? xlsx_serial_to_date((float)$raw) : xlsx_num_text($raw);
                    }
                }
                $cells[$ci] = trim((string)$val);
                $ci++;
            }
            if ($cells) {
                $max = max(array_keys($cells)); $line = [];
                for ($i = 0; $i <= $max; $i++) $line[$i] = $cells[$i] ?? '';
                $rows[$rn] = $line;
            }
        }
        if (!$rows) return [];
        ksort($rows);
        $out = []; $last = -1;
        foreach ($rows as $rn => $line) {   // pertahankan baris kosong di antara agar nomor baris sama dengan di Excel
            for ($k = $last + 1; $k < $rn; $k++) $out[$k] = [];
            $out[$rn] = $line; $last = $rn;
        }
        return $out;   // kunci = nomor baris Excel - 1
    } finally {
        $z->close();
    }
}

/** Baca CSV (UTF-8 / UTF-8 BOM / Windows-1252; pemisah koma, titik koma, atau tab) */
function csv_read(string $path, int $maxRows = 5000): array
{
    $raw = (string)file_get_contents($path);
    if ($raw === '') return [];
    if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) $raw = substr($raw, 3);
    if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    $first = strtok($raw, "\n") ?: '';
    $cnt = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
    arsort($cnt); $sep = (string)array_key_first($cnt);
    $fh = fopen('php://temp', 'r+'); fwrite($fh, $raw); rewind($fh);
    $rows = []; $n = 0;
    while (($r = fgetcsv($fh, 0, $sep, '"', '')) !== false) {
        if ($r === [null]) { $rows[$n++] = []; continue; }
        $rows[$n++] = array_map(fn($v) => trim((string)$v), $r);
        if ($n > $maxRows + 20) break;
    }
    fclose($fh);
    return $rows;
}

// ------------------------------------------------------------------ TULIS

function xlsx_esc($s): string
{
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string)$s);
    return htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/**
 * Susun berkas .xlsx (ditulis bertahap ke berkas sementara, jadi aman untuk puluhan ribu baris).
 * $sheets = [[
 *   'name'   => 'Data',
 *   'rows'   => [[sel, sel, ...], ...]            // array atau generator; baris 1 = judul kolom
 *                                                 // sel: string -> teks; int / float -> angka; ['d', 'Y-m-d'] -> tanggal Excel
 *   'widths' => [18, 30, ...],                    // lebar kolom (karakter)
 *   'req'    => [true, true, false, ...],         // kolom wajib (judul teal; opsional abu-abu)
 *   'text'   => [0, 4],                           // indeks kolom berformat Teks (NIK, No. HP, dst.)
 *   'lists'  => [[kolomIdx, '"Aktif,Nonaktif"' | 'Referensi!$A$2:$A$40'], ...],   // dropdown
 *   'wrap'   => true,                             // semua sel dibungkus (lembar petunjuk)
 *   'maxrow' => 1000,                             // jangkauan dropdown
 *   'autofilter' => true                          // filter pada baris judul
 * ], ...]
 * Gaya (s): 0 biasa, 1 judul wajib, 2 judul opsional, 3 teks (@), 4 bungkus, 5 tebal, 6 tanggal yyyy-mm-dd.
 */
function xlsx_build(array $sheets, string $dest): void
{
    $z = new ZipArchive();
    if ($z->open($dest, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Tidak dapat membuat berkas Excel sementara.');
    $tmpFiles = [];
    try {
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $wbSheets = ''; $wbRels = '';
        foreach ($sheets as $i => $_) {
            $n = $i + 1;
            $ct .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wbSheets .= '<sheet name="' . xlsx_esc($sheets[$i]['name']) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
            $wbRels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        }
        $sn = count($sheets) + 1;
        $wbRels .= '<Relationship Id="rId' . $sn . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $z->addFromString('[Content_Types].xml', $ct . '</Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $wbSheets . '</sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $wbRels . '</Relationships>');
        $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="yyyy\-mm\-dd"/></numFmts>'
            . '<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0F766E"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF64748B"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="49" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyNumberFormat="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="49" fontId="1" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1" applyNumberFormat="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>');

        foreach ($sheets as $i => $sh) {
            $maxrow = (int)($sh['maxrow'] ?? 1000); $text = $sh['text'] ?? []; $wrap = !empty($sh['wrap']);
            $tmp = tempnam(sys_get_temp_dir(), 'xs'); $tmpFiles[] = $tmp;
            $fh = fopen($tmp, 'wb');
            if ($fh === false) throw new RuntimeException('Tidak dapat menulis berkas sementara.');
            $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
            $x .= '<sheetViews><sheetView workbookViewId="0"' . ($i === 0 ? ' tabSelected="1"' : '') . '>' . (!$wrap ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>' : '') . '</sheetView></sheetViews>';
            $x .= '<sheetFormatPr defaultRowHeight="15"/>';
            if (!empty($sh['widths'])) {
                $x .= '<cols>';
                foreach ($sh['widths'] as $ci => $w) $x .= '<col min="' . ($ci + 1) . '" max="' . ($ci + 1) . '" width="' . (float)$w . '" customWidth="1"' . (in_array($ci, $text, true) ? ' style="3"' : '') . '/>';
                $x .= '</cols>';
            }
            fwrite($fh, $x . '<sheetData>');
            $ri = 0; $ncols = 0;
            foreach ($sh['rows'] as $row) {
                $buf = '<row r="' . ($ri + 1) . '"' . (($ri === 0 && !$wrap) ? ' ht="32" customHeight="1"' : '') . '>';
                if ($ri === 0) $ncols = count($row);
                foreach ($row as $ci => $v) {
                    if ($v === null || $v === '') continue;
                    $ref = xlsx_col((int)$ci) . ($ri + 1);
                    $style = $wrap ? 4 : 0;
                    if ($ri === 0 && !$wrap) $style = !empty($sh['req'][$ci]) ? 1 : 2;
                    elseif ($wrap && !empty($sh['bold'][$ri])) $style = 5;
                    elseif (in_array($ci, $text, true)) $style = 3;
                    if (($ri > 0 || $wrap) && (is_int($v) || is_float($v))) {
                        $buf .= '<c r="' . $ref . '" s="' . ($style === 3 ? 0 : $style) . '"><v>' . (is_int($v) ? $v : rtrim(rtrim(sprintf('%.10F', $v), '0'), '.')) . '</v></c>';
                    } elseif (is_array($v) && ($v[0] ?? '') === 'd' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)($v[1] ?? ''), $m) && (int)$m[1] >= 1900 && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
                        $buf .= '<c r="' . $ref . '" s="6"><v>' . ((int)floor(gmmktime(0, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1]) / 86400) + 25569) . '</v></c>';
                    } else {
                        if (is_array($v)) $v = (string)($v[1] ?? '');
                        $buf .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . xlsx_esc($v) . '</t></is></c>';
                    }
                }
                fwrite($fh, $buf . '</row>');
                $ri++;
            }
            $x = '</sheetData>';
            if (!empty($sh['autofilter']) && $ri > 1 && $ncols > 0) $x .= '<autoFilter ref="A1:' . xlsx_col($ncols - 1) . $ri . '"/>';
            if (!empty($sh['lists'])) {
                $x .= '<dataValidations count="' . count($sh['lists']) . '">';
                foreach ($sh['lists'] as $L) {
                    $ci = $L[0]; $formula = $L[1]; $warn = !empty($L[2]);   // [kolom, rumus, true = hanya peringatan (boleh mengetik nilai lain)]
                    $c = xlsx_col((int)$ci);
                    $x .= '<dataValidation type="list"' . ($warn ? ' errorStyle="warning"' : '') . ' allowBlank="1" showErrorMessage="1" errorTitle="Nilai tidak dikenal" error="' . ($warn ? 'Nilai ini tidak ada di daftar. Lanjutkan hanya bila Anda yakin (nama / kode yang sama dengan di aplikasi).' : 'Pilih salah satu nilai dari daftar.') . '" sqref="' . $c . '2:' . $c . $maxrow . '"><formula1>' . xlsx_esc($formula) . '</formula1></dataValidation>';
                }
                $x .= '</dataValidations>';
            }
            fwrite($fh, $x . '</worksheet>'); fclose($fh);
            $z->addFile($tmp, 'xl/worksheets/sheet' . ($i + 1) . '.xml');
        }
        if (!$z->close()) throw new RuntimeException('Gagal menyusun berkas Excel.');
    } finally {
        foreach ($tmpFiles as $t) @unlink($t);   // addFile membaca berkas saat close(); hapus setelahnya
    }
}

/** Kirim sebagai unduhan */
function xlsx_download(array $sheets, string $filename): void
{
    if (!xlsx_available()) { http_response_code(500); exit('Ekstensi PHP zip belum aktif di server, templat Excel tidak dapat dibuat.'); }
    $tmp = tempnam(sys_get_temp_dir(), 'xl');
    try {
        xlsx_build($sheets, $tmp);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
        header('Content-Length: ' . filesize($tmp));
        header('Cache-Control: no-store');
        readfile($tmp);
    } finally {
        @unlink($tmp);
    }
    exit;
}
