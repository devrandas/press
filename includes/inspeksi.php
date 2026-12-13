<?php
/**
 * Inspeksi Aset Keselamatan: checklist per butir, foto bukti, CAPA otomatis, sinkron ke Aset, statistik.
 * Memakai ulang fungsi gambar dari capa.php (capa_files, capa_process_image).
 */
require_once __DIR__ . '/capa.php';

const INSP_RESULTS = ['Sesuai', 'Tidak Sesuai', 'N/A'];
const INSP_MAX_PHOTOS = 8;          // maksimum foto per butir
const INSP_DUE_CRITICAL = 7;        // target CAPA untuk butir kritis (hari)
const INSP_DUE_NORMAL = 30;         // target CAPA untuk butir biasa (hari)
const INSP_REINSPECT_CRITICAL = 7;  // inspeksi ulang bila ada temuan kritis (hari)
const INSP_REINSPECT_NORMAL = 14;   // inspeksi ulang bila ada temuan biasa (hari, tidak melebihi frekuensi template)
const INSP_DEFAULT_FREQ = 30;

function insp_ready(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        db()->query('SELECT 1 FROM asset_inspections LIMIT 1');
        db()->query('SELECT equipment_id FROM capa LIMIT 1');
        $ok = true;
    } catch (Throwable $e) { $ok = false; }
    return $ok;
}
function insp_require_ready(): void
{
    if (!insp_ready()) {
        http_response_code(500);
        exit('Database belum dimigrasi untuk modul Inspeksi Aset. Jalankan migrate_inspeksi.sql di phpMyAdmin (lihat README).');
    }
}

function insp_dir(): string { return dirname(__DIR__) . '/uploads/insp'; }
function insp_path(string $filename): ?string
{
    return preg_match('/^[a-f0-9]{32}\.jpg$/', $filename) ? insp_dir() . '/' . $filename : null;
}
function insp_unlink(array $filenames): void
{
    foreach ($filenames as $f) { $p = insp_path((string)$f); if ($p && is_file($p)) @unlink($p); }
}
function insp_valid_date(string $d): bool
{
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
}

// ---------------------------------------------------------------- pengambilan data

function insp_fetch(int $id): ?array
{
    $s = db()->prepare("SELECT a.*, e.code AS eq_code, e.name AS eq_name, e.type AS eq_type, e.location AS eq_loc, e.`condition` AS eq_cond,
            p.nik AS ins_nik, p.name AS ins_name, p.position AS ins_pos
        FROM asset_inspections a
        JOIN equipment e ON e.id = a.equipment_id
        LEFT JOIN employees p ON p.id = a.inspector_id
        WHERE a.id = ? AND a.deleted_at IS NULL LIMIT 1");
    $s->execute([$id]);
    return $s->fetch() ?: null;
}
/** Butir inspeksi beserta status CAPA hasil turunannya (bila ada) */
function insp_items(int $id): array
{
    $s = db()->prepare("SELECT i.*, c.code AS capa_code, c.status AS capa_status, c.due_date AS capa_due, c.completed_date AS capa_completed
        FROM asset_inspection_items i
        LEFT JOIN capa c ON c.id = i.capa_id AND c.deleted_at IS NULL
        WHERE i.inspection_id = ? ORDER BY i.seq, i.id");
    $s->execute([$id]);
    return $s->fetchAll();
}
/** Foto dikelompokkan per butir: [item_id => [baris foto...]] */
function insp_photos(int $id): array
{
    $s = db()->prepare('SELECT * FROM asset_inspection_photos WHERE inspection_id = ? AND deleted_at IS NULL ORDER BY id');
    $s->execute([$id]);
    $o = [];
    foreach ($s->fetchAll() as $ph) $o[(int)$ph['item_id']][] = $ph;
    return $o;
}
function insp_filenames(int $id): array
{
    $s = db()->prepare('SELECT filename FROM asset_inspection_photos WHERE inspection_id = ? AND deleted_at IS NULL');
    $s->execute([$id]);
    return array_column($s->fetchAll(), 'filename');
}
function insp_photo_total(array $photos): int
{
    $n = 0; foreach ($photos as $l) $n += count($l);
    return $n;
}
/** Ringkasan butir: sesuai, tidak sesuai, N/A, belum diisi, kritis gagal */
function insp_tally(array $items): array
{
    $t = ['ok' => 0, 'fail' => 0, 'na' => 0, 'blank' => 0, 'crit_fail' => 0, 'total' => count($items)];
    foreach ($items as $it) {
        $r = $it['result'] ?? '';
        if ($r === 'Sesuai') $t['ok']++;
        elseif ($r === 'Tidak Sesuai') { $t['fail']++; if (!empty($it['critical'])) $t['crit_fail']++; }
        elseif ($r === 'N/A') $t['na']++;
        else $t['blank']++;
    }
    $den = $t['ok'] + $t['fail'];
    $t['score'] = $den > 0 ? (int)round(100 * $t['ok'] / $den) : null;
    return $t;
}
function insp_result_label(array $tally): string
{
    if ($tally['crit_fail'] > 0) return 'Tidak Lulus';
    if ($tally['fail'] > 0) return 'Perlu Tindak Lanjut';
    return 'Lulus';
}
/** Progres tindak lanjut CAPA dari daftar butir: [total, selesai] */
function insp_capa_progress(array $items): array
{
    $tot = 0; $done = 0;
    foreach ($items as $it) {
        if (empty($it['capa_id']) || ($it['result'] ?? '') !== 'Tidak Sesuai') continue;
        $tot++;
        if (($it['capa_status'] ?? '') === 'Selesai' || !empty($it['capa_completed'])) $done++;
    }
    return [$tot, $done];
}
function insp_template_for_type(?string $type): ?array
{
    if (!$type) return null;
    $s = db()->prepare("SELECT * FROM checklist_templates WHERE equipment_type = ? AND status = 'Aktif' AND deleted_at IS NULL ORDER BY id LIMIT 1");
    $s->execute([$type]);
    return $s->fetch() ?: null;
}

// ---------------------------------------------------------------- membuat & menyimpan inspeksi

/** Buat inspeksi draf dari template. Mengembalikan [id|null, pesan galat|null, sudahAda(bool)]. */
function insp_create(int $equipmentId, ?int $templateId, string $date, ?int $inspectorId): array
{
    $pdo = db();
    $s = $pdo->prepare('SELECT * FROM equipment WHERE id = ? AND deleted_at IS NULL'); $s->execute([$equipmentId]);
    $eq = $s->fetch();
    if (!$eq) return [null, 'Aset tidak ditemukan.', false];

    $s = $pdo->prepare("SELECT id FROM asset_inspections WHERE equipment_id = ? AND status = 'Draft' AND deleted_at IS NULL ORDER BY id DESC LIMIT 1");
    $s->execute([$equipmentId]);
    $draft = $s->fetchColumn();
    if ($draft) return [(int)$draft, null, true];

    if ($templateId) {
        $s = $pdo->prepare("SELECT * FROM checklist_templates WHERE id = ? AND status = 'Aktif' AND deleted_at IS NULL"); $s->execute([$templateId]);
        $tpl = $s->fetch();
    } else {
        $tpl = insp_template_for_type($eq['type']);
    }
    if (!$tpl) return [null, 'Belum ada template checklist aktif untuk tipe aset "' . ($eq['type'] ?: '-') . '". Buat di menu Template Checklist, atau pilih template secara manual.', false];

    $s = $pdo->prepare('SELECT * FROM checklist_items WHERE template_id = ? AND deleted_at IS NULL ORDER BY seq, id'); $s->execute([$tpl['id']]);
    $items = $s->fetchAll();
    if (!$items) return [null, 'Template "' . $tpl['name'] . '" belum memiliki butir pemeriksaan.', false];

    if (!insp_valid_date($date)) $date = date('Y-m-d');
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO asset_inspections (equipment_id, template_id, template_name, frequency_days, inspect_date, inspector_id, status, created_by) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$equipmentId, $tpl['id'], $tpl['name'], (int)$tpl['frequency_days'] ?: INSP_DEFAULT_FREQ, $date, $inspectorId ?: null, 'Draft', mb_substr((string)(user()['name'] ?? ''), 0, 190)]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE asset_inspections SET code = ? WHERE id = ?')->execute([sprintf('IA-%s-%04d', date('Y'), $id), $id]);
        $ins = $pdo->prepare('INSERT INTO asset_inspection_items (inspection_id, seq, question, criteria, critical) VALUES (?,?,?,?,?)');
        $n = 0;
        foreach ($items as $it) $ins->execute([$id, ++$n, $it['question'], $it['criteria'], (int)$it['critical']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [null, 'Gagal membuat inspeksi: ' . $e->getMessage(), false];
    }
    audit_log('create', 'asset_inspections', $id, sprintf('IA-%s-%04d', date('Y'), $id), 'Inspeksi dimulai (draf) untuk aset ' . $eq['code'] . ' - ' . $eq['name'],
        ['template' => ['label' => 'Template checklist', 'new' => $tpl['name']], 'inspect_date' => ['label' => 'Tanggal inspeksi', 'new' => $date]]);
    return [$id, null, false];
}

/** Simpan jawaban, catatan, dan data kepala inspeksi dari $_POST */
function insp_save_answers(int $id, array $post, array $items): void
{
    $pdo = db();
    $up = $pdo->prepare('UPDATE asset_inspection_items SET result = ?, note = ? WHERE id = ? AND inspection_id = ?');
    foreach ($items as $it) {
        $iid = (int)$it['id'];
        $res = (string)($post['res'][$iid] ?? '');
        if (!in_array($res, INSP_RESULTS, true)) $res = '';
        $note = trim((string)($post['note'][$iid] ?? ''));
        $up->execute([$res !== '' ? $res : null, $note !== '' ? mb_substr($note, 0, 500) : null, $iid, $id]);
    }
    $date = trim((string)($post['inspect_date'] ?? ''));
    $insp = (int)($post['inspector_id'] ?? 0);
    $notes = trim((string)($post['notes'] ?? ''));
    $pdo->prepare('UPDATE asset_inspections SET inspect_date = ?, inspector_id = ?, notes = ? WHERE id = ? AND status = ? AND deleted_at IS NULL')
        ->execute([insp_valid_date($date) ? $date : date('Y-m-d'), $insp ?: null, $notes !== '' ? $notes : null, $id, 'Draft']);
    $tally = ['Sesuai' => 0, 'Tidak Sesuai' => 0, 'N/A' => 0, 'Belum' => 0];
    foreach ($items as $it) { $r = (string)($post['res'][(int)$it['id']] ?? ''); $tally[in_array($r, INSP_RESULTS, true) ? $r : 'Belum']++; }
    audit_log('update', 'asset_inspections', $id, audit_code_of('asset_inspections', $id),
        'Draf checklist disimpan: Sesuai ' . $tally['Sesuai'] . ', Tidak Sesuai ' . $tally['Tidak Sesuai'] . ', N/A ' . $tally['N/A'] . ', belum dijawab ' . $tally['Belum']);
}

/** Simpan foto untuk satu butir. Mengembalikan [jumlah tersimpan, daftar galat]. */
function insp_save_photos(int $id, int $itemId, array $files, string $by): array
{
    $saved = 0; $errs = []; $names = [];
    $dir = insp_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return [0, ['folder uploads/insp tidak dapat dibuat, periksa izin tulis']];
    $s = db()->prepare('SELECT COUNT(*) FROM asset_inspection_photos WHERE inspection_id = ? AND item_id = ? AND deleted_at IS NULL');
    $s->execute([$id, $itemId]);
    $have = (int)$s->fetchColumn();
    $ins = db()->prepare('INSERT INTO asset_inspection_photos (inspection_id, item_id, filename, orig_name, uploaded_by) VALUES (?,?,?,?,?)');
    foreach ($files as $f) {
        $nm = mb_strimwidth($f['name'], 0, 60, '…');
        if ($f['error'] !== UPLOAD_ERR_OK) { $errs[] = $nm . ': ' . capa_upload_error($f['error']); continue; }
        if ($have + $saved >= INSP_MAX_PHOTOS) { $errs[] = 'maksimum ' . INSP_MAX_PHOTOS . ' foto per butir, sisanya dilewati'; break; }
        if (!is_uploaded_file($f['tmp'])) { $errs[] = $nm . ': bukan file unggahan yang sah'; continue; }
        [$data, $err] = capa_process_image($f['tmp']);
        if ($err) { $errs[] = $nm . ': ' . $err; continue; }
        $fn = bin2hex(random_bytes(16)) . '.jpg';
        if (@file_put_contents($dir . '/' . $fn, $data) === false) { $errs[] = $nm . ': gagal menulis file'; continue; }
        $ins->execute([$id, $itemId, $fn, mb_substr($f['name'], 0, 190), mb_substr($by, 0, 190)]);
        $saved++; $names[] = mb_substr($f['name'], 0, 80);
    }
    if ($saved) audit_log('photo_add', 'asset_inspections', $id, audit_code_of('asset_inspections', $id), $saved . ' foto bukti diunggah', ['files' => ['label' => 'Berkas', 'new' => implode(', ', $names)]]);
    return [$saved, $errs];
}
/** Hapus lunak foto bukti: baris ditandai dihapus, berkas tetap di server agar dapat dipulihkan */
function insp_delete_photos(array $ids, int $inspectionId): int
{
    $n = 0; $names = [];
    [$at, $by] = audit_del_params();
    foreach ($ids as $pid) {
        $pid = (int)$pid; if ($pid <= 0) continue;
        $s = db()->prepare('SELECT orig_name FROM asset_inspection_photos WHERE id = ? AND inspection_id = ? AND deleted_at IS NULL');
        $s->execute([$pid, $inspectionId]);
        $nm = $s->fetchColumn();
        if ($nm === false) continue;
        db()->prepare('UPDATE asset_inspection_photos SET deleted_at = ?, deleted_by = ? WHERE id = ? AND deleted_at IS NULL')->execute([$at, $by, $pid]);
        $n++; $names[] = (string)$nm;
    }
    if ($n) audit_log('photo_delete', 'asset_inspections', $inspectionId, audit_code_of('asset_inspections', $inspectionId), $n . ' foto bukti dihapus (dapat dipulihkan dari Data Terhapus)', ['files' => ['label' => 'Berkas', 'old' => implode(', ', $names)]]);
    return $n;
}

/** Hapus lunak inspeksi (foto dan butirnya ikut tersembunyi; CAPA yang sudah terbit tetap ada) */
function insp_delete(int $id): bool
{
    $code = audit_code_of('asset_inspections', $id);
    [$at, $by] = audit_del_params();
    $s = db()->prepare('UPDATE asset_inspections SET deleted_at = ?, deleted_by = ? WHERE id = ? AND deleted_at IS NULL');
    $s->execute([$at, $by, $id]);
    if ($s->rowCount() < 1) return false;
    audit_log('delete', 'asset_inspections', $id, $code, 'Inspeksi dihapus (tersimpan, dapat dipulihkan dari menu Data Terhapus)');
    return true;
}

// ---------------------------------------------------------------- menyelesaikan inspeksi

/** Galat yang menghalangi penyelesaian (butir kosong, temuan tanpa catatan / foto) */
function insp_validate_finish(int $id): array
{
    $items = insp_items($id); $photos = insp_photos($id); $err = [];
    $answered = 0;
    foreach ($items as $it) {
        $r = $it['result'] ?? '';
        $no = (int)$it['seq'];
        if ($r === '') { $err[] = 'Butir ' . $no . ' belum dijawab.'; continue; }
        if ($r !== 'N/A') $answered++;
        if ($r === 'Tidak Sesuai') {
            if (trim((string)($it['note'] ?? '')) === '') $err[] = 'Butir ' . $no . ': uraikan temuan pada kolom catatan.';
            if (empty($photos[(int)$it['id']])) $err[] = 'Butir ' . $no . ': lampirkan minimal satu foto bukti temuan.';
        }
    }
    if ($items && $answered === 0 && !$err) $err[] = 'Seluruh butir bernilai N/A. Minimal satu butir harus benar-benar diperiksa.';
    return $err;
}

/**
 * Selesaikan inspeksi: hitung skor & hasil, perbarui aset, terbitkan CAPA untuk tiap butir Tidak Sesuai.
 * Mengembalikan [berhasil, pesan, jumlahCapa].
 */
function insp_finish(int $id, ?int $picId): array
{
    $pdo = db();
    $r = insp_fetch($id);
    if (!$r) return [false, 'Inspeksi tidak ditemukan.', 0];
    if ($r['status'] !== 'Draft') return [false, 'Inspeksi ini sudah diselesaikan.', 0];
    $items = insp_items($id);
    $t = insp_tally($items);
    $result = insp_result_label($t);
    $freq = (int)($r['frequency_days'] ?: INSP_DEFAULT_FREQ);
    if ($t['crit_fail'] > 0) $days = min($freq, INSP_REINSPECT_CRITICAL);
    elseif ($t['fail'] > 0) $days = min($freq, INSP_REINSPECT_NORMAL);
    else $days = $freq;
    $next = date('Y-m-d', strtotime($r['inspect_date'] . ' +' . $days . ' days'));
    $cond = $t['crit_fail'] > 0 ? 'Rusak' : ($t['fail'] > 0 ? 'Perlu Perbaikan' : 'Baik');
    $photos = insp_photos($id);
    $made = 0; $madeCapa = [];
    $s = $pdo->prepare('SELECT `condition`, next_inspection FROM equipment WHERE id = ?'); $s->execute([$r['equipment_id']]);
    $eqBefore = $s->fetch() ?: ['condition' => null, 'next_inspection' => null];

    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE asset_inspections SET status='Selesai', result=?, score=?, finished_at=NOW() WHERE id=? AND status='Draft' AND deleted_at IS NULL")
            ->execute([$result, $t['score'], $id]);
        // jangan memundurkan data aset bila inspeksi diisi untuk tanggal lampau
        $s = $pdo->prepare('SELECT last_inspection FROM equipment WHERE id = ?'); $s->execute([$r['equipment_id']]);
        $last = $s->fetchColumn();
        if (!$last || $r['inspect_date'] >= $last)
            $pdo->prepare('UPDATE equipment SET last_inspection=?, next_inspection=?, `condition`=? WHERE id=?')->execute([$r['inspect_date'], $next, $cond, $r['equipment_id']]);
        foreach ($items as $it) {
            if (($it['result'] ?? '') !== 'Tidak Sesuai' || !empty($it['capa_id'])) continue;
            $cid = insp_make_capa($r, $it, $picId, $photos[(int)$it['id']] ?? []);
            $pdo->prepare('UPDATE asset_inspection_items SET capa_id=? WHERE id=?')->execute([$cid, $it['id']]);
            $made++; $madeCapa[] = $cid;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, 'Gagal menyelesaikan inspeksi: ' . $e->getMessage(), 0];
    }
    $chg = ['result' => ['label' => 'Hasil inspeksi', 'new' => $result . ' (skor ' . $t['score'] . ')'], 'status' => ['label' => 'Status', 'old' => 'Draft', 'new' => 'Selesai']];
    $s = $pdo->prepare('SELECT `condition` FROM equipment WHERE id = ?'); $s->execute([$r['equipment_id']]);
    $eqAfter = $s->fetchColumn();
    if ($eqAfter !== false && (string)$eqBefore['condition'] !== (string)$eqAfter) $chg['eq_condition'] = ['label' => 'Kondisi aset ' . $r['eq_code'], 'old' => $eqBefore['condition'], 'new' => $eqAfter];
    audit_log('inspect_finish', 'asset_inspections', $id, $r['code'], 'Inspeksi diselesaikan: ' . $result . ($made ? ', ' . $made . ' CAPA diterbitkan' : ''), $chg);
    foreach ($madeCapa as $cid) audit_log('create', 'capa', $cid, audit_code_of('capa', $cid), 'CAPA diterbitkan otomatis dari temuan inspeksi ' . $r['code']);
    return [true, $result, $made];
}

/** Terbitkan satu CAPA dari butir Tidak Sesuai; foto butir disalin sebagai foto "Sebelum" */
function insp_make_capa(array $r, array $it, ?int $picId, array $photos): int
{
    $pdo = db();
    $crit = !empty($it['critical']);
    $due = date('Y-m-d', strtotime('+' . ($crit ? INSP_DUE_CRITICAL : INSP_DUE_NORMAL) . ' days'));
    $action = 'Temuan inspeksi ' . $r['code'] . ' pada aset ' . $r['eq_code'] . ' - ' . $r['eq_name']
        . ($r['eq_loc'] ? ' (' . $r['eq_loc'] . ')' : '') . ', butir ' . (int)$it['seq'] . ($crit ? ' [KRITIS]' : '') . ': '
        . $it['question'] . '. Catatan inspektor: ' . trim((string)$it['note'])
        . '. Tindakan: perbaiki atau ganti, lalu verifikasi ulang kondisi aset.';
    $pdo->prepare("INSERT INTO capa (source, action, pic_id, due_date, status, inspection_id, inspection_item_id, equipment_id) VALUES ('Inspeksi',?,?,?,'Open',?,?,?)")
        ->execute([$action, $picId ?: null, $due, $r['id'], $it['id'], $r['equipment_id']]);
    $cid = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE capa SET code=? WHERE id=?')->execute([sprintf('CA-%s-%04d', date('Y'), $cid), $cid]);

    if ($photos && capa_ready()) {
        $dir = capa_dir();
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $ins = $pdo->prepare('INSERT INTO capa_photos (capa_id, kind, filename, orig_name, caption, uploaded_by) VALUES (?,?,?,?,?,?)');
        foreach ($photos as $ph) {
            $src = insp_path((string)$ph['filename']);
            if (!$src || !is_file($src)) continue;
            $fn = bin2hex(random_bytes(16)) . '.jpg';
            if (!@copy($src, $dir . '/' . $fn)) continue;
            $ins->execute([$cid, 'Sebelum', $fn, $ph['orig_name'], 'Foto temuan ' . $r['code'] . ' butir ' . (int)$it['seq'], mb_substr((string)(user()['name'] ?? ''), 0, 190)]);
        }
    }
    return $cid;
}

// ---------------------------------------------------------------- statistik (hub & dashboard)

function insp_one(string $sql, array $p = [])
{
    $s = db()->prepare($sql); $s->execute($p);
    return $s->fetchColumn();
}
function insp_stats(): array
{
    $today = date('Y-m-d'); $w = date('Y-m-d', strtotime('+7 days'));
    $total = (int)insp_one('SELECT COUNT(*) FROM equipment WHERE deleted_at IS NULL');
    $overdue = (int)insp_one('SELECT COUNT(*) FROM equipment WHERE deleted_at IS NULL AND next_inspection IS NOT NULL AND next_inspection < ?', [$today]);
    $unsched = (int)insp_one('SELECT COUNT(*) FROM equipment WHERE deleted_at IS NULL AND next_inspection IS NULL');
    $due7 = (int)insp_one('SELECT COUNT(*) FROM equipment WHERE deleted_at IS NULL AND next_inspection BETWEEN ? AND ?', [$today, $w]);
    $unfit = (int)insp_one("SELECT COUNT(*) FROM equipment WHERE deleted_at IS NULL AND `condition` <> 'Baik'");
    $capaOpen = (int)insp_one("SELECT COUNT(*) FROM capa WHERE deleted_at IS NULL AND equipment_id IS NOT NULL AND status <> 'Selesai'");
    $capaLate = (int)insp_one("SELECT COUNT(*) FROM capa WHERE deleted_at IS NULL AND equipment_id IS NOT NULL AND status <> 'Selesai' AND due_date < ?", [$today]);
    $verify = (int)insp_one("SELECT COUNT(*) FROM equipment e WHERE e.deleted_at IS NULL AND e.`condition` <> 'Baik' AND NOT EXISTS (SELECT 1 FROM capa c WHERE c.deleted_at IS NULL AND c.equipment_id = e.id AND c.status <> 'Selesai')");
    $drafts = (int)insp_one("SELECT COUNT(*) FROM asset_inspections WHERE deleted_at IS NULL AND status = 'Draft'");
    return [
        'total' => $total, 'overdue' => $overdue, 'unsched' => $unsched, 'due7' => $due7, 'unfit' => $unfit,
        'capa_open' => $capaOpen, 'capa_late' => $capaLate, 'verify' => $verify, 'drafts' => $drafts,
        'compliance' => $total ? (int)round(100 * ($total - $overdue - $unsched) / $total) : 0,
    ];
}
/** Kepatuhan jadwal per tipe aset: [tipe => persen] */
function insp_compliance_by_type(): array
{
    $o = [];
    $q = db()->prepare("SELECT COALESCE(NULLIF(type,''),'Lainnya') AS t, COUNT(*) AS n,
        SUM(CASE WHEN next_inspection IS NOT NULL AND next_inspection >= ? THEN 1 ELSE 0 END) AS ok
        FROM equipment WHERE deleted_at IS NULL GROUP BY t ORDER BY t");
    $q->execute([date('Y-m-d')]);
    foreach ($q->fetchAll() as $r) $o[$r['t']] = (int)round(100 * $r['ok'] / max(1, $r['n']));
    return $o;
}

// ---------------------------------------------------------------- PDF

function insp_state(array $r): array
{
    if ($r['status'] === 'Draft') return ['tone' => 'amber', 'label' => 'Draf', 'note' => 'Inspeksi belum diselesaikan.'];
    $map = ['Lulus' => 'green', 'Perlu Tindak Lanjut' => 'amber', 'Tidak Lulus' => 'red'];
    return ['tone' => $map[$r['result']] ?? 'gray', 'label' => (string)$r['result'], 'note' => 'Diselesaikan ' . fdate(substr((string)$r['finished_at'], 0, 10)) . '.'];
}

function insp_build_pdf(array $r, array $items, array $photos, string $printedBy): string
{
    $TEAL = '#0f766e'; $INK = '#10302c'; $MUT = '#6b7f7b'; $LINE = '#e3eae8';
    $TONE = ['green' => '#0f766e', 'amber' => '#b7791f', 'red' => '#dc2626', 'gray' => '#5b706c'];
    $st = insp_state($r); $tone = $TONE[$st['tone']];
    $code = (string)$r['code'];
    $t = insp_tally($items);
    $p = new SimplePdf();
    $LIMIT = 792.0;

    $p->rect(0, 0, SimplePdf::W, 120, $TEAL);
    brand_pdf_mark($p, 40, 28, 34, $TEAL);
    $p->text(86, 42, mb_strtoupper(brand_company()), 11, true, '#ffffff', 1.6);
    $p->text(86, 55, mb_strtoupper(brand()['system']), 7, false, '#a7ddd5', 1.6);
    $p->text(555, 40, 'NOMOR INSPEKSI', 7, true, '#a7ddd5', 1.4, 'r');
    $p->text(555, 58, $code, 15, true, '#ffffff', 0, 'r');
    $p->text(40, 96, 'Inspeksi Aset Keselamatan', 22, true, '#ffffff');
    $p->text(40, 111, 'CHECKLIST INSPEKSI PERALATAN K3', 8, true, '#a7ddd5', 1.6);
    $pw = $p->width($st['label'], 9, true) + 36;
    $p->rect(555 - $pw, 88, $pw, 24, '#ffffff'); $p->rect(555 - $pw + 11, 97.5, 6, 6, $tone);
    $p->text(555 - $pw + 23, 104, $st['label'], 9, true, $tone);

    $newPage = function () use ($p, $TEAL, $code): float {
        $p->addPage();
        $p->rect(0, 0, SimplePdf::W, 34, $TEAL);
        $p->text(40, 21, mb_strtoupper(brand_company()) . ' · INSPEKSI ASET (LANJUTAN)', 8, true, '#ffffff', 1.2);
        $p->text(555, 21, $code, 9, true, '#ffffff', 0, 'r');
        return 62;
    };
    $need = function (float $y, float $h) use ($newPage, $LIMIT): float { return ($y + $h <= $LIMIT) ? $y : $newPage(); };
    $section = function (string $title, float $y) use ($p, $TEAL, $LINE): float {
        $p->text(40, $y, $title, 7.5, true, $TEAL, 1.4); $p->line(40, $y + 7, 555, $y + 7, $LINE); return $y + 22;
    };

    $ins = $r['ins_name'] ? (($r['ins_nik'] ? $r['ins_nik'] . ' - ' : '') . $r['ins_name']) : '—';
    $rows = [
        ['Aset', $r['eq_code'] . ' - ' . $r['eq_name']], ['Tipe / lokasi', trim(($r['eq_type'] ?: '-') . ' · ' . ($r['eq_loc'] ?: '-'))],
        ['Template', (string)($r['template_name'] ?: '—')], ['Tanggal inspeksi', fdate($r['inspect_date'])], ['Inspektor', $ins],
        ['Hasil', $st['label'] . ($t['score'] !== null ? ' · skor ' . $t['score'] . '%' : '')],
        ['Ringkasan', $t['ok'] . ' sesuai · ' . $t['fail'] . ' tidak sesuai · ' . $t['na'] . ' N/A'],
    ];
    $y = 148;
    $p->text(40, $y, 'INFORMASI INSPEKSI', 7.5, true, $TEAL, 1.4); $p->line(40, $y + 7, 555, $y + 7, $LINE);
    $y += 26;
    foreach ($rows as [$lbl, $val]) {
        $lines = $p->wrap($val, 385, 10);
        $y = $need($y, count($lines) * 13 + 12);
        $p->text(40, $y, mb_strtoupper($lbl), 7, true, $MUT, .6);
        foreach ($lines as $i => $l) $p->text(170, $y + $i * 13, $l, 10, $lbl === 'Hasil', $lbl === 'Hasil' ? $tone : $INK);
        $y += count($lines) * 13 + 9; $p->line(40, $y - 5.5, 555, $y - 5.5, '#eef3f2');
    }
    $y += 14;

    // checklist
    $y = $need($y, 60);
    $y = $section('HASIL CHECKLIST', $y);
    $RC = ['Sesuai' => '#0f766e', 'Tidak Sesuai' => '#dc2626', 'N/A' => '#6b7f7b'];
    foreach ($items as $it) {
        $q = wrapLines($p, (string)$it['question'] . (!empty($it['critical']) ? '  [KRITIS]' : ''), 300, 9.5);
        $nt = trim((string)($it['note'] ?? '')) !== '' ? $p->wrap((string)$it['note'], 300, 8.5) : [];
        $h = count($q) * 12 + count($nt) * 11 + 10;
        $y = $need($y, $h);
        $p->text(40, $y, (string)(int)$it['seq'], 9, true, $TEAL);
        foreach ($q as $i => $l) $p->text(58, $y + $i * 12, $l, 9.5, false, $INK);
        $res = (string)($it['result'] ?: '—');
        $p->text(400, $y, $res, 9.5, true, $RC[$res] ?? $MUT);
        if (!empty($it['capa_code'])) $p->text(555, $y, $it['capa_code'], 8, false, $MUT, 0, 'r');
        $yy = $y + count($q) * 12;
        foreach ($nt as $l) { $p->text(58, $yy, $l, 8.5, false, $MUT); $yy += 11; }
        $y += $h; $p->line(40, $y - 6, 555, $y - 6, '#eef3f2');
    }
    $y += 10;

    if (trim((string)$r['notes']) !== '') {
        $y = $need($y, 50); $y = $section('CATATAN INSPEKTOR', $y);
        foreach ($p->wrap((string)$r['notes'], 515, 10) as $l) { $y = $need($y, 16); $p->text(40, $y, $l, 10, false, $INK); $y += 14; }
        $y += 10;
    }

    // tindak lanjut CAPA
    $capaRows = array_values(array_filter($items, fn($i) => !empty($i['capa_id'])));
    if ($capaRows) {
        $y = $need($y, 60); $y = $section('TINDAK LANJUT (CAPA)', $y);
        foreach ($capaRows as $it) {
            $cs = capa_state(['status' => $it['capa_status'], 'due_date' => $it['capa_due'], 'completed_date' => $it['capa_completed']]);
            $y = $need($y, 16);
            $p->text(40, $y, (string)$it['capa_code'], 9, true, $INK);
            $p->text(130, $y, 'Butir ' . (int)$it['seq'], 9, false, $MUT);
            $p->text(200, $y, $cs['label'], 9, true, $TONE[$cs['tone']]);
            $p->text(555, $y, 'Target ' . fdate($it['capa_due']), 9, false, $MUT, 0, 'r');
            $y += 15;
        }
        $y += 10;
    }

    // foto bukti
    $flat = [];
    foreach ($items as $it) foreach ($photos[(int)$it['id']] ?? [] as $ph) $flat[] = [$it, $ph];
    if ($flat) {
        $colW = 250.0; $gap = 15.0; $boxH = 150.0; $capH = 28.0; $cellH = $boxH + $capH;
        $y = $need($y + 4, 40 + $cellH); $y = $section('FOTO BUKTI', $y);
        foreach ($flat as $i => [$it, $ph]) {
            $col = $i % 2;
            if ($col === 0) { $y = $need($y, $cellH + 10); $rowY = $y; }
            $x = 40 + $col * ($colW + $gap);
            $p->rect($x, $rowY, $colW, $cellH, '#ffffff', $LINE, .8);
            $p->rect($x + .4, $rowY + .4, $colW - .8, $boxH - .8, '#f3f6f5');
            $path = insp_path((string)$ph['filename']);
            $data = $path && is_file($path) ? (string)file_get_contents($path) : '';
            if (!$data || !$p->imageFit($data, $x + 4, $rowY + 4, $colW - 8, $boxH - 8))
                $p->text($x + $colW / 2, $rowY + $boxH / 2, 'Foto tidak dapat dimuat', 8.5, false, $MUT, 0, 'c');
            $p->line($x, $rowY + $boxH, $x + $colW, $rowY + $boxH, $LINE, .8);
            $p->text($x + 8, $rowY + $boxH + 12, 'BUTIR ' . (int)$it['seq'] . ' · ' . mb_strtoupper((string)$it['result']), 7, true, $TEAL, .8);
            $p->text($x + 8, $rowY + $boxH + 23, mb_strimwidth((string)$it['question'], 0, 58, '…'), 8, false, $INK);
            if ($col === 1 || $i === count($flat) - 1) $y = $rowY + $cellH + 10;
        }
        $y += 6;
    }

    // pengesahan
    $y += 4; $bh = 96;
    $y = $need($y, 22 + $bh + 10);
    $y = $section('PENGESAHAN', $y);
    $bw = (515 - 24) / 3;
    $sign = [['Inspektor', (string)$r['ins_name'], (string)($r['ins_pos'] ?: 'Pelaksana inspeksi')], ['Verifikator HSE', '', 'Petugas HSE'], ['Disetujui', '', 'HSE Manager']];
    foreach ($sign as $i => [$role, $name, $sub]) {
        $x = 40 + $i * ($bw + 12);
        $p->rect($x, $y - 4, $bw, $bh, null, $LINE);
        $p->text($x + 10, $y + 9, mb_strtoupper($role), 7, true, $TEAL, 1);
        $p->text($x + 10, $y + 24, 'Tanggal : ...... / ...... / ..........', 7.5, false, $MUT);
        $p->line($x + 10, $y + $bh - 30, $x + $bw - 10, $y + $bh - 30, '#8da09c', .7);
        $p->text($x + 10, $y + $bh - 18, $name !== '' ? $name : '(................................)', 9, true, $INK);
        $p->text($x + 10, $y + $bh - 8, $sub, 7.5, false, $MUT);
    }

    $n = $p->pageCount();
    for ($i = 0; $i < $n; $i++) {
        $p->setPage($i);
        $p->line(40, 805, 555, 805, $LINE);
        $p->text(40, 820, 'Dicetak oleh ' . $printedBy . ' · ' . fdate(date('Y-m-d')) . ' ' . date('H.i'), 7, false, $MUT);
        $p->text(555, 820, $code . ' · Halaman ' . ($i + 1) . ' dari ' . $n, 7, false, $MUT, 0, 'r');
    }
    return $p->output($code);
}
/** Bungkus teks; selalu mengembalikan minimal satu baris */
function wrapLines(SimplePdf $p, string $t, float $w, float $size): array
{
    $l = $p->wrap($t, $w, $size);
    return $l ?: [''];
}
