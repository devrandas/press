<?php
/**
 * Pengendalian Dokumen (ISO 9001 / 14001 / 45001, SMK3): daftar SOP, Instruksi Kerja, Form, dsb.
 * lengkap dengan nomor revisi, persetujuan, dan tanggal tinjau ulang.
 *
 * Tabel:
 *   documents          : induk dokumen (modul "Pengendalian Dokumen" di modules.json, CRUD generik).
 *                        rev_no, effective_date, review_date, approved_by, approved_date, status DIHITUNG dari revisi
 *                        (doc_sync), bukan diisi manual di form, supaya daftar induk tidak bisa tidak sinkron.
 *   document_revisions : riwayat revisi. Satu revisi: Draft -> Diajukan -> Disetujui / Ditolak. Revisi yang disetujui
 *                        sebelumnya otomatis menjadi Usang. Berkas dilampirkan per revisi (sidik SHA-256 disimpan).
 *   document_reviews   : catatan tinjauan berkala TANPA perubahan isi (hanya-tambah), memajukan tanggal tinjau ulang.
 *
 * Status tersimpan: Draft | Dalam Review | Berlaku | Usang. "Perlu Ditinjau" tidak disimpan: dihitung dari tanggal
 * tinjau ulang yang sudah lewat (doc_status) sehingga selalu akurat tanpa tugas terjadwal.
 *
 * Skema dibuat otomatis (doc_ensure_schema) atau jalankan migrate_dokumen.sql bila user MySQL tak punya hak CREATE.
 */

const DOC_TYPES     = ['SOP', 'Instruksi Kerja', 'Form', 'Kebijakan', 'Manual', 'Lainnya'];
const DOC_STANDARDS = ['ISO 9001', 'ISO 14001', 'ISO 45001', 'SMK3', 'Terintegrasi', 'Lainnya'];
const DOC_CYCLES    = ['6', '12', '24', '36'];          // siklus tinjau (bulan)
const DOC_MAX_BYTES = 20 * 1024 * 1024;                  // batas berkas lampiran
const DOC_EXT       = [                                   // ekstensi yang diterima => jenis konten saat diunduh
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls'  => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'ppt'  => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'png'  => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
];

// ---------------------------------------------------------------- skema

function doc_ensure_schema(): bool
{
    if (!empty($_SESSION['_doc_schema'])) return true;
    try {
        $pdo = db();
        $pdo->exec("CREATE TABLE IF NOT EXISTS `documents` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            `doc_no` VARCHAR(80) NOT NULL,
            `title` VARCHAR(190) NOT NULL,
            `doc_type` VARCHAR(40) NULL,
            `standard` VARCHAR(40) NULL,
            `department_id` INT NULL,
            `owner_id` INT NULL,
            `review_cycle` INT NOT NULL DEFAULT 12,
            `rev_no` INT NULL,
            `effective_date` DATE NULL,
            `review_date` DATE NULL,
            `approved_by` VARCHAR(150) NULL,
            `approved_date` DATE NULL,
            `status` VARCHAR(30) NOT NULL DEFAULT 'Draft',
            `notes` TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `deleted_at` DATETIME NULL, `deleted_by` INT NULL,
            UNIQUE KEY `uq_documents_no` (`doc_no`),
            KEY `k_documents_review` (`review_date`),
            KEY `k_deleted_at` (`deleted_at`),
            CONSTRAINT fk_documents_dept FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL,
            CONSTRAINT fk_documents_owner FOREIGN KEY (`owner_id`) REFERENCES `employees`(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS `document_revisions` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            `document_id` INT NOT NULL,
            `rev_no` INT NOT NULL,
            `rev_date` DATE NULL,
            `change_summary` TEXT NULL,
            `location` VARCHAR(255) NULL,
            `file_stored` VARCHAR(40) NULL,
            `file_orig` VARCHAR(190) NULL,
            `file_size` INT NULL,
            `file_sha256` CHAR(64) NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'Draft',
            `prepared_by_id` INT NULL,
            `prepared_by` VARCHAR(150) NULL,
            `submitted_at` DATETIME NULL,
            `submitted_by_id` INT NULL,
            `submitted_by` VARCHAR(150) NULL,
            `decided_at` DATETIME NULL,
            `decided_by_id` INT NULL,
            `decided_by` VARCHAR(150) NULL,
            `decision_note` VARCHAR(500) NULL,
            `effective_date` DATE NULL,
            `review_date` DATE NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `deleted_at` DATETIME NULL, `deleted_by` INT NULL,
            UNIQUE KEY `uq_docrev` (`document_id`, `rev_no`),
            KEY `k_docrev_status` (`status`),
            KEY `k_deleted_at` (`deleted_at`),
            CONSTRAINT fk_docrev_doc FOREIGN KEY (`document_id`) REFERENCES `documents`(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS `document_reviews` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            `document_id` INT NOT NULL,
            `reviewed_at` DATE NOT NULL,
            `reviewer_id` INT NULL,
            `reviewer` VARCHAR(150) NOT NULL,
            `outcome` VARCHAR(40) NOT NULL DEFAULT 'Tetap berlaku',
            `note` VARCHAR(500) NULL,
            `prev_review_date` DATE NULL,
            `new_review_date` DATE NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY `k_docreview_doc` (`document_id`, `id`),
            CONSTRAINT fk_docreview_doc FOREIGN KEY (`document_id`) REFERENCES `documents`(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $_SESSION['_doc_schema'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES doc schema: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------- status & tanggal

/** Status tampilan: "Berlaku" yang tanggal tinjau ulangnya sudah lewat menjadi "Perlu Ditinjau" */
function doc_status(array $d): string
{
    $st = (string)($d['status'] ?? 'Draft');
    if ($st === 'Berlaku' && !empty($d['review_date']) && $d['review_date'] < date('Y-m-d')) return 'Perlu Ditinjau';
    return $st;
}
/** Keterangan tanggal tinjau ulang: [nada warna, teks] */
function doc_review_note(array $d): array
{
    if (empty($d['review_date']) || !in_array((string)($d['status'] ?? ''), ['Berlaku'], true)) return ['gray', ''];
    $days = (int)floor((strtotime($d['review_date']) - strtotime(date('Y-m-d'))) / 86400);
    if ($days < 0)   return ['red', 'Terlambat ' . abs($days) . ' hari dari jadwal tinjau ulang'];
    if ($days <= 30) return ['amber', 'Tinjau ulang ' . ($days === 0 ? 'hari ini' : $days . ' hari lagi')];
    return ['green', 'Tinjau ulang ' . $days . ' hari lagi'];
}
function doc_rev_label($n): string { return $n === null || $n === '' ? '—' : 'Rev. ' . str_pad((string)(int)$n, 2, '0', STR_PAD_LEFT); }
function doc_add_months(string $date, int $months): string
{
    $d = new DateTime($date); $day = (int)$d->format('j');
    $d->modify('first day of this month')->modify('+' . $months . ' months');
    $d->setDate((int)$d->format('Y'), (int)$d->format('n'), min($day, (int)$d->format('t')));   // 31 Jan + 1 bulan = 28/29 Feb, bukan 3 Mar
    return $d->format('Y-m-d');
}
function doc_valid_date($s): bool { $d = DateTime::createFromFormat('Y-m-d', (string)$s); return $d && $d->format('Y-m-d') === (string)$s; }

// ---------------------------------------------------------------- hak akses

function doc_can_write(): bool { return can_write(); }                                                       // admin, HSE manager, supervisor
function doc_can_approve(): bool { return in_array(user()['role'] ?? '', ['admin', 'hse_manager'], true); }  // penyetuju & tandai usang

// ---------------------------------------------------------------- data

function doc_fetch(int $id): ?array
{
    $s = db()->prepare("SELECT d.*, dp.name AS dept_name, e.nik AS owner_nik, e.name AS owner_name, e.position AS owner_pos
        FROM documents d LEFT JOIN departments dp ON dp.id = d.department_id AND dp.deleted_at IS NULL
        LEFT JOIN employees e ON e.id = d.owner_id AND e.deleted_at IS NULL
        WHERE d.id = ? AND d.deleted_at IS NULL");
    $s->execute([$id]);
    return $s->fetch() ?: null;
}
function doc_revisions(int $docId): array
{
    $s = db()->prepare('SELECT * FROM document_revisions WHERE document_id = ? AND deleted_at IS NULL ORDER BY rev_no DESC');
    $s->execute([$docId]);
    return $s->fetchAll();
}
/** Nomor revisi berikutnya (revisi yang sudah dihapus lunak tetap dihitung agar nomor tidak dipakai ulang) */
function doc_next_rev(int $docId): int
{
    $s = db()->prepare('SELECT COALESCE(MAX(rev_no), -1) + 1 FROM document_revisions WHERE document_id = ?'); $s->execute([$docId]);
    return (int)$s->fetchColumn();
}
function doc_rev_fetch(int $id, int $docId = 0): ?array
{
    $s = db()->prepare('SELECT * FROM document_revisions WHERE id = ? AND deleted_at IS NULL' . ($docId ? ' AND document_id = ?' : ''));
    $s->execute($docId ? [$id, $docId] : [$id]);
    return $s->fetch() ?: null;
}
function doc_reviews(int $docId, int $limit = 20): array
{
    $s = db()->prepare('SELECT * FROM document_reviews WHERE document_id = ? ORDER BY id DESC LIMIT ' . (int)$limit);
    $s->execute([$docId]);
    return $s->fetchAll();
}
/** Revisi yang masih terbuka (Draft / Diajukan / Ditolak yang belum diperbaiki) */
function doc_open_revision(array $revs): ?array
{
    foreach ($revs as $r) if (in_array($r['status'], ['Draft', 'Diajukan', 'Ditolak'], true)) return $r;
    return null;
}
/** Ringkasan jumlah revisi per dokumen untuk kolom daftar: doc_id => revisi menunggu keputusan */
function doc_pending_counts(): array
{
    $o = [];
    try { foreach (db()->query("SELECT document_id, COUNT(*) n FROM document_revisions WHERE deleted_at IS NULL AND status='Diajukan' GROUP BY document_id") as $r) $o[(int)$r['document_id']] = (int)$r['n']; }
    catch (Throwable $e) {}
    return $o;
}

/**
 * Hitung ulang kepala dokumen dari revisi: revisi Disetujui terbaru -> Rev., tanggal berlaku, penyetuju, tinjau ulang.
 * $force = status yang dipaksa ('Berlaku' saat persetujuan, 'Usang' saat ditandai usang); null = turunkan dari data.
 */
function doc_sync(int $docId, ?string $force = null): void
{
    $pdo = db();
    $d = $pdo->prepare('SELECT id, status FROM documents WHERE id = ?'); $d->execute([$docId]); $doc = $d->fetch();
    if (!$doc) return;
    $s = $pdo->prepare("SELECT * FROM document_revisions WHERE document_id = ? AND status = 'Disetujui' AND deleted_at IS NULL ORDER BY rev_no DESC LIMIT 1");
    $s->execute([$docId]); $ap = $s->fetch();
    if ($ap) {
        $review = $ap['review_date'];
        $r = $pdo->prepare('SELECT new_review_date FROM document_reviews WHERE document_id = ? AND reviewed_at >= ? ORDER BY id DESC LIMIT 1');
        $r->execute([$docId, $ap['effective_date']]);
        if (($nr = $r->fetchColumn()) && $nr > $review) $review = $nr;      // tinjauan berkala tanpa revisi memajukan jadwal
        $status = $force ?: ($doc['status'] === 'Usang' ? 'Usang' : 'Berlaku');
        $pdo->prepare('UPDATE documents SET rev_no=?, effective_date=?, review_date=?, approved_by=?, approved_date=?, status=? WHERE id=?')
            ->execute([$ap['rev_no'], $ap['effective_date'], $review, $ap['decided_by'], $ap['decided_at'] ? substr($ap['decided_at'], 0, 10) : null, $status, $docId]);
    } else {
        $q = $pdo->prepare("SELECT COUNT(*) FROM document_revisions WHERE document_id = ? AND status = 'Diajukan' AND deleted_at IS NULL");
        $q->execute([$docId]);
        $status = $force ?: ($doc['status'] === 'Usang' ? 'Usang' : ((int)$q->fetchColumn() > 0 ? 'Dalam Review' : 'Draft'));
        $pdo->prepare('UPDATE documents SET rev_no=NULL, effective_date=NULL, review_date=NULL, approved_by=NULL, approved_date=NULL, status=? WHERE id=?')
            ->execute([$status, $docId]);
    }
}

/** Hook simpan form dokumen (CRUD generik): kolom turunan tidak boleh tertimpa NULL */
function doc_before_save(array &$d, ?int $id): void
{
    $keep = ['rev_no', 'effective_date', 'review_date', 'approved_by', 'approved_date', 'status'];
    if (!isset($d['review_cycle']) || !in_array((string)$d['review_cycle'], DOC_CYCLES, true)) $d['review_cycle'] = 12;
    if ($id) {
        $s = db()->prepare('SELECT ' . implode(',', $keep) . ' FROM documents WHERE id = ?'); $s->execute([$id]);
        if ($cur = $s->fetch()) { foreach ($keep as $k) $d[$k] = $cur[$k]; return; }
    }
    foreach ($keep as $k) $d[$k] = null;
    $d['status'] = 'Draft';
}
/** Dokumen yang tampil di daftar generik: tampilkan status turunan (Perlu Ditinjau) */
function doc_decorate_rows(array $rows): array
{
    foreach ($rows as &$r) $r['status'] = doc_status($r);
    return $rows;
}
/** Dokumen yang masih berlaku / dalam review tidak boleh dihapus: tandai Usang lebih dulu */
function doc_delete_block(int $id): ?string
{
    $s = db()->prepare('SELECT doc_no, status FROM documents WHERE id = ? AND deleted_at IS NULL'); $s->execute([$id]);
    $d = $s->fetch();
    if ($d && in_array($d['status'], ['Berlaku', 'Dalam Review'], true))
        return 'Dokumen ' . $d['doc_no'] . ' masih ' . $d['status'] . ' sehingga tidak dapat dihapus. Tandai Usang dulu di halaman detail dokumen (ikon dokumen pada daftar).';
    return null;
}

// ---------------------------------------------------------------- berkas lampiran

function doc_dir(): string { return dirname(__DIR__) . '/uploads/doc'; }
function doc_file_path(?string $stored): ?string
{
    return ($stored && preg_match('/^[a-f0-9]{32}\.dat$/', $stored)) ? doc_dir() . '/' . $stored : null;
}
function doc_ext(string $name): string { return strtolower(pathinfo($name, PATHINFO_EXTENSION)); }
function doc_size_text(int $b): string { return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : number_format(max(1, $b) / 1024, 0, ',', '.') . ' KB'; }

/** Ambil satu berkas unggahan dari $_FILES[$field]; null bila tidak ada yang dipilih */
function doc_upload_field(string $field): ?array
{
    if (empty($_FILES[$field]) || is_array($_FILES[$field]['name'])) return null;
    $f = $_FILES[$field];
    if ((int)$f['error'] === UPLOAD_ERR_NO_FILE) return null;
    return ['name' => (string)$f['name'], 'tmp' => (string)$f['tmp_name'], 'error' => (int)$f['error'], 'size' => (int)$f['size']];
}
/** Validasi isi berkas (tanda tangan byte), bukan hanya ekstensi. [ok, galat] */
function doc_check_file(array $f): array
{
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $m = [UPLOAD_ERR_INI_SIZE => 'melebihi batas ukuran server (' . ini_get('upload_max_filesize') . ')', UPLOAD_ERR_FORM_SIZE => 'terlalu besar',
              UPLOAD_ERR_PARTIAL => 'terunggah sebagian, coba lagi', UPLOAD_ERR_NO_TMP_DIR => 'folder sementara server tidak ada', UPLOAD_ERR_CANT_WRITE => 'tidak dapat ditulis server'];
        return [false, 'Berkas gagal diunggah: ' . ($m[$f['error']] ?? 'kesalahan unggah') . '.'];
    }
    if (!is_uploaded_file($f['tmp'])) return [false, 'Berkas tidak valid.'];
    if ($f['size'] <= 0) return [false, 'Berkas kosong.'];
    if ($f['size'] > DOC_MAX_BYTES) return [false, 'Berkas terlalu besar (maksimum ' . (DOC_MAX_BYTES / 1048576) . ' MB).'];
    $ext = doc_ext($f['name']);
    if (!isset(DOC_EXT[$ext])) return [false, 'Jenis berkas .' . ($ext ?: '?') . ' tidak diterima. Gunakan: ' . implode(', ', array_keys(DOC_EXT)) . '.'];
    $h = (string)file_get_contents($f['tmp'], false, null, 0, 8);
    $ok = true;
    if ($ext === 'pdf') $ok = strncmp($h, '%PDF-', 5) === 0;
    elseif (in_array($ext, ['docx', 'xlsx', 'pptx'], true)) $ok = strncmp($h, "PK\x03\x04", 4) === 0;
    elseif (in_array($ext, ['doc', 'xls', 'ppt'], true)) $ok = strncmp($h, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", 8) === 0;
    elseif ($ext === 'png') $ok = strncmp($h, "\x89PNG", 4) === 0;
    elseif (in_array($ext, ['jpg', 'jpeg'], true)) $ok = strncmp($h, "\xFF\xD8\xFF", 3) === 0;
    return $ok ? [true, ''] : [false, 'Isi berkas tidak sesuai dengan ekstensi .' . $ext . '.'];
}
/** Simpan berkas ke uploads/doc dengan nama acak. [data kolom|null, galat|null] */
function doc_store_file(array $f): array
{
    [$ok, $err] = doc_check_file($f);
    if (!$ok) return [null, $err];
    $dir = doc_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return [null, 'Folder uploads/doc tidak dapat dibuat. Pastikan uploads/ dapat ditulis web server.'];
    foreach (['index.html' => '', '.htaccess' => "# Berkas hanya boleh diakses lewat dokumen_file.php (wajib login). Blokir akses langsung.\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\nOptions -Indexes\n"] as $n => $c)
        if (!is_file("$dir/$n")) @file_put_contents("$dir/$n", $c);
    $stored = bin2hex(random_bytes(16)) . '.dat';
    if (!@move_uploaded_file($f['tmp'], "$dir/$stored")) return [null, 'Berkas tidak dapat disimpan. Pastikan folder uploads/doc dapat ditulis web server.'];
    @chmod("$dir/$stored", 0644);
    $orig = preg_replace('/[^\p{L}\p{N}._ ()\-]+/u', '_', basename(str_replace('\\', '/', $f['name'])));
    return [[
        'file_stored' => $stored, 'file_orig' => mb_substr($orig, 0, 190), 'file_size' => (int)filesize("$dir/$stored"),
        'file_sha256' => hash_file('sha256', "$dir/$stored"),
    ], null];
}

// ---------------------------------------------------------------- aksi revisi

/** Daftar galat yang mencegah pengajuan; kosong = siap diajukan */
function doc_submit_problems(array $rev): array
{
    $p = [];
    if (trim((string)$rev['change_summary']) === '') $p[] = 'Ringkasan perubahan belum diisi.';
    if (empty($rev['file_stored']) && trim((string)$rev['location']) === '') $p[] = 'Lampirkan berkas atau isi lokasi / tautan dokumen.';
    if (empty($rev['rev_date'])) $p[] = 'Tanggal revisi belum diisi.';
    return $p;
}
/** Boleh menyetujui revisi ini? Penyetuju tidak boleh orang yang mengajukannya (pemisahan tugas). [ok, alasan] */
function doc_can_approve_rev(array $rev): array
{
    if (!doc_can_approve()) return [false, 'Hanya HSE Manager / Admin yang dapat menyetujui atau menolak revisi.'];
    $same = (int)($rev['submitted_by_id'] ?? 0) === (int)(user()['id'] ?? -1);
    if ($same && (string)env('DOC_ALLOW_SELF_APPROVE', '0') !== '1')
        return [false, 'Anda yang mengajukan revisi ini. Persetujuan harus dilakukan pengguna lain (pemisahan tugas).'];
    return [true, ''];
}

/** Setujui revisi dengan konfirmasi password (+2FA). [berhasil, pesan] */
function doc_approve(int $docId, int $revId, array $in): array
{
    $u = user(); if (!$u) return [false, 'Sesi Anda berakhir. Masuk kembali.'];
    $doc = doc_fetch($docId); $rev = doc_rev_fetch($revId, $docId);
    if (!$doc || !$rev) return [false, 'Dokumen atau revisi tidak ditemukan.'];
    if ($rev['status'] !== 'Diajukan') return [false, 'Revisi ini tidak sedang menunggu persetujuan.'];
    [$okRole, $why] = doc_can_approve_rev($rev);
    if (!$okRole) return [false, $why];
    $eff = trim((string)($in['effective_date'] ?? ''));
    if (!doc_valid_date($eff)) return [false, 'Tanggal berlaku tidak valid.'];
    $rv = trim((string)($in['review_date'] ?? ''));
    if ($rv === '') $rv = doc_add_months($eff, (int)($doc['review_cycle'] ?: 12));
    if (!doc_valid_date($rv) || $rv <= $eff) return [false, 'Tanggal tinjau ulang harus setelah tanggal berlaku.'];

    $ident = 'u' . (int)$u['id'];
    if (($wait = sec_lock_remaining('sign', $ident)) > 0) return [false, sec_wait_text($wait)];
    [$ok, $err] = approval_reauth((int)$u['id'], (string)($in['password'] ?? ''), (string)($in['totp'] ?? ''));
    if (!$ok) {
        sec_fail('sign', $ident);
        audit_log('security', 'documents', $docId, $doc['doc_no'], 'Persetujuan revisi dokumen gagal: konfirmasi identitas ditolak');
        return [false, $err];
    }
    sec_clear('sign', $ident);

    $pdo = db(); $now = date('Y-m-d H:i:s');
    try {
        $pdo->beginTransaction();
        $chk = $pdo->prepare('SELECT status FROM document_revisions WHERE id = ? FOR UPDATE'); $chk->execute([$revId]);
        if ($chk->fetchColumn() !== 'Diajukan') { $pdo->rollBack(); return [false, 'Revisi ini baru saja diproses pengguna lain. Muat ulang halaman.']; }
        $pdo->prepare("UPDATE document_revisions SET status='Usang' WHERE document_id=? AND status='Disetujui' AND deleted_at IS NULL")->execute([$docId]);
        $pdo->prepare("UPDATE document_revisions SET status='Disetujui', decided_at=?, decided_by_id=?, decided_by=?, decision_note=?, effective_date=?, review_date=? WHERE id=?")
            ->execute([$now, (int)$u['id'], mb_substr((string)$u['name'], 0, 150), mb_substr(trim((string)($in['note'] ?? '')), 0, 500) ?: null, $eff, $rv, $revId]);
        doc_sync($docId, 'Berlaku');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('QHSES doc_approve: ' . $e->getMessage());
        return [false, 'Persetujuan gagal disimpan.' . (APP_DEBUG ? ' ' . $e->getMessage() : '')];
    }
    audit_log('approve', 'documents', $docId, $doc['doc_no'], 'Revisi ' . doc_rev_label($rev['rev_no']) . ' disetujui, berlaku ' . $eff . ', tinjau ulang ' . $rv, [
        'rev_no' => ['label' => 'Revisi', 'old' => $doc['rev_no'] === null ? null : doc_rev_label($doc['rev_no']), 'new' => doc_rev_label($rev['rev_no'])],
        'effective_date' => ['label' => 'Berlaku sejak', 'old' => $doc['effective_date'], 'new' => $eff],
        'review_date' => ['label' => 'Tinjau ulang', 'old' => $doc['review_date'], 'new' => $rv],
    ]);
    return [true, doc_rev_label($rev['rev_no']) . ' disetujui dan kini berlaku. Revisi sebelumnya otomatis menjadi Usang.'];
}

// ---------------------------------------------------------------- pengingat & dasbor

/** Pengingat tinjau ulang dokumen & revisi menunggu persetujuan (untuk lonceng pengingat) */
function doc_reminders(): array
{
    $out = [];
    try {
        $soon = date('Y-m-d', strtotime('+30 days')); $today = date('Y-m-d');
        $s = db()->prepare("SELECT id, doc_no, title, review_date FROM documents WHERE deleted_at IS NULL AND status='Berlaku' AND review_date IS NOT NULL AND review_date<=?");
        $s->execute([$soon]);
        foreach ($s->fetchAll() as $r)
            $out[] = ['lvl' => $r['review_date'] < $today ? 'red' : 'amber', 'title' => 'Tinjau ulang dokumen · ' . $r['doc_no'],
                'sub' => mb_strimwidth($r['title'], 0, 60, '…') . ($r['review_date'] < $today ? ' (lewat jadwal)' : ''), 'date' => $r['review_date'], 'href' => 'dokumen_view.php?id=' . (int)$r['id']];
        if (doc_can_approve()) {
            $uid = (int)(user()['id'] ?? 0);
            $q = db()->prepare("SELECT r.document_id, r.rev_no, d.doc_no, d.title FROM document_revisions r JOIN documents d ON d.id=r.document_id
                WHERE r.deleted_at IS NULL AND d.deleted_at IS NULL AND r.status='Diajukan' AND (r.submitted_by_id IS NULL OR r.submitted_by_id<>?)");
            $q->execute([$uid]);
            foreach ($q->fetchAll() as $r)
                $out[] = ['lvl' => 'amber', 'title' => 'Revisi dokumen menunggu persetujuan · ' . $r['doc_no'], 'sub' => doc_rev_label($r['rev_no']) . ' · ' . mb_strimwidth($r['title'], 0, 50, '…'), 'date' => null, 'href' => 'dokumen_view.php?id=' . (int)$r['document_id'] . '#revisi'];
        }
    } catch (Throwable $e) {}
    return $out;
}
/** Angka ringkas untuk dasbor */
function doc_stats(): array
{
    $o = ['active' => 0, 'due' => 0, 'overdue' => 0, 'pending' => 0];
    try {
        $r = db()->query("SELECT SUM(status='Berlaku') a, SUM(status='Berlaku' AND review_date IS NOT NULL AND review_date<=DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND review_date>=CURDATE()) d,
            SUM(status='Berlaku' AND review_date<CURDATE()) o FROM documents WHERE deleted_at IS NULL")->fetch();
        $o['active'] = (int)$r['a']; $o['due'] = (int)$r['d']; $o['overdue'] = (int)$r['o'];
        $o['pending'] = (int)db()->query("SELECT COUNT(*) FROM document_revisions r JOIN documents d ON d.id=r.document_id WHERE r.deleted_at IS NULL AND d.deleted_at IS NULL AND r.status='Diajukan'")->fetchColumn();
    } catch (Throwable $e) {}
    return $o;
}

/** Boleh mengunduh berkas revisi ini? Penyusun melihat semua; pengguna lain hanya revisi yang berlaku (bukan draf / usang) */
function doc_file_visible(array $doc, array $rev, bool $canW): bool
{
    if (empty($rev['file_stored'])) return false;
    if ($canW) return true;
    return $rev['status'] === 'Disetujui' && ($doc['status'] ?? '') === 'Berlaku';
}
