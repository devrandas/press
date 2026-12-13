<?php
/**
 * Alur persetujuan bertingkat + tanda tangan digital untuk Izin Kerja (PTW), CAPA, Laporan Insiden, dan Management of Change (MOC).
 *
 * Alur: Pengaju (1) -> Supervisor (2) -> HSE (3) -> Penyetuju (4). Tiap tahap ditandatangani oleh pengguna
 * yang login dengan konfirmasi ulang password (dan kode 2FA bila akunnya memakai 2FA).
 * Khusus PTW, penanda tangan juga dibatasi data karyawannya (ptw_signer_problem di access.php): pengaju = pemohon sendiri,
 * supervisor satu departemen dengan pemohon, HSE dari departemen HSE & Kualitas, penyetuju berjabatan PM / Manajer Area /
 * Superintendent / Supervisor Fasilitas / Supervisor Operasional.
 *
 * Tanda tangan digital TANPA gambar: berupa stempel teks (nama + waktu WIB + kode verifikasi) yang tercetak
 * di PDF. Kode verifikasi = HMAC-SHA256(APP_KEY, sidik baris) sehingga tidak bisa dibuat tanpa kunci server,
 * dan dapat diperiksa publik di verify_sign.php.
 *
 * Penyimpanan: tabel `approval_signatures` bersifat hanya-tambah (tidak ada kode untuk mengubah / menghapus).
 * Setiap baris menyimpan sidik isi dokumen (content_hash) dan sidik baris sebelumnya (prev_hash) sehingga
 * perubahan isi dokumen atau pengubahan riwayat langsung di database terdeteksi.
 *
 * Status alur DIHITUNG dari baris-baris tanda tangan (bukan disimpan), jadi tidak bisa tidak sinkron:
 *   draft    : belum diajukan, atau persetujuan ditarik
 *   pending  : n tanda tangan masuk, menunggu tahap n+1
 *   approved : 4 tanda tangan lengkap
 *   rejected : ditolak pada salah satu tahap
 *   legacy   : PTW lama berstatus Disetujui/Selesai tanpa tanda tangan digital (sebelum fitur ini ada)
 */
require_once __DIR__ . '/ptw.php';

const APPROVAL_TOTAL = 4;
const APPROVAL_PDF_H = 195.0;   // tinggi yang perlu dicadangkan di PDF (kotak + catatan)

/**
 * Tahap & peran yang berhak menandatangani. Ubah di sini bila struktur organisasi berbeda.
 * Satu pengguna tidak boleh menandatangani dua tahap pada dokumen yang sama (pemisahan tugas),
 * kecuali APPROVAL_ALLOW_SAME_SIGNER=1 di .env.
 */
function approval_step(int $n): array
{
    static $s = [
        1 => ['label' => 'Pengaju',    'desc' => 'Pengaju dokumen',            'roles' => ['admin', 'hse_manager', 'supervisor']],
        2 => ['label' => 'Supervisor', 'desc' => 'Supervisor / atasan langsung', 'roles' => ['supervisor', 'admin']],
        3 => ['label' => 'HSE',        'desc' => 'Verifikator HSE',            'roles' => ['hse_manager', 'admin']],
        4 => ['label' => 'Penyetuju',  'desc' => 'Penyetuju akhir',            'roles' => ['hse_manager', 'admin']],
    ];
    return $s[$n];
}

/** Jenis dokumen yang memakai alur. 'signed' = field yang isinya dikunci & disidik saat ditandatangani. */
function approval_entities(): array
{
    static $e = [
        'permit' => [
            'table' => 'permits', 'module' => 'permits', 'label' => 'Izin Kerja (PTW)', 'view' => 'ptw_view.php?id=%d',
            'signed' => ['work_type', 'location', 'requester_id', 'approver_id', 'start_date', 'end_date', 'work_desc', 'precautions'],
        ],
        'capa' => [
            'table' => 'capa', 'module' => 'capa', 'label' => 'Tindakan Korektif (CAPA)', 'view' => 'capa_view.php?id=%d',
            'signed' => ['source', 'incident_id', 'action', 'pic_id', 'due_date'],
        ],
        'incident' => [
            'table' => 'incidents', 'module' => 'incidents', 'label' => 'Laporan Insiden', 'view' => 'record_view.php?e=incident&id=%d',
            'signed' => ['incident_date', 'location', 'department_id', 'category', 'severity', 'person_id', 'lost_days', 'description', 'immediate_action', 'reporter_id'],
        ],
        'moc' => [
            'table' => 'moc_requests', 'module' => 'moc', 'label' => 'Management of Change (MOC)', 'view' => 'moc_view.php?id=%d',
            'signed' => ['title', 'change_type', 'change_nature', 'temp_end_date', 'requester_id', 'description', 'reason', 'planned_start', 'planned_end',
                         'impact_ohs', 'impact_env', 'impact_quality', 'legal_impact', 'risk_assessment', 'controls'],
        ],
    ];
    return $e;
}
function approval_entity_for_table(string $t): ?string
{
    foreach (approval_entities() as $k => $d) if ($d['table'] === $t) return $k;
    return null;
}
function approval_view_url(string $entity, int $id): string
{
    return sprintf(approval_entities()[$entity]['view'], $id) . '#persetujuan';
}

// ---------------------------------------------------------------- kesiapan & skema

/** Alasan alur belum aktif, atau null bila siap */
function approval_reason(): ?string
{
    static $r = false;
    if ($r !== false) return $r;
    if ((string)env('APP_KEY', '') === '')
        return $r = 'APP_KEY di file .env belum diisi (dipakai untuk kode verifikasi tanda tangan). Buat dengan: php -r "echo bin2hex(random_bytes(32));"';
    if (!approval_ensure_schema())
        return $r = 'Tabel approval_signatures belum ada dan tidak dapat dibuat otomatis. Jalankan migrate_approval.sql di phpMyAdmin.';
    return $r = null;
}
function approval_enabled(): bool { return approval_reason() === null; }

function approval_ensure_schema(): bool
{
    if (!empty($_SESSION['_approval_schema'])) return true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS `approval_signatures` (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            entity VARCHAR(20) NOT NULL,
            record_id INT NOT NULL,
            cycle INT NOT NULL,
            step TINYINT NOT NULL,
            action VARCHAR(10) NOT NULL,
            user_id INT NULL,
            user_name VARCHAR(150) NOT NULL,
            user_role VARCHAR(30) NULL,
            signed_at DATETIME NOT NULL,
            note VARCHAR(500) NULL,
            doc_code VARCHAR(120) NULL,
            content_hash CHAR(64) NOT NULL,
            prev_hash CHAR(64) NULL,
            row_hash CHAR(64) NOT NULL,
            verify_code CHAR(14) NOT NULL,
            ip VARCHAR(45) NULL,
            UNIQUE KEY uq_appr_code (verify_code),
            UNIQUE KEY uq_appr_step (entity, record_id, cycle, step),
            KEY k_appr_doc (entity, record_id, id),
            KEY k_appr_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $_SESSION['_approval_schema'] = 1;
        return true;
    } catch (Throwable $e) {
        if (empty($_SESSION['_approval_schema_err'])) { $_SESSION['_approval_schema_err'] = 1; error_log('QHSES approval schema: ' . $e->getMessage()); }
        return false;
    }
}

// ---------------------------------------------------------------- sidik & kode verifikasi

function approval_key(): string { return hash('sha256', 'qhses-approval-v1|' . (string)env('APP_KEY', ''), true); }

/** Sidik isi dokumen: hanya field yang dikunci (bukan status / foto), agar siklus hidup dokumen tetap bebas */
function approval_content_hash(string $entity, array $doc): string
{
    $vals = [];
    foreach (approval_entities()[$entity]['signed'] as $f) $vals[$f] = trim((string)($doc[$f] ?? ''));
    return hash('sha256', json_encode([$entity, (string)($doc['code'] ?? ''), $vals], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}
function approval_row_hash(array $r): string
{
    $v = [];
    foreach (['entity', 'record_id', 'cycle', 'step', 'action', 'user_id', 'user_name', 'user_role', 'signed_at', 'note', 'doc_code', 'content_hash', 'prev_hash'] as $k)
        $v[] = (string)($r[$k] ?? '');
    return hash('sha256', json_encode($v, JSON_UNESCAPED_UNICODE));
}
/** Kode verifikasi 12 karakter (XXXX-XXXX-XXXX), tanpa karakter yang mudah tertukar (0/O, 1/I) */
function approval_code(string $rowHash): string
{
    $al = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $mac = hash_hmac('sha256', $rowHash, approval_key(), true);
    $c = '';
    for ($i = 0; $i < 12; $i++) $c .= $al[ord($mac[$i]) & 31];
    return substr($c, 0, 4) . '-' . substr($c, 4, 4) . '-' . substr($c, 8, 4);
}
/** Rapikan masukan pengguna menjadi format kode; null bila bentuknya tidak mungkin sah */
function approval_code_normalize(string $in): ?string
{
    $s = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $in));
    return preg_match('/^[A-HJ-NP-Z2-9]{12}$/', $s) ? substr($s, 0, 4) . '-' . substr($s, 4, 4) . '-' . substr($s, 8, 4) : null;
}

/** Baris tanda tangan utuh? (sidik baris, rantai prev_hash, dan kode verifikasi cocok). Mengembalikan id baris pertama yang rusak atau null. */
function approval_chain_break(array $rows): ?int
{
    $prev = '';
    foreach ($rows as $r) {
        $okHash = hash_equals(approval_row_hash($r), (string)$r['row_hash']);
        $okPrev = (string)($r['prev_hash'] ?? '') === $prev;
        $okCode = hash_equals(approval_code((string)$r['row_hash']), (string)$r['verify_code']);
        if (!$okHash || !$okPrev || !$okCode) return (int)$r['id'];
        $prev = (string)$r['row_hash'];
    }
    return null;
}

// ---------------------------------------------------------------- data

function approval_doc(string $entity, int $id): ?array
{
    $t = approval_entities()[$entity]['table'] ?? null;
    if (!$t) return null;
    $s = db()->prepare("SELECT * FROM `$t` WHERE id = ? AND deleted_at IS NULL");
    $s->execute([$id]);
    return $s->fetch() ?: null;
}
function approval_rows(string $entity, int $id): array
{
    $s = db()->prepare('SELECT * FROM approval_signatures WHERE entity = ? AND record_id = ? ORDER BY id');
    $s->execute([$entity, $id]);
    return $s->fetchAll();
}

/** Hitung status alur dari baris tanda tangan (fungsi murni; $doc opsional untuk deteksi legacy & perubahan isi) */
function approval_compute(string $entity, array $rows, ?array $doc = null, bool $checkChain = true): array
{
    $cycle = 0;
    foreach ($rows as $r) $cycle = max($cycle, (int)$r['cycle']);
    $sigs = []; $reject = null; $withdraw = null;
    foreach ($rows as $r) {
        if ((int)$r['cycle'] !== $cycle) continue;
        if ($r['action'] === 'sign') $sigs[(int)$r['step']] = $r;
        elseif ($r['action'] === 'reject') $reject = $r;
        elseif ($r['action'] === 'withdraw') $withdraw = $r;
    }
    $n = 0; while (isset($sigs[$n + 1])) $n++;

    if (!$rows) $status = 'draft';
    elseif ($withdraw) $status = 'draft';
    elseif ($reject) $status = 'rejected';
    elseif ($n >= APPROVAL_TOTAL) $status = 'approved';
    elseif ($n >= 1) $status = 'pending';
    else $status = 'draft';
    if (!$rows && $entity === 'permit' && $doc && in_array((string)($doc['status'] ?? ''), ['Disetujui', 'Selesai'], true)) $status = 'legacy';

    // withdraw/reject tahap sebelumnya tetap dilaporkan walau siklus baru belum mulai
    $lastEnd = null;
    foreach (array_reverse($rows) as $r) if (in_array($r['action'], ['reject', 'withdraw'], true)) { $lastEnd = $r; break; }

    switch ($status) {
        case 'pending':  $label = 'Menunggu ' . approval_step($n + 1)['label'] . ' (' . $n . '/' . APPROVAL_TOTAL . ')'; $tone = 'amber'; break;
        case 'approved': $label = 'Disetujui lengkap (' . APPROVAL_TOTAL . '/' . APPROVAL_TOTAL . ')'; $tone = 'green'; break;
        case 'rejected': $label = 'Ditolak · tahap ' . approval_step((int)$reject['step'])['label']; $tone = 'red'; break;
        case 'legacy':   $label = 'Disetujui manual (sebelum alur digital)'; $tone = 'gray'; break;
        default:         $label = ($lastEnd && $lastEnd['action'] === 'withdraw') ? 'Ditarik · belum diajukan ulang' : 'Belum diajukan'; $tone = 'gray';
    }

    $changed = false;
    if ($doc && in_array($status, ['pending', 'approved'], true)) {
        $h = approval_content_hash($entity, $doc);
        foreach ($sigs as $s) if (!hash_equals((string)$s['content_hash'], $h)) { $changed = true; break; }
    }
    return [
        'status' => $status, 'label' => $label, 'tone' => $tone, 'cycle' => $cycle,
        'next_cycle' => in_array($status, ['pending', 'approved'], true) ? $cycle : $cycle + 1,
        'n' => $status === 'approved' ? APPROVAL_TOTAL : ($status === 'pending' ? $n : 0),
        'sigs' => in_array($status, ['pending', 'approved', 'rejected'], true) ? $sigs : [],
        'reject' => $status === 'rejected' ? $reject : null,
        'last_end' => $lastEnd, 'rows' => $rows,
        'changed' => $changed,
        'chain_break' => $checkChain ? approval_chain_break($rows) : null,
        'enabled' => true,
    ];
}

/** Status alur satu dokumen. Bila alur belum aktif: ['enabled' => false, 'status' => 'off', ...] */
function approval_state_for(string $entity, int $id, ?array $doc = null, bool $checkChain = true): array
{
    if (!approval_enabled()) {
        return ['status' => 'off', 'label' => 'Alur digital nonaktif', 'tone' => 'gray', 'cycle' => 0, 'next_cycle' => 1, 'n' => 0,
                'sigs' => [], 'reject' => null, 'last_end' => null, 'rows' => [], 'changed' => false, 'chain_break' => null, 'enabled' => false];
    }
    return approval_compute($entity, approval_rows($entity, $id), $doc, $checkChain);
}

/** Status banyak dokumen sekaligus untuk kolom daftar: id => state ringkas. $docs = id => baris dokumen */
function approval_bulk(string $entity, array $docs): array
{
    $out = [];
    if (!$docs || !approval_enabled()) return $out;
    $ids = array_map('intval', array_keys($docs));
    $in = implode(',', array_fill(0, count($ids), '?'));
    $s = db()->prepare("SELECT * FROM approval_signatures WHERE entity = ? AND record_id IN ($in) ORDER BY id");
    $s->execute(array_merge([$entity], $ids));
    $by = [];
    foreach ($s->fetchAll() as $r) $by[(int)$r['record_id']][] = $r;
    foreach ($docs as $id => $doc) $out[(int)$id] = approval_compute($entity, $by[(int)$id] ?? [], $doc, false);
    return $out;
}

/** Teks masalah integritas persetujuan PTW, atau null bila baik / tidak berlaku */
function approval_integrity(string $entity, array $doc): ?string
{
    if (!approval_enabled() || empty($doc['id'])) return null;
    try { $st = approval_state_for($entity, (int)$doc['id'], $doc); } catch (Throwable $e) { return null; }
    if ($st['status'] === 'legacy' || !$st['rows']) return null;
    if ($st['chain_break'] !== null) return 'Rantai tanda tangan digital tidak utuh (data persetujuan diubah di luar aplikasi).';
    if ($st['changed']) return 'Isi dokumen berubah setelah ditandatangani.';
    if ($entity === 'permit' && ($doc['status'] ?? '') === 'Disetujui' && $st['status'] !== 'approved')
        return 'Status Disetujui tidak didukung tanda tangan digital yang lengkap (' . $st['label'] . ').';
    return null;
}

// ---------------------------------------------------------------- hak aksi

/**
 * Aksi yang boleh dilakukan pengguna pada state ini.
 * ['submit' => bool, 'sign' => tahap|null, 'reject' => bool, 'withdraw' => bool, 'why' => alasan bila tidak bisa menandatangani]
 */
function approval_can(array $st, string $entity, array $u, ?array $doc = null): array
{
    $out = ['submit' => false, 'sign' => null, 'reject' => false, 'withdraw' => false, 'why' => null];
    if (empty($st['enabled'])) return $out;
    $role = (string)($u['role'] ?? ''); $uid = (int)($u['id'] ?? 0);
    $allowSame = (string)env('APPROVAL_ALLOW_SAME_SIGNER', '0') === '1';
    $signers = array_map(fn($r) => (int)$r['user_id'], $st['sigs']);
    $senior = in_array($role, ['hse_manager', 'admin'], true);

    switch ($st['status']) {
        case 'draft':
        case 'rejected':
            $w = null;
            if ($entity === 'permit' && $role === 'foreman') {   // foreman: PTW sendiri + JSA lengkap yang disusunnya sendiri
                $w = ptw_foreman_submit_problem($doc, $u);
            } elseif (in_array($role, approval_step(1)['roles'], true)) {
                if ($entity === 'permit') $w = ptw_signer_problem(1, $doc ?? [], $u)   // pengaju PTW = pemohon sendiri
                    ?? (ptw_jsa_all_roles() ? ptw_jsa_problem($doc ?? []) : null);
            } else $w = 'Peran Anda hanya dapat melihat dokumen ini.';
            if ($entity === 'moc' && !$w) $w = (($doc['status'] ?? '') === 'Dibatalkan') ? 'MOC berstatus Dibatalkan tidak dapat diajukan.' : moc_submit_problem($doc ?? []);   // syarat kelengkapan penilaian risiko
            if ($w) $out['why'] = $w; else $out['submit'] = true;
            break;
        case 'pending':
            $next = $st['n'] + 1; $step = approval_step($next);
            // PTW tahap 4 (Penyetuju) ditentukan oleh jabatan karyawan, bukan hak akses; tahap 1-3 butuh hak akses DAN departemen yang sesuai
            $roleOk = in_array($role, $step['roles'], true) || ($entity === 'permit' && $next === 4)
                || ($entity === 'permit' && $next === 3 && ptw_hse_delegated($u));   // HSE Officer yang diberi delegasi oleh admin / HSE Manager
            if ($roleOk) {
                if (!$allowSame && in_array($uid, $signers, true))
                    $out['why'] = 'Anda sudah menandatangani tahap sebelumnya pada dokumen ini. Tahap ' . $step['label'] . ' harus ditandatangani pengguna lain (pemisahan tugas).';
                elseif ($entity === 'permit' && ($w = ptw_signer_problem($next, $doc ?? [], $u))) $out['why'] = $w;
                else { $out['sign'] = $next; $out['reject'] = true; }
            } else {
                $out['why'] = 'Menunggu tahap ' . $step['label'] . ' (hak akses: ' . implode(' / ', $step['roles']) . ($entity === 'permit' && $next === 3 ? ', atau HSE Officer yang diberi delegasi' : '') . ').';
            }
            $first = $st['sigs'][1] ?? null;
            if ($senior || ($first && (int)$first['user_id'] === $uid)) $out['withdraw'] = true;
            break;
        case 'approved':
        case 'legacy':
            if ($senior) $out['withdraw'] = true;
            break;
    }
    if ($out['withdraw'] && $entity === 'permit' && $doc && ($doc['status'] ?? '') === 'Selesai') $out['withdraw'] = false;   // pekerjaan sudah selesai
    if ($out['withdraw'] && $entity === 'moc' && $doc && in_array($doc['status'] ?? '', moc_live_statuses(), true)) $out['withdraw'] = false;   // perubahan sudah berjalan / ditutup
    return $out;
}

/** Konfirmasi ulang identitas penanda tangan: password, dan kode 2FA bila akun memakainya. [ok, pesan galat] */
function approval_reauth(int $uid, string $password, string $code): array
{
    if (!sso_user_has_local_pw($uid)) return [false, 'Akun Anda masuk lewat SSO dan belum punya password aplikasi. Buat dulu di menu Ganti Password (hanya dipakai untuk konfirmasi tanda tangan digital), lalu ulangi.'];
    $s = db()->prepare("SELECT password, totp_enabled, totp_secret, totp_last_step FROM users WHERE id = ? AND is_active = 'Aktif'");
    $s->execute([$uid]);
    $u = $s->fetch();
    if (!$u || $password === '' || !password_verify($password, (string)$u['password'])) return [false, 'Password salah. Tanda tangan tidak dibuat.'];
    if ((int)$u['totp_enabled'] === 1) {
        $secret = sec_decrypt($u['totp_secret']); $used = null;
        if (!$secret || !totp_verify($secret, $code, $u['totp_last_step'] !== null ? (int)$u['totp_last_step'] : null, $used))
            return [false, 'Kode 2FA tidak valid atau sudah dipakai. Tunggu kode berikutnya dari aplikasi autentikator lalu coba lagi.'];
        db()->prepare('UPDATE users SET totp_last_step = ? WHERE id = ?')->execute([$used, $uid]);
    }
    return [true, ''];
}

// ---------------------------------------------------------------- aksi

/**
 * Jalankan satu aksi: submit (tahap 1), sign (tahap 2-4), reject, withdraw.
 * $in = ['password' => , 'totp' => , 'note' => ]. Mengembalikan [berhasil, pesan].
 */
function approval_act(string $entity, int $id, string $do, array $in): array
{
    $def = approval_entities()[$entity] ?? null;
    if (!$def) return [false, 'Jenis dokumen tidak dikenal.'];
    if ($why = approval_reason()) return [false, 'Alur persetujuan digital belum aktif: ' . $why];
    $u = user();
    if (!$u) return [false, 'Sesi Anda berakhir. Masuk kembali.'];
    if (!in_array($do, ['submit', 'sign', 'reject', 'withdraw'], true)) return [false, 'Aksi tidak dikenal.'];
    $doc = approval_doc($entity, $id);
    if (!$doc) return [false, 'Dokumen tidak ditemukan atau sudah dihapus.'];

    $note = trim(mb_substr((string)($in['note'] ?? ''), 0, 500));
    if (in_array($do, ['reject', 'withdraw'], true) && mb_strlen($note) < 5)
        return [false, ($do === 'reject' ? 'Alasan penolakan' : 'Alasan penarikan') . ' wajib diisi (minimal 5 karakter).'];

    // cek hak lebih dulu agar kegagalan hak tidak dihitung sebagai percobaan password
    $pre = approval_can(approval_compute($entity, approval_rows($entity, $id), $doc, false), $entity, $u, $doc);
    $okPre = ($do === 'submit' && $pre['submit']) || ($do === 'sign' && $pre['sign']) || ($do === 'reject' && $pre['reject']) || ($do === 'withdraw' && $pre['withdraw']);
    if (!$okPre) return [false, $pre['why'] ?: 'Aksi ini tidak tersedia untuk Anda pada tahap dokumen saat ini.'];

    $ident = 'u' . (int)$u['id'];
    if (($wait = sec_lock_remaining('sign', $ident)) > 0) return [false, sec_wait_text($wait)];
    [$ok, $err] = approval_reauth((int)$u['id'], (string)($in['password'] ?? ''), (string)($in['totp'] ?? ''));
    if (!$ok) {
        sec_fail('sign', $ident);
        audit_log('security', approval_entities()[$entity]['table'], $id, (string)$doc['code'], 'Tanda tangan digital gagal: konfirmasi identitas ditolak');
        return [false, $err];
    }
    sec_clear('sign', $ident);

    $pdo = db(); $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    try {
        $pdo->beginTransaction();
        $s = $pdo->prepare('SELECT * FROM approval_signatures WHERE entity = ? AND record_id = ? ORDER BY id' . $lock);
        $s->execute([$entity, $id]);
        $rows = $s->fetchAll();
        $doc = approval_doc($entity, $id);   // baca ulang di dalam transaksi
        if (!$doc) { $pdo->rollBack(); return [false, 'Dokumen tidak ditemukan atau sudah dihapus.']; }
        $st = approval_compute($entity, $rows, $doc, true);
        if ($st['chain_break'] !== null) { $pdo->rollBack(); return [false, 'Rantai tanda tangan dokumen ini tidak utuh. Hubungi administrator.']; }
        $can = approval_can($st, $entity, $u, $doc);
        $hash = approval_content_hash($entity, $doc);

        if ($do === 'submit' && $can['submit']) { $cycle = $st['next_cycle']; $step = 1; $action = 'sign'; }
        elseif ($do === 'sign' && $can['sign']) {
            $cycle = $st['cycle']; $step = $can['sign']; $action = 'sign';
            $prevSig = $st['sigs'][$step - 1] ?? null;
            if ($prevSig && !hash_equals((string)$prevSig['content_hash'], $hash)) {
                $pdo->rollBack();
                return [false, 'Isi dokumen berubah sejak tanda tangan sebelumnya. Tolak atau tarik persetujuan, lalu ajukan ulang.'];
            }
        }
        elseif ($do === 'reject' && $can['reject']) { $cycle = $st['cycle']; $step = $st['n'] + 1; $action = 'reject'; }
        elseif ($do === 'withdraw' && $can['withdraw']) { $cycle = max(1, $st['cycle']); $step = 0; $action = 'withdraw'; }
        else { $pdo->rollBack(); return [false, $can['why'] ?: 'Aksi ini tidak tersedia untuk Anda pada tahap dokumen saat ini.']; }

        $capacity = (string)$u['role']; $viaDelegation = false;
        if ($entity === 'permit' && $step === 3 && $action !== 'withdraw' && !in_array($capacity, PTW_HSE_SENIOR_ROLES, true)) { $capacity = 'hse_officer (delegasi)'; $viaDelegation = true; }   // tercatat jujur: bertindak atas delegasi
        $row = [
            'entity' => $entity, 'record_id' => $id, 'cycle' => $cycle, 'step' => $step, 'action' => $action,
            'user_id' => (int)$u['id'], 'user_name' => mb_substr((string)$u['name'], 0, 150), 'user_role' => $capacity,
            'signed_at' => date('Y-m-d H:i:s'), 'note' => $note !== '' ? $note : null, 'doc_code' => (string)$doc['code'],
            'content_hash' => $hash, 'prev_hash' => $rows ? (string)end($rows)['row_hash'] : null,
        ];
        $row['row_hash'] = approval_row_hash($row);
        $row['verify_code'] = approval_code($row['row_hash']);
        $row['ip'] = sec_ip();
        $cols = array_keys($row);
        $pdo->prepare('INSERT INTO approval_signatures (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($row));

        $final = $action === 'sign' && $step === APPROVAL_TOTAL;
        $statusChange = approval_sync_status($entity, $id, $doc, $action, $final);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ((string)$e->getCode() === '23000') return [false, 'Tahap ini baru saja diproses pengguna lain. Muat ulang halaman untuk melihat status terbaru.'];
        error_log('QHSES approval_act: ' . $e->getMessage());
        return [false, 'Gagal menyimpan tanda tangan' . (APP_DEBUG ? ': ' . $e->getMessage() : '.')];
    }

    // ---- jejak audit (di luar transaksi: kegagalan mencatat tidak membatalkan tanda tangan)
    $tbl = $def['table']; $sl = approval_step(max(1, $step))['label'];
    $chg = ['signature' => ['label' => 'Tanda tangan digital', 'new' => ($step ? 'Tahap ' . $step . ' ' . $sl : 'Penarikan') . ' · kode ' . $row['verify_code']]];
    if ($note !== '') $chg['note'] = ['label' => 'Catatan', 'new' => $note];
    if ($viaDelegation && ($gi = ptw_hse_grant_info((int)(user_employee($u)['id'] ?? 0)))) $chg['basis'] = ['label' => 'Dasar hak', 'new' => 'Delegasi tahap HSE dari ' . $gi[0] . ($gi[1] !== '' ? ' (' . $gi[1] . ')' : '')];
    if ($statusChange) $chg['status'] = ['label' => 'Status', 'old' => $statusChange[0], 'new' => $statusChange[1]];
    if ($action === 'reject') { audit_log('reject', $tbl, $id, (string)$doc['code'], 'Ditolak pada tahap ' . $sl, $chg); $msg = 'Dokumen ditolak pada tahap ' . $sl . '. Pengaju dapat merevisi lalu mengajukan ulang.'; }
    elseif ($action === 'withdraw') { audit_log('withdraw', $tbl, $id, (string)$doc['code'], 'Persetujuan ditarik: ' . mb_strimwidth($note, 0, 120, '…'), $chg); $msg = 'Persetujuan ditarik. Dokumen dapat diubah lalu diajukan ulang.'; }
    elseif ($final) { audit_log('approve', $tbl, $id, (string)$doc['code'], 'Disetujui lengkap (4/4 tanda tangan digital)', $chg); $msg = 'Tanda tangan tersimpan. Dokumen DISETUJUI LENGKAP (4/4).'; }
    else { audit_log('sign', $tbl, $id, (string)$doc['code'], 'Tanda tangan digital tahap ' . $step . ' (' . $sl . ')', $chg);
           $msg = $step === 1 ? 'Dokumen diajukan dan ditandatangani sebagai Pengaju. Menunggu tahap Supervisor.' : 'Tanda tangan tahap ' . $sl . ' tersimpan. Menunggu tahap ' . approval_step($step + 1)['label'] . '.'; }
    return [true, $msg . ($action !== 'withdraw' ? ' Kode verifikasi: ' . $row['verify_code'] : '')];
}

/** Sinkronkan kolom status dokumen dengan hasil alur (saat ini hanya PTW). Mengembalikan [lama, baru] bila berubah. */
function approval_sync_status(string $entity, int $id, array $doc, string $action, bool $final): ?array
{
    if ($entity === 'moc') {   // MOC: Draft / Penilaian Risiko -> Menunggu Persetujuan -> Disetujui; ditolak -> Ditolak; ditarik -> Penilaian Risiko
        $old = (string)($doc['status'] ?? ''); $new = $old;
        if ($action === 'reject') $new = 'Ditolak';
        elseif ($action === 'withdraw') $new = in_array($old, moc_live_statuses(), true) ? $old : 'Penilaian Risiko';
        elseif ($final) $new = in_array($old, moc_live_statuses(), true) ? $old : 'Disetujui';
        elseif ($action === 'sign' && in_array($old, ['Draft', 'Penilaian Risiko', 'Ditolak', ''], true)) $new = 'Menunggu Persetujuan';
        if ($new === $old) return null;
        db()->prepare('UPDATE moc_requests SET status = ? WHERE id = ?')->execute([$new, $id]);
        return [$old, $new];
    }
    if ($entity !== 'permit') return null;
    $old = (string)($doc['status'] ?? ''); $new = $old;
    if ($action === 'reject') $new = 'Ditolak';
    elseif ($action === 'withdraw') $new = 'Diajukan';
    elseif ($final) $new = 'Disetujui';
    elseif ($action === 'sign' && $old === 'Ditolak') $new = 'Diajukan';     // diajukan ulang
    if ($new === $old) return null;
    db()->prepare('UPDATE permits SET status = ? WHERE id = ?')->execute([$new, $id]);
    return [$old, $new];
}

// ---------------------------------------------------------------- penjagaan form (module.php)

/**
 * Dipanggil sebelum simpan. Mengembalikan pesan galat atau null.
 * - Isi yang sudah dikunci tidak bisa diubah saat dokumen sedang diproses / sudah disetujui.
 * - Status PTW Disetujui / Ditolak hanya bisa ditetapkan oleh alur persetujuan.
 */
function approval_edit_block(string $table, int $id, ?array $before, array $after): ?string
{
    $entity = approval_entity_for_table($table);
    if (!$entity || !approval_enabled()) return null;

    if ($entity === 'permit') {
        $old = $before['status'] ?? null; $new = $after['status'] ?? null;
        if ($new !== $old) {
            if (in_array($new, ['Disetujui', 'Ditolak'], true))
                return 'Status ' . $new . ' ditetapkan otomatis oleh alur persetujuan digital. Buka detail izin (ikon dokumen) untuk menandatangani atau menolak.';
            if ($new === 'Selesai' && $old !== 'Disetujui')
                return 'Izin hanya dapat ditandai Selesai setelah berstatus Disetujui.';
            if (($new === 'Diajukan' || $new === null || $new === '') && in_array($old, ['Disetujui', 'Ditolak'], true))
                return 'Untuk mengembalikan status izin, gunakan Tarik persetujuan atau Ajukan ulang di halaman detail izin.';
            if ($before === null && $new !== null && $new !== '' && $new !== 'Diajukan')
                return 'Izin baru harus berstatus Diajukan; persetujuan dilakukan lewat alur tanda tangan digital.';
        }
    }
    if ($entity === 'moc') {
        $old = (string)($before['status'] ?? ''); $new = (string)($after['status'] ?? '');
        if ($new !== $old) {
            if (in_array($new, moc_workflow_statuses(), true))
                return 'Status ' . $new . ' ditetapkan otomatis oleh alur persetujuan digital. Buka halaman detail MOC (ikon dokumen) untuk mengajukan, menandatangani, atau menolak.';
            if (in_array($old, moc_workflow_statuses(), true) && in_array($new, ['Draft', 'Penilaian Risiko'], true))
                return 'Untuk mengembalikan MOC ke penilaian risiko, gunakan Tarik persetujuan atau Ajukan ulang di halaman detail MOC.';
        }
    }
    if (!$id || !$before) return null;

    $st = approval_state_for($entity, $id, $before, false);
    if (!in_array($st['status'], ['pending', 'approved'], true)) return null;
    $labels = [];
    $mod = cfg()['modules'][approval_entities()[$entity]['module']]['fields'];
    $lab = []; foreach ($mod as $f) $lab[$f['name']] = $f['label'];
    foreach (approval_entities()[$entity]['signed'] as $f) {
        if (!array_key_exists($f, $after)) continue;
        if (trim((string)($before[$f] ?? '')) !== trim((string)($after[$f] ?? ''))) $labels[] = $lab[$f] ?? $f;
    }
    if ($entity === 'permit' && array_key_exists('jsa_id', $after) && (string)($before['jsa_id'] ?? '') !== (string)($after['jsa_id'] ?? '')) $labels[] = 'JSA';
    if (!$labels) return null;
    return 'Dokumen ' . ($st['status'] === 'approved' ? 'sudah disetujui' : 'sedang dalam proses persetujuan') . ', sehingga isinya terkunci ('
        . implode(', ', $labels) . '). Buka halaman detail, pilih Tarik persetujuan (dengan alasan), ubah isinya, lalu ajukan ulang.';
}

// ---------------------------------------------------------------- kotak masuk

/** Dokumen yang menunggu tanda tangan pengguna ini */
function approval_inbox(?array $u = null): array
{
    static $cache = [];
    $u = $u ?? user();
    if (!$u || !approval_enabled()) return [];
    $k = (int)$u['id'] . '|' . $u['role'];
    if (isset($cache[$k])) return $cache[$k];
    $out = [];
    try {
        $q = db()->query("SELECT a.* FROM approval_signatures a
            JOIN (SELECT entity, record_id, MAX(id) AS mid FROM approval_signatures GROUP BY entity, record_id) m ON m.mid = a.id
            WHERE a.action = 'sign' AND a.step < " . APPROVAL_TOTAL . ' ORDER BY a.id');
        foreach ($q->fetchAll() as $last) {
            $entity = (string)$last['entity']; $def = approval_entities()[$entity] ?? null;
            if (!$def) continue;
            $doc = approval_doc($entity, (int)$last['record_id']);
            if (!$doc) continue;
            $st = approval_compute($entity, approval_rows($entity, (int)$last['record_id']), $doc, false);
            if ($st['status'] !== 'pending') continue;
            $can = approval_can($st, $entity, $u, $doc);
            if (!$can['sign']) continue;
            $out[] = ['entity' => $entity, 'entity_label' => $def['label'], 'id' => (int)$doc['id'], 'code' => (string)$doc['code'],
                      'step' => $can['sign'], 'step_label' => approval_step($can['sign'])['label'], 'since' => (string)$last['signed_at'],
                      'by' => (string)$last['user_name'], 'href' => approval_view_url($entity, (int)$doc['id'])];
        }
    } catch (Throwable $e) { error_log('QHSES approval_inbox: ' . $e->getMessage()); }
    return $cache[$k] = $out;
}

// ---------------------------------------------------------------- verifikasi kode (publik)

/** Periksa kode verifikasi. Mengembalikan ['result' => notfound|invalid|valid, 'row' => , 'doc' => , 'state' => , 'changed' => bool] */
function approval_verify(string $input): array
{
    $code = approval_code_normalize($input);
    if ($code === null) return ['result' => 'notfound'];
    $s = db()->prepare('SELECT * FROM approval_signatures WHERE verify_code = ?');
    $s->execute([$code]);
    $row = $s->fetch();
    if (!$row) return ['result' => 'notfound'];
    $rows = approval_rows((string)$row['entity'], (int)$row['record_id']);
    $doc = approval_doc((string)$row['entity'], (int)$row['record_id']);
    $ownOk = hash_equals(approval_row_hash($row), (string)$row['row_hash']) && hash_equals(approval_code((string)$row['row_hash']), (string)$row['verify_code']);
    $chainOk = approval_chain_break($rows) === null;
    $changed = $doc ? !hash_equals((string)$row['content_hash'], approval_content_hash((string)$row['entity'], $doc)) : null;
    return [
        'result' => ($ownOk && $chainOk) ? 'valid' : 'invalid', 'row' => $row, 'doc' => $doc, 'changed' => $changed,
        'state' => $doc ? approval_compute((string)$row['entity'], $rows, $doc, false) : null,
    ];
}

// ---------------------------------------------------------------- tampilan umum

function approval_fmt_dt(string $dt): array
{
    $t = strtotime($dt);
    return [fdate(date('Y-m-d', $t)), date('H.i.s', $t) . ' WIB'];
}
function approval_verify_url(): string { return ptw_base_url() . '/verify_sign.php'; }

/** Stempel sudah tanda tangan (huruf latin saja, sesuai font PDF bawaan) */
function approval_pdf_boxes(SimplePdf $p, float $top, array $st, array $blank = []): float
{
    $TEAL = '#0f766e'; $INK = '#10302c'; $MUT = '#6b7f7b'; $LINE = '#e3eae8';
    $GREEN = '#15803d'; $RED = '#b91c1c'; $AMB = '#b7791f';
    $gap = 8.0; $bw = (515 - 3 * $gap) / 4; $bh = 120.0;
    $digital = !empty($st['enabled']) && $st['status'] !== 'legacy' && $st['status'] !== 'off';

    for ($s = 1; $s <= APPROVAL_TOTAL; $s++) {
        $x = 40 + ($s - 1) * ($bw + $gap); $step = approval_step($s);
        $sig = $st['sigs'][$s] ?? null;
        $rej = ($st['reject'] && (int)$st['reject']['step'] === $s) ? $st['reject'] : null;
        $isNext = $st['status'] === 'pending' && $st['n'] + 1 === $s;
        $border = $sig ? '#9fd0c8' : ($rej ? '#f0b4ae' : $LINE);
        $p->rect($x, $top, $bw, $bh, $sig ? '#f6fbfa' : ($rej ? '#fdf6f5' : null), $border, $sig || $rej ? .9 : .6);
        $p->text($x + 8, $top + 11, $s . ' . ' . mb_strtoupper($step['label']), 6.8, true, $TEAL, .8);

        if ($sig || $rej) {
            $r = $sig ?: $rej; $col = $sig ? $GREEN : $RED; $tw = $bw - 16;
            $cy = $top + 29;
            if ($sig) {   // tanda centang digambar dengan garis (font bawaan tidak punya simbol centang)
                $p->line($x + 8, $cy - 3.2, $x + 10.6, $cy - 0.6, $col, 1.2); $p->line($x + 10.6, $cy - 0.6, $x + 15.2, $cy - 6, $col, 1.2);
                $p->text($x + 19, $cy, 'TTD DIGITAL', 6.6, true, $col, .9);
            } else {
                $p->line($x + 9, $cy - 6, $x + 14, $cy - 1, $col, 1.2); $p->line($x + 14, $cy - 6, $x + 9, $cy - 1, $col, 1.2);
                $p->text($x + 19, $cy, 'DITOLAK', 6.6, true, $col, .9);
            }
            $cy += 14;
            foreach (array_slice($p->wrap((string)$r['user_name'], $tw, 9, true), 0, 2) as $l) { $p->text($x + 8, $cy, $l, 9, true, $INK); $cy += 11; }
            $p->text($x + 8, $cy, $step['desc'], 6.6, false, $MUT); $cy += 7;
            $p->line($x + 8, $cy, $x + $bw - 8, $cy, '#cfe3df', .5); $cy += 10;
            [$d, $t] = approval_fmt_dt((string)$r['signed_at']);
            $p->text($x + 8, $cy, $d, 7.5, false, $INK); $cy += 9.5;
            $p->text($x + 8, $cy, $t, 7.5, false, $INK); $cy += 12;
            if ($rej) {
                foreach (array_slice($p->wrap('Alasan: ' . (string)$r['note'], $tw, 6.6), 0, 2) as $l) { $p->text($x + 8, $cy, $l, 6.6, false, $MUT); $cy += 8; }
                $cy += 2;
            }
            $p->text($x + 8, $cy, 'KODE VERIFIKASI', 5.4, true, $MUT, .6); $cy += 9.5;
            $p->text($x + 8, $cy, (string)$r['verify_code'], 8, true, $TEAL, .3);
        } elseif ($digital) {
            $afterRej = $st['status'] === 'rejected';
            $msg = $afterRej ? 'Tidak dilanjutkan' : ($isNext ? 'Menunggu tanda tangan' : ($st['status'] === 'pending' || $st['status'] === 'approved' ? 'Menunggu tahap sebelumnya' : 'Belum ditandatangani'));
            $p->text($x + $bw / 2, $top + $bh / 2 + 2, $msg, 7.4, $isNext, $isNext ? $AMB : '#97a8a5', 0, 'c');
            $p->text($x + $bw / 2, $top + $bh / 2 + 13, $step['desc'], 6.4, false, '#b0bdba', 0, 'c');
        } else {   // belum ada alur digital / dokumen lama: kotak manual
            $name = (string)($blank[$s] ?? '');
            $p->text($x + 8, $top + 26, 'Tanggal : ...... / ...... / ......', 7, false, $MUT);
            $p->line($x + 8, $top + $bh - 30, $x + $bw - 8, $top + $bh - 30, '#8da09c', .7);
            $p->text($x + 8, $top + $bh - 18, $name !== '' ? mb_strimwidth($name, 0, 24, '.') : '(......................)', 8.5, true, $INK);
            $p->text($x + 8, $top + $bh - 8, $step['desc'], 6.6, false, $MUT);
        }
    }

    $y = $top + $bh + 13;
    $toneCol = ['green' => $GREEN, 'amber' => $AMB, 'red' => $RED, 'gray' => $MUT][$st['tone'] ?? 'gray'] ?? $MUT;
    if (!empty($st['enabled']) && $st['status'] !== 'off') {
        $p->text(40, $y, 'STATUS PERSETUJUAN : ' . mb_strtoupper($st['label']), 7.6, true, $toneCol, .3); $y += 11;
    }
    if ($digital) {
        $expl = 'Tanda tangan digital berupa stempel nama, waktu (WIB), dan kode verifikasi; tidak memakai gambar tanda tangan. '
              . 'Keaslian kode dapat diperiksa tanpa login di ' . approval_verify_url() . '.';
        foreach ($p->wrap($expl, 515, 6.8) as $l) { $p->text(40, $y, $l, 6.8, false, $MUT); $y += 9; }
        if (!empty($st['last_end']) && $st['status'] === 'draft' && $st['last_end']['action'] === 'withdraw') {
            [$d, $t] = approval_fmt_dt((string)$st['last_end']['signed_at']);
            foreach ($p->wrap('Persetujuan sebelumnya ditarik oleh ' . $st['last_end']['user_name'] . ' pada ' . $d . ' ' . $t . ': ' . (string)$st['last_end']['note'], 515, 6.8) as $l) { $p->text(40, $y, $l, 6.8, false, $AMB); $y += 9; }
        }
        if ($st['changed']) foreach ($p->wrap('PERHATIAN: isi dokumen telah berubah sejak ditandatangani. Tanda tangan di atas tidak mencerminkan isi dokumen saat ini.', 515, 7.2, true) as $l) { $p->text(40, $y, $l, 7.2, true, $RED); $y += 9.5; }
        if ($st['chain_break'] !== null) foreach ($p->wrap('PERINGATAN: rantai tanda tangan digital tidak utuh (data persetujuan diubah di luar aplikasi). Dokumen ini tidak dapat dianggap sah.', 515, 7.2, true) as $l) { $p->text(40, $y, $l, 7.2, true, $RED); $y += 9.5; }
    } elseif (($st['status'] ?? '') === 'legacy') {
        foreach ($p->wrap('Izin ini disetujui secara manual sebelum alur tanda tangan digital diaktifkan. Pengesahan memakai tanda tangan basah pada kotak di atas.', 515, 6.8) as $l) { $p->text(40, $y, $l, 6.8, false, $MUT); $y += 9; }
    }
    return $y - $top;
}
