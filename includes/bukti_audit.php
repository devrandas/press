<?php
/**
 * Bukti audit per klausul ISO (9001 / 14001 / 45001).
 * Tidak ada tabel baru: bukti dikumpulkan dari modul yang sudah ada.
 *  - Dokumen  : tabel documents, dicocokkan lewat jenis dokumen dan kata kunci pada judul / catatan
 *               (klausul 7.5 menampilkan seluruh dokumen terkendali standar tersebut).
 *  - Rekaman  : sumber data modul (sasaran, audit, NCR, CAPA, pelatihan, kalibrasi, HIRA, dst.) yang dipetakan ke klausul
 *               pada katalog di bawah. UBAH PEMETAAN DI ba_catalog() bila kebijakan sistem manajemen berubah.
 *  - Temuan   : tabel findings, dicocokkan lewat nomor klausul yang diketik pada temuan.
 */

const BA_STD = [
    '9001'  => ['short' => 'ISO 9001',  'name' => 'ISO 9001:2015',  'title' => 'Sistem Manajemen Mutu'],
    '14001' => ['short' => 'ISO 14001', 'name' => 'ISO 14001:2015', 'title' => 'Sistem Manajemen Lingkungan'],
    '45001' => ['short' => 'ISO 45001', 'name' => 'ISO 45001:2018', 'title' => 'Sistem Manajemen K3'],
];

const BA_MAIN = [
    '4' => 'Konteks organisasi', '5' => 'Kepemimpinan', '6' => 'Perencanaan', '7' => 'Dukungan',
    '8' => 'Operasi', '9' => 'Evaluasi kinerja', '10' => 'Peningkatan',
];

/** Sumber rekaman: key => menu (hak akses), label, tabel, ekspresi kode / judul / tanggal (awali kolom dengan r.), join, filter standar */
function ba_sources(): array
{
    static $s = null;
    if ($s !== null) return $s;
    $s = [
        'objectives'      => ['menu' => 'objectives', 'label' => 'Sasaran & target HSE', 'table' => 'objectives', 'code' => 'r.code', 'title' => 'r.title', 'date' => 'MAKEDATE(r.obj_year, 1)', 'std' => ['col' => 'r.standard', 'extra' => ['Terintegrasi']]],
        'management_reviews' => ['menu' => 'management_reviews', 'label' => 'Tinjauan manajemen', 'table' => 'management_reviews', 'code' => 'r.code', 'title' => 'r.title', 'date' => 'COALESCE(r.review_date, r.period_end)'],
        'audits'          => ['menu' => 'audits', 'label' => 'Audit', 'table' => 'audits', 'code' => 'r.code', 'title' => 'r.title', 'date' => 'r.audit_date', 'std' => ['col' => 'r.standard', 'extra' => ['Internal']]],
        'capa'            => ['menu' => 'capa', 'label' => 'Tindakan korektif (CAPA)', 'table' => 'capa', 'code' => 'r.code', 'title' => 'r.action', 'date' => 'COALESCE(r.completed_date, r.due_date, DATE(r.created_at))'],
        'ncr'             => ['menu' => 'ncr', 'label' => 'Laporan ketidaksesuaian (NCR)', 'table' => 'ncr', 'code' => 'r.code', 'title' => "COALESCE(NULLIF(r.item, ''), r.description)", 'date' => 'r.ncr_date'],
        'complaints'      => ['menu' => 'complaints', 'label' => 'Keluhan pelanggan', 'table' => 'complaints', 'code' => 'r.code', 'title' => 'r.subject', 'date' => 'r.received_date'],
        'measuring_instruments' => ['menu' => 'measuring_instruments', 'label' => 'Alat ukur', 'table' => 'measuring_instruments', 'code' => 'r.code', 'title' => 'r.name', 'date' => 'COALESCE(r.last_calibration, DATE(r.created_at))'],
        'calibration_records' => ['menu' => 'calibration_records', 'label' => 'Catatan kalibrasi', 'table' => 'calibration_records', 'code' => 'r.code', 'title' => "COALESCE(NULLIF(r.certificate_no, ''), r.result)", 'date' => 'r.cal_date'],
        'suppliers'       => ['menu' => 'suppliers', 'label' => 'Pemasok', 'table' => 'suppliers', 'code' => 'r.code', 'title' => 'r.name', 'date' => 'DATE(r.created_at)'],
        'supplier_evaluations' => ['menu' => 'supplier_evaluations', 'label' => 'Evaluasi pemasok', 'table' => 'supplier_evaluations', 'code' => 'r.code', 'title' => "CONCAT('Skor ', COALESCE(r.total_score, '-'), ' · ', COALESCE(r.result, '-'))", 'date' => 'r.eval_date'],
        'trainings'       => ['menu' => 'trainings', 'label' => 'Program pelatihan', 'table' => 'trainings', 'code' => 'r.code', 'title' => 'r.title', 'date' => 'DATE(r.created_at)'],
        'training_records' => ['menu' => 'training_records', 'label' => 'Catatan pelatihan', 'table' => 'training_records', 'code' => "CONCAT('TR-', r.id)", 'title' => "COALESCE(p.title, 'Catatan pelatihan')", 'date' => 'r.training_date', 'join' => 'LEFT JOIN trainings p ON p.id = r.training_id'],
        'hira'            => ['menu' => 'hira', 'label' => 'Register risiko (HIRA)', 'table' => 'hira', 'code' => 'r.code', 'title' => 'r.activity', 'date' => 'DATE(r.created_at)'],
        'jsa'             => ['menu' => 'jsa', 'label' => 'Job Safety Analysis', 'table' => 'jsa', 'code' => 'r.code', 'title' => 'r.job_title', 'date' => 'COALESCE(r.jsa_date, DATE(r.created_at))'],
        'permits'         => ['menu' => 'permits', 'label' => 'Izin kerja (PTW)', 'table' => 'permits', 'code' => 'r.code', 'title' => 'r.work_type', 'date' => 'COALESCE(r.start_date, DATE(r.created_at))'],
        'moc'             => ['menu' => 'moc', 'label' => 'Management of Change', 'table' => 'moc_requests', 'code' => 'r.code', 'title' => 'r.title', 'date' => 'COALESCE(r.request_date, DATE(r.created_at))'],
        'env_aspects'     => ['menu' => 'env_aspects', 'label' => 'Aspek & dampak lingkungan', 'table' => 'env_aspects', 'code' => "CONCAT('ASP-', r.id)", 'title' => 'r.aspect', 'date' => 'DATE(r.created_at)'],
        'regulations'     => ['menu' => 'regulations', 'label' => 'Register regulasi', 'table' => 'regulations', 'code' => "COALESCE(NULLIF(r.number, ''), CONCAT('REG-', r.id))", 'title' => 'r.title', 'date' => 'DATE(r.created_at)'],
        'reg_obligations' => ['menu' => 'reg_obligations', 'label' => 'Kewajiban hukum', 'table' => 'reg_obligations', 'code' => 'r.code', 'title' => 'r.obligation', 'date' => 'DATE(r.created_at)'],
        'company_permits' => ['menu' => 'company_permits', 'label' => 'Perizinan & sertifikasi', 'table' => 'company_permits', 'code' => 'r.code', 'title' => 'r.title', 'date' => 'COALESCE(r.issue_date, DATE(r.created_at))'],
        'incidents'       => ['menu' => 'incidents', 'label' => 'Laporan insiden', 'table' => 'incidents', 'code' => 'r.code', 'title' => "COALESCE(NULLIF(r.category, ''), 'Insiden')", 'date' => 'r.incident_date'],
        'investigations'  => ['menu' => 'investigations', 'label' => 'Investigasi insiden', 'table' => 'investigations', 'code' => 'r.code', 'title' => "COALESCE(NULLIF(r.method, ''), 'Investigasi')", 'date' => 'COALESCE(r.inv_date, DATE(r.created_at))'],
        'emergency_plans' => ['menu' => 'emergency_plans', 'label' => 'Rencana tanggap darurat', 'table' => 'emergency_plans', 'code' => 'r.code', 'title' => 'r.scenario', 'date' => 'COALESCE(r.review_date, DATE(r.created_at))'],
        'drills'          => ['menu' => 'drills', 'label' => 'Simulasi & drill', 'table' => 'drills', 'code' => "CONCAT('DRL-', r.id)", 'title' => 'r.drill_type', 'date' => 'r.drill_date'],
        'env_monitoring'  => ['menu' => 'env_monitoring', 'label' => 'Monitoring lingkungan', 'table' => 'env_monitoring', 'code' => "CONCAT('MON-', r.id)", 'title' => "CONCAT(r.parameter, ' · ', COALESCE(r.result, '-'))", 'date' => 'r.sample_date'],
        'exposure'        => ['menu' => 'exposure', 'label' => 'Monitoring paparan kerja', 'table' => 'exposure', 'code' => "CONCAT('EXP-', r.id)", 'title' => "CONCAT(r.parameter, ' · ', COALESCE(r.result, '-'))", 'date' => 'r.measure_date'],
        'inspections'     => ['menu' => 'inspections', 'label' => 'Inspeksi K3', 'table' => 'inspections', 'code' => 'r.code', 'title' => "COALESCE(NULLIF(r.type, ''), 'Inspeksi')", 'date' => 'r.inspect_date'],
        'p2k3_committees' => ['menu' => 'p2k3_committees', 'label' => 'Susunan P2K3', 'table' => 'p2k3_committees', 'code' => 'r.code', 'title' => 'r.title', 'date' => 'COALESCE(r.period_start, DATE(r.created_at))'],
        'p2k3_meetings'   => ['menu' => 'p2k3_meetings', 'label' => 'Rapat & notulen P2K3', 'table' => 'p2k3_meetings', 'code' => 'r.code', 'title' => 'r.title', 'date' => 'COALESCE(r.meeting_date, DATE(r.created_at))'],
        'contractors'     => ['menu' => 'contractors', 'label' => 'Kontraktor', 'table' => 'contractors', 'code' => 'r.code', 'title' => 'r.name', 'date' => 'DATE(r.created_at)'],
        'contractor_evaluations' => ['menu' => 'contractor_evaluations', 'label' => 'Prakualifikasi kontraktor', 'table' => 'contractor_evaluations', 'code' => 'r.code', 'title' => "CONCAT('Skor ', COALESCE(r.total_score, '-'))", 'date' => 'r.eval_date'],
        'chemicals'       => ['menu' => 'chemicals', 'label' => 'Register bahan kimia', 'table' => 'chemicals', 'code' => 'r.code', 'title' => 'r.name', 'date' => 'DATE(r.created_at)'],
        'lb3_entries'     => ['menu' => 'lb3_entries', 'label' => 'Logbook limbah B3', 'table' => 'lb3_entries', 'code' => 'r.code', 'title' => "COALESCE(NULLIF(r.source_desc, ''), 'Limbah B3')", 'date' => 'r.waste_date'],
        'lb3_shipments'   => ['menu' => 'lb3_shipments', 'label' => 'Manifes limbah B3', 'table' => 'lb3_shipments', 'code' => 'r.code', 'title' => "COALESCE(NULLIF(r.manifest_no, ''), 'Penyerahan limbah')", 'date' => 'r.ship_date'],
        'lb3_reports'     => ['menu' => 'lb3_reports', 'label' => 'Laporan SIMPEL', 'table' => 'lb3_reports', 'code' => 'r.code', 'title' => "CONCAT('Laporan ', r.period_type, ' ', r.rpt_year)", 'date' => 'COALESCE(r.submit_date, r.due_date)'],
    ];
    return $s;
}

/** Katalog klausul per standar: [nomor, judul, uraian singkat, jenis dokumen, kata kunci dokumen, sumber rekaman] */
function ba_catalog(string $std): array
{
    $c = function (string $no, string $t, string $d, array $types = [], array $kw = [], array $src = []): array {
        return ['no' => $no, 'title' => $t, 'desc' => $d, 'types' => $types, 'kw' => $kw, 'src' => $src];
    };
    $common = function (string $ctx) use ($c): array {
        return [
            $c('4.1', 'Memahami organisasi dan konteksnya', 'Isu internal dan eksternal yang relevan ditentukan dan dipantau.', [], ['konteks', 'isu internal', 'isu eksternal', 'swot', 'pestel'], ['management_reviews']),
            $c('4.2', 'Kebutuhan dan harapan pihak berkepentingan', 'Pihak berkepentingan dan persyaratannya ditentukan.', [], ['pihak berkepentingan', 'stakeholder', 'interested part'], ['management_reviews', 'regulations']),
            $c('4.3', 'Lingkup sistem manajemen', 'Batas dan penerapan sistem manajemen terdokumentasi.', ['Manual'], ['lingkup', 'ruang lingkup'], []),
            $c('4.4', 'Sistem manajemen dan prosesnya', 'Proses yang diperlukan dan interaksinya ditetapkan.', ['Manual'], ['peta proses', 'proses bisnis', 'interaksi proses'], []),
            $c('5.1', 'Kepemimpinan dan komitmen', 'Bukti komitmen manajemen puncak.', [], ['komitmen'], ['management_reviews', 'objectives']),
            $c('5.2', 'Kebijakan', 'Kebijakan ' . $ctx . ' ditetapkan, dikomunikasikan, dan tersedia.', ['Kebijakan'], ['kebijakan'], []),
            $c('5.3', 'Peran, tanggung jawab, dan wewenang', 'Peran dan wewenang ditetapkan dan dikomunikasikan.', [], ['struktur organisasi', 'tanggung jawab', 'wewenang', 'job description', 'uraian jabatan'], []),
        ];
    };
    $tail = function () use ($c): array {
        return [
            $c('9.2', 'Audit internal', 'Audit internal terencana dan hasilnya dilaporkan.', [], ['audit internal', 'program audit'], ['audits']),
            $c('9.3', 'Tinjauan manajemen', 'Manajemen puncak meninjau sistem pada selang waktu terencana.', [], ['tinjauan manajemen'], ['management_reviews']),
        ];
    };
    $t7 = fn(string $x) => $c('7.5', 'Informasi terdokumentasi', 'Seluruh dokumen terkendali standar ini (' . $x . ').', [], [], []);

    switch ($std) {
        case '9001':
            return array_merge($common('mutu'), [
                $c('6.1', 'Tindakan menangani risiko dan peluang', 'Risiko dan peluang ditentukan dan ditangani.', [], ['risiko dan peluang', 'register risiko'], ['hira']),
                $c('6.2', 'Sasaran mutu dan perencanaannya', 'Sasaran terukur ditetapkan dan dipantau.', [], ['sasaran mutu'], ['objectives']),
                $c('6.3', 'Perencanaan perubahan', 'Perubahan sistem dilaksanakan secara terencana.', [], ['perubahan'], ['moc']),
                $c('7.1.5', 'Sumber daya pemantauan dan pengukuran', 'Alat ukur terkalibrasi dan tertelusur.', [], ['kalibrasi'], ['measuring_instruments', 'calibration_records']),
                $c('7.2', 'Kompetensi', 'Kompetensi personel ditentukan dan dibuktikan.', [], ['kompetensi', 'pelatihan'], ['trainings', 'training_records']),
                $c('7.3', 'Kesadaran', 'Personel sadar akan kebijakan, sasaran, dan kontribusinya.', [], ['induksi', 'kesadaran'], ['training_records']),
                $c('7.4', 'Komunikasi', 'Komunikasi internal dan eksternal ditentukan.', [], ['komunikasi'], []),
                $t7('9001'),
                $c('8.1', 'Perencanaan dan pengendalian operasional', 'Proses operasi direncanakan dan dikendalikan.', [], ['perencanaan operasional', 'pengendalian operasional'], ['moc', 'inspections']),
                $c('8.2', 'Persyaratan produk dan jasa', 'Persyaratan pelanggan ditentukan dan ditinjau; komunikasi pelanggan.', [], ['tinjauan kontrak', 'persyaratan pelanggan', 'pesanan'], ['complaints']),
                $c('8.4', 'Pengendalian penyedia eksternal', 'Pemasok dievaluasi dan dipilih berdasarkan kriteria.', [], ['pemasok', 'penyedia eksternal', 'vendor'], ['suppliers', 'supplier_evaluations', 'contractors']),
                $c('8.5', 'Produksi dan penyediaan jasa', 'Pelaksanaan dalam kondisi terkendali.', ['SOP', 'Instruksi Kerja'], ['produksi'], ['inspections']),
                $c('8.7', 'Pengendalian keluaran tidak sesuai', 'Keluaran tidak sesuai diidentifikasi dan dikendalikan.', [], ['tidak sesuai', 'ncr'], ['ncr']),
                $c('9.1.2', 'Kepuasan pelanggan', 'Persepsi pelanggan dipantau.', [], ['kepuasan pelanggan', 'survei pelanggan'], ['complaints']),
                $c('9.1.3', 'Analisis dan evaluasi', 'Data pemantauan dianalisis dan dievaluasi.', [], ['analisis data'], ['objectives', 'management_reviews']),
            ], $tail(), [
                $c('10.2', 'Ketidaksesuaian dan tindakan korektif', 'Ketidaksesuaian ditangani, penyebab dianalisis, tindakan diverifikasi.', [], ['tindakan korektif'], ['ncr', 'capa']),
                $c('10.3', 'Peningkatan berkelanjutan', 'Kesesuaian dan efektivitas sistem ditingkatkan.', [], ['peningkatan'], ['capa', 'objectives']),
            ]);
        case '14001':
            return array_merge($common('lingkungan'), [
                $c('6.1.2', 'Aspek lingkungan', 'Aspek dan dampak lingkungan signifikan ditentukan.', [], ['aspek lingkungan', 'aspek dan dampak'], ['env_aspects']),
                $c('6.1.3', 'Kewajiban kepatuhan', 'Persyaratan hukum dan lainnya ditentukan dan diperbarui.', [], ['peraturan', 'regulasi', 'persyaratan hukum'], ['regulations', 'reg_obligations', 'company_permits']),
                $c('6.2', 'Sasaran lingkungan', 'Sasaran lingkungan terukur dan perencanaan pencapaiannya.', [], ['sasaran lingkungan'], ['objectives']),
                $c('7.2', 'Kompetensi', 'Kompetensi personel yang memengaruhi kinerja lingkungan.', [], ['kompetensi', 'pelatihan'], ['trainings', 'training_records']),
                $c('7.3', 'Kesadaran', 'Personel sadar akan kebijakan dan dampak lingkungan.', [], ['induksi', 'kesadaran'], ['training_records']),
                $c('7.4', 'Komunikasi', 'Komunikasi internal dan eksternal, termasuk pelaporan ke instansi.', [], ['komunikasi', 'pelaporan'], ['lb3_reports']),
                $t7('14001'),
                $c('8.1', 'Perencanaan dan pengendalian operasional', 'Pengendalian operasi terkait aspek signifikan (limbah B3, bahan kimia, perubahan).', ['SOP', 'Instruksi Kerja'], ['limbah', 'bahan kimia', 'pengendalian operasional'], ['lb3_entries', 'lb3_shipments', 'chemicals', 'moc']),
                $c('8.2', 'Kesiapsiagaan dan tanggap darurat', 'Skenario darurat direncanakan dan diuji.', [], ['tanggap darurat', 'darurat'], ['emergency_plans', 'drills']),
                $c('9.1.1', 'Pemantauan, pengukuran, analisis, evaluasi', 'Karakteristik kunci operasi dipantau dan diukur.', [], ['pemantauan lingkungan'], ['env_monitoring', 'lb3_entries', 'inspections']),
                $c('9.1.2', 'Evaluasi kepatuhan', 'Kepatuhan terhadap kewajiban dievaluasi berkala.', [], ['evaluasi kepatuhan'], ['reg_obligations', 'company_permits', 'audits']),
            ], $tail(), [
                $c('10.2', 'Ketidaksesuaian dan tindakan korektif', 'Ketidaksesuaian ditangani dan tindakan korektif dievaluasi.', [], ['tindakan korektif'], ['capa']),
                $c('10.3', 'Peningkatan berkelanjutan', 'Kesesuaian, kecukupan, dan efektivitas ditingkatkan.', [], ['peningkatan'], ['capa', 'objectives']),
            ]);
        case '45001':
            return array_merge($common('K3'), [
                $c('5.4', 'Konsultasi dan partisipasi pekerja', 'Pekerja dikonsultasikan dan berpartisipasi (P2K3).', [], ['p2k3', 'konsultasi', 'partisipasi'], ['p2k3_committees', 'p2k3_meetings']),
                $c('6.1.2', 'Identifikasi bahaya dan penilaian risiko', 'Bahaya diidentifikasi dan risiko dinilai.', [], ['identifikasi bahaya', 'hirarc', 'hira', 'penilaian risiko'], ['hira', 'jsa']),
                $c('6.1.3', 'Kewajiban hukum dan persyaratan lain', 'Persyaratan hukum K3 ditentukan dan dipantau.', [], ['peraturan', 'regulasi', 'persyaratan hukum'], ['regulations', 'reg_obligations', 'company_permits']),
                $c('6.1.4', 'Perencanaan tindakan', 'Tindakan menangani risiko dan peluang direncanakan.', [], ['rencana tindakan'], ['capa', 'hira']),
                $c('6.2', 'Sasaran K3', 'Sasaran K3 terukur dan perencanaan pencapaiannya.', [], ['sasaran k3'], ['objectives']),
                $c('7.2', 'Kompetensi', 'Kompetensi pekerja yang memengaruhi kinerja K3.', [], ['kompetensi', 'pelatihan'], ['trainings', 'training_records']),
                $c('7.3', 'Kesadaran', 'Pekerja sadar akan kebijakan, bahaya, dan hak menolak kerja berbahaya.', [], ['induksi', 'kesadaran'], ['training_records']),
                $c('7.4', 'Komunikasi', 'Komunikasi internal dan eksternal.', [], ['komunikasi'], ['p2k3_meetings']),
                $t7('45001'),
                $c('8.1.2', 'Menghilangkan bahaya dan mengurangi risiko K3', 'Hirarki pengendalian dan izin kerja diterapkan.', ['SOP', 'Instruksi Kerja'], ['pengendalian risiko', 'izin kerja'], ['hira', 'jsa', 'permits', 'inspections']),
                $c('8.1.3', 'Manajemen perubahan', 'Perubahan dinilai risikonya sebelum dilaksanakan.', [], ['perubahan', 'moc'], ['moc']),
                $c('8.1.4', 'Pengadaan, kontraktor, dan alih daya', 'Kontraktor dikendalikan dan dievaluasi.', [], ['kontraktor', 'pengadaan'], ['contractors', 'contractor_evaluations']),
                $c('8.2', 'Kesiapsiagaan dan tanggap darurat', 'Skenario darurat direncanakan dan diuji.', [], ['tanggap darurat', 'darurat'], ['emergency_plans', 'drills']),
                $c('9.1.1', 'Pemantauan, pengukuran, analisis, evaluasi', 'Kinerja K3 dipantau (paparan kerja, inspeksi).', [], ['pemantauan'], ['exposure', 'inspections']),
                $c('9.1.2', 'Evaluasi kepatuhan', 'Kepatuhan terhadap kewajiban hukum dievaluasi.', [], ['evaluasi kepatuhan'], ['reg_obligations', 'company_permits', 'audits']),
            ], $tail(), [
                $c('10.2', 'Insiden, ketidaksesuaian, dan tindakan korektif', 'Insiden diinvestigasi dan tindakan korektif ditindaklanjuti.', [], ['investigasi', 'tindakan korektif', 'insiden'], ['incidents', 'investigations', 'capa']),
                $c('10.3', 'Peningkatan berkelanjutan', 'Kinerja sistem K3 ditingkatkan.', [], ['peningkatan'], ['capa', 'objectives']),
            ]);
    }
    return [];
}

/** Urutan numerik nomor klausul (4.1 < 4.4 < 7.1.5 < 7.2 < 10.2) */
function ba_sort(array $list): array
{
    usort($list, function ($a, $b) {
        $x = array_map('intval', explode('.', $a['no'])); $y = array_map('intval', explode('.', $b['no']));
        for ($i = 0; $i < max(count($x), count($y)); $i++) { $d = ($x[$i] ?? 0) <=> ($y[$i] ?? 0); if ($d) return $d; }
        return 0;
    });
    return $list;
}

/** Rentang tanggal untuk satu tahun; null = semua tahun */
function ba_range(int $year): ?array { return $year >= 2000 && $year <= 2100 ? [$year . '-01-01', $year . '-12-31'] : null; }

/** Data satu sumber rekaman: [count, last, items[], err]. Di-cache per permintaan. */
function ba_source_data(string $key, string $stdShort, ?array $range): array
{
    static $cache = [];
    $ck = $key . '|' . $stdShort . '|' . ($range ? $range[0] : 'all');
    if (isset($cache[$ck])) return $cache[$ck];
    $def = ba_sources()[$key] ?? null;
    if (!$def) return $cache[$ck] = ['count' => 0, 'last' => null, 'items' => [], 'err' => true];
    try {
        $from = '`' . $def['table'] . '` r ' . ($def['join'] ?? '');
        $where = ['r.deleted_at IS NULL']; $args = [];
        if (!empty($def['std'])) {
            $vals = array_merge([$stdShort], $def['std']['extra'] ?? []);
            $where[] = $def['std']['col'] . ' IN (' . implode(',', array_fill(0, count($vals), '?')) . ')';
            $args = array_merge($args, $vals);
        }
        if ($range) { $where[] = '(' . $def['date'] . ') BETWEEN ? AND ?'; $args[] = $range[0]; $args[] = $range[1]; }
        $w = implode(' AND ', $where);
        $pdo = db();
        $s = $pdo->prepare('SELECT COUNT(*) AS n, MAX(' . $def['date'] . ') AS last FROM ' . $from . ' WHERE ' . $w);
        $s->execute($args); $h = $s->fetch();
        $items = [];
        if ((int)$h['n'] > 0) {
            $s = $pdo->prepare('SELECT r.id AS id, ' . $def['code'] . ' AS c, ' . $def['title'] . ' AS t, ' . $def['date'] . ' AS d FROM ' . $from . ' WHERE ' . $w . ' ORDER BY d DESC, r.id DESC LIMIT 3');
            $s->execute($args); $items = $s->fetchAll();
        }
        return $cache[$ck] = ['count' => (int)$h['n'], 'last' => $h['last'] ?: null, 'items' => $items, 'err' => false];
    } catch (Throwable $e) {
        error_log('QHSES bukti audit sumber ' . $key . ': ' . $e->getMessage());
        return $cache[$ck] = ['count' => 0, 'last' => null, 'items' => [], 'err' => true];
    }
}

/** Dokumen terkendali (bukan Usang) untuk satu standar; null bila tabel tidak dapat dibaca */
function ba_documents(string $stdShort): ?array
{
    try {
        $s = db()->prepare("SELECT id, doc_no, title, doc_type, rev_no, status, review_date, effective_date, notes FROM documents WHERE deleted_at IS NULL AND status <> 'Usang' AND standard IN (?, 'Terintegrasi') ORDER BY doc_no");
        $s->execute([$stdShort]);
        return $s->fetchAll();
    } catch (Throwable $e) { error_log('QHSES bukti audit dokumen: ' . $e->getMessage()); return null; }
}

/** Dokumen yang cocok dengan satu klausul */
function ba_match_docs(array $clause, array $docs): array
{
    if ($clause['no'] === '7.5') return $docs;
    $out = [];
    foreach ($docs as $d) {
        $hit = in_array((string)$d['doc_type'], $clause['types'], true);
        if (!$hit && $clause['kw']) {
            $hay = mb_strtolower((string)$d['title'] . ' ' . (string)$d['notes'] . ' ' . (string)$d['doc_no']);
            foreach ($clause['kw'] as $k) if (mb_strpos($hay, mb_strtolower($k)) !== false) { $hit = true; break; }
        }
        if ($hit) $out[] = $d;
    }
    return $out;
}

/** Temuan audit untuk satu standar (termasuk audit Internal); null bila tabel tidak dapat dibaca */
function ba_findings(string $stdShort, ?array $range): ?array
{
    try {
        $w = ['f.deleted_at IS NULL', '(a.standard IN (?, \'Internal\'))']; $args = [$stdShort];
        if ($range) { $w[] = 'a.audit_date BETWEEN ? AND ?'; $args[] = $range[0]; $args[] = $range[1]; }
        $s = db()->prepare('SELECT f.id, f.code, f.clause, f.grade, f.status, f.description, f.due_date, a.code AS audit_code FROM findings f JOIN audits a ON a.id = f.audit_id AND a.deleted_at IS NULL WHERE ' . implode(' AND ', $w) . ' ORDER BY f.code');
        $s->execute($args);
        $rows = $s->fetchAll();
        foreach ($rows as &$r) { $r['token'] = preg_match('/\d+(?:\.\d+)*/', (string)$r['clause'], $m) ? $m[0] : ''; }
        return $rows;
    } catch (Throwable $e) { error_log('QHSES bukti audit temuan: ' . $e->getMessage()); return null; }
}

/** Apakah temuan ber-nomor $token berlaku untuk klausul $no. Mengembalikan 'exact' | 'child' | 'parent' | null */
function ba_find_match(string $token, string $no): ?string
{
    if ($token === '') return null;
    if ($token === $no) return 'exact';
    if (strpos($token, $no . '.') === 0) return 'child';
    if (strpos($token, '.') !== false && strpos($no, $token . '.') === 0) return 'parent';
    return null;
}

/**
 * Susun seluruh tampilan bukti untuk satu standar.
 * @return array ['clauses' => [no => [...]], 'unmapped' => temuan tanpa klausul terpetakan, 'summary' => [...], 'hidden' => bool, 'errors' => []]
 */
function ba_build(string $std, int $year): array
{
    $meta = BA_STD[$std]; $short = $meta['short']; $range = ba_range($year);
    $canDoc = menu_can('documents') || menu_can('dokumen_daftar');
    $canFind = menu_can('findings');
    $docs = $canDoc ? ba_documents($short) : [];
    $finds = $canFind ? ba_findings($short, $range) : [];
    $errors = [];
    if ($docs === null) { $errors[] = 'Dokumen terkendali'; $docs = []; }
    if ($finds === null) { $errors[] = 'Temuan audit'; $finds = []; }
    $hidden = !$canDoc || !$canFind;
    $out = []; $mapped = [];
    $sum = ['total' => 0, 'full' => 0, 'part' => 0, 'none' => 0, 'open_find' => 0];
    foreach (ba_sort(ba_catalog($std)) as $cl) {
        $d = ba_match_docs($cl, $docs);
        $recs = [];
        foreach ($cl['src'] as $k) {
            $def = ba_sources()[$k] ?? null;
            if (!$def) continue;
            if (!menu_can($def['menu'])) { $hidden = true; continue; }
            $data = ba_source_data($k, $short, $range);
            if ($data['err']) { $errors[$def['label']] = $def['label']; continue; }
            $recs[$k] = $data;
        }
        $fs = [];
        foreach ($finds as $f) { $m = ba_find_match((string)$f['token'], $cl['no']); if ($m) { $f['match'] = $m; $fs[] = $f; $mapped[$f['id']] = true; } }
        $hasDoc = count($d) > 0;
        $hasRec = (bool)array_filter($recs, fn($x) => $x['count'] > 0);
        $needRec = (bool)$cl['src'];
        if (!$needRec) $st = $hasDoc ? 'full' : 'none';
        else $st = ($hasDoc && $hasRec) ? 'full' : (($hasDoc || $hasRec) ? 'part' : 'none');
        $open = count(array_filter($fs, fn($f) => $f['status'] !== 'Selesai'));
        $sum['total']++; $sum[$st]++;
        $out[$cl['no']] = $cl + ['docs' => $d, 'recs' => $recs, 'finds' => $fs, 'status' => $st, 'open_find' => $open];
    }
    $unmapped = array_values(array_filter($finds, fn($f) => empty($mapped[$f['id']])));
    $sum['open_find'] = count(array_filter($finds, fn($f) => $f['status'] !== 'Selesai'));
    return ['clauses' => $out, 'unmapped' => $unmapped, 'summary' => $sum, 'hidden' => $hidden, 'errors' => array_values($errors), 'meta' => $meta];
}

/** Sel CSV aman dari injeksi rumus spreadsheet */
function ba_csv_cell($v): string
{
    $v = (string)$v;
    return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
}
