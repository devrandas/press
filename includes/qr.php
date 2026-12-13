<?php
/**
 * Encoder QR Code mandiri (tanpa library / internet).
 * Mode byte, koreksi error level M, versi 1–10 (maks. ± 213 karakter).
 * Cukup untuk URL verifikasi dokumen.
 */
final class QrCode
{
    // versi => [ec codeword per blok, [[jumlah blok, data codeword per blok], ...]]
    private const EC = [
        1 => [10, [[1, 16]]], 2 => [16, [[1, 28]]], 3 => [26, [[1, 44]]], 4 => [18, [[2, 32]]],
        5 => [24, [[2, 43]]], 6 => [16, [[4, 27]]], 7 => [18, [[4, 31]]],
        8 => [22, [[2, 38], [2, 39]]], 9 => [22, [[3, 36], [2, 37]]], 10 => [26, [[4, 43], [1, 44]]],
    ];
    private const ALIGN = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34],
        7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
    ];

    private static ?array $exp = null;
    private static ?array $log = null;

    private static function initGf(): void
    {
        if (self::$exp !== null) return;
        $exp = array_fill(0, 512, 0); $log = array_fill(0, 256, 0); $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x; $log[$x] = $i; $x <<= 1;
            if ($x & 256) $x ^= 0x11d;
        }
        for ($i = 255; $i < 512; $i++) $exp[$i] = $exp[$i - 255];
        self::$exp = $exp; self::$log = $log;
    }
    private static function gmul(int $a, int $b): int
    {
        return ($a === 0 || $b === 0) ? 0 : self::$exp[self::$log[$a] + self::$log[$b]];
    }
    private static function rsEc(array $data, int $n): array
    {
        $g = [1];
        for ($i = 0; $i < $n; $i++) {
            $ng = array_fill(0, count($g) + 1, 0);
            foreach ($g as $j => $c) { $ng[$j] ^= $c; $ng[$j + 1] ^= self::gmul($c, self::$exp[$i]); }
            $g = $ng;
        }
        $res = array_fill(0, $n, 0);
        foreach ($data as $b) {
            $f = $b ^ $res[0];
            array_shift($res); $res[] = 0;
            if ($f) for ($i = 0; $i < $n; $i++) $res[$i] ^= self::gmul($g[$i + 1], $f);
        }
        return $res;
    }
    private static function bitLen(int $v): int { $n = 0; while ($v > 0) { $n++; $v >>= 1; } return $n; }
    private static function bch(int $v, int $poly): int
    {
        $pl = self::bitLen($poly);
        while (self::bitLen($v) >= $pl) $v ^= $poly << (self::bitLen($v) - $pl);
        return $v;
    }

    /** @return bool[][] matriks modul (true = gelap), tanpa quiet zone */
    public static function matrix(string $text): array
    {
        self::initGf();
        $len = strlen($text);
        $ver = 0; $cap = 0; $ec = 0; $groups = [];
        for ($v = 1; $v <= 10; $v++) {
            [$ec, $groups] = self::EC[$v]; $cap = 0;
            foreach ($groups as [$n, $k]) $cap += $n * $k;
            $cc = $v < 10 ? 8 : 16;
            if (4 + $cc + $len * 8 <= $cap * 8) { $ver = $v; break; }
        }
        if (!$ver) throw new InvalidArgumentException('Data QR terlalu panjang.');
        $cc = $ver < 10 ? 8 : 16;

        // --- bit stream
        $bits = [];
        $put = function (int $v, int $n) use (&$bits) { for ($i = $n - 1; $i >= 0; $i--) $bits[] = ($v >> $i) & 1; };
        $put(4, 4); $put($len, $cc);
        for ($i = 0; $i < $len; $i++) $put(ord($text[$i]), 8);
        $put(0, min(4, $cap * 8 - count($bits)));
        while (count($bits) % 8) $bits[] = 0;
        $cw = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $b = 0; for ($j = 0; $j < 8; $j++) $b = ($b << 1) | $bits[$i + $j];
            $cw[] = $b;
        }
        for ($i = 0; count($cw) < $cap; $i++) $cw[] = ($i % 2 === 0) ? 0xEC : 0x11;

        // --- blok + error correction
        $blocks = []; $pos = 0;
        foreach ($groups as [$n, $k]) for ($i = 0; $i < $n; $i++) { $blocks[] = array_slice($cw, $pos, $k); $pos += $k; }
        $ecs = array_map(fn($b) => self::rsEc($b, $ec), $blocks);
        $maxLen = 0; foreach ($blocks as $b) $maxLen = max($maxLen, count($b));
        $final = [];
        for ($i = 0; $i < $maxLen; $i++) foreach ($blocks as $b) if ($i < count($b)) $final[] = $b[$i];
        for ($i = 0; $i < $ec; $i++) foreach ($ecs as $e) $final[] = $e[$i];
        $fb = [];
        foreach ($final as $c) for ($i = 7; $i >= 0; $i--) $fb[] = ($c >> $i) & 1;

        // --- pola fungsi
        $size = 17 + 4 * $ver;
        $M = array_fill(0, $size, array_fill(0, $size, false));
        $F = array_fill(0, $size, array_fill(0, $size, false));
        $setf = function (int $r, int $c, bool $v) use (&$M, &$F) { $M[$r][$c] = $v; $F[$r][$c] = true; };
        $finder = function (int $r0, int $c0) use ($size, $setf) {
            for ($dr = -1; $dr <= 7; $dr++) for ($dc = -1; $dc <= 7; $dc++) {
                $r = $r0 + $dr; $c = $c0 + $dc;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) continue;
                $v = $dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6
                    && ($dr === 0 || $dr === 6 || $dc === 0 || $dc === 6 || ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4));
                $setf($r, $c, $v);
            }
        };
        $finder(0, 0); $finder(0, $size - 7); $finder($size - 7, 0);
        for ($i = 8; $i < $size - 8; $i++) { $setf(6, $i, $i % 2 === 0); $setf($i, 6, $i % 2 === 0); }
        $ap = self::ALIGN[$ver];
        foreach ($ap as $r) foreach ($ap as $c) {
            if (($r < 9 && $c < 9) || ($r < 9 && $c >= $size - 8) || ($r >= $size - 8 && $c < 9)) continue;
            for ($dr = -2; $dr <= 2; $dr++) for ($dc = -2; $dc <= 2; $dc++)
                $setf($r + $dr, $c + $dc, max(abs($dr), abs($dc)) !== 1);
        }
        $setf($size - 8, 8, true); // dark module
        for ($i = 0; $i < 9; $i++) {
            if (!$F[8][$i]) $setf(8, $i, false);
            if (!$F[$i][8]) $setf($i, 8, false);
        }
        for ($i = 0; $i < 8; $i++) {
            if (!$F[8][$size - 1 - $i]) $setf(8, $size - 1 - $i, false);
            if (!$F[$size - 1 - $i][8]) $setf($size - 1 - $i, 8, false);
        }
        if ($ver >= 7) {
            $vi = ($ver << 12) | self::bch($ver << 12, 0x1F25);
            for ($i = 0; $i < 18; $i++) {
                $b = (($vi >> $i) & 1) === 1;
                $setf(intdiv($i, 3), $size - 11 + $i % 3, $b);
                $setf($size - 11 + $i % 3, intdiv($i, 3), $b);
            }
        }

        // --- tempatkan data + pilih mask terbaik
        $place = function (int $mask) use ($size, $M, $F, $fb): array {
            $G = $M; $bi = 0; $up = true; $nfb = count($fb);
            for ($c = $size - 1; $c > 0; $c -= 2) {
                if ($c === 6) $c--;
                for ($k = 0; $k < $size; $k++) {
                    $r = $up ? $size - 1 - $k : $k;
                    foreach ([$c, $c - 1] as $cc) {
                        if ($F[$r][$cc]) continue;
                        $bit = $bi < $nfb ? $fb[$bi] : 0; $bi++;
                        switch ($mask) {
                            case 0: $m = ($r + $cc) % 2 === 0; break;
                            case 1: $m = $r % 2 === 0; break;
                            case 2: $m = $cc % 3 === 0; break;
                            case 3: $m = ($r + $cc) % 3 === 0; break;
                            case 4: $m = (intdiv($r, 2) + intdiv($cc, 3)) % 2 === 0; break;
                            case 5: $m = ($r * $cc) % 2 + ($r * $cc) % 3 === 0; break;
                            case 6: $m = (($r * $cc) % 2 + ($r * $cc) % 3) % 2 === 0; break;
                            default: $m = (($r + $cc) % 2 + ($r * $cc) % 3) % 2 === 0; break;
                        }
                        $G[$r][$cc] = ((bool)$bit) !== $m;
                    }
                }
                $up = !$up;
            }
            return $G;
        };
        $format = function (array &$G, int $mask) use ($size) {
            $fi = (($mask << 10) | self::bch($mask << 10, 0x537)) ^ 0x5412; // level M = 00
            for ($i = 0; $i < 15; $i++) {
                $b = (($fi >> $i) & 1) === 1;
                if ($i < 6) $G[$i][8] = $b; elseif ($i < 8) $G[$i + 1][8] = $b;
                elseif ($i === 8) $G[8][7] = $b; else $G[8][14 - $i] = $b;
                if ($i < 8) $G[8][$size - 1 - $i] = $b; else $G[$size - 15 + $i][8] = $b;
            }
            $G[$size - 8][8] = true;
        };
        $penalty = function (array $G) use ($size): int {
            $p = 0;
            $cols = [];
            for ($c = 0; $c < $size; $c++) { $col = []; for ($r = 0; $r < $size; $r++) $col[] = $G[$r][$c]; $cols[] = $col; }
            foreach ([$G, $cols] as $lines) foreach ($lines as $row) {
                $run = 1;
                for ($i = 1; $i < $size; $i++) {
                    if ($row[$i] === $row[$i - 1]) $run++;
                    else { if ($run >= 5) $p += $run - 2; $run = 1; }
                }
                if ($run >= 5) $p += $run - 2;
                $s = '';
                foreach ($row as $v) $s .= $v ? '1' : '0';
                $p += 40 * (substr_count($s, '10111010000') + substr_count($s, '00001011101'));
            }
            for ($r = 0; $r < $size - 1; $r++) for ($c = 0; $c < $size - 1; $c++)
                if ($G[$r][$c] === $G[$r][$c + 1] && $G[$r][$c] === $G[$r + 1][$c] && $G[$r][$c] === $G[$r + 1][$c + 1]) $p += 3;
            $dark = 0; foreach ($G as $row) foreach ($row as $v) if ($v) $dark++;
            $p += 10 * intdiv(abs($dark * 20 - $size * $size * 10), $size * $size);
            return $p;
        };
        $best = null; $bestP = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $G = $place($mask); $format($G, $mask); $p = $penalty($G);
            if ($p < $bestP) { $bestP = $p; $best = $G; }
        }
        return $best;
    }

    /** SVG vektor (satu path), dengan quiet zone 4 modul */
    public static function svg(string $text, int $px = 200, string $dark = '#10302c', string $light = '#ffffff'): string
    {
        $m = self::matrix($text); $n = count($m); $q = 4; $d = '';
        for ($r = 0; $r < $n; $r++) {
            $c = 0;
            while ($c < $n) {
                if ($m[$r][$c]) {
                    $s = $c; while ($c < $n && $m[$r][$c]) $c++;
                    $d .= 'M' . ($s + $q) . ' ' . ($r + $q) . 'h' . ($c - $s) . 'v1h-' . ($c - $s) . 'z';
                } else $c++;
            }
        }
        $t = $n + 2 * $q;
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $px . '" height="' . $px . '" viewBox="0 0 ' . $t . ' ' . $t
            . '" shape-rendering="crispEdges" role="img" aria-label="QR code verifikasi"><rect width="' . $t . '" height="' . $t
            . '" fill="' . $light . '"/><path d="' . $d . '" fill="' . $dark . '"/></svg>';
    }
}
