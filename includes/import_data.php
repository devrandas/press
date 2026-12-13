<?php
/**
 * Impor data dari Excel / CSV: Karyawan, Pekerja Kontraktor, Kontraktor, Sertifikat Pekerja Kontraktor,
 * Aset (alat keselamatan), Bahan Kimia, dan Catatan Pelatihan.
 *
 * Satu mesin untuk semua modul: tiap modul hanya mendeklarasikan kolom, cara mengenali data yang sudah ada (keyf),
 * dan (bila perlu) aturan lintas kolom. Aturan validasi & hook SAMA dengan formulir "Tambah Data" di module.php
 * (validator modul, nilai bawaan, kode otomatis, token QR, status turunan, Jejak Audit), jadi data hasil impor
 * diperlakukan persis seperti data yang diketik manual. Berkas hasil Ekspor (ekspor.php) dapat diimpor kembali.
 */

const IMP_MAX_ROWS = 2000;
const IMP_MAX_BYTES = 5 * 1024 * 1024;

function imp_norm(string $s): string
{
    $s = preg_replace('/\([^)]*\)/u', '', $s);
    return preg_replace('/[^a-z0-9]/', '', mb_strtolower((string)$s));
}
function imp_norm_full(string $s): string { return preg_replace('/[^a-z0-9]/', '', mb_strtolower($s)); }   // tanpa membuang isi kurung (untuk pilihan)
function imp_lc($v): string { return mb_strtolower(trim((string)$v)); }

/** Modul yang punya impor (dipakai tombol di daftar) */
function imp_keys(): array { return ['employees', 'contractor_workers', 'contractors', 'contractor_certs', 'equipment', 'chemicals', 'training_records']; }

/** Spesifikasi satu kolom. $label null = pakai label field modul. Kolom dengan 'f' => null (virtual) tidak disimpan langsung. */
function imp_col(string $key, string $k, ?string $label, array $o = []): array
{
    $f = array_key_exists('f', $o) ? $o['f'] : $k;
    $fieldLabel = '';
    if ($f !== null) foreach (cfg()['modules'][$key]['fields'] as $fd) if ($fd['name'] === $f) { $fieldLabel = (string)$fd['label']; break; }
    $label = ($label ?? $fieldLabel) ?: $k;
    $alias = array_merge([imp_norm($label), imp_norm($k), imp_norm($fieldLabel)], $o['alias'] ?? []);
    return array_merge(['w' => 20], $o, ['k' => $k, 'f' => $f, 'label' => $label, 'alias' => array_values(array_unique(array_filter($alias)))]);
}

/** Tabel rujukan: kolom pencarian (teks yang boleh ditulis di sel; dua pertama dipakai mencocokkan), judul di lembar Referensi, kolom yang jadi dropdown */
function imp_ref_specs(): array
{
    return [
        'departments' => ['cols' => ['name', 'code'], 'head' => ['Departemen (nama)', 'Kode'], 'drop' => 0],
        'employees'   => ['cols' => ['nik', 'name'], 'head' => ['NIK', 'Nama Karyawan'], 'drop' => 0],
        'suppliers'   => ['cols' => ['name', 'code'], 'head' => ['Pemasok (nama)', 'Kode'], 'drop' => 0],
        'trainings'   => ['cols' => ['code', 'title'], 'head' => ['Kode Pelatihan', 'Judul Pelatihan'], 'drop' => 1],
        'contractors' => ['cols' => ['name', 'code', 'status'], 'head' => ['Kontraktor (nama)', 'Kode', 'Status Kerja Sama'], 'drop' => 0],
    ];
}

/** Muat tabel rujukan: ['map' => [teks huruf kecil => id | -1 (ganda)], 'rows' => [id => baris]] */
function imp_ref_load(string $table): array
{
    static $cache = [];
    if (isset($cache[$table])) return $cache[$table];
    $spec = imp_ref_specs()[$table] ?? null;
    if (!$spec) return $cache[$table] = ['map' => [], 'rows' => []];
    $map = []; $rows = [];
    $sel = 'id, ' . implode(', ', array_map(fn($c) => "`$c`", $spec['cols']));   // hanya kolom yang dipakai (tabel bisa berisi kolom foto / berkas besar)
    foreach (db()->query("SELECT $sel FROM `$table` WHERE deleted_at IS NULL ORDER BY id")->fetchAll() as $r) {
        $id = (int)$r['id']; $rows[$id] = $r;
        foreach (array_slice($spec['cols'], 0, 2) as $c) {
            $v = imp_lc($r[$c] ?? ''); if ($v === '') continue;
            $map[$v] = (isset($map[$v]) && $map[$v] !== $id) ? -1 : $id;
        }
    }
    return $cache[$table] = ['map' => $map, 'rows' => $rows];
}

/** Pekerja kontraktor per kontraktor, dikenali dari No. Identitas lalu nama: [cid => ['id' => [..], 'nm' => [..]]] (-1 = ganda) */
function imp_workers(): array
{
    static $w = null;
    if ($w !== null) return $w;
    $w = [];
    foreach (db()->query('SELECT id, contractor_id, name, id_no FROM contractor_workers WHERE deleted_at IS NULL ORDER BY id')->fetchAll() as $r) {
        $c = (int)$r['contractor_id']; $id = (int)$r['id'];
        foreach ([['id', imp_lc($r['id_no'])], ['nm', imp_lc($r['name'])]] as [$t, $v]) {
            if ($v === '') continue;
            $w[$c][$t][$v] = (isset($w[$c][$t][$v]) && $w[$c][$t][$v] !== $id) ? -1 : $id;
        }
    }
    return $w;
}

function imp_defs(): array
{
    $c = fn(string $key, string $k, ?string $label, array $o = []) => imp_col($key, $k, $label, $o);
    return [
        'employees' => [
            'title' => 'Karyawan', 'file' => 'templat_impor_karyawan.xlsx', 'unique' => 'NIK',
            'help' => ['Departemen diisi nama (atau kode) yang sudah ada di menu Departemen; pilih dari dropdown atau lihat lembar Referensi.', 'Status: Aktif atau Nonaktif (kosong = Aktif untuk karyawan baru).'],
            'preview' => ['nik', 'name', 'department', 'position', 'status'],
            'cols' => [
                $c('employees', 'nik', 'NIK', ['req' => 1, 'text' => 1, 'w' => 18, 'alias' => ['nomorindukkaryawan', 'noinduk', 'nip']]),
                $c('employees', 'name', 'Nama Lengkap', ['req' => 1, 'w' => 30, 'alias' => ['nama', 'namakaryawan']]),
                $c('employees', 'department', 'Departemen', ['f' => 'department_id', 'ref' => 'departments', 'w' => 24, 'alias' => ['dept', 'bagian', 'divisi', 'namadepartemen', 'kodedepartemen']]),
                $c('employees', 'position', 'Jabatan', ['w' => 24, 'alias' => ['posisi']]),
                $c('employees', 'phone', 'No. HP', ['text' => 1, 'w' => 16, 'alias' => ['hp', 'telepon', 'telp', 'nomorhp', 'nohptelepon']]),
                $c('employees', 'email', 'Email Kantor (SSO)', ['w' => 28, 'alias' => ['email', 'emailkantor', 'emailperusahaan', 'emailkaryawan', 'surel']]),
                $c('employees', 'join_date', 'Tanggal Masuk', ['w' => 16, 'alias' => ['tglmasuk', 'joindate', 'tanggalbergabung']]),
                $c('employees', 'status', 'Status', ['w' => 12, 'alias' => ['statuskaryawan']]),
            ],
            'keyf' => fn(array $r) => imp_lc($r['nik'] ?? '') !== '' ? imp_lc($r['nik']) : null,
            'keyfields' => ['nik'],
        ],
        'contractor_workers' => [
            'title' => 'Pekerja Kontraktor', 'file' => 'templat_impor_pekerja_kontraktor.xlsx', 'unique' => 'No. Identitas (atau nama bila kosong) pada kontraktor yang sama',
            'help' => ['Kontraktor diisi nama (atau kode) kontraktor yang SUDAH terdaftar di menu Kontraktor. Pekerja kontraktor Blacklist tidak dapat diimpor.',
                'Status Pekerja: Aktif, Nonaktif, atau Blacklist (kosong = Aktif). Metode Induksi: Online (QR) atau Tatap Muka.',
                'Bila Tanggal Induksi diisi dan "Induksi Berlaku Sampai" dikosongkan, masa berlaku dihitung otomatis seperti pada formulir. Nilai Induksi 0-100.',
                'Sertifikat pekerja diimpor terpisah (Impor Sertifikat Pekerja Kontraktor); status masuk dihitung otomatis.'],
            'preview' => ['contractor', 'name', 'id_no', 'status', 'induction_date'],
            'cols' => [
                $c('contractor_workers', 'contractor', 'Kontraktor', ['f' => 'contractor_id', 'ref' => 'contractors', 'req' => 1, 'w' => 30, 'alias' => ['namakontraktor', 'kodekontraktor', 'perusahaan']]),
                $c('contractor_workers', 'name', 'Nama Pekerja', ['req' => 1, 'w' => 28, 'alias' => ['nama', 'namalengkap']]),
                $c('contractor_workers', 'id_no', 'No. Identitas (KTP / Paspor)', ['text' => 1, 'w' => 24, 'alias' => ['noktp', 'ktp', 'paspor', 'nomoridentitas', 'idno', 'nik', 'nomorktp']]),
                $c('contractor_workers', 'position', 'Jabatan / Keahlian', ['w' => 24, 'alias' => ['jabatan', 'keahlian', 'posisi']]),
                $c('contractor_workers', 'phone', 'No. HP', ['text' => 1, 'w' => 16, 'alias' => ['hp', 'telepon', 'telp', 'nomorhp']]),
                $c('contractor_workers', 'status', 'Status Pekerja', ['w' => 14, 'alias' => ['status']]),
                $c('contractor_workers', 'induction_date', 'Tanggal Induksi', ['w' => 16, 'alias' => ['tglinduksi', 'induksi', 'inductiondate']]),
                $c('contractor_workers', 'induction_expiry', 'Induksi Berlaku Sampai', ['w' => 20, 'alias' => ['berlakusampai', 'masaberlakuinduksi', 'inductionexpiry']]),
                $c('contractor_workers', 'induction_score', 'Nilai Induksi', ['type' => 'int', 'min' => 0, 'max' => 100, 'w' => 12, 'alias' => ['nilai', 'skorinduksi', 'inductionscore']]),
                $c('contractor_workers', 'induction_method', 'Metode Induksi', ['w' => 16, 'alias' => ['metode', 'inductionmethod']]),
            ],
            'keyf' => function (array $r) {
                if (empty($r['contractor_id']) || (imp_lc($r['name'] ?? '') === '' && imp_lc($r['id_no'] ?? '') === '')) return null;
                return $r['contractor_id'] . '|' . (imp_lc($r['id_no'] ?? '') !== '' ? 'id:' . imp_lc($r['id_no']) : 'nm:' . imp_lc($r['name']));
            },
            'keyfields' => ['contractor_id'],
            'check' => function (array &$d, array $cell, array &$errs, ?array $before) {
                $ctr = imp_ref_load('contractors')['rows'][$d['contractor_id'] ?? 0] ?? null;
                if ($ctr && $ctr['status'] === 'Blacklist') $errs[] = 'Kontraktor berstatus Blacklist; pekerjanya tidak dapat didaftarkan.';
            },
        ],
        'contractors' => [
            'title' => 'Kontraktor', 'file' => 'templat_impor_kontraktor.xlsx', 'unique' => 'Nama kontraktor',
            'help' => ['Penanggung Jawab Internal diisi NIK (atau nama) karyawan yang sudah terdaftar.', 'Tingkat Risiko: Rendah / Sedang / Tinggi (kosong = Sedang). Status Kerja Sama: Aktif / Nonaktif / Blacklist (kosong = Aktif).',
                'Status prakualifikasi, kelengkapan dokumen, dan status akses dihitung otomatis; hasil prakualifikasi, dokumen, dan evaluasi tetap diinput di menu masing-masing.'],
            'preview' => ['name', 'business_field', 'risk_level', 'contract_end', 'status'],
            'cols' => [
                $c('contractors', 'name', 'Nama Kontraktor', ['req' => 1, 'w' => 32, 'alias' => ['nama', 'perusahaan', 'namaperusahaan']]),
                $c('contractors', 'business_field', 'Bidang Usaha', ['w' => 24, 'alias' => ['bidang']]),
                $c('contractors', 'scope', 'Ruang Lingkup Pekerjaan', ['w' => 30, 'alias' => ['lingkuppekerjaan', 'pekerjaan']]),
                $c('contractors', 'risk_level', 'Tingkat Risiko Pekerjaan', ['w' => 16, 'alias' => ['risiko', 'tingkatrisiko']]),
                $c('contractors', 'npwp', 'NPWP', ['text' => 1, 'w' => 22]),
                $c('contractors', 'address', 'Alamat', ['w' => 34]),
                $c('contractors', 'pic_name', 'Kontak (PIC Kontraktor)', ['w' => 24, 'alias' => ['pic', 'namapic', 'kontak']]),
                $c('contractors', 'phone', 'Telepon', ['text' => 1, 'w' => 16, 'alias' => ['nohp', 'hp', 'telp']]),
                $c('contractors', 'email', 'Email', ['w' => 26]),
                $c('contractors', 'contract_no', 'No. Kontrak / PO', ['w' => 20, 'alias' => ['nokontrak', 'nopo', 'nomorkontrak']]),
                $c('contractors', 'contract_start', 'Kontrak Mulai', ['w' => 16, 'alias' => ['mulaikontrak', 'tanggalmulai']]),
                $c('contractors', 'contract_end', 'Kontrak Berakhir', ['w' => 16, 'alias' => ['akhirkontrak', 'tanggalberakhir']]),
                $c('contractors', 'sponsor', 'Penanggung Jawab Internal', ['f' => 'sponsor_id', 'ref' => 'employees', 'w' => 22, 'alias' => ['sponsor', 'pemilikkontrak', 'penanggungjawab', 'sponsorinternal']]),
                $c('contractors', 'status', 'Status Kerja Sama', ['w' => 16, 'alias' => ['status']]),
                $c('contractors', 'status_note', 'Catatan Status', ['w' => 26, 'alias' => ['catatan', 'alasanblacklist']]),
            ],
            'keyf' => fn(array $r) => imp_lc($r['name'] ?? '') !== '' ? imp_lc($r['name']) : null,
            'keyfields' => [],
        ],
        'contractor_certs' => [
            'title' => 'Sertifikat Pekerja Kontraktor', 'file' => 'templat_impor_sertifikat_pekerja.xlsx', 'unique' => 'Pekerja + Jenis Sertifikat + No. Sertifikat (atau tanggal berakhir bila kosong)',
            'help' => ['Pekerja harus SUDAH terdaftar (impor Pekerja Kontraktor lebih dulu). Isi Kontraktor, lalu Nama Pekerja atau No. Identitasnya.',
                'Jenis Sertifikat dipilih dari daftar (dropdown). Berlaku Sampai kosong = tanpa batas waktu. Wajib untuk Pekerjaannya: Ya / Tidak (kosong = Ya).',
                'Status sertifikat (Berlaku / Segera Berakhir / Kedaluwarsa) dan status masuk pekerja dihitung otomatis.'],
            'preview' => ['contractor', 'worker', 'cert_type', 'cert_no', 'expiry_date'],
            'cols' => [
                $c('contractor_certs', 'contractor', 'Kontraktor', ['f' => null, 'ref' => 'contractors', 'req' => 1, 'w' => 30, 'alias' => ['namakontraktor', 'kodekontraktor']]),
                $c('contractor_certs', 'worker', 'Nama Pekerja / No. Identitas', ['f' => null, 'req' => 1, 'text' => 1, 'w' => 28, 'alias' => ['pekerja', 'namapekerja', 'noidentitas', 'noktp', 'nama']]),
                $c('contractor_certs', 'cert_type', 'Jenis Sertifikat', ['req' => 1, 'w' => 32, 'alias' => ['jenis', 'sertifikat']]),
                $c('contractor_certs', 'cert_no', 'No. Sertifikat / Lisensi', ['text' => 1, 'w' => 24, 'alias' => ['nosertifikat', 'nomorsertifikat', 'nolisensi']]),
                $c('contractor_certs', 'issuer', 'Penerbit', ['w' => 26, 'alias' => ['lembaga', 'lsp']]),
                $c('contractor_certs', 'issue_date', 'Tanggal Terbit', ['w' => 16, 'alias' => ['tglterbit', 'terbit']]),
                $c('contractor_certs', 'expiry_date', 'Berlaku Sampai', ['w' => 16, 'alias' => ['tanggalberakhir', 'kedaluwarsa', 'expiry']]),
                $c('contractor_certs', 'is_required', 'Wajib untuk Pekerjaannya?', ['w' => 16, 'alias' => ['wajib']]),
            ],
            'resolve' => function (array $cell, array &$d, array &$errs) {
                $ck = imp_lc($cell['contractor'] ?? ''); $wk = imp_lc($cell['worker'] ?? '');
                if ($ck === '' || $wk === '') return;
                $cid = imp_ref_load('contractors')['map'][$ck] ?? null;
                if ($cid === null) { $errs[] = 'Kontraktor "' . $cell['contractor'] . '" tidak ditemukan (lihat lembar Referensi).'; return; }
                if ($cid === -1) { $errs[] = 'Nama kontraktor "' . $cell['contractor'] . '" dipakai lebih dari satu kontraktor; tulis kodenya.'; return; }
                $w = imp_workers()[$cid] ?? [];
                $id = $w['id'][$wk] ?? ($w['nm'][$wk] ?? null);
                if ($id === null) $errs[] = 'Pekerja "' . $cell['worker'] . '" belum terdaftar pada kontraktor itu. Impor / daftarkan pekerja lebih dulu.';
                elseif ($id === -1) $errs[] = 'Nama pekerja "' . $cell['worker'] . '" ganda pada kontraktor itu; tulis No. Identitasnya.';
                else $d['worker_id'] = $id;
            },
            'keyf' => function (array $r) {
                if (empty($r['worker_id']) || imp_lc($r['cert_type'] ?? '') === '') return null;
                return $r['worker_id'] . '|' . imp_lc($r['cert_type']) . '|' . (imp_lc($r['cert_no'] ?? '') !== '' ? 'no:' . imp_lc($r['cert_no']) : 'ex:' . ($r['expiry_date'] ?? ''));
            },
            'keyfields' => ['worker_id'],
        ],
        'equipment' => [
            'title' => 'Aset (Alat Keselamatan)', 'file' => 'templat_impor_aset.xlsx', 'unique' => 'Kode Aset',
            'help' => ['Kode Aset wajib dan harus unik (mis. APAR-001).', 'Tipe: APAR, Hydrant, Kotak P3K, Eye Wash, Detektor Asap, Alat Angkat, atau Lainnya. Kondisi: Baik / Perlu Perbaikan / Rusak (kosong = Baik).'],
            'preview' => ['code', 'name', 'type', 'location', 'next_inspection'],
            'cols' => [
                $c('equipment', 'code', 'Kode Aset', ['req' => 1, 'text' => 1, 'w' => 16, 'alias' => ['kode']]),
                $c('equipment', 'name', 'Nama Aset', ['req' => 1, 'w' => 30, 'alias' => ['nama']]),
                $c('equipment', 'type', 'Tipe', ['w' => 18, 'alias' => ['jenis']]),
                $c('equipment', 'location', 'Lokasi', ['w' => 26]),
                $c('equipment', 'last_inspection', 'Inspeksi Terakhir', ['w' => 16]),
                $c('equipment', 'next_inspection', 'Inspeksi Berikutnya', ['w' => 18]),
                $c('equipment', 'condition', 'Kondisi', ['w' => 16]),
            ],
            'keyf' => fn(array $r) => imp_lc($r['code'] ?? '') !== '' ? imp_lc($r['code']) : null,
            'keyfields' => ['code'],
        ],
        'chemicals' => [
            'title' => 'Bahan Kimia', 'file' => 'templat_impor_bahan_kimia.xlsx', 'unique' => 'Nama bahan + Nomor CAS',
            'help' => ['Wujud, Kelas Kompatibilitas (utama), dan Satuan Stok wajib; pilih dari dropdown. Satuan Stok kosong = kg, Termasuk B3 kosong = Tidak, Status kosong = Aktif.',
                'Pemasok diisi nama (atau kode) pemasok yang sudah ada. Nomor CAS / UN divalidasi seperti pada formulir.',
                'Berkas SDS, stok, dan lokasi simpan diinput di menu Bahan Kimia & SDS (status SDS "Belum Ada SDS" sampai SDS diunggah).'],
            'preview' => ['name', 'cas_no', 'physical_state', 'compat_class', 'is_b3', 'unit'],
            'cols' => [
                $c('chemicals', 'name', 'Nama Bahan / Produk', ['req' => 1, 'w' => 30, 'alias' => ['nama', 'namabahan', 'namaproduk']]),
                $c('chemicals', 'cas_no', 'Nomor CAS', ['text' => 1, 'w' => 16, 'alias' => ['nocas', 'cas']]),
                $c('chemicals', 'supplier', 'Pemasok', ['f' => 'supplier_id', 'ref' => 'suppliers', 'w' => 24]),
                $c('chemicals', 'manufacturer', 'Produsen', ['w' => 22]),
                $c('chemicals', 'physical_state', 'Wujud', ['req' => 1, 'w' => 12, 'alias' => ['bentukfisik', 'keadaanfisik']]),
                $c('chemicals', 'compat_class', 'Kelas Kompatibilitas (utama)', ['req' => 1, 'w' => 24, 'alias' => ['kelaskompatibilitas', 'kelas']]),
                $c('chemicals', 'compat_class2', 'Kelas Kompatibilitas Kedua', ['w' => 24, 'alias' => ['kelaskompatibilitas2']]),
                $c('chemicals', 'signal_word', 'Kata Sinyal (GHS)', ['w' => 16, 'alias' => ['katasinyal']]),
                $c('chemicals', 'ghs_codes', 'Piktogram GHS', ['w' => 18, 'alias' => ['kodeghs', 'ghs']]),
                $c('chemicals', 'hazard_stmt', 'Pernyataan Bahaya (H-statement)', ['w' => 34, 'alias' => ['hstatement', 'pernyataanbahaya']]),
                $c('chemicals', 'is_b3', 'Termasuk B3', ['w' => 12, 'alias' => ['b3', 'bahanb3']]),
                $c('chemicals', 'un_no', 'Nomor UN', ['text' => 1, 'w' => 12, 'alias' => ['unno', 'nomorun']]),
                $c('chemicals', 'nab_value', 'NAB', ['w' => 10, 'alias' => ['nilaiambangbatas', 'nilainab']]),
                $c('chemicals', 'nab_unit', 'Satuan NAB', ['w' => 12]),
                $c('chemicals', 'ppe_required', 'APD yang Disyaratkan', ['w' => 28, 'alias' => ['apd']]),
                $c('chemicals', 'incompat_note', 'Tidak Boleh Dicampur / Didekatkan dengan', ['w' => 30, 'alias' => ['tidakboleh', 'inkompatibel']]),
                $c('chemicals', 'department', 'Departemen Pengguna', ['f' => 'department_id', 'ref' => 'departments', 'w' => 22, 'alias' => ['departemen']]),
                $c('chemicals', 'use_desc', 'Penggunaan / Proses', ['w' => 26, 'alias' => ['penggunaan']]),
                $c('chemicals', 'unit', 'Satuan Stok', ['w' => 12, 'alias' => ['satuan']]),
                $c('chemicals', 'status', 'Status', ['w' => 14]),
                $c('chemicals', 'notes', 'Catatan', ['w' => 26]),
            ],
            'keyf' => fn(array $r) => imp_lc($r['name'] ?? '') !== '' ? imp_lc($r['name']) . '|' . imp_lc($r['cas_no'] ?? '') : null,
            'keyfields' => [],
        ],
        'training_records' => [
            'title' => 'Catatan Pelatihan', 'file' => 'templat_impor_catatan_pelatihan.xlsx', 'unique' => 'Karyawan + Pelatihan + Tanggal',
            'help' => ['Karyawan diisi NIK (atau nama lengkap bila tidak ada yang sama). Pelatihan diisi judul (atau kode) yang sudah ada di menu Pelatihan.',
                'Berlaku Sampai diisi bila sertifikat punya masa berlaku; kosong = tanpa batas waktu (sama seperti formulir). Hasil: Lulus / Tidak Lulus (kosong = Lulus).',
                'Kode verifikasi QR sertifikat dibuat otomatis untuk setiap catatan baru.'],
            'preview' => ['employee', 'training', 'training_date', 'expiry_date', 'result'],
            'cols' => [
                $c('training_records', 'employee', 'Karyawan (NIK / Nama)', ['f' => 'employee_id', 'ref' => 'employees', 'req' => 1, 'text' => 1, 'w' => 24, 'alias' => ['nik', 'nikkaryawan', 'namakaryawan', 'nama']]),
                $c('training_records', 'training', 'Pelatihan (Judul / Kode)', ['f' => 'training_id', 'ref' => 'trainings', 'req' => 1, 'w' => 34, 'alias' => ['judulpelatihan', 'kodepelatihan', 'judul', 'namapelatihan']]),
                $c('training_records', 'training_date', 'Tanggal', ['req' => 1, 'w' => 16, 'alias' => ['tanggalpelatihan', 'tglpelatihan']]),
                $c('training_records', 'expiry_date', 'Berlaku Sampai', ['w' => 16, 'alias' => ['kedaluwarsa', 'tanggalberakhir']]),
                $c('training_records', 'score', 'Nilai', ['type' => 'int', 'min' => 0, 'max' => 100, 'w' => 10, 'alias' => ['skor']]),
                $c('training_records', 'certificate_no', 'No. Sertifikat', ['text' => 1, 'w' => 22, 'alias' => ['nosertifikat', 'nomorsertifikat']]),
                $c('training_records', 'result', 'Hasil', ['w' => 12]),
            ],
            'keyf' => fn(array $r) => (!empty($r['employee_id']) && !empty($r['training_id']) && !empty($r['training_date'])) ? $r['employee_id'] . '|' . $r['training_id'] . '|' . $r['training_date'] : null,
            'keyfields' => ['employee_id', 'training_id'],
            'check' => function (array &$d, array $cell, array &$errs, ?array $before) {
                if (!empty($d['expiry_date']) && !empty($d['training_date']) && $d['expiry_date'] < $d['training_date']) $errs[] = 'Berlaku Sampai tidak boleh sebelum Tanggal pelatihan.';
            },
        ],
    ];
}

/** Pilihan dari teks bebas: cocok persis (tanpa spasi/tanda baca), lalu tanpa isi kurung bila hanya satu yang cocok, lalu sinonim */
function imp_pick_option(string $v, array $opts): ?string
{
    $n = imp_norm_full($v);
    foreach ($opts as $o) if (imp_norm_full($o) === $n) return $o;
    $n2 = imp_norm($v); $hit = [];
    foreach ($opts as $o) if ($n2 !== '' && imp_norm($o) === $n2) $hit[] = $o;
    if (count($hit) === 1) return $hit[0];
    $syn = ['tidakaktif' => 'Nonaktif', 'inactive' => 'Nonaktif', 'active' => 'Aktif', 'online' => 'Online (QR)', 'qr' => 'Online (QR)', 'onlineqr' => 'Online (QR)', 'offline' => 'Tatap Muka', 'langsung' => 'Tatap Muka',
        'yes' => 'Ya', 'y' => 'Ya', 'no' => 'Tidak', 'n' => 'Tidak', 'pass' => 'Lulus', 'fail' => 'Tidak Lulus'];
    if (isset($syn[$n]) && in_array($syn[$n], $opts, true)) return $syn[$n];
    return null;
}

/** Tanggal dari berbagai format -> Y-m-d, '' bila kosong, null bila tidak valid */
function imp_date(string $v): ?string
{
    $v = trim($v);
    if ($v === '') return '';
    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:[ T].*)?$/', $v, $m)) { [$y, $mo, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]]; }
    elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})$/', $v, $m)) { [$d, $mo, $y] = [(int)$m[1], (int)$m[2], (int)$m[3]]; if ($y < 100) $y += 2000; }
    elseif (preg_match('/^(\d{1,2})[\s,.-]+([A-Za-z]+)[\s,.-]+(\d{4})$/u', $v, $m)) {
        $names = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'ags' => 8, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];
        $mo = $names[mb_strtolower(mb_substr($m[2], 0, 3))] ?? 0; [$d, $y] = [(int)$m[1], (int)$m[3]];
    }
    elseif (is_numeric($v) && (float)$v > 20000 && (float)$v < 80000) return xlsx_serial_to_date((float)$v) ?: null;
    else return null;
    return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
}

/** Cari baris judul kolom dalam 15 baris pertama. [indeksBaris, [indeksKolom => kunciKolom]] atau null */
function imp_find_header(array $rows, array $def): ?array
{
    $alias = [];
    foreach ($def['cols'] as $c) foreach ($c['alias'] as $a) $alias[$a] = $alias[$a] ?? $c['k'];
    $best = null;
    foreach ($rows as $ri => $row) {
        if ($ri > 14) break;
        $map = []; $seen = [];
        foreach ($row as $ci => $cell) {
            $n = imp_norm((string)$cell);
            if ($n !== '' && isset($alias[$n]) && !isset($seen[$alias[$n]])) { $map[$ci] = $alias[$n]; $seen[$alias[$n]] = 1; }
        }
        if (count($map) >= 2 && (!$best || count($map) > count($best[1]))) $best = [$ri, $map];
        if ($best && count($best[1]) >= count($def['cols'])) break;
    }
    return $best;
}

function imp_schema_ready(string $T): bool
{
    if (in_array($T, kont_tables(), true)) return kont_ensure_schema();
    if (in_array($T, kim_tables(), true)) return kim_ensure_schema();
    return true;
}
/** Validator modul yang sama dengan module.php (modul yang diimpor hanya memakai validator Kontraktor dan Bahan Kimia) */
function imp_validate(string $T, array $d, ?array $before): array
{
    if (in_array($T, kont_tables(), true)) return kont_validate($T, $d, $before);
    if (in_array($T, kim_tables(), true)) return kim_validate($T, $d, $before);
    return [];
}

/** Ubah satu sel menjadi nilai tersimpan. [nilai, pesanError|null] */
function imp_parse(array $c, array $f, string $v, array $refs): array
{
    $label = $c['label'];
    $type = $c['type'] ?? (!empty($c['ref']) ? 'ref' : ($f['type'] ?? 'text'));
    if ($type === 'ref') {
        $map = $refs[$c['ref']]['map'];
        $m = $map[imp_lc($v)] ?? null;
        if ($m === null && preg_match('/^(.+?)\s+[-·]\s+(.+)$/u', $v, $mm)) {   // bentuk label hasil Ekspor: "NIK - Nama" / "KODE · Nama"
            foreach ([imp_lc($mm[1]), imp_lc($mm[2])] as $try) if (isset($map[$try])) { $m = $map[$try]; break; }
        }
        if ($m === null) return [null, $label . ' "' . $v . '" tidak ditemukan (lihat lembar Referensi pada templat).'];
        if ($m === -1) return [null, $label . ' "' . $v . '" cocok dengan lebih dari satu data; tulis kode / NIK-nya.'];
        return [$m, null];
    }
    if ($type === 'select' && !empty($f['opts'])) {
        $o = imp_pick_option($v, $f['opts']);
        return $o === null ? [null, $label . ' "' . $v . '" tidak dikenal (pilihan: ' . implode(', ', $f['opts']) . ').'] : [$o, null];
    }
    if ($type === 'date') {
        $dt = imp_date($v);
        return ($dt === null || $dt === '') ? [null, $label . ' "' . $v . '" bukan tanggal yang valid (gunakan dd-mm-yyyy atau yyyy-mm-dd).'] : [$dt, null];
    }
    if ($type === 'int' || $type === 'num') {
        $ok = $type === 'int' ? preg_match('/^-?\d+([.,]0+)?$/', $v) : preg_match('/^-?\d+([.,]\d+)?$/', $v);
        if (!$ok) return [null, $label . ($type === 'int' ? ' harus berupa angka bulat.' : ' harus berupa angka.')];
        $n = $type === 'int' ? (int)str_replace(',', '.', $v) : (float)str_replace(',', '.', $v);
        $min = $c['min'] ?? ($f['min'] ?? null); $max = $c['max'] ?? ($f['max'] ?? null);
        if ($min !== null && $n < $min) return [null, $label . ' minimal ' . $min . '.'];
        if ($max !== null && $n > $max) return [null, $label . ' maksimal ' . $max . '.'];
        return [$n, null];
    }
    if ($type === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL) && strpos($v, '@') === false) return [null, 'Format email tidak valid.'];
    $lim = ($f['type'] ?? 'text') === 'textarea' ? 4000 : 190;
    if (mb_strlen($v) > $lim) return [null, $label . ' terlalu panjang (maks. ' . $lim . ' karakter).'];
    return [$v, null];
}

function imp_same($a, $b): bool
{
    if (is_numeric($a) && is_numeric($b)) return abs((float)$a - (float)$b) < 1e-9;
    return (string)$a === (string)$b;
}

function imp_label(array $def, string $f): string
{
    foreach ($def['cols'] as $c) if (($c['f'] ?? null) === $f) return $c['label'];
    return $f;
}

/**
 * Validasi seluruh baris dan tentukan aksinya. Tidak menulis apa pun ke database.
 * $mode: 'skip' (lewati bila sudah ada) | 'update' (perbarui yang sudah ada; sel kosong tidak menimpa)
 * Mengembalikan ['fatal' => ?string, 'items' => [...], 'count' => [...], 'pcols' => [kolom pratinjau]]
 */
function imp_prepare(string $key, array $rows, string $mode): array
{
    $def = imp_defs()[$key]; $M = cfg()['modules'][$key]; $T = $M['table']; $pdo = db();
    $pcols = array_values(array_filter($def['cols'], fn($c) => in_array($c['k'], $def['preview'], true)));
    $res = ['fatal' => null, 'items' => [], 'count' => ['new' => 0, 'update' => 0, 'skip' => 0, 'error' => 0], 'pcols' => $pcols];
    $h = imp_find_header($rows, $def);
    if (!$h) { $res['fatal'] = 'Judul kolom tidak dikenali. Gunakan templat dari tombol "Unduh Templat Excel" (atau berkas hasil Ekspor) dan jangan mengubah judul kolomnya.'; return $res; }
    [$hRow, $map] = $h; $have = array_flip($map);
    foreach ($def['cols'] as $c) if (!empty($c['req']) && !isset($have[$c['k']])) { $res['fatal'] = 'Kolom wajib "' . $c['label'] . '" tidak ditemukan di berkas.'; return $res; }

    $F = []; foreach ($M['fields'] as $f) $F[$f['name']] = $f;
    $refs = []; foreach ($def['cols'] as $c) if (!empty($c['ref'])) $refs[$c['ref']] = imp_ref_load($c['ref']);
    $keyf = $def['keyf'];

    // data yang sudah ada (hanya kolom modul; tabel bisa memuat kolom foto / berkas besar yang tak diperlukan)
    $names = array_values(array_filter(array_map(fn($f) => $f['type'] === 'password' ? null : $f['name'], $M['fields'])));
    $sel = 'id, ' . implode(', ', array_map(fn($n) => "`$n`", $names));
    $existing = [];
    foreach ($pdo->query("SELECT $sel FROM `$T` WHERE deleted_at IS NULL ORDER BY id")->fetchAll() as $r) { $k = $keyf($r); if ($k !== null && !isset($existing[$k])) $existing[$k] = $r; }

    $seenKeys = []; $n = 0;
    foreach ($rows as $ri => $row) {
        if ($ri <= $hRow) continue;
        $cell = [];
        foreach ($map as $ci => $k) $cell[$k] = trim((string)($row[$ci] ?? ''));
        if (!array_filter($cell, fn($v) => $v !== '')) continue;   // baris kosong
        if (++$n > IMP_MAX_ROWS) { $res['fatal'] = 'Berkas berisi lebih dari ' . IMP_MAX_ROWS . ' baris data. Bagi menjadi beberapa berkas.'; return $res; }

        $errs = []; $d = []; $show = $cell;
        foreach ($def['cols'] as $c) {
            $k = $c['k']; if (!isset($have[$k])) continue;
            $v = $cell[$k] ?? '';
            if ($v === '') { if (!empty($c['req'])) $errs[] = $c['label'] . ' wajib diisi.'; continue; }
            if ($c['f'] === null) continue;   // kolom virtual: ditangani 'resolve'
            [$val, $err] = imp_parse($c, $F[$c['f']] ?? [], $v, $refs);
            if ($err !== null) { $errs[] = $err; continue; }
            $d[$c['f']] = $val;
            if (is_string($val) && ($c['type'] ?? ($F[$c['f']]['type'] ?? '')) === 'date') $show[$k] = $val;
        }
        if (!empty($def['resolve'])) $def['resolve']($cell, $d, $errs);

        $uk = $keyf($d); $before = null;
        if ($uk === null) { if (!$errs) $errs[] = 'Data tidak dapat dikenali (kolom kunci kosong).'; }
        else {
            $before = $existing[$uk] ?? null;
            if (isset($seenKeys[$uk])) $errs[] = 'Duplikat dengan baris ' . $seenKeys[$uk] . ' di berkas ini.';
            else $seenKeys[$uk] = $ri + 1;
        }
        if (!$before) {   // data baru: nilai bawaan formulir untuk kolom yang dikosongkan
            foreach ($def['cols'] as $c) if ($c['f'] !== null && !isset($d[$c['f']]) && isset($F[$c['f']]['default'])) $d[$c['f']] = $F[$c['f']]['default'];
        }
        if (!empty($def['check'])) $def['check']($d, $cell, $errs, $before);
        if (!$errs) {
            $chk = $before ? array_merge($before, $d) : $d;
            foreach (imp_validate($T, $chk, $before) as $m) $errs[] = $m;
        }

        $item = ['row' => $ri + 1, 'show' => array_intersect_key($show, array_flip($def['preview'])), 'msgs' => [], 'id' => null, 'd' => [], 'action' => 'new'];
        if ($errs) { $item['action'] = 'error'; $item['msgs'] = $errs; }
        elseif ($before) {
            if ($mode !== 'update') { $item['action'] = 'skip'; $item['msgs'][] = 'Sudah terdaftar; dilewati.'; }
            else {
                $chg = [];
                foreach ($d as $f => $v) {
                    if ($v === null || in_array($f, $def['keyfields'], true)) continue;   // sel kosong tidak menimpa; kolom kunci tidak diubah
                    if (!imp_same($before[$f] ?? null, $v)) $chg[$f] = $v;
                }
                if (!$chg) { $item['action'] = 'skip'; $item['msgs'][] = 'Sudah terdaftar dan tidak ada perubahan.'; }
                else { $item['action'] = 'update'; $item['id'] = (int)$before['id']; $item['d'] = $chg; $item['msgs'][] = 'Diperbarui: ' . implode(', ', array_map(fn($f) => imp_label($def, $f), array_keys($chg))) . '.'; }
            }
        } else { $item['action'] = 'new'; $item['d'] = $d; }
        $res['count'][$item['action']]++;
        $res['items'][] = $item;
    }
    if (!$res['items']) $res['fatal'] = 'Tidak ada baris data di berkas. Isi data mulai baris kedua pada lembar "Data".';
    return $res;
}

/**
 * Simpan hasil imp_prepare (hanya baris new / update). Setiap baris diproses lewat alur yang sama dengan formulir.
 * Mengembalikan ['new' => n, 'update' => n, 'failed' => [[baris, pesan], ...]]
 */
function imp_commit(string $key, array $items, string $fileName): array
{
    $cfg = cfg(); $M = $cfg['modules'][$key]; $T = $M['table']; $F = $M['fields']; $pdo = db();
    $out = ['new' => 0, 'update' => 0, 'failed' => []];
    foreach ($items as $it) {
        if (!in_array($it['action'], ['new', 'update'], true)) continue;
        $d = $it['d'];
        try {
            $pdo->beginTransaction();
            foreach ($F as $f) if (!empty($f['computed']) && !isset($d[$f['name']])) $d[$f['name']] = null;
            if ($it['action'] === 'update') {
                $id = (int)$it['id']; $before = audit_fetch($T, $id);
                if (!$before) throw new RuntimeException('Data sudah dihapus sejak pratinjau.');
                hook_before_save($T, $d, $id);
                $set = implode(',', array_map(fn($c) => "`$c`=:$c", array_keys($d)));
                $pdo->prepare("UPDATE `$T` SET $set WHERE id=:__id")->execute($d + ['__id' => $id]);
                hook_after_save($T, $id, $before);
                audit_after_save($M, $T, $id, $before, audit_fetch($T, $id));
            } else {
                hook_before_save($T, $d, null);
                $cols = implode(',', array_map(fn($c) => "`$c`", array_keys($d))); $ph = implode(',', array_map(fn($c) => ":$c", array_keys($d)));
                $pdo->prepare("INSERT INTO `$T` ($cols) VALUES ($ph)")->execute($d);
                $id = (int)$pdo->lastInsertId();
                foreach ($F as $f) if (!empty($f['auto'])) $pdo->prepare("UPDATE `$T` SET `{$f['name']}`=? WHERE id=?")->execute([sprintf('%s-%s-%04d', $f['auto'], date('Y'), $id), $id]);
                hook_after_insert($T, $d, $id);
                hook_after_save($T, $id, null);
                audit_after_save($M, $T, $id, null, audit_fetch($T, $id));
            }
            if ($T === 'employees') access_sync_employee($id);
            $pdo->commit();
            $out[$it['action']]++;   // dihitung hanya setelah benar-benar tersimpan
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $msg = ($e instanceof PDOException && $e->getCode() === '23000') ? 'Data duplikat (nilai unik sudah dipakai).' : (APP_DEBUG ? $e->getMessage() : 'Gagal menyimpan baris ini.');
            if (!APP_DEBUG) error_log('QHSES impor baris ' . $it['row'] . ' gagal: ' . $e->getMessage());
            $out['failed'][] = [$it['row'], $msg];
        }
    }
    audit_log('import', $T, null, null, 'Impor Excel ' . $M['title'] . ' dari "' . mb_substr($fileName, 0, 120) . '": ' . $out['new'] . ' baru, ' . $out['update'] . ' diperbarui, ' . count($out['failed']) . ' gagal');
    return $out;
}

/** Templat Excel: lembar Data (judul kolom + dropdown), Petunjuk, Referensi (daftar rujukan & pilihan) */
function imp_template_sheets(string $key): array
{
    $def = imp_defs()[$key]; $M = cfg()['modules'][$key]; $cols = $def['cols'];
    $F = []; foreach ($M['fields'] as $f) $F[$f['name']] = $f;
    $head = array_map(fn($c) => $c['label'] . (!empty($c['req']) ? ' *' : ''), $cols);
    $text = []; $req = []; $widths = [];
    foreach ($cols as $i => $c) { if (!empty($c['text'])) $text[] = $i; $req[$i] = !empty($c['req']); $widths[$i] = $c['w']; }

    // lembar Referensi: kolom-kolom daftar (tabel rujukan, lalu pilihan tiap field pilihan)
    $refCols = []; $refDone = [];
    foreach ($cols as $c) {
        if (!empty($c['ref']) && !isset($refDone[$c['ref']])) {
            $spec = imp_ref_specs()[$c['ref']]; $rows = imp_ref_load($c['ref'])['rows']; $start = count($refCols);
            foreach ($spec['cols'] as $j => $col) $refCols[] = [$spec['head'][$j] ?? $col, array_map(fn($r) => (string)($r[$col] ?? ''), array_values($rows))];
            $refDone[$c['ref']] = $start + $spec['drop'];
        }
    }
    $selIdx = [];
    foreach ($cols as $i => $c) {
        $f = $F[$c['f'] ?? ''] ?? null;
        if ($f && ($f['type'] ?? '') === 'select' && !empty($f['opts']) && ($c['type'] ?? 'select') === 'select') { $selIdx[$i] = count($refCols); $refCols[] = [$c['label'], $f['opts']]; }
    }
    $nrows = 0; foreach ($refCols as $rc) $nrows = max($nrows, count($rc[1]));
    $refRows = $refCols ? [array_column($refCols, 0)] : [['(tidak ada daftar)']];
    for ($r = 0; $r < $nrows; $r++) { $line = []; foreach ($refCols as $rc) $line[] = $rc[1][$r] ?? ''; $refRows[] = $line; }
    $rng = fn(int $ci) => 'Referensi!$' . xlsx_col($ci) . '$2:$' . xlsx_col($ci) . '$' . max(2, count($refCols[$ci][1]) + 1);   // sepanjang isi kolom itu sendiri (tanpa baris kosong di dropdown)
    $valid = [];
    foreach ($cols as $i => $c) {
        if (!empty($c['ref'])) { if (!empty($refCols[$refDone[$c['ref']]][1])) $valid[] = [$i, $rng($refDone[$c['ref']]), true]; }   // boleh mengetik kode / nama lain: peringatan, bukan penolakan
        elseif (isset($selIdx[$i])) $valid[] = [$i, $rng($selIdx[$i])];
    }
    $data = ['name' => 'Data', 'rows' => [$head], 'widths' => $widths, 'req' => $req, 'text' => $text, 'lists' => $valid, 'maxrow' => 1000];

    $p = [['Petunjuk Impor ' . $def['title']], [''], ['1. Isi data mulai baris 2 pada lembar "Data". Jangan mengubah / menghapus judul kolom di baris 1.'],
        ['2. Kolom bertanda * wajib diisi (judul berwarna hijau tua). Kolom lain boleh dikosongkan.']];
    $n = 3; foreach ($def['help'] as $line) $p[] = [($n++) . '. ' . $line];
    $p[] = [($n++) . '. Tanggal: tulis dd-mm-yyyy (mis. 17-08-2026) atau yyyy-mm-dd, atau gunakan format tanggal Excel.'];
    $p[] = [($n++) . '. Kolom yang berisi nomor (NIK, No. Identitas, No. HP, dst.) sudah berformat Teks agar angka 0 di depan dan nomor panjang tidak rusak. Jangan ubah formatnya; bila menempelkan dari file lain, tempel sebagai "Values only".'];
    $p[] = [($n++) . '. Data yang sudah ada dikenali dari: ' . $def['unique'] . '. Saat impor Anda memilih: lewati data yang sudah ada, atau perbarui (sel kosong tidak menimpa data lama).'];
    $p[] = [($n++) . '. Maksimal ' . IMP_MAX_ROWS . ' baris per berkas. Pratinjau ditampilkan lebih dulu; tidak ada data tersimpan sebelum Anda menekan tombol Impor.'];
    $pet = ['name' => 'Petunjuk', 'rows' => $p, 'widths' => [120], 'wrap' => true, 'bold' => [0 => true]];
    $nc = max(1, count($refCols));
    $rf = ['name' => 'Referensi', 'rows' => $refRows, 'widths' => array_fill(0, $nc, 26), 'req' => array_fill(0, $nc, true)];
    return [$data, $pet, $rf];
}
