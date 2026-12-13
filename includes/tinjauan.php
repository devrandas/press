<?php
/**
 * Tinjauan Manajemen (ISO 9001 / 14001 / 45001 klausul 9.3, SMK3): bahan tinjauan, alur status, pengesahan, tindak lanjut.
 *
 * Alur: Direncanakan -> Dilaksanakan -> Disahkan
 *  - Direncanakan : bahan dihitung langsung dari data terkini (pratinjau); header dan masukan naratif dapat diubah.
 *  - Dilaksanakan : bahan DIBEKUKAN (snapshot JSON) agar laporan tetap sama walau data berubah kemudian.
 *                   Syarat: tanggal tinjauan, peserta, kesimpulan, dan minimal satu keputusan terisi.
 *  - Disahkan     : admin / HSE manager mengonfirmasi dengan password (+2FA). Isi terkunci dan dikunci dengan HMAC (APP_KEY);
 *                   bila isi atau keputusan berubah setelahnya (mis. lewat database), halaman menampilkan peringatan merah.
 * Data dari modul lain hanya DIBACA di sini, tidak pernah diubah.
 */

function tm_can_approve(): bool { return in_array(user()['role'] ?? '', ['admin', 'hse_manager'], true); }
function tm_allow_self_approve(): bool { return env('TM_ALLOW_SELF_APPROVE', '0') === '1'; }
function tm_valid_date(?string $d): bool { return $d !== null && $d !== '' && (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false && date('Y-m-d', strtotime($d)) === $d; }

// ---------------------------------------------------------------- bahan tinjauan (paket data)

/** Tindak lanjut sebuah tinjauan beserta nama PIC */
function tm_actions(int $reviewId): array
{
    $s = db()->prepare('SELECT a.*, e.name AS pic_name, c.code AS capa_code FROM review_actions a
        LEFT JOIN employees e ON e.id = a.pic_id AND e.deleted_at IS NULL
        LEFT JOIN capa c ON c.id = a.capa_id AND c.deleted_at IS NULL
        WHERE a.review_id = ? AND a.deleted_at IS NULL ORDER BY a.id');
    $s->execute([$reviewId]);
    return $s->fetchAll();
}

/** Tinjauan terakhir yang sudah dilaksanakan sebelum tanggal acuan (bahan "tindak lanjut tinjauan sebelumnya") */
function tm_previous(?int $exceptId, string $refDate): ?array
{
    $s = db()->prepare("SELECT * FROM management_reviews WHERE deleted_at IS NULL AND status IN ('Dilaksanakan','Disahkan') AND id <> ? AND COALESCE(review_date, period_end) < ? ORDER BY COALESCE(review_date, period_end) DESC, id DESC LIMIT 1");
    $s->execute([(int)$exceptId, $refDate]);
    return $s->fetch() ?: null;
}

/**
 * Susun seluruh bahan tinjauan untuk satu periode. Hasilnya larik murni (aman di-JSON-kan sebagai snapshot).
 * Setiap bagian dibungkus try / catch: modul opsional yang tabelnya belum ada tidak menggagalkan laporan (bagian itu null).
 */
function tm_package(int $year, string $start, string $end, ?int $reviewId = null): array
{
    $today = date('Y-m-d');
    $asOf = $end < $today ? $end : $today;
    if ($asOf < $start) $asOf = $start;
    $p = ['generated_at' => date('Y-m-d H:i:s'), 'year' => $year, 'start' => $start, 'end' => $end, 'as_of' => $asOf, 'company' => brand_company(), 'errors' => []];
    $pdo = db();
    $sec = function (string $name, callable $fn) use (&$p): void {
        try { $p[$name] = $fn(); }
        catch (Throwable $e) { $p[$name] = null; $p['errors'][] = $name; error_log('QHSES tm_package ' . $name . ': ' . $e->getMessage()); }
    };
    $one = function (string $sql, array $a = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($a); return $s->fetchColumn(); };
    $all = function (string $sql, array $a = []) use ($pdo): array { $s = $pdo->prepare($sql); $s->execute($a); return $s->fetchAll(); };

    $sec('scorecard', fn() => sasaran_scorecard($year, $asOf));

    $sec('safety', function () use ($start, $asOf, $year, $one, $all) {
        $mh = sasaran_manhours($start, $asOf);
        $lti = sasaran_inc_count($start, $asOf, k3_lti_sql());
        $rec = sasaran_inc_count($start, $asOf, k3_recordable_sql());
        $dang = sasaran_inc_count($start, $asOf, "category='Dangerous Occurrence'");
        $ld = (float)$one("SELECT COALESCE(SUM(lost_days),0) FROM incidents WHERE deleted_at IS NULL AND incident_date BETWEEN ? AND ?", [$start, $asOf]);
        $last = $one("SELECT MAX(incident_date) FROM incidents WHERE deleted_at IS NULL AND " . k3_lti_sql() . " AND incident_date <= ?", [$asOf]);
        $byCat = []; foreach ($all("SELECT category, COUNT(*) n FROM incidents WHERE deleted_at IS NULL AND incident_date BETWEEN ? AND ? GROUP BY category ORDER BY n DESC", [$start, $asOf]) as $r) $byCat[(string)$r['category']] = (int)$r['n'];
        $bySev = []; foreach ($all("SELECT severity, COUNT(*) n FROM incidents WHERE deleted_at IS NULL AND incident_date BETWEEN ? AND ? GROUP BY severity ORDER BY n DESC", [$start, $asOf]) as $r) $bySev[(string)$r['severity']] = (int)$r['n'];
        $byDept = []; foreach ($all("SELECT COALESCE(d.name,'Tanpa departemen') nm, COUNT(*) n FROM incidents i LEFT JOIN departments d ON d.id=i.department_id WHERE i.deleted_at IS NULL AND i.incident_date BETWEEN ? AND ? GROUP BY nm ORDER BY n DESC LIMIT 6", [$start, $asOf]) as $r) $byDept[(string)$r['nm']] = (int)$r['n'];
        $lastM = (int)substr($asOf, 0, 4) === $year ? (int)substr($asOf, 5, 2) : 12;
        $labels = []; $tot = []; $ltim = [];
        $mm = []; foreach ($all("SELECT MONTH(incident_date) m, COUNT(*) n, COALESCE(SUM(" . k3_lti_sql() . "),0) l FROM incidents WHERE deleted_at IS NULL AND YEAR(incident_date)=? AND incident_date <= ? GROUP BY m", [$year, $asOf]) as $r) $mm[(int)$r['m']] = $r;
        for ($m = 1; $m <= $lastM; $m++) { $labels[] = BULAN[$m]; $tot[] = (int)($mm[$m]['n'] ?? 0); $ltim[] = (int)($mm[$m]['l'] ?? 0); }
        return [
            'manhours' => $mh, 'incidents' => sasaran_inc_count($start, $asOf), 'near_miss' => sasaran_inc_count($start, $asOf, "category='Near Miss'"),
            'lti' => $lti, 'recordable' => $rec, 'lost_days' => $ld,
            'ltifr' => k3_rate($lti, $mh), 'trir' => k3_rate($rec, $mh), 'severity' => k3_rate($ld, $mh, 1), 'dangerous' => $dang, 'rate_base' => K3_RATE_BASE,
            'last_lti' => $last ?: null, 'safe_days' => $last ? (int)floor((strtotime($asOf) - strtotime((string)$last)) / 86400) : null,
            'by_category' => $byCat, 'by_severity' => $bySev, 'by_dept' => $byDept, 'labels' => $labels, 'monthly_total' => $tot, 'monthly_lti' => $ltim,
        ];
    });

    $sec('capa', function () use ($start, $end, $asOf, $one) {
        $r = db()->prepare("SELECT COUNT(*), COALESCE(SUM(status='Selesai'),0) FROM capa WHERE deleted_at IS NULL AND due_date BETWEEN ? AND ?");
        $r->execute([$start, $end]); [$due, $done] = $r->fetch(PDO::FETCH_NUM);
        [$cn, $cok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(completed_date <= due_date),0) FROM capa WHERE deleted_at IS NULL AND completed_date IS NOT NULL AND completed_date BETWEEN ? AND ?", [$start, $asOf]);
        return [
            'due' => (int)$due, 'done' => (int)$done, 'closure_pct' => sasaran_pct($due, $done),
            'open_all' => (int)$one("SELECT COUNT(*) FROM capa WHERE deleted_at IS NULL AND status <> 'Selesai'"),
            'late_open' => (int)$one("SELECT COUNT(*) FROM capa WHERE deleted_at IS NULL AND status <> 'Selesai' AND due_date < ?", [$asOf]),
            'completed' => (int)$cn, 'ontime_pct' => sasaran_pct($cn, $cok),
        ];
    });

    $sec('risk', function () use ($all) {
        $lv = ['Rendah' => 0, 'Sedang' => 0, 'Tinggi' => 0, 'Ekstrem' => 0];
        foreach ($all("SELECT " . hira_cur_level_sql() . " AS cur_level, COUNT(*) n FROM hira WHERE deleted_at IS NULL AND status <> 'Ditutup' GROUP BY cur_level") as $r) if (isset($lv[$r['cur_level']])) $lv[$r['cur_level']] = (int)$r['n'];
        $top = $all("SELECT code, activity, hazard, " . hira_cur_level_sql() . " AS risk_level, " . hira_cur_score_sql() . " AS risk_score, status FROM hira WHERE deleted_at IS NULL AND status <> 'Ditutup' AND " . hira_cur_level_sql() . " IN ('Tinggi','Ekstrem') ORDER BY " . hira_cur_score_sql() . " DESC, id LIMIT 5");
        return ['levels' => $lv, 'high_open' => $lv['Tinggi'] + $lv['Ekstrem'], 'top' => $top];
    });

    $sec('compliance', function () use ($start, $end, $asOf, $all, $one) {
        $reg = ['Patuh' => 0, 'Sebagian' => 0, 'Tidak Patuh' => 0];
        foreach ($all("SELECT compliance, COUNT(*) n FROM regulations WHERE deleted_at IS NULL" . rg_live_where() . " GROUP BY compliance") as $r) if (isset($reg[$r['compliance']])) $reg[$r['compliance']] = (int)$r['n'];
        $find = [];
        foreach ($all("SELECT grade, COUNT(*) n, COALESCE(SUM(status <> 'Selesai'),0) open FROM findings WHERE deleted_at IS NULL GROUP BY grade") as $r) $find[(string)$r['grade']] = ['total' => (int)$r['n'], 'open' => (int)$r['open']];
        [$en, $eok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(result='Memenuhi'),0) FROM env_monitoring WHERE deleted_at IS NULL AND sample_date BETWEEN ? AND ?", [$start, $asOf]);
        [$xn, $xok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(result='Memenuhi'),0) FROM exposure WHERE deleted_at IS NULL AND measure_date BETWEEN ? AND ?", [$start, $asOf]);
        [$mn, $mok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(result LIKE 'Fit%'),0) FROM mcu WHERE deleted_at IS NULL AND exam_date BETWEEN ? AND ?", [$start, $asOf]);
        return [
            'regulations' => $reg, 'audits' => sasaran_count('audits', 'audit_date', $start, $asOf), 'audits_done' => sasaran_count('audits', 'audit_date', $start, $asOf, "status='Selesai'"),
            'findings' => $find, 'findings_late' => (int)$one("SELECT COUNT(*) FROM findings WHERE deleted_at IS NULL AND status <> 'Selesai' AND due_date < ?", [$asOf]),
            'env' => ['n' => (int)$en, 'pct' => sasaran_pct($en, $eok)], 'exposure' => ['n' => (int)$xn, 'pct' => sasaran_pct($xn, $xok)], 'mcu' => ['n' => (int)$mn, 'pct' => sasaran_pct($mn, $mok)],
        ];
    });

    $sec('people', function () use ($start, $asOf, $all) {
        [$tn, $tok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(result='Lulus'),0) FROM training_records WHERE deleted_at IS NULL AND training_date BETWEEN ? AND ?", [$start, $asOf]);
        [$vn, $vok] = sasaran_q("SELECT COUNT(*), COALESCE(SUM(result='Lulus' AND (expiry_date IS NULL OR expiry_date >= CURDATE())),0) FROM training_records WHERE deleted_at IS NULL");
        $ins = db()->prepare("SELECT COUNT(*), AVG(score) FROM inspections WHERE deleted_at IS NULL AND inspect_date BETWEEN ? AND ?"); $ins->execute([$start, $asOf]); [$in, $ia] = $ins->fetch(PDO::FETCH_NUM);
        $dr = []; foreach ($all("SELECT result, COUNT(*) n FROM drills WHERE deleted_at IS NULL AND drill_date BETWEEN ? AND ? GROUP BY result", [$start, $asOf]) as $r) $dr[(string)($r['result'] ?: 'Belum dinilai')] = (int)$r['n'];
        return [
            'training_records' => (int)$tn, 'training_pass_pct' => sasaran_pct($tn, $tok), 'cert_valid_pct' => sasaran_pct($vn, $vok),
            'inspections' => (int)$in, 'inspection_avg' => (int)$in > 0 && $ia !== null ? round((float)$ia, 1) : null, 'drills' => array_sum($dr), 'drill_results' => $dr,
        ];
    });

    $sec('quality', function () use ($start, $end, $asOf, $one, $all) {
        if (!mutu_ensure_schema()) return null;
        $ncr = ['opened' => sasaran_count('ncr', 'ncr_date', $start, $asOf), 'closed' => sasaran_count('ncr', 'ncr_date', $start, $asOf, "status='Ditutup'"),
            'open_all' => (int)$one("SELECT COUNT(*) FROM ncr WHERE deleted_at IS NULL AND status <> 'Ditutup'"),
            'late' => (int)$one("SELECT COUNT(*) FROM ncr WHERE deleted_at IS NULL AND status <> 'Ditutup' AND due_date < ?", [$asOf]), 'by_severity' => []];
        foreach ($all("SELECT severity, COUNT(*) n FROM ncr WHERE deleted_at IS NULL AND ncr_date BETWEEN ? AND ? GROUP BY severity", [$start, $asOf]) as $r) $ncr['by_severity'][(string)$r['severity']] = (int)$r['n'];
        $sat = []; foreach ($all("SELECT satisfaction, COUNT(*) n FROM complaints WHERE deleted_at IS NULL AND received_date BETWEEN ? AND ? AND satisfaction IS NOT NULL AND satisfaction <> '' GROUP BY satisfaction", [$start, $asOf]) as $r) $sat[(string)$r['satisfaction']] = (int)$r['n'];
        $cmp = ['received' => sasaran_count('complaints', 'received_date', $start, $asOf), 'closed' => sasaran_count('complaints', 'received_date', $start, $asOf, "status='Ditutup'"),
            'open_all' => (int)$one("SELECT COUNT(*) FROM complaints WHERE deleted_at IS NULL AND status <> 'Ditutup'"),
            'late' => (int)$one("SELECT COUNT(*) FROM complaints WHERE deleted_at IS NULL AND status <> 'Ditutup' AND first_response_date IS NULL AND response_due < ?", [$asOf]), 'satisfaction' => $sat];
        $cal = []; foreach ($all("SELECT COALESCE(cal_status,'Belum Dikalibrasi') s, COUNT(*) n FROM measuring_instruments WHERE deleted_at IS NULL GROUP BY s") as $r) $cal[(string)$r['s']] = (int)$r['n'];
        $sup = db()->query("SELECT COUNT(*), AVG(last_score), COALESCE(SUM(last_result IN ('Bersyarat','Tidak Lulus')),0) FROM suppliers WHERE deleted_at IS NULL AND status <> 'Dicoret'")->fetch(PDO::FETCH_NUM);
        return ['ncr' => $ncr, 'complaints' => $cmp, 'calibration' => $cal,
            'suppliers' => ['total' => (int)$sup[0], 'avg' => $sup[1] === null ? null : round((float)$sup[1], 1), 'conditional' => (int)$sup[2]]];
    });

    $sec('contractors', function () use ($start, $asOf, $one) {
        if (!kont_ready()) return null;
        $k = kont_stats();
        return ['active' => $k['ctr_total'], 'allowed' => $k['ctr_ok'], 'blocked' => $k['ctr_block'], 'docs_bad' => $k['docs_bad'], 'cert_bad' => $k['cert_bad'],
            'workers' => (int)$one("SELECT COUNT(*) FROM contractor_workers WHERE deleted_at IS NULL AND status='Aktif'"),
            'visits' => sasaran_count('visits', 'visit_date', $start, $asOf)];
    });

    $sec('documents', fn() => doc_stats());

    $sec('previous', function () use ($reviewId, $end) {
        $prev = tm_previous($reviewId, $end);
        if (!$prev) return null;
        $acts = array_values(array_filter(tm_actions((int)$prev['id']), fn($a) => $a['status'] !== 'Dibatalkan'));
        $rows = []; $done = 0; $late = 0; $today = date('Y-m-d');
        foreach ($acts as $a) {
            $isDone = $a['status'] === 'Selesai'; if ($isDone) $done++;
            $isLate = !$isDone && !empty($a['due_date']) && $a['due_date'] < $today; if ($isLate) $late++;
            $rows[] = ['code' => $a['code'], 'decision' => $a['decision'], 'category' => $a['category'], 'pic' => $a['pic_name'], 'due' => $a['due_date'], 'status' => $isLate ? 'Terlambat' : $a['status'], 'completed' => $a['completed_date']];
        }
        return ['code' => $prev['code'], 'title' => $prev['title'], 'date' => $prev['review_date'] ?: $prev['period_end'], 'total' => count($rows), 'done' => $done, 'late' => $late, 'open' => count($rows) - $done, 'rows' => $rows];
    });

    $p['attention'] = tm_attention($p);
    return $p;
}

/** Daftar hal yang perlu perhatian direksi, diturunkan dari paket data (tanpa kueri) */
function tm_attention(array $p): array
{
    $a = [];
    if (!empty($p['scorecard']['rows'])) {
        $bad = array_values(array_filter($p['scorecard']['rows'], fn($r) => $r['status'] === 'Tidak Tercapai'));
        foreach (array_slice($bad, 0, 6) as $r)
            $a[] = ['lvl' => 'red', 'text' => 'Sasaran belum tercapai: ' . $r['title'] . ' (capaian ' . sasaran_fmt($r['actual'], $r['unit']) . ' vs target ' . ($r['dir'] === 'low' ? '<= ' : '>= ') . sasaran_fmt($r['target'], $r['unit']) . ')', 'href' => 'sasaran_view.php?id=' . (int)$r['id']];
        if (count($bad) > 6) $a[] = ['lvl' => 'red', 'text' => (count($bad) - 6) . ' sasaran lain juga belum tercapai', 'href' => 'sasaran_capaian.php?y=' . (int)$p['year']];
        $warn = count(array_filter($p['scorecard']['rows'], fn($r) => $r['status'] === 'Perlu Perhatian'));
        if ($warn) $a[] = ['lvl' => 'amber', 'text' => $warn . ' sasaran berstatus Perlu Perhatian (mendekati batas target)', 'href' => 'sasaran_capaian.php?y=' . (int)$p['year']];
    }
    $s = $p['safety'] ?? null;
    if ($s) {
        if ($s['lti'] > 0) $a[] = ['lvl' => 'red', 'text' => $s['lti'] . ' kasus Lost Time Injury pada periode' . ($s['ltifr'] !== null ? ' (LTIFR ' . sasaran_fmt((float)$s['ltifr']) . ')' : ''), 'href' => 'module.php?m=incidents'];
        if ($s['manhours'] <= 0) $a[] = ['lvl' => 'amber', 'text' => 'Jam kerja periode ini belum diisi: LTIFR / TRIR belum dapat dihitung', 'href' => 'module.php?m=manhours'];
    }
    $c = $p['capa'] ?? null;
    if ($c && $c['late_open'] > 0) $a[] = ['lvl' => 'red', 'text' => $c['late_open'] . ' CAPA terbuka sudah melewati target penyelesaian', 'href' => 'module.php?m=capa'];
    $r = $p['risk'] ?? null;
    if ($r && $r['high_open'] > 0) $a[] = ['lvl' => 'amber', 'text' => $r['high_open'] . ' risiko Tinggi / Ekstrem masih aktif (butuh pengendalian)', 'href' => 'module.php?m=hira'];
    $k = $p['compliance'] ?? null;
    if ($k) {
        if ($k['findings_late'] > 0) $a[] = ['lvl' => 'red', 'text' => $k['findings_late'] . ' temuan audit terbuka melewati target', 'href' => 'module.php?m=findings'];
        $mj = $k['findings']['Major NC']['open'] ?? 0;
        if ($mj > 0) $a[] = ['lvl' => 'red', 'text' => $mj . ' temuan Major NC belum ditutup', 'href' => 'module.php?m=findings'];
        $tp = $k['regulations']['Tidak Patuh'] ?? 0;
        if ($tp > 0) $a[] = ['lvl' => 'red', 'text' => $tp . ' regulasi berstatus Tidak Patuh', 'href' => 'module.php?m=regulations'];
        if (rg_ensure_schema()) {   // ISO 45001 9.3.2: pemenuhan persyaratan hukum menjadi masukan tinjauan manajemen
            $rs = rg_stats();
            if (($rs['overdue'] ?? 0) + ($rs['never'] ?? 0) > 0) $a[] = ['lvl' => 'amber', 'text' => (($rs['overdue'] ?? 0) + ($rs['never'] ?? 0)) . ' kewajiban hukum belum dievaluasi atau evaluasinya terlambat (cakupan evaluasi ' . ($rs['pct_eval'] ?? 0) . '%)', 'href' => 'regulasi.php#tindakan'];
        }
    }
    $q = $p['quality'] ?? null;
    if ($q) {
        if ($q['ncr']['late'] > 0) $a[] = ['lvl' => 'red', 'text' => $q['ncr']['late'] . ' NCR melewati target penyelesaian', 'href' => 'module.php?m=ncr'];
        if ($q['complaints']['late'] > 0) $a[] = ['lvl' => 'red', 'text' => $q['complaints']['late'] . ' keluhan pelanggan belum ditanggapi melewati target', 'href' => 'module.php?m=complaints'];
        $bad = ($q['calibration']['Kedaluwarsa'] ?? 0) + ($q['calibration']['Tidak Layak Pakai'] ?? 0);
        if ($bad > 0) $a[] = ['lvl' => 'red', 'text' => $bad . ' alat ukur kedaluwarsa / tidak laik pakai', 'href' => 'module.php?m=measuring_instruments'];
    }
    $t = $p['contractors'] ?? null;
    if ($t && $t['blocked'] > 0) $a[] = ['lvl' => 'amber', 'text' => $t['blocked'] . ' kontraktor aktif ditangguhkan / belum prakualifikasi', 'href' => 'module.php?m=contractors'];
    $d = $p['documents'] ?? null;
    if ($d && $d['overdue'] > 0) $a[] = ['lvl' => 'amber', 'text' => $d['overdue'] . ' dokumen terkendali melewati jadwal tinjau ulang', 'href' => 'dokumen_daftar.php?status=Perlu+Ditinjau'];
    $v = $p['previous'] ?? null;
    if ($v && $v['late'] > 0) $a[] = ['lvl' => 'red', 'text' => $v['late'] . ' tindak lanjut tinjauan sebelumnya (' . $v['code'] . ') terlambat', 'href' => 'module.php?m=review_actions'];
    usort($a, fn($x, $y) => ($x['lvl'] === 'red' ? 0 : 1) <=> ($y['lvl'] === 'red' ? 0 : 1));
    return $a;
}

/** Pesan kunci ringkasan eksekutif (kalimat otomatis dari data, tanpa interpretasi di luar angka) */
function tm_messages(array $p): array
{
    $m = [];
    $s = $p['scorecard']['summary'] ?? null;
    if ($s && $s['total'] > 0) {
        $m[] = 'Dari ' . $s['total'] . ' sasaran HSE ' . $p['year'] . ', ' . $s['tercapai'] . ' tercapai dan ' . $s['jalur'] . ' dalam jalur; ' . $s['perhatian'] . ' perlu perhatian dan ' . $s['gagal'] . ' belum tercapai'
            . ($s['nodata'] ? ' (' . $s['nodata'] . ' belum ada data)' : '') . '. Skor pencapaian ' . ($s['score'] === null ? '—' : $s['score'] . '%') . '.';
    } else $m[] = 'Belum ada sasaran HSE untuk tahun ' . $p['year'] . '. Tetapkan sasaran di menu Sasaran & Target HSE.';
    $f = $p['safety'] ?? null;
    if ($f) {
        if ($f['manhours'] > 0)
            $m[] = 'Keselamatan: ' . $f['lti'] . ' kasus LTI dan ' . $f['recordable'] . ' kasus recordable pada ' . number_format($f['manhours'], 0, ',', '.') . ' jam kerja (LTIFR ' . sasaran_fmt($f['ltifr']) . ', TRIR ' . sasaran_fmt($f['trir']) . ')'
                . ($f['safe_days'] !== null ? '; ' . number_format($f['safe_days'], 0, ',', '.') . ' hari tanpa LTI per ' . fdate($p['as_of']) : '; tidak ada LTI tercatat') . '.';
        else $m[] = 'Keselamatan: ' . $f['incidents'] . ' insiden tercatat (' . $f['near_miss'] . ' near miss, ' . $f['lti'] . ' LTI). Jam kerja belum diisi sehingga LTIFR / TRIR belum dapat dihitung.';
    }
    $c = $p['capa'] ?? null;
    if ($c) $m[] = 'Tindakan korektif: ' . $c['open_all'] . ' CAPA terbuka, ' . $c['late_open'] . ' di antaranya melewati target' . ($c['closure_pct'] !== null ? '; ' . sasaran_fmt($c['closure_pct'], '%') . ' CAPA jatuh tempo periode ini sudah selesai' : '') . '.';
    $q = $p['quality'] ?? null;
    if ($q) $m[] = 'Mutu: ' . $q['ncr']['opened'] . ' NCR baru (' . $q['ncr']['open_all'] . ' masih terbuka), ' . $q['complaints']['received'] . ' keluhan pelanggan diterima (' . $q['complaints']['open_all'] . ' terbuka).';
    $v = $p['previous'] ?? null;
    if ($v) $m[] = 'Tindak lanjut tinjauan sebelumnya (' . $v['code'] . '): ' . $v['done'] . ' dari ' . $v['total'] . ' selesai' . ($v['late'] ? ', ' . $v['late'] . ' terlambat' : '') . '.';
    return $m;
}

/** Kelengkapan bahan tinjauan menurut klausul 9.3.2: [[uraian, siap(bool), keterangan]] */
function tm_inputs_checklist(array $rev, array $pkg, array $actions): array
{
    $filled = fn(string $k): bool => trim((string)($rev[$k] ?? '')) !== '';
    $has = fn(string $k): bool => isset($pkg[$k]) && $pkg[$k] !== null;
    $sc = $pkg['scorecard']['summary']['total'] ?? 0;
    $pk = p2k3_evidence((string)($rev['period_start'] ?? ''), (string)($rev['period_end'] ?? ''));   // bukti konsultasi pekerja dari modul P2K3 (rapat terlaksana, usulan pekerja)
    return [
        ['Status tindak lanjut tinjauan sebelumnya', true, $has('previous') ? 'Otomatis dari tinjauan ' . $pkg['previous']['code'] : 'Tidak ada tinjauan sebelumnya (tinjauan pertama)'],
        ['Perubahan isu eksternal & internal, kewajiban kepatuhan', $filled('in_context'), 'Isi manual (Konteks organisasi)'],
        ['Sejauh mana sasaran HSE tercapai', $sc > 0, $sc > 0 ? 'Otomatis: ' . $sc . ' sasaran' : 'Belum ada sasaran untuk tahun ini'],
        ['Kinerja: insiden, ketidaksesuaian, tindakan korektif, hasil pemantauan, audit', $has('safety') && $has('capa') && $has('compliance'), 'Otomatis dari modul Insiden, CAPA, Audit, Monitoring'],
        ['Risiko dan peluang', $has('risk'), 'Otomatis dari HIRA (peluang: isi manual)'],
        ['Konsultasi & partisipasi pekerja', $filled('in_consultation') || $pk['meetings'] > 0,
            $pk['meetings'] > 0 ? 'Otomatis dari P2K3: ' . $pk['meetings'] . ' rapat terlaksana, ' . $pk['proposals'] . ' usulan pekerja (' . $pk['answered'] . ' ditanggapi, ' . $pk['closed'] . ' selesai)' . ($filled('in_consultation') ? ' + catatan manual' : '; tambahkan catatan manual bila perlu') : 'Isi manual (P2K3, saran pekerja); belum ada rapat P2K3 terlaksana pada periode ini'],
        ['Umpan balik pelanggan / pihak berkepentingan', $has('quality') || $filled('in_customer'), 'Otomatis dari Keluhan Pelanggan, tambahkan catatan manual'],
        ['Kecukupan sumber daya', $filled('in_resources'), 'Isi manual (SDM, anggaran, peralatan)'],
        ['Peluang perbaikan berkelanjutan', $filled('in_opportunities'), 'Isi manual'],
    ];
}

// ---------------------------------------------------------------- integritas (HMAC isi tinjauan + keputusan)

function tm_content_hash(array $r, array $actions): string
{
    $c = [];
    foreach (['code', 'title', 'review_year', 'period_start', 'period_end', 'review_date', 'location', 'chair_id', 'standards', 'attendees', 'in_context', 'in_consultation', 'in_resources', 'in_customer', 'in_opportunities', 'out_conclusion', 'out_improvement', 'out_changes', 'out_resources'] as $k)
        $c[$k] = (string)($r[$k] ?? '');
    $c['snapshot'] = hash('sha256', (string)($r['snapshot'] ?? ''));
    $c['actions'] = array_map(fn($a) => [(int)$a['id'], (string)$a['decision'], (string)$a['category'], (int)$a['pic_id'], (string)$a['due_date']], $actions);
    return hash_hmac('sha256', (string)json_encode($c, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), approval_key());
}
/** Kode verifikasi pendek untuk dicetak: XXXX-XXXX-XXXX */
function tm_verify_code(?string $hash): string { return $hash ? implode('-', str_split(strtoupper(substr($hash, 0, 12)), 4)) : '—'; }
/** Peringatan bila tinjauan sudah disahkan tetapi isinya tidak lagi sama dengan saat disahkan; null bila utuh / belum disahkan */
function tm_integrity(array $r): ?string
{
    if (($r['status'] ?? '') !== 'Disahkan' || empty($r['content_hash'])) return null;
    return hash_equals((string)$r['content_hash'], tm_content_hash($r, tm_actions((int)$r['id'])))
        ? null : 'Isi tinjauan atau keputusannya tidak lagi sama dengan saat disahkan (kemungkinan diubah langsung di database atau data tindak lanjut dipulihkan). Jangan jadikan dokumen ini rujukan sebelum diperiksa.';
}

// ---------------------------------------------------------------- alur status

/** Syarat sebelum tinjauan dapat ditandai dilaksanakan; mengembalikan daftar yang belum terpenuhi */
function tm_finish_problems(array $r): array
{
    $m = [];
    if (!tm_valid_date($r['review_date'] ?? null)) $m[] = 'isi tanggal tinjauan';
    elseif ($r['review_date'] > date('Y-m-d')) $m[] = 'tanggal tinjauan (' . $r['review_date'] . ') belum tiba';
    if (trim((string)$r['attendees']) === '') $m[] = 'isi daftar peserta';
    if (trim((string)$r['out_conclusion']) === '') $m[] = 'isi kesimpulan kesesuaian, kecukupan, dan efektivitas';
    $n = db()->prepare("SELECT COUNT(*) FROM review_actions WHERE review_id = ? AND deleted_at IS NULL AND status <> 'Dibatalkan'"); $n->execute([(int)$r['id']]);
    if ((int)$n->fetchColumn() < 1) $m[] = 'catat minimal satu keputusan / tindak lanjut';
    return $m;
}

/** Ubah status dengan penguncian baris. $apply dipanggil di dalam transaksi dengan baris terkunci; mengembalikan [ok, pesan] */
function tm_transition(int $id, string $expect, callable $apply): array
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $s = $pdo->prepare('SELECT * FROM management_reviews WHERE id = ? AND deleted_at IS NULL FOR UPDATE'); $s->execute([$id]);
        $r = $s->fetch();
        if (!$r) { $pdo->rollBack(); return [false, 'Tinjauan tidak ditemukan atau sudah dihapus.']; }
        if ($r['status'] !== $expect) { $pdo->rollBack(); return [false, 'Status tinjauan sudah berubah (kini ' . $r['status'] . '). Muat ulang halaman.']; }
        $res = $apply($r);
        if (!is_array($res) || empty($res[0])) { $pdo->rollBack(); return is_array($res) ? $res : [false, 'Gagal.']; }
        $pdo->commit();
        return $res;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('QHSES tm_transition: ' . $e->getMessage());
        return [false, 'Perubahan status gagal disimpan.' . (APP_DEBUG ? ' ' . $e->getMessage() : '')];
    }
}

function tm_snapshot_json(array $r): ?string
{
    $pkg = tm_package((int)$r['review_year'], (string)$r['period_start'], (string)$r['period_end'], (int)$r['id']);
    $j = json_encode($pkg, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    return $j === false ? null : $j;
}

function tm_finish(int $id): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk mengubah tinjauan.'];
    $r0 = tm_fetch($id); if (!$r0) return [false, 'Tinjauan tidak ditemukan.'];
    if ($r0['status'] !== 'Direncanakan') return [false, 'Tinjauan ini sudah dilaksanakan.'];
    if ($miss = tm_finish_problems($r0)) return [false, 'Belum dapat ditandai dilaksanakan: ' . implode('; ', $miss) . '.'];
    $u = user(); $now = date('Y-m-d H:i:s');
    $res = tm_transition($id, 'Direncanakan', function (array $r) use ($id, $u, $now) {
        $j = tm_snapshot_json($r);
        if ($j === null) return [false, 'Bahan tinjauan gagal dibekukan (data tidak dapat diubah menjadi JSON).'];
        db()->prepare("UPDATE management_reviews SET status='Dilaksanakan', snapshot=?, snapshot_at=?, finished_at=?, finished_by_id=?, finished_by=? WHERE id=?")
            ->execute([$j, $now, $now, (int)$u['id'], mb_substr((string)$u['name'], 0, 150), $id]);
        return [true, 'Tinjauan ditandai Dilaksanakan. Data bahan tinjauan dibekukan per ' . fdate(substr($now, 0, 10)) . '; laporan tidak berubah lagi walau data modul diperbarui.'];
    });
    if ($res[0]) audit_log('status', 'management_reviews', $id, $r0['code'], 'Tinjauan ditandai Dilaksanakan; bahan tinjauan dibekukan', ['status' => ['label' => 'Status', 'old' => 'Direncanakan', 'new' => 'Dilaksanakan']]);
    return $res;
}

/** Ambil ulang snapshot selama belum disahkan (mis. data baru diinput setelah tinjauan ditandai dilaksanakan) */
function tm_refresh(int $id): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk mengubah tinjauan.'];
    $r0 = tm_fetch($id); if (!$r0) return [false, 'Tinjauan tidak ditemukan.'];
    $now = date('Y-m-d H:i:s');
    $res = tm_transition($id, 'Dilaksanakan', function (array $r) use ($id, $now) {
        $j = tm_snapshot_json($r);
        if ($j === null) return [false, 'Bahan tinjauan gagal dibekukan ulang.'];
        db()->prepare('UPDATE management_reviews SET snapshot=?, snapshot_at=? WHERE id=?')->execute([$j, $now, $id]);
        return [true, 'Data bahan tinjauan diperbarui per ' . fdate(substr($now, 0, 10)) . ' ' . date('H.i') . '.'];
    });
    if ($res[0]) audit_log('update', 'management_reviews', $id, $r0['code'], 'Snapshot bahan tinjauan diperbarui (sebelum pengesahan)');
    return $res;
}

/** Kembalikan ke Direncanakan (snapshot dibuang) selama belum disahkan */
function tm_unfinish(int $id): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk mengubah tinjauan.'];
    $r0 = tm_fetch($id); if (!$r0) return [false, 'Tinjauan tidak ditemukan.'];
    $res = tm_transition($id, 'Dilaksanakan', function (array $r) use ($id) {
        db()->prepare("UPDATE management_reviews SET status='Direncanakan', snapshot=NULL, snapshot_at=NULL, finished_at=NULL, finished_by_id=NULL, finished_by=NULL WHERE id=?")->execute([$id]);
        return [true, 'Tinjauan dikembalikan ke Direncanakan. Snapshot dibuang; bahan kembali dihitung dari data terkini.'];
    });
    if ($res[0]) audit_log('status', 'management_reviews', $id, $r0['code'], 'Tinjauan dikembalikan ke Direncanakan', ['status' => ['label' => 'Status', 'old' => 'Dilaksanakan', 'new' => 'Direncanakan']]);
    return $res;
}

/** Pengesahan oleh admin / HSE manager dengan konfirmasi password (+2FA) */
function tm_approve(int $id, array $in): array
{
    $u = user(); if (!$u) return [false, 'Sesi Anda berakhir. Masuk kembali.'];
    if (!tm_can_approve()) return [false, 'Hanya Admin atau HSE Manager yang dapat mengesahkan tinjauan manajemen.'];
    $r0 = tm_fetch($id); if (!$r0) return [false, 'Tinjauan tidak ditemukan.'];
    if ($r0['status'] !== 'Dilaksanakan') return [false, 'Hanya tinjauan berstatus Dilaksanakan yang dapat disahkan.'];
    if (!tm_allow_self_approve() && (int)$r0['finished_by_id'] === (int)$u['id'])
        return [false, 'Pemisahan tugas: tinjauan ini ditandai dilaksanakan oleh Anda, jadi harus disahkan pengguna lain (admin / HSE manager). Longgarkan dengan TM_ALLOW_SELF_APPROVE=1 di .env.'];
    $ident = 'u' . (int)$u['id'];
    if (($wait = sec_lock_remaining('sign', $ident)) > 0) return [false, sec_wait_text($wait)];
    [$ok, $err] = approval_reauth((int)$u['id'], (string)($in['password'] ?? ''), (string)($in['totp'] ?? ''));
    if (!$ok) {
        sec_fail('sign', $ident);
        audit_log('security', 'management_reviews', $id, $r0['code'], 'Pengesahan tinjauan manajemen gagal: konfirmasi identitas ditolak');
        return [false, str_replace('Tanda tangan tidak dibuat.', 'Pengesahan tidak dibuat.', $err)];
    }
    sec_clear('sign', $ident);
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 500) ?: null; $now = date('Y-m-d H:i:s'); $hash = '';
    $res = tm_transition($id, 'Dilaksanakan', function (array $r) use ($id, $u, $now, $note, &$hash) {
        $hash = tm_content_hash($r, tm_actions($id));
        db()->prepare("UPDATE management_reviews SET status='Disahkan', approved_at=?, approved_by_id=?, approved_by=?, approval_note=?, content_hash=? WHERE id=?")
            ->execute([$now, (int)$u['id'], mb_substr((string)$u['name'], 0, 150), $note, $hash, $id]);
        return [true, 'Tinjauan manajemen disahkan. Isi terkunci; kode verifikasi ' . tm_verify_code($hash) . '.'];
    });
    if ($res[0]) audit_log('approve', 'management_reviews', $id, $r0['code'], 'Tinjauan manajemen disahkan, kode verifikasi ' . tm_verify_code($hash), ['status' => ['label' => 'Status', 'old' => 'Dilaksanakan', 'new' => 'Disahkan']]);
    return $res;
}

/** Buka kembali pengesahan (admin, alasan wajib) */
function tm_reopen(int $id, string $reason): array
{
    if (($u = user()) === null || ($u['role'] ?? '') !== 'admin') return [false, 'Hanya Admin yang dapat membuka kembali tinjauan yang sudah disahkan.'];
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) return [false, 'Alasan membuka kembali pengesahan wajib diisi (minimal 5 karakter).'];
    $r0 = tm_fetch($id); if (!$r0) return [false, 'Tinjauan tidak ditemukan.'];
    $res = tm_transition($id, 'Disahkan', function (array $r) use ($id) {
        db()->prepare("UPDATE management_reviews SET status='Dilaksanakan', approved_at=NULL, approved_by_id=NULL, approved_by=NULL, approval_note=NULL, content_hash=NULL WHERE id=?")->execute([$id]);
        return [true, 'Pengesahan dibuka kembali. Tinjauan berstatus Dilaksanakan dan dapat diubah; sahkan ulang setelah diperbaiki.'];
    });
    if ($res[0]) audit_log('withdraw', 'management_reviews', $id, $r0['code'], 'Pengesahan dibuka kembali: ' . mb_strimwidth($reason, 0, 300, '…'), ['status' => ['label' => 'Status', 'old' => 'Disahkan', 'new' => 'Dilaksanakan']]);
    return $res;
}

// ---------------------------------------------------------------- keputusan & tindak lanjut (input langsung di halaman tinjauan)

function tm_add_action(int $reviewId, array $in): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk menambah keputusan.'];
    $r = tm_fetch($reviewId); if (!$r) return [false, 'Tinjauan tidak ditemukan.'];
    if ($r['status'] === 'Disahkan') return [false, 'Tinjauan sudah disahkan: keputusan tidak dapat ditambah. Admin dapat membuka kembali pengesahan.'];
    $decision = trim((string)($in['decision'] ?? ''));
    if (mb_strlen($decision) < 5) return [false, 'Uraian keputusan wajib diisi.'];
    $cat = (string)($in['category'] ?? '');
    if (!in_array($cat, TM_ACTION_CATS, true)) $cat = 'Peningkatan';
    $pic = (int)($in['pic_id'] ?? 0);
    if ($pic && !access_employee($pic)) return [false, 'PIC tidak ditemukan.'];
    $due = trim((string)($in['due_date'] ?? ''));
    if ($due !== '' && !tm_valid_date($due)) return [false, 'Tanggal target tidak valid.'];
    $d = ['review_id' => $reviewId, 'decision' => $decision, 'category' => $cat, 'pic_id' => $pic ?: null, 'due_date' => $due ?: null, 'status' => 'Open'];
    sasaran_action_before_save($d, null);
    $pdo = db();
    $pdo->prepare('INSERT INTO review_actions (review_id, decision, category, pic_id, due_date, status) VALUES (:review_id, :decision, :category, :pic_id, :due_date, :status)')->execute($d);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE review_actions SET code=? WHERE id=?')->execute([sprintf('TL-%s-%04d', date('Y'), $id), $id]);
    audit_after_save(cfg()['modules']['review_actions'], 'review_actions', $id, null, audit_fetch('review_actions', $id));
    return [true, 'Keputusan dicatat.'];
}

/** Perbarui status / tanggal selesai satu tindak lanjut (boleh juga setelah tinjauan disahkan) */
function tm_set_action(int $actionId, array $in): array
{
    if (!can_write()) return [false, 'Anda tidak memiliki hak untuk mengubah tindak lanjut.'];
    $before = audit_fetch('review_actions', $actionId);
    if (!$before) return [false, 'Tindak lanjut tidak ditemukan.'];
    $st = (string)($in['status'] ?? '');
    if (!in_array($st, ['Open', 'Progress', 'Selesai', 'Dibatalkan'], true)) return [false, 'Status tidak valid.'];
    $cd = $st === 'Selesai' ? trim((string)($in['completed_date'] ?? '')) : '';
    if ($st === 'Selesai' && $cd === '') $cd = date('Y-m-d');
    if ($cd !== '' && !tm_valid_date($cd)) return [false, 'Tanggal selesai tidak valid.'];
    $d = ['status' => $st, 'completed_date' => $cd ?: null, 'due_date' => $before['due_date']];
    sasaran_action_before_save($d, $actionId);
    db()->prepare('UPDATE review_actions SET status=?, completed_date=? WHERE id=? AND deleted_at IS NULL')->execute([$d['status'], $d['completed_date'], $actionId]);
    audit_after_save(cfg()['modules']['review_actions'], 'review_actions', $actionId, $before, audit_fetch('review_actions', $actionId));
    return [true, 'Tindak lanjut diperbarui.'];
}

/** Tampilkan paket: dari snapshot beku bila tinjauan sudah dilaksanakan / disahkan, selain itu dihitung langsung */
function tm_package_for(array $r): array
{
    if (in_array($r['status'], ['Dilaksanakan', 'Disahkan'], true) && !empty($r['snapshot'])) {
        $p = json_decode((string)$r['snapshot'], true);
        if (is_array($p)) { $p['frozen'] = true; return $p; }
    }
    $p = tm_package((int)$r['review_year'], (string)$r['period_start'], (string)$r['period_end'], (int)$r['id']);
    $p['frozen'] = false;
    return $p;
}
