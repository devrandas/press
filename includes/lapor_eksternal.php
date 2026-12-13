<?php
/**
 * Pelaporan kecelakaan kerja ke pihak luar + data korban.
 *
 *  - Disnaker (dinas ketenagakerjaan setempat): Permenaker 03/MEN/1998 Pasal 4, tertulis, paling lama 2 x 24 jam sejak kejadian.
 *  - BPJS Ketenagakerjaan Tahap I: Permenaker 5/2021 (diubah Permenaker 1/2025), paling lama 2 x 24 jam sejak kecelakaan.
 *  - BPJS Ketenagakerjaan Tahap II (sekaligus pengajuan manfaat JKK): paling lama 2 x 24 jam sejak pekerja dinyatakan
 *    sembuh / cacat / meninggal berdasarkan surat keterangan dokter.
 *
 * Aturan di atas diverifikasi 7 Oktober 2026; peraturan dapat berubah, periksa ulang secara berkala. Batas jam dan kategori
 * wajib lapor dapat diubah di .env: EXT_WINDOW_HOURS, EXT_DISNAKER_CATEGORIES, EXT_BPJS_CATEGORIES (dipisah koma).
 * Skema dibuat otomatis, atau jalankan migrate_lapor_eksternal.sql.
 */

const EXT_AUTHORITIES = ['Disnaker' => 'Disnaker (Pengawas Ketenagakerjaan)', 'BPJS Tahap I' => 'BPJS Ketenagakerjaan - Tahap I', 'BPJS Tahap II' => 'BPJS Ketenagakerjaan - Tahap II (pengajuan manfaat JKK)'];
const EXT_OUTCOMES = ['Dalam perawatan', 'Sembuh', 'Cacat', 'Meninggal'];

// ---------------------------------------------------------------- skema

function ext_ensure_schema(): bool
{
    if (!empty($_SESSION['_ext_schema_v1'])) return true;
    try {
        $pdo = db();
        $have = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='incidents'")->fetchAll(PDO::FETCH_COLUMN);
        $cols = ['incident_time' => 'TIME NULL', 'injury_type' => 'VARCHAR(120) NULL', 'body_part' => 'VARCHAR(120) NULL', 'immediate_cause' => 'TEXT NULL',
                 'basic_cause' => 'TEXT NULL', 'outcome' => 'VARCHAR(30) NULL', 'outcome_date' => 'DATE NULL'];
        foreach ($cols as $c => $def) {
            if (in_array($c, $have, true)) continue;
            try { $pdo->exec("ALTER TABLE `incidents` ADD COLUMN `$c` $def"); } catch (PDOException $e) { if (stripos($e->getMessage(), 'Duplicate') === false) throw $e; }
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS `incident_ext_reports` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            incident_id INT NOT NULL,
            authority VARCHAR(30) NOT NULL,
            report_no VARCHAR(120) NOT NULL,
            reported_at DATETIME NOT NULL,
            channel VARCHAR(120) NULL,
            notes TEXT NULL,
            reported_by_user_id INT NULL,
            reported_by_name VARCHAR(190) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_ext_inc_auth (incident_id, authority),
            CONSTRAINT fk_ext_incident FOREIGN KEY (incident_id) REFERENCES incidents(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        return $_SESSION['_ext_schema_v1'] = true;
    } catch (Throwable $e) {
        error_log('QHSES lapor eksternal schema: ' . $e->getMessage());
        return false;
    }
}

// ---------------------------------------------------------------- aturan

function ext_window_seconds(): int { $h = (float)env('EXT_WINDOW_HOURS', '48'); return (int)round(($h > 0 ? $h : 48) * 3600); }
function ext_env_list(string $k, array $def): array
{
    $v = trim((string)env($k, ''));
    return $v === '' ? $def : array_values(array_filter(array_map('trim', explode(',', $v))));
}
/** Kategori yang wajib dilaporkan ke Disnaker: kecelakaan kerja, kejadian berbahaya, kebakaran, pembuangan limbah (Permenaker 03/1998 Pasal 2) */
function ext_disnaker_categories(): array { return ext_env_list('EXT_DISNAKER_CATEGORIES', ['Fatality', 'Lost Time Injury', 'Restricted Work', 'Medical Treatment', 'Dangerous Occurrence', 'Kebakaran', 'Dampak Lingkungan']); }
/** Kategori cedera pada pekerja yang wajib dilaporkan ke BPJS Ketenagakerjaan (JKK) */
function ext_bpjs_categories(): array { return ext_env_list('EXT_BPJS_CATEGORIES', ['Fatality', 'Lost Time Injury', 'Restricted Work', 'Medical Treatment']); }
/** Kategori cedera yang datanya (korban, jenis luka, bagian tubuh, penyebab) wajib lengkap */
function ext_injury_categories(): array { return ['Fatality', 'Lost Time Injury', 'Restricted Work', 'Medical Treatment', 'First Aid']; }

/** Waktu kejadian (timestamp) + apakah jamnya belum diisi (dihitung 00.00, konservatif) */
function ext_incident_ts(array $i): array
{
    $d = (string)($i['incident_date'] ?? ''); $t = trim((string)($i['incident_time'] ?? ''));
    if ($d === '') return [null, true];
    return [strtotime($d . ' ' . ($t !== '' ? $t : '00:00:00')), $t === ''];
}

/**
 * Laporan yang wajib dibuat untuk insiden ini: [otoritas => ['start' => ts|null, 'deadline' => ts|null, 'approx' => bool, 'basis' => teks, 'wait' => teks|null]]
 */
function ext_requirements(array $i): array
{
    $cat = (string)($i['category'] ?? ''); $out = []; $W = ext_window_seconds();
    [$ts, $approx] = ext_incident_ts($i);
    if (!$ts) return [];
    if (in_array($cat, ext_disnaker_categories(), true))
        $out['Disnaker'] = ['start' => $ts, 'deadline' => $ts + $W, 'approx' => $approx, 'basis' => 'Permenaker 03/MEN/1998 Pasal 4: 2 x 24 jam sejak kejadian', 'wait' => null];
    if (in_array($cat, ext_bpjs_categories(), true)) {
        $out['BPJS Tahap I'] = ['start' => $ts, 'deadline' => $ts + $W, 'approx' => $approx, 'basis' => 'Permenaker 5/2021 jo. 1/2025: 2 x 24 jam sejak kecelakaan', 'wait' => null];
        $o = (string)($i['outcome'] ?? ''); $od = (string)($i['outcome_date'] ?? '');
        if (in_array($o, ['Sembuh', 'Cacat', 'Meninggal'], true) && $od !== '' && strtotime($od)) {
            $s = strtotime($od . ' 00:00:00');
            $out['BPJS Tahap II'] = ['start' => $s, 'deadline' => $s + $W, 'approx' => true, 'basis' => '2 x 24 jam sejak dinyatakan ' . strtolower($o) . ' (surat keterangan dokter)', 'wait' => null];
        } else {
            $out['BPJS Tahap II'] = ['start' => null, 'deadline' => null, 'approx' => false, 'basis' => '2 x 24 jam sejak dinyatakan sembuh / cacat / meninggal', 'wait' => 'Menunggu hasil akhir perawatan. Isi Hasil Akhir dan tanggalnya pada laporan insiden begitu ada surat keterangan dokter.'];
        }
    }
    return $out;
}

function ext_reports(int $incidentId): array
{
    if ($incidentId <= 0 || !ext_ensure_schema()) return [];
    $s = db()->prepare('SELECT * FROM incident_ext_reports WHERE incident_id = ?'); $s->execute([$incidentId]);
    $o = []; foreach ($s->fetchAll() as $r) $o[$r['authority']] = $r;
    return $o;
}

function ext_fmt_duration(int $sec): string
{
    $sec = abs($sec); $d = intdiv($sec, 86400); $h = intdiv($sec % 86400, 3600); $m = intdiv($sec % 3600, 60);
    $p = []; if ($d) $p[] = $d . ' hari'; if ($h || $d) $p[] = $h . ' jam'; $p[] = $m . ' menit';
    return implode(' ', $p);
}

/** Status satu kewajiban lapor: ['label','tone','sec' (sisa detik, bisa negatif), 'open' (belum dilaporkan & sudah berjalan)] */
function ext_state(array $req, ?array $rep, ?int $now = null): array
{
    $now = $now ?? time();
    if ($req['deadline'] === null) return ['label' => 'Menunggu hasil akhir', 'tone' => 'gray', 'sec' => null, 'open' => false, 'late' => false];
    if ($rep) {
        $at = strtotime((string)$rep['reported_at']); $over = $at - $req['deadline'];
        return $over <= 0 ? ['label' => 'Dilaporkan tepat waktu', 'tone' => 'green', 'sec' => null, 'open' => false, 'late' => false]
                          : ['label' => 'Dilaporkan terlambat ' . ext_fmt_duration($over), 'tone' => 'red', 'sec' => null, 'open' => false, 'late' => true];
    }
    $left = $req['deadline'] - $now;
    if ($left < 0) return ['label' => 'TERLAMBAT ' . ext_fmt_duration($left), 'tone' => 'red', 'sec' => $left, 'open' => true, 'late' => true];
    return ['label' => 'Sisa ' . ext_fmt_duration($left), 'tone' => $left < 12 * 3600 ? 'red' : ($left < 24 * 3600 ? 'amber' : 'blue'), 'sec' => $left, 'open' => true, 'late' => false];
}

// ---------------------------------------------------------------- data korban

/** Masa kerja korban pada tanggal kejadian, mis. "2 tahun 3 bulan" (dari tanggal bergabung karyawan) */
function ext_tenure(array $i): ?string
{
    $j = (string)($i['person_join'] ?? ''); $d = (string)($i['incident_date'] ?? '');
    if ($j === '' || $d === '' || !strtotime($j) || strtotime($j) > strtotime($d)) return null;
    $a = new DateTime($j); $b = new DateTime($d); $df = $a->diff($b);
    $y = (int)$df->y; $m = (int)$df->m;
    if ($y === 0 && $m === 0) return $df->days . ' hari';
    return trim(($y ? $y . ' tahun ' : '') . ($m ? $m . ' bulan' : ''));
}

/** Kelengkapan data korban untuk laporan eksternal: daftar kolom yang kosong */
function ext_victim_missing(array $i): array
{
    if (!in_array((string)($i['category'] ?? ''), ext_injury_categories(), true)) return [];
    $m = [];
    if (empty($i['person_id'])) $m[] = 'Korban';
    if (trim((string)($i['incident_time'] ?? '')) === '') $m[] = 'Jam kejadian';
    if (trim((string)($i['injury_type'] ?? '')) === '') $m[] = 'Jenis luka';
    if (trim((string)($i['body_part'] ?? '')) === '') $m[] = 'Bagian tubuh';
    if (trim((string)($i['immediate_cause'] ?? '')) === '') $m[] = 'Penyebab langsung';
    if (!empty($i['person_id']) && ext_tenure($i) === null) $m[] = 'Masa kerja (tanggal bergabung karyawan belum diisi)';
    return $m;
}

/** Validasi saat laporan insiden disimpan (module.php): data korban wajib untuk kategori cedera */
function ext_incident_errors(array $d): array
{
    $e = []; $cat = (string)($d['category'] ?? '');
    if (in_array($cat, ext_injury_categories(), true)) {
        if (empty($d['person_id'])) $e['person_id'] = 'Korban wajib dipilih untuk insiden dengan cedera.';
        if (trim((string)($d['incident_time'] ?? '')) === '') $e['incident_time'] = 'Jam kejadian wajib diisi (dasar hitung mundur 2 x 24 jam).';
        if (trim((string)($d['injury_type'] ?? '')) === '') $e['injury_type'] = 'Jenis luka wajib diisi.';
        if (trim((string)($d['body_part'] ?? '')) === '') $e['body_part'] = 'Bagian tubuh yang cedera wajib diisi.';
        if (trim((string)($d['immediate_cause'] ?? '')) === '') $e['immediate_cause'] = 'Penyebab langsung wajib diisi.';
    }
    $o = (string)($d['outcome'] ?? ''); $od = trim((string)($d['outcome_date'] ?? ''));
    if (in_array($o, ['Sembuh', 'Cacat', 'Meninggal'], true) && $od === '') $e['outcome_date'] = 'Tanggal ' . strtolower($o) . ' wajib diisi (dasar laporan BPJS Tahap II).';
    if ($od !== '' && !in_array($o, ['Sembuh', 'Cacat', 'Meninggal'], true)) $e['outcome'] = 'Pilih hasil akhir (Sembuh / Cacat / Meninggal) untuk tanggal yang diisi.';
    if ($od !== '' && ($d['incident_date'] ?? '') !== '' && strtotime($od) < strtotime((string)$d['incident_date'])) $e['outcome_date'] = 'Tanggal hasil akhir tidak boleh sebelum tanggal kejadian.';
    if ($cat === 'Fatality' && $o !== '' && $o !== 'Meninggal') $e['outcome'] = 'Insiden berkategori Fatality hasil akhirnya harus Meninggal.';
    return $e;
}

// ---------------------------------------------------------------- simpan laporan

function ext_can_report(): bool { return can_write(); }

/** Catat / perbarui nomor dan tanggal laporan ke otoritas. Mengembalikan [berhasil, pesan] */
function ext_save(array $inc, array $in): array
{
    if (!ext_ensure_schema()) return [false, 'Tabel laporan eksternal belum ada. Jalankan migrate_lapor_eksternal.sql di phpMyAdmin.'];
    if (!ext_can_report()) return [false, 'Peran Anda tidak boleh mencatat laporan eksternal.'];
    $auth = (string)($in['authority'] ?? '');
    $req = ext_requirements($inc);
    if (!isset(EXT_AUTHORITIES[$auth])) return [false, 'Tujuan laporan tidak dikenal.'];
    if (!isset($req[$auth])) return [false, 'Laporan ke ' . EXT_AUTHORITIES[$auth] . ' tidak diwajibkan untuk insiden ini.'];
    if ($req[$auth]['deadline'] === null) return [false, 'Laporan Tahap II baru dapat dicatat setelah hasil akhir dan tanggalnya diisi pada laporan insiden.'];
    $no = trim((string)($in['report_no'] ?? ''));
    if ($no === '') return [false, 'Nomor laporan wajib diisi (nomor tanda terima dari Disnaker / BPJS).'];
    $at = strtotime(str_replace('T', ' ', trim((string)($in['reported_at'] ?? ''))));
    if (!$at) return [false, 'Tanggal dan jam laporan wajib diisi.'];
    if ($at > time() + 300) return [false, 'Tanggal laporan tidak boleh di masa depan.'];
    if ($req[$auth]['start'] && $at < $req[$auth]['start'] - 86400) return [false, 'Tanggal laporan lebih awal dari waktu kejadian / hasil akhir. Periksa kembali.'];
    $u = user(); $e = user_employee($u);
    $old = ext_reports((int)$inc['id'])[$auth] ?? null;
    db()->prepare('INSERT INTO incident_ext_reports (incident_id, authority, report_no, reported_at, channel, notes, reported_by_user_id, reported_by_name) VALUES (?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE report_no=VALUES(report_no), reported_at=VALUES(reported_at), channel=VALUES(channel), notes=VALUES(notes), reported_by_user_id=VALUES(reported_by_user_id), reported_by_name=VALUES(reported_by_name)')
        ->execute([(int)$inc['id'], $auth, mb_substr($no, 0, 120), date('Y-m-d H:i:s', $at), mb_substr(trim((string)($in['channel'] ?? '')), 0, 120) ?: null,
            trim((string)($in['notes'] ?? '')) ?: null, (int)$u['id'], (string)($e['name'] ?? $u['name'] ?? '')]);
    $st = ext_state($req[$auth], ['reported_at' => date('Y-m-d H:i:s', $at)]);
    audit_log($old ? 'update' : 'create', 'incident_ext_reports', (int)$inc['id'], (string)$inc['code'],
        ($old ? 'Laporan eksternal DIPERBARUI: ' : 'Laporan eksternal dicatat: ') . EXT_AUTHORITIES[$auth] . ' no. ' . $no . ' (' . $st['label'] . ')');
    return [true, 'Laporan ke ' . EXT_AUTHORITIES[$auth] . ' dicatat: ' . $st['label'] . '.'];
}

// ---------------------------------------------------------------- daftar & ringkasan

/** Semua insiden yang punya kewajiban lapor eksternal, beserta status. Hanya yang belum selesai bila $onlyOpen. */
function ext_overview(bool $onlyOpen = false, int $limit = 300): array
{
    if (!ext_ensure_schema()) return [];
    $cats = array_unique(array_merge(ext_disnaker_categories(), ext_bpjs_categories()));
    $in = "'" . implode("','", array_map(fn($c) => str_replace("'", '', $c), $cats)) . "'";
    $s = db()->query("SELECT i.*, p.name AS person_name, p.join_date AS person_join FROM incidents i LEFT JOIN employees p ON p.id = i.person_id
        WHERE i.deleted_at IS NULL AND i.category IN ($in) ORDER BY i.incident_date DESC, i.id DESC LIMIT " . (int)$limit);
    $out = [];
    foreach ($s->fetchAll() as $i) {
        $req = ext_requirements($i); if (!$req) continue;
        $rep = ext_reports((int)$i['id']); $rows = []; $open = false;
        foreach ($req as $a => $rq) { $st = ext_state($rq, $rep[$a] ?? null); $rows[$a] = ['req' => $rq, 'rep' => $rep[$a] ?? null, 'st' => $st]; if ($st['open']) $open = true; }
        if ($onlyOpen && !$open) continue;
        $out[] = ['inc' => $i, 'rows' => $rows, 'open' => $open];
    }
    return $out;
}

/** [belum dilaporkan, di antaranya sudah terlambat] untuk banner dashboard */
function ext_summary(): array
{
    $open = 0; $late = 0;
    try { foreach (ext_overview(true, 200) as $o) foreach ($o['rows'] as $r) if ($r['st']['open']) { $open++; if ($r['st']['late']) $late++; } }
    catch (Throwable $e) { return [0, 0]; }
    return [$open, $late];
}

/** Panel hitung mundur + form catat laporan (halaman detail insiden). Mengembalikan HTML. */
function ext_panel_html(array $inc, string $self): string
{
    $req = ext_requirements($inc); $rep = ext_reports((int)$inc['id']);
    $cat = (string)($inc['category'] ?? '');
    ob_start(); ?>
<section class="card pad" id="lapor-eksternal">
  <h3>Pelaporan kecelakaan kerja eksternal</h3>
  <?php if (!$req): ?>
    <p class="muted">Kategori <b><?= e($cat ?: '—') ?></b> tidak termasuk kewajiban lapor ke Disnaker / BPJS Ketenagakerjaan menurut pengaturan aplikasi.</p>
  <?php else:
    $miss = ext_victim_missing($inc);
    if ($miss): ?><div class="alert red">Data korban belum lengkap untuk laporan eksternal: <?= e(implode(', ', $miss)) ?>. Lengkapi lewat tombol Ubah.</div><?php endif;
    [$ts, $approx] = ext_incident_ts($inc);
    if ($approx): ?><div class="alert red">Jam kejadian belum diisi. Hitung mundur memakai pukul 00.00 pada tanggal kejadian (perkiraan paling awal).</div><?php endif ?>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Tujuan</th><th>Batas waktu</th><th>Status</th><th>No. laporan</th><th>Tanggal laporan</th></tr></thead><tbody>
    <?php foreach ($req as $a => $rq): $st = ext_state($rq, $rep[$a] ?? null); $rp = $rep[$a] ?? null; ?>
      <tr><td><b><?= e(EXT_AUTHORITIES[$a]) ?></b><small class="muted" style="display:block"><?= e($rq['basis']) ?></small></td>
        <td><?php if ($rq['deadline']): ?><?= e(fdate(date('Y-m-d', $rq['deadline']))) ?> <?= e(date('H.i', $rq['deadline'])) ?><?= $rq['approx'] ? ' <small class="muted">(perkiraan)</small>' : '' ?><?php else: ?><span class="muted">—</span><?php endif ?></td>
        <td><span class="badge b-<?= e($st['tone']) ?>"<?= ($st['sec'] !== null && $st['open']) ? ' data-ext-deadline="' . (int)$rq['deadline'] . '"' : '' ?>><?= e($st['label']) ?></span><?php if ($rq['wait']): ?><small class="muted" style="display:block;max-width:300px"><?= e($rq['wait']) ?></small><?php endif ?></td>
        <td class="mono"><?= $rp ? e($rp['report_no']) : '<span class="muted">—</span>' ?></td>
        <td><?= $rp ? e(fdate($rp['reported_at'])) . ' ' . e(date('H.i', strtotime($rp['reported_at']))) . '<small class="muted" style="display:block">' . e((string)$rp['reported_by_name']) . '</small>' : '<span class="muted">—</span>' ?></td></tr>
    <?php endforeach ?></tbody></table></div>
    <?php $openAuth = array_filter(array_keys($req), fn($a) => $req[$a]['deadline'] !== null);
    if ($openAuth && ext_can_report()): ?>
    <h3 class="sub no-print">Catat laporan</h3>
    <form method="post" action="lapor_eksternal_save.php" class="form-grid no-print" autocomplete="off">
      <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="incident_id" value="<?= (int)$inc['id'] ?>"><input type="hidden" name="back" value="<?= e($self) ?>">
      <label><span>Tujuan laporan <em>*</em></span><select name="authority" required><?php foreach ($openAuth as $a): ?><option value="<?= e($a) ?>"><?= e(EXT_AUTHORITIES[$a]) ?></option><?php endforeach ?></select></label>
      <label><span>Nomor laporan / tanda terima <em>*</em></span><input type="text" name="report_no" maxlength="120" required></label>
      <label><span>Tanggal &amp; jam laporan <em>*</em></span><input type="datetime-local" name="reported_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required></label>
      <label><span>Cara penyampaian</span><input type="text" name="channel" maxlength="120" placeholder="mis. Online / datang langsung / surat"></label>
      <label class="full"><span>Catatan</span><textarea name="notes" rows="2"></textarea></label>
      <div class="full"><button class="btn primary" type="submit"><?= icon('check', 15) ?> Simpan laporan</button> <span class="muted" style="font-size:12px">Mencatat ulang tujuan yang sama memperbarui nomor dan tanggalnya (tercatat di Jejak Audit).</span></div>
    </form>
    <?php endif ?>
    <p class="muted" style="font-size:12px;margin-top:12px">Aplikasi ini mencatat dan mengingatkan; pelaporan dilakukan sendiri ke Disnaker setempat dan BPJS Ketenagakerjaan. Dasar: Permenaker 03/MEN/1998 (Disnaker), Permenaker 5/2021 jo. 1/2025 (BPJS). Periksa ulang peraturan terkini.</p>
  <?php endif ?>
</section>
<script>(function(){function f(s){s=Math.abs(s);var d=Math.floor(s/86400),h=Math.floor(s%86400/3600),m=Math.floor(s%3600/60),p=[];if(d)p.push(d+' hari');if(h||d)p.push(h+' jam');p.push(m+' menit');return p.join(' ');}
function t(){var n=Date.now()/1000;document.querySelectorAll('[data-ext-deadline]').forEach(function(el){var l=parseInt(el.getAttribute('data-ext-deadline'),10)-n;el.textContent=l<0?'TERLAMBAT '+f(l):'Sisa '+f(l);el.className='badge b-'+(l<0||l<43200?'red':(l<86400?'amber':'blue'));});}t();setInterval(t,30000);})();</script>
<?php return ob_get_clean();
}
