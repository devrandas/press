<?php
/**
 * Pencarian daftar modul (module.php) dan pencarian global (cari.php).
 *
 * - Kata kunci dipecah per spasi: SEMUA kata harus ditemukan (AND), masing-masing di SALAH SATU kolom (OR).
 * - Kolom yang dicari: teks, area teks, pilihan, email, angka, tanggal / bulan, serta LABEL kolom referensi
 *   (mis. nama departemen, nama + NIK karyawan), bukan hanya ID-nya.
 * - Tanggal dapat diketik dd-mm-yyyy atau mm-yyyy selain format basis data yyyy-mm-dd.
 * - Karakter % dan _ yang diketik pengguna dicari apa adanya (tidak menjadi wildcard).
 * - Referensi ke tabel yang tidak terdaftar di "refs" (modules.json) dilewati, tidak membuat query rusak.
 */

const SRCH_MAX_TERMS = 6;
const SRCH_MAX_LEN = 60;

/** Pecah kata kunci menjadi daftar kata (maks. 6 kata, tiap kata maks. 60 karakter) */
function srch_terms(string $q): array
{
    $q = trim(preg_replace('/\s+/u', ' ', $q));
    if ($q === '') return [];
    $out = [];
    foreach (explode(' ', $q) as $w) {
        if ($w === '') continue;
        $out[] = mb_substr($w, 0, SRCH_MAX_LEN);
        if (count($out) >= SRCH_MAX_TERMS) break;
    }
    return $out;
}

/** Pola LIKE aman: \ % _ dari pengguna di-escape (escape bawaan MySQL / MariaDB adalah backslash) */
function srch_like(string $t): string
{
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $t) . '%';
}

/** dd-mm-yyyy / dd/mm/yyyy -> yyyy-mm-dd; mm-yyyy -> yyyy-mm; selain itu null */
function srch_date_variant(string $t): ?string
{
    if (preg_match('~^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$~', $t, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3]))
        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    if (preg_match('~^(\d{1,2})[-/.](\d{4})$~', $t, $m) && (int)$m[1] >= 1 && (int)$m[1] <= 12)
        return sprintf('%04d-%02d', $m[2], $m[1]);
    return null;
}

/** Ekspresi SQL yang dicari untuk satu field, atau null bila field tidak dicari. [sql, jenis] */
function srch_field_expr(array $f, array $refs, string $alias): ?array
{
    $n = (string)($f['name'] ?? '');
    if ($n === '' || !preg_match('/^[A-Za-z0-9_]+$/', $n)) return null;
    $col = "$alias.`$n`";
    switch ($f['type'] ?? '') {
        case 'text': case 'textarea': case 'select': case 'email': return [$col, 'text'];
        case 'int': case 'num': return ["CAST($col AS CHAR)", 'num'];
        case 'date': case 'month': return ["CAST($col AS CHAR)", 'date'];
        case 'ref':
            $rt = (string)($f['ref'] ?? '');
            if ($rt === '' || !preg_match('/^[A-Za-z0-9_]+$/', $rt) || empty($refs[$rt])) return null;
            return ["(SELECT {$refs[$rt]} FROM `$rt` r WHERE r.id=$col)", 'text'];
    }
    return null;   // password, color, time, dll. tidak dicari
}

/**
 * Klausa WHERE pencarian untuk daftar field modul.
 * @return array [string $sql ('' bila tidak ada kata kunci / kolom), array $params (bernama, unik)]
 */
function srch_where(array $fields, array $refs, string $q, string $alias = 't', string $prefix = 's'): array
{
    $terms = srch_terms($q);
    if (!$terms) return ['', []];
    $exprs = [];
    foreach ($fields as $f) if ($e = srch_field_expr($f, $refs, $alias)) $exprs[] = $e;
    if (!$exprs) return ['', []];
    $and = []; $params = [];
    foreach ($terms as $i => $t) {
        $or = [];
        foreach ($exprs as $j => [$sql, $kind]) {
            $k = "{$prefix}{$i}_{$j}";
            $or[] = "$sql LIKE :$k"; $params[$k] = srch_like($t);
            if ($kind === 'date' && ($dv = srch_date_variant($t)) !== null) { $k2 = "{$k}d"; $or[] = "$sql LIKE :$k2"; $params[$k2] = srch_like($dv); }
        }
        $and[] = '(' . implode(' OR ', $or) . ')';
    }
    return ['(' . implode(' AND ', $and) . ')', $params];
}

/** Field pilihan (select) yang tampil di daftar: dasar filter dropdown pada daftar modul (maks. 3) */
function srch_filter_fields(array $fields): array
{
    $o = [];
    foreach ($fields as $f) {
        if (($f['type'] ?? '') === 'select' && !empty($f['list']) && !empty($f['opts']) && preg_match('/^[A-Za-z0-9_]+$/', (string)$f['name'])) $o[] = $f;
        if (count($o) >= 3) break;
    }
    return $o;
}

/**
 * Filter dropdown dari GET f[nama]=nilai; hanya nilai yang ada di daftar opsi yang diterima.
 * @return array [string $sql, array $params, array $active (nama => nilai)]
 */
function srch_filter_where(array $filterFields, array $get, string $alias = 't'): array
{
    $sql = []; $params = []; $active = [];
    $in = isset($get['f']) && is_array($get['f']) ? $get['f'] : [];
    foreach ($filterFields as $i => $f) {
        $v = $in[$f['name']] ?? '';
        if (!is_string($v) || $v === '' || !in_array($v, array_map('strval', $f['opts']), true)) continue;
        $sql[] = "$alias.`{$f['name']}` = :flt$i"; $params["flt$i"] = $v; $active[$f['name']] = $v;
    }
    return [implode(' AND ', $sql), $params, $active];
}

/** Nomor halaman yang ditampilkan: pertama, terakhir, dan ±3 dari halaman aktif; null = pemisah "…" */
function srch_page_window(int $page, int $pages): array
{
    $show = [];
    for ($i = 1; $i <= $pages; $i++) if ($i === 1 || $i === $pages || abs($i - $page) <= 3) $show[] = $i;
    $out = []; $prev = 0;
    foreach ($show as $i) { if ($i - $prev > 1) $out[] = null; $out[] = $i; $prev = $i; }
    return $out;
}
