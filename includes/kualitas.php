<?php
/**
 * Kualitas data: deteksi duplikat + penggabungan, dan edit massal.
 *
 * Penggabungan: data "utama" dipertahankan; semua rujukan ke data duplikat (kunci asing, kolom ref modul, dan kolom bernama
 * <entitas>_id) dipindahkan ke data utama; duplikat ditandai terhapus (hapus lunak, bisa dipulihkan di Data Terhapus) dan dicatat di
 * Jejak Audit. TIDAK ADA baris audit_log yang diubah, sehingga rantai hash tetap utuh. Seluruh proses satu transaksi: bila ada
 * rujukan yang tidak bisa dipindahkan (mis. bentrok kunci unik), semuanya dibatalkan.
 */

const KQ_ENTITIES = [
    'employees' => [
        'label' => 'Karyawan', 'table' => 'employees', 'module' => 'employees', 'refnames' => ['employee_id'],
        'show' => ['nik' => 'NIK', 'name' => 'Nama', 'position' => 'Jabatan', 'status' => 'Status'],
        'rules' => [['cols' => ['nik'], 'norm' => 'alnum', 'label' => 'NIK sama', 'conf' => 'high'],
                    ['cols' => ['email'], 'norm' => 'lower', 'label' => 'Email sama', 'conf' => 'high'],
                    ['cols' => ['name'], 'norm' => 'name', 'label' => 'Nama sama', 'conf' => 'med']],
    ],
    'contractor_workers' => [
        'label' => 'Pekerja kontraktor', 'table' => 'contractor_workers', 'module' => 'contractor_workers', 'refnames' => ['worker_id', 'contractor_worker_id'],
        'show' => ['code' => 'Kode', 'name' => 'Nama', 'id_no' => 'No. Identitas', 'contractor_id' => 'Kontraktor (ID)', 'status' => 'Status'],
        'rules' => [['cols' => ['id_no'], 'norm' => 'alnum', 'label' => 'No. Identitas sama', 'conf' => 'high'],
                    ['cols' => ['name', 'contractor_id'], 'norm' => 'name', 'label' => 'Nama sama pada kontraktor yang sama', 'conf' => 'med']],
    ],
    'contractors' => [
        'label' => 'Kontraktor', 'table' => 'contractors', 'module' => 'contractors', 'refnames' => ['contractor_id'],
        'show' => ['code' => 'Kode', 'name' => 'Nama', 'npwp' => 'NPWP', 'status' => 'Status'],
        'rules' => [['cols' => ['npwp'], 'norm' => 'alnum', 'label' => 'NPWP sama', 'conf' => 'high'],
                    ['cols' => ['name'], 'norm' => 'name', 'label' => 'Nama sama', 'conf' => 'med']],
    ],
];

const KQ_BULK = [
    'employees'          => ['fields' => ['status', 'department_id'], 'search' => ['name', 'nik', 'position']],
    'contractor_workers' => ['fields' => ['status'],                  'search' => ['name', 'id_no', 'code']],
];

function kq_module(string $key): ?array { return cfg()['modules'][$key] ?? null; }

function kq_norm(string $kind, $v): string
{
    $v = trim((string)$v);
    if ($v === '') return '';
    if ($kind === 'alnum') {
        $n = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $v));
        return (strlen($n) < 5 || count(array_unique(str_split($n))) < 2) ? '' : $n;   // kosong, terlalu pendek, atau isian palsu (0000000)
    }
    if ($kind === 'lower') return mb_strtolower($v);
    $n = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $v));
    return mb_strlen($n) < 4 ? '' : $n;
}

function kq_schema(): void
{
    static $done = false;
    if ($done) return;
    db()->exec("CREATE TABLE IF NOT EXISTS `dup_dismissed` (
        sig CHAR(32) NOT NULL PRIMARY KEY, entity VARCHAR(40) NOT NULL, dismissed_by INT NULL, dismissed_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

/** Kelompok data yang diduga duplikat: [['rule','conf','key','sig','rows'=>[...]], ...] (kelompok "bukan duplikat" disembunyikan) */
function kq_groups(string $entity): array
{
    $E = KQ_ENTITIES[$entity] ?? null; if (!$E) return [];
    kq_schema();
    $pdo = db(); $t = $E['table'];
    $cols = array_values(array_unique(array_merge(['id'], array_keys($E['show']), array_merge(...array_column($E['rules'], 'cols')))));
    $rows = $pdo->query('SELECT `' . implode('`,`', $cols) . "` FROM `$t` WHERE deleted_at IS NULL ORDER BY id LIMIT 20000")->fetchAll();
    $dismissed = array_flip($pdo->query("SELECT sig FROM dup_dismissed WHERE entity=" . $pdo->quote($entity))->fetchAll(PDO::FETCH_COLUMN));
    $out = []; $strong = [];
    foreach ($E['rules'] as $ri => $rule) {
        $bucket = [];
        foreach ($rows as $r) {
            $parts = [];
            foreach ($rule['cols'] as $i => $c) { $parts[] = $i === 0 ? kq_norm($rule['norm'], $r[$c]) : (string)$r[$c]; }
            if ($parts[0] === '') continue;
            $bucket[implode('|', $parts)][] = $r;
        }
        foreach ($bucket as $key => $grp) {
            if (count($grp) < 2) continue;
            $ids = array_map('intval', array_column($grp, 'id')); sort($ids);
            if ($rule['conf'] !== 'high') {   // kelompok kepercayaan sedang yang seluruhnya sudah tercakup kelompok kuat disembunyikan
                $covered = false; foreach ($strong as $s) if (!array_diff($ids, $s)) { $covered = true; break; }
                if ($covered) continue;
            } else { $strong[] = $ids; }
            $sig = md5($entity . '|' . implode(',', $ids));
            if (isset($dismissed[$sig])) continue;
            $out[] = ['rule' => $rule['label'], 'conf' => $rule['conf'], 'key' => $key, 'sig' => $sig, 'rows' => $grp];
        }
    }
    usort($out, fn($a, $b) => [$a['conf'] === 'high' ? 0 : 1, $a['key']] <=> [$b['conf'] === 'high' ? 0 : 1, $b['key']]);
    return $out;
}

function kq_dismiss(string $entity, array $ids): void
{
    kq_schema();
    $ids = array_values(array_unique(array_map('intval', $ids))); sort($ids);
    if (count($ids) < 2) return;
    db()->prepare('INSERT IGNORE INTO dup_dismissed (sig, entity, dismissed_by, dismissed_at) VALUES (?,?,?,NOW())')
        ->execute([md5($entity . '|' . implode(',', $ids)), $entity, (int)(user()['id'] ?? 0) ?: null]);
    audit_log('update', $entity, null, null, 'Ditandai bukan duplikat: id ' . implode(', ', $ids));
}

/** Seluruh kolom yang merujuk ke tabel entitas: [[tabel, kolom, sumber], ...] */
function kq_refs(string $entity): array
{
    $E = KQ_ENTITIES[$entity]; $t = $E['table']; $pdo = db();
    $cand = [];
    $s = $pdo->prepare('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?');
    $s->execute([$t]);
    foreach ($s->fetchAll(PDO::FETCH_NUM) as [$tn, $cn]) $cand["$tn.$cn"] = [$tn, $cn, 'kunci asing'];
    foreach (cfg()['modules'] as $m) foreach ($m['fields'] as $f)
        if (($f['type'] ?? '') === 'ref' && ($f['ref'] ?? '') === $t) $cand[$m['table'] . '.' . $f['name']] ??= [$m['table'], $f['name'], 'definisi modul'];
    $names = $E['refnames'];
    $s = $pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS c WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME IN ('" . implode("','", array_map(fn($n) => str_replace("'", '', $n), $names)) . "')
        AND TABLE_NAME IN (SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE')");
    foreach ($s->fetchAll(PDO::FETCH_NUM) as [$tn, $cn]) $cand["$tn.$cn"] ??= [$tn, $cn, 'nama kolom'];
    // buang yang bukan tabel / kolom nyata, tabel log audit, dan kolom primer tabel itu sendiri
    $have = [];
    foreach ($pdo->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(PDO::FETCH_NUM) as [$tn, $cn]) $have["$tn.$cn"] = 1;
    $out = [];
    foreach ($cand as $k => $c) {
        if (!isset($have[$k]) || in_array($c[0], ['audit_log', 'audit_chain_head', 'dup_dismissed'], true)) continue;
        if ($c[0] === $t && $c[1] === 'id') continue;
        $out[] = $c;
    }
    return $out;
}

/** Pratinjau penggabungan: ['ok','errors'[],'keep','dups','moves'=>[[tabel,kolom,sumber,jumlah]],'fill'=>[kolom=>nilai]] */
function kq_merge_preview(string $entity, int $keepId, array $dupIds, bool $fill): array
{
    $E = KQ_ENTITIES[$entity] ?? null; $res = ['ok' => false, 'errors' => [], 'moves' => [], 'fill' => [], 'keep' => null, 'dups' => []];
    if (!$E) { $res['errors'][] = 'Jenis data tidak dikenal.'; return $res; }
    $pdo = db(); $t = $E['table'];
    $dupIds = array_values(array_unique(array_filter(array_map('intval', $dupIds), fn($i) => $i > 0 && $i !== $keepId)));
    if (!$dupIds) { $res['errors'][] = 'Pilih minimal satu data duplikat selain data utama.'; return $res; }
    if (count($dupIds) > 20) { $res['errors'][] = 'Maksimal 20 duplikat per penggabungan.'; return $res; }
    $in = implode(',', array_fill(0, count($dupIds), '?'));
    $s = $pdo->prepare("SELECT * FROM `$t` WHERE id=? AND deleted_at IS NULL"); $s->execute([$keepId]);
    $keep = $s->fetch();
    $s = $pdo->prepare("SELECT * FROM `$t` WHERE id IN ($in) AND deleted_at IS NULL"); $s->execute($dupIds);
    $dups = $s->fetchAll();
    if (!$keep || count($dups) !== count($dupIds)) { $res['errors'][] = 'Salah satu data sudah terhapus atau tidak ditemukan. Muat ulang halaman.'; return $res; }
    $res['keep'] = $keep; $res['dups'] = $dups;
    foreach (kq_refs($entity) as [$tn, $cn, $src]) {
        $c = $pdo->prepare("SELECT COUNT(*) FROM `$tn` WHERE `$cn` IN ($in)"); $c->execute($dupIds);
        $res['moves'][] = [$tn, $cn, $src, (int)$c->fetchColumn()];
    }
    if ($entity === 'employees') {   // satu karyawan hanya boleh punya satu akun login
        foreach ($res['moves'] as [$tn, $cn, , $n]) if ($tn === 'users' && $cn === 'employee_id' && $n > 0) {
            $u = $pdo->prepare('SELECT COUNT(*) FROM users WHERE employee_id=?'); $u->execute([$keepId]);
            if ((int)$u->fetchColumn() > 0 || $n > 1) $res['errors'][] = 'Lebih dari satu data punya akun login. Nonaktifkan / hapus akun yang tidak dipakai lebih dulu di menu Pengguna & Akses.';
        }
    }
    if ($fill && ($M = kq_module($E['module']))) {
        foreach ($M['fields'] as $f) {
            $n = $f['name'];
            if (!empty($f['computed']) || !empty($f['auto']) || in_array($n, ['status', 'code'], true)) continue;
            if (($keep[$n] ?? '') !== '' && $keep[$n] !== null) continue;
            foreach ($dups as $d) if (($d[$n] ?? '') !== '' && $d[$n] !== null) { $res['fill'][$n] = ['label' => $f['label'] ?? $n, 'value' => $d[$n]]; break; }
        }
    }
    $res['ok'] = !$res['errors'];
    return $res;
}

/** Jalankan penggabungan. Mengembalikan [bool, pesan] */
function kq_merge_apply(string $entity, int $keepId, array $dupIds, bool $fill): array
{
    $P = kq_merge_preview($entity, $keepId, $dupIds, $fill);
    if (!$P['ok']) return [false, implode(' ', $P['errors'])];
    $E = KQ_ENTITIES[$entity]; $t = $E['table']; $pdo = db();
    $dupIds = array_map(fn($d) => (int)$d['id'], $P['dups']);
    $in = implode(',', array_fill(0, count($dupIds), '?'));
    $keepLabel = audit_record_label($t, $P['keep']);
    try {
        $pdo->beginTransaction();
        $moved = [];
        foreach ($P['moves'] as [$tn, $cn, , $n]) {
            if ($n < 1) continue;
            $u = $pdo->prepare("UPDATE IGNORE `$tn` SET `$cn`=? WHERE `$cn` IN ($in)"); $u->execute(array_merge([$keepId], $dupIds));
            $r = $pdo->prepare("SELECT COUNT(*) FROM `$tn` WHERE `$cn` IN ($in)"); $r->execute($dupIds);
            if ((int)$r->fetchColumn() > 0) throw new RuntimeException("Rujukan di $tn.$cn tidak dapat dipindahkan seluruhnya (kemungkinan bentrok kunci unik).");
            $moved[$tn . '.' . $cn] = $n;
        }
        if ($P['fill']) {
            $set = implode(',', array_map(fn($c) => "`$c`=?", array_keys($P['fill'])));
            $pdo->prepare("UPDATE `$t` SET $set WHERE id=?")->execute(array_merge(array_column($P['fill'], 'value'), [$keepId]));
        }
        [$when, $by] = audit_del_params();
        $pdo->prepare("UPDATE `$t` SET deleted_at=?, deleted_by=? WHERE id IN ($in)")->execute(array_merge([$when, $by], $dupIds));
        $ch = ['moved' => ['label' => 'Rujukan dipindahkan', 'new' => $moved ? json_encode($moved, JSON_UNESCAPED_UNICODE) : 'tidak ada']];
        if ($P['fill']) $ch['fill'] = ['label' => 'Kolom kosong diisi dari duplikat', 'new' => implode(', ', array_map(fn($f) => $f['label'], $P['fill']))];
        foreach ($P['dups'] as $d) {
            audit_log('merge', $t, (int)$d['id'], audit_record_label($t, $d), 'Digabung ke ' . $keepLabel . ' (#' . $keepId . ')',
                $ch + ['snapshot' => ['label' => 'Salinan data sebelum digabung', 'new' => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]]);
        }
        audit_log('merge', $t, $keepId, $keepLabel, 'Menerima gabungan dari ' . count($dupIds) . ' data duplikat (#' . implode(', #', $dupIds) . ')', $ch);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('QHSES gabung data: ' . $e->getMessage());
        return [false, 'Penggabungan dibatalkan, tidak ada data yang berubah. ' . $e->getMessage()];
    }
    try { hook_after_save($t, $keepId, null); } catch (Throwable $e) { error_log('QHSES gabung data hook: ' . $e->getMessage()); }   // status turunan dihitung ulang
    return [true, count($dupIds) . ' data digabung ke ' . $keepLabel . '. Rujukan dipindahkan: ' . (array_sum($moved) ?: 0) . ' baris.'];
}

// ---------------------------------------------------------------- edit massal

/** Modul yang boleh diedit massal (dibatasi daftar KQ_BULK) beserta definisi kolom yang boleh diubah */
function kq_bulk_targets(): array
{
    $out = [];
    foreach (KQ_BULK as $k => $b) {
        $M = kq_module($k); if (!$M || !menu_can($k)) continue;
        $fields = [];
        foreach ($M['fields'] as $f) if (in_array($f['name'], $b['fields'], true)) $fields[$f['name']] = $f;
        $out[$k] = ['M' => $M, 'fields' => $fields, 'search' => $b['search'], 'label' => $M['title'] ?? $M['label'] ?? $k];
    }
    return $out;
}

/** Pilihan nilai kolom: [nilai => label] untuk select / ref */
function kq_field_options(array $f): array
{
    if (($f['type'] ?? '') === 'select') return array_combine($f['opts'], $f['opts']);
    if (($f['type'] ?? '') === 'ref') {
        $rm = null; foreach (cfg()['modules'] as $m) if ($m['table'] === $f['ref']) { $rm = $m; break; }
        $label = 'name';
        try { return db()->query("SELECT id, `$label` AS l FROM `{$f['ref']}` WHERE deleted_at IS NULL ORDER BY `$label` LIMIT 500")->fetchAll(PDO::FETCH_KEY_PAIR); }
        catch (Throwable $e) { return []; }
    }
    return [];
}

function kq_bulk_rows(string $key, array $T, array $flt): array
{
    $t = $T['M']['table']; $w = ['deleted_at IS NULL']; $a = [];
    if (($flt['status'] ?? '') !== '') { $w[] = 'status=?'; $a[] = $flt['status']; }
    foreach (['department_id', 'contractor_id'] as $c) if (!empty($flt[$c]) && isset(array_column($T['M']['fields'], null, 'name')[$c])) { $w[] = "`$c`=?"; $a[] = (int)$flt[$c]; }
    if (($flt['q'] ?? '') !== '') {
        $or = []; foreach ($T['search'] as $c) { $or[] = "`$c` LIKE ?"; $a[] = '%' . $flt['q'] . '%'; }
        $w[] = '(' . implode(' OR ', $or) . ')';
    }
    $s = db()->prepare("SELECT * FROM `$t` WHERE " . implode(' AND ', $w) . ' ORDER BY name, id LIMIT 501');
    $s->execute($a);
    return $s->fetchAll();
}

/** Validasi nilai baru; mengembalikan [nilai|null, galat|null] */
function kq_bulk_check(array $T, string $field, string $value): array
{
    $f = $T['fields'][$field] ?? null;
    if (!$f) return [null, 'Kolom tidak boleh diubah massal.'];
    $opts = kq_field_options($f);
    if (($f['type'] ?? '') === 'select') return isset($opts[$value]) ? [$value, null] : [null, 'Nilai tidak valid.'];
    if (($f['type'] ?? '') === 'ref') { if ($value === '') return [null, null]; return isset($opts[(int)$value]) ? [(int)$value, null] : [null, 'Nilai tidak valid.']; }
    return [null, 'Jenis kolom tidak didukung.'];
}

/** Terapkan edit massal dengan alur yang sama seperti simpan biasa (hook turunan + Jejak Audit). [jumlah berubah, galat|null] */
function kq_bulk_apply(string $key, array $ids, string $field, $value, string $reason): array
{
    $T = kq_bulk_targets()[$key] ?? null;
    if (!$T) return [0, 'Modul tidak dapat diedit massal.'];
    $M = $T['M']; $t = $M['table']; $pdo = db();
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
    if (!$ids) return [0, 'Tidak ada data dipilih.'];
    if (count($ids) > 500) return [0, 'Maksimal 500 data per proses.'];
    $changed = 0;
    try {
        $pdo->beginTransaction();
        foreach ($ids as $id) {
            $before = audit_fetch($t, $id);
            if (!$before) continue;
            $d = [];
            foreach ($M['fields'] as $f) $d[$f['name']] = $before[$f['name']] ?? null;   // nilai turunan lama dipertahankan; hook menghitung ulang bila perlu
            if ((string)($d[$field] ?? '') === (string)$value) continue;
            $d[$field] = $value;
            hook_before_save($t, $d, $id);
            $set = implode(',', array_map(fn($c) => "`$c`=:$c", array_keys($d)));
            $pdo->prepare("UPDATE `$t` SET $set WHERE id=:__id")->execute($d + ['__id' => $id]);
            hook_after_save($t, $id, $before);
            $after = audit_fetch($t, $id);
            $ch = audit_changes($M['fields'], $before, $after);
            if ($ch) {
                $lab = $M['fields'][array_search($field, array_column($M['fields'], 'name'))]['label'] ?? $field;
                audit_log('bulk', $t, $id, audit_record_label($t, $after), 'Edit massal ' . $lab . '. Alasan: ' . $reason, $ch);
                $changed++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('QHSES edit massal: ' . $e->getMessage());
        return [0, 'Dibatalkan, tidak ada data yang berubah: ' . $e->getMessage()];
    }
    return [$changed, null];
}
