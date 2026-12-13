<?php
// Ekspor daftar modul ke Excel (.xlsx). Memakai pencarian, filter, dan cakupan yang sama dengan daftar di module.php
// (parameter q, f[...], dst. diteruskan dari tombol "Ekspor Excel"), tanpa pagination. Satu sel = satu nilai: angka sebagai angka,
// tanggal sebagai tanggal Excel, pilihan & rujukan sebagai teks. Lembar "Info" mencatat siapa, kapan, dan filter apa.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/pencarian.php';
require_once __DIR__ . '/includes/xlsx_io.php';
require_once __DIR__ . '/includes/ekspor.php';
require_login();

$cfg = cfg(); $key = (string)($_GET['m'] ?? '');
if (!isset($cfg['modules'][$key])) { http_response_code(404); exit('Modul tidak ditemukan'); }
$M = $cfg['modules'][$key]; $T = $M['table']; $F = $M['fields']; $pdo = db();
if (empty($M['admin_only'])) menu_require($key);   // Akses Menu User
if (!exp_allowed($T, $M)) { http_response_code(403); exit('Akses ditolak: ekspor tidak tersedia untuk modul ini atau untuk peran Anda.'); }
if (!xlsx_available()) { http_response_code(500); exit('Ekstensi PHP zip belum aktif di server, ekspor Excel tidak dapat dibuat.'); }

$q = trim((string)($_GET['q'] ?? ''));
$sel = ['t.id']; $fields = [];
foreach ($F as $f) {
    if ($f['type'] === 'password') continue;
    $fields[] = $f; $sel[] = "t.`{$f['name']}`";
    if ($f['type'] === 'ref') {
        $expr = $cfg['refs'][$f['ref']] ?? null;
        $sel[] = $expr ? "(SELECT $expr FROM `{$f['ref']}` r WHERE r.id=t.`{$f['name']}`) AS `{$f['name']}__l`" : "NULL AS `{$f['name']}__l`";
    }
}
$where = 'WHERE t.deleted_at IS NULL'; $params = [];
[$qSql, $qPar] = srch_where($F, $cfg['refs'], $q);
if ($qSql !== '') { $where .= " AND $qSql"; $params += $qPar; }
[$fSql, $fPar, $fActive] = srch_filter_where(srch_filter_fields($F), $_GET);
if ($fSql !== '') { $where .= " AND $fSql"; $params += $fPar; }
$scopeCol = $T === 'reg_obligations' ? 'regulation_id' : ($T === 'capa' && cft_ready() ? 'finding_id' : (in_array($T, csms_tables(), true) ? 'contractor_id' : null));
$scopeId = $scopeCol ? (int)($_GET[$scopeCol] ?? 0) : 0;
if ($scopeId > 0) { $where .= " AND t.`$scopeCol` = :scope"; $params['scope'] = $scopeId; }

try {
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM `$T` t $where"); $cnt->execute($params); $total = (int)$cnt->fetchColumn();
    if ($total > EXP_MAX_ROWS) { http_response_code(413); exit('Terlalu banyak baris (' . number_format($total, 0, ',', '.') . '). Persempit dengan pencarian / filter di daftar (maksimal ' . number_format(EXP_MAX_ROWS, 0, ',', '.') . ' baris per ekspor).'); }
    $st = $pdo->prepare('SELECT ' . implode(',', $sel) . " FROM `$T` t $where ORDER BY t.id ASC"); $st->execute($params);
} catch (Throwable $e) {
    error_log('QHSES ekspor ' . $key . ': ' . $e->getMessage());
    http_response_code(500); exit('Data tidak dapat dibaca. Buka daftar modulnya sekali (agar tabel disiapkan) lalu coba lagi.' . (APP_DEBUG ? ' ' . $e->getMessage() : ''));
}

$head = ['No']; $widths = [6];
foreach ($fields as $f) { $head[] = (string)$f['label']; $widths[] = max(12, min(40, mb_strlen((string)$f['label']) + 4)); }
$rows = (function () use ($st, $fields, $head) {
    yield $head;
    $no = 0;
    foreach ($st as $r) {
        $line = [++$no];
        foreach ($fields as $f) {
            $v = $r[$f['name']];
            if ($v === null || $v === '') { $line[] = null; continue; }
            switch ($f['type']) {
                case 'date':  $line[] = ['d', (string)$v]; break;
                case 'int':   $line[] = (int)$v; break;
                case 'num':   $line[] = (float)$v; break;
                case 'ref':   $line[] = (string)($r[$f['name'] . '__l'] ?? ''); break;
                default:      $line[] = (string)$v;
            }
        }
        yield $line;
    }
})();

$filterTxt = [];
if ($q !== '') $filterTxt[] = 'Pencarian: "' . $q . '"';
foreach ($fActive as $fn => $fv) $filterTxt[] = $fn . ' = ' . $fv;
if ($scopeId > 0) $filterTxt[] = $scopeCol . ' = ' . $scopeId;
$info = [['Ekspor ' . $M['title']], [''], ['Diekspor oleh: ' . (user()['name'] ?? '-') . ' (' . (user()['role'] ?? '-') . ')'], ['Waktu: ' . date('d-m-Y H:i') . ' WIB'], ['Jumlah baris: ' . $total],
    ['Filter: ' . ($filterTxt ? implode('; ', $filterTxt) : 'tidak ada (seluruh data)')],
    ['Kolom turunan (status, skor, dsb.) dihitung otomatis oleh aplikasi dan diabaikan bila berkas ini diimpor kembali.']];

audit_log('export', $T, null, null, 'Ekspor Excel ' . $M['title'] . ': ' . $total . ' baris' . ($filterTxt ? ' (' . implode('; ', $filterTxt) . ')' : ''));
xlsx_download([
    ['name' => 'Data', 'rows' => $rows, 'widths' => $widths, 'req' => array_fill(0, count($head), false), 'autofilter' => true],
    ['name' => 'Info', 'rows' => $info, 'widths' => [110], 'wrap' => true, 'bold' => [0 => true]],
], 'ekspor_' . $key . '_' . date('Ymd_His') . '.xlsx');
