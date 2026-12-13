<?php
require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/pdf.php';

/** Alamat dasar aplikasi: APP_URL di config.php, atau deteksi otomatis */
function ptw_base_url(): string
{
    if (defined('APP_URL') && APP_URL !== '') return rtrim(APP_URL, '/');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}
function ptw_verify_url(string $token): string { return ptw_base_url() . '/verify_ptw.php?t=' . $token; }

/** Ambil satu izin beserta data pemohon / penyetuju. $where memakai alias p. */
function ptw_fetch(string $where, array $params): ?array
{
    $base = "SELECT p.*, e.nik AS req_nik, e.name AS req_name, e.position AS req_pos, d.name AS req_dept,
            a.name AS appr_name, a.position AS appr_pos%s
        FROM permits p
        LEFT JOIN employees e ON e.id = p.requester_id
        LEFT JOIN departments d ON d.id = e.department_id
        LEFT JOIN employees a ON a.id = p.approver_id%s
        WHERE ($where) AND p.deleted_at IS NULL LIMIT 1";
    try {
        $s = db()->prepare(sprintf($base, ', j.code AS jsa_code, j.job_title AS jsa_title, j.status AS jsa_status', ' LEFT JOIN jsa j ON j.id = p.jsa_id AND j.deleted_at IS NULL'));
        $s->execute($params);
    } catch (PDOException $e) {   // kolom permits.jsa_id belum ada (belum ada yang login setelah pembaruan)
        $s = db()->prepare(sprintf($base, '', ''));
        $s->execute($params);
    }
    return $s->fetch() ?: null;
}
function ptw_fetch_by_id(int $id): ?array
{
    $r = ptw_fetch('p.id = ?', [$id]);
    if ($r && empty($r['verify_token'])) { // izin lama yang belum punya kode verifikasi
        try {
            db()->prepare('UPDATE permits SET verify_token=? WHERE id=? AND verify_token IS NULL')->execute([bin2hex(random_bytes(16)), $id]);
        } catch (PDOException $ex) {
            http_response_code(500);
            exit('Database belum dimigrasi untuk fitur QR PTW. Jalankan migrate_ptw.sql di phpMyAdmin (lihat README).');
        }
        $r = ptw_fetch('p.id = ?', [$id]);
    }
    return $r;
}
function ptw_fetch_by_token(string $t): ?array
{
    return preg_match('/^[a-f0-9]{32}$/', $t) ? ptw_fetch('p.verify_token = ?', [$t]) : null;
}

/** Status keabsahan izin saat ini (status + masa berlaku) */
function ptw_validity(array $r): array
{
    $today = date('Y-m-d'); $st = $r['status'] ?? '';
    $start = $r['start_date'] ?? null; $end = $r['end_date'] ?? null;
    if ($st === 'Ditolak') return ['tone' => 'red', 'label' => 'Ditolak', 'headline' => 'Izin ditolak',
        'note' => 'Izin kerja ini ditolak dan tidak boleh dipakai untuk bekerja.', 'wm' => 'DITOLAK'];
    if ($st === 'Diajukan') return ['tone' => 'amber', 'label' => 'Menunggu persetujuan', 'headline' => 'Belum disetujui',
        'note' => 'Izin kerja ini masih menunggu persetujuan. Pekerjaan belum boleh dimulai.', 'wm' => 'BELUM DISETUJUI'];
    if ($st === 'Selesai') return ['tone' => 'gray', 'label' => 'Pekerjaan selesai', 'headline' => 'Pekerjaan telah selesai',
        'note' => 'Izin kerja ini sudah ditutup karena pekerjaan telah selesai.', 'wm' => null];
    if ($st === 'Disetujui' && ($bad = approval_integrity('permit', $r)) !== null)   // persetujuan digital tidak lengkap / isi berubah
        return ['tone' => 'red', 'label' => 'Persetujuan tidak valid', 'headline' => 'Persetujuan digital tidak valid',
        'note' => $bad . ' Izin tidak boleh dipakai sampai diperiksa HSE.', 'wm' => 'TIDAK VALID'];
    if ($st === 'Disetujui') {
        if ($start && $today < $start) return ['tone' => 'amber', 'label' => 'Belum berlaku', 'headline' => 'Disetujui, belum berlaku',
            'note' => 'Izin sudah disetujui, tetapi baru boleh dipakai mulai ' . fdate($start) . '.', 'wm' => null];
        if ($end && $today > $end) return ['tone' => 'red', 'label' => 'Masa berlaku berakhir', 'headline' => 'Disetujui, sudah kedaluwarsa',
            'note' => 'Izin pernah disetujui, tetapi masa berlakunya berakhir pada ' . fdate($end) . '.', 'wm' => 'KEDALUWARSA'];
        return ['tone' => 'green', 'label' => 'Izin berlaku', 'headline' => 'Izin kerja valid',
            'note' => 'Izin disetujui dan masih dalam masa berlaku.', 'wm' => null];
    }
    return ['tone' => 'gray', 'label' => $st ?: 'Tidak diketahui', 'headline' => 'Status tidak diketahui', 'note' => '', 'wm' => null];
}

/** Pecah tindakan pencegahan menjadi butir checklist */
function ptw_items(?string $s): array
{
    return array_values(array_filter(array_map('trim', preg_split('/[\r\n;,]+/', (string)$s))));
}

/** Bangun dokumen PDF Izin Kerja (1 halaman A4). Mengembalikan isi file PDF. */
function ptw_build_pdf(array $r, string $printedBy): string
{
    $TEAL = '#0f766e'; $INK = '#10302c'; $MUT = '#6b7f7b'; $LINE = '#e3eae8';
    $TONE = ['green' => '#0f766e', 'amber' => '#b7791f', 'red' => '#dc2626', 'gray' => '#5b706c'];
    $v = ptw_validity($r); $tone = $TONE[$v['tone']];
    $url = ptw_verify_url($r['verify_token']);
    $p = new SimplePdf();

    // watermark untuk izin yang belum / tidak berlaku
    if ($v['wm']) {
        $w1 = $p->width($v['wm'], 1, true); $sz = min(44, 520 / $w1); $w = $w1 * $sz; $a = deg2rad(38);
        $p->text(297.6 - $w / 2 * cos($a), 575 + $w / 2 * sin($a), $v['wm'], $sz, true, $v['tone'] === 'red' ? '#f1d9d6' : '#f3ecd9', 0, 'l', 38);
    }
    // header
    $p->rect(0, 0, SimplePdf::W, 128, $TEAL);
    brand_pdf_mark($p, 40, 28, 34, $TEAL);
    $p->text(86, 42, mb_strtoupper(brand_company()), 11, true, '#ffffff', 1.6);
    $p->text(86, 55, mb_strtoupper(brand()['system']), 7, false, '#a7ddd5', 1.6);
    $p->text(555, 40, 'NOMOR IZIN', 7, true, '#a7ddd5', 1.4, 'r');
    $p->text(555, 58, (string)$r['code'], 15, true, '#ffffff', 0, 'r');
    $p->text(40, 102, 'Izin Kerja', 26, true, '#ffffff');
    $p->text(40, 118, 'PERMIT TO WORK (PTW)', 8, true, '#a7ddd5', 1.6);
    $pw = $p->width($v['label'], 9, true) + 36;
    $p->rect(555 - $pw, 92, $pw, 24, '#ffffff'); $p->rect(555 - $pw + 11, 101.5, 6, 6, $tone);
    $p->text(555 - $pw + 23, 108, $v['label'], 9, true, $tone);

    // informasi pekerjaan
    $req = $r['req_name'] ? (($r['req_nik'] ? $r['req_nik'] . ' - ' : '') . $r['req_name']) : '—';
    $reqSub = implode(' · ', array_filter([$r['req_pos'], $r['req_dept']]));
    if ($r['req_name'] && $reqSub) $req .= "\n" . $reqSub;
    $appr = $r['appr_name'] ? $r['appr_name'] . ($r['appr_pos'] ? "\n" . $r['appr_pos'] : '') : '—';
    $rows = [
        ['Jenis Pekerjaan', (string)$r['work_type']], ['Lokasi', $r['location'] ?: '—'], ['Pemohon', $req], ['Penyetuju', $appr],
        ['Mulai berlaku', fdate($r['start_date'])], ['Berakhir', fdate($r['end_date'])],
    ];
    if (!empty($r['jsa_code'])) $rows[] = ['JSA', $r['jsa_code'] . ' - ' . $r['jsa_title']];
    if (ptw_is_confined($r)) $rows[] = ['Standby Man', trim((string)($r['standby_man'] ?? '')) ?: '— (belum diisi)'];
    $y0 = 156;
    $p->text(40, $y0, 'INFORMASI PEKERJAAN', 7.5, true, $TEAL, 1.4); $p->line(40, $y0 + 7, 372, $y0 + 7, $LINE);
    $y = $y0 + 26;
    foreach ($rows as [$lbl, $val]) {
        $lines = $p->wrap($val, 225, 10); $h = max(1, count($lines)) * 13;
        $p->text(40, $y, mb_strtoupper($lbl), 7, true, $MUT, .6);
        foreach ($lines as $i => $l) $p->text(142, $y + $i * 13, $l, 10, $i === 0 && $lbl === 'Jenis Pekerjaan', $INK);
        $y += $h + 9; $p->line(40, $y - 9 + 3.5, 372, $y - 9 + 3.5, '#eef3f2');
    }
    $infoEnd = $y;

    // panel QR
    $p->rect(396, 150, 159, 205, '#f7faf9', $LINE);
    $p->rect(414.5, 162, 124, 124, '#ffffff', $LINE);
    $p->qr(QrCode::matrix($url), 420.5, 168, 112);
    $p->text(475.5, 306, 'PINDAI UNTUK VERIFIKASI', 7, true, $TEAL, 1, 'c');
    $yy = 318;
    foreach ($p->wrap('Halaman verifikasi terbuka untuk umum, tanpa login.', 138, 7) as $l) { $p->text(475.5, $yy, $l, 7, false, $MUT, 0, 'c'); $yy += 9; }
    foreach ($p->wrap($url, 138, 5.6) as $l) { $p->text(475.5, $yy + 2, $l, 5.6, false, '#97a8a5', 0, 'c'); $yy += 7; }

    $y = max($infoEnd, 370) + 6;
    $section = function (string $title, float $y) use ($p, $TEAL, $LINE): float {
        $p->text(40, $y, $title, 7.5, true, $TEAL, 1.4); $p->line(40, $y + 7, 555, $y + 7, $LINE); return $y + 22;
    };
    if (!empty($r['work_desc'])) {
        $y = $section('URAIAN PEKERJAAN', $y);
        foreach ($p->wrap($r['work_desc'], 515, 10) as $l) { $p->text(40, $y, $l, 10, false, $INK); $y += 14; }
        $y += 8;
    }
    $y = $section('TINDAKAN PENCEGAHAN (CHECKLIST)', $y);
    $items = ptw_items($r['precautions']) ?: ['—']; $colw = 250;
    foreach ($items as $i => $it) {
        $x = 40 + ($i % 2) * ($colw + 15); $yy = $y + intdiv($i, 2) * 20;
        $p->rect($x, $yy - 8, 9, 9, null, '#8da09c', .8);
        foreach (array_slice($p->wrap($it, $colw - 18, 9.5), 0, 2) as $k => $l) $p->text($x + 16, $yy + $k * 11, $l, 9.5, false, $INK);
    }
    $y += intdiv(count($items) + 1, 2) * 20 + 10;

    // lampiran Gas Testing Result (khusus Ruang Terbatas)
    if (ptw_is_confined($r)) {
        $gas = ptw_gas_list((int)$r['id']);
        if ($y + 30 + max(1, count($gas)) * 24 > 560) { $p->addPage(); $y = 50; }
        $y = $section('LAMPIRAN: GAS TESTING RESULT', $y);
        if (!$gas) { $p->text(40, $y, 'Belum ada hasil uji gas. Izin tidak boleh disetujui HSE sebelum Gas Testing Result dibuat.', 9, false, '#dc2626'); $y += 18; }
        foreach ($gas as $g) {
            $p->text(40, $y, date('d/m/Y H.i', strtotime($g['tested_at'])) . ' · ' . $g['test_point'] . ' · ' . $g['tester_name'], 8.5, true, $INK);
            $p->text(555, $y, mb_strtoupper($g['result']), 8.5, true, $g['result'] === 'Aman' ? $TEAL : '#dc2626', 0, 'r'); $y += 11;
            $p->text(40, $y, 'O2 ' . ($g['o2'] ?? '-') . '%  ·  LEL ' . ($g['lel'] ?? '-') . '%  ·  H2S ' . ($g['h2s'] ?? '-') . ' ppm  ·  CO ' . ($g['co'] ?? '-') . ' ppm  ·  Alat: ' . $g['instrument'] . ' (kal. ' . date('d/m/Y', strtotime($g['calibration_date'])) . ')', 8, false, $MUT); $y += 15;
        }
        $y += 6;
    }
    // persetujuan: 4 tahap, stempel tanda tangan digital (nama + waktu + kode verifikasi)
    $ap = approval_state_for('permit', (int)$r['id'], $r);
    if ($y + 22 + APPROVAL_PDF_H > 792) {   // tidak muat di halaman pertama: lanjutkan di halaman berikutnya
        $p->addPage();
        $p->rect(0, 0, SimplePdf::W, 34, $TEAL);
        $p->text(40, 21, mb_strtoupper(brand_company()) . ' · IZIN KERJA (LANJUTAN)', 8, true, '#ffffff', 1.2);
        $p->text(555, 21, (string)$r['code'], 9, true, '#ffffff', 0, 'r');
        $y = 62;
    }
    $y = $section('PERSETUJUAN', $y);
    $y += approval_pdf_boxes($p, $y - 4, $ap, [1 => '', 2 => '', 3 => '', 4 => (string)$r['appr_name']]) + 4;
    foreach ($p->wrap('Izin kerja ini hanya berlaku bila statusnya Disetujui dan dalam periode berlaku. Keaslian dan status terkini dapat diperiksa dengan memindai QR pada halaman pertama.', 515, 7.5) as $l) {
        $p->text(40, $y, $l, 7.5, false, $MUT); $y += 10;
    }

    // footer semua halaman
    $n = $p->pageCount();
    for ($i = 0; $i < $n; $i++) {
        $p->setPage($i);
        $p->line(40, 805, 555, 805, $LINE);
        $p->text(40, 820, 'Dicetak oleh ' . $printedBy . ' · ' . fdate(date('Y-m-d')) . ' ' . date('H.i'), 7, false, $MUT);
        $p->text(555, 820, brand_company() . ' · QHSES ERP' . ($n > 1 ? ' · Halaman ' . ($i + 1) . ' dari ' . $n : ''), 7, false, $MUT, 0, 'r');
    }
    return $p->output((string)$r['code']);
}
