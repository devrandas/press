<?php
/**
 * Hazard Observation (temuan bahaya) dengan metode 5W: What, Who, Where, When, Why.
 *
 * Alur:
 *   1. Temuan dibuat oleh (a) Pekerja Kontraktor berjabatan Safety lewat portal (hazard_kontraktor.php), atau
 *      (b) HSE Officer / HSE Manager / Admin lewat menu internal (hazard.php). Temuan HSE wajib menunjuk kontraktor yang bertanggung jawab.
 *   2. Wajib foto BEFORE yang diambil langsung dari kamera HP (input capture="environment"; foto dibersihkan EXIF-nya dan disimpan sebagai JPEG).
 *   3. Status awal OPEN. Temuan hanya dapat di-CLOSE oleh Pekerja Kontraktor berjabatan Safety dari kontraktor yang sama,
 *      dengan foto AFTER (kamera HP) dan catatan tindakan perbaikan. HSE tidak dapat menutup temuan atas nama kontraktor.
 *   4. Login Safety kontraktor memakai portal yang sama dengan PTW Kontraktor (tautan pribadi + PIN dari HSE, lihat ptw2.php),
 *      sehingga satu PIN berlaku untuk Hazard Observation dan PTW.
 *
 * Tabel (dibuat otomatis, atau jalankan migrate_hazard.sql): hazard_obs.
 * Foto: uploads/hazard/<32 hex>.jpg (folder dilindungi .htaccess; foto hanya lewat hazard_foto.php dan portal).
 */

const HAZARD_STATUSES = ['Open', 'Close'];

// ---------------------------------------------------------------- skema

function hazard_ddl(): string
{
    return "CREATE TABLE IF NOT EXISTS `hazard_obs` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(30) NOT NULL,
  `contractor_id` INT NOT NULL,
  `site_id` INT NULL,
  `source` VARCHAR(12) NOT NULL DEFAULT 'kontraktor',
  `creator_user_id` INT NULL,
  `creator_worker_id` INT NULL,
  `creator_name` VARCHAR(190) NOT NULL,
  `creator_position` VARCHAR(190) NULL,
  `w_what` TEXT NOT NULL,
  `w_who` VARCHAR(255) NOT NULL,
  `w_where` VARCHAR(255) NOT NULL,
  `w_when` DATETIME NOT NULL,
  `w_why` TEXT NOT NULL,
  `before_file` CHAR(36) NOT NULL,
  `after_file` CHAR(36) NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'Open',
  `close_notes` TEXT NULL,
  `closed_by_worker_id` INT NULL,
  `closed_by_name` VARCHAR(190) NULL,
  `closed_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_hazard_code` (`code`),
  KEY `k_hazard_status` (`status`),
  KEY `k_hazard_contractor` (`contractor_id`, `status`),
  CONSTRAINT fk_hazard_contractor FOREIGN KEY (`contractor_id`) REFERENCES `contractors`(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
}

/** Tabel siap? Dibuat otomatis bila belum ada. Kegagalan tidak memblokir aplikasi. */
function hazard_ready(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        if (!kont_ready()) return $ok = false;   // tabel contractors dan contractor_workers wajib ada
        if (empty($_SESSION['_hazard_schema1'])) {
            db()->exec(hazard_ddl());
            $_SESSION['_hazard_schema1'] = 1;
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('QHSES hazard schema: ' . $e->getMessage());
        return $ok = false;
    }
}

function hazard_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function hazard_dt(?string $dt): string { return $dt ? date('d/m/Y H:i', strtotime($dt)) . ' WIB' : '—'; }

// ---------------------------------------------------------------- peran

/** HSE Officer (karyawan HSE & Kualitas berjabatan HSE Officer) serta HSE Manager dan Admin boleh membuat temuan dari menu internal */
function hazard_can_create_internal(?array $u = null): bool
{
    $u = $u ?? user();
    if (!$u) return false;
    if (in_array((string)($u['role'] ?? ''), ['admin', 'hse_manager'], true)) return true;
    $e = user_employee($u);
    return $e !== null && ptw_hse_eligible($e);
}

/** Pekerja Kontraktor yang boleh membuat dan menutup temuan: berjabatan Safety, aktif, tidak diblokir */
function hazard_worker_problem(array $w): ?string
{
    if ($why = ptw2_worker_block($w)) return $why;
    if (!ptw2_worker_roles($w)['safety']) return 'Hanya Pekerja Kontraktor berjabatan Safety yang dapat memakai Hazard Observation.';
    return null;
}

// ---------------------------------------------------------------- baca

function hazard_get(int $id): ?array
{
    $r = hazard_q('SELECT h.*, c.name AS contractor_name, s.name AS site_name FROM hazard_obs h
        LEFT JOIN contractors c ON c.id = h.contractor_id LEFT JOIN hse_sites s ON s.id = h.site_id WHERE h.id = ?', [$id]);
    return $r[0] ?? null;
}

function hazard_badge(string $st): string
{
    return $st === 'Close' ? '<span class="badge b-green">Close</span>' : '<span class="badge b-red">Open</span>';
}

function hazard_contractors(): array
{
    try { return hazard_q("SELECT id, name FROM contractors WHERE deleted_at IS NULL AND COALESCE(status,'') = 'Aktif' ORDER BY name"); }
    catch (Throwable $e) { return []; }
}

// ---------------------------------------------------------------- validasi 5W dan foto

/** [data bersih, pesan kesalahan] */
function hazard_clean_5w(array $in): array
{
    $what = trim((string)($in['w_what'] ?? '')); $who = trim((string)($in['w_who'] ?? ''));
    $where = trim((string)($in['w_where'] ?? '')); $when = trim((string)($in['w_when'] ?? '')); $why = trim((string)($in['w_why'] ?? ''));
    if (mb_strlen($what) < 5) return [null, 'WHAT: jelaskan bahaya atau temuan yang diamati (minimal 5 karakter).'];
    if (mb_strlen($who) < 2) return [null, 'WHO: isi siapa yang terlibat atau terpapar (orang, regu, atau perusahaan).'];
    if (mb_strlen($where) < 2) return [null, 'WHERE: isi lokasi temuan (mis. kapal, dock, blok, ruang).'];
    if (mb_strlen($why) < 5) return [null, 'WHY: jelaskan mengapa ini berbahaya atau apa penyebabnya (minimal 5 karakter).'];
    $ts = strtotime(str_replace('T', ' ', $when));
    if ($when === '' || !$ts) return [null, 'WHEN: isi tanggal dan jam temuan.'];
    if ($ts > time() + 300) return [null, 'WHEN: waktu temuan tidak boleh di masa depan.'];
    return [[
        'w_what' => mb_substr($what, 0, 2000), 'w_who' => mb_substr($who, 0, 255), 'w_where' => mb_substr($where, 0, 255),
        'w_when' => date('Y-m-d H:i:00', $ts), 'w_why' => mb_substr($why, 0, 2000),
    ], null];
}

function hazard_photo_path(string $fn): ?string { return preg_match('/^[a-f0-9]{32}\.jpg$/', $fn) ? dirname(__DIR__) . '/uploads/hazard/' . $fn : null; }

/** Proses satu unggahan foto (dari kamera HP) menjadi JPEG di uploads/hazard. $f = ['name','tmp','error']. [nama file, pesan kesalahan] */
function hazard_store_photo(array $f, string $label): array
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, 'Foto ' . $label . ' wajib: ambil langsung dengan kamera HP.'];
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, 'Foto ' . $label . ': ' . capa_upload_error($f['error'])];
    if (!is_uploaded_file((string)$f['tmp'])) return [null, 'Foto ' . $label . ': bukan file unggahan yang sah.'];
    [$data, $err] = capa_process_image((string)$f['tmp']);
    if ($err) return [null, 'Foto ' . $label . ': ' . $err];
    $dir = dirname(__DIR__) . '/uploads/hazard';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return [null, 'Folder uploads/hazard tidak dapat dibuat. Periksa izin tulis folder uploads.'];
    $fn = bin2hex(random_bytes(16)) . '.jpg';
    if (@file_put_contents($dir . '/' . $fn, $data) === false) return [null, 'Foto ' . $label . ': gagal menyimpan.'];
    return [$fn, null];
}
function hazard_drop_photo(?string $fn): void { $p = $fn ? hazard_photo_path($fn) : null; if ($p && is_file($p)) @unlink($p); }

/** Ambil satu entri $_FILES (bukan array) sebagai ['name','tmp','error'] */
function hazard_file(string $key): array
{
    $f = $_FILES[$key] ?? null;
    if (!$f || is_array($f['name'] ?? null)) return ['name' => '', 'tmp' => '', 'error' => UPLOAD_ERR_NO_FILE];
    return ['name' => (string)$f['name'], 'tmp' => (string)$f['tmp_name'], 'error' => (int)$f['error']];
}

// ---------------------------------------------------------------- buat temuan

function hazard_next_code(): string
{
    $pre = 'HO-' . date('Y') . '-';
    $s = db()->prepare('SELECT COALESCE(MAX(CAST(SUBSTRING(code, ?) AS UNSIGNED)), 0) FROM hazard_obs WHERE code LIKE ?');
    $s->execute([strlen($pre) + 1, $pre . '%']);
    return $pre . str_pad((string)((int)$s->fetchColumn() + 1), 4, '0', STR_PAD_LEFT);
}

/** Simpan baris temuan (kode dicoba ulang bila bentrok). [id, kode] atau [0, pesan] */
function hazard_insert(array $row): array
{
    $cols = array_keys($row); $sql = 'INSERT INTO hazard_obs (code, ' . implode(', ', $cols) . ') VALUES (?' . str_repeat(',?', count($cols)) . ')';
    for ($i = 0; $i < 4; $i++) {
        $code = hazard_next_code();
        try {
            db()->prepare($sql)->execute(array_merge([$code], array_values($row)));
            return [(int)db()->lastInsertId(), $code];
        } catch (PDOException $e) {
            if (stripos($e->getMessage(), 'Duplicate') === false) throw $e;
        }
    }
    return [0, 'Gagal membuat nomor temuan. Coba lagi.'];
}

/** Temuan oleh HSE Officer (login internal). [ok, pesan, id] */
function hazard_create_internal(array $u, array $in, array $photo): array
{
    if (!hazard_ready()) return [false, 'Tabel Hazard Observation belum ada.', 0];
    if (!hazard_can_create_internal($u)) return [false, 'Hanya HSE Officer, HSE Manager, atau Admin yang dapat membuat temuan dari menu ini.', 0];
    $cid = (int)($in['contractor_id'] ?? 0);
    $c = $cid ? kont_contractor_fetch($cid) : null;
    if (!$c || ($c['status'] ?? '') !== 'Aktif') return [false, 'Pilih kontraktor aktif yang bertanggung jawab menutup temuan.', 0];
    $site = (int)($in['site_id'] ?? 0); if ($site && !hse_site($site)) return [false, 'Site tidak valid.', 0];
    [$d, $err] = hazard_clean_5w($in); if ($err) return [false, $err, 0];
    [$fn, $perr] = hazard_store_photo($photo, 'BEFORE'); if ($perr) return [false, $perr, 0];
    $e = user_employee($u);
    try {
        [$id, $code] = hazard_insert($d + [
            'contractor_id' => $cid, 'site_id' => $site ?: null, 'source' => 'hse', 'creator_user_id' => (int)$u['id'],
            'creator_name' => (string)($e['name'] ?? $u['name'] ?? ''), 'creator_position' => ($e['position'] ?? '') ?: null, 'before_file' => $fn,
        ]);
    } catch (Throwable $ex) { hazard_drop_photo($fn); return [false, 'Gagal menyimpan temuan.' . (defined('APP_DEBUG') && APP_DEBUG ? ' ' . $ex->getMessage() : ''), 0]; }
    if (!$id) { hazard_drop_photo($fn); return [false, $code, 0]; }
    audit_log('create', 'hazard_obs', $id, $code, 'Hazard Observation dibuat HSE: ' . mb_strimwidth($d['w_what'], 0, 120, '…') . ' (' . $c['name'] . ')');
    hazard_notify('created', $id);
    return [true, 'Temuan ' . $code . ' dibuat berstatus OPEN. Safety kontraktor ' . $c['name'] . ' diminta menutupnya.', $id];
}

/** Temuan oleh Pekerja Kontraktor Safety (portal). [ok, pesan, id] */
function hazard_create_worker(array $w, array $in, array $photo): array
{
    if (!hazard_ready()) return [false, 'Tabel Hazard Observation belum ada.', 0];
    if ($why = hazard_worker_problem($w)) return [false, $why, 0];
    // Site temuan: hanya dari site yang dijaga Safety ini. Satu site = otomatis; beberapa site = wajib memilih.
    $allowed = array_map(fn($s) => (int)$s['id'], kmp_worker_sites($w));
    $site = (int)($in['site_id'] ?? 0);
    if (count($allowed) === 1) $site = $allowed[0];
    elseif (count($allowed) > 1 && !in_array($site, $allowed, true)) return [false, 'Pilih site tempat temuan ini ditemukan.', 0];
    elseif (!$allowed) $site = 0;
    [$d, $err] = hazard_clean_5w($in); if ($err) return [false, $err, 0];
    [$fn, $perr] = hazard_store_photo($photo, 'BEFORE'); if ($perr) return [false, $perr, 0];
    try {
        [$id, $code] = hazard_insert($d + [
            'contractor_id' => (int)$w['contractor_id'], 'site_id' => $site ?: null, 'source' => 'kontraktor', 'creator_worker_id' => (int)$w['id'],
            'creator_name' => (string)$w['name'], 'creator_position' => ($w['position'] ?? '') ?: null, 'before_file' => $fn,
        ]);
    } catch (Throwable $ex) { hazard_drop_photo($fn); return [false, 'Gagal menyimpan temuan.' . (defined('APP_DEBUG') && APP_DEBUG ? ' ' . $ex->getMessage() : ''), 0]; }
    if (!$id) { hazard_drop_photo($fn); return [false, $code, 0]; }
    audit_log('create', 'hazard_obs', $id, $code, 'Hazard Observation dibuat Safety kontraktor: ' . mb_strimwidth($d['w_what'], 0, 120, '…'), null, ptw2_portal_actor($w));
    hazard_notify('created_by_worker', $id);
    return [true, 'Temuan ' . $code . ' tersimpan berstatus OPEN.', $id];
}

// ---------------------------------------------------------------- close

function hazard_close_problem(array $h, array $w): ?string
{
    if ($h['status'] !== 'Open') return 'Temuan ini sudah berstatus ' . $h['status'] . '.';
    if ($why = hazard_worker_problem($w)) return $why;
    if ((int)$w['contractor_id'] !== (int)$h['contractor_id']) return 'Temuan hanya dapat ditutup oleh Safety dari kontraktor yang bertanggung jawab.';
    return null;
}

/** Tutup temuan: foto AFTER dari kamera HP + catatan tindakan. [ok, pesan] */
function hazard_close(array $w, int $id, array $in, array $photo): array
{
    if (!hazard_ready()) return [false, 'Tabel Hazard Observation belum ada.'];
    $h = hazard_get($id);
    if (!$h) return [false, 'Temuan tidak ditemukan.'];
    if ($why = hazard_close_problem($h, $w)) return [false, $why];
    $notes = trim((string)($in['close_notes'] ?? ''));
    if (mb_strlen($notes) < 5) return [false, 'Catatan tindakan perbaikan wajib diisi (minimal 5 karakter).'];
    [$fn, $perr] = hazard_store_photo($photo, 'AFTER'); if ($perr) return [false, $perr];
    try {
        $s = db()->prepare("UPDATE hazard_obs SET status = 'Close', after_file = ?, close_notes = ?, closed_by_worker_id = ?, closed_by_name = ?, closed_at = NOW()
            WHERE id = ? AND status = 'Open'");
        $s->execute([$fn, mb_substr($notes, 0, 2000), (int)$w['id'], (string)$w['name'], $id]);
        if ($s->rowCount() !== 1) { hazard_drop_photo($fn); return [false, 'Temuan sudah ditutup oleh pihak lain.']; }
    } catch (Throwable $ex) { hazard_drop_photo($fn); return [false, 'Gagal menutup temuan.' . (defined('APP_DEBUG') && APP_DEBUG ? ' ' . $ex->getMessage() : '')]; }
    audit_log('update', 'hazard_obs', $id, (string)$h['code'], 'Hazard Observation ditutup (Close) oleh ' . $w['name'], [
        'status' => ['label' => 'Status', 'old' => 'Open', 'new' => 'Close'],
        'tindakan' => ['label' => 'Tindakan perbaikan', 'new' => mb_strimwidth($notes, 0, 160, '…')],
    ], ptw2_portal_actor($w));
    hazard_notify('closed', $id);
    return [true, 'Temuan ' . $h['code'] . ' berstatus CLOSE.'];
}

// ---------------------------------------------------------------- foto

/** Kirim foto. $which = 'before' | 'after'. $onlyContractorId membatasi akses portal ke kontraktor yang sama. */
function hazard_photo_stream(int $id, string $which, ?int $onlyContractorId = null): void
{
    $h = hazard_get($id);
    $fn = $h ? (string)($which === 'after' ? ($h['after_file'] ?? '') : ($h['before_file'] ?? '')) : '';
    $path = $fn !== '' ? hazard_photo_path($fn) : null;
    if (!$path || !is_file($path) || ($onlyContractorId !== null && (int)$h['contractor_id'] !== $onlyContractorId)) { http_response_code(404); exit('Foto tidak ditemukan.'); }
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=3600'); header('X-Content-Type-Options: nosniff');
    readfile($path); exit;
}

// ---------------------------------------------------------------- tampilan rincian (portal dan halaman internal)

/** $photoUrl: fn(string $which): string */
function hazard_detail_html(array $h, callable $photoUrl): void
{
    $row = fn(string $k, string $v) => '<tr><th style="text-align:left;vertical-align:top;width:26%;padding:6px 8px 6px 0;color:var(--muted,#667)">' . $k . '</th><td style="padding:6px 0">' . $v . '</td></tr>'; ?>
  <h2 class="pub-h2" style="margin-top:0"><?= e($h['code']) ?> <?= hazard_badge((string)$h['status']) ?></h2>
  <p class="vf-note" style="text-align:left;margin:0 0 10px"><?= e((string)$h['contractor_name']) ?><?= !empty($h['site_name']) ? ' · ' . e($h['site_name']) : '' ?><br>
    Dibuat oleh <?= e($h['creator_name']) ?><?= $h['creator_position'] ? ' (' . e($h['creator_position']) . ')' : '' ?> · <?= $h['source'] === 'hse' ? 'HSE' : 'Safety kontraktor' ?> · <?= e(hazard_dt($h['created_at'])) ?></p>
  <table style="width:100%;border-collapse:collapse;text-align:left;font-size:14px"><tbody>
    <?= $row('WHAT (apa)', nl2br(e($h['w_what']))) ?>
    <?= $row('WHO (siapa)', e($h['w_who'])) ?>
    <?= $row('WHERE (di mana)', e($h['w_where'])) ?>
    <?= $row('WHEN (kapan)', e(hazard_dt($h['w_when']))) ?>
    <?= $row('WHY (mengapa)', nl2br(e($h['w_why']))) ?>
    <?php if ($h['status'] === 'Close'): ?>
    <?= $row('Tindakan perbaikan', nl2br(e((string)$h['close_notes']))) ?>
    <?= $row('Ditutup oleh', e((string)$h['closed_by_name']) . ' · ' . e(hazard_dt($h['closed_at']))) ?>
    <?php endif ?>
  </tbody></table>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin:12px 0">
    <figure style="margin:0"><figcaption style="font-weight:600;margin-bottom:4px">BEFORE</figcaption><img src="<?= e($photoUrl('before')) ?>" alt="Foto before" style="width:100%;border-radius:10px;border:1px solid var(--line,#ddd)"></figure>
    <?php if ($h['status'] === 'Close' && !empty($h['after_file'])): ?>
    <figure style="margin:0"><figcaption style="font-weight:600;margin-bottom:4px">AFTER</figcaption><img src="<?= e($photoUrl('after')) ?>" alt="Foto after" style="width:100%;border-radius:10px;border:1px solid var(--line,#ddd)"></figure>
    <?php endif ?>
  </div>
<?php }

// ---------------------------------------------------------------- notifikasi (WhatsApp / email, best-effort; HAZARD_NOTIFY=0 untuk mematikan)

function hazard_safety_workers(int $contractorId, int $exceptWorkerId = 0): array
{
    $rows = hazard_q("SELECT w.* FROM contractor_workers w JOIN ptw2_portal pr ON pr.worker_id = w.id AND pr.active = 1
        WHERE w.contractor_id = ? AND w.status = 'Aktif' AND w.deleted_at IS NULL AND w.id <> ?", [$contractorId, $exceptWorkerId]);
    return array_values(array_filter($rows, fn($w) => ptw2_is_safety_position($w['position'] ?? '')));
}

function hazard_notify(string $event, int $id): void
{
    if ((string)env('HAZARD_NOTIFY', '1') === '0') return;
    try {
        $h = hazard_get($id); if (!$h) return;
        $head = $h['code'] . ' · ' . $h['contractor_name'] . ' · ' . $h['w_where'] . ' · ' . mb_strimwidth((string)$h['w_what'], 0, 100, '…');
        $subj = 'Hazard Observation ' . $h['code'];
        if ($event === 'created' || $event === 'created_by_worker') {
            $skip = $event === 'created_by_worker' ? (int)($h['creator_worker_id'] ?? 0) : 0;   // pembuat tidak perlu dikabari tentang temuannya sendiri
            $m = 'Temuan hazard OPEN perlu ditutup: ' . $head . '. Buka portal Anda, ambil foto AFTER dengan kamera HP, lalu Close.';
            foreach (hazard_safety_workers((int)$h['contractor_id'], $skip) as $w)
                ptw2_send_contact(ptw2_worker_contact($w), $subj, $m . "\n" . ptw_base_url() . '/hazard_kontraktor.php?t=' . kont_ensure_token('contractor_workers', $w));
        } elseif ($event === 'closed' && !empty($h['creator_user_id'])) {   // kabari HSE Officer pembuat temuan
            $s = db()->prepare('SELECT employee_id FROM users WHERE id = ?'); $s->execute([(int)$h['creator_user_id']]);
            $eid = (int)$s->fetchColumn();
            if ($eid) ptw2_send_contact(ptw2_emp_contact($eid), $subj, 'Temuan hazard Anda sudah CLOSE oleh ' . $h['closed_by_name'] . ': ' . $head . '. Buka: ' . ptw_base_url() . '/hazard.php?a=view&id=' . $id);
        }
    } catch (Throwable $e) { error_log('QHSES hazard notify: ' . $e->getMessage()); }
}
