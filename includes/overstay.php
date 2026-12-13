<?php
/**
 * Durasi pekerja di lokasi (site) sejak check-in.
 *
 *  - Pekerja kontraktor yang masih tercatat di lokasi >= OVERSTAY_HOURS (bawaan 8 jam) sejak check-in memunculkan NOTIFIKASI
 *    (pop-up di aplikasi + pengingat dashboard + email / WhatsApp lewat cron_overstay.php) kepada Safety Officer, Foreman,
 *    Supervisor, dan Penjaga Gerbang. Salah satu dari mereka WAJIB mengisi keterangan: ada pekerjaan overtime atau tidak
 *    (bila "Ya", uraian pekerjaan wajib diisi). Keterangan disimpan per check-in (tabel overstay_notes) dan tampil untuk semua penerima.
 *  - Pekerja yang masih tercatat di lokasi >= OVERSTAY_CRITICAL_HOURS (bawaan 24 jam) memunculkan POP-UP pada halaman
 *    Verifikasi Akses (verify_akses.php) berisi durasi melebihi batas dan lama keberadaannya sejak check-in. Check-in / check-out
 *    otomatis ditahan agar petugas membaca peringatan itu lebih dulu.
 *
 * Pengaturan .env: OVERSTAY (1/0), OVERSTAY_HOURS, OVERSTAY_CRITICAL_HOURS, OVERSTAY_SNOOZE_MIN, OVERSTAY_ROLES (peran tambahan
 * penerima, mis. admin), OVERSTAY_POPUP (1/0). Tamu (visits) tidak ikut; hanya pekerja kontraktor.
 */

function overstay_enabled(): bool { return (string)env('OVERSTAY', '1') !== '0'; }
function overstay_popup_enabled(): bool { return overstay_enabled() && (string)env('OVERSTAY_POPUP', '1') !== '0'; }
function overstay_hours(): int { return max(1, min(48, (int)env('OVERSTAY_HOURS', '8'))); }
function overstay_critical_hours(): int { return max(overstay_hours() + 1, min(240, (int)env('OVERSTAY_CRITICAL_HOURS', '24'))); }
function overstay_snooze_min(): int { return max(1, min(120, (int)env('OVERSTAY_SNOOZE_MIN', '15'))); }

// ---------------------------------------------------------------- skema

function overstay_ensure_schema(): bool
{
    if (!empty($_SESSION['_overstay_schema_v1'])) return true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS `overstay_notes` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            subject_type VARCHAR(10) NOT NULL DEFAULT 'worker',
            subject_id INT NOT NULL,
            check_in_at DATETIME NOT NULL,
            has_overtime VARCHAR(5) NOT NULL,
            note VARCHAR(500) NULL,
            user_id INT NULL,
            user_name VARCHAR(150) NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_ovs (subject_type, subject_id, check_in_at),
            KEY k_ovs_time (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $_SESSION['_overstay_schema_v1'] = 1;
        return true;
    } catch (Throwable $e) {
        error_log('QHSES overstay schema: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------- durasi

/** 93720 -> "1 hari 2 jam 2 menit"; 3 jam 5 menit; 12 menit */
function overstay_fmt(int $secs): string
{
    $secs = max(0, $secs);
    $d = intdiv($secs, 86400); $h = intdiv($secs % 86400, 3600); $m = intdiv($secs % 3600, 60);
    $p = [];
    if ($d > 0) $p[] = $d . ' hari';
    if ($h > 0 || $d > 0) $p[] = $h . ' jam';
    $p[] = $m . ' menit';
    return implode(' ', $p);
}

/** Detik sejak check-in (0 bila tidak valid) */
function overstay_elapsed(?string $lastIn, ?int $now = null): int
{
    $t = $lastIn ? strtotime($lastIn) : false;
    return $t ? max(0, ($now ?? time()) - $t) : 0;
}

/**
 * Pekerja yang masih di lokasi >= OVERSTAY_HOURS sejak check-in, terlama dulu.
 * Tiap baris: id, code, name, position, phone, company, last_in_at, secs, critical (bool), has_overtime, ot_note, ot_by, ot_at.
 */
function overstay_rows(?int $workerId = null): array
{
    if (!overstay_enabled() || !kont_ready() || !overstay_ensure_schema()) return [];
    try {
        $cut = date('Y-m-d H:i:s', time() - overstay_hours() * 3600);
        $sql = "SELECT w.id, w.code, w.name, w.position, w.phone, c.name AS company, w.last_in_at,
                       n.has_overtime, n.note AS ot_note, n.user_name AS ot_by, n.created_at AS ot_at
                FROM contractor_workers w
                LEFT JOIN contractors c ON c.id = w.contractor_id
                LEFT JOIN overstay_notes n ON n.subject_type = 'worker' AND n.subject_id = w.id AND n.check_in_at = w.last_in_at
                WHERE w.deleted_at IS NULL AND w.on_site = 1 AND w.last_in_at IS NOT NULL AND w.last_in_at <= ?"
             . ($workerId !== null ? ' AND w.id = ?' : '') . ' ORDER BY w.last_in_at, w.id';
        $s = db()->prepare($sql);
        $s->execute($workerId !== null ? [$cut, $workerId] : [$cut]);
        $now = time(); $crit = overstay_critical_hours() * 3600; $out = [];
        foreach ($s->fetchAll() as $r) {
            $r['secs'] = overstay_elapsed((string)$r['last_in_at'], $now);
            $r['critical'] = $r['secs'] >= $crit;
            $out[] = $r;
        }
        return $out;
    } catch (Throwable $e) {
        error_log('QHSES overstay_rows: ' . $e->getMessage());
        return [];
    }
}
function overstay_pending(): array { return array_values(array_filter(overstay_rows(), fn($r) => $r['has_overtime'] === null)); }

// ---------------------------------------------------------------- penerima notifikasi

/** Peran bawaan penerima: Safety Officer (hse_manager), Supervisor, Foreman. Tambahan lewat OVERSTAY_ROLES (mis. admin). */
function overstay_roles(): array
{
    $extra = array_values(array_filter(array_map('trim', explode(',', (string)env('OVERSTAY_ROLES', '')))));
    return array_values(array_unique(array_merge(['hse_manager', 'supervisor', 'foreman'], $extra)));
}

/**
 * Apakah akun ini penerima: Safety Officer / Foreman / Supervisor / Penjaga Gerbang.
 * Ditentukan dari peran akun, jabatan karyawan tertaut (mis. "Safety Officer", "Satpam"), departemen HSE,
 * atau hak menu Gerbang yang diberikan manual lewat Akses Menu User. $u minimal berisi id & role.
 */
function overstay_audience(?array $u = null): bool
{
    $u = $u ?? user();
    if (!$u) return false;
    $role = (string)($u['role'] ?? '');
    if (in_array($role, overstay_roles(), true)) return true;
    try {
        $e = user_employee($u);
        if ($e && access_employee_active($e)) {
            if (access_is_hse_dept($e)) return true;   // Safety Officer / petugas HSE
            $pos = mb_strtolower((string)($e['position'] ?? ''));
            if ($pos !== '' && preg_match('/safety|foreman|supervisor|satpam|security|sekuriti|penjaga gerbang|petugas gerbang|\\bgate\\b/u', $pos)) return true;
        }
        [$mode, $extra] = menu_user_setting((int)$u['id']);
        if ($mode === 'manual' && in_array('gate', $extra, true)) return true;   // penjaga gerbang yang diberi menu Gerbang
    } catch (Throwable $ex) { error_log('QHSES overstay_audience: ' . $ex->getMessage()); }
    return false;
}

/** Semua akun aktif penerima (untuk cron): id, name, email, role, employee_id */
function overstay_users(): array
{
    $out = [];
    try {
        foreach (db()->query("SELECT id, name, email, role, employee_id FROM users WHERE is_active = 'Aktif' AND deleted_at IS NULL")->fetchAll() as $u)
            if (overstay_audience($u)) $out[] = $u;
    } catch (Throwable $e) { error_log('QHSES overstay_users: ' . $e->getMessage()); }
    return $out;
}

// ---------------------------------------------------------------- simpan keterangan overtime

/** [berhasil, pesan, sudah_tidak_perlu]. Satu keterangan per check-in; yang pertama mengisi menang. */
function overstay_save_note(int $workerId, string $checkInAt, string $hasOvertime, string $note, array $actor): array
{
    if (!overstay_ensure_schema()) return [false, 'Tabel keterangan overtime belum siap.', false];
    if (!in_array($hasOvertime, ['Ya', 'Tidak'], true)) return [false, 'Pilih apakah ada pekerjaan overtime: Ya atau Tidak.', false];
    $note = trim(preg_replace('/\s+/u', ' ', $note));
    if ($hasOvertime === 'Ya' && mb_strlen($note) < 5) return [false, 'Uraikan pekerjaan overtime yang dilakukan (minimal 5 huruf).', false];
    if (mb_strlen($note) > 500) $note = mb_substr($note, 0, 500);
    $rows = overstay_rows($workerId);
    if (!$rows) return [true, 'Pekerja ini sudah tidak melebihi batas atau sudah check-out. Tidak perlu diisi.', true];
    $r = $rows[0];
    if ((string)$r['last_in_at'] !== $checkInAt) return [true, 'Pekerja ini sudah check-in ulang. Muat ulang halaman.', true];
    if ($r['has_overtime'] !== null) return [true, 'Sudah diisi oleh ' . ($r['ot_by'] ?: 'petugas lain') . ': overtime ' . $r['has_overtime'] . '.', true];
    try {
        $ins = db()->prepare("INSERT IGNORE INTO overstay_notes (subject_type, subject_id, check_in_at, has_overtime, note, user_id, user_name, created_at) VALUES ('worker',?,?,?,?,?,?,?)");
        $ins->execute([$workerId, $checkInAt, $hasOvertime, $note !== '' ? $note : null, $actor['id'] ?? null, mb_substr((string)($actor['name'] ?? ''), 0, 150), date('Y-m-d H:i:s')]);
        if ($ins->rowCount() === 0) return [true, 'Sudah diisi petugas lain.', true];
    } catch (Throwable $e) {
        error_log('QHSES overstay_save_note: ' . $e->getMessage());
        return [false, 'Gagal menyimpan: terjadi kesalahan database.', false];
    }
    audit_log('overstay', 'contractor_workers', $workerId, (string)$r['code'],
        'Keterangan overtime ' . $r['name'] . ' (di lokasi ' . overstay_fmt((int)$r['secs']) . ' sejak ' . date('d-m-Y H.i', strtotime($checkInAt)) . '): ' . $hasOvertime . ($note !== '' ? ' — ' . $note : ''));
    return [true, 'Keterangan tersimpan: overtime ' . $hasOvertime . '.', true];
}

// ---------------------------------------------------------------- pengingat dashboard

function overstay_reminders(): array
{
    if (!overstay_enabled() || !overstay_audience()) return [];
    $out = [];
    foreach (overstay_rows() as $r) {
        $pend = $r['has_overtime'] === null;
        if (!$pend && !$r['critical']) continue;
        $out[] = ['lvl' => $r['critical'] ? 'red' : 'amber',
            'title' => ($r['critical'] ? 'Di site > ' . overstay_critical_hours() . ' jam · ' : 'Di site > ' . overstay_hours() . ' jam · ') . $r['name'],
            'sub' => overstay_fmt((int)$r['secs']) . ' sejak check-in' . ($pend ? ' · keterangan overtime belum diisi' : ' · overtime ' . $r['has_overtime']),
            'date' => null, 'href' => 'gate.php#muster'];
    }
    return $out;
}

// ---------------------------------------------------------------- pop-up notifikasi (semua halaman)

/** CSS + JS bersama untuk pop-up. Dicetak sekali per halaman. */
function overstay_assets(): void
{
    static $done = false; if ($done) return; $done = true; ?>
<style>
.ovs-wrap{position:fixed;inset:0;z-index:10000;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(10,24,22,.6);font-family:var(--f,system-ui,sans-serif)}
.ovs-wrap[hidden]{display:none}
.ovs-box{width:100%;max-width:520px;max-height:90vh;display:flex;flex-direction:column;background:var(--card,#fff);color:var(--ink,#10302c);border:1px solid var(--line,#e3eae8);border-top:5px solid var(--amber,#c98324);border-radius:14px;box-shadow:0 30px 70px -20px rgba(0,0,0,.55)}
.ovs-box.crit{border-top-color:var(--red,#c0392b)}
.ovs-h{padding:16px 18px 6px}.ovs-h b{display:block;font-size:17px}.ovs-h span{font-size:13px;color:var(--mut,#6b7f7b)}
.ovs-l{overflow:auto;padding:6px 18px;display:flex;flex-direction:column;gap:10px}
.ovs-i{border:1px solid var(--line,#e3eae8);border-radius:10px;padding:10px 12px;background:var(--raised,#f7faf9)}
.ovs-i.crit{border-color:var(--red,#c0392b)}
.ovs-i em{font-style:normal;font-size:10.5px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--amber,#b7791f)}
.ovs-i.crit em{color:var(--red,#c0392b)}
.ovs-i b{display:block;font-size:14px;margin:2px 0}.ovs-i small{display:block;font-size:12px;color:var(--mut,#6b7f7b)}
.ovs-dur{font-size:20px;font-weight:700;margin:6px 0 2px}
.ovs-q{display:flex;gap:14px;margin:8px 0 4px;font-size:14px}.ovs-q label{display:flex;gap:6px;align-items:center;cursor:pointer}
.ovs-i textarea{width:100%;min-height:54px;margin-top:6px;padding:8px;border:1px solid var(--line,#d5e0dd);border-radius:8px;font:inherit;background:var(--card,#fff);color:inherit}
.ovs-i textarea[hidden]{display:none}
.ovs-err{color:var(--red,#c0392b);font-size:12.5px;margin-top:4px}.ovs-err:empty{display:none}
.ovs-save{margin-top:8px;padding:9px 14px;border-radius:9px;border:0;background:var(--teal,#0f766e);color:#fff;font:600 14px var(--f,system-ui);cursor:pointer}
.ovs-save[disabled]{opacity:.6;cursor:wait}
.ovs-f{display:flex;gap:8px;padding:12px 18px 16px;flex-wrap:wrap}
.ovs-f button,.ovs-f a{flex:1;min-width:130px;text-align:center;padding:11px 14px;border-radius:9px;border:1px solid var(--line,#d5e0dd);background:transparent;color:inherit;font:600 14px var(--f,system-ui);cursor:pointer;text-decoration:none}
</style>
<script>
(function(){
  var CSRF = <?= json_encode(csrf()) ?>;
  window.ovsSetup = function (root, opt) {
    var box = root.querySelector('.ovs-box');
    function refresh() {
      if (!opt.keepOpen && !root.querySelectorAll('.ovs-i[data-open="1"]').length) { if (opt.reload) { location.reload(); } else { root.hidden = true; } }
    }
    root.querySelectorAll('.ovs-i').forEach(function (it) {
      var ta = it.querySelector('textarea'), err = it.querySelector('.ovs-err'), btn = it.querySelector('.ovs-save');
      it.querySelectorAll('input[type=radio]').forEach(function (r) { r.addEventListener('change', function () { ta.hidden = false; ta.placeholder = r.value === 'Ya' ? 'Uraikan pekerjaan overtime yang dilakukan (wajib)' : 'Keterangan (opsional)'; }); });
      if (!btn) return;
      btn.addEventListener('click', function () {
        var v = it.querySelector('input[type=radio]:checked');
        if (!v) { err.textContent = 'Pilih Ya atau Tidak untuk pekerjaan overtime.'; return; }
        if (v.value === 'Ya' && ta.value.trim().length < 5) { err.textContent = 'Uraikan pekerjaan overtime yang dilakukan.'; ta.focus(); return; }
        err.textContent = ''; btn.disabled = true;
        var fd = new FormData();
        fd.append('_csrf', CSRF); fd.append('id', it.dataset.id); fd.append('in', it.dataset.in); fd.append('overtime', v.value); fd.append('note', ta.value);
        fetch('overstay_action.php', { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json().catch(function () { return { ok: false, msg: 'Respons tidak dikenal. Muat ulang halaman.' }; }); })
          .then(function (j) {
            btn.disabled = false;
            if (!j.ok) { err.textContent = j.msg || 'Gagal menyimpan.'; return; }
            it.dataset.open = '0'; it.innerHTML = '<small>\u2713 ' + String(j.msg || 'Tersimpan.').replace(/[<>&]/g, '') + '</small>';
            setTimeout(function () { it.remove(); refresh(); }, 900);
          })
          .catch(function () { btn.disabled = false; err.textContent = 'Tidak ada koneksi. Coba lagi.'; });
      });
    });
    var ok = root.querySelector('[data-ovs-ok]'); if (ok) ok.addEventListener('click', function () { root.hidden = true; });
    var later = root.querySelector('[data-ovs-later]');
    if (later) later.addEventListener('click', function () {
      try { sessionStorage.setItem('ovs_snooze', JSON.stringify({ until: Date.now() + opt.snooze * 60000, keys: opt.keys })); } catch (e) {}
      root.hidden = true;
    });
    if (opt.keys) {
      try {
        var s = JSON.parse(sessionStorage.getItem('ovs_snooze') || 'null');
        if (s && s.until > Date.now() && opt.keys.every(function (k) { return s.keys.indexOf(k) >= 0; })) return;
      } catch (e) {}
    }
    root.hidden = false;
  };
})();
</script>
<?php }

/** Satu kartu pekerja (berisi form keterangan overtime bila belum diisi dan pemakai penerima) */
function overstay_item_html(array $r, bool $canFill, bool $showDur = true): string
{
    $crit = !empty($r['critical']);
    $h = '<div class="ovs-i' . ($crit ? ' crit' : '') . '" data-open="' . ($r['has_overtime'] === null && $canFill ? '1' : '0') . '" data-id="' . (int)$r['id'] . '" data-in="' . e($r['last_in_at']) . '">'
       . '<em>' . ($crit ? 'Melebihi ' . overstay_critical_hours() . ' jam di site' : 'Melebihi ' . overstay_hours() . ' jam di site') . '</em>'
       . '<b>' . e($r['name']) . '</b><small>' . e($r['company'] ?: '—') . ($r['position'] ? ' · ' . e($r['position']) : '') . ' · ' . e($r['code']) . '</small>'
       . ($showDur ? '<div class="ovs-dur">' . e(overstay_fmt((int)$r['secs'])) . '</div>' : '')
       . '<small>Check-in ' . e(fdate($r['last_in_at'])) . ', pukul ' . e(date('H.i', strtotime((string)$r['last_in_at']))) . ' WIB (tercatat masih di lokasi)</small>';
    if ($r['has_overtime'] !== null) {
        $h .= '<small><b>Overtime: ' . e($r['has_overtime']) . '</b>' . ($r['ot_note'] ? ' — ' . e($r['ot_note']) : '') . ' · diisi ' . e($r['ot_by'] ?: '—') . '</small>';
    } elseif ($canFill) {
        $h .= '<div class="ovs-q"><b style="margin:0;font-size:13px">Ada pekerjaan overtime?</b>'
            . '<label><input type="radio" name="ot' . (int)$r['id'] . '" value="Ya"> Ya</label><label><input type="radio" name="ot' . (int)$r['id'] . '" value="Tidak"> Tidak</label></div>'
            . '<textarea hidden maxlength="500" aria-label="Keterangan overtime"></textarea><div class="ovs-err" role="alert"></div>'
            . '<button type="button" class="ovs-save">Simpan keterangan</button>';
    } else {
        $h .= '<small><b>Keterangan overtime belum diisi.</b></small>';
    }
    return $h . '</div>';
}

/** Pop-up notifikasi >= 8 jam untuk penerima (dipanggil dari layout_bottom dan mobile_bottom). Hilang sendiri setelah keterangan diisi. */
function overstay_popup_render(): void
{
    if (!user() || PHP_SAPI === 'cli' || !overstay_popup_enabled()) return;
    if (basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'overstay_action.php') return;
    if (!overstay_audience()) return;
    $rows = overstay_pending();
    if (!$rows) return;
    $anyCrit = (bool)array_filter($rows, fn($r) => $r['critical']);
    $keys = array_map(fn($r) => (int)$r['id'] . '@' . $r['last_in_at'], $rows);
    overstay_assets(); ?>
<div class="ovs-wrap" id="ovs-pop" role="alertdialog" aria-modal="true" aria-labelledby="ovs-pop-t" hidden>
  <div class="ovs-box<?= $anyCrit ? ' crit' : '' ?>">
    <div class="ovs-h"><b id="ovs-pop-t"><?= count($rows) ?> pekerja di site lebih dari <?= overstay_hours() ?> jam</b>
      <span>Isi keterangan: ada pekerjaan overtime atau tidak. Cukup diisi satu petugas (Safety Officer, Foreman, Supervisor, atau Penjaga Gerbang).</span></div>
    <div class="ovs-l"><?php foreach ($rows as $r) echo overstay_item_html($r, true); ?></div>
    <div class="ovs-f"><?php if ($anyCrit): ?><a href="gate.php#muster">Buka daftar di lokasi</a><?php else: ?><button type="button" data-ovs-later>Nanti (<?= overstay_snooze_min() ?> menit)</button><?php endif ?></div>
  </div>
</div>
<script>ovsSetup(document.getElementById('ovs-pop'), {snooze: <?= overstay_snooze_min() ?>, keys: <?= $anyCrit ? 'null' : json_encode($keys) ?>});</script>
<?php }

/**
 * Pop-up Verifikasi Akses: pekerja masih tercatat di lokasi >= OVERSTAY_CRITICAL_HOURS (24 jam). Menampilkan durasi melebihi batas
 * dan total waktu keberadaannya sejak check-in. Mengembalikan true bila pop-up dicetak (agar check-in / check-out otomatis ditahan).
 */
function overstay_verify_popup(string $type, array $r, bool $staff): bool
{
    if (!overstay_enabled() || $type !== 'worker' || (int)($r['on_site'] ?? 0) !== 1 || empty($r['last_in_at'])) return false;
    $secs = overstay_elapsed((string)$r['last_in_at']);
    $limit = overstay_critical_hours() * 3600;
    if ($secs < $limit) return false;
    $row = null;
    if ($staff && overstay_audience()) { $rs = overstay_rows((int)$r['id']); $row = $rs[0] ?? null; }
    overstay_assets(); ?>
<div class="ovs-wrap" id="ovs-verify" role="alertdialog" aria-modal="true" aria-labelledby="ovs-verify-t" hidden>
  <div class="ovs-box crit">
    <div class="ovs-h"><b id="ovs-verify-t">Durasi di site melebihi <?= overstay_critical_hours() ?> jam</b>
      <span><?= e($r['name'] ?? '') ?> belum tercatat check-out. Periksa dulu sebelum memberi akses.</span></div>
    <div class="ovs-l">
      <div class="ovs-i crit">
        <em>Total waktu di site sejak check-in</em>
        <div class="ovs-dur" style="font-size:26px"><?= e(overstay_fmt($secs)) ?></div>
        <small>Check-in: <?= e(fdate($r['last_in_at'])) ?>, pukul <?= e(date('H.i', strtotime((string)$r['last_in_at']))) ?> WIB</small>
        <small>Kelebihan dari batas <?= overstay_critical_hours() ?> jam: <b><?= e(overstay_fmt($secs - $limit)) ?></b></small>
      </div>
      <?php if ($row): echo overstay_item_html($row, true, false); endif ?>
    </div>
    <div class="ovs-f"><button type="button" data-ovs-ok>Saya mengerti</button></div>
  </div>
</div>
<script>ovsSetup(document.getElementById('ovs-verify'), {snooze: 0, keys: null, keepOpen: true});</script>
<?php return true; }
