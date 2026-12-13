<?php
/**
 * Penulis PDF minimal (tanpa library): halaman A4 (satu atau lebih), font bawaan Helvetica,
 * teks / garis / kotak / QR vektor / gambar JPEG. Koordinat memakai titik (pt) dengan asal kiri-atas.
 */
final class SimplePdf
{
    public const W = 595.28;
    public const H = 841.89;
    /** @var array<int,array> tiap halaman: ['c' => perintah konten, 'im' => indeks gambar yang dipakai] */
    private array $pages = [['c' => [], 'im' => []]];
    private int $cur = 0;
    /** true: semua halaman lanskap (lebar H, tinggi W); koordinat tetap asal kiri-atas */
    public bool $landscape = false;
    /** @var array<int,array> gambar JPEG unik: [data, w, h, colorspace] */
    private array $imgs = [];
    private array $imgKey = [];

    // Lebar huruf (per 1000 unit) untuk kode WinAnsi 32..255
    private const WR = [
        278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,
        556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,
        1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,
        667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,
        333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,
        556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,761,
        556,556,222,556,333,1000,556,556,333,1000,667,333,1000,556,611,556,
        556,222,222,333,333,350,556,1000,333,1000,500,333,944,556,500,667,
        278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,
        400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,
        667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,
        722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,
        556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,
        556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500,
    ];
    private const WB = [
        278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,
        556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,
        975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,
        667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,
        333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,
        611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,761,
        556,611,278,556,500,1000,556,556,333,1000,667,333,1000,611,611,611,
        611,278,278,500,500,350,556,1000,333,1000,556,333,944,611,500,667,
        278,333,556,556,556,556,280,556,333,737,370,556,584,333,737,333,
        400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,
        722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,
        722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,
        556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,
        611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556,
    ];

    private static function n(float $x): string
    {
        return rtrim(rtrim(number_format($x, 2, '.', ''), '0'), '.') ?: '0';
    }
    private static function rgb(string $h): string
    {
        $h = ltrim($h, '#');
        return self::n(hexdec(substr($h, 0, 2)) / 255) . ' ' . self::n(hexdec(substr($h, 2, 2)) / 255) . ' ' . self::n(hexdec(substr($h, 4, 2)) / 255);
    }
    /** UTF-8 -> Windows-1252 (karakter di luar WinAnsi menjadi '?') */
    private static function enc(string $t): string
    {
        return mb_convert_encoding($t, 'Windows-1252', 'UTF-8');
    }
    private static function esc(string $t): string
    {
        return str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], self::enc($t));
    }

    public function width(string $t, float $size, bool $bold = false, float $tc = 0): float
    {
        $tbl = $bold ? self::WB : self::WR; $b = self::enc($t); $len = strlen($b); $w = 0;
        for ($i = 0; $i < $len; $i++) {
            $code = ord($b[$i]);
            $w += ($code >= 32) ? $tbl[$code - 32] : 556;
        }
        return $w * $size / 1000 + $tc * $len;
    }

    /** Pecah teks menjadi baris-baris yang muat dalam $maxW */
    public function wrap(string $t, float $maxW, float $size, bool $bold = false): array
    {
        $lines = [];
        foreach (explode("\n", str_replace("\r", '', $t)) as $para) {
            $cur = '';
            foreach (explode(' ', $para) as $word) {
                while (mb_strlen($word) > 1 && $this->width($word, $size, $bold) > $maxW) { // kata terlalu panjang
                    $k = mb_strlen($word);
                    while ($k > 1 && $this->width(mb_substr($word, 0, $k), $size, $bold) > $maxW) $k--;
                    if ($cur !== '') { $lines[] = $cur; $cur = ''; }
                    $lines[] = mb_substr($word, 0, $k);
                    $word = mb_substr($word, $k);
                }
                $t2 = $cur !== '' ? $cur . ' ' . $word : $word;
                if ($this->width($t2, $size, $bold) <= $maxW) $cur = $t2;
                else { $lines[] = $cur; $cur = $word; }
            }
            $lines[] = $cur;
        }
        return $lines;
    }

    public function rect(float $x, float $y, float $w, float $h, ?string $fill = null, ?string $stroke = null, float $lw = .6): void
    {
        $o = '';
        if ($fill) $o .= self::rgb($fill) . ' rg ';
        if ($stroke) $o .= self::rgb($stroke) . ' RG ' . self::n($lw) . ' w ';
        $o .= self::n($x) . ' ' . self::n(self::H - $y - $h) . ' ' . self::n($w) . ' ' . self::n($h) . ' re ' . ($fill && $stroke ? 'B' : ($fill ? 'f' : 'S'));
        $this->pages[$this->cur]['c'][] = $o;
    }
    public function line(float $x1, float $y1, float $x2, float $y2, string $color = '#e3eae8', float $lw = .6): void
    {
        $this->pages[$this->cur]['c'][] = self::rgb($color) . ' RG ' . self::n($lw) . ' w ' . self::n($x1) . ' ' . self::n(self::H - $y1) . ' m ' . self::n($x2) . ' ' . self::n(self::H - $y2) . ' l S';
    }
    /** $y = garis dasar teks. align: l | r | c. rot = derajat (berlawanan jarum jam) */
    public function text(float $x, float $y, string $t, float $size = 10, bool $bold = false, string $color = '#10302c', float $tc = 0, string $align = 'l', float $rot = 0): void
    {
        if ($align === 'r') $x -= $this->width($t, $size, $bold, $tc);
        elseif ($align === 'c') $x -= $this->width($t, $size, $bold, $tc) / 2;
        $cmd = 'BT /' . ($bold ? 'F2' : 'F1') . ' ' . self::n($size) . ' Tf ' . self::n($tc) . ' Tc ' . self::rgb($color) . ' rg ';
        if ($rot) {
            $a = deg2rad($rot); $cs = cos($a); $sn = sin($a);
            $cmd .= number_format($cs, 4, '.', '') . ' ' . number_format($sn, 4, '.', '') . ' ' . number_format(-$sn, 4, '.', '') . ' ' . number_format($cs, 4, '.', '') . ' ' . self::n($x) . ' ' . self::n(self::H - $y) . ' Tm ';
        } else $cmd .= self::n($x) . ' ' . self::n(self::H - $y) . ' Td ';
        $this->pages[$this->cur]['c'][] = $cmd . '(' . self::esc($t) . ') Tj ET';
    }
    /** Gambar matriks QR sebagai kotak vektor */
    public function qr(array $m, float $x, float $y, float $size, string $color = '#10302c'): void
    {
        $n = count($m); $u = $size / $n; $o = self::rgb($color) . ' rg ';
        for ($r = 0; $r < $n; $r++) {
            $c = 0;
            while ($c < $n) {
                if ($m[$r][$c]) {
                    $st = $c; while ($c < $n && $m[$r][$c]) $c++;
                    $o .= self::n($x + $st * $u) . ' ' . self::n(self::H - ($y + ($r + 1) * $u)) . ' ' . self::n(($c - $st) * $u + .02) . ' ' . self::n($u + .02) . ' re ';
                } else $c++;
            }
        }
        $this->pages[$this->cur]['c'][] = $o . 'f';
    }


    // ---------- ikon SVG (viewBox 24x24, garis saja) ----------

    /**
     * Gambar ikon vektor dari markup SVG (isi tag <svg>, mis. dari icon_markup()) pada kotak (x,y) berukuran $size pt.
     * Mendukung path (M L H V C S Q A Z, absolut & relatif), line, polyline, polygon, circle, rect.
     */
    public function icon(string $markup, float $x, float $y, float $size, string $color, float $lw = 1.8): void
    {
        $k = $size / 24.0;
        $T = fn (float $ux, float $uy): string => self::n($x + $ux * $k) . ' ' . self::n(self::H - ($y + $uy * $k));
        $o = self::rgb($color) . ' RG ' . self::n(max(.2, $lw * $k)) . ' w 1 J 1 j ';
        if (!preg_match_all('/<(path|line|polyline|polygon|circle|rect)\b([^>]*?)\/?>/', $markup, $els, PREG_SET_ORDER)) return;
        foreach ($els as $el) {
            $at = [];
            if (preg_match_all('/([a-z0-9-]+)="([^"]*)"/', $el[2], $m, PREG_SET_ORDER)) foreach ($m as $a) $at[$a[1]] = $a[2];
            $f = fn (string $n): float => (float)($at[$n] ?? 0);
            switch ($el[1]) {
                case 'path':     $ops = self::svgPath((string)($at['d'] ?? '')); break;
                case 'line':     $ops = [['M', $f('x1'), $f('y1')], ['L', $f('x2'), $f('y2')]]; break;
                case 'polyline': $ops = self::svgPoints((string)($at['points'] ?? ''), false); break;
                case 'polygon':  $ops = self::svgPoints((string)($at['points'] ?? ''), true); break;
                case 'circle':   $ops = self::svgCircle($f('cx'), $f('cy'), $f('r')); break;
                default:         $ops = self::svgRect($f('x'), $f('y'), $f('width'), $f('height'), $f('rx'));
            }
            foreach ($ops as $op) {
                switch ($op[0]) {
                    case 'M': $o .= $T($op[1], $op[2]) . ' m '; break;
                    case 'L': $o .= $T($op[1], $op[2]) . ' l '; break;
                    case 'C': $o .= $T($op[1], $op[2]) . ' ' . $T($op[3], $op[4]) . ' ' . $T($op[5], $op[6]) . ' c '; break;
                    case 'Z': $o .= 'h '; break;
                }
            }
            $o .= 'S ';
        }
        $this->pages[$this->cur]['c'][] = 'q ' . trim($o) . ' Q';
    }

    private static function svgPoints(string $s, bool $close): array
    {
        preg_match_all('/[-+]?(?:\d*\.\d+|\d+\.?)/', $s, $m);
        $n = array_map('floatval', $m[0]); $ops = [];
        for ($i = 0; $i + 1 < count($n); $i += 2) $ops[] = [$i === 0 ? 'M' : 'L', $n[$i], $n[$i + 1]];
        if ($close && $ops) $ops[] = ['Z'];
        return $ops;
    }
    private static function svgCircle(float $cx, float $cy, float $r): array
    {
        $k = $r * 0.5522847498;
        return [['M', $cx + $r, $cy],
            ['C', $cx + $r, $cy + $k, $cx + $k, $cy + $r, $cx, $cy + $r],
            ['C', $cx - $k, $cy + $r, $cx - $r, $cy + $k, $cx - $r, $cy],
            ['C', $cx - $r, $cy - $k, $cx - $k, $cy - $r, $cx, $cy - $r],
            ['C', $cx + $k, $cy - $r, $cx + $r, $cy - $k, $cx + $r, $cy], ['Z']];
    }
    private static function svgRect(float $x, float $y, float $w, float $h, float $r): array
    {
        $r = min($r, $w / 2, $h / 2);
        if ($r <= 0) return [['M', $x, $y], ['L', $x + $w, $y], ['L', $x + $w, $y + $h], ['L', $x, $y + $h], ['Z']];
        $k = $r * 0.5522847498;
        return [['M', $x + $r, $y], ['L', $x + $w - $r, $y],
            ['C', $x + $w - $r + $k, $y, $x + $w, $y + $r - $k, $x + $w, $y + $r], ['L', $x + $w, $y + $h - $r],
            ['C', $x + $w, $y + $h - $r + $k, $x + $w - $r + $k, $y + $h, $x + $w - $r, $y + $h], ['L', $x + $r, $y + $h],
            ['C', $x + $r - $k, $y + $h, $x, $y + $h - $r + $k, $x, $y + $h - $r], ['L', $x, $y + $r],
            ['C', $x, $y + $r - $k, $x + $r - $k, $y, $x + $r, $y], ['Z']];
    }
    /** Busur SVG (parameterisasi titik-ujung) -> kurva Bezier kubik, maksimal 90 derajat per segmen */
    private static function svgArc(float $x1, float $y1, float $rx, float $ry, float $phi, bool $fa, bool $fs, float $x2, float $y2): array
    {
        if ($rx == 0 || $ry == 0 || ($x1 == $x2 && $y1 == $y2)) return [['L', $x2, $y2]];
        $rx = abs($rx); $ry = abs($ry);
        $p = deg2rad($phi); $c = cos($p); $s = sin($p);
        $dx = ($x1 - $x2) / 2; $dy = ($y1 - $y2) / 2;
        $x1p = $c * $dx + $s * $dy; $y1p = -$s * $dx + $c * $dy;
        $l = ($x1p * $x1p) / ($rx * $rx) + ($y1p * $y1p) / ($ry * $ry);
        if ($l > 1) { $q = sqrt($l); $rx *= $q; $ry *= $q; }
        $den = $rx * $rx * $y1p * $y1p + $ry * $ry * $x1p * $x1p;
        $num = $rx * $rx * $ry * $ry - $rx * $rx * $y1p * $y1p - $ry * $ry * $x1p * $x1p;
        $co = $den > 0 ? sqrt(max(0.0, $num / $den)) : 0.0;
        if ($fa === $fs) $co = -$co;
        $cxp = $co * $rx * $y1p / $ry; $cyp = -$co * $ry * $x1p / $rx;
        $cx = $c * $cxp - $s * $cyp + ($x1 + $x2) / 2; $cy = $s * $cxp + $c * $cyp + ($y1 + $y2) / 2;
        $ux = ($x1p - $cxp) / $rx; $uy = ($y1p - $cyp) / $ry; $vx = (-$x1p - $cxp) / $rx; $vy = (-$y1p - $cyp) / $ry;
        $t1 = atan2($uy, $ux);
        $dt = atan2($ux * $vy - $uy * $vx, $ux * $vx + $uy * $vy);
        if (!$fs && $dt > 0) $dt -= 2 * M_PI; elseif ($fs && $dt < 0) $dt += 2 * M_PI;
        $n = max(1, (int)ceil(abs($dt) / (M_PI / 2) - 1e-9)); $d = $dt / $n; $al = 4 / 3 * tan($d / 4);
        $pt = fn (float $a): array => [$cx + $rx * cos($a) * $c - $ry * sin($a) * $s, $cy + $rx * cos($a) * $s + $ry * sin($a) * $c];
        $dv = fn (float $a): array => [-$rx * sin($a) * $c - $ry * cos($a) * $s, -$rx * sin($a) * $s + $ry * cos($a) * $c];
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $a1 = $t1 + $i * $d; $a2 = $a1 + $d;
            $P1 = $pt($a1); $P2 = $pt($a2); $D1 = $dv($a1); $D2 = $dv($a2);
            $out[] = ['C', $P1[0] + $al * $D1[0], $P1[1] + $al * $D1[1], $P2[0] - $al * $D2[0], $P2[1] - $al * $D2[1], $P2[0], $P2[1]];
        }
        return $out;
    }
    /** Atribut d SVG -> daftar operasi M/L/C/Z mutlak */
    private static function svgPath(string $d): array
    {
        preg_match_all('/[MmLlHhVvCcSsQqAaZz]|[-+]?(?:\d*\.\d+|\d+\.?)(?:[eE][-+]?\d+)?/', $d, $m);
        $t = $m[0]; $cnt = count($t); $i = 0; $ops = [];
        $cx = $cy = $sx = $sy = 0.0; $cmd = ''; $lc = null;
        $need = ['M' => 2, 'L' => 2, 'H' => 1, 'V' => 1, 'C' => 6, 'S' => 4, 'Q' => 4, 'A' => 7, 'Z' => 0];
        while ($i < $cnt) {
            if (preg_match('/^[A-Za-z]$/', $t[$i])) { $cmd = $t[$i]; $i++; }
            elseif ($cmd === 'M') $cmd = 'L';
            elseif ($cmd === 'm') $cmd = 'l';
            if ($cmd === '') break;
            $u = strtoupper($cmd); $rel = $cmd !== $u;
            if ($u === 'Z') { $ops[] = ['Z']; $cx = $sx; $cy = $sy; $lc = null; continue; }
            $k = $need[$u]; if ($i + $k > $cnt) break;
            $a = []; for ($j = 0; $j < $k; $j++) $a[] = (float)$t[$i++];
            $ox = $rel ? $cx : 0.0; $oy = $rel ? $cy : 0.0;
            switch ($u) {
                case 'M': $cx = $ox + $a[0]; $cy = $oy + $a[1]; $sx = $cx; $sy = $cy; $ops[] = ['M', $cx, $cy]; $lc = null; break;
                case 'L': $cx = $ox + $a[0]; $cy = $oy + $a[1]; $ops[] = ['L', $cx, $cy]; $lc = null; break;
                case 'H': $cx = $ox + $a[0]; $ops[] = ['L', $cx, $cy]; $lc = null; break;
                case 'V': $cy = $oy + $a[0]; $ops[] = ['L', $cx, $cy]; $lc = null; break;
                case 'C':
                    $ops[] = ['C', $ox + $a[0], $oy + $a[1], $ox + $a[2], $oy + $a[3], $ox + $a[4], $oy + $a[5]];
                    $lc = [$ox + $a[2], $oy + $a[3]]; $cx = $ox + $a[4]; $cy = $oy + $a[5]; break;
                case 'S':
                    $x1 = $lc ? 2 * $cx - $lc[0] : $cx; $y1 = $lc ? 2 * $cy - $lc[1] : $cy;
                    $ops[] = ['C', $x1, $y1, $ox + $a[0], $oy + $a[1], $ox + $a[2], $oy + $a[3]];
                    $lc = [$ox + $a[0], $oy + $a[1]]; $cx = $ox + $a[2]; $cy = $oy + $a[3]; break;
                case 'Q':
                    $qx = $ox + $a[0]; $qy = $oy + $a[1]; $ex = $ox + $a[2]; $ey = $oy + $a[3];
                    $ops[] = ['C', $cx + 2 / 3 * ($qx - $cx), $cy + 2 / 3 * ($qy - $cy), $ex + 2 / 3 * ($qx - $ex), $ey + 2 / 3 * ($qy - $ey), $ex, $ey];
                    $cx = $ex; $cy = $ey; $lc = null; break;
                case 'A':
                    $ex = $ox + $a[5]; $ey = $oy + $a[6];
                    foreach (self::svgArc($cx, $cy, $a[0], $a[1], $a[2], $a[3] != 0, $a[4] != 0, $ex, $ey) as $seg) $ops[] = $seg;
                    $cx = $ex; $cy = $ey; $lc = null; break;
            }
        }
        return $ops;
    }

    // ---------- halaman & gambar ----------
    public function addPage(): int
    {
        $this->pages[] = ['c' => [], 'im' => []];
        return $this->cur = count($this->pages) - 1;
    }
    public function pageCount(): int { return count($this->pages); }
    public function setPage(int $i): void { if (isset($this->pages[$i])) $this->cur = $i; }

    /** Baca dimensi & ruang warna JPEG. Mengembalikan [w, h, 'DeviceRGB'|'DeviceGray'] atau null. */
    public static function jpegInfo(string $data): ?array
    {
        $i = @getimagesizefromstring($data);
        if (!$i || $i[2] !== IMAGETYPE_JPEG) return null;
        $ch = $i['channels'] ?? 3;
        if ($ch === 3) $cs = 'DeviceRGB'; elseif ($ch === 1) $cs = 'DeviceGray'; else return null; // CMYK tidak didukung
        return [(int)$i[0], (int)$i[1], $cs];
    }
    /** Gambar JPEG diletakkan di dalam kotak ($bx,$by,$bw,$bh), proporsi dijaga, rata tengah. */
    public function imageFit(string $jpeg, float $bx, float $by, float $bw, float $bh): bool
    {
        $info = self::jpegInfo($jpeg);
        if (!$info) return false;
        [$w, $h, $cs] = $info;
        $key = md5($jpeg);
        if (!isset($this->imgKey[$key])) { $this->imgs[] = [$jpeg, $w, $h, $cs]; $this->imgKey[$key] = count($this->imgs) - 1; }
        $idx = $this->imgKey[$key];
        $sc = min($bw / $w, $bh / $h); $dw = $w * $sc; $dh = $h * $sc;
        $x = $bx + ($bw - $dw) / 2; $y = $by + ($bh - $dh) / 2;
        $this->pages[$this->cur]['im'][$idx] = true;
        $this->pages[$this->cur]['c'][] = 'q ' . self::n($dw) . ' 0 0 ' . self::n($dh) . ' ' . self::n($x) . ' ' . self::n(self::H - $y - $dh) . ' cm /Im' . $idx . ' Do Q';
        return true;
    }

    public function output(string $title = 'Dokumen'): string
    {
        // Nomor objek: 1 katalog, 2 daftar halaman, 3-4 font, 5 info, lalu gambar, lalu (halaman, konten) berpasangan
        $nImg = count($this->imgs); $firstImg = 6; $firstPage = $firstImg + $nImg; $np = count($this->pages);
        $objs = [];
        $kids = [];
        for ($p = 0; $p < $np; $p++) $kids[] = ($firstPage + $p * 2) . ' 0 R';
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $np . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objs[5] = '<< /Title (' . self::esc($title) . ') /Producer (Padli QHSES) >>';
        foreach ($this->imgs as $k => [$data, $w, $h, $cs])
            $objs[$firstImg + $k] = '<< /Type /XObject /Subtype /Image /Width ' . $w . ' /Height ' . $h . ' /ColorSpace /' . $cs
                . ' /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($data) . " >>\nstream\n" . $data . "\nendstream";
        foreach ($this->pages as $p => $pg) {
            $po = $firstPage + $p * 2; $co = $po + 1;
            $xo = '';
            if ($pg['im']) { $xo = ' /XObject << '; foreach (array_keys($pg['im']) as $ix) $xo .= '/Im' . $ix . ' ' . ($firstImg + $ix) . ' 0 R '; $xo .= '>>'; }
            $content = implode("\n", $pg['c']);
            $mw = $this->landscape ? self::H : self::W; $mh = $this->landscape ? self::W : self::H;
            if ($this->landscape) $content = 'q 1 0 0 1 0 ' . self::n($mh - self::H) . " cm\n" . $content . "\nQ";
            $objs[$po] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::n($mw) . ' ' . self::n($mh) . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>' . $xo . ' >> /Contents ' . $co . ' 0 R >>';
            $objs[$co] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        }
        ksort($objs);
        $o = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offs = [];
        foreach ($objs as $num => $b) { $offs[$num] = strlen($o); $o .= $num . " 0 obj\n" . $b . "\nendobj\n"; }
        $x = strlen($o); $cnt = count($objs) + 1;
        $o .= "xref\n0 " . $cnt . "\n0000000000 65535 f \n";
        foreach ($offs as $ofs) $o .= sprintf("%010d 00000 n \n", $ofs);
        $o .= "trailer\n<< /Size " . $cnt . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . $x . "\n%%EOF";
        return $o;
    }
}
