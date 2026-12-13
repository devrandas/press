-- =====================================================================================
-- QHSES ERP - DATA DEMO: akun tiap peran, kontraktor (portal), auditor & surveyor eksternal
-- =====================================================================================
-- CARA PAKAI
--   1. Impor database.sql, lalu BUKA APLIKASI & login sekali (admin bawaan) agar semua tabel
--      modul dibuat otomatis (kontraktor, PTW Tipe 2, hazard, PJK3, dokumen, dst.).
--   2. phpMyAdmin > pilih database qhses_erp > Import > seed_demo.sql.
--   3. Aman dijalankan BERULANG: data demo (ID 101+) dihapus lalu dibuat ulang; tanggal selalu
--      relatif terhadap hari ini, sehingga status "berlaku / segera berakhir" tetap masuk akal.
--   4. Daftar akun, password, PIN & tautan: lihat DEMO_AKUN.md. Hapus semuanya: seed_demo_hapus.sql.
-- Password semua akun demo: Demo@Padli2026   (HANYA UNTUK DEMO; jangan dipakai di produksi)
-- Seed ini tidak memalsukan tanda tangan digital: dokumen yang butuh TTD (PTW, dll.) dibuat
-- dalam status menunggu supaya alur persetujuan dapat didemokan langsung oleh tiap peran.
-- =====================================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;
USE `qhses_erp`;

-- ---------- 0. BERSIHKAN DATA DEMO LAMA (ID 101+ / penanda DEMO) agar seed bisa dijalankan ulang ----------
SET FOREIGN_KEY_CHECKS=0;
DELETE FROM `ptw2_photos` WHERE id BETWEEN 101 AND 199;
DELETE FROM `ptw2_inspections` WHERE id BETWEEN 101 AND 199;
DELETE FROM `ptw2_permits` WHERE id BETWEEN 101 AND 199;
DELETE FROM `ptw2_portal` WHERE worker_id BETWEEN 101 AND 199;
DELETE FROM `ptw2_mandates` WHERE id BETWEEN 101 AND 199;
DELETE FROM `hazard_obs` WHERE id BETWEEN 101 AND 199;
DELETE FROM `visits` WHERE id BETWEEN 101 AND 199;
DELETE FROM `contractor_certs` WHERE id BETWEEN 101 AND 199;
DELETE FROM `contractor_workers` WHERE id BETWEEN 101 AND 199;
DELETE FROM `contractor_docs` WHERE id BETWEEN 101 AND 199;
DELETE FROM `contractor_evaluations` WHERE id BETWEEN 101 AND 199;
DELETE FROM `contractors` WHERE id BETWEEN 101 AND 199;
DELETE FROM `reg_inspections` WHERE id BETWEEN 101 AND 199;
DELETE FROM `reg_equipment` WHERE id BETWEEN 101 AND 199;
DELETE FROM `company_permits` WHERE id BETWEEN 101 AND 199;
DELETE FROM `document_revisions` WHERE id BETWEEN 101 AND 199;
DELETE FROM `documents` WHERE id BETWEEN 101 AND 199;
DELETE FROM `permits` WHERE id BETWEEN 101 AND 199;
DELETE FROM `jsa` WHERE id BETWEEN 101 AND 199;
DELETE FROM `hse_mandates` WHERE id BETWEEN 101 AND 199;
DELETE FROM `hse_sites` WHERE id BETWEEN 101 AND 199;
DELETE FROM `users` WHERE id BETWEEN 101 AND 199;
DELETE FROM `employees` WHERE id BETWEEN 101 AND 199;
UPDATE `employees` SET ptw_submit=0 WHERE id=103;

SET FOREIGN_KEY_CHECKS=0;

-- ---------- 1. KARYAWAN ----------
INSERT INTO `employees` (id,nik,name,department_id,position,phone,join_date,status,verify_token,email) VALUES
(101,'2001','Ir. Bambang Hartono',4,'HSE Manager','0812-0000-2001','2023-01-10','Aktif','03c7d151813d902eeb034c6e8f41b16d','demo.hsemanager@padli.local'),
(102,'2002','Demo Administrator',5,'IT & System Administrator','0812-0000-2002','2023-01-10','Aktif','c7b373fec4b0d600b37fc58f949a213d','demo.admin@padli.local'),
(103,'2003','Ir. Surya Wijaya',1,'Project Manager','0812-0000-2003','2023-01-10','Aktif','294badb5d0525f703a81f664f9b00dd0','demo.pm@padli.local');
-- karyawan bawaan yang dipakai akun demo: beri email, hak mengajukan PTW (foreman) & delegasi TTD tahap HSE (HSE Officer)
UPDATE `employees` SET email='demo.foreman@padli.local', ptw_submit=1 WHERE id=1;
UPDATE `employees` SET email='demo.hseofficer@padli.local', ptw_hse_sign=1, ptw_hse_by=101, ptw_hse_at=NOW() WHERE id=2;
UPDATE `employees` SET email='demo.supervisor@padli.local', ptw_submit=1 WHERE id=5;
UPDATE `employees` SET email='demo.viewer@padli.local' WHERE id=6;
UPDATE `employees` SET ptw_submit=1 WHERE id=103;

-- ---------- 2. AKUN PENGGUNA (password: Demo@Padli2026) ----------
INSERT INTO `users` (id,name,email,password,role,is_active,must_change_password,password_changed_at,employee_id,pw_local,menu_mode,menu_extra) VALUES
(101,'Demo Administrator','demo.admin@padli.local','$2y$10$nyyiDdAmSYBiR3l8eGMS8ePawvIOIK4dO.lLwLKqGwurZFLnYk2Ka','admin','Aktif',0,NOW(),102,1,'default',NULL),
(102,'Ir. Bambang Hartono','demo.hsemanager@padli.local','$2y$10$nyyiDdAmSYBiR3l8eGMS8ePawvIOIK4dO.lLwLKqGwurZFLnYk2Ka','hse_manager','Aktif',0,NOW(),101,1,'default',NULL),
(103,'Rina Marlina','demo.hseofficer@padli.local','$2y$10$nyyiDdAmSYBiR3l8eGMS8ePawvIOIK4dO.lLwLKqGwurZFLnYk2Ka','supervisor','Aktif',0,NOW(),2,1,'default',NULL),
(104,'Hendra Gunawan','demo.supervisor@padli.local','$2y$10$nyyiDdAmSYBiR3l8eGMS8ePawvIOIK4dO.lLwLKqGwurZFLnYk2Ka','supervisor','Aktif',0,NOW(),5,1,'default',NULL),
(105,'Budi Santoso','demo.foreman@padli.local','$2y$10$nyyiDdAmSYBiR3l8eGMS8ePawvIOIK4dO.lLwLKqGwurZFLnYk2Ka','foreman','Aktif',0,NOW(),1,1,'default',NULL),
(106,'Siti Aminah','demo.viewer@padli.local','$2y$10$nyyiDdAmSYBiR3l8eGMS8ePawvIOIK4dO.lLwLKqGwurZFLnYk2Ka','viewer','Aktif',0,NOW(),6,1,'default',NULL),
(107,'Ir. Surya Wijaya','demo.pm@padli.local','$2y$10$nyyiDdAmSYBiR3l8eGMS8ePawvIOIK4dO.lLwLKqGwurZFLnYk2Ka','supervisor','Aktif',0,NOW(),103,1,'default',NULL),
(108,'Auditor Eksternal (Lembaga Sertifikasi ISO)','auditor.eksternal@demo.padli.local','$2y$10$nyyiDdAmSYBiR3l8eGMS8ePawvIOIK4dO.lLwLKqGwurZFLnYk2Ka','viewer','Aktif',0,NOW(),NULL,1,'manual','["dashboard_terpadu", "hse_report", "analytics", "bukti_audit", "laporan_direksi", "sasaran_capaian", "documents", "dokumen_daftar", "audits", "findings", "capa", "investigations", "incidents", "ncr", "complaints", "objectives", "objective_progress", "management_reviews", "review_actions", "regulasi", "regulations", "reg_obligations", "company_permits", "izin", "hira", "jsa", "permits", "ptw2", "moc", "inspections", "hazard", "drills", "emergency_plans", "contractors", "contractor_evaluations", "contractor_docs", "contractor_perf", "contractor_violations", "csms", "trainings", "training_records", "manhours", "env_aspects", "env_monitoring", "p2k3", "p2k3_committees", "p2k3_meetings"]'),
(109,'Surveyor Eksternal (Kemnaker / PJK3 / Asuransi)','surveyor.eksternal@demo.padli.local','$2y$10$nyyiDdAmSYBiR3l8eGMS8ePawvIOIK4dO.lLwLKqGwurZFLnYk2Ka','viewer','Aktif',0,NOW(),NULL,1,'manual','["dashboard_terpadu", "hse_report", "pjk3", "reg_equipment", "equipment_operators", "company_permits", "izin", "permits", "jsa", "hira", "ptw2", "asset_insp", "inspections", "hazard", "incidents", "emergency_plans", "drills", "equipment", "ppe_items", "ppe_issuance", "contractors", "contractor_docs", "contractor_workers", "contractor_certs", "csms", "gate", "kimia", "chemicals", "limbah", "lb3_entries", "lb3_permits", "regulasi", "regulations", "reg_obligations", "dokumen_daftar", "documents", "p2k3"]');

-- ---------- 3. SITE, MANDAT HSE OFFICER, PENYETUJU PTW TIPE 2 ----------
INSERT INTO `hse_sites` (id,code,name,project_name,keywords,status,ptw_type) VALUES
(101,'YARD-BTM','Galangan Batam Utama','Proyek Docking & Repair KM Sinar Bahari','dok 2,dock 2,galangan,yard','Aktif',2),
(102,'WS-TU','Workshop Tanjung Uncang','Fabrikasi & Maintenance Fasilitas','workshop,tanjung uncang','Aktif',1);
INSERT INTO `hse_mandates` (id,site_id,employee_id,duty,start_date,end_date,status,notes,assigned_by,assigned_at) VALUES
(101,101,2,'Utama',CURDATE() - INTERVAL 90 DAY,NULL,'Aktif','Mandat demo: penanggung jawab Formulir HSE Harian site Galangan',1,NOW()),
(102,102,2,'Utama',CURDATE() - INTERVAL 90 DAY,NULL,'Aktif','Mandat demo: site Workshop',1,NOW());
INSERT INTO `ptw2_mandates` (id,site_id,employee_id,duty,start_date,end_date,status,notes,assigned_by,assigned_at) VALUES
(101,101,103,'Ship Repair Manager',CURDATE() - INTERVAL 90 DAY,NULL,'Aktif','Penyetuju akhir PTW Kontraktor (demo)',1,NOW()),
(102,101,5,'Project Superintendent',CURDATE() - INTERVAL 90 DAY,NULL,'Aktif','Penyetuju akhir PTW Kontraktor (demo)',1,NOW());

-- ---------- 4. JSA & PTW INTERNAL (alur foreman -> supervisor -> HSE -> penyetuju) ----------
INSERT INTO `jsa` (id,code,job_title,department_id,steps,hazards,controls,prepared_by,jsa_date,status) VALUES
(101,'JSA-2026-0101','Penggantian panel distribusi lantai 2',1,'1. Isolasi & LOTO sumber daya\n2. Pembongkaran panel lama\n3. Pemasangan panel baru\n4. Pengujian & pengembalian daya','Sengatan listrik; tertimpa beban panel; arc flash','LOTO + verifikasi tegangan nol; APD dielektrik; minimal 2 orang; rambu area kerja',1,CURDATE() - INTERVAL 3 DAY,'Disetujui'),
(102,'JSA-2026-0102','Pengecatan dinding gudang 1',1,'1. Persiapan area & ventilasi\n2. Pengecatan\n3. Pembersihan alat','Paparan uap pelarut; terpeleset; kerja di tangga','Masker respirator organik; ventilasi; tangga bersertifikat; rambu lantai basah',1,CURDATE() - INTERVAL 1 DAY,'Draft');
INSERT INTO `permits` (id,code,work_type,location,jsa_id,requester_id,approver_id,standby_man,start_date,end_date,work_desc,precautions,status,verify_token,site_id) VALUES
(101,'PTW-2026-0101','Listrik / LOTO','Gedung A lantai 2 - ruang panel',101,1,103,NULL,CURDATE() + INTERVAL 1 DAY,CURDATE() + INTERVAL 2 DAY,'Penggantian panel distribusi lama dengan panel baru.','LOTO, APD dielektrik, area dibarikade, 2 orang bekerja.','Draft',MD5('demo-permit-101'),101);

-- ---------- 5. KONTRAKTOR, PRAKUALIFIKASI, DOKUMEN, PEKERJA, SERTIFIKAT, PIN PORTAL ----------
INSERT INTO `contractors` (id,code,name,business_field,scope,risk_level,npwp,address,pic_name,phone,email,contract_no,contract_start,contract_end,sponsor_id,status) VALUES
(101,'KTR-DEMO-001','PT Samudra Karya Teknik','Galangan / Perkapalan','Perbaikan lambung, pengelasan & pengecatan kapal','Tinggi','01.234.567.8-215.000','Kawasan Industri Kabil, Batam','Rudi Hartono','0778-111-001','k3@samudrakarya.example','PO-2026/DOCK/0101',CURDATE() - INTERVAL 120 DAY,CURDATE() + INTERVAL 240 DAY,5,'Aktif'),
(102,'KTR-DEMO-002','CV Mitra Pelita Scaffolding','Perancah (Scaffolding)','Pemasangan & pembongkaran perancah','Sedang','02.345.678.9-215.000','Batu Ampar, Batam','Hasan Basri','0778-111-002','admin@mitrapelita.example','PO-2026/SCF/0102',CURDATE() - INTERVAL 60 DAY,CURDATE() + INTERVAL 120 DAY,5,'Aktif'),
(103,'KTR-DEMO-003','PT Baja Sentosa Perkasa','Fabrikasi & Pengelasan','Fabrikasi struktur baja','Tinggi','03.456.789.0-215.000','Tanjung Uncang, Batam','Mahmud Siregar','0778-111-003','info@bajasentosa.example','PO-2025/FAB/0103',CURDATE() - INTERVAL 400 DAY,CURDATE() - INTERVAL 30 DAY,5,'Aktif');
INSERT INTO `contractor_evaluations` (id,code,contractor_id,eval_date,evaluator_id,ltifr,trir,fatalities_3y,score_sms,score_perf,score_legal,score_comp,score_risk,score_emerg,total_score,grade,result,valid_until,conditions,notes) VALUES
(101,'PQ-2026-0101',101,CURDATE() - INTERVAL 60 DAY,2,0.00,0.80,0,90,85,90,80,85,80,86.0,'A','Lulus',CURDATE() - INTERVAL 60 DAY + INTERVAL 12 MONTH,NULL,'Demo: kontraktor risiko tinggi, SMS matang.'),
(102,'PQ-2026-0102',102,CURDATE() - INTERVAL 40 DAY,2,1.20,2.10,0,78,70,75,70,70,65,72.5,'C','Bersyarat',CURDATE() - INTERVAL 40 DAY + INTERVAL 6 MONTH,'Wajib pengawas bersertifikat Perancah di setiap shift; tinjau ulang dalam 6 bulan.','Demo: lulus bersyarat.'),
(103,'PQ-2025-0103',103,CURDATE() - INTERVAL 400 DAY,2,0.50,1.00,0,80,80,80,80,80,80,80.0,'B','Lulus',CURDATE() - INTERVAL 400 DAY + INTERVAL 12 MONTH,NULL,'Demo: prakualifikasi lama sudah berakhir.');
INSERT INTO `contractor_docs` (id,contractor_id,doc_type,doc_no,issuer,issue_date,expiry_date,is_required,status,notes) VALUES
(101,101,'NIB (OSS)','8120012345678','OSS RBA',CURDATE() - INTERVAL 700 DAY,NULL,'Ya','Tanpa Batas Waktu','Demo'),
(102,101,'BPJS Ketenagakerjaan','BPJS-TK-2026-0101','BPJS Ketenagakerjaan',CURDATE() - INTERVAL 100 DAY,CURDATE() + INTERVAL 265 DAY,'Ya','Berlaku','Demo'),
(103,101,'Asuransi (CAR / TPL / Tanggung Gugat)','POL/CAR/2026/0101','PT Asuransi Maritim',CURDATE() - INTERVAL 100 DAY,CURDATE() + INTERVAL 265 DAY,'Ya','Berlaku','Demo'),
(104,101,'Sertifikat SMK3 / ISO 45001','SMK3-0101/2025','Lembaga Sertifikasi Independen',CURDATE() - INTERVAL 200 DAY,CURDATE() + INTERVAL 530 DAY,'Ya','Berlaku','Demo'),
(105,102,'NIB (OSS)','8120098765432','OSS RBA',CURDATE() - INTERVAL 500 DAY,NULL,'Ya','Tanpa Batas Waktu','Demo'),
(106,102,'BPJS Ketenagakerjaan','BPJS-TK-2025-0102','BPJS Ketenagakerjaan',CURDATE() - INTERVAL 345 DAY,CURDATE() + INTERVAL 20 DAY,'Ya','Segera Berakhir','Demo: sengaja hampir kedaluwarsa'),
(107,102,'Asuransi (CAR / TPL / Tanggung Gugat)','POL/TPL/2026/0102','PT Asuransi Nusantara',CURDATE() - INTERVAL 50 DAY,CURDATE() + INTERVAL 315 DAY,'Ya','Berlaku','Demo'),
(108,103,'NIB (OSS)','8120055555555','OSS RBA',CURDATE() - INTERVAL 800 DAY,NULL,'Ya','Tanpa Batas Waktu','Demo'),
(109,103,'BPJS Ketenagakerjaan','BPJS-TK-2025-0103','BPJS Ketenagakerjaan',CURDATE() - INTERVAL 380 DAY,CURDATE() - INTERVAL 15 DAY,'Ya','Kedaluwarsa','Demo: sengaja kedaluwarsa'),
(110,103,'Asuransi (CAR / TPL / Tanggung Gugat)','POL/CAR/2025/0103','PT Asuransi Nusantara',CURDATE() - INTERVAL 380 DAY,CURDATE() - INTERVAL 15 DAY,'Ya','Kedaluwarsa','Demo: sengaja kedaluwarsa'),
(111,103,'Sertifikat SMK3 / ISO 45001','SMK3-0103/2024','Lembaga Sertifikasi Independen',CURDATE() - INTERVAL 500 DAY,CURDATE() + INTERVAL 230 DAY,'Ya','Berlaku','Demo');

INSERT INTO `contractor_workers` (id,code,contractor_id,name,id_no,position,phone,status,induction_date,induction_expiry,induction_score,induction_method,token) VALUES
(101,'WRK-DEMO-001',101,'Rudi Hartono','3271010101800001','Project Supervisor','0812-1000-0001','Aktif',CURDATE() - INTERVAL 30 DAY,CURDATE() - INTERVAL 30 DAY + INTERVAL 12 MONTH,92,'Online (QR)','d7ea50a90471170b8317b8e2567ff493'),
(102,'WRK-DEMO-002',101,'Sari Dewanti','3271010202850002','Safety Officer','0812-1000-0002','Aktif',CURDATE() - INTERVAL 30 DAY,CURDATE() - INTERVAL 30 DAY + INTERVAL 12 MONTH,95,'Tatap Muka','d2140c5b48eab60c784c6393b61206de'),
(103,'WRK-DEMO-003',101,'Agus Salim','3271010303900003','Juru Las (Welder)','0812-1000-0003','Aktif',CURDATE() - INTERVAL 30 DAY,CURDATE() - INTERVAL 30 DAY + INTERVAL 12 MONTH,88,'Online (QR)','47e7c699cf80be7e319066431098dc4d'),
(104,'WRK-DEMO-004',101,'Dedi Kurniawan','3271010404920004','Rigger','0812-1000-0004','Aktif',CURDATE() - INTERVAL 350 DAY,CURDATE() - INTERVAL 350 DAY + INTERVAL 12 MONTH,84,'Online (QR)','212d31c1d0c7afdd001a7177a1a88957'),
(105,'WRK-DEMO-005',102,'Hasan Basri','3271010505830005','Supervisor Lapangan','0812-1000-0005','Aktif',CURDATE() - INTERVAL 20 DAY,CURDATE() - INTERVAL 20 DAY + INTERVAL 12 MONTH,90,'Tatap Muka','bc1ead7befdd21d138340839a5365b4d'),
(106,'WRK-DEMO-006',102,'Eko Prasetyo','3271010606880006','Safety Inspector','0812-1000-0006','Aktif',CURDATE() - INTERVAL 20 DAY,CURDATE() - INTERVAL 20 DAY + INTERVAL 12 MONTH,93,'Online (QR)','b0b016c8f24942d883d85ffcb81e42bd'),
(107,'WRK-DEMO-007',102,'Joko Santoso','3271010707910007','Scaffolder','0812-1000-0007','Aktif',CURDATE() - INTERVAL 20 DAY,CURDATE() - INTERVAL 20 DAY + INTERVAL 12 MONTH,86,'Online (QR)','1e8d7f6252fdeeeeee5557f575a04a2b'),
(108,'WRK-DEMO-008',103,'Mahmud Siregar','3271010808790008','Supervisor','0812-1000-0008','Aktif',CURDATE() - INTERVAL 400 DAY,CURDATE() - INTERVAL 400 DAY + INTERVAL 12 MONTH,85,'Tatap Muka','5b8be5258229c4afabfbc6c6cdaab9a4'),
(109,'WRK-DEMO-009',103,'Lukman Hakim','3271010909870009','Safety','0812-1000-0009','Aktif',CURDATE() - INTERVAL 400 DAY,CURDATE() - INTERVAL 400 DAY + INTERVAL 12 MONTH,82,'Tatap Muka','e68196621eb0916fc3fb10984c8d2e3d');
INSERT INTO `contractor_certs` (id,worker_id,cert_type,cert_no,issuer,issue_date,expiry_date,is_required,status,notes) VALUES
(101,101,'Ahli K3 Umum','AK3U-2024-0101','Kemnaker RI',CURDATE() - INTERVAL 600 DAY,CURDATE() + INTERVAL 1200 DAY,'Ya','Berlaku','Demo'),
(102,102,'Ahli K3 Umum','AK3U-2023-0102','Kemnaker RI',CURDATE() - INTERVAL 900 DAY,CURDATE() + INTERVAL 900 DAY,'Ya','Berlaku','Demo'),
(103,102,'Ruang Terbatas (Confined Space)','CS-2025-0102','BNSP / LSP K3',CURDATE() - INTERVAL 300 DAY,CURDATE() + INTERVAL 430 DAY,'Ya','Berlaku','Demo'),
(104,103,'Juru Las (Welder)','WLD-6G-0103','BNSP / LSP Las',CURDATE() - INTERVAL 400 DAY,CURDATE() + INTERVAL 330 DAY,'Ya','Berlaku','Demo'),
(105,103,'Kerja di Ketinggian','WAH-2025-0103','LSP K3',CURDATE() - INTERVAL 200 DAY,CURDATE() + INTERVAL 530 DAY,'Ya','Berlaku','Demo'),
(106,104,'Rigger / Juru Ikat','RIG-2024-0104','LSP Alat Angkat',CURDATE() - INTERVAL 700 DAY,CURDATE() + INTERVAL 25 DAY,'Ya','Segera Berakhir','Demo: sengaja hampir kedaluwarsa'),
(107,105,'Perancah (Scaffolding)','SCF-2024-0105','Kemnaker RI',CURDATE() - INTERVAL 500 DAY,CURDATE() + INTERVAL 600 DAY,'Ya','Berlaku','Demo'),
(108,106,'Ahli K3 Umum','AK3U-2024-0106','Kemnaker RI',CURDATE() - INTERVAL 400 DAY,CURDATE() + INTERVAL 1000 DAY,'Ya','Berlaku','Demo'),
(109,107,'Perancah (Scaffolding)','SCF-2023-0107','Kemnaker RI',CURDATE() - INTERVAL 800 DAY,CURDATE() + INTERVAL 300 DAY,'Ya','Berlaku','Demo');

-- PIN portal (6 digit; di database tersimpan sebagai hash). PIN ada di DEMO_AKUN.md
INSERT INTO `ptw2_portal` (worker_id,pin_hash,active,issued_by,issued_at) VALUES
(101,'$2y$10$jmbbq3eAQ0EShRoLOGxdjOBJ1e0dxSQwIo84Cu7pCNJECiBQRR6gK',1,1,NOW()),
(102,'$2y$10$dIbXuyUeBwDqsHz4LkmxveoMcfUiKdvb3ZPngu5RaBjFfPvPGpz.m',1,1,NOW()),
(105,'$2y$10$1SgG0cq9QstjQRlzcH5pC.hJ/wSFmVWrXpdAvDzT6xDL/2zxLK7HC',1,1,NOW()),
(106,'$2y$10$lFgfnp1P3nlB9rjVCKuLCOk0.4/1q61oWZ4nNN6eOc6PUddQ4t042',1,1,NOW());

-- ---------- 6. PTW KONTRAKTOR (TIPE 2) & HAZARD OBSERVATION ----------
INSERT INTO `ptw2_permits` (id,code,site_id,contractor_id,requester_worker_id,requester_name,requester_position,work_type,location,work_desc,precautions,standby_man,start_date,end_date,status,verify_token) VALUES
(101,'PTW2-2026-0101',101,101,101,'Rudi Hartono','Project Supervisor','Kerja Panas','Dok 2 - lambung kiri frame 40-52','Pengelasan penggantian pelat lambung 12 mm.','Fire watch, APAR 2 unit, selimut api, area bebas bahan mudah terbakar radius 11 m.',NULL,CURDATE() + INTERVAL 1 DAY,CURDATE() + INTERVAL 5 DAY,'Menunggu Inspeksi','a80d5cd0e01fb8c500ff4f1612477621'),
(102,'PTW2-2026-0102',101,101,101,'Rudi Hartono','Project Supervisor','Kerja di Ketinggian','Dok 2 - staging sisi kanan','Pemasangan staging untuk pengecatan lambung kanan.','Full body harness, lifeline, area bawah dibarikade, cek staging harian.',NULL,CURDATE() + INTERVAL 1 DAY,CURDATE() + INTERVAL 7 DAY,'Menunggu HSE','a05cbd110826ccc1a8e3b36eae343d1b'),
(103,'PTW2-2026-0103',101,102,105,'Hasan Basri','Supervisor Lapangan','Ruang Terbatas','Tangki ballast no. 3 port','Pemasangan perancah di dalam tangki ballast untuk inspeksi.','Gas test sebelum masuk, ventilasi mekanis, standby man di mulut tangki, komunikasi radio.','Joko Santoso',CURDATE() + INTERVAL 1 DAY,CURDATE() + INTERVAL 3 DAY,'Menunggu HSE','e82cbed71b9fdc4b9f5967e683e223a5');
INSERT INTO `ptw2_inspections` (id,permit_id,inspector_worker_id,inspector_name,inspector_position,is_safe,notes,lat,lng,inspected_at) VALUES
(101,102,102,'Sari Dewanti','Safety Officer',1,'Staging terpasang sesuai gambar, papan lantai lengkap, lifeline terpasang, area bawah sudah dibarikade. AMAN.',1.1170000,104.0480000,NOW() - INTERVAL 2 HOUR),
(102,103,106,'Eko Prasetyo','Safety Inspector',1,'Akses tangki aman, ventilasi mekanis terpasang, standby man siap. Menunggu gas test HSE. AMAN.',1.1170000,104.0480000,NOW() - INTERVAL 1 HOUR);
INSERT INTO `ptw2_photos` (id,inspection_id,filename,orig_name) VALUES
(101,101,'d3b20000000000000000000000000001.jpg','contoh-inspeksi-1.jpg'),
(102,102,'d3b20000000000000000000000000002.jpg','contoh-inspeksi-2.jpg');
INSERT INTO `hazard_obs` (id,code,contractor_id,site_id,source,creator_user_id,creator_worker_id,creator_name,creator_position,w_what,w_who,w_where,w_when,w_why,before_file,after_file,status,close_notes,closed_by_worker_id,closed_by_name,closed_at) VALUES
(101,'HO-2026-0101',101,101,'kontraktor',NULL,102,'Sari Dewanti','Safety Officer','Kabel las menjuntai melintasi jalur jalan kaki','Tim pengelasan PT Samudra Karya Teknik','Dok 2 - akses tangga utama',NOW() - INTERVAL 1 DAY,'Berisiko tersandung dan kabel terkelupas tertimpa material','d3a10000000000000000000000000001.jpg',NULL,'Open',NULL,NULL,NULL,NULL),
(102,'HO-2026-0102',102,101,'kontraktor',NULL,106,'Eko Prasetyo','Safety Inspector','Papan lantai staging tidak terkunci pada sisi ujung','Tim scaffolding CV Mitra Pelita','Dok 2 - staging sisi kanan',NOW() - INTERVAL 4 DAY,'Papan dapat bergeser saat diinjak, risiko jatuh dari ketinggian','d3a10000000000000000000000000001.jpg','d3a10000000000000000000000000002.jpg','Close','Papan dikunci dengan klem dan diperiksa ulang; tag hijau scaffolding dipasang.',106,'Eko Prasetyo',NOW() - INTERVAL 3 DAY);

-- ---------- 7. TAMU ----------
INSERT INTO `visits` (id,code,visitor_name,company,id_last4,phone,purpose,host_id,host_name,area_risk,visit_date,valid_until,vehicle_no,source,status,induction_status,induction_score,induction_method,induction_at,lang,token,on_site) VALUES
(101,'VST-DEMO-001','Auditor Eksternal (demo)','Lembaga Sertifikasi Independen','4321','0812-2000-0001','Audit / Inspeksi',5,'Hendra Gunawan','Area Operasional / Produksi',CURDATE(),CURDATE() + INTERVAL 2 DAY,'BP 1234 XY','Pra-registrasi','Siap Masuk','Lulus',90,'Tatap Muka',NOW(),'id','3df5f5287b7878962d3d4dc722fc6665',0),
(102,'VST-DEMO-002','Budi Wicaksono','PT Pemasok Alat Safety','8765','0812-2000-0002','Pengiriman / Pengambilan Barang',6,'Siti Aminah','Area Umum (Kantor)',CURDATE() + INTERVAL 1 DAY,CURDATE() + INTERVAL 1 DAY,NULL,'Pra-registrasi','Menunggu Induksi','Belum',NULL,NULL,NULL,'id','4af16f1d6fde0729ba24d0671974933e',0);

-- ---------- 8. DOKUMEN TERKENDALI, PERIZINAN, PJK3 (bahan tinjauan auditor / surveyor eksternal) ----------
INSERT INTO `documents` (id,doc_no,title,doc_type,standard,department_id,owner_id,review_cycle,rev_no,effective_date,review_date,approved_by,approved_date,status,notes) VALUES
(101,'DEMO/SOP/HSE-001','SOP Izin Kerja (Permit to Work)','SOP','ISO 45001',4,2,12,1,CURDATE() - INTERVAL 90 DAY,CURDATE() + INTERVAL 275 DAY,'Ir. Bambang Hartono',CURDATE() - INTERVAL 90 DAY,'Berlaku','Demo'),
(102,'DEMO/SOP/HSE-002','SOP Pengelolaan Kontraktor (CSMS)','SOP','Terintegrasi',4,2,12,1,CURDATE() - INTERVAL 60 DAY,CURDATE() + INTERVAL 305 DAY,'Ir. Bambang Hartono',CURDATE() - INTERVAL 60 DAY,'Berlaku','Demo'),
(103,'DEMO/KEB/HSE-001','Kebijakan K3 & Lingkungan','Kebijakan','Terintegrasi',4,101,12,2,CURDATE() - INTERVAL 30 DAY,CURDATE() + INTERVAL 335 DAY,'Ir. Bambang Hartono',CURDATE() - INTERVAL 30 DAY,'Berlaku','Demo');
INSERT INTO `document_revisions` (id,document_id,rev_no,rev_date,change_summary,location,status,prepared_by_id,prepared_by,submitted_at,submitted_by_id,submitted_by,decided_at,decided_by_id,decided_by,decision_note,effective_date,review_date) VALUES
(101,101,1,CURDATE() - INTERVAL 95 DAY,'Penerbitan awal','Server dokumen / HSE','Disetujui',2,'Rina Marlina',NOW() - INTERVAL 92 DAY,2,'Rina Marlina',NOW() - INTERVAL 90 DAY,101,'Ir. Bambang Hartono','Disetujui',CURDATE() - INTERVAL 90 DAY,CURDATE() + INTERVAL 275 DAY),
(102,102,1,CURDATE() - INTERVAL 65 DAY,'Penerbitan awal','Server dokumen / HSE','Disetujui',2,'Rina Marlina',NOW() - INTERVAL 62 DAY,2,'Rina Marlina',NOW() - INTERVAL 60 DAY,101,'Ir. Bambang Hartono','Disetujui',CURDATE() - INTERVAL 60 DAY,CURDATE() + INTERVAL 305 DAY),
(103,103,2,CURDATE() - INTERVAL 35 DAY,'Revisi: tambah komitmen perlindungan lingkungan','Server dokumen / HSE','Disetujui',101,'Ir. Bambang Hartono',NOW() - INTERVAL 33 DAY,101,'Ir. Bambang Hartono',NOW() - INTERVAL 30 DAY,101,'Ir. Bambang Hartono','Disetujui',CURDATE() - INTERVAL 30 DAY,CURDATE() + INTERVAL 335 DAY);
INSERT INTO `company_permits` (id,code,title,doc_type,doc_no,issuer,scope,issue_date,validity,expiry_date,remind_days,owner_id,department_id,renewal_status,record_status,validity_status,notes) VALUES
(101,'IZN-DEMO-001','NIB PT Padli Batam','NIB (Nomor Induk Berusaha)','8120011122233','OSS RBA','Seluruh kegiatan usaha',CURDATE() - INTERVAL 900 DAY,'Berlaku Selama Kegiatan Usaha',NULL,NULL,101,4,'Belum Diproses','Aktif','Berlaku','Demo'),
(102,'IZN-DEMO-002','Sertifikat ISO 45001:2018','ISO 45001 (Manajemen K3)','ISO45-DEMO-2024','Lembaga Sertifikasi Independen','Perbaikan & perawatan kapal',CURDATE() - INTERVAL 500 DAY,'Ada Masa Berlaku',CURDATE() + INTERVAL 595 DAY,90,101,4,'Belum Diproses','Aktif','Berlaku','Demo'),
(103,'IZN-DEMO-003','Sertifikat ISO 14001:2015','ISO 14001 (Manajemen Lingkungan)','ISO14-DEMO-2023','Lembaga Sertifikasi Independen','Perbaikan & perawatan kapal',CURDATE() - INTERVAL 1000 DAY,'Ada Masa Berlaku',CURDATE() + INTERVAL 60 DAY,90,101,4,'Sedang Diproses','Aktif','Segera Berakhir','Demo: sengaja mendekati jatuh tempo (sedang diperpanjang)'),
(104,'IZN-DEMO-004','Izin Penyimpanan Sementara Limbah B3','Izin / Persetujuan Limbah B3','SK-LB3-DEMO-2025','DLH Kota Batam','TPS Limbah B3 Galangan',CURDATE() - INTERVAL 300 DAY,'Ada Masa Berlaku',CURDATE() + INTERVAL 1500 DAY,120,2,4,'Belum Diproses','Aktif','Berlaku','Demo');
INSERT INTO `reg_equipment` (id,code,name,category,sub_type,manufacturer,model,serial_no,capacity,year_built,department_id,location,regulation,needs_operator,interval_months,status,last_test_date,test_result,skp_no,valid_until,next_due,test_status,operator_status,notes) VALUES
(101,'PJK-DEMO-001','Overhead Crane 10 Ton','Pesawat Angkat & Angkut','Overhead crane','Kobelco','OHC-10','SN-OHC-0101','10 ton','2019',3,'Workshop Tanjung Uncang','Permenaker 8/2020','Sesuai Kategori',12,'Beroperasi',CURDATE() - INTERVAL 200 DAY,'Layak Operasi','SKP-PA-2026-0101',CURDATE() + INTERVAL 165 DAY,CURDATE() + INTERVAL 165 DAY,'Berlaku','Tidak Ada Operator Valid','Demo'),
(102,'PJK-DEMO-002','Kompresor Udara 10 Bar','Bejana Tekan & Tangki Timbun','Kompresor + receiver tank','Atlas Copco','GA-37','SN-CMP-0102','37 kW / 10 bar','2020',3,'Galangan - rumah kompresor','Permenaker 37/2016','Sesuai Kategori',12,'Beroperasi',CURDATE() - INTERVAL 345 DAY,'Layak Operasi','SKP-BT-2025-0102',CURDATE() + INTERVAL 20 DAY,CURDATE() + INTERVAL 20 DAY,'Segera Jatuh Tempo','Tidak Wajib','Demo: sengaja mendekati jatuh tempo uji berkala'),
(103,'PJK-DEMO-003','Genset 500 kVA','Genset / Pesawat Tenaga & Produksi','Diesel generator','Cummins','C500D5','SN-GEN-0103','500 kVA','2018',3,'Galangan - power house','Permenaker 38/2016','Sesuai Kategori',12,'Beroperasi',NULL,NULL,NULL,NULL,NULL,'Belum Pernah Diuji','Tidak Ada Operator Valid','Demo: belum pernah diuji - temuan untuk ditindaklanjuti');
INSERT INTO `reg_inspections` (id,equipment_id,test_kind,test_date,pjk3_name,pjk3_license_no,inspector,report_no,cert_no,result,valid_until,findings,followup,status,uploaded_by_id,uploaded_by) VALUES
(101,101,'Berkala',CURDATE() - INTERVAL 200 DAY,'PT Sucofindo (Persero)','SK-PJK3-DEMO-01','Ir. Darmawan','LAP-2026-0101','SKP-PA-2026-0101','Layak Operasi',CURDATE() + INTERVAL 165 DAY,'Tidak ada temuan mayor','-','Berlaku',2,'Rina Marlina'),
(102,102,'Berkala',CURDATE() - INTERVAL 345 DAY,'PT Surveyor Indonesia','SK-PJK3-DEMO-02','Ir. Santoso','LAP-2025-0102','SKP-BT-2025-0102','Layak Operasi',CURDATE() + INTERVAL 20 DAY,'Safety valve perlu kalibrasi ulang','Kalibrasi safety valve sebelum uji berikutnya','Segera Jatuh Tempo',2,'Rina Marlina');

-- ---------- 9. STATUS TURUNAN (aplikasi menghitung ulang otomatis tiap hari; ditulis di sini agar portal & papan langsung benar) ----------
UPDATE `contractors` c JOIN `contractor_evaluations` e ON e.contractor_id = c.id
  SET c.last_prequal_date = e.eval_date, c.last_score = e.total_score, c.last_grade = e.grade, c.last_result = e.result, c.prequal_expiry = e.valid_until
  WHERE c.id BETWEEN 101 AND 103;
UPDATE `contractors` SET docs_status='Lengkap', access_status='Diizinkan' WHERE id=101;
UPDATE `contractors` SET docs_status='Segera Berakhir', access_status='Bersyarat' WHERE id=102;
UPDATE `contractors` SET docs_status='Ada yang Kedaluwarsa', access_status='Ditangguhkan' WHERE id=103;
UPDATE `contractor_workers` SET induction_status='Berlaku', cert_status='Lengkap', pass_status='Boleh Masuk' WHERE id IN (101,102,103);
UPDATE `contractor_workers` SET induction_status='Segera Berakhir', cert_status='Segera Berakhir', pass_status='Boleh Masuk' WHERE id=104;
UPDATE `contractor_workers` SET induction_status='Berlaku', cert_status='Lengkap', pass_status='Bersyarat' WHERE id IN (105,106,107);
UPDATE `contractor_workers` SET induction_status='Kedaluwarsa', cert_status='Belum Ada Sertifikat', pass_status='Tidak Boleh Masuk' WHERE id IN (108,109);

SET FOREIGN_KEY_CHECKS=1;
