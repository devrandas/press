<?php
/** Logika turunan sebelum simpan (skor risiko, evaluasi NAB, status stok, dsb.) */
function hook_before_save(string $table, array &$d, ?int $id = null): void {
    switch ($table) {
        case 'hira':
            $s = (int)$d['likelihood'] * (int)$d['severity'];
            $d['risk_score'] = $s;
            $d['risk_level'] = hira_level($s);
            // risiko residual (setelah pengendalian): skor & level dihitung dari Kemungkinan x Keparahan residual bila keduanya dinilai
            $rs = (int)($d['residual_likelihood'] ?? 0) * (int)($d['residual_severity'] ?? 0);
            $d['residual_score'] = $rs > 0 ? $rs : null;
            $d['residual_level'] = $rs > 0 ? hira_level($rs) : null;
            break;
        case 'exposure':
            $d['result'] = ($d['nab'] !== null && $d['value'] > $d['nab']) ? 'Melebihi NAB' : 'Memenuhi';
            break;
        case 'env_monitoring':
            $d['result'] = ($d['limit_value'] !== null && $d['value'] > $d['limit_value']) ? 'Melebihi' : 'Memenuhi';
            break;
        case 'ppe_items':
            $d['status'] = ((int)$d['stock'] <= (int)$d['min_stock']) ? 'Stok Menipis' : 'Aman';
            break;
        case 'users':
            access_users_before_save($d);
            break;
        case 'documents':   // Rev., persetujuan, tinjau ulang, dan status dihitung dari revisi (dokumen_view.php), bukan dari form
            doc_before_save($d, $id);
            break;
        case 'pdp_breaches': case 'pdp_ropa': case 'pdp_retention':   // batas 3 x 24 jam & status pemberitahuan kebocoran data
            pdp_before_save($table, $d, $id);
            break;
        case 'moc_requests': case 'moc_tasks':   // tingkat risiko, tanggal ditutup, status tindak lanjut
            moc_before_save($table, $d, $id);
            break;
        case 'supplier_evaluations':   // skor total tertimbang, grade, dan hasil
            mutu_eval_compute($d);
            break;
        case 'calibration_records':    // jatuh tempo otomatis dari interval alat ukur
            mutu_cal_before_save($d);
            break;
        case 'ncr':
        case 'complaints':             // tanggal ditutup otomatis
            mutu_close_date($table, $d, $id);
            break;
        case 'contractor_evaluations': case 'contractor_docs': case 'contractor_certs': case 'contractor_workers': case 'visits':
            kont_before_save($table, $d, $id);
            break;
        case 'objectives':             // satuan & arah target dari registri indikator otomatis
            sasaran_before_save($d, $id);
            break;
        case 'management_reviews':     // status & data alur hanya diubah lewat tinjauan_view.php
            tm_before_save($d, $id);
            break;
        case 'review_actions':         // status mengikuti tanggal selesai / jatuh tempo
            sasaran_action_before_save($d, $id);
            break;
        case 'p2k3_committees': case 'p2k3_members': case 'p2k3_meetings': case 'p2k3_actions':   // status rapat hanya lewat p2k3_rapat.php; tindak lanjut mengikuti tanggal
            p2k3_before_save($table, $d, $id);
            break;
        case 'chem_locations': case 'chemicals': case 'chemical_stock':   // satuan stok ikut bahan; status SDS, total stok, kompatibilitas & fasilitas dihitung di kim_after_change
            kim_before_save($table, $d, $id);
            break;
        case 'lb3_codes': case 'lb3_partners': case 'lb3_permits': case 'lb3_entries': case 'lb3_shipments': case 'lb3_reports':   // batas simpan, snapshot kode, berat kg, status izin, periode laporan; sisa & status dihitung di lb3_after_change
            lb3_before_save($table, $d, $id);
            break;
        case 'reg_equipment':   // acuan peraturan awal dari kategori; status uji & operator dihitung di pjk_after_change
            pjk_before_save($table, $d, $id);
            break;
        case 'regulations': case 'reg_obligations':   // keberlakuan & siklus evaluasi; status kepatuhan dihitung di rg_after_change
            rg_before_save($table, $d, $id);
            break;
        case 'company_permits':   // status masa berlaku (Berlaku / Segera Berakhir / Kedaluwarsa), perpanjangan
            izn_before_save($table, $d, $id);
            break;
        case 'contractor_violations': case 'contractor_perf': case 'contractor_closeouts':   // CSMS: poin, skor & grade otomatis, angka selama kontrak
            csms_before_save($table, $d, $id);
            break;
        case 'capa':
            if (!empty($d['completed_date'])) $d['status'] = 'Selesai';
            elseif ($d['status'] !== 'Selesai' && !empty($d['due_date']) && $d['due_date'] < date('Y-m-d')) $d['status'] = 'Terlambat';
            break;
    }
}
/** Setelah simpan (tambah / ubah) atau hapus: samakan data turunan (status kalibrasi alat ukur, ringkasan evaluasi pemasok) */
function hook_after_save(string $table, int $id, ?array $before = null): void {
    mutu_after_change($table, $id, $before);
    kont_after_change($table, $id, $before);
    csms_after_change($table, $id, $before);   // CSMS: status akses kontraktor, Blacklist, penutupan kerja sama
    kim_after_change($table, $id, $before);
    lb3_after_change($table, $id, $before);   // Limbah B3: sisa FIFO & status batas simpan, status izin pihak
    rg_after_change($table, $id, $before);    // Kepatuhan Hukum: status kewajiban & peraturan dihitung dari evaluasi
    izn_after_change($table, $id, $before);   // Perizinan: status masa berlaku
    pjk_after_change($table, $id, $before);   // status uji berkala, SKP aktif, operator ber-SIO (Pesawat & Instalasi PJK3)   // status SDS, total stok, kompatibilitas penyimpanan & fasilitas lokasi (Bahan Kimia & SDS)
}
function hook_after_insert(string $table, array $d, int $id): void {
    if ($table === 'permits') { // kode verifikasi acak untuk QR (tidak bisa ditebak)
        db()->prepare('UPDATE permits SET verify_token=? WHERE id=?')->execute([bin2hex(random_bytes(16)), $id]);
    }
    if ($table === 'employees') { // kode verifikasi acak untuk QR Kartu ID (abaikan bila migrate_idcard.sql belum dijalankan)
        try { db()->prepare('UPDATE employees SET verify_token=? WHERE id=?')->execute([bin2hex(random_bytes(16)), $id]); } catch (PDOException $e) {}
    }
    if ($table === 'training_records') { // kode verifikasi acak untuk QR sertifikat
        try { db()->prepare('UPDATE training_records SET verify_token=? WHERE id=? AND verify_token IS NULL')->execute([bin2hex(random_bytes(16)), $id]); } catch (PDOException $e) {}
    }
    if ($table === 'equipment') { // token acak untuk QR label aset (abaikan bila skema mobile belum ada; dibuat otomatis saat dibutuhkan)
        try { db()->prepare('UPDATE equipment SET qr_token=? WHERE id=? AND qr_token IS NULL')->execute([bin2hex(random_bytes(16)), $id]); } catch (PDOException $e) {}
    }
    kont_after_insert($table, $d, $id);   // token QR pekerja / tamu
    if ($table === 'ppe_issuance' && !empty($d['item_id'])) {
        $pdo = db();
        $pdo->prepare('UPDATE ppe_items SET stock=GREATEST(stock-?,0) WHERE id=?')->execute([(int)$d['qty'], $d['item_id']]);
        $pdo->prepare("UPDATE ppe_items SET status=IF(stock<=min_stock,'Stok Menipis','Aman') WHERE id=?")->execute([$d['item_id']]);
    }
}
