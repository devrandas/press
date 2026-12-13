<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/approval_ui.php';
require_once __DIR__ . '/includes/grup.php';
require_once __DIR__ . '/includes/pelatihan.php';
require_once __DIR__ . '/includes/pencarian.php';
require_once __DIR__ . '/includes/import_data.php';
require_once __DIR__ . '/includes/ekspor.php';
require_login();

$cfg = cfg(); $key = $_GET['m'] ?? '';
if (!isset($cfg['modules'][$key])) { http_response_code(404); exit('Modul tidak ditemukan'); }
$M = $cfg['modules'][$key]; $T = $M['table']; $F = $M['fields']; $pdo = db();
if (!empty($M['admin_only']) && user()['role'] !== 'admin') { http_response_code(403); exit('Akses ditolak'); }
if (empty($M['admin_only'])) menu_require($key);   // Akses Menu User: modul harus termasuk menu akun ini
$canW = module_can_write($T); $canD = can_delete();
if (in_array($T, mutu_tables(), true) && !mutu_ensure_schema()) {
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul Mutu membutuhkan tabel <code>suppliers</code>, <code>supplier_evaluations</code>, <code>measuring_instruments</code>, <code>ncr</code>, <code>calibration_records</code>, dan <code>complaints</code>. '
        . 'Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_mutu.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
}
if (in_array($T, moc_tables(), true) && !moc_ensure_schema()) moc_require_ready();
if (in_array($T, pdp_tables(), true) && !pdp_ensure_schema()) pdp_require_ready();
if (in_array($T, kont_tables(), true) && !kont_ensure_schema()) {
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul Kontraktor, Tamu &amp; Induksi membutuhkan beberapa tabel baru. Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_kontraktor.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
}
if (in_array($T, csms_tables(), true) && !csms_ensure_schema()) {
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul CSMS (Pelanggaran &amp; Sanksi, Evaluasi Kinerja, Penutupan Kontrak Kontraktor) membutuhkan tabel <code>contractor_violations</code>, <code>contractor_perf</code>, dan <code>contractor_closeouts</code> serta modul Kontraktor yang sudah aktif. '
        . 'Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_kontraktor.sql</code> bila belum, lalu <code>migrate_csms.sql</code> di phpMyAdmin, dan muat ulang halaman ini.</p>');
}
if (in_array($T, sasaran_tables(), true) && !sasaran_ensure_schema()) {
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul Sasaran &amp; Tinjauan Manajemen membutuhkan tabel <code>objectives</code>, <code>objective_progress</code>, <code>management_reviews</code>, dan <code>review_actions</code>. Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_sasaran.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
}
if (in_array($T, p2k3_tables(), true) && !p2k3_ensure_schema()) {
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul P2K3 membutuhkan tabel <code>p2k3_committees</code>, <code>p2k3_members</code>, <code>p2k3_meetings</code>, <code>p2k3_attendance</code>, dan <code>p2k3_actions</code>. Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_p2k3.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
}
if (in_array($T, kim_tables(), true) && !kim_ensure_schema()) {
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul Bahan Kimia &amp; SDS membutuhkan tabel <code>chem_locations</code>, <code>chemicals</code>, <code>chemical_sds</code>, dan <code>chemical_stock</code> (serta tabel <code>suppliers</code> dari modul Mutu). '
        . 'Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_mutu.sql</code> bila belum, lalu <code>migrate_kimia.sql</code> di phpMyAdmin, dan muat ulang halaman ini.</p>');
}
if (in_array($T, pjk_tables(), true) && !pjk_ensure_schema()) {
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul Pesawat &amp; Instalasi (PJK3) membutuhkan tabel <code>reg_equipment</code>, <code>reg_inspections</code>, dan <code>equipment_operators</code>. '
        . 'Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_pjk3.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
}
if (in_array($T, rg_tables(), true) && !rg_ensure_schema()) {
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul Kepatuhan Hukum membutuhkan kolom tambahan pada tabel <code>regulations</code> serta tabel <code>reg_obligations</code> dan <code>reg_evaluations</code>. '
        . 'Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE / ALTER). Jalankan <code>migrate_regulasi.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
}
if (in_array($T, izn_tables(), true) && !izn_ensure_schema()) {
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul Perizinan &amp; Sertifikasi membutuhkan tabel <code>company_permits</code>. '
        . 'Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_perizinan.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
}
if (in_array($T, lb3_tables(), true) && !lb3_ensure_schema()) {
    http_response_code(500);
    exit('<h3>Pembaruan database diperlukan</h3><p>Modul Limbah B3 membutuhkan tabel <code>lb3_codes</code>, <code>lb3_partners</code>, <code>lb3_permits</code>, <code>lb3_entries</code>, <code>lb3_shipments</code>, dan <code>lb3_reports</code>. '
        . 'Aplikasi tidak dapat membuatnya otomatis (user MySQL tanpa hak CREATE). Jalankan <code>migrate_limbah.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>');
}
$act = $_GET['a'] ?? 'list'; $id = (int)($_GET['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'GET' && in_array($T, pdp_medical_modules(), true)) pdp_log_access($T, $act === 'list' ? 'list' : 'record', $act === 'list' ? 0 : $id);   // UU PDP: setiap pembukaan data medis dicatat di Jejak Audit
// Catatan Pelatihan: sertifikat ber-QR; Program Pelatihan: latar sertifikat (warna / gambar) diatur Admin
$trnOk = in_array($T, ['trainings', 'training_records'], true) && trn_ensure_schema();
$certAdmin = $T === 'trainings' && $trnOk && (user()['role'] ?? '') === 'admin';
$certUp = null; $certLogoUp = null;
if ($T === 'trainings' && !$trnOk) { $F = array_values(array_filter($F, fn($f) => empty($f['cert']))); $M['fields'] = $F; }   // kolom belum ada: sembunyikan
if (in_array($T, csms_link_tables(), true) && !csms_links_ready()) { $F = array_values(array_filter($F, fn($f) => $f['name'] !== 'contractor_id')); $M['fields'] = $F; }   // kolom contractor_id belum ada: sembunyikan (migrate_csms.sql)
if ($T === 'capa' && !cft_ready()) { $F = array_values(array_filter($F, fn($f) => $f['name'] !== 'finding_id')); $M['fields'] = $F; }   // kolom capa.finding_id belum ada: sembunyikan (migrate_temuan_capa.sql)
$grpOn = grp_def($T) && grp_ready($T);   // JSA & HIRA: Langkah / Bahaya / Pengendalian berupa kelompok textarea (includes/grup.php)
$formFields = array_values(array_filter($F, fn($f) => empty($f['computed']) && empty($f['auto']) && !($grpOn && !empty($f['grouped'])) && (empty($f['cert']) || $certAdmin)));
$self = 'module.php?m=' . urlencode($key);
// CAPA: foto dokumentasi (butuh tabel capa_photos, lihat migrate_capa.sql)
$photoOk = false; $delIds = []; $upB = []; $upA = [];
if ($T === 'capa') { require_once __DIR__ . '/includes/capa.php'; $photoOk = capa_ready(); }
if (in_array($T, ['equipment', 'checklist_templates'], true)) require_once __DIR__ . '/includes/inspeksi.php';
// Laporan Insiden & Investigasi / RCA: foto wajib (butuh tabel record_photos, lihat migrate_records.sql)
$recE = null; $recOk = false; $recUp = [];
foreach (['incidents' => 'incident', 'investigations' => 'investigation'] as $tb => $en) if ($T === $tb) $recE = $en;
if ($recE) { require_once __DIR__ . '/includes/records.php'; $recOk = rec_ready(); }
// Karyawan: foto + Kartu ID ber-QR (butuh kolom photo_file & verify_token, lihat migrate_idcard.sql)
$empOk = false; $empUp = []; $empDel = false;
if ($T === 'employees') { require_once __DIR__ . '/includes/idcard.php'; $empOk = emp_ready(); }
if (($photoOk || $recOk || $empOk || $certAdmin) && $_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash('Ukuran total file melebihi batas server (' . ini_get('post_max_size') . '). Unggah lebih sedikit foto sekaligus.', 'red');
    header('Location: ' . $self); exit;
}

// ---------- POST: hapus (hapus lunak: data ditandai, bukan dibuang; dapat dipulihkan dari menu Data Terhapus)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'delete') {
    csrf_check(); if (!$canD) { http_response_code(403); exit('Akses ditolak'); }
    $delId = (int)($_POST['id'] ?? 0);
    if ($T === 'users' && $delId === (int)user()['id']) { flash('Tidak dapat menghapus akun yang sedang dipakai.', 'red'); header('Location: ' . $self); exit; }
    $before = audit_fetch($T, $delId);
    if (!$before) { flash('Data tidak ditemukan atau sudah dihapus.', 'red'); header('Location: ' . $self); exit; }
    if ($T === 'documents' && ($blk = doc_delete_block($delId))) { flash($blk, 'red'); header('Location: ' . $self); exit; }
    if ($blk = kont_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }
    if ($blk = sasaran_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }
    if ($blk = p2k3_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }
    if ($blk = pdp_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }
    if ($blk = moc_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }
    if ($blk = mutu_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }
    if ($blk = kim_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }
    if ($blk = lb3_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }
    if ($blk = pjk_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }
    if ($blk = rg_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }
    if ($blk = izn_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }
    if ($blk = csms_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }   // CSMS: evaluasi dirujuk penutupan, pelanggaran / penutupan Ditutup, kontraktor berjejak CSMS
    if ($blk = cft_delete_block($T, $delId)) { flash($blk, 'red'); header('Location: ' . $self); exit; }   // Temuan Audit yang punya CAPA
    if ($T === 'jsa' && ($usedBy = jsa_used_by($delId))) { flash('JSA ini dipakai oleh PTW ' . $usedBy . ' sehingga tidak dapat dihapus. Lepaskan dari PTW tersebut lebih dulu.', 'red'); header('Location: ' . $self); exit; }
    // aset yang sudah punya riwayat inspeksi tidak boleh dihapus (jejak audit)
    if ($T === 'equipment') {
        try {
            $c = $pdo->prepare('SELECT COUNT(*) FROM asset_inspections WHERE equipment_id=? AND deleted_at IS NULL'); $c->execute([$delId]);
            if ((int)$c->fetchColumn() > 0) { flash('Aset ini sudah memiliki riwayat inspeksi sehingga tidak dapat dihapus (jejak audit).', 'red'); header('Location: ' . $self); exit; }
        } catch (PDOException $e) { /* tabel inspeksi belum ada: tidak ada riwayat */ }
    }
    try {
        [$delAt, $delBy] = audit_del_params();
        $st = $pdo->prepare("UPDATE `$T` SET deleted_at=?, deleted_by=?" . ($T === 'users' ? ", is_active='Nonaktif'" : '') . " WHERE id=? AND deleted_at IS NULL");
        $st->execute([$delAt, $delBy, $delId]);
        if ($st->rowCount() > 0) {
            audit_log('delete', $T, $delId, audit_record_label($T, $before), 'Data dihapus (tersimpan, dapat dipulihkan dari menu Data Terhapus)');
            hook_after_save($T, $delId, $before);   // data turunan (kalibrasi, evaluasi pemasok) ikut disesuaikan
            if ($T === 'employees') access_sync_employee($delId);   // akun tertaut ikut dinonaktifkan
            flash('Data berhasil dihapus. Data masih tersimpan dan dapat dipulihkan dari menu Data Terhapus.');
        } else flash('Data tidak ditemukan atau sudah dihapus.', 'red');
    } catch (PDOException $e) { flash('Data tidak dapat dihapus: ' . (APP_DEBUG ? $e->getMessage() : 'terjadi kesalahan database.'), 'red'); }
    header('Location: ' . $self); exit;
}
// ---------- POST: simpan
$errors = []; $old = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'save') {
    csrf_check(); if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    $id = (int)($_POST['id'] ?? 0); $d = [];
    $before = $id ? audit_fetch($T, $id) : null;     // kondisi sebelum diubah (untuk jejak audit)
    if ($id && !$before) { flash('Data tidak ditemukan atau sudah dihapus.', 'red'); header('Location: ' . $self); exit; }
    if ($id && !row_can_edit($T, $before)) { http_response_code(403); exit('Akses ditolak: Anda hanya dapat mengubah data milik sendiri' . ($T === 'jsa' ? ' yang masih berstatus Draft.' : '.')); }
    if (access_scoped($T)) access_force_post($T);   // foreman: pemilik data & status JSA tidak bisa dipalsukan
    $postName = $T === 'users' ? access_employee_name((int)($_POST['employee_id'] ?? 0)) : (string)($_POST['name'] ?? '');
    foreach ($formFields as $f) {
        $n = $f['name']; $v = trim((string)($_POST[$n] ?? '')); $old[$n] = $v;
        if (!empty($f['req']) && $v === '' && !($f['type'] === 'password' && $id)) $errors[$n] = $f['label'] . ' wajib diisi.';
        if ($f['type'] === 'password') {
            if ($v === '') continue;
            $iss = sec_password_issues($v, (string)($_POST['email'] ?? ''), $postName);
            if ($iss) { $errors[$n] = 'Password harus ' . implode(', ', $iss) . '.'; continue; }
            $d[$n] = password_hash($v, PASSWORD_DEFAULT);
            if ($T === 'users') {   // password diatur admin: pengguna wajib menggantinya sendiri, sesi lama berakhir
                $d['password_changed_at'] = sec_now();
                $d['must_change_password'] = ((int)($_POST['id'] ?? 0) === (int)user()['id']) ? 0 : 1;
                if ((int)($_POST['id'] ?? 0) === (int)user()['id']) $_SESSION['user']['pv'] = $d['password_changed_at'];
            }
            continue;
        }
        if ($v === '') { $d[$n] = null; continue; }
        if ($f['type'] === 'color' && !preg_match('/^#[0-9a-fA-F]{6}$/', $v)) { $errors[$n] = $f['label'] . ' tidak valid.'; continue; }
        if (in_array($f['type'], ['int', 'num'], true) && !is_numeric($v)) { $errors[$n] = $f['label'] . ' harus berupa angka.'; continue; }
        if ($f['type'] === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL) && strpos($v, '@') === false) $errors[$n] = 'Format email tidak valid.';
        if ($f['type'] === 'int') $v = (int)$v; elseif ($f['type'] === 'num') $v = (float)$v;
        if (in_array($f['type'], ['int', 'num'], true)) {   // batas nilai opsional per field (min / max di modules.json)
            if (isset($f['min']) && $v < $f['min']) { $errors[$n] = $f['label'] . ' minimal ' . $f['min'] . '.'; continue; }
            if (isset($f['max']) && $v > $f['max']) { $errors[$n] = $f['label'] . ' maksimal ' . $f['max'] . '.'; continue; }
        }
        $d[$n] = $v;
    }
    if ($photoOk) {
        $upB = capa_files('photos_before'); $upA = capa_files('photos_after');
        $delIds = array_map('intval', (array)($_POST['del_photo'] ?? []));
        if (($_POST['status'] ?? '') === 'Selesai' || trim((string)($_POST['completed_date'] ?? '')) !== '') {
            $keep = $id ? count(array_filter(capa_photos($id), fn($ph) => !in_array((int)$ph['id'], $delIds, true))) : 0;
            $new = count(array_filter(array_merge($upB, $upA), fn($f) => $f['error'] === UPLOAD_ERR_OK));
            if ($keep + $new < 1) $errors['status'] = 'Foto bukti wajib dilampirkan sebelum CAPA ditandai Selesai (pilih ulang file foto bila baru saja memilihnya).';
        }
    }
    if ($certAdmin) { $cu = capa_files('cert_bg'); $certUp = $cu[0] ?? null; $cl = capa_files('cert_logo'); $certLogoUp = $cl[0] ?? null; }
    if ($empOk) { $empUp = capa_files('emp_photo'); $empDel = !empty($_POST['del_emp_photo']); }
    if ($recOk) {
        foreach (rec_def($recE)['kinds'] as $ki => $kn) $recUp[$kn] = capa_files('rec_photos_' . $ki);
        $delIds = array_map('intval', (array)($_POST['del_photo'] ?? []));
        // Insiden: foto selalu wajib. RCA: wajib bila Akar Penyebab sudah diisi atau status Selesai.
        $needPhoto = $recE === 'incident' || trim((string)($_POST['status'] ?? '')) === 'Selesai' || trim((string)($_POST['root_cause'] ?? '')) !== '';
        if ($needPhoto) {
            $keep = $id ? count(array_filter(rec_photos($recE, $id), fn($ph) => !in_array((int)$ph['id'], $delIds, true))) : 0;
            $new = 0; foreach ($recUp as $fl) $new += count(array_filter($fl, fn($f) => $f['error'] === UPLOAD_ERR_OK));
            if ($keep + $new < 1) $errors['_photo'] = ($recE === 'incident' ? 'Laporan insiden wajib dilengkapi minimal satu foto.' : 'RCA wajib dilengkapi minimal satu foto bukti sebelum akar penyebab diisi atau status Selesai.') . ' Pilih ulang file foto bila baru saja memilihnya.';
        }
    }
    // JSA & HIRA: kelompok textarea -> kolom teks turunan + groups_json
    if ($grpOn) grp_apply($T, $d, $errors, $before);
    // JSA: Departemen & Disusun Oleh selalu otomatis dari karyawan pembuat (nilai dari form diabaikan)
    if ($T === 'jsa' && ($w = access_jsa_force($d, $before))) $errors['_'] = $w;
    // PTW: hanya karyawan yang dicentang admin yang boleh membuat / mengubah PTW sebagai pengaju
    if (!$errors && $T === 'permits' && !can_write() && !ptw_submit_allowed()) $errors['_'] = PTW_SUBMIT_DENIED;
    // pengguna wajib dari karyawan; foreman wajib punya departemen
    if (!$errors && $T === 'users') $errors += access_user_errors($d, $id);
    // foreman: PTW wajib memuat JSA lengkap yang disusunnya sendiri
    if (!$errors && $T === 'permits' && access_scoped($T) && ($w = ptw_jsa_problem($d, (int)user_employee()['id']))) $errors['jsa_id'] = $w;
    // Perlindungan Data Pribadi: DPIA untuk data spesifik, batas 3 x 24 jam pemberitahuan kebocoran, syarat penutupan
    if (!$errors && in_array($T, pdp_tables(), true)) $errors += pdp_validate($T, $d, $before);
    // Management of Change: batas waktu perubahan sementara, syarat Implementasi / Verifikasi / Penutupan, bukti tindak lanjut
    if (!$errors && in_array($T, moc_tables(), true)) $errors += moc_validate($T, $d, $before);
    // Modul Mutu: aturan penutupan NCR / keluhan, evaluasi dampak kalibrasi, dsb.
    if (!$errors && in_array($T, mutu_tables(), true)) $errors += mutu_validate($T, $d, $before);
    // Bahan Kimia & SDS: nomor CAS / UN, kelas kompatibilitas, status Tidak Digunakan hanya bila stok kosong, lokasi aktif
    if (!$errors && in_array($T, kim_tables(), true)) $errors += kim_validate($T, $d, $before);
    // Limbah B3: format kode, izin pihak ketiga, stok, batas simpan, kunci periode SIMPEL; Pengelolaan Limbah lama: B3 baru diarahkan ke logbook
    if (!$errors && in_array($T, array_merge(lb3_tables(), ['waste']), true)) $errors += lb3_validate($T, $d, $before);
    // Pesawat & Instalasi PJK3: nomor seri unik per kategori, interval uji, SIO unik & masa berlaku
    if (!$errors && in_array($T, pjk_tables(), true)) $errors += pjk_validate($T, $d, $before);
    // Kepatuhan Hukum: nomor unik, peraturan diubah / dicabut, alasan Tidak Berlaku, siklus evaluasi, tautan sumber
    if (!$errors && in_array($T, rg_tables(), true)) $errors += rg_validate($T, $d, $before);
    // Perizinan & Sertifikasi: masa berlaku, tanggal terbit / berakhir, nomor unik aktif per jenis
    if (!$errors && in_array($T, izn_tables(), true)) $errors += izn_validate($T, $d, $before);
    // Kontraktor, Tamu & Induksi: aturan tanggal, hasil bersyarat, status tamu
    if (!$errors && in_array($T, kont_tables(), true)) $errors += kont_validate($T, $d, $before);
    // Sasaran & Tinjauan Manajemen: indikator, tahun capaian, kunci setelah pengesahan
    if (!$errors && in_array($T, sasaran_tables(), true)) $errors += sasaran_validate($T, $d, $before);
    // P2K3: susunan sah sebelum Aktif, satu Ketua / Sekretaris, rapat dalam masa bakti, tanggapan untuk usulan pekerja, kunci setelah pengesahan
    if (!$errors && in_array($T, p2k3_tables(), true)) $errors += p2k3_validate($T, $d, $before);
    // CSMS: aturan sanksi, grade & rekomendasi evaluasi, syarat penutupan kontrak; PTW tidak boleh untuk kontraktor yang ditangguhkan / Stop Work
    if (!$errors && in_array($T, csms_tables(), true)) $errors += csms_validate($T, $d, $before);
    if (!$errors && $T === 'permits') $errors += csms_validate_permit($d, $before);
    // CAPA: tautan Temuan Audit (sumber otomatis "Audit"); Temuan Audit: syarat penutupan (CAPA ada & Selesai)
    if (!$errors && $T === 'capa') $errors += cft_validate_capa($d);
    if (!$errors && $T === 'findings') $errors += cft_validate_finding($d, $before, $id);
    // Insiden: data korban wajib untuk kategori cedera; hasil akhir & tanggalnya konsisten (laporan eksternal Disnaker / BPJS)
    if (!$errors && $T === 'incidents') $errors += ext_incident_errors($d);
    // PTW Ruang Terbatas: Standby Man wajib diisi (disediakan foreman)
    if (!$errors && $T === 'permits' && ($w = ptw_standby_problem($d))) $errors['standby_man'] = $w;
    // PTW: Penyetuju harus berjabatan yang sah (Project Manager, Manajer Area, Superintendent, Supervisor Fasilitas / Operasional)
    if (!$errors && $T === 'permits' && ($w = ptw_approver_problem($d, $before))) $errors['approver_id'] = $w;
    // PTW Standar (Tipe 1) baru ditolak bila site (atau default aplikasi) memakai Izin Kerja Tipe 2 (PTW Kontraktor); admin yang memilih tipe
    if (!$errors && $T === 'permits' && ($w = ptw2_standard_blocked($d, $before))) $errors['site_id'] = $w;
    // JSA yang dipakai PTW diproses / disetujui: isi terkunci
    if (!$errors && $T === 'jsa' && ($w = jsa_edit_block($id, $before, $d))) $errors['_'] = $w;
    // alur persetujuan: isi yang sudah ditandatangani terkunci; status PTW Disetujui / Ditolak hanya lewat alur
    if (!$errors && ($msgAp = approval_edit_block($T, $id, $before, $d))) $errors['_'] = $msgAp;
    if (!$errors) {
        // lengkapi field turunan (computed) agar hook dapat membacanya
        foreach ($F as $f) if (!empty($f['computed']) && !isset($d[$f['name']])) $d[$f['name']] = null;
        hook_before_save($T, $d, $id ?: null);
        try {
            if ($id) {
                $set = implode(',', array_map(fn($c) => "`$c`=:$c", array_keys($d)));
                $pdo->prepare("UPDATE `$T` SET $set WHERE id=:__id")->execute($d + ['__id' => $id]);
                hook_after_save($T, $id, $before);   // data turunan modul Mutu dipulihkan SEBELUM audit agar tidak tercatat sebagai perubahan
                audit_after_save($M, $T, $id, $before, audit_fetch($T, $id));
                flash('Data berhasil diperbarui.');
            } else {
                $cols = implode(',', array_map(fn($c) => "`$c`", array_keys($d))); $ph = implode(',', array_map(fn($c) => ":$c", array_keys($d)));
                $pdo->prepare("INSERT INTO `$T` ($cols) VALUES ($ph)")->execute($d);
                $id = (int)$pdo->lastInsertId();
                foreach ($F as $f) if (!empty($f['auto'])) $pdo->prepare("UPDATE `$T` SET `{$f['name']}`=? WHERE id=?")->execute([sprintf('%s-%s-%04d', $f['auto'], date('Y'), $id), $id]);
                hook_after_insert($T, $d, $id);
                hook_after_save($T, $id, null);
                audit_after_save($M, $T, $id, null, audit_fetch($T, $id));
                flash('Data berhasil ditambahkan.');
            }
            if ($T === 'employees') access_sync_employee($id);   // nama akun & status akun tertaut ikut karyawan
            if (in_array($T, csms_tables(), true) && ($cn = csms_after_note($T, $id))) flash(trim(($_SESSION['flash'][0] ?? '') . ' ' . $cn));   // dampak sanksi / grade / penutupan
            if ($T === 'capa' && ($cn = cft_after_capa_note($id))) flash(trim(($_SESSION['flash'][0] ?? '') . ' ' . $cn));   // arahan penutupan Temuan Audit terkait
            if ($photoOk && ($delIds || $upB || $upA)) {
                $warn = capa_after_save($id, $delIds, $upB, $upA);
                if ($warn) flash('Data tersimpan, tetapi sebagian foto tidak dapat diproses: ' . implode('; ', $warn) . '.', 'red');
            }
            if ($recOk && ($delIds || array_filter($recUp))) {
                $warn = rec_after_save($recE, $id, $delIds, $recUp);
                if ($warn) flash('Data tersimpan, tetapi sebagian foto tidak dapat diproses: ' . implode('; ', $warn) . '.', 'red');
            }
            if ($empOk && ($empDel || $empUp)) {
                $warn = emp_after_save($id, $empDel, $empUp);
                if ($warn) flash('Data tersimpan, tetapi foto tidak dapat diproses: ' . implode('; ', $warn) . '.', 'red');
            }
            if ($certAdmin && ($certUp || !empty($_POST['del_cert_bg']))) {
                $warn = trn_set_bg($id, $certUp, !empty($_POST['del_cert_bg']));
                if ($warn) flash('Data tersimpan, tetapi ' . lcfirst($warn), 'red');
            }
            if ($certAdmin && ($certLogoUp || !empty($_POST['del_cert_logo']))) {
                $warn = trn_set_logo($id, $certLogoUp, !empty($_POST['del_cert_logo']));
                if ($warn) flash('Data tersimpan, tetapi ' . lcfirst($warn), 'red');
            }
            if ($T === 'reg_equipment' && empty($_POST['id'])) { flash('Alat ditambahkan. Catat pemeriksaan & pengujian PJK3-nya (SKP, laporan) di bawah; alat tanpa uji ditandai Belum Pernah Diuji.'); header('Location: pjk3_view.php?id=' . $id . '#uji'); exit; }
            if ($T === 'regulations' && empty($_POST['id'])) { flash('Peraturan ditambahkan. Uraikan kewajiban per pasal di bawah, tetapkan penanggung jawab, lalu catat evaluasi kepatuhannya.'); header('Location: regulasi_view.php?id=' . $id . '#kewajiban'); exit; }
            if ($T === 'reg_obligations' && empty($_POST['id'])) { flash('Kewajiban ditambahkan. Catat evaluasi kepatuhan pertama (hasil, bukti, tindak lanjut) agar statusnya terhitung.'); header('Location: regulasi_eval.php?id=' . $id . '#evaluasi'); exit; }
            if ($T === 'company_permits' && empty($_POST['id'])) { flash('Izin / sertifikat ditambahkan. Unggah salinan scan-nya sebagai bukti; status masa berlaku dan pengingat dihitung otomatis.'); header('Location: izin_berkas.php?id=' . $id); exit; }
            if ($T === 'chemicals' && empty($_POST['id'])) { flash('Bahan kimia ditambahkan. Unggah SDS-nya di bawah; bahan tanpa SDS ditandai dan muncul di pengingat.'); header('Location: kimia_view.php?id=' . $id . '#sds'); exit; }
            if ($T === 'lb3_reports' && empty($_POST['id'])) { flash('Periode laporan dibuat. Periksa kesiapan data dan unduh logbook & neraca, kirim ke SIMPEL, lalu isi nomor tanda terima dan ubah status menjadi Terkirim.'); header('Location: limbah_simpel.php?r=' . $id); exit; }
            if ($T === 'p2k3_committees' && empty($_POST['id'])) { flash('P2K3 dibuat. Tambahkan Ketua, Sekretaris, dan wakil pengusaha / pekerja, lalu ubah statusnya menjadi Aktif.'); header('Location: p2k3_view.php?id=' . $id . '#susunan'); exit; }
            if ($T === 'p2k3_meetings' && empty($_POST['id'])) { flash('Rapat dijadwalkan. Isi daftar hadir dan notulen setelah rapat berlangsung.'); header('Location: p2k3_rapat.php?id=' . $id); exit; }
            if ($T === 'audits' && empty($_POST['id']) && ($d['standard'] ?? '') === SMK3_STANDARD && smk3_ready()) { flash('Audit SMK3 dibuat. Pilih tingkat audit, lalu nilai 12 elemen / kriteria PP 50/2012 satu per satu.'); header('Location: audit_smk3.php?id=' . $id); exit; }
            if ($T === 'audits' && empty($_POST['id']) && ($d['standard'] ?? '') === ISO45_STANDARD) { flash('Audit ISO 45001 dibuat. Pilih jenis audit surveillance, lalu nilai butir checklist per klausul 4-10.'); header('Location: audit_iso45001.php?id=' . $id); exit; }
            if ($T === 'audits' && empty($_POST['id']) && ($d['standard'] ?? '') === ISO14_STANDARD) { flash('Audit ISO 14001 dibuat. Pilih jenis audit, lalu nilai butir checklist per klausul 4-10.'); header('Location: audit_iso14001.php?id=' . $id); exit; }
            if ($T === 'audits' && empty($_POST['id']) && ($d['standard'] ?? '') === ISO9_STANDARD) { flash('Audit ISO 9001 dibuat. Pilih jenis audit, lalu nilai butir checklist per klausul 4-10 (butir baru edisi 2026 ditandai).'); header('Location: audit_iso9001.php?id=' . $id); exit; }
            if ($T === 'audits' && empty($_POST['id']) && ($d['standard'] ?? '') === ISO55_STANDARD) { flash('Audit ISO 55001 dibuat. Pilih jenis audit, lalu nilai butir checklist per klausul 4-10 (butir baru edisi 2024 ditandai).'); header('Location: audit_iso55001.php?id=' . $id); exit; }
            if ($T === 'audits' && empty($_POST['id']) && ($d['standard'] ?? '') === ISO31_STANDARD) { flash('Audit ISO 31000 dibuat. Pilih jenis audit, lalu nilai butir checklist prinsip, kerangka, dan proses manajemen risiko.'); header('Location: audit_iso31000.php?id=' . $id); exit; }
            if ($T === 'audits' && empty($_POST['id']) && ($d['standard'] ?? '') === UU27_STANDARD) { flash('Audit kepatuhan UU 27/2026 dibuat. Nilai butir checklist per kelompok pasal (Pasal 128-133 dan terkait).'); header('Location: audit_uu27.php?id=' . $id); exit; }
            if ($T === 'management_reviews' && empty($_POST['id'])) { flash('Tinjauan dibuat. Lengkapi masukan, catat keputusan, lalu tandai Dilaksanakan.'); header('Location: tinjauan_view.php?id=' . $id); exit; }
            if (in_array($T, sasaran_tables(), true)) unset($_SESSION['_sasaran_dash']);
            if ($T === 'documents' && empty($_POST['id'])) { flash('Dokumen ditambahkan. Buat revisi pertama di bawah, ajukan, lalu setujui agar dokumen berstatus Berlaku.'); header('Location: dokumen_view.php?id=' . $id); exit; }
            header('Location: ' . $self); exit;
        } catch (PDOException $e) {
            $errors['_'] = ($e->getCode() === '23000') ? 'Data duplikat (nilai unik sudah dipakai, termasuk oleh data yang sudah dihapus: lihat menu Data Terhapus).' : 'Gagal menyimpan: ' . $e->getMessage();
        }
    }
    $act = $id ? 'edit' : 'new';
}

// ---------- referensi
function ref_options(string $table, $current = null, string $xw = '', array $xp = []): array {
    $expr = cfg()['refs'][$table] ?? "CONCAT('#', r.id)";   // tabel belum terdaftar di refs (modules.json): tampilkan ID, jangan merusak query
    $st = db()->prepare("SELECT r.id, $expr AS l FROM `$table` r WHERE (r.deleted_at IS NULL" . ($xw !== '' ? " AND ($xw)" : '') . ") OR r.id = ? ORDER BY l");
    $st->execute(array_merge($xp, [(int)$current]));
    return $st->fetchAll();
}

layout_top($M['title'], $key);
$fl = flash();
if ($T === 'hira' && !hira_ready()) echo '<div class="alert red">Kolom risiko residual HIRA belum ada dan tidak dapat dibuat otomatis (user MySQL tanpa hak ALTER). Jalankan <code>migrate_hira.sql</code> di phpMyAdmin; sebelum itu menyimpan data HIRA akan gagal.</div>';
if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif;

// =========================== FORM
if (in_array($act, ['new', 'edit'], true)) {
    if (!$canW) { echo '<div class="alert red">Anda tidak memiliki hak untuk mengubah data.</div>'; layout_bottom(); exit; }
    $row = [];
    if ($act === 'edit') { $s = $pdo->prepare("SELECT * FROM `$T` WHERE id=? AND deleted_at IS NULL"); $s->execute([$id]); $row = $s->fetch(); if (!$row) { echo '<div class="alert red">Data tidak ditemukan.</div>'; layout_bottom(); exit; }
        if (!row_can_edit($T, $row)) { echo '<div class="alert red">Anda hanya dapat mengubah data milik sendiri' . ($T === 'jsa' ? ' yang masih berstatus Draft' : '') . '.</div>'; layout_bottom(); exit; } }
    if ($act === 'new' && $T === 'moc_tasks' && !$old && (int)($_GET['moc_id'] ?? 0) > 0) $row['moc_id'] = (int)$_GET['moc_id'];   // dari tombol Tambah tindak lanjut di moc_view.php
    if ($act === 'new' && $T === 'reg_obligations' && !$old && (int)($_GET['regulation_id'] ?? 0) > 0) $row['regulation_id'] = (int)$_GET['regulation_id'];   // dari tombol Tambah kewajiban di regulasi_view.php
    if ($act === 'new' && in_array($T, csms_tables(), true) && !$old && csms_ready() && ($pc = kont_contractor_fetch((int)($_GET['contractor_id'] ?? 0)))) {   // dari Papan CSMS / pengingat
        $row['contractor_id'] = (int)$pc['id'];
        if ($T === 'contractor_violations') $row['violation_date'] = date('Y-m-d');
        if ($T === 'contractor_perf') {
            $lp = csms_q("SELECT MAX(period_end) m FROM contractor_perf WHERE deleted_at IS NULL AND status = 'Final' AND contractor_id = ?", [(int)$pc['id']])[0]['m'] ?? null;
            $row['period_start'] = $lp ? date('Y-m-d', strtotime($lp . ' +1 day')) : ($pc['contract_start'] ?: date('Y-m-d', strtotime('-6 months')));
            $row['period_end'] = date('Y-m-d');
            $row['eval_type'] = (!empty($pc['contract_end']) && $pc['contract_end'] <= date('Y-m-d')) ? 'Akhir Kontrak' : 'Berkala';
        }
        if ($T === 'contractor_closeouts') {
            $row['closeout_date'] = date('Y-m-d');
            $fp = csms_q("SELECT id FROM contractor_perf WHERE deleted_at IS NULL AND status = 'Final' AND eval_type = 'Akhir Kontrak' AND contractor_id = ? ORDER BY id DESC LIMIT 1", [(int)$pc['id']])[0]['id'] ?? null;
            if ($fp) $row['perf_id'] = (int)$fp;
        }
    }
    if ($act === 'new' && $T === 'capa' && !$old && cft_ready() && (int)($_GET['finding_id'] ?? 0) > 0 && ($pf = cft_finding((int)$_GET['finding_id']))) {   // dari tombol Buat CAPA di Temuan Audit
        $row['finding_id'] = (int)$pf['id']; $row['source'] = 'Audit'; $row['pic_id'] = $pf['pic_id']; $row['due_date'] = $pf['due_date'];
        $row['action'] = 'Tindak lanjut temuan ' . $pf['code'] . ($pf['clause'] ? ' (klausul ' . $pf['clause'] . ')' : '') . ': ';
    }
    if ($act === 'new' && $T === 'moc_requests' && !$old && ($u = user_employee())) { $row['requester_id'] = (int)$u['id']; $row['department_id'] = $u['department_id'] ?? ''; }
    if ($old) $row = $old + $row;
    ?>
    <div class="page-head"><div><p class="mono eyebrow"><?= $act === 'edit' ? 'UBAH DATA' : 'DATA BARU' ?></p><h1><?= e($M['title']) ?></h1>
      <?php if (!empty($M['desc'])): ?><p class="muted"><?= e($M['desc']) ?></p><?php endif ?></div>
      <a class="btn" href="<?= e($self) ?>">Kembali</a></div>
    <?php if (!empty($errors['_'])): ?><div class="alert red"><?= e($errors['_']) ?></div><?php endif ?>
    <form method="post" class="card form"<?= ($photoOk || $recOk || $empOk || $certAdmin) ? ' enctype="multipart/form-data"' : '' ?>>
      <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int)$id ?>">
      <div class="fgrid">
      <?php foreach ($formFields as $f): $n = $f['name']; $val = $row[$n] ?? ($f['default'] ?? ''); if ($act === 'new' && $f['type'] === 'date' && in_array($n, ['incident_date','measure_date','sample_date','waste_date','issue_date','inspect_date','drill_date','training_date','exam_date','ncr_date','request_date','received_date','cal_date','eval_date','visit_date','tps_in_date','ship_date'], true) && $val === '') $val = date('Y-m-d');
          if ($f['type'] === 'month' && $val === '') $val = date('Y-m'); ?>
        <label class="<?= !empty($f['full']) ? 'full' : '' ?> <?= isset($errors[$n]) ? 'has-err' : '' ?>"><span><?= e($f['label']) ?><?= !empty($f['req']) ? ' <em>*</em>' : '' ?></span>
        <?php switch ($f['type']) {
            case 'textarea': echo '<textarea name="' . e($n) . '" rows="3">' . e($val) . '</textarea>'; break;
            case 'select': echo '<select name="' . e($n) . '"><option value="">— pilih —</option>'; foreach ($f['opts'] as $o) { if ($T === 'permits' && $n === 'status' && in_array($o, ['Disetujui', 'Ditolak'], true) && (string)$val !== $o && approval_enabled()) continue; if ($T === 'moc_requests' && $n === 'status' && in_array($o, moc_workflow_statuses(), true) && (string)$val !== $o && approval_enabled()) continue; if ($T === 'jsa' && $n === 'status' && $o !== 'Draft' && access_scoped($T)) continue; echo '<option' . ((string)$val === (string)$o ? ' selected' : '') . '>' . e($o) . '</option>'; } echo '</select>'; break;
            case 'ref':
                if (!empty($f['auto_user'])) { echo '<input type="text" value="' . e(access_jsa_auto_label($n, $row + ['id' => $id])) . '" readonly tabindex="-1" class="fld-lock"><small class="muted">Terisi otomatis dari akun Anda</small>'; break; }
                echo '<select name="' . e($n) . '"><option value="">— pilih —</option>'; [$xw, $xp] = access_ref_filter($T, $n) ?? ['', []]; foreach (ref_options($f['ref'], $val, $xw, $xp) as $o) echo '<option value="' . $o['id'] . '"' . ((string)$val === (string)$o['id'] ? ' selected' : '') . '>' . e($o['l']) . '</option>'; echo '</select>'; break;
            case 'password': echo '<input type="password" name="' . e($n) . '" autocomplete="new-password" placeholder="' . ($id ? 'Kosongkan jika tidak diubah' : 'Min. 10 karakter, huruf besar, kecil & angka') . '">'; break;
            case 'color': echo '<input type="color" name="' . e($n) . '" value="' . e(preg_match('/^#[0-9a-fA-F]{6}$/', (string)$val) ? $val : '#ffffff') . '" style="height:40px;width:96px;padding:2px;cursor:pointer">'; break;
            case 'time': echo '<input type="time" name="' . e($n) . '" value="' . e(substr((string)$val, 0, 5)) . '">'; break;
            case 'date': echo '<input type="date" name="' . e($n) . '" value="' . e($val) . '">'; break;
            case 'month': echo '<input type="month" name="' . e($n) . '" value="' . e($val) . '">'; break;
            case 'int': echo '<input type="number" step="1" name="' . e($n) . '" value="' . e($val) . '"' . (isset($f['min']) ? ' min="' . (float)$f['min'] . '"' : '') . (isset($f['max']) ? ' max="' . (float)$f['max'] . '"' : '') . '>'; break;
            case 'num': echo '<input type="number" step="any" name="' . e($n) . '" value="' . e($val) . '"' . (isset($f['min']) ? ' min="' . (float)$f['min'] . '"' : '') . (isset($f['max']) ? ' max="' . (float)$f['max'] . '"' : '') . '>'; break;
            default: echo '<input type="' . ($f['type'] === 'email' ? 'text' : 'text') . '" name="' . e($n) . '" value="' . e($val) . '">';
        } ?>
        <?php if (isset($errors[$n])): ?><small class="err"><?= e($errors[$n]) ?></small><?php endif ?></label>
      <?php endforeach ?>
      </div>
      <?php if ($grpOn): ?><div class="fgrid"><div class="full"><?php grp_editor($T, $_SERVER['REQUEST_METHOD'] === 'POST' ? grp_from_post($T) : grp_rows($T, $row), $errors['_g'] ?? null, $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $row, $errors['_r'] ?? null); ?></div></div>
      <?php elseif (grp_def($T)): ?><div class="alert red" style="margin-top:18px">Fitur kelompok textarea belum aktif: jalankan <code>migrate_grup.sql</code> di phpMyAdmin (lihat README).</div><?php endif ?>
      <?php if ($photoOk): $exPh = $act === 'edit' ? capa_photos($id) : []; ?>
      <div class="fgrid photo-fields">
        <div class="full"><h3 class="sub" style="margin:0 0 4px">Foto dokumentasi</h3>
          <small class="muted">JPG / PNG / WebP, otomatis diperkecil. Minimal satu foto wajib ada agar CAPA dapat ditandai <b>Selesai</b>. Keterangan foto bisa diisi di halaman detail.</small></div>
        <?php if ($exPh): ?><div class="full"><div class="pgrid mini">
          <?php foreach ($exPh as $ph): ?>
          <label class="pfig"><img src="capa_photo.php?id=<?= (int)$ph['id'] ?>" alt="" loading="lazy">
            <span class="pdelchk"><b><?= e($ph['kind']) ?></b><span><input type="checkbox" name="del_photo[]" value="<?= (int)$ph['id'] ?>"> Hapus</span></span></label>
          <?php endforeach ?></div></div><?php endif ?>
        <label><span>Foto Sebelum (kondisi temuan)</span><input type="file" name="photos_before[]" accept="image/*" multiple></label>
        <label><span>Foto Sesudah (bukti penyelesaian)</span><input type="file" name="photos_after[]" accept="image/*" multiple></label>
      </div>
      <?php elseif ($recE && !$recOk): ?>
      <div class="alert red" style="margin-top:18px">Fitur foto belum aktif: jalankan <code>migrate_records.sql</code> di phpMyAdmin (lihat README).</div>
      <?php elseif ($T === 'capa'): ?>
      <div class="alert red" style="margin-top:18px">Fitur foto belum aktif: jalankan <code>migrate_capa.sql</code> di phpMyAdmin (lihat README).</div>
      <?php endif ?>
      <?php if ($empOk): $exEmp = $act === 'edit' ? emp_path($row['photo_file'] ?? null) : null; $hasEmp = $exEmp && is_file($exEmp); ?>
      <div class="fgrid photo-fields">
        <div class="full"><h3 class="sub" style="margin:0 0 4px">Foto karyawan (untuk Kartu ID)</h3>
          <small class="muted">JPG / PNG / WebP, otomatis dipotong potret 3:4. Di ponsel, tombol ini juga membuka kamera. Kartu ID, QR, dan PDF tersedia dari ikon dokumen pada daftar karyawan.</small></div>
        <?php if ($hasEmp): ?><div class="full"><div class="emp-mini"><div class="ph"><img src="emp_photo.php?id=<?= (int)$id ?>&amp;v=<?= e(substr((string)$row['photo_file'], 0, 8)) ?>" alt=""></div>
          <label style="flex-direction:row;align-items:center;gap:8px"><input type="checkbox" name="del_emp_photo" value="1" style="width:auto"> <span>Hapus foto saat ini</span></label></div></div><?php endif ?>
        <label><span><?= $hasEmp ? 'Ganti foto' : 'Unggah foto' ?></span><input type="file" name="emp_photo" accept="image/*"></label>
      </div>
      <?php elseif ($T === 'employees'): ?>
      <div class="alert red" style="margin-top:18px">Fitur foto &amp; Kartu ID belum aktif: jalankan <code>migrate_idcard.sql</code> di phpMyAdmin (lihat README).</div>
      <?php endif ?>
      <?php if ($certAdmin): $hasBg = $act === 'edit' && !empty($row['cert_bg_image']) && ($bp = trn_path($row['cert_bg_image'])) && is_file($bp); ?>
      <div class="fgrid photo-fields">
        <div class="full"><h3 class="sub" style="margin:0 0 4px">Latar sertifikat (khusus Admin)</h3>
          <small class="muted">Berlaku untuk semua sertifikat dengan judul pelatihan ini. Pilih <b>warna latar</b> di atas, atau unggah <b>gambar latar</b> (JPG / PNG / WebP) yang dipotong ke rasio A4 lanskap dan menggantikan warna. Rancang gambar dengan bagian tengah dibiarkan kosong agar teks sertifikat terbaca, dan atur <b>Warna Teks Sertifikat</b> bila gambar gelap. Sertifikat diunduh dari ikon unduh pada Catatan Pelatihan.</small></div>
        <?php if ($hasBg): ?><div class="full"><div class="emp-mini"><div class="ph" style="width:210px;height:148px"><img src="pelatihan_bg.php?id=<?= (int)$id ?>&amp;v=<?= e(substr((string)$row['cert_bg_image'], 0, 8)) ?>" alt="Latar sertifikat" style="width:100%;height:100%;object-fit:cover"></div>
          <label style="flex-direction:row;align-items:center;gap:8px"><input type="checkbox" name="del_cert_bg" value="1" style="width:auto"> <span>Hapus gambar latar saat ini</span></label></div></div><?php endif ?>
        <label><span><?= $hasBg ? 'Ganti gambar latar' : 'Unggah gambar latar' ?></span><input type="file" name="cert_bg" accept="image/*"></label>
      </div>
      <?php $hasLogo = $act === 'edit' && !empty($row['cert_logo_image']) && ($clp = trn_path($row['cert_logo_image'] . '.jpg')) && is_file($clp); $bm = brand(); ?>
      <div class="fgrid photo-fields">
        <div class="full"><h3 class="sub" style="margin:0 0 4px">Logo sertifikat (khusus Admin)</h3>
          <small class="muted">Secara bawaan sertifikat memakai logo dari menu <a href="branding.php"><b>Branding &amp; Logo</b></a> (saat ini: <?= $bm['mode'] === 'image' && $bm['image'] !== '' ? 'gambar logo' : 'inisial ' . e($bm['initials']) ?>). Unggah logo di sini bila sertifikat pelatihan ini perlu logo lain (PNG / JPG / WebP; latar transparan menjadi putih), lalu atur <b>Posisi</b> dan <b>Ukuran</b> logo di bawah. Hapus logo khusus untuk kembali mengikuti Branding &amp; Logo.</small></div>
        <?php if ($hasLogo): ?><div class="full"><div class="emp-mini"><div class="ph" style="width:96px;height:96px;background:#fff"><img src="pelatihan_bg.php?id=<?= (int)$id ?>&amp;k=logo&amp;v=<?= e(substr((string)$row['cert_logo_image'], 0, 8)) ?>" alt="Logo sertifikat" style="width:100%;height:100%;object-fit:contain"></div>
          <label style="flex-direction:row;align-items:center;gap:8px"><input type="checkbox" name="del_cert_logo" value="1" style="width:auto"> <span>Hapus logo khusus (kembali ke logo Branding &amp; Logo)</span></label></div></div><?php endif ?>
        <label><span><?= $hasLogo ? 'Ganti logo' : 'Unggah logo' ?></span><input type="file" name="cert_logo" accept="image/*"></label>
      </div>
      <?php elseif ($T === 'trainings' && !$trnOk && (user()['role'] ?? '') === 'admin'): ?>
      <div class="alert red" style="margin-top:18px">Fitur latar sertifikat belum aktif: jalankan <code>migrate_pelatihan.sql</code> di phpMyAdmin (lihat README).</div>
      <?php endif ?>
      <?php if ($recOk): $exRec = $act === 'edit' ? rec_photos($recE, $id) : []; ?>
      <div class="fgrid photo-fields">
        <div class="full"><h3 class="sub" style="margin:0 0 4px">Foto dokumentasi <em>*</em></h3>
          <small class="muted"><?= $recE === 'incident' ? 'Wajib: minimal satu foto untuk setiap laporan insiden.' : 'Wajib: minimal satu foto bukti agar akar penyebab dapat disimpan atau status ditandai Selesai.' ?> JPG / PNG / WebP, otomatis diperkecil. Keterangan foto bisa diisi di halaman detail.</small>
          <?php if (!empty($errors['_photo'])): ?><small class="err" style="display:block;margin-top:6px"><?= e($errors['_photo']) ?></small><?php endif ?></div>
        <?php if ($exRec): ?><div class="full"><div class="pgrid mini">
          <?php foreach ($exRec as $ph): ?>
          <label class="pfig"><img src="record_photo.php?id=<?= (int)$ph['id'] ?>" alt="" loading="lazy">
            <span class="pdelchk"><b><?= e($ph['kind']) ?></b><span><input type="checkbox" name="del_photo[]" value="<?= (int)$ph['id'] ?>"> Hapus</span></span></label>
          <?php endforeach ?></div></div><?php endif ?>
        <?php foreach (rec_def($recE)['kinds'] as $ki => $kn): ?>
        <label><span>Foto: <?= e($kn) ?></span><input type="file" name="rec_photos_<?= $ki ?>[]" accept="image/*" multiple></label>
        <?php endforeach ?>
      </div>
      <?php endif ?>
      <div class="form-foot"><a class="btn" href="<?= e($self) ?>">Batal</a><button class="btn primary">Simpan</button></div>
    </form>
    <?php layout_bottom(); exit;
}

// =========================== LIST
$q = trim((string)($_GET['q'] ?? '')); $page = max(1, (int)($_GET['p'] ?? 1));
$sel = ['t.*'];
foreach ($F as $f) {
    if ($f['type'] !== 'ref') continue;
    $expr = $cfg['refs'][$f['ref']] ?? null;   // referensi tak terdaftar: kolom label kosong (tampil "—"), bukan SQL rusak
    $sel[] = $expr ? "(SELECT $expr FROM `{$f['ref']}` r WHERE r.id=t.`{$f['name']}`) AS `{$f['name']}__l`" : "NULL AS `{$f['name']}__l`";
}
$where = 'WHERE t.deleted_at IS NULL'; $params = [];
[$qSql, $qPar] = srch_where($F, $cfg['refs'], $q);   // pencarian: semua kata, di teks / angka / tanggal / label referensi
if ($qSql !== '') { $where .= " AND $qSql"; $params += $qPar; }
$filterFields = srch_filter_fields($F);   // dropdown filter (Status dst.) dari field pilihan yang tampil di daftar
[$fSql, $fPar, $fActive] = srch_filter_where($filterFields, $_GET);
if ($fSql !== '') { $where .= " AND $fSql"; $params += $fPar; }
$scopeCol = $T === 'reg_obligations' ? 'regulation_id' : ($T === 'capa' && cft_ready() ? 'finding_id' : (in_array($T, csms_tables(), true) ? 'contractor_id' : null));   // daftar dipersempit dari halaman lain (regulasi_view.php / tombol CAPA di Temuan Audit)
$scopeId = $scopeCol ? (int)($_GET[$scopeCol] ?? 0) : 0;
if ($scopeId > 0) { $where .= " AND t.`$scopeCol` = :scope"; $params['scope'] = $scopeId; }
$cnt = $pdo->prepare("SELECT COUNT(*) FROM `$T` t $where"); $cnt->execute($params); $total = (int)$cnt->fetchColumn();
$pages = max(1, (int)ceil($total / PER_PAGE)); $page = min($page, $pages);
$st = $pdo->prepare('SELECT ' . implode(',', $sel) . " FROM `$T` t $where ORDER BY t.id DESC LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE));
$st->execute($params); $rows = $st->fetchAll();
if ($T === 'documents') $rows = doc_decorate_rows($rows);   // "Berlaku" yang lewat jadwal tinjau tampil sebagai "Perlu Ditinjau"
$cols = array_values(array_filter($F, fn($f) => !empty($f['list'])));
$pc = $photoOk ? capa_photo_counts() : [];
$rc = $recOk ? rec_counts($recE) : [];
$fndCnt = $T === 'findings' ? cft_counts(array_column($rows, 'id')) : [];   // jumlah CAPA per temuan
$capaW = $T === 'findings' && cft_ready() && menu_can('capa') && module_can_write('capa');
$apE = approval_entity_for_table($T);   // PTW / CAPA / Laporan Insiden: kolom status persetujuan
$apSt = ($apE && approval_enabled()) ? approval_bulk($apE, array_column($rows, null, 'id')) : null;
?>
<div class="page-head">
  <div><p class="mono eyebrow"><?= e(strtoupper($M['group'])) ?></p>
    <h1><?= e($M['title']) ?></h1><?php if (!empty($M['desc'])): ?><p class="muted"><?= e($M['desc']) ?></p><?php endif ?></div>
  <div class="head-acts">
  <?php if ($recOk): ?><form method="get" action="report_month.php" class="month-form"><input type="hidden" name="e" value="<?= e($recE) ?>"><input type="month" name="month" value="<?= e(date('Y-m')) ?>" required><button class="btn"><?= icon('printer', 15) ?> Rekap Bulanan</button></form><?php endif ?>
  <?php if ($empOk && $key === 'employees'): ?><a class="btn" href="karyawan_desain.php"><?= icon('image', 15) ?> Desain Kartu ID</a><?php endif ?>
  <?php if ($key === 'contractor_workers' && $canW): ?><a class="btn" href="kartu_pekerja.php?all=1" target="_blank" rel="noopener"><?= icon('qr', 15) ?> Kartu QR</a><?php endif ?>
  <?php if (in_array($key, imp_keys(), true) && $canW): ?><a class="btn" href="import.php?m=<?= e($key) ?>"><?= icon('upload', 15) ?> Impor Excel</a><?php endif ?>
  <?php if ($total > 0 && exp_allowed($T, $M)): ?><a class="btn" href="ekspor.php?<?= e(http_build_query(array_diff_key($_GET, ['p' => 1, 'a' => 1, 'id' => 1]))) ?>"><?= icon('download', 15) ?> Ekspor Excel</a><?php endif ?>
  <?php if ($key === 'objectives'): ?><a class="btn" href="sasaran_capaian.php"><?= icon('chart', 15) ?> Papan Capaian</a><?php endif ?>
  <?php if ($key === 'management_reviews'): ?><a class="btn" href="laporan_direksi.php"><?= icon('file', 15) ?> Laporan Direksi</a><?php endif ?>
  <?php if (in_array($key, ['p2k3_committees', 'p2k3_members', 'p2k3_meetings', 'p2k3_actions'], true)): ?><a class="btn" href="p2k3.php"><?= icon('shieldcheck', 15) ?> Papan P2K3</a><?php endif ?>
  <?php if (in_array($key, ['reg_equipment', 'equipment_operators'], true)): ?><a class="btn" href="pjk3.php"><?= icon('shieldcheck', 15) ?> Papan Pesawat &amp; Instalasi</a><?php endif ?>
  <?php if ($key === 'reg_equipment'): ?><a class="btn" href="pjk3_register.php" target="_blank" rel="noopener"><?= icon('printer', 15) ?> Cetak Register</a><?php endif ?>
  <?php if (in_array($key, ['chemicals', 'chem_locations', 'chemical_stock'], true)): ?><a class="btn" href="kimia.php"><?= icon('droplet', 15) ?> Papan Bahan Kimia</a><?php endif ?>
  <?php if (strpos($key, 'lb3_') === 0): ?><a class="btn" href="limbah.php"><?= icon('shieldalert', 15) ?> Papan Limbah B3</a><?php endif ?>
  <?php if (in_array($key, ['lb3_entries', 'lb3_shipments'], true)): ?><a class="btn" href="limbah_logbook.php"><?= icon('book', 15) ?> Logbook</a><a class="btn" href="limbah_neraca.php"><?= icon('chart', 15) ?> Neraca</a><?php endif ?>
  <?php if ($key === 'chemicals'): ?><a class="btn" href="kimia_register.php" target="_blank" rel="noopener"><?= icon('printer', 15) ?> Cetak Register</a><?php endif ?>
  <?php if (in_array($key, ['regulations', 'reg_obligations'], true)): ?><a class="btn" href="regulasi.php"><?= icon('shieldcheck', 15) ?> Papan Kepatuhan Hukum</a><a class="btn" href="regulasi_register.php" target="_blank" rel="noopener"><?= icon('printer', 15) ?> Cetak Register</a><?php endif ?>
  <?php if ($key === 'company_permits'): ?><a class="btn" href="izin.php"><?= icon('award', 15) ?> Papan Perizinan</a><a class="btn" href="izin_register.php" target="_blank" rel="noopener"><?= icon('printer', 15) ?> Cetak Register</a><?php endif ?>
  <?php if ($key === 'visits'): ?><a class="btn" href="gate.php"><?= icon('login', 15) ?> Gerbang</a><?php if ($canW): ?><a class="btn" href="tamu_poster.php" target="_blank" rel="noopener"><?= icon('qr', 15) ?> Poster QR Tamu</a><?php endif ?><?php endif ?>
  <?php if ($key === 'equipment' && $canW): ?><a class="btn" href="aset_qr.php?all=1" target="_blank" rel="noopener"><?= icon('qr', 15) ?> Label QR</a><?php endif ?>
  <?php if ($canW): ?><a class="btn primary" href="<?= e($self) ?>&a=new"><?= icon('plus', 16) ?> Tambah Data</a><?php endif ?>
  </div>
</div>
<?php if ($T === 'users' && ($nUn = access_unlinked_users()) > 0): ?><div class="alert amber-note"><?= (int)$nUn ?> akun belum tertaut ke data karyawan. Akun tetap dapat login, tetapi untuk mengubahnya pilih Karyawan terlebih dulu.</div><?php endif ?>
<?php if ($scopeCol === 'contractor_id' && $scopeId > 0 && ($sc = kont_contractor_fetch($scopeId))): ?><div class="alert amber-note">Menampilkan data kontraktor <b><?= e($sc['name']) ?></b> · <a href="module.php?m=<?= e($key) ?>">Tampilkan semua</a> · <a href="csms.php">Papan CSMS</a></div><?php endif ?>
<?php if ($T === 'capa' && $scopeId > 0 && ($sf = cft_finding($scopeId))): ?><div class="alert amber-note">Menampilkan CAPA untuk temuan <b><?= e($sf['code']) ?></b><?= $sf['grade'] ? ' (' . e($sf['grade']) . ')' : '' ?> · status temuan: <?= e($sf['status']) ?>. <a href="module.php?m=capa">Tampilkan semua CAPA</a> · <a href="module.php?m=findings">Kembali ke Temuan Audit</a></div><?php endif ?>
<div class="card">
  <form class="toolbar" method="get"><input type="hidden" name="m" value="<?= e($key) ?>">
    <?php if ($scopeId > 0): ?><input type="hidden" name="<?= e($scopeCol) ?>" value="<?= $scopeId ?>"><?php endif ?>
    <div class="search"><?= icon('search', 16) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari di <?= e(mb_strtolower($M['title'])) ?>… (beberapa kata, tanggal dd-mm-yyyy)" aria-label="Cari"></div>
    <?php foreach ($filterFields as $ff): ?>
      <select name="f[<?= e($ff['name']) ?>]" class="flt" title="<?= e($ff['label']) ?>" onchange="this.form.submit()" aria-label="<?= e($ff['label']) ?>"><option value="">Semua <?= e(mb_strtolower($ff['label'])) ?></option>
        <?php foreach ($ff['opts'] as $o): ?><option<?= (($fActive[$ff['name']] ?? '') === (string)$o) ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach ?></select>
    <?php endforeach ?>
    <button class="btn" type="submit"><?= icon('search', 15) ?> Cari</button>
    <?php if ($q !== '' || $fActive): ?><a class="btn" href="<?= e($self . ($scopeId > 0 ? '&' . $scopeCol . '=' . $scopeId : '')) ?>">Reset</a><?php endif ?>
    <span class="muted"><?= $total ?> data</span>
  </form>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th style="width:44px">#</th><?php foreach ($cols as $c): ?><th><?= e($c['label']) ?></th><?php endforeach ?><?php if ($apSt !== null): ?><th>Persetujuan</th><?php endif ?><th class="r">Aksi</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="<?= count($cols) + 2 + ($apSt !== null ? 1 : 0) ?>" class="empty">Belum ada data<?= $q ? ' yang cocok dengan pencarian' : '' ?>.</td></tr><?php endif ?>
    <?php $no = ($page - 1) * PER_PAGE; foreach ($rows as $r): $no++; ?>
      <tr><td class="muted"><?= $no ?></td>
      <?php foreach ($cols as $c): $v = $r[$c['name']]; ?><td>
        <?php if (!empty($c['badge'])) echo badge($v);
        elseif ($c['type'] === 'ref') echo e($r[$c['name'] . '__l'] ?: '—');
        elseif ($c['type'] === 'date') echo e(fdate($v));
        elseif ($c['type'] === 'month') echo $v ? e(BULAN_PANJANG[(int)substr($v, 5, 2)] . ' ' . substr($v, 0, 4)) : '—';
        elseif ($c['type'] === 'num') echo $v === null ? '—' : e(rtrim(rtrim(number_format((float)$v, 2, ',', '.'), '0'), ','));
        elseif ($T === 'documents' && $c['name'] === 'rev_no') echo e(doc_rev_label($v));
        elseif ($c['type'] === 'int') echo $v === null ? '—' : e(number_format((int)$v, 0, ',', '.'));
        elseif ($c['name'] === 'code') echo '<span class="mono code">' . e($v) . '</span>';
        else echo e(mb_strimwidth((string)$v, 0, 70, '…')) ?: '—' ?></td><?php endforeach ?>
      <?php if ($apSt !== null): ?><td><?= approval_badge($apSt[(int)$r['id']] ?? ['enabled' => false]) ?></td><?php endif ?>
      <td class="r acts">
        <?php if ($key === 'training_records' && $trnOk): ?><a href="pelatihan_view.php?id=<?= (int)$r['id'] ?>" title="Sertifikat, QR &amp; verifikasi"><?= icon('file', 16) ?></a><a href="pelatihan_pdf.php?id=<?= (int)$r['id'] ?>" title="Unduh sertifikat PDF"><?= icon('download', 16) ?></a><?php endif ?>
        <?php if (grp_def($key)): ?><a href="grup_view.php?e=<?= e($key) ?>&id=<?= (int)$r['id'] ?>" title="Detail &amp; cetak"><?= icon('file', 16) ?></a><a href="grup_pdf.php?e=<?= e($key) ?>&id=<?= (int)$r['id'] ?>" title="Unduh PDF"><?= icon('download', 16) ?></a><?php endif ?>
        <?php if ($key === 'permits'): ?><a href="ptw_view.php?id=<?= $r['id'] ?>" title="Lihat &amp; QR Code"><?= icon('file', 16) ?></a><a href="ptw_pdf.php?id=<?= $r['id'] ?>" title="Unduh PDF"><?= icon('download', 16) ?></a><?php endif ?>
        <?php if ($key === 'moc'): ?><a href="moc_view.php?id=<?= (int)$r['id'] ?>" title="Detail, tindak lanjut &amp; persetujuan"><?= icon('file', 16) ?></a><a href="moc_pdf.php?id=<?= (int)$r['id'] ?>" title="Unduh PDF"><?= icon('download', 16) ?></a><?php endif ?>
        <?php if ($key === 'capa' && $photoOk): $n = $pc[(int)$r['id']] ?? 0; ?><a href="capa_view.php?id=<?= $r['id'] ?>" class="pw" title="Detail, foto &amp; cetak (<?= $n ?> foto)"><?= icon('file', 16) ?><?php if ($n): ?><span class="pc"><?= $n ?></span><?php endif ?></a><a href="capa_pdf.php?id=<?= $r['id'] ?>" title="Unduh PDF"><?= icon('download', 16) ?></a><?php endif ?>
        <?php if ($recOk): $n = $rc[(int)$r['id']] ?? 0; ?><a href="record_view.php?e=<?= e($recE) ?>&id=<?= $r['id'] ?>" class="pw" title="Detail, foto &amp; cetak (<?= $n ?> foto)"><?= icon('file', 16) ?><?php if ($n): ?><span class="pc"><?= $n ?></span><?php endif ?></a><a href="record_pdf.php?e=<?= e($recE) ?>&id=<?= $r['id'] ?>" title="Unduh PDF"><?= icon('download', 16) ?></a><?php endif ?>
        <?php if ($empOk): ?><a href="karyawan_view.php?id=<?= $r['id'] ?>" class="pw" title="Kartu ID, foto &amp; QR"><?= icon('file', 16) ?><?php if (!empty($r['photo_file'])): ?><span class="pc"><?= icon('camera', 9) ?></span><?php endif ?></a><a href="karyawan_pdf.php?id=<?= $r['id'] ?>" title="Unduh PDF Kartu ID"><?= icon('download', 16) ?></a><?php endif ?>
        <?php if ($key === 'equipment' && $canW): ?><a href="aset_qr.php?id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener" title="Cetak label QR aset"><?= icon('qr', 16) ?></a><?php endif ?>
        <?php if ($key === 'equipment' && function_exists('insp_ready')): ?><a href="inspeksi_aset.php?equipment=<?= $r['id'] ?>#riwayat" title="Inspeksi &amp; riwayat aset"><?= icon('clipboard', 16) ?></a><?php endif ?>
        <?php if ($key === 'contractors'): ?><a href="kontraktor_view.php?id=<?= (int)$r['id'] ?>" title="Status akses, dokumen &amp; pekerja"><?= icon('file', 16) ?></a><?php endif ?>
        <?php if (in_array($key, ['contractor_docs', 'contractor_certs'], true)): ?><a href="kontraktor_berkas.php?e=<?= $key === 'contractor_docs' ? 'doc' : 'cert' ?>&id=<?= (int)$r['id'] ?>" class="pw" title="Berkas scan"><?= icon('file', 16) ?><?php if (!empty($r['file_stored'])): ?><span class="pc">1</span><?php endif ?></a><?php endif ?>
        <?php if ($key === 'contractor_workers' && $canW): ?><a href="pekerja_foto.php?id=<?= (int)$r['id'] ?>" class="pw" title="Foto pekerja"><?= icon('camera', 16) ?><?php if (!empty($r['photo_file'])): ?><span class="pc">1</span><?php endif ?></a><?php endif ?>
        <?php if ($key === 'contractor_workers' && $canW): ?><a href="kartu_pekerja.php?id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener" title="Kartu QR pekerja"><?= icon('qr', 16) ?></a><?php endif ?>
        <?php if ($key === 'visits'): ?><a href="tamu_view.php?id=<?= (int)$r['id'] ?>" title="Tautan induksi, QR &amp; riwayat"><?= icon('file', 16) ?></a><?php endif ?>
        <?php if ($key === 'objectives'): ?><a href="sasaran_view.php?id=<?= (int)$r['id'] ?>" title="Capaian &amp; tren"><?= icon('chart', 16) ?></a><?php endif ?>
        <?php if ($key === 'audits' && ($r['standard'] ?? '') === SMK3_STANDARD && smk3_ready()): ?><a href="audit_smk3.php?id=<?= (int)$r['id'] ?>" title="Checklist 166 kriteria &amp; tingkat pencapaian SMK3"><?= icon('clipboard', 16) ?></a><a href="audit_smk3_laporan.php?id=<?= (int)$r['id'] ?>" title="Laporan Audit SMK3"><?= icon('printer', 16) ?></a><?php endif ?>
        <?php if ($key === 'audits' && ($r['standard'] ?? '') === ISO45_STANDARD): ?><a href="audit_iso45001.php?id=<?= (int)$r['id'] ?>" title="Checklist surveillance ISO 45001"><?= icon('clipboard', 16) ?></a><a href="audit_iso45001_laporan.php?id=<?= (int)$r['id'] ?>" title="Laporan Audit ISO 45001"><?= icon('printer', 16) ?></a><?php endif ?>
        <?php if ($key === 'audits' && ($r['standard'] ?? '') === ISO14_STANDARD): ?><a href="audit_iso14001.php?id=<?= (int)$r['id'] ?>" title="Checklist audit ISO 14001"><?= icon('clipboard', 16) ?></a><a href="audit_iso14001_laporan.php?id=<?= (int)$r['id'] ?>" title="Laporan Audit ISO 14001"><?= icon('printer', 16) ?></a><?php endif ?>
        <?php if ($key === 'audits' && ($r['standard'] ?? '') === ISO9_STANDARD): ?><a href="audit_iso9001.php?id=<?= (int)$r['id'] ?>" title="Checklist audit ISO 9001:2026"><?= icon('clipboard', 16) ?></a><a href="audit_iso9001_laporan.php?id=<?= (int)$r['id'] ?>" title="Laporan Audit ISO 9001"><?= icon('printer', 16) ?></a><?php endif ?>
        <?php if ($key === 'audits' && ($r['standard'] ?? '') === ISO55_STANDARD): ?><a href="audit_iso55001.php?id=<?= (int)$r['id'] ?>" title="Checklist audit ISO 55001:2024"><?= icon('clipboard', 16) ?></a><a href="audit_iso55001_laporan.php?id=<?= (int)$r['id'] ?>" title="Laporan Audit ISO 55001"><?= icon('printer', 16) ?></a><?php endif ?>
        <?php if ($key === 'audits' && ($r['standard'] ?? '') === ISO31_STANDARD): ?><a href="audit_iso31000.php?id=<?= (int)$r['id'] ?>" title="Checklist audit ISO 31000:2018"><?= icon('clipboard', 16) ?></a><a href="audit_iso31000_laporan.php?id=<?= (int)$r['id'] ?>" title="Laporan Audit ISO 31000"><?= icon('printer', 16) ?></a><?php endif ?>
        <?php if ($key === 'audits' && ($r['standard'] ?? '') === UU27_STANDARD): ?><a href="audit_uu27.php?id=<?= (int)$r['id'] ?>" title="Checklist kepatuhan UU 27/2026"><?= icon('clipboard', 16) ?></a><a href="audit_uu27_laporan.php?id=<?= (int)$r['id'] ?>" title="Laporan Audit UU 27/2026"><?= icon('printer', 16) ?></a><?php endif ?>
        <?php if ($key === 'management_reviews'): ?><a href="tinjauan_view.php?id=<?= (int)$r['id'] ?>" title="Bahan, keputusan &amp; pengesahan"><?= icon('file', 16) ?></a><a href="laporan_direksi_pdf.php?review=<?= (int)$r['id'] ?>" title="Unduh PDF laporan direksi"><?= icon('download', 16) ?></a><?php endif ?>
        <?php if ($key === 'p2k3_committees'): ?><a href="p2k3_view.php?id=<?= (int)$r['id'] ?>" title="Susunan, rapat &amp; kepatuhan"><?= icon('file', 16) ?></a><a href="p2k3_laporan.php?c=<?= (int)$r['id'] ?>" title="Laporan kegiatan P2K3"><?= icon('printer', 16) ?></a><?php endif ?>
        <?php if ($key === 'p2k3_meetings'): ?><a href="p2k3_rapat.php?id=<?= (int)$r['id'] ?>" title="Daftar hadir, notulen, tindak lanjut &amp; pengesahan"><?= icon('file', 16) ?></a><?php endif ?>
        <?php if ($key === 'regulations'): ?><a href="regulasi_view.php?id=<?= (int)$r['id'] ?>" title="Rincian, kewajiban &amp; status kepatuhan"><?= icon('file', 16) ?></a><?php endif ?>
        <?php if ($key === 'reg_obligations'): ?><a href="regulasi_eval.php?id=<?= (int)$r['id'] ?>" title="Evaluasi kepatuhan, bukti &amp; tindak lanjut"><?= icon('clipboard', 16) ?></a><?php endif ?>
        <?php if ($key === 'company_permits'): ?><a href="izin_berkas.php?id=<?= (int)$r['id'] ?>" class="pw" title="Rincian &amp; berkas scan"><?= icon('file', 16) ?><?php if (!empty($r['file_stored'])): ?><span class="pc">1</span><?php endif ?></a><?php endif ?>
        <?php if ($key === 'reg_equipment'): ?><a href="pjk3_view.php?id=<?= (int)$r['id'] ?>" title="Detail, SKP &amp; riwayat uji"><?= icon('file', 16) ?></a><?php endif ?>
        <?php if ($key === 'lb3_permits'): ?><a href="limbah_berkas.php?id=<?= (int)$r['id'] ?>" class="pw" title="Berkas scan izin"><?= icon('file', 16) ?><?php if (!empty($r['file_stored'])): ?><span class="pc">1</span><?php endif ?></a><?php endif ?>
        <?php if ($key === 'lb3_reports'): ?><a href="limbah_simpel.php?r=<?= (int)$r['id'] ?>" title="Kesiapan data, logbook &amp; neraca periode ini"><?= icon('clipboard', 16) ?></a><?php endif ?>
        <?php if ($key === 'chemicals'): ?><a href="kimia_view.php?id=<?= (int)$r['id'] ?>" title="Detail, SDS &amp; lokasi simpan"><?= icon('file', 16) ?></a><?php endif ?>
        <?php if ($key === 'documents'): ?><a href="dokumen_view.php?id=<?= (int)$r['id'] ?>" title="Detail, revisi &amp; persetujuan"><?= icon('file', 16) ?></a><?php endif ?>
        <?php if ($key === 'findings' && cft_ready()): $fc = $fndCnt[(int)$r['id']] ?? ['n' => 0, 'open' => 0]; ?>
          <?php if ($fc['n'] > 0): ?><a href="module.php?m=capa&finding_id=<?= (int)$r['id'] ?>" class="pw" title="<?= (int)$fc['n'] ?> CAPA terkait (<?= (int)$fc['open'] ?> belum selesai)"><?= icon('check', 16) ?><span class="pc"><?= (int)$fc['n'] ?></span></a><?php endif ?>
          <?php if ($capaW): ?><a href="module.php?m=capa&a=new&finding_id=<?= (int)$r['id'] ?>" title="Buat CAPA untuk temuan ini"><?= icon('plus', 16) ?></a><?php endif ?>
        <?php endif ?>
        <?php if ($key === 'checklist_templates'): ?><a href="checklist_view.php?id=<?= $r['id'] ?>" title="Kelola butir checklist"><?= icon('file', 16) ?></a><?php endif ?>
        <?php if ($canD): ?><a href="audit_log.php?e=<?= e($T) ?>&rid=<?= (int)$r['id'] ?>" title="Riwayat perubahan (jejak audit)"><?= icon('history', 16) ?></a><?php endif ?>
        <?php if ($canW && row_can_edit($T, $r)): ?><a href="<?= e($self) ?>&a=edit&id=<?= $r['id'] ?>" title="Ubah"><?= icon('edit', 16) ?></a><?php endif ?>
        <?php if ($canD): ?><form method="post" onsubmit="return confirm('Hapus data ini? Data tetap tersimpan dan dapat dipulihkan dari menu Data Terhapus.')"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button title="Hapus" class="danger"><?= icon('trash', 16) ?></button></form><?php endif ?>
      </td></tr>
    <?php endforeach ?>
    </tbody></table></div>
  <?php if ($pages > 1):
    $pq = ['m' => $key]; if ($q !== '') $pq['q'] = $q; if ($fActive) $pq['f'] = $fActive; if ($scopeId > 0) $pq[$scopeCol] = $scopeId; ?>
  <div class="pager"><?php foreach (srch_page_window($page, $pages) as $i): if ($i === null): ?><span class="muted" style="align-self:center">…</span><?php else: ?><a class="<?= $i === $page ? 'on' : '' ?>" href="module.php?<?= e(http_build_query($pq + ['p' => $i])) ?>"><?= $i ?></a><?php endif; endforeach ?></div><?php endif ?>
</div>
<?php layout_bottom();
