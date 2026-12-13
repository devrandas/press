<?php
/**
 * Laporan HSE Harian / Mingguan / Bulanan.
 *
 * Tidak ada tabel baru: semua angka dihitung langsung dari modul yang sudah ada
 * (insiden, PTW, inspeksi, temuan, CAPA, tanggap darurat, tamu, pelatihan, limbah, jam kerja).
 * Tiap bagian dibungkus try/catch, jadi tabel yang belum dimigrasi tidak membuat laporan gagal;
 * bagian itu ditandai 'err' dan ditampilkan sebagai "tidak tersedia".
 */

/** Periode: harian (tanggal), mingguan (Senin-Minggu dari tanggal), bulanan (YYYY-MM). Return [from, to, label, tipe]. */
function hse_period(string $type, string $value): array
{
    $type = in_array($type, ['daily', 'weekly', 'monthly'], true) ? $type : 'daily';
    if ($type === 'monthly') {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) $value = date('Y-m');
        $from = $value . '-01'; $to = date('Y-m-t', strtotime($from));
        return [$from, $to, hse_month_label($value), $type, $value];
    }
    $ts = strtotime($value);
    if (!$ts || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) { $value = date('Y-m-d'); $ts = strtotime($value); }
    if ($type === 'weekly') {
        $from = date('Y-m-d', strtotime('monday this week', $ts)); $to = date('Y-m-d', strtotime($from . ' +6 days'));
        return [$from, $to, hse_date_id($from) . ' s.d. ' . hse_date_id($to), $type, $value];
    }
    return [$value, $value, hse_date_id($value, true), $type, $value];
}

function hse_months(): array { return ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']; }
function hse_days(): array { return ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu']; }
function hse_month_label(string $ym): string { return hse_months()[(int)substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4); }
function hse_date_id(string $d, bool $withDay = false): string
{
    $t = strtotime($d); if (!$t) return $d;
    return ($withDay ? hse_days()[(int)date('w', $t)] . ', ' : '') . (int)date('j', $t) . ' ' . hse_months()[(int)date('n', $t)] . ' ' . date('Y', $t);
}

/** Periode pembanding (sebelumnya) dengan panjang yang sama */
function hse_prev(string $type, string $from): array
{
    if ($type === 'monthly') { $p = date('Y-m', strtotime($from . ' -1 month')); return [$p . '-01', date('Y-m-t', strtotime($p . '-01'))]; }
    $n = $type === 'weekly' ? 7 : 1;
    $f = date('Y-m-d', strtotime($from . " -$n days"));
    return [$f, date('Y-m-d', strtotime($f . ' +' . ($n - 1) . ' days'))];
}

function hse_all(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function hse_one(string $sql, array $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s->fetchColumn(); }
function hse_closed(): array { return ['Selesai', 'Ditutup', 'Closed', 'Dibatalkan', 'Ditolak']; }
function hse_in(array $a): string { return implode(',', array_fill(0, count($a), '?')); }

/** Satu bagian laporan; bila gagal, kembalikan ['err' => pesan] */
function hse_section(callable $fn): array
{
    try { return $fn(); }
    catch (Throwable $e) { error_log('QHSES hse_report: ' . $e->getMessage()); return ['err' => 'Data modul ini tidak tersedia (tabel belum dimigrasi).']; }
}

/** Kumpulkan seluruh data laporan untuk [from, to]; $site (baris hse_sites) menyaring data, null = semua site */
function hse_report_data(string $from, string $to, string $type = 'daily', ?array $site = null): array
{
    $today = date('Y-m-d'); $closed = hse_closed(); $inC = hse_in($closed);
    $D = ['from' => $from, 'to' => $to, 'type' => $type, 'site' => $site ? $site['name'] : null];
    [$pf, $pt] = hse_prev($type, $from);
    $sc = fn(string $alias = '', ?string $loc = null) => hse_scope($site, $alias, $loc);

    // ---------- Insiden & Near Miss
    $D['incident'] = hse_section(function () use ($from, $to, $pf, $pt, $sc) {
        [$w, $wp] = $sc('i', 'location');
        $rows = hse_all("SELECT i.code, i.incident_date, i.location, i.category, i.severity, i.lost_days, i.status, i.description, d.name AS dept
                FROM incidents i LEFT JOIN departments d ON d.id=i.department_id
                WHERE i.deleted_at IS NULL AND i.incident_date BETWEEN ? AND ?" . $w . " ORDER BY i.incident_date DESC, i.id DESC", array_merge([$from, $to], $wp));
        $cat = []; $sev = []; $lost = 0; $lti = 0; $nm = 0;
        foreach ($rows as $r) {
            $c = $r['category'] ?: 'Tanpa kategori'; $cat[$c] = ($cat[$c] ?? 0) + 1;
            $sv = $r['severity'] ?: '-'; $sev[$sv] = ($sev[$sv] ?? 0) + 1;
            $lost += (int)$r['lost_days']; if ((int)$r['lost_days'] > 0) $lti++;
            if (stripos((string)$r['category'], 'near') !== false) $nm++;
        }
        [$w2, $wp2] = $sc('', 'location');
        $prev = (int)hse_one("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND incident_date BETWEEN ? AND ?" . $w2, array_merge([$pf, $pt], $wp2));
        $open = (int)hse_one("SELECT COUNT(*) FROM incidents WHERE deleted_at IS NULL AND status NOT IN ('Ditutup','Selesai','Closed')" . $w2, $wp2);
        return ['rows' => $rows, 'total' => count($rows), 'cat' => $cat, 'sev' => $sev, 'lost_days' => $lost, 'lti' => $lti, 'near_miss' => $nm, 'prev' => $prev, 'open_all' => $open];
    });

    // ---------- Izin Kerja (PTW)
    $D['ptw'] = hse_section(function () use ($from, $to, $sc) {
        [$w, $wp] = $sc('p', 'location');
        $rows = hse_all("SELECT p.code, p.work_type, p.location, p.start_date, p.end_date, p.status, e.name AS requester
                FROM permits p LEFT JOIN employees e ON e.id=p.requester_id
                WHERE p.deleted_at IS NULL AND p.start_date <= ? AND COALESCE(p.end_date, p.start_date) >= ?" . $w . "
                ORDER BY p.start_date DESC, p.id DESC", array_merge([$to, $from], $wp));
        $type = []; $st = [];
        foreach ($rows as $r) { $t = $r['work_type'] ?: '-'; $type[$t] = ($type[$t] ?? 0) + 1; $x = $r['status'] ?: '-'; $st[$x] = ($st[$x] ?? 0) + 1; }
        $high = 0; foreach ($rows as $r) if (preg_match('/panas|ketinggian|ruang terbatas|listrik|loto|angkat|galian/i', (string)$r['work_type'])) $high++;
        [$w2, $wp2] = $sc('', 'location');
        $new = (int)hse_one("SELECT COUNT(*) FROM permits WHERE deleted_at IS NULL AND start_date BETWEEN ? AND ?" . $w2, array_merge([$from, $to], $wp2));
        $gas = 0; try { $gas = (int)hse_one("SELECT COUNT(*) FROM ptw_gas_tests g JOIN permits p ON p.id=g.permit_id WHERE DATE(g.created_at) BETWEEN ? AND ?" . $w, array_merge([$from, $to], $wp)); } catch (Throwable $e) { }
        return ['rows' => $rows, 'total' => count($rows), 'type' => $type, 'status' => $st, 'high_risk' => $high, 'started' => $new, 'gas_tests' => $gas];
    });

    // ---------- Inspeksi
    $site_kw = fn($sc) => $site ? hse_loc_where('q.location', hse_site_keywords($site)) : ['', []];
    $D['inspection'] = hse_section(function () use ($from, $to, $sc, $site_kw) {
        [$w, $wp] = $sc('', 'location');
        $rows = hse_all("SELECT code, inspect_date, type, location, score, status FROM inspections WHERE deleted_at IS NULL AND inspect_date BETWEEN ? AND ?" . $w . " ORDER BY inspect_date DESC, id DESC", array_merge([$from, $to], $wp));
        $scores = array_values(array_filter(array_map(fn($r) => $r['score'] !== null ? (int)$r['score'] : null, $rows), fn($x) => $x !== null));
        $asset = ['total' => 0, 'fail' => 0]; $assetRows = [];
        try {   // inspeksi aset: aset tidak punya site; ikut disaring lewat lokasi aset bila site dipilih
            [$aw, $awp] = $site_kw($sc);
            $assetRows = hse_all("SELECT a.code, a.inspect_date, a.template_name, a.result, a.score, q.name AS asset
                FROM asset_inspections a LEFT JOIN equipment q ON q.id=a.equipment_id
                WHERE a.deleted_at IS NULL AND a.status <> 'Draft' AND a.inspect_date BETWEEN ? AND ?" . $aw . " ORDER BY a.inspect_date DESC, a.id DESC", array_merge([$from, $to], $awp));
            $asset['total'] = count($assetRows);
            foreach ($assetRows as $r) if (preg_match('/tidak|gagal|fail|ditolak/i', (string)$r['result'])) $asset['fail']++;
        } catch (Throwable $e) { }
        return ['rows' => $rows, 'total' => count($rows), 'avg' => $scores ? round(array_sum($scores) / count($scores), 1) : null, 'asset' => $asset, 'asset_rows' => $assetRows];
    });

    // ---------- Temuan & CAPA
    $D['capa'] = hse_section(function () use ($from, $to, $today, $closed, $inC, $sc) {
        [$w, $wp] = $sc('c');
        $opened = (int)hse_one("SELECT COUNT(*) FROM capa c WHERE c.deleted_at IS NULL AND DATE(c.created_at) BETWEEN ? AND ?" . $w, array_merge([$from, $to], $wp));
        $done = (int)hse_one("SELECT COUNT(*) FROM capa c WHERE c.deleted_at IS NULL AND c.completed_date BETWEEN ? AND ?" . $w, array_merge([$from, $to], $wp));
        $openAll = (int)hse_one("SELECT COUNT(*) FROM capa c WHERE c.deleted_at IS NULL AND c.status NOT IN ($inC)" . $w, array_merge($closed, $wp));
        $overdue = hse_all("SELECT c.code, c.action, c.due_date, c.status, e.name AS pic FROM capa c LEFT JOIN employees e ON e.id=c.pic_id
                WHERE c.deleted_at IS NULL AND c.status NOT IN ($inC) AND c.due_date IS NOT NULL AND c.due_date < ?" . $w . " ORDER BY c.due_date LIMIT 15", array_merge($closed, [$today], $wp));
        $f = ['opened' => 0, 'open_all' => 0, 'overdue' => 0];
        try {
            $fc = ['Closed', 'Selesai', 'Ditutup']; $inF = hse_in($fc); [$fw, $fwp] = $sc('f');
            $f['opened'] = (int)hse_one("SELECT COUNT(*) FROM findings f WHERE f.deleted_at IS NULL AND DATE(f.created_at) BETWEEN ? AND ?" . $fw, array_merge([$from, $to], $fwp));
            $f['open_all'] = (int)hse_one("SELECT COUNT(*) FROM findings f WHERE f.deleted_at IS NULL AND f.status NOT IN ($inF)" . $fw, array_merge($fc, $fwp));
            $f['overdue'] = (int)hse_one("SELECT COUNT(*) FROM findings f WHERE f.deleted_at IS NULL AND f.status NOT IN ($inF) AND f.due_date IS NOT NULL AND f.due_date < ?" . $fw, array_merge($fc, [$today], $fwp));
        } catch (Throwable $e) { }
        return ['opened' => $opened, 'done' => $done, 'open_all' => $openAll, 'overdue_rows' => $overdue, 'overdue' => count($overdue), 'finding' => $f];
    });

    // ---------- Tanggap darurat
    $D['drill'] = hse_section(function () use ($from, $to, $sc) {
        [$w, $wp] = $sc('d');
        $rows = hse_all("SELECT d.drill_date, d.drill_type, d.participants, d.response_time, d.result FROM drills d WHERE d.deleted_at IS NULL AND d.drill_date BETWEEN ? AND ?" . $w . " ORDER BY d.drill_date DESC", array_merge([$from, $to], $wp));
        return ['rows' => $rows, 'total' => count($rows), 'participants' => array_sum(array_map(fn($r) => (int)$r['participants'], $rows))];
    });

    // ---------- Tamu & kontraktor (induksi)
    $D['visit'] = hse_section(function () use ($from, $to, $sc) {
        [$w, $wp] = $sc('v');
        $rows = hse_all("SELECT v.visitor_name, v.company, v.purpose, v.area_risk, v.visit_date, v.induction_status, v.status FROM visits v WHERE v.deleted_at IS NULL AND v.visit_date BETWEEN ? AND ?" . $w . " ORDER BY v.visit_date DESC, v.id DESC", array_merge([$from, $to], $wp));
        $ind = 0; foreach ($rows as $r) if (($r['induction_status'] ?? '') === 'Lulus' || ($r['induction_status'] ?? '') === 'Sudah') $ind++;
        $onsite = (int)hse_one("SELECT COUNT(*) FROM visits v WHERE v.deleted_at IS NULL AND v.on_site=1" . $w, $wp);
        return ['rows' => $rows, 'total' => count($rows), 'inducted' => $ind, 'no_induction' => count($rows) - $ind, 'on_site' => $onsite];
    });

    // ---------- Pelatihan
    $D['training'] = hse_section(function () use ($from, $to, $sc) {
        [$w, $wp] = $sc('r');
        $rows = hse_all("SELECT t.title, r.training_date, r.result, e.name AS employee FROM training_records r
                LEFT JOIN trainings t ON t.id=r.training_id LEFT JOIN employees e ON e.id=r.employee_id
                WHERE r.deleted_at IS NULL AND r.training_date BETWEEN ? AND ?" . $w . " ORDER BY r.training_date DESC", array_merge([$from, $to], $wp));
        $by = []; foreach ($rows as $r) { $k = $r['title'] ?: '-'; $by[$k] = ($by[$k] ?? 0) + 1; }
        arsort($by);
        return ['total' => count($rows), 'by' => $by, 'rows' => $rows];
    });

    // ---------- Limbah
    $D['waste'] = hse_section(function () use ($from, $to, $sc) {
        [$w, $wp] = $sc('w');
        $rows = hse_all("SELECT w.category, w.unit, SUM(w.quantity) q, COUNT(*) n FROM waste w WHERE w.deleted_at IS NULL AND w.waste_date BETWEEN ? AND ?" . $w . " GROUP BY w.category, w.unit ORDER BY w.category", array_merge([$from, $to], $wp));
        return ['rows' => $rows];
    });

    // ---------- Jam kerja & indikator (bulan dari tanggal akhir; bila site dipilih, hanya jam kerja site itu)
    $D['stats'] = hse_section(function () use ($to, $sc) {
        $ym = substr($to, 0, 7);
        [$mw, $mwp] = $sc('m');
        $m = hse_all("SELECT SUM(m.workers) workers, SUM(m.man_hours) man_hours, COUNT(*) n FROM manhours m WHERE m.period = ? AND m.deleted_at IS NULL" . $mw, array_merge([$ym], $mwp))[0];
        $mh = $m['n'] ? (int)$m['man_hours'] : null; $workers = $m['n'] ? (int)$m['workers'] : null;
        $lti = 0; $lostDays = 0; [$iw, $iwp] = $sc('', 'location');
        if ($mh) {
            $r = hse_all("SELECT COUNT(CASE WHEN lost_days>0 THEN 1 END) lti, COALESCE(SUM(lost_days),0) ld FROM incidents WHERE deleted_at IS NULL AND incident_date BETWEEN ? AND ?" . $iw, array_merge([$ym . '-01', date('Y-m-t', strtotime($ym . '-01'))], $iwp))[0];
            $lti = (int)$r['lti']; $lostDays = (int)$r['ld'];
        }
        $last = hse_one("SELECT MAX(incident_date) FROM incidents WHERE deleted_at IS NULL AND lost_days > 0 AND incident_date <= ?" . $iw, array_merge([$to], $iwp));
        $safeDays = $last ? (int)floor((strtotime($to) - strtotime($last)) / 86400) : null;
        return ['period' => $ym, 'man_hours' => $mh, 'workers' => $workers, 'lti' => $lti,
            'ltifr' => $mh ? round($lti * 1000000 / $mh, 2) : null, 'sr' => $mh ? round($lostDays * 1000000 / $mh, 2) : null,
            'last_lti' => $last, 'safe_days' => $safeDays];
    });

    return $D;
}

/** Ringkasan 1 kalimat tiap KPI untuk kartu atas */
function hse_kpis(array $D): array
{
    $g = fn($sec, $k, $def = 0) => isset($D[$sec]['err']) ? null : ($D[$sec][$k] ?? $def);
    return [
        ['Insiden & near miss', $g('incident', 'total'), ($g('incident', 'near_miss') ?? 0) . ' near miss · ' . ($g('incident', 'lost_days') ?? 0) . ' hari hilang', ($g('incident', 'lti') ?? 0) > 0],
        ['PTW aktif', $g('ptw', 'total'), ($g('ptw', 'high_risk') ?? 0) . ' kerja berisiko tinggi', false],
        ['Inspeksi', $g('inspection', 'total'), 'skor rata-rata ' . ($g('inspection', 'avg') ?? '-'), false],
        ['CAPA terlambat', $g('capa', 'overdue'), ($g('capa', 'open_all') ?? 0) . ' CAPA masih terbuka', ($g('capa', 'overdue') ?? 0) > 0],
        ['Tamu / kontraktor', $g('visit', 'total'), ($g('visit', 'no_induction') ?? 0) . ' belum induksi', ($g('visit', 'no_induction') ?? 0) > 0],
        ['Pelatihan', $g('training', 'total'), 'peserta tercatat', false],
        ['Simulasi darurat', $g('drill', 'total'), ($g('drill', 'participants') ?? 0) . ' peserta', false],
        ['Hari tanpa LTI', $g('stats', 'safe_days', null), $g('stats', 'last_lti', null) ? 'LTI terakhir ' . hse_date_id($D['stats']['last_lti']) : 'belum ada LTI tercatat', false],
    ];
}
