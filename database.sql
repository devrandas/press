-- QHSES ERP (Padli Batam) - satu database, semua modul
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;
CREATE DATABASE IF NOT EXISTS qhses_erp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE qhses_erp;

DROP TABLE IF EXISTS `departments`;
CREATE TABLE `departments` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `location` VARCHAR(190) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `employees`;
CREATE TABLE `employees` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `nik` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `position` VARCHAR(190) NULL,
  `phone` VARCHAR(190) NULL,
  `join_date` DATE NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Aktif',
  `photo_file` CHAR(36) NULL,
  `verify_token` CHAR(32) NULL,
  `ptw_submit` TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_employees_verify_token` (`verify_token`),
  CONSTRAINT fk_employees_department_id FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(190) NULL,
  `email` VARCHAR(190) NULL,
  `password` VARCHAR(255) NULL,
  `role` VARCHAR(60) NULL,
  `is_active` VARCHAR(60) NULL DEFAULT 'Aktif',
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `password_changed_at` DATETIME NULL,
  `last_login_at` DATETIME NULL,
  `last_login_ip` VARCHAR(45) NULL,
  `totp_secret` VARCHAR(255) NULL,
  `totp_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `totp_last_step` BIGINT NULL,
  `recovery_codes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `login_attempts`;
CREATE TABLE `login_attempts` (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, scope VARCHAR(10) NOT NULL, ident VARCHAR(190) NOT NULL, ip VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL, locked_until DATETIME NULL,
  KEY k_ident (scope, ident, created_at), KEY k_lock (scope, ident, locked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE `password_resets` (
  id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, token_hash CHAR(64) NOT NULL, expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL, created_ip VARCHAR(45) NULL, UNIQUE KEY uq_token (token_hash), KEY k_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `hira`;
CREATE TABLE `hira` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `activity` VARCHAR(190) NULL,
  `hazard` VARCHAR(190) NULL,
  `consequence` TEXT NULL,
  `likelihood` VARCHAR(60) NULL DEFAULT '3',
  `severity` VARCHAR(60) NULL DEFAULT '3',
  `risk_score` INT NULL,
  `risk_level` VARCHAR(60) NULL,
  `controls` TEXT NULL,
  `groups_json` MEDIUMTEXT NULL,
  `residual_likelihood` VARCHAR(60) NULL,
  `residual_severity` VARCHAR(60) NULL,
  `residual_score` INT NULL,
  `residual_level` VARCHAR(60) NULL,
  `pic_id` INT NULL,
  `review_date` DATE NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_hira_department_id FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL,
  CONSTRAINT fk_hira_pic_id FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `jsa`;
CREATE TABLE `jsa` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `job_title` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `steps` TEXT NULL,
  `hazards` TEXT NULL,
  `controls` TEXT NULL,
  `groups_json` MEDIUMTEXT NULL,
  `prepared_by` INT NULL,
  `jsa_date` DATE NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Draft',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_jsa_department_id FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL,
  CONSTRAINT fk_jsa_prepared_by FOREIGN KEY (`prepared_by`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `ptw_gas_tests`;
DROP TABLE IF EXISTS `permits`;
CREATE TABLE `permits` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `work_type` VARCHAR(60) NULL,
  `location` VARCHAR(190) NULL,
  `requester_id` INT NULL,
  `approver_id` INT NULL,
  `start_date` DATE NULL,
  `end_date` DATE NULL,
  `work_desc` TEXT NULL,
  `precautions` TEXT NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Diajukan',
  `verify_token` CHAR(32) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_permits_verify_token (`verify_token`),
  CONSTRAINT fk_permits_requester_id FOREIGN KEY (`requester_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_permits_approver_id FOREIGN KEY (`approver_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `incident_ext_reports`;
DROP TABLE IF EXISTS `incidents`;
CREATE TABLE `incidents` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `incident_date` DATE NULL,
  `location` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `category` VARCHAR(60) NULL,
  `severity` VARCHAR(60) NULL,
  `person_id` INT NULL,
  `lost_days` INT NULL DEFAULT 0,
  `description` TEXT NULL,
  `immediate_action` TEXT NULL,
  `reporter_id` INT NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Dilaporkan',
  `latitude` DECIMAL(10,7) NULL,
  `longitude` DECIMAL(10,7) NULL,
  `geo_accuracy` INT NULL,
  `geo_source` VARCHAR(10) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_incidents_department_id FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL,
  CONSTRAINT fk_incidents_person_id FOREIGN KEY (`person_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_incidents_reporter_id FOREIGN KEY (`reporter_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `investigations`;
CREATE TABLE `investigations` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `incident_id` INT NULL,
  `method` VARCHAR(60) NULL,
  `lead_id` INT NULL,
  `inv_date` DATE NULL,
  `root_cause` TEXT NULL,
  `findings` TEXT NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Berjalan',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_investigations_incident_id FOREIGN KEY (`incident_id`) REFERENCES `incidents`(id) ON DELETE SET NULL,
  CONSTRAINT fk_investigations_lead_id FOREIGN KEY (`lead_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `capa`;
CREATE TABLE `capa` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `source` VARCHAR(60) NULL,
  `incident_id` INT NULL,
  `action` TEXT NULL,
  `pic_id` INT NULL,
  `due_date` DATE NULL,
  `completed_date` DATE NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_capa_incident_id FOREIGN KEY (`incident_id`) REFERENCES `incidents`(id) ON DELETE SET NULL,
  CONSTRAINT fk_capa_pic_id FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `capa_photos`;
CREATE TABLE `capa_photos` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `capa_id` INT NOT NULL,
  `kind` VARCHAR(20) NOT NULL DEFAULT 'Sebelum',
  `filename` CHAR(36) NOT NULL,
  `orig_name` VARCHAR(190) NULL,
  `caption` VARCHAR(255) NULL,
  `uploaded_by` VARCHAR(190) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_capa_photos_filename` (`filename`),
  KEY `idx_capa_photos_capa` (`capa_id`),
  CONSTRAINT fk_capa_photos_capa_id FOREIGN KEY (`capa_id`) REFERENCES `capa`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `record_photos`;
CREATE TABLE `record_photos` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `entity` VARCHAR(20) NOT NULL,
  `record_id` INT NOT NULL,
  `kind` VARCHAR(40) NOT NULL,
  `filename` CHAR(36) NOT NULL,
  `orig_name` VARCHAR(190) NULL,
  `caption` VARCHAR(255) NULL,
  `uploaded_by` VARCHAR(190) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_record_photos_filename` (`filename`),
  KEY `idx_record_photos_rec` (`entity`, `record_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `approval_signatures`;
CREATE TABLE `approval_signatures` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity VARCHAR(20) NOT NULL,            -- permit | capa | incident
  record_id INT NOT NULL,
  cycle INT NOT NULL,                     -- naik 1 tiap pengajuan ulang
  step TINYINT NOT NULL,                  -- 1 Pengaju, 2 Supervisor, 3 HSE, 4 Penyetuju; 0 = penarikan
  action VARCHAR(10) NOT NULL,            -- sign | reject | withdraw
  user_id INT NULL,
  user_name VARCHAR(150) NOT NULL,
  user_role VARCHAR(30) NULL,
  signed_at DATETIME NOT NULL,
  note VARCHAR(500) NULL,
  doc_code VARCHAR(120) NULL,
  content_hash CHAR(64) NOT NULL,         -- sidik isi dokumen saat ditandatangani
  prev_hash CHAR(64) NULL,                -- sidik baris sebelumnya (rantai)
  row_hash CHAR(64) NOT NULL,
  verify_code CHAR(14) NOT NULL,          -- XXXX-XXXX-XXXX, HMAC dengan APP_KEY
  ip VARCHAR(45) NULL,
  UNIQUE KEY uq_appr_code (verify_code),
  UNIQUE KEY uq_appr_step (entity, record_id, cycle, step),
  KEY k_appr_doc (entity, record_id, id),
  KEY k_appr_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `mcu`;
CREATE TABLE `mcu` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `employee_id` INT NULL,
  `exam_date` DATE NULL,
  `exam_type` VARCHAR(60) NULL,
  `result` VARCHAR(60) NULL,
  `notes` TEXT NULL,
  `next_date` DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_mcu_employee_id FOREIGN KEY (`employee_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `occ_illness`;
CREATE TABLE `occ_illness` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `employee_id` INT NULL,
  `diagnosis` VARCHAR(190) NULL,
  `onset_date` DATE NULL,
  `work_related` VARCHAR(60) NULL,
  `lost_days` INT NULL DEFAULT 0,
  `notes` TEXT NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Berobat',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_occ_illness_employee_id FOREIGN KEY (`employee_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `exposure`;
CREATE TABLE `exposure` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `measure_date` DATE NULL,
  `location` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `parameter` VARCHAR(60) NULL,
  `value` DECIMAL(14,2) NULL,
  `unit` VARCHAR(190) NULL,
  `nab` DECIMAL(14,2) NULL,
  `result` VARCHAR(60) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_exposure_department_id FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `env_aspects`;
CREATE TABLE `env_aspects` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `activity` VARCHAR(190) NULL,
  `aspect` VARCHAR(190) NULL,
  `impact` VARCHAR(190) NULL,
  `significance` VARCHAR(60) NULL,
  `control` TEXT NULL,
  `pic_id` INT NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_env_aspects_pic_id FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `env_monitoring`;
CREATE TABLE `env_monitoring` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `sample_date` DATE NULL,
  `location` VARCHAR(190) NULL,
  `parameter` VARCHAR(60) NULL,
  `value` DECIMAL(14,2) NULL,
  `unit` VARCHAR(190) NULL,
  `limit_value` DECIMAL(14,2) NULL,
  `result` VARCHAR(60) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `waste`;
CREATE TABLE `waste` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `waste_date` DATE NULL,
  `category` VARCHAR(60) NULL,
  `name` VARCHAR(190) NULL,
  `quantity` DECIMAL(14,2) NULL,
  `unit` VARCHAR(60) NULL DEFAULT 'kg',
  `department_id` INT NULL,
  `handler` VARCHAR(190) NULL,
  `manifest_no` VARCHAR(190) NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Disimpan di TPS',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_waste_department_id FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `emergency_plans`;
CREATE TABLE `emergency_plans` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `scenario` VARCHAR(60) NULL,
  `location` VARCHAR(190) NULL,
  `assembly_point` VARCHAR(190) NULL,
  `procedure` TEXT NULL,
  `coordinator_id` INT NULL,
  `review_date` DATE NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Aktif',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_emergency_plans_coordinator_id FOREIGN KEY (`coordinator_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `drills`;
CREATE TABLE `drills` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `drill_date` DATE NULL,
  `plan_id` INT NULL,
  `drill_type` VARCHAR(60) NULL,
  `participants` INT NULL,
  `response_time` DECIMAL(14,2) NULL,
  `result` VARCHAR(60) NULL,
  `evaluation` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_drills_plan_id FOREIGN KEY (`plan_id`) REFERENCES `emergency_plans`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `emergency_contacts`;
CREATE TABLE `emergency_contacts` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(190) NULL,
  `role` VARCHAR(190) NULL,
  `phone` VARCHAR(190) NULL,
  `type` VARCHAR(60) NULL,
  `priority` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `inspections`;
CREATE TABLE `inspections` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `inspect_date` DATE NULL,
  `type` VARCHAR(60) NULL,
  `location` VARCHAR(190) NULL,
  `inspector_id` INT NULL,
  `score` INT NULL,
  `findings` TEXT NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Selesai',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_inspections_inspector_id FOREIGN KEY (`inspector_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `audits`;
CREATE TABLE `audits` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `title` VARCHAR(190) NULL,
  `standard` VARCHAR(60) NULL,
  `audit_type` VARCHAR(60) NULL,
  `audit_date` DATE NULL,
  `auditor` VARCHAR(190) NULL,
  `scope` TEXT NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Terjadwal',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `findings`;
CREATE TABLE `findings` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `audit_id` INT NULL,
  `clause` VARCHAR(190) NULL,
  `grade` VARCHAR(60) NULL,
  `description` TEXT NULL,
  `pic_id` INT NULL,
  `due_date` DATE NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_findings_audit_id FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE SET NULL,
  CONSTRAINT fk_findings_pic_id FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `regulations`;
CREATE TABLE `regulations` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(190) NULL,
  `number` VARCHAR(190) NULL,
  `issuer` VARCHAR(190) NULL,
  `category` VARCHAR(60) NULL,
  `effective_date` DATE NULL,
  `compliance` VARCHAR(60) NULL,
  `review_date` DATE NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `ppe_items`;
CREATE TABLE `ppe_items` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `category` VARCHAR(60) NULL,
  `stock` INT NULL DEFAULT 0,
  `min_stock` INT NULL DEFAULT 0,
  `unit` VARCHAR(190) NULL,
  `status` VARCHAR(60) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `ppe_issuance`;
CREATE TABLE `ppe_issuance` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `issue_date` DATE NULL,
  `employee_id` INT NULL,
  `item_id` INT NULL,
  `qty` INT NULL DEFAULT 1,
  `replace_date` DATE NULL,
  `notes` VARCHAR(190) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_ppe_issuance_employee_id FOREIGN KEY (`employee_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ppe_issuance_item_id FOREIGN KEY (`item_id`) REFERENCES `ppe_items`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `equipment`;
CREATE TABLE `equipment` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `type` VARCHAR(60) NULL,
  `location` VARCHAR(190) NULL,
  `last_inspection` DATE NULL,
  `next_inspection` DATE NULL,
  `condition` VARCHAR(60) NULL DEFAULT 'Baik',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `trainings`;
CREATE TABLE `trainings` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `title` VARCHAR(190) NULL,
  `category` VARCHAR(60) NULL,
  `provider` VARCHAR(190) NULL,
  `duration` INT NULL,
  `validity_months` INT NULL,
  `cert_bg_color` VARCHAR(7) NULL,
  `cert_bg_image` CHAR(36) NULL,
  `cert_text` VARCHAR(10) NULL DEFAULT 'Otomatis',
  `cert_logo_image` CHAR(36) NULL,
  `cert_logo_pos` VARCHAR(12) NULL DEFAULT 'Tengah',
  `cert_logo_size` VARCHAR(10) NULL DEFAULT 'Sedang',
  `status` VARCHAR(60) NULL DEFAULT 'Aktif',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `training_records`;
CREATE TABLE `training_records` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `employee_id` INT NULL,
  `training_id` INT NULL,
  `training_date` DATE NULL,
  `expiry_date` DATE NULL,
  `score` INT NULL,
  `certificate_no` VARCHAR(190) NULL,
  `result` VARCHAR(60) NULL DEFAULT 'Lulus',
  `verify_token` CHAR(32) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_training_records_token` (`verify_token`),
  CONSTRAINT fk_training_records_employee_id FOREIGN KEY (`employee_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_training_records_training_id FOREIGN KEY (`training_id`) REFERENCES `trainings`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `manhours`;
CREATE TABLE `manhours` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `period` CHAR(7) NULL,
  `workers` INT NULL,
  `man_hours` INT NULL,
  `notes` VARCHAR(190) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS=1;

INSERT INTO `departments` (`code`,`name`,`location`) VALUES
('OPS','Operasional','Gedung A'),
('WH','Gudang & Logistik','Gudang 1'),
('MNT','Maintenance','Workshop'),
('HSE','HSE & Kualitas','Kantor Pusat'),
('FIN','Keuangan & HR','Kantor Pusat');

INSERT INTO `employees` (`nik`,`name`,`department_id`,`position`,`phone`,`join_date`,`status`) VALUES
('1001','Budi Santoso',1,'Teknisi Lapangan','0812-0000-1001','2022-01-15','Aktif'),
('1002','Rina Marlina',4,'HSE Officer','0812-0000-1002','2022-02-15','Aktif'),
('1003','Agus Pratama',3,'Mekanik','0812-0000-1003','2022-03-15','Aktif'),
('1004','Dewi Lestari',5,'HR Officer','0812-0000-1004','2022-04-15','Aktif'),
('1005','Hendra Gunawan',1,'Supervisor Operasional','0812-0000-1005','2022-05-15','Aktif'),
('1006','Siti Aminah',2,'Staf Gudang','0812-0000-1006','2022-06-15','Aktif'),
('1007','Yusuf Hakim',3,'Teknisi Listrik','0812-0000-1007','2022-07-15','Aktif'),
('1008','Dian Kurnia',4,'Quality Controller','0812-0000-1008','2022-08-15','Aktif');
UPDATE `employees` SET `verify_token` = MD5(CONCAT(id, '-', RAND(), '-', UUID(), '-', NOW(6))) WHERE `verify_token` IS NULL;

-- Akun awal: HANYA admin. Password sementara wajib diganti pada login pertama (dan admin wajib mengaktifkan 2FA).
-- Hapus/ganti password sementara ini secepatnya; pengguna lain dibuat dari menu Pengguna & Akses.
INSERT INTO `users` (`name`,`email`,`password`,`role`,`is_active`,`must_change_password`) VALUES
('System Administrator','admin@padli.local','$2b$12$1FFgG0ZFa4IxRb/Go/8qg.rM9o8p3bHRB2CN4PPJ13Ej7ZVCtyfEC','admin','Aktif',1);

INSERT INTO `hira` (`code`,`department_id`,`activity`,`hazard`,`consequence`,`likelihood`,`severity`,`risk_score`,`risk_level`,`controls`,`pic_id`,`review_date`,`status`) VALUES
('HZ-2026-0001',1,'Penyemprotan pestisida','Paparan bahan kimia','Iritasi kulit, keracunan',4,4,16,'Tinggi','Substitusi bahan, APD kimia, ventilasi',2,'2026-10-15','Open'),
('HZ-2026-0002',3,'Pekerjaan di ketinggian','Jatuh dari ketinggian','Cedera berat / fatal',3,5,15,'Tinggi','Full body harness, PTW, pengawasan',3,'2026-11-15','Dikendalikan'),
('HZ-2026-0003',2,'Pengangkatan manual barang','Postur kerja & beban berlebih','Cedera punggung (MSDs)',4,3,12,'Tinggi','Alat bantu angkat, rotasi kerja',1,'2026-12-15','Dikendalikan'),
('HZ-2026-0004',3,'Pekerjaan listrik panel','Sengatan listrik','Luka bakar, henti jantung',2,5,10,'Tinggi','LOTO, APD dielektrik, kompetensi',3,'2026-10-15','Dikendalikan'),
('HZ-2026-0005',1,'Mengemudi kendaraan operasional','Kecelakaan lalu lintas','Cedera, kerusakan kendaraan',3,4,12,'Tinggi','Defensive driving, batas kecepatan',2,'2026-11-15','Open'),
('HZ-2026-0006',2,'Penyimpanan bahan B3','Kebakaran / tumpahan','Kebakaran, pencemaran',3,5,15,'Tinggi','Secondary containment, APAR, SDS',2,'2026-12-15','Open');

INSERT INTO `jsa` (`code`,`job_title`,`department_id`,`steps`,`hazards`,`controls`,`prepared_by`,`jsa_date`,`status`) VALUES
('JSA-2026-0001','Fumigasi gudang',2,'1. Persiapan area
2. Pemasangan penutup
3. Aplikasi
4. Ventilasi & clearance','Paparan gas, area tertutup','SCBA, gas detector, buddy system',2,'2026-08-10','Disetujui'),
('JSA-2026-0002','Penggantian lampu di ketinggian',3,'1. Pasang tangga
2. Matikan sumber
3. Ganti lampu','Jatuh, sengatan listrik','Harness, LOTO',3,'2026-09-05','Draft');

INSERT INTO `permits` (`code`,`work_type`,`location`,`requester_id`,`approver_id`,`start_date`,`end_date`,`work_desc`,`precautions`,`status`,`verify_token`) VALUES
('PTW-2026-0001','Kerja di Ketinggian','Gudang 1 - Atap',3,5,'2026-09-28','2026-09-28','Perbaikan atap bocor di area penyimpanan Gudang 1.','Harness, pengawas, area dibatasi','Selesai','e9b2d526f6b6adcb3583e24da1f9c9f4'),
('PTW-2026-0002','Listrik / LOTO','Panel utama',7,5,'2026-10-05','2026-10-05','Penggantian MCB panel utama dan pengecekan kabel feeder.','LOTO, APD dielektrik','Disetujui','559cbe7b457e71a0f656a30523c59b84'),
('PTW-2026-0003','Kerja Panas','Workshop',3,NULL,'2026-10-08','2026-10-08','Pengelasan rangka rak penyimpanan.','Fire watch, APAR siap','Diajukan','2d2c902a38e22a7dba8cf8325d282eff');

INSERT INTO `incidents` (`code`,`incident_date`,`location`,`department_id`,`category`,`severity`,`person_id`,`lost_days`,`description`,`immediate_action`,`reporter_id`,`status`) VALUES
('INC-2026-0001','2026-04-12','Gudang 1',2,'Near Miss','Rendah',6,0,'Palet hampir jatuh saat penumpukan barang.','Area dibatasi',2,'Dilaporkan'),
('INC-2026-0002','2026-05-20','Area Pelanggan - Marina',1,'First Aid','Rendah',1,0,'Teknisi terkena percikan cairan pestisida di tangan.','P3K, cuci air mengalir',2,'Ditutup'),
('INC-2026-0003','2026-06-03','Workshop',3,'Medical Treatment','Sedang',3,0,'Jari tergores gerinda, dijahit di klinik.','Dibawa ke klinik',2,'Ditutup'),
('INC-2026-0004','2026-07-15','Gudang 1',2,'Kerusakan Properti','Sedang',6,0,'Forklift menabrak rak penyimpanan.','Area diamankan',2,'Ditutup'),
('INC-2026-0005','2026-08-09','Area Pelanggan - Hotel Harmoni',1,'Lost Time Injury','Tinggi',1,3,'Teknisi terpeleset di lantai basah, cedera pergelangan kaki.','Evakuasi ke RS',2,'CAPA'),
('INC-2026-0006','2026-09-02','Gudang 1',2,'Dampak Lingkungan','Sedang',6,0,'Tumpahan 5 liter bahan kimia di area penyimpanan.','Spill kit digunakan',2,'Investigasi'),
('INC-2026-0007','2026-09-21','Workshop',3,'Near Miss','Rendah',7,0,'Kabel terkelupas ditemukan pada mesin bor.','Mesin dihentikan',2,'Dilaporkan'),
('INC-2026-0008','2026-10-01','Area Pelanggan - PT. Marina Indah',1,'Near Miss','Rendah',1,0,'Tangga tidak stabil saat digunakan teknisi.','Tangga diganti',2,'Dilaporkan');

INSERT INTO `investigations` (`code`,`incident_id`,`method`,`lead_id`,`inv_date`,`root_cause`,`findings`,`status`) VALUES
('INV-2026-0001',5,'5 Why',2,'2026-08-12','Tidak ada prosedur penandaan lantai basah dan alas kaki tidak sesuai.','Alas kaki tidak anti-slip; tidak ada rambu.','Selesai'),
('INV-2026-0002',6,'Fishbone',2,'2026-09-04','Wadah tidak sesuai standar dan penyimpanan tanpa secondary containment.','Dalam analisis.','Berjalan'),
('INV-2026-0003',3,'5 Why',5,'2026-06-05','Pelindung gerinda dilepas.','Pengawasan kurang.','Selesai');

INSERT INTO `capa` (`code`,`source`,`incident_id`,`action`,`pic_id`,`due_date`,`completed_date`,`status`) VALUES
('CA-2026-0001','Insiden',5,'Pengadaan sepatu anti-slip untuk seluruh teknisi lapangan.',2,'2026-09-15',NULL,'Terlambat'),
('CA-2026-0002','Insiden',5,'Menerapkan prosedur penandaan lantai basah dan briefing harian.',5,'2026-10-20',NULL,'Progress'),
('CA-2026-0003','Insiden',6,'Pengadaan secondary containment dan audit penyimpanan B3.',6,'2026-10-30',NULL,'Open'),
('CA-2026-0004','Insiden',3,'Pemasangan kembali pelindung gerinda & inspeksi rutin.',3,'2026-06-30','2026-06-25','Selesai'),
('CA-2026-0005','Audit',NULL,'Melengkapi register APAR dan jadwal inspeksi bulanan.',2,'2026-10-12',NULL,'Open'),
('CA-2026-0006','Inspeksi',NULL,'Perbaikan pencahayaan area gudang.',7,'2026-09-25',NULL,'Terlambat');

INSERT INTO `mcu` (`employee_id`,`exam_date`,`exam_type`,`result`,`notes`,`next_date`) VALUES
(1,'2025-11-10','Berkala','Fit','Sehat.','2026-11-10'),
(3,'2025-10-25','Berkala','Fit dengan Catatan','Pantau pendengaran.','2026-10-25'),
(5,'2026-02-14','Berkala','Fit','-','2027-02-14'),
(6,'2026-03-02','Awal','Fit','-','2027-03-02'),
(7,'2025-10-15','Berkala','Fit','-','2026-10-15');

INSERT INTO `occ_illness` (`employee_id`,`diagnosis`,`onset_date`,`work_related`,`lost_days`,`notes`,`status`) VALUES
(3,'Gangguan pendengaran ringan (NIHL)','2026-03-10','Dalam Evaluasi',0,'Paparan bising di workshop.','Pemantauan'),
(1,'Dermatitis kontak','2026-05-22','Ya',1,'Kontak bahan kimia pestisida.','Pulih');

INSERT INTO `exposure` (`measure_date`,`location`,`department_id`,`parameter`,`value`,`unit`,`nab`,`result`,`notes`) VALUES
('2026-09-10','Workshop',3,'Kebisingan',88.5,'dBA',85,'Melebihi NAB','Perlu ear plug'),
('2026-09-10','Gudang 1',2,'Pencahayaan',210,'lux',200,'Memenuhi',''),
('2026-09-11','Kantor',5,'Suhu (ISBB)',26.5,'°C',28,'Memenuhi',''),
('2026-09-11','Gudang B3',2,'Bahan Kimia',0.8,'ppm',1.0,'Memenuhi',''),
('2026-09-12','Workshop',3,'Debu',3.9,'mg/m3',3.0,'Melebihi NAB','Tambah LEV');

INSERT INTO `env_aspects` (`activity`,`aspect`,`impact`,`significance`,`control`,`pic_id`,`status`) VALUES
('Penyemprotan pestisida','Limbah kemasan B3','Pencemaran tanah','Tinggi','Penyimpanan TPS B3 berizin',6,'Dikendalikan'),
('Operasional kendaraan','Emisi gas buang','Pencemaran udara','Sedang','Uji emisi berkala',5,'Open'),
('Operasional kantor','Konsumsi listrik & air','Penipisan sumber daya','Rendah','Efisiensi energi',4,'Dikendalikan');

INSERT INTO `env_monitoring` (`sample_date`,`location`,`parameter`,`value`,`unit`,`limit_value`,`result`) VALUES
('2026-09-15','Outlet IPAL','pH',7.2,'-',9.0,'Memenuhi'),
('2026-09-15','Outlet IPAL','COD',82,'mg/L',100,'Memenuhi'),
('2026-09-15','Outlet IPAL','TSS',65,'mg/L',50,'Melebihi'),
('2026-09-16','Genset','Emisi NOx',420,'mg/Nm3',500,'Memenuhi'),
('2026-09-30','Seluruh site','Konsumsi Listrik',5200,'kWh',6000,'Memenuhi'),
('2026-09-30','Seluruh site','Konsumsi Air',140,'m3',150,'Memenuhi');

INSERT INTO `waste` (`waste_date`,`category`,`name`,`quantity`,`unit`,`department_id`,`handler`,`manifest_no`,`status`) VALUES
('2026-07-31','B3','Kemasan pestisida bekas',45,'kg',1,'PT Pengelola Limbah B3 Batam','MNF-0701','Diangkut'),
('2026-08-31','B3','Oli bekas',60,'liter',3,'PT Pengelola Limbah B3 Batam','MNF-0802','Diangkut'),
('2026-08-31','Non-B3','Kardus & kertas',120,'kg',2,'Pengepul daur ulang','','Dimanfaatkan'),
('2026-09-30','B3','Kemasan pestisida bekas',52,'kg',1,'','','Disimpan di TPS'),
('2026-09-30','Non-B3','Sampah domestik',210,'kg',5,'DLH Batam','','Diangkut'),
('2026-10-02','B3','Majun terkontaminasi',12,'kg',3,'','','Disimpan di TPS');

INSERT INTO `emergency_plans` (`code`,`scenario`,`location`,`assembly_point`,`procedure`,`coordinator_id`,`review_date`,`status`) VALUES
('ERP-2026-0001','Kebakaran','Seluruh site','Lapangan parkir depan','1. Bunyikan alarm
2. Evakuasi
3. Hubungi pemadam
4. Hitung personel di titik kumpul',2,'2027-01-15','Aktif'),
('ERP-2026-0002','Tumpahan B3','Gudang B3','Pos satpam','1. Isolasi area
2. Gunakan spill kit
3. Laporkan HSE',6,'2027-02-01','Aktif'),
('ERP-2026-0003','Gempa Bumi','Seluruh site','Lapangan parkir depan','Drop, cover, hold on. Evakuasi setelah guncangan.',5,'2026-12-01','Direvisi'),
('ERP-2026-0004','Kecelakaan Massal','Area Pelanggan','-','Hubungi ambulans, amankan lokasi, laporkan.',2,'2027-03-01','Aktif');

INSERT INTO `drills` (`drill_date`,`plan_id`,`drill_type`,`participants`,`response_time`,`result`,`evaluation`) VALUES
('2026-03-18',1,'Full Scale',45,6.5,'Baik','Evakuasi 6,5 menit, titik kumpul sesuai.'),
('2026-06-24',2,'Simulasi',18,9,'Cukup','Spill kit lambat diakses.'),
('2026-09-09',3,'Table Top',12,NULL,'Baik','Peran tim jelas.');

INSERT INTO `emergency_contacts` (`name`,`role`,`phone`,`type`,`priority`) VALUES
('Pemadam Kebakaran Batam','Instansi','113','Eksternal',1),
('Ambulans / Gawat Darurat','Instansi','118','Eksternal',2),
('Polisi','Instansi','110','Eksternal',3),
('Rina Marlina','Koordinator ERP','0812-0000-1002','Internal',1),
('Pos Satpam','Keamanan','0778-000-111','Internal',2),
('Klinik Perusahaan','Medis','0778-000-222','Internal',3);

INSERT INTO `inspections` (`code`,`inspect_date`,`type`,`location`,`inspector_id`,`score`,`findings`,`status`) VALUES
('INS-2026-0001','2026-08-05','Area Kerja','Gudang 1',2,82,'Jalur evakuasi tertutup palet.','Perlu Tindak Lanjut'),
('INS-2026-0002','2026-08-20','APAR / Hydrant','Seluruh site',2,94,'Semua APAR terisi.','Selesai'),
('INS-2026-0003','2026-09-02','Kendaraan','Parkir',5,88,'Satu ban aus.','Selesai'),
('INS-2026-0004','2026-09-18','Housekeeping','Workshop',2,76,'Ceceran oli di lantai.','Perlu Tindak Lanjut'),
('INS-2026-0005','2026-09-29','Instalasi Listrik','Panel utama',7,90,'Label panel kurang jelas.','Selesai');

INSERT INTO `audits` (`code`,`title`,`standard`,`audit_type`,`audit_date`,`auditor`,`scope`,`status`) VALUES
('AUD-2026-0001','Audit Internal SMK3','SMK3 (PP 50/2012)','Internal','2026-08-25','Tim Audit Internal','Seluruh departemen','Selesai'),
('AUD-2026-0002','Surveillance ISO 45001','ISO 45001','Eksternal','2026-11-10','Lembaga Sertifikasi','Sistem manajemen K3','Terjadwal'),
('AUD-2026-0003','Audit Lingkungan ISO 14001','ISO 14001','Internal','2026-10-20','Dian Kurnia','Pengelolaan limbah B3','Terjadwal');

INSERT INTO `findings` (`code`,`audit_id`,`clause`,`grade`,`description`,`pic_id`,`due_date`,`status`) VALUES
('NC-2026-0001',1,'8.1.2','Minor NC','Register APAR belum lengkap.',2,'2026-10-12','Open'),
('NC-2026-0002',1,'7.2','Major NC','Kompetensi kerja ketinggian belum terdokumentasi.',2,'2026-10-30','Progress'),
('NC-2026-0003',1,'9.1','Observasi','Monitoring kinerja K3 belum terjadwal.',5,'2026-11-15','Open'),
('NC-2026-0004',1,'5.4','OFI','Partisipasi pekerja dapat ditingkatkan.',4,'2026-12-01','Selesai');

INSERT INTO `regulations` (`title`,`number`,`issuer`,`category`,`effective_date`,`compliance`,`review_date`,`notes`) VALUES
('Undang-Undang Keselamatan Kerja','UU No. 1 Tahun 1970','Pemerintah RI','K3','1970-01-12','Patuh','2027-01-01',''),
('Sistem Manajemen K3 (SMK3)','PP No. 50 Tahun 2012','Pemerintah RI','K3','2012-06-12','Sebagian','2026-12-01','Gap pada klausul pelatihan'),
('Pengelolaan Limbah B3','PP No. 22 Tahun 2021','Pemerintah RI','Lingkungan','2021-02-02','Sebagian','2026-11-15','Manifest perlu dilengkapi'),
('Nilai Ambang Batas Faktor Fisika & Kimia','Permenaker No. 5 Tahun 2018','Kemnaker','K3','2018-04-01','Tidak Patuh','2026-10-30','Kebisingan workshop melebihi NAB'),
('Pencegahan & Penanggulangan Kebakaran','Permenaker No. 4 Tahun 1980','Kemnaker','Kebakaran','1980-04-14','Patuh','2027-02-01','');

INSERT INTO `ppe_items` (`code`,`name`,`category`,`stock`,`min_stock`,`unit`,`status`) VALUES
('PPE-001','Helm Safety','Kepala',40,15,'pcs','Aman'),
('PPE-002','Sepatu Safety Anti-slip','Kaki',6,10,'pasang','Stok Menipis'),
('PPE-003','Masker Respirator (Cartridge)','Pernapasan',18,20,'pcs','Stok Menipis'),
('PPE-004','Sarung Tangan Kimia','Tangan',55,20,'pasang','Aman'),
('PPE-005','Kacamata Safety','Mata & Wajah',32,10,'pcs','Aman'),
('PPE-006','Ear Plug','Pendengaran',120,50,'pasang','Aman'),
('PPE-007','Full Body Harness','Jatuh',8,4,'set','Aman');

INSERT INTO `ppe_issuance` (`issue_date`,`employee_id`,`item_id`,`qty`,`replace_date`,`notes`) VALUES
('2026-09-01',1,2,1,'2027-03-01','Pengganti sepatu rusak'),
('2026-09-01',3,6,2,'2026-12-01',''),
('2026-09-15',7,4,2,'2026-12-15',''),
('2026-10-01',1,3,1,'2026-11-01','');

INSERT INTO `equipment` (`code`,`name`,`type`,`location`,`last_inspection`,`next_inspection`,`condition`) VALUES
('APAR-001','APAR 6 kg ABC - Lobby','APAR','Lobby','2026-09-01','2026-10-01','Baik'),
('APAR-002','APAR 6 kg ABC - Gudang 1','APAR','Gudang 1','2026-09-01','2026-10-20','Baik'),
('APAR-003','APAR CO2 - Panel Listrik','APAR','Ruang panel','2026-08-01','2026-10-25','Perlu Perbaikan'),
('P3K-001','Kotak P3K - Kantor','Kotak P3K','Kantor','2026-09-10','2026-12-10','Baik'),
('EW-001','Eye Wash Station','Eye Wash','Gudang B3','2026-09-12','2026-10-12','Baik'),
('LIFT-001','Forklift 3 Ton','Alat Angkat','Gudang 1','2026-07-01','2027-01-01','Baik');

INSERT INTO `trainings` (`code`,`title`,`category`,`provider`,`duration`,`validity_months`,`status`) VALUES
('TRN-001','Induksi K3 Karyawan Baru','Induksi K3','Internal HSE',4,12,'Aktif'),
('TRN-002','Pertolongan Pertama (P3K)','P3K','PMI Batam',8,24,'Aktif'),
('TRN-003','Penanggulangan Kebakaran Dasar','Pemadam Api','Disnaker',8,36,'Aktif'),
('TRN-004','Kerja di Ketinggian','Kerja di Ketinggian','PJK3',16,36,'Aktif'),
('TRN-005','Penanganan Bahan Berbahaya (B3)','Penanganan B3','PJK3',8,24,'Aktif'),
('TRN-006','Defensive Driving','Defensive Driving','Internal HSE',6,24,'Aktif');

INSERT INTO `training_records` (`employee_id`,`training_id`,`training_date`,`expiry_date`,`score`,`certificate_no`,`result`) VALUES
(1,1,'2025-10-20','2026-10-20',88,'IND-001','Lulus'),
(1,5,'2025-11-05','2027-11-05',90,'B3-014','Lulus'),
(3,4,'2023-10-10','2026-10-10',85,'HGT-021','Lulus'),
(3,3,'2025-02-12','2028-02-12',92,'FF-009','Lulus'),
(5,2,'2025-06-15','2027-06-15',95,'P3K-033','Lulus'),
(6,1,'2026-03-03','2027-03-03',80,'IND-045','Lulus'),
(7,4,'2026-04-20','2029-04-20',78,'HGT-088','Lulus'),
(2,6,'2026-07-14','2028-07-14',70,'DD-102','Lulus');

INSERT INTO `manhours` (`period`,`workers`,`man_hours`,`notes`) VALUES
('2026-01',44,8800,''),
('2026-02',44,8800,''),
('2026-03',45,9000,''),
('2026-04',45,9000,''),
('2026-05',46,9200,''),
('2026-06',46,9200,''),
('2026-07',47,9400,''),
('2026-08',48,9600,''),
('2026-09',48,9600,'');

-- ===== Modul Inspeksi Aset Keselamatan =====
SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS `asset_inspection_photos`;
DROP TABLE IF EXISTS `asset_inspection_items`;
DROP TABLE IF EXISTS `asset_inspections`;
DROP TABLE IF EXISTS `checklist_items`;
DROP TABLE IF EXISTS `checklist_templates`;

CREATE TABLE IF NOT EXISTS `checklist_templates` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NOT NULL,
  `equipment_type` VARCHAR(60) NULL,
  `frequency_days` INT NOT NULL DEFAULT 30,
  `description` TEXT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'Aktif',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_cl_type` (`equipment_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `checklist_items` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `template_id` INT NOT NULL,
  `seq` INT NOT NULL DEFAULT 1,
  `question` VARCHAR(255) NOT NULL,
  `criteria` VARCHAR(255) NULL,
  `critical` TINYINT(1) NOT NULL DEFAULT 0,
  KEY `idx_ci_tpl` (`template_id`),
  CONSTRAINT fk_ci_template FOREIGN KEY (`template_id`) REFERENCES `checklist_templates`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `asset_inspections` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `equipment_id` INT NOT NULL,
  `template_id` INT NULL,
  `template_name` VARCHAR(190) NULL,
  `frequency_days` INT NULL,
  `inspect_date` DATE NOT NULL,
  `inspector_id` INT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'Draft',
  `result` VARCHAR(40) NULL,
  `score` INT NULL,
  `notes` TEXT NULL,
  `finished_at` DATETIME NULL,
  `created_by` VARCHAR(190) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_ai_eq` (`equipment_id`),
  KEY `idx_ai_date` (`inspect_date`),
  CONSTRAINT fk_ai_equipment FOREIGN KEY (`equipment_id`) REFERENCES `equipment`(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ai_template FOREIGN KEY (`template_id`) REFERENCES `checklist_templates`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ai_inspector FOREIGN KEY (`inspector_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `asset_inspection_items` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `inspection_id` INT NOT NULL,
  `seq` INT NOT NULL DEFAULT 1,
  `question` VARCHAR(255) NOT NULL,
  `criteria` VARCHAR(255) NULL,
  `critical` TINYINT(1) NOT NULL DEFAULT 0,
  `result` VARCHAR(20) NULL,
  `note` VARCHAR(500) NULL,
  `capa_id` INT NULL,
  KEY `idx_aii_insp` (`inspection_id`),
  KEY `idx_aii_capa` (`capa_id`),
  CONSTRAINT fk_aii_inspection FOREIGN KEY (`inspection_id`) REFERENCES `asset_inspections`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `asset_inspection_photos` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `inspection_id` INT NOT NULL,
  `item_id` INT NULL,
  `filename` CHAR(36) NOT NULL,
  `orig_name` VARCHAR(190) NULL,
  `caption` VARCHAR(255) NULL,
  `uploaded_by` VARCHAR(190) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_aip_filename` (`filename`),
  KEY `idx_aip_insp` (`inspection_id`),
  KEY `idx_aip_item` (`item_id`),
  CONSTRAINT fk_aip_inspection FOREIGN KEY (`inspection_id`) REFERENCES `asset_inspections`(id) ON DELETE CASCADE,
  CONSTRAINT fk_aip_item FOREIGN KEY (`item_id`) REFERENCES `asset_inspection_items`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- CAPA dari temuan inspeksi: tautan ke inspeksi, butir, dan aset
ALTER TABLE `capa`
  ADD COLUMN `inspection_id` INT NULL,
  ADD COLUMN `inspection_item_id` INT NULL,
  ADD COLUMN `equipment_id` INT NULL,
  ADD KEY `idx_capa_insp` (`inspection_id`),
  ADD KEY `idx_capa_eq` (`equipment_id`),
  ADD CONSTRAINT fk_capa_inspection FOREIGN KEY (`inspection_id`) REFERENCES `asset_inspections`(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_capa_equipment FOREIGN KEY (`equipment_id`) REFERENCES `equipment`(id) ON DELETE SET NULL;

-- Template checklist bawaan (lewati bagian ini bila sudah punya template sendiri)
INSERT INTO `checklist_templates` (`code`,`name`,`equipment_type`,`frequency_days`,`description`,`status`) VALUES
('CL-2026-0001','Inspeksi Bulanan APAR','APAR',30,'Pemeriksaan visual APAR sesuai Permenaker No. 4 Tahun 1980.','Aktif'),
('CL-2026-0002','Inspeksi Hydrant','Hydrant',90,'Pemeriksaan hydrant pilar / kotak hose.','Aktif'),
('CL-2026-0003','Inspeksi Kotak P3K','Kotak P3K',30,'Kelengkapan isi dan masa kedaluwarsa kotak P3K.','Aktif'),
('CL-2026-0004','Inspeksi Eye Wash / Safety Shower','Eye Wash',7,'Pengujian mingguan alat pembilas mata darurat.','Aktif'),
('CL-2026-0005','Inspeksi Detektor Asap','Detektor Asap',90,'Pengujian detektor dan alarm kebakaran.','Aktif'),
('CL-2026-0006','Inspeksi Alat Angkat','Alat Angkat',30,'Pemeriksaan harian/bulanan forklift dan alat angkat.','Aktif');

SET @t1 := (SELECT id FROM checklist_templates WHERE code='CL-2026-0001');
SET @t2 := (SELECT id FROM checklist_templates WHERE code='CL-2026-0002');
SET @t3 := (SELECT id FROM checklist_templates WHERE code='CL-2026-0003');
SET @t4 := (SELECT id FROM checklist_templates WHERE code='CL-2026-0004');
SET @t5 := (SELECT id FROM checklist_templates WHERE code='CL-2026-0005');
SET @t6 := (SELECT id FROM checklist_templates WHERE code='CL-2026-0006');

INSERT INTO `checklist_items` (`template_id`,`seq`,`question`,`criteria`,`critical`) VALUES
(@t1,1,'Tekanan jarum pada indikator','Jarum berada di zona hijau',1),
(@t1,2,'Segel pengaman / pin terpasang','Segel utuh, pin tidak bengkok',1),
(@t1,3,'Kondisi tabung','Tidak berkarat, penyok, atau bocor',1),
(@t1,4,'Selang dan nozzle','Tidak retak, tidak tersumbat',0),
(@t1,5,'Label dan tanggal kedaluwarsa isi','Terbaca dan belum kedaluwarsa',0),
(@t1,6,'Posisi dan akses APAR','Mudah dijangkau, tidak terhalang, tinggi pemasangan sesuai',0),
(@t1,7,'Tanda APAR terpasang','Rambu APAR terlihat jelas',0),
(@t2,1,'Kondisi kotak / pilar hydrant','Tidak berkarat, pintu mudah dibuka',0),
(@t2,2,'Selang kebakaran','Tidak bocor, tergulung rapi',1),
(@t2,3,'Nozzle dan kopling','Lengkap dan dapat dioperasikan',1),
(@t2,4,'Katup hydrant','Dapat dibuka-tutup dengan lancar',1),
(@t2,5,'Akses dan area sekitar','Bebas hambatan minimal 1 meter',0),
(@t3,1,'Kotak P3K tersedia dan mudah dijangkau','Lokasi sesuai denah, tidak terkunci',0),
(@t3,2,'Kelengkapan isi sesuai daftar','Seluruh item minimum tersedia',1),
(@t3,3,'Masa kedaluwarsa obat dan kasa steril','Tidak ada yang kedaluwarsa',1),
(@t3,4,'Kondisi kotak','Bersih, kering, tidak rusak',0),
(@t3,5,'Daftar isi dan nomor darurat tertempel','Terbaca dan terbaru',0),
(@t4,1,'Aliran air saat diuji','Air mengalir lancar, jernih, tidak berkarat',1),
(@t4,2,'Tutup nozzle terlepas saat aliran dibuka','Penutup terlepas otomatis',1),
(@t4,3,'Akses menuju unit','Jarak jangkau maksimal 10 detik, bebas hambatan',1),
(@t4,4,'Rambu dan penerangan','Rambu terlihat jelas',0),
(@t4,5,'Catatan pengujian mingguan','Tag inspeksi terisi',0),
(@t5,1,'Pengujian detektor (asap uji)','Detektor aktif dan alarm berbunyi',1),
(@t5,2,'Kondisi fisik detektor','Bersih, tidak tertutup debu / cat',0),
(@t5,3,'Indikator panel kontrol','Normal, tanpa lampu gangguan',1),
(@t5,4,'Sumber daya cadangan (baterai)','Berfungsi dan belum melewati masa pakai',0),
(@t6,1,'Rem dan kemudi','Berfungsi baik',1),
(@t6,2,'Garpu / pengait dan rantai','Tidak retak, tidak aus berlebihan',1),
(@t6,3,'Sistem hidrolik','Tidak ada kebocoran oli',1),
(@t6,4,'Klakson, lampu, dan alarm mundur','Berfungsi',0),
(@t6,5,'Sabuk pengaman dan roll-over protection','Terpasang dan berfungsi',1),
(@t6,6,'Sertifikat / stiker kelaikan','Masih berlaku',0);

SET FOREIGN_KEY_CHECKS=1;

-- Pengaturan aplikasi (menu Branding & Logo)
CREATE TABLE IF NOT EXISTS `app_settings` (
  `k` VARCHAR(40) NOT NULL PRIMARY KEY,
  `v` TEXT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Jejak audit + hapus lunak (lihat migrate_audit.sql) =====
CREATE TABLE IF NOT EXISTS `audit_log` (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL,
  user_id INT NULL,
  user_name VARCHAR(150) NOT NULL DEFAULT '',
  user_role VARCHAR(30) NULL,
  ip VARCHAR(45) NULL,
  action VARCHAR(30) NOT NULL,
  entity VARCHAR(60) NOT NULL,
  record_id INT NULL,
  record_code VARCHAR(120) NULL,
  summary VARCHAR(500) NULL,
  changes MEDIUMTEXT NULL,
  prev_hash CHAR(64) NULL,                -- rantai sidik: HMAC baris sebelumnya
  row_hash CHAR(64) NULL,                 -- HMAC-SHA256 (APP_KEY) isi baris + prev_hash
  KEY k_time (created_at),
  KEY k_user (user_id, created_at),
  KEY k_entity (entity, record_id),
  KEY k_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Kepala rantai (dikunci saat menulis agar rantai tidak bercabang) + pemicu penolak UPDATE/DELETE (butuh hak TRIGGER)
CREATE TABLE IF NOT EXISTS `audit_chain_head` (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  last_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  last_hash CHAR(64) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO `audit_chain_head` (id, last_id, last_hash) SELECT 1, COALESCE(MAX(id), 0), NULL FROM `audit_log`;
DROP TRIGGER IF EXISTS audit_log_no_update;
CREATE TRIGGER audit_log_no_update BEFORE UPDATE ON audit_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_log hanya-tambah';
DROP TRIGGER IF EXISTS audit_log_no_delete;
CREATE TRIGGER audit_log_no_delete BEFORE DELETE ON audit_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_log hanya-tambah';

ALTER TABLE `departments` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `employees` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `users` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
-- Pengguna wajib berasal dari data karyawan; PTW memuat JSA (syarat pengajuan foreman)
ALTER TABLE `users` ADD COLUMN `employee_id` INT NULL, ADD UNIQUE KEY `uq_users_employee` (`employee_id`), ADD CONSTRAINT `fk_users_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE SET NULL;
ALTER TABLE `permits` ADD COLUMN `jsa_id` INT NULL AFTER `location`, ADD KEY `k_permits_jsa` (`jsa_id`), ADD CONSTRAINT `fk_permits_jsa` FOREIGN KEY (`jsa_id`) REFERENCES `jsa`(`id`) ON DELETE SET NULL;
ALTER TABLE `hira` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `jsa` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `permits` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `incidents` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `investigations` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `capa` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `mcu` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `occ_illness` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `exposure` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `env_aspects` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `env_monitoring` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `waste` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `emergency_plans` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `drills` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `emergency_contacts` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `inspections` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `audits` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `findings` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `regulations` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `ppe_items` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `ppe_issuance` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `equipment` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `trainings` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `training_records` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `manhours` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `checklist_templates` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `asset_inspections` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `checklist_items` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `capa_photos` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `record_photos` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);
ALTER TABLE `asset_inspection_photos` ADD COLUMN `deleted_at` DATETIME NULL, ADD COLUMN `deleted_by` INT NULL, ADD KEY `k_deleted_at` (`deleted_at`);

-- Pengendalian Dokumen (SOP, Instruksi Kerja, Form): induk, revisi + persetujuan, tinjauan berkala
CREATE TABLE IF NOT EXISTS `documents` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            `doc_no` VARCHAR(80) NOT NULL,
            `title` VARCHAR(190) NOT NULL,
            `doc_type` VARCHAR(40) NULL,
            `standard` VARCHAR(40) NULL,
            `department_id` INT NULL,
            `owner_id` INT NULL,
            `review_cycle` INT NOT NULL DEFAULT 12,
            `rev_no` INT NULL,
            `effective_date` DATE NULL,
            `review_date` DATE NULL,
            `approved_by` VARCHAR(150) NULL,
            `approved_date` DATE NULL,
            `status` VARCHAR(30) NOT NULL DEFAULT 'Draft',
            `notes` TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `deleted_at` DATETIME NULL, `deleted_by` INT NULL,
            UNIQUE KEY `uq_documents_no` (`doc_no`),
            KEY `k_documents_review` (`review_date`),
            KEY `k_deleted_at` (`deleted_at`),
            CONSTRAINT fk_documents_dept FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL,
            CONSTRAINT fk_documents_owner FOREIGN KEY (`owner_id`) REFERENCES `employees`(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `document_revisions` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            `document_id` INT NOT NULL,
            `rev_no` INT NOT NULL,
            `rev_date` DATE NULL,
            `change_summary` TEXT NULL,
            `location` VARCHAR(255) NULL,
            `file_stored` VARCHAR(40) NULL,
            `file_orig` VARCHAR(190) NULL,
            `file_size` INT NULL,
            `file_sha256` CHAR(64) NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'Draft',
            `prepared_by_id` INT NULL,
            `prepared_by` VARCHAR(150) NULL,
            `submitted_at` DATETIME NULL,
            `submitted_by_id` INT NULL,
            `submitted_by` VARCHAR(150) NULL,
            `decided_at` DATETIME NULL,
            `decided_by_id` INT NULL,
            `decided_by` VARCHAR(150) NULL,
            `decision_note` VARCHAR(500) NULL,
            `effective_date` DATE NULL,
            `review_date` DATE NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `deleted_at` DATETIME NULL, `deleted_by` INT NULL,
            UNIQUE KEY `uq_docrev` (`document_id`, `rev_no`),
            KEY `k_docrev_status` (`status`),
            KEY `k_deleted_at` (`deleted_at`),
            CONSTRAINT fk_docrev_doc FOREIGN KEY (`document_id`) REFERENCES `documents`(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `document_reviews` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            `document_id` INT NOT NULL,
            `reviewed_at` DATE NOT NULL,
            `reviewer_id` INT NULL,
            `reviewer` VARCHAR(150) NOT NULL,
            `outcome` VARCHAR(40) NOT NULL DEFAULT 'Tetap berlaku',
            `note` VARCHAR(500) NULL,
            `prev_review_date` DATE NULL,
            `new_review_date` DATE NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY `k_docreview_doc` (`document_id`, `id`),
            CONSTRAINT fk_docreview_doc FOREIGN KEY (`document_id`) REFERENCES `documents`(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Modul Mutu (Quality): lihat migrate_mutu.sql =====
CREATE TABLE IF NOT EXISTS `suppliers` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `category` VARCHAR(60) NULL,
  `supplies` VARCHAR(255) NULL,
  `contact_name` VARCHAR(190) NULL,
  `phone` VARCHAR(60) NULL,
  `email` VARCHAR(190) NULL,
  `address` VARCHAR(255) NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Dalam Evaluasi',
  `last_eval_date` DATE NULL,
  `last_score` DECIMAL(5,1) NULL,
  `last_grade` VARCHAR(5) NULL,
  `last_result` VARCHAR(60) NULL,
  `next_eval_date` DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `supplier_evaluations` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `supplier_id` INT NULL,
  `eval_date` DATE NULL,
  `evaluator_id` INT NULL,
  `score_quality` DECIMAL(5,1) NULL,
  `score_delivery` DECIMAL(5,1) NULL,
  `score_price` DECIMAL(5,1) NULL,
  `score_service` DECIMAL(5,1) NULL,
  `score_hse` DECIMAL(5,1) NULL,
  `total_score` DECIMAL(5,1) NULL,
  `grade` VARCHAR(5) NULL,
  `result` VARCHAR(60) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_se_supplier` (`supplier_id`),
  CONSTRAINT fk_se_supplier FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(id) ON DELETE SET NULL,
  CONSTRAINT fk_se_evaluator FOREIGN KEY (`evaluator_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `measuring_instruments` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `category` VARCHAR(60) NULL,
  `brand_model` VARCHAR(190) NULL,
  `serial_no` VARCHAR(190) NULL,
  `range_spec` VARCHAR(190) NULL,
  `accuracy` VARCHAR(190) NULL,
  `location` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `interval_months` INT NULL DEFAULT 12,
  `usage_status` VARCHAR(60) NULL DEFAULT 'Aktif',
  `last_calibration` DATE NULL,
  `next_calibration` DATE NULL,
  `last_result` VARCHAR(60) NULL,
  `cal_status` VARCHAR(60) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_mi_next` (`next_calibration`),
  CONSTRAINT fk_mi_department FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ncr` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `ncr_date` DATE NULL,
  `source` VARCHAR(100) NULL,
  `item` VARCHAR(255) NULL,
  `reference_no` VARCHAR(190) NULL,
  `location` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `supplier_id` INT NULL,
  `severity` VARCHAR(30) NULL,
  `qty_checked` DECIMAL(12,2) NULL,
  `qty_defect` DECIMAL(12,2) NULL,
  `description` TEXT NULL,
  `detected_by_id` INT NULL,
  `disposition` VARCHAR(100) NULL,
  `containment` TEXT NULL,
  `cause_category` VARCHAR(60) NULL,
  `root_cause` TEXT NULL,
  `corrective_action` TEXT NULL,
  `capa_id` INT NULL,
  `pic_id` INT NULL,
  `due_date` DATE NULL,
  `verification` TEXT NULL,
  `closed_date` DATE NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_ncr_status` (`status`),
  CONSTRAINT fk_ncr_department FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ncr_supplier FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ncr_detected FOREIGN KEY (`detected_by_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ncr_capa FOREIGN KEY (`capa_id`) REFERENCES `capa`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ncr_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `calibration_records` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `instrument_id` INT NULL,
  `cal_date` DATE NULL,
  `due_date` DATE NULL,
  `performed_by` VARCHAR(40) NULL,
  `lab_name` VARCHAR(190) NULL,
  `certificate_no` VARCHAR(190) NULL,
  `result` VARCHAR(60) NULL,
  `deviation` TEXT NULL,
  `impact_assessment` TEXT NULL,
  `ncr_id` INT NULL,
  `pic_id` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_cr_instrument` (`instrument_id`, `cal_date`),
  CONSTRAINT fk_cr_instrument FOREIGN KEY (`instrument_id`) REFERENCES `measuring_instruments`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cr_ncr FOREIGN KEY (`ncr_id`) REFERENCES `ncr`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cr_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `complaints` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `received_date` DATE NULL,
  `channel` VARCHAR(60) NULL,
  `customer_name` VARCHAR(190) NULL,
  `customer_contact` VARCHAR(190) NULL,
  `subject` VARCHAR(255) NULL,
  `reference_no` VARCHAR(190) NULL,
  `category` VARCHAR(100) NULL,
  `severity` VARCHAR(30) NULL,
  `description` TEXT NULL,
  `handler_id` INT NULL,
  `response_due` DATE NULL,
  `first_response_date` DATE NULL,
  `resolution` TEXT NULL,
  `ncr_id` INT NULL,
  `capa_id` INT NULL,
  `satisfaction` VARCHAR(60) NULL,
  `closed_date` DATE NULL,
  `status` VARCHAR(60) NULL DEFAULT 'Diterima',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_cmp_status` (`status`),
  CONSTRAINT fk_cmp_handler FOREIGN KEY (`handler_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cmp_ncr FOREIGN KEY (`ncr_id`) REFERENCES `ncr`(id) ON DELETE SET NULL,
  CONSTRAINT fk_cmp_capa FOREIGN KEY (`capa_id`) REFERENCES `capa`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `suppliers` (`code`,`name`,`category`,`supplies`,`contact_name`,`phone`,`email`,`address`,`status`) VALUES
('SUP-2026-0001','PT Baja Nusantara','Material / Bahan Baku','Plat dan profil baja','Andi Wijaya','0778-100-200','sales@bajanusantara.example','Batu Ampar, Batam','Disetujui'),
('SUP-2026-0002','CV Mitra Pelumas','Material / Bahan Baku','Oli dan pelumas industri','Sari Dewi','0778-300-400','order@mitrapelumas.example','Kabil, Batam','Dalam Evaluasi'),
('SUP-2026-0003','PT Kalibrasi Presisi','Jasa / Subkontraktor','Jasa kalibrasi alat ukur','Rudi Hartono','0778-500-600','lab@kalibrasipresisi.example','Sekupang, Batam','Disetujui');

INSERT INTO `supplier_evaluations` (`code`,`supplier_id`,`eval_date`,`evaluator_id`,`score_quality`,`score_delivery`,`score_price`,`score_service`,`score_hse`,`total_score`,`grade`,`result`,`notes`) VALUES
('EVP-2026-0001',1,DATE_SUB(CURDATE(), INTERVAL 60 DAY),2,90,85,80,85,90,86.8,'A','Lulus','Mutu konsisten; satu keterlambatan kirim pada kuartal lalu.'),
('EVP-2026-0002',3,DATE_SUB(CURDATE(), INTERVAL 45 DAY),2,80,70,75,70,80,75.8,'B','Lulus','Sertifikat akreditasi laboratorium valid; waktu pengerjaan perlu dipercepat.');

INSERT INTO `measuring_instruments` (`code`,`name`,`category`,`brand_model`,`serial_no`,`range_spec`,`accuracy`,`location`,`department_id`,`interval_months`,`usage_status`) VALUES
('ALU-2026-0001','Jangka Sorong Digital 150 mm','Dimensi (jangka sorong, mikrometer)','Mitutoyo CD-15CP','SN-A1001','0-150 mm','±0,02 mm','Workshop',3,12,'Aktif'),
('ALU-2026-0002','Timbangan Digital 30 kg','Massa / Timbangan','Ohaus Ranger','SN-B2002','0-30 kg','±1 g','Gudang 1',2,6,'Aktif'),
('ALU-2026-0003','Pressure Gauge 0-10 bar','Tekanan','WIKA 232.50','SN-C3003','0-10 bar','±1,6 %','Workshop',3,12,'Aktif');

INSERT INTO `calibration_records` (`code`,`instrument_id`,`cal_date`,`due_date`,`performed_by`,`lab_name`,`certificate_no`,`result`,`deviation`,`pic_id`) VALUES
('KAL-2026-0001',1,DATE_SUB(CURDATE(), INTERVAL 200 DAY),DATE_ADD(DATE_SUB(CURDATE(), INTERVAL 200 DAY), INTERVAL 12 MONTH),'Laboratorium Eksternal','PT Kalibrasi Presisi','SK-KAL-0001','Lulus','Deviasi maksimum 0,01 mm.',3),
('KAL-2026-0002',2,DATE_SUB(CURDATE(), INTERVAL 170 DAY),DATE_ADD(DATE_SUB(CURDATE(), INTERVAL 170 DAY), INTERVAL 6 MONTH),'Laboratorium Eksternal','PT Kalibrasi Presisi','SK-KAL-0002','Lulus','Deviasi maksimum 0,5 g.',3),
('KAL-2026-0003',3,DATE_SUB(CURDATE(), INTERVAL 400 DAY),DATE_ADD(DATE_SUB(CURDATE(), INTERVAL 400 DAY), INTERVAL 12 MONTH),'Laboratorium Eksternal','PT Kalibrasi Presisi','SK-KAL-0003','Lulus','Deviasi maksimum 0,08 bar.',3);

INSERT INTO `ncr` (`code`,`ncr_date`,`source`,`item`,`reference_no`,`location`,`department_id`,`supplier_id`,`severity`,`qty_checked`,`qty_defect`,`description`,`detected_by_id`,`containment`,`disposition`,`cause_category`,`pic_id`,`due_date`,`status`) VALUES
('NCR-2026-0001',DATE_SUB(CURDATE(), INTERVAL 12 DAY),'Inspeksi Penerimaan (Incoming)','Plat baja 10 mm - batch B-2231','PO-0457','Gudang 1',2,1,'Major',120,18,'Ketebalan plat di bawah toleransi pada 18 dari 120 lembar.',2,'Barang ditahan di area karantina dan diberi tanda merah.','Tolak / Retur ke Pemasok','Material',5,DATE_ADD(CURDATE(), INTERVAL 10 DAY),'Investigasi'),
('NCR-2026-0002',DATE_SUB(CURDATE(), INTERVAL 3 DAY),'Proses Produksi / Pekerjaan','Pengelasan sambungan rangka A-12','WO-0912','Workshop',3,NULL,'Minor',10,2,'Dua sambungan las memiliki undercut melebihi batas visual.',3,NULL,NULL,NULL,3,DATE_ADD(CURDATE(), INTERVAL 7 DAY),'Open');

INSERT INTO `complaints` (`code`,`received_date`,`channel`,`customer_name`,`customer_contact`,`subject`,`reference_no`,`category`,`severity`,`description`,`handler_id`,`response_due`,`first_response_date`,`status`) VALUES
('KP-2026-0001',DATE_SUB(CURDATE(), INTERVAL 8 DAY),'Email','PT Sinar Marine','procurement@sinarmarine.example','Keterlambatan pengiriman suku cadang','DO-3321','Pengiriman / Keterlambatan','Sedang','Pengiriman terlambat 5 hari dari jadwal yang disepakati.',1,DATE_SUB(CURDATE(), INTERVAL 5 DAY),DATE_SUB(CURDATE(), INTERVAL 7 DAY),'Dalam Penanganan'),
('KP-2026-0002',DATE_SUB(CURDATE(), INTERVAL 2 DAY),'Telepon','CV Anugerah Teknik','0812-9999-0001','Dimensi hasil fabrikasi tidak sesuai gambar','INV-0788','Mutu Produk','Tinggi','Diameter flange hasil fabrikasi di luar toleransi pada gambar kerja.',5,DATE_ADD(CURDATE(), INTERVAL 1 DAY),NULL,'Diterima');


-- ===== Sasaran & Target HSE, Tinjauan Manajemen (target contoh: sesuaikan dengan kebijakan perusahaan) =====
CREATE TABLE IF NOT EXISTS `objectives` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `obj_year` INT NULL,
  `title` VARCHAR(255) NULL,
  `category` VARCHAR(60) NULL,
  `standard` VARCHAR(60) NULL,
  `metric` VARCHAR(120) NULL,
  `unit` VARCHAR(60) NULL,
  `direction` VARCHAR(40) NULL,
  `target` DECIMAL(12,2) NULL,
  `owner_id` INT NULL,
  `department_id` INT NULL,
  `program` TEXT NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Aktif',
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_obj_year` (`obj_year`),
  CONSTRAINT fk_obj_owner FOREIGN KEY (`owner_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_obj_department FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `objective_progress` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `objective_id` INT NULL,
  `period` CHAR(7) NULL,
  `actual` DECIMAL(12,2) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_op_objective` (`objective_id`, `period`),
  CONSTRAINT fk_op_objective FOREIGN KEY (`objective_id`) REFERENCES `objectives`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `management_reviews` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `title` VARCHAR(255) NULL,
  `review_year` INT NULL,
  `period_start` DATE NULL,
  `period_end` DATE NULL,
  `review_date` DATE NULL,
  `location` VARCHAR(190) NULL,
  `chair_id` INT NULL,
  `standards` VARCHAR(190) NULL,
  `attendees` TEXT NULL,
  `in_context` TEXT NULL,
  `in_consultation` TEXT NULL,
  `in_resources` TEXT NULL,
  `in_customer` TEXT NULL,
  `in_opportunities` TEXT NULL,
  `out_conclusion` TEXT NULL,
  `out_improvement` TEXT NULL,
  `out_changes` TEXT NULL,
  `out_resources` TEXT NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Direncanakan',
  `snapshot` MEDIUMTEXT NULL,
  `snapshot_at` DATETIME NULL,
  `finished_at` DATETIME NULL,
  `finished_by_id` INT NULL,
  `finished_by` VARCHAR(150) NULL,
  `approved_at` DATETIME NULL,
  `approved_by_id` INT NULL,
  `approved_by` VARCHAR(150) NULL,
  `approval_note` VARCHAR(500) NULL,
  `content_hash` CHAR(64) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_mr_year` (`review_year`),
  CONSTRAINT fk_mr_chair FOREIGN KEY (`chair_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `review_actions` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `review_id` INT NULL,
  `decision` TEXT NULL,
  `category` VARCHAR(60) NULL,
  `pic_id` INT NULL,
  `due_date` DATE NULL,
  `capa_id` INT NULL,
  `completed_date` DATE NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Open',
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_ra_review` (`review_id`),
  CONSTRAINT fk_ra_review FOREIGN KEY (`review_id`) REFERENCES `management_reviews`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ra_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_ra_capa FOREIGN KEY (`capa_id`) REFERENCES `capa`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `objectives` (`code`,`obj_year`,`title`,`category`,`standard`,`metric`,`unit`,`direction`,`target`,`owner_id`,`program`,`status`) VALUES
('SA-2026-0001',2026,'Tidak ada kecelakaan kerja hilang hari (LTI)','K3 - Lagging','ISO 45001','Jumlah Lost Time Injury (LTI)','kasus','Lebih rendah lebih baik',0,1,'Inspeksi harian area kerja, JSA wajib untuk pekerjaan berisiko, dan induksi ulang bagi pekerja baru.','Aktif'),
('SA-2026-0002',2026,'LTIFR di bawah batas internal','K3 - Lagging','ISO 45001','LTIFR (per 1 juta jam kerja)','per 1 jt jam','Lebih rendah lebih baik',1.0,1,NULL,'Aktif'),
('SA-2026-0003',2026,'Budaya pelaporan near miss','K3 - Leading','ISO 45001','Laporan Near Miss','laporan','Lebih tinggi lebih baik',60,2,'Sosialisasi Lapor Near Miss lewat HP di toolbox meeting mingguan.','Aktif'),
('SA-2026-0004',2026,'Penutupan CAPA tepat sasaran','Kepatuhan','Terintegrasi','Penutupan CAPA (% selesai dari yang jatuh tempo)','%','Lebih tinggi lebih baik',90,1,NULL,'Aktif'),
('SA-2026-0005',2026,'Simulasi tanggap darurat','K3 - Leading','ISO 45001','Simulasi tanggap darurat terlaksana','simulasi','Lebih tinggi lebih baik',2,3,NULL,'Aktif'),
('SA-2026-0006',2026,'Pengurangan konsumsi listrik kantor','Lingkungan','ISO 14001','Manual (isi capaian sendiri)','%','Lebih tinggi lebih baik',5,2,'Penggantian lampu LED dan audit energi semester I.','Aktif');
INSERT INTO `objective_progress` (`objective_id`,`period`,`actual`,`notes`) SELECT id,'2026-03',1.5,'Penghematan awal setelah penggantian lampu LED lantai 1.' FROM `objectives` WHERE `code`='SA-2026-0006';

-- PTW Ruang Terbatas: Standby Man + Gas Testing Result
ALTER TABLE `permits` ADD COLUMN `standby_man` VARCHAR(190) NULL AFTER `approver_id`;
CREATE TABLE IF NOT EXISTS `ptw_gas_tests` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  permit_id INT NOT NULL,
  tested_at DATETIME NOT NULL,
  tester_user_id INT NULL,
  tester_name VARCHAR(190) NULL,
  test_point VARCHAR(190) NULL,
  instrument VARCHAR(190) NULL,
  calibration_date DATE NULL,
  o2 DECIMAL(5,2) NULL,
  lel DECIMAL(5,2) NULL,
  h2s DECIMAL(7,2) NULL,
  co DECIMAL(7,2) NULL,
  result VARCHAR(20) NOT NULL DEFAULT 'Tidak Aman',
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY k_gas_permit (permit_id),
  CONSTRAINT fk_gas_permit FOREIGN KEY (permit_id) REFERENCES permits(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pelaporan kecelakaan kerja eksternal + data korban
ALTER TABLE `incidents` ADD COLUMN `incident_time` TIME NULL;
ALTER TABLE `incidents` ADD COLUMN `injury_type` VARCHAR(120) NULL;
ALTER TABLE `incidents` ADD COLUMN `body_part` VARCHAR(120) NULL;
ALTER TABLE `incidents` ADD COLUMN `immediate_cause` TEXT NULL;
ALTER TABLE `incidents` ADD COLUMN `basic_cause` TEXT NULL;
ALTER TABLE `incidents` ADD COLUMN `outcome` VARCHAR(30) NULL;
ALTER TABLE `incidents` ADD COLUMN `outcome_date` DATE NULL;

CREATE TABLE IF NOT EXISTS `incident_ext_reports` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Audit SMK3 PP 50/2012: checklist 166 kriteria & tingkat pencapaian (teks kriteria ada di includes/smk3_data.php). Tanpa data contoh. =====
CREATE TABLE IF NOT EXISTS `audit_smk3` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `level` VARCHAR(12) NOT NULL DEFAULT 'lanjutan',
  `status` VARCHAR(12) NOT NULL DEFAULT 'Draft',
  `finalized_at` DATETIME NULL,
  `finalized_by` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_smk3_audit` (`audit_id`),
  CONSTRAINT fk_audit_smk3_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `audit_smk3_items` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `criterion` VARCHAR(8) NOT NULL,
  `result` VARCHAR(14) NULL,
  `evidence` TEXT NULL,
  `finding_id` INT NULL,
  `assessed_by` INT NULL,
  `assessed_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_smk3_item` (`audit_id`, `criterion`),
  KEY `k_smk3_item_finding` (`finding_id`),
  CONSTRAINT fk_smk3_item_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE,
  CONSTRAINT fk_smk3_item_finding FOREIGN KEY (`finding_id`) REFERENCES `findings`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Audit Surveillance ISO 45001:2018: checklist per klausul (teks butir ada di includes/iso45001_data.php). Tanpa data contoh. =====
CREATE TABLE IF NOT EXISTS `audit_iso45001` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `kind` VARCHAR(16) NOT NULL DEFAULT 'surveillance1',
  `cert_body` VARCHAR(190) NULL,
  `cert_no` VARCHAR(120) NULL,
  `cert_scope` TEXT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'Draft',
  `finalized_at` DATETIME NULL,
  `finalized_by` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_iso45001_audit` (`audit_id`),
  CONSTRAINT fk_audit_iso45001_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `audit_iso45001_items` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `criterion` VARCHAR(16) NOT NULL,
  `result` VARCHAR(16) NULL,
  `evidence` TEXT NULL,
  `finding_id` INT NULL,
  `assessed_by` INT NULL,
  `assessed_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_iso45001_item` (`audit_id`, `criterion`),
  KEY `k_iso45001_item_finding` (`finding_id`),
  CONSTRAINT fk_iso45001_item_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE,
  CONSTRAINT fk_iso45001_item_finding FOREIGN KEY (`finding_id`) REFERENCES `findings`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Audit ISO 14001:2026: checklist per klausul (teks butir ada di includes/iso14001_data.php). Tanpa data contoh. =====
CREATE TABLE IF NOT EXISTS `audit_iso14001` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `kind` VARCHAR(16) NOT NULL DEFAULT 'internal',
  `cert_body` VARCHAR(190) NULL,
  `cert_no` VARCHAR(120) NULL,
  `cert_scope` TEXT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'Draft',
  `crit_ver` TINYINT NOT NULL DEFAULT 2,
  `finalized_at` DATETIME NULL,
  `finalized_by` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_iso14001_audit` (`audit_id`),
  CONSTRAINT fk_audit_iso14001_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `audit_iso14001_items` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `criterion` VARCHAR(16) NOT NULL,
  `result` VARCHAR(16) NULL,
  `evidence` TEXT NULL,
  `finding_id` INT NULL,
  `assessed_by` INT NULL,
  `assessed_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_iso14001_item` (`audit_id`, `criterion`),
  KEY `k_iso14001_item_finding` (`finding_id`),
  CONSTRAINT fk_iso14001_item_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE,
  CONSTRAINT fk_iso14001_item_finding FOREIGN KEY (`finding_id`) REFERENCES `findings`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Audit ISO 9001:2026: checklist per klausul (teks butir ada di includes/iso9001_data.php). Tanpa data contoh. =====
CREATE TABLE IF NOT EXISTS `audit_iso9001` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `kind` VARCHAR(16) NOT NULL DEFAULT 'internal',
  `cert_body` VARCHAR(190) NULL,
  `cert_no` VARCHAR(120) NULL,
  `cert_scope` TEXT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'Draft',
  `finalized_at` DATETIME NULL,
  `finalized_by` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_iso9001_audit` (`audit_id`),
  CONSTRAINT fk_audit_iso9001_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `audit_iso9001_items` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `criterion` VARCHAR(16) NOT NULL,
  `result` VARCHAR(16) NULL,
  `evidence` TEXT NULL,
  `finding_id` INT NULL,
  `assessed_by` INT NULL,
  `assessed_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_iso9001_item` (`audit_id`, `criterion`),
  KEY `k_iso9001_item_finding` (`finding_id`),
  CONSTRAINT fk_iso9001_item_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE,
  CONSTRAINT fk_iso9001_item_finding FOREIGN KEY (`finding_id`) REFERENCES `findings`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Audit ISO 55001:2024: checklist per klausul (teks butir ada di includes/iso55001_data.php). Tanpa data contoh. =====
CREATE TABLE IF NOT EXISTS `audit_iso55001` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `kind` VARCHAR(16) NOT NULL DEFAULT 'internal',
  `cert_body` VARCHAR(190) NULL,
  `cert_no` VARCHAR(120) NULL,
  `cert_scope` TEXT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'Draft',
  `finalized_at` DATETIME NULL,
  `finalized_by` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_iso55001_audit` (`audit_id`),
  CONSTRAINT fk_audit_iso55001_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `audit_iso55001_items` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `criterion` VARCHAR(16) NOT NULL,
  `result` VARCHAR(16) NULL,
  `evidence` TEXT NULL,
  `finding_id` INT NULL,
  `assessed_by` INT NULL,
  `assessed_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_iso55001_item` (`audit_id`, `criterion`),
  KEY `k_iso55001_item_finding` (`finding_id`),
  CONSTRAINT fk_iso55001_item_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE,
  CONSTRAINT fk_iso55001_item_finding FOREIGN KEY (`finding_id`) REFERENCES `findings`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Audit ISO 31000:2018: checklist prinsip, kerangka, proses (teks butir ada di includes/iso31000_data.php). Tanpa data contoh. =====
CREATE TABLE IF NOT EXISTS `audit_iso31000` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `kind` VARCHAR(16) NOT NULL DEFAULT 'internal',
  `cert_body` VARCHAR(190) NULL,
  `cert_no` VARCHAR(120) NULL,
  `cert_scope` TEXT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'Draft',
  `finalized_at` DATETIME NULL,
  `finalized_by` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_iso31000_audit` (`audit_id`),
  CONSTRAINT fk_audit_iso31000_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `audit_iso31000_items` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `criterion` VARCHAR(16) NOT NULL,
  `result` VARCHAR(16) NULL,
  `evidence` TEXT NULL,
  `finding_id` INT NULL,
  `assessed_by` INT NULL,
  `assessed_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_iso31000_item` (`audit_id`, `criterion`),
  KEY `k_iso31000_item_finding` (`finding_id`),
  CONSTRAINT fk_iso31000_item_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE,
  CONSTRAINT fk_iso31000_item_finding FOREIGN KEY (`finding_id`) REFERENCES `findings`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Audit Kepatuhan UU 27/2026 (K3 dan SMK3): checklist per pasal (teks butir ada di includes/uu27_data.php). Tanpa data contoh. =====
CREATE TABLE IF NOT EXISTS `audit_uu27` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `kind` VARCHAR(16) NOT NULL DEFAULT 'internal',
  `cert_body` VARCHAR(190) NULL,
  `cert_no` VARCHAR(120) NULL,
  `cert_scope` TEXT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'Draft',
  `finalized_at` DATETIME NULL,
  `finalized_by` INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_uu27_audit` (`audit_id`),
  CONSTRAINT fk_audit_uu27_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `audit_uu27_items` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `audit_id` INT NOT NULL,
  `criterion` VARCHAR(16) NOT NULL,
  `result` VARCHAR(16) NULL,
  `evidence` TEXT NULL,
  `finding_id` INT NULL,
  `assessed_by` INT NULL,
  `assessed_at` DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `u_audit_uu27_item` (`audit_id`, `criterion`),
  KEY `k_uu27_item_finding` (`finding_id`),
  CONSTRAINT fk_uu27_item_audit FOREIGN KEY (`audit_id`) REFERENCES `audits`(id) ON DELETE CASCADE,
  CONSTRAINT fk_uu27_item_finding FOREIGN KEY (`finding_id`) REFERENCES `findings`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== P2K3 / Komite K3 (Permenaker 13/2025; UU 27/2026 Pasal 131) & bukti konsultasi pekerja (ISO 45001 5.4). Tanpa data contoh. =====
CREATE TABLE IF NOT EXISTS `p2k3_committees` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `title` VARCHAR(255) NULL,
  `location` VARCHAR(190) NULL,
  `period_start` DATE NULL,
  `period_end` DATE NULL,
  `worker_count` INT NULL,
  `decree_no` VARCHAR(120) NULL,
  `decree_date` DATE NULL,
  `auth_agency` VARCHAR(190) NULL,
  `auth_no` VARCHAR(120) NULL,
  `auth_date` DATE NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Draft',
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_p2k3c_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `p2k3_members` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `committee_id` INT NULL,
  `employee_id` INT NULL,
  `role_in` VARCHAR(20) NULL DEFAULT 'Anggota',
  `element` VARCHAR(20) NULL,
  `expertise` VARCHAR(255) NULL,
  `start_date` DATE NULL,
  `end_date` DATE NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_p2k3m_committee` (`committee_id`, `status`),
  CONSTRAINT fk_p2k3m_committee FOREIGN KEY (`committee_id`) REFERENCES `p2k3_committees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_p2k3m_employee FOREIGN KEY (`employee_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `p2k3_meetings` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `committee_id` INT NULL,
  `meeting_type` VARCHAR(40) NULL DEFAULT 'Rutin Bulanan',
  `title` VARCHAR(255) NULL,
  `meeting_date` DATE NULL,
  `start_time` TIME NULL,
  `end_time` TIME NULL,
  `location` VARCHAR(190) NULL,
  `agenda` TEXT NULL,
  `worker_input` TEXT NULL,
  `minutes` MEDIUMTEXT NULL,
  `next_meeting_date` DATE NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Dijadwalkan',
  `cancel_reason` VARCHAR(300) NULL,
  `finished_at` DATETIME NULL,
  `finished_by_id` INT NULL,
  `finished_by` VARCHAR(150) NULL,
  `approved_at` DATETIME NULL,
  `approved_by_id` INT NULL,
  `approved_by` VARCHAR(150) NULL,
  `approval_note` VARCHAR(500) NULL,
  `content_hash` CHAR(64) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_p2k3t_committee` (`committee_id`, `meeting_date`),
  CONSTRAINT fk_p2k3t_committee FOREIGN KEY (`committee_id`) REFERENCES `p2k3_committees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `p2k3_attendance` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `meeting_id` INT NOT NULL,
  `employee_id` INT NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'Hadir',
  `is_member` TINYINT(1) NOT NULL DEFAULT 1,
  `note` VARCHAR(190) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_p2k3_att` (`meeting_id`, `employee_id`),
  CONSTRAINT fk_p2k3a_meeting FOREIGN KEY (`meeting_id`) REFERENCES `p2k3_meetings`(id) ON DELETE CASCADE,
  CONSTRAINT fk_p2k3a_employee FOREIGN KEY (`employee_id`) REFERENCES `employees`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `p2k3_actions` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `meeting_id` INT NULL,
  `item` TEXT NULL,
  `source` VARCHAR(40) NULL,
  `raised_by_id` INT NULL,
  `pic_id` INT NULL,
  `due_date` DATE NULL,
  `capa_id` INT NULL,
  `completed_date` DATE NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Open',
  `response` TEXT NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_p2k3x_meeting` (`meeting_id`),
  CONSTRAINT fk_p2k3x_meeting FOREIGN KEY (`meeting_id`) REFERENCES `p2k3_meetings`(id) ON DELETE SET NULL,
  CONSTRAINT fk_p2k3x_raised FOREIGN KEY (`raised_by_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_p2k3x_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_p2k3x_capa FOREIGN KEY (`capa_id`) REFERENCES `capa`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Bahan Kimia & SDS (Kepmenaker 187/1999, Permenaker 5/2018): lokasi simpan, register, SDS bermasa berlaku, stok. Tanpa data contoh. =====
CREATE TABLE IF NOT EXISTS `chem_locations` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `loc_type` VARCHAR(60) NULL,
  `area` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `has_containment` VARCHAR(5) NULL DEFAULT 'Tidak',
  `has_spill_kit` VARCHAR(5) NULL DEFAULT 'Tidak',
  `has_eyewash` VARCHAR(5) NULL DEFAULT 'Tidak',
  `has_fire_protection` VARCHAR(5) NULL DEFAULT 'Tidak',
  `has_ventilation` VARCHAR(5) NULL DEFAULT 'Tidak',
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  `facility_status` VARCHAR(30) NULL,
  `facility_note` TEXT NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_chl_status` (`status`, `facility_status`),
  CONSTRAINT fk_chl_dept FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `chemicals` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `cas_no` VARCHAR(30) NULL,
  `supplier_id` INT NULL,
  `manufacturer` VARCHAR(190) NULL,
  `physical_state` VARCHAR(20) NULL,
  `compat_class` VARCHAR(40) NULL,
  `compat_class2` VARCHAR(40) NULL,
  `signal_word` VARCHAR(20) NULL,
  `ghs_codes` VARCHAR(190) NULL,
  `hazard_stmt` TEXT NULL,
  `is_b3` VARCHAR(5) NULL DEFAULT 'Tidak',
  `un_no` VARCHAR(12) NULL,
  `nab_value` DECIMAL(12,3) NULL,
  `nab_unit` VARCHAR(10) NULL,
  `ppe_required` VARCHAR(255) NULL,
  `incompat_note` TEXT NULL,
  `department_id` INT NULL,
  `use_desc` VARCHAR(255) NULL,
  `unit` VARCHAR(10) NULL DEFAULT 'kg',
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  `total_qty` DECIMAL(14,2) NULL,
  `sds_version` VARCHAR(60) NULL,
  `sds_expiry` DATE NULL,
  `sds_status` VARCHAR(30) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_chem_status` (`status`, `sds_status`),
  CONSTRAINT fk_chem_supplier FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(id) ON DELETE SET NULL,
  CONSTRAINT fk_chem_dept FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `chemical_sds` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `chemical_id` INT NULL,
  `version` VARCHAR(60) NULL,
  `issue_date` DATE NULL,
  `expiry_date` DATE NULL,
  `language` VARCHAR(40) NULL,
  `source` VARCHAR(20) NULL,
  `status` VARCHAR(30) NULL,
  `file_stored` VARCHAR(64) NULL,
  `file_orig` VARCHAR(190) NULL,
  `file_size` INT NULL,
  `file_sha256` CHAR(64) NULL,
  `notes` VARCHAR(500) NULL,
  `uploaded_by_id` INT NULL,
  `uploaded_by` VARCHAR(150) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_sds_chemical` (`chemical_id`, `issue_date`),
  CONSTRAINT fk_sds_chemical FOREIGN KEY (`chemical_id`) REFERENCES `chemicals`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `chemical_stock` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `chemical_id` INT NULL,
  `location_id` INT NULL,
  `quantity` DECIMAL(12,2) NULL,
  `unit` VARCHAR(10) NULL,
  `container` VARCHAR(40) NULL,
  `batch_no` VARCHAR(120) NULL,
  `received_date` DATE NULL,
  `expiry_date` DATE NULL,
  `compat_status` VARCHAR(20) NULL,
  `compat_note` TEXT NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_chs_chemical` (`chemical_id`),
  KEY `k_chs_location` (`location_id`, `compat_status`),
  CONSTRAINT fk_chs_chemical FOREIGN KEY (`chemical_id`) REFERENCES `chemicals`(id) ON DELETE SET NULL,
  CONSTRAINT fk_chs_location FOREIGN KEY (`location_id`) REFERENCES `chem_locations`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Pesawat & Instalasi Wajib Periksa (PJK3): register alat, riwayat pemeriksaan & SKP, operator & SIO. Tanpa data contoh. =====
CREATE TABLE IF NOT EXISTS `reg_equipment` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `category` VARCHAR(60) NULL,
  `sub_type` VARCHAR(120) NULL,
  `manufacturer` VARCHAR(150) NULL,
  `model` VARCHAR(120) NULL,
  `serial_no` VARCHAR(120) NULL,
  `capacity` VARCHAR(120) NULL,
  `year_built` VARCHAR(8) NULL,
  `department_id` INT NULL,
  `location` VARCHAR(190) NULL,
  `regulation` VARCHAR(190) NULL,
  `needs_operator` VARCHAR(20) NULL DEFAULT 'Sesuai Kategori',
  `interval_months` INT NULL DEFAULT 12,
  `status` VARCHAR(30) NULL DEFAULT 'Beroperasi',
  `last_test_date` DATE NULL,
  `test_result` VARCHAR(30) NULL,
  `skp_no` VARCHAR(120) NULL,
  `valid_until` DATE NULL,
  `next_due` DATE NULL,
  `test_status` VARCHAR(30) NULL,
  `operator_status` VARCHAR(30) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_rge_status` (`status`, `test_status`),
  KEY `k_rge_due` (`next_due`),
  CONSTRAINT fk_rge_dept FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `reg_inspections` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `equipment_id` INT NULL,
  `test_kind` VARCHAR(60) NULL,
  `test_date` DATE NULL,
  `pjk3_name` VARCHAR(190) NULL,
  `pjk3_license_no` VARCHAR(120) NULL,
  `inspector` VARCHAR(150) NULL,
  `report_no` VARCHAR(120) NULL,
  `cert_no` VARCHAR(120) NULL,
  `result` VARCHAR(30) NULL,
  `valid_until` DATE NULL,
  `findings` TEXT NULL,
  `followup` TEXT NULL,
  `status` VARCHAR(30) NULL,
  `file_stored` VARCHAR(64) NULL,
  `file_orig` VARCHAR(190) NULL,
  `file_size` INT NULL,
  `file_sha256` CHAR(64) NULL,
  `uploaded_by_id` INT NULL,
  `uploaded_by` VARCHAR(150) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_rgi_equipment` (`equipment_id`, `test_date`),
  CONSTRAINT fk_rgi_equipment FOREIGN KEY (`equipment_id`) REFERENCES `reg_equipment`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `equipment_operators` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `employee_id` INT NULL,
  `category` VARCHAR(60) NULL,
  `sio_class` VARCHAR(150) NULL,
  `sio_no` VARCHAR(120) NULL,
  `issued_by` VARCHAR(150) NULL,
  `issue_date` DATE NULL,
  `expiry_date` DATE NULL,
  `equipment_id` INT NULL,
  `doc_ref` VARCHAR(255) NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  `sio_status` VARCHAR(30) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_eop_category` (`category`, `status`),
  CONSTRAINT fk_eop_employee FOREIGN KEY (`employee_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_eop_equipment FOREIGN KEY (`equipment_id`) REFERENCES `reg_equipment`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Limbah B3 (lihat migrate_limbah.sql) =====
CREATE TABLE IF NOT EXISTS `lb3_codes` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NULL,
  `name` VARCHAR(255) NULL,
  `source_type` VARCHAR(30) NULL DEFAULT 'Sumber Tidak Spesifik',
  `hazard_cat` VARCHAR(12) NULL,
  `ch_meledak` VARCHAR(5) NULL DEFAULT 'Tidak',
  `ch_menyala` VARCHAR(5) NULL DEFAULT 'Tidak',
  `ch_reaktif` VARCHAR(5) NULL DEFAULT 'Tidak',
  `ch_infeksius` VARCHAR(5) NULL DEFAULT 'Tidak',
  `ch_korosif` VARCHAR(5) NULL DEFAULT 'Tidak',
  `ch_beracun` VARCHAR(5) NULL DEFAULT 'Tidak',
  `char_text` VARCHAR(190) NULL,
  `est_daily_kg` DECIMAL(12,2) NULL,
  `packaging` VARCHAR(190) NULL,
  `short_kg` DECIMAL(14,2) NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_lb3c_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lb3_partners` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `name` VARCHAR(190) NULL,
  `address` VARCHAR(255) NULL,
  `pic` VARCHAR(120) NULL,
  `phone` VARCHAR(60) NULL,
  `email` VARCHAR(150) NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  `permit_status` VARCHAR(30) NULL,
  `permit_expiry` DATE NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lb3_permits` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `partner_id` INT NULL,
  `doc_type` VARCHAR(80) NULL,
  `doc_no` VARCHAR(120) NULL,
  `issuer` VARCHAR(190) NULL,
  `issue_date` DATE NULL,
  `expiry_date` DATE NULL,
  `scope_codes` TEXT NULL,
  `status` VARCHAR(30) NULL,
  `file_stored` VARCHAR(64) NULL,
  `file_orig` VARCHAR(190) NULL,
  `file_size` INT NULL,
  `file_sha256` CHAR(64) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_lb3p_partner` (`partner_id`, `doc_type`),
  CONSTRAINT fk_lb3p_partner FOREIGN KEY (`partner_id`) REFERENCES `lb3_partners`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lb3_entries` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `waste_date` DATE NULL,
  `tps_in_date` DATE NULL,
  `lb3_code_id` INT NULL,
  `waste_name` VARCHAR(255) NULL,
  `hazard_cat` VARCHAR(12) NULL,
  `characteristics` VARCHAR(190) NULL,
  `department_id` INT NULL,
  `source_desc` VARCHAR(255) NULL,
  `tps_name` VARCHAR(120) NULL,
  `quantity` DECIMAL(14,2) NULL,
  `unit` VARCHAR(10) NULL DEFAULT 'kg',
  `weight_kg` DECIMAL(14,2) NULL,
  `daily_rate_kg` DECIMAL(12,2) NULL,
  `max_days` INT NULL,
  `max_store_date` DATE NULL,
  `limit_basis` VARCHAR(255) NULL,
  `out_kg` DECIMAL(14,2) NULL,
  `remain_kg` DECIMAL(14,2) NULL,
  `status` VARCHAR(30) NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_lb3e_code` (`lb3_code_id`, `waste_date`),
  KEY `k_lb3e_status` (`status`, `max_store_date`),
  CONSTRAINT fk_lb3e_code FOREIGN KEY (`lb3_code_id`) REFERENCES `lb3_codes`(id) ON DELETE SET NULL,
  CONSTRAINT fk_lb3e_dept FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lb3_shipments` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `ship_date` DATE NULL,
  `lb3_code_id` INT NULL,
  `waste_name` VARCHAR(255) NULL,
  `quantity` DECIMAL(14,2) NULL,
  `unit` VARCHAR(10) NULL DEFAULT 'kg',
  `weight_kg` DECIMAL(14,2) NULL,
  `dest_type` VARCHAR(30) NULL,
  `transporter_id` INT NULL,
  `receiver_id` INT NULL,
  `manifest_type` VARCHAR(40) NULL,
  `manifest_no` VARCHAR(120) NULL,
  `vehicle_no` VARCHAR(40) NULL,
  `driver` VARCHAR(120) NULL,
  `permit_snapshot` TEXT NULL,
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_lb3s_code` (`lb3_code_id`, `ship_date`),
  CONSTRAINT fk_lb3s_code FOREIGN KEY (`lb3_code_id`) REFERENCES `lb3_codes`(id) ON DELETE SET NULL,
  CONSTRAINT fk_lb3s_trans FOREIGN KEY (`transporter_id`) REFERENCES `lb3_partners`(id) ON DELETE SET NULL,
  CONSTRAINT fk_lb3s_recv FOREIGN KEY (`receiver_id`) REFERENCES `lb3_partners`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `lb3_reports` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `period_type` VARCHAR(20) NULL,
  `rpt_year` INT NULL,
  `period_start` DATE NULL,
  `period_end` DATE NULL,
  `due_date` DATE NULL,
  `submit_date` DATE NULL,
  `receipt_no` VARCHAR(120) NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Draft',
  `notes` TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_lb3r_period` (`period_start`, `period_end`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Isi awal kode limbah umum: jalankan blok ini SEKALI saja bila tabel lb3_codes masih kosong (aplikasi juga mengisinya otomatis saat tabel kosong)
INSERT INTO `lb3_codes` (`code`,`name`,`source_type`,`hazard_cat`,`ch_meledak`,`ch_menyala`,`ch_reaktif`,`ch_infeksius`,`ch_korosif`,`ch_beracun`,`char_text`,`status`,`notes`) VALUES
('A101d','Limbah yang mengandung senyawa POPs dan UPOPs (antara lain PCB, DDT, PCDD, PCDF)','Sumber Tidak Spesifik','Kategori 1','Tidak','Tidak','Tidak','Tidak','Tidak','Ya','Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('A102d','Aki / baterai bekas','Sumber Tidak Spesifik','Kategori 1','Tidak','Tidak','Tidak','Tidak','Ya','Ya','Korosif, Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('A104d','Air lindi dari fasilitas penimbusan akhir (landfill) limbah B3','Sumber Tidak Spesifik','Kategori 1','Tidak','Tidak','Tidak','Tidak','Tidak','Ya','Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('A105d','Limbah / buangan produk yang terkontaminasi atau mengandung merkuri (Hg) dan/atau senyawanya','Sumber Tidak Spesifik','Kategori 1','Tidak','Tidak','Tidak','Tidak','Tidak','Ya','Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('A106d','Limbah dari laboratorium yang mengandung B3','Sumber Tidak Spesifik','Kategori 1','Tidak','Tidak','Tidak','Tidak','Tidak','Ya','Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('A107d','Pelarut bekas lainnya yang belum dikodifikasi','Sumber Tidak Spesifik','Kategori 1','Tidak','Ya','Tidak','Tidak','Tidak','Ya','Mudah Menyala, Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('A108d','Limbah terkontaminasi B3 (antara lain majun / kain, sarung tangan, kemasan, tanah terkontaminasi)','Sumber Tidak Spesifik','Kategori 1','Tidak','Tidak','Tidak','Tidak','Tidak','Ya','Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('A109d','Limbah asam lainnya yang belum dikodifikasi','Sumber Tidak Spesifik','Kategori 1','Tidak','Tidak','Tidak','Tidak','Ya','Tidak','Korosif','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('A110d','Limbah karbon aktif yang mengandung zat pencemar','Sumber Tidak Spesifik','Kategori 1','Tidak','Tidak','Tidak','Tidak','Tidak','Ya','Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('B104d','Kemasan bekas B3 (jerigen, drum, kaleng, karung bekas bahan berbahaya)','Sumber Tidak Spesifik','Kategori 2','Tidak','Tidak','Tidak','Tidak','Tidak','Ya','Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('B105d','Minyak pelumas bekas (hidrolik, mesin, gear, lubrikasi, insulasi, heat transmission, separator) dan/atau campurannya','Sumber Tidak Spesifik','Kategori 2','Tidak','Ya','Tidak','Tidak','Tidak','Ya','Mudah Menyala, Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('B107d','Limbah elektronik (termasuk CRT, lampu TL, printed circuit board, karet kawat)','Sumber Tidak Spesifik','Kategori 2','Tidak','Tidak','Tidak','Tidak','Tidak','Ya','Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('B109d','Filter bekas dari fasilitas pengendalian pencemaran udara','Sumber Tidak Spesifik','Kategori 2','Tidak','Tidak','Tidak','Tidak','Tidak','Ya','Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.'),
('B110d','Kain majun bekas (used rags) dan yang sejenis','Sumber Tidak Spesifik','Kategori 2','Tidak','Ya','Tidak','Tidak','Tidak','Ya','Mudah Menyala, Beracun','Aktif','Contoh awal dari daftar Lampiran IX PP 22/2021; verifikasi kode, kategori, dan karakteristik terhadap hasil identifikasi limbah Anda.');

-- Baris perusahaan sendiri (dokumen TPS: rincian teknis / SLO)
INSERT INTO `lb3_partners` (`name`,`status`,`notes`)
SELECT 'Perusahaan Sendiri (Penghasil LB3)','Aktif','Dipakai untuk dokumen TPS milik sendiri (rincian teknis / SLO). Jangan dihapus.' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `lb3_partners` WHERE `name`='Perusahaan Sendiri (Penghasil LB3)');
UPDATE `lb3_partners` SET `code`=CONCAT('LBP-',YEAR(CURDATE()),'-',LPAD(id,4,'0')) WHERE `code` IS NULL AND `name`='Perusahaan Sendiri (Penghasil LB3)';

-- ---------------------------------------------------------------- Management of Change (MOC)
CREATE TABLE IF NOT EXISTS `moc_requests` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `request_date` DATE NULL,
  `title` VARCHAR(255) NULL,
  `change_type` VARCHAR(80) NULL,
  `change_nature` VARCHAR(30) NULL DEFAULT 'Permanen',
  `temp_end_date` DATE NULL,
  `department_id` INT NULL,
  `location` VARCHAR(190) NULL,
  `requester_id` INT NULL,
  `pic_id` INT NULL,
  `description` TEXT NULL,
  `reason` TEXT NULL,
  `planned_start` DATE NULL,
  `planned_end` DATE NULL,
  `impact_ohs` VARCHAR(20) NULL,
  `impact_env` VARCHAR(20) NULL,
  `impact_quality` VARCHAR(20) NULL,
  `legal_impact` VARCHAR(10) NULL,
  `risk_level` VARCHAR(20) NULL,
  `hira_id` INT NULL,
  `risk_assessment` TEXT NULL,
  `controls` TEXT NULL,
  `consultation` VARCHAR(60) NULL,
  `communication` TEXT NULL,
  `training_required` VARCHAR(10) NULL,
  `contractor_affected` VARCHAR(10) NULL,
  `docs_affected` TEXT NULL,
  `implemented_date` DATE NULL,
  `pssr_done` VARCHAR(30) NULL,
  `pssr_notes` TEXT NULL,
  `unintended` TEXT NULL,
  `effectiveness` TEXT NULL,
  `closed_date` DATE NULL,
  `status` VARCHAR(40) NULL DEFAULT 'Draft',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_moc_status` (`status`),
  CONSTRAINT fk_moc_department FOREIGN KEY (`department_id`) REFERENCES `departments`(id) ON DELETE SET NULL,
  CONSTRAINT fk_moc_requester FOREIGN KEY (`requester_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_moc_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL,
  CONSTRAINT fk_moc_hira FOREIGN KEY (`hira_id`) REFERENCES `hira`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `moc_tasks` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `moc_id` INT NULL,
  `phase` VARCHAR(40) NULL,
  `action` TEXT NULL,
  `pic_id` INT NULL,
  `due_date` DATE NULL,
  `completed_date` DATE NULL,
  `evidence` TEXT NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_mt_moc` (`moc_id`),
  CONSTRAINT fk_mt_moc FOREIGN KEY (`moc_id`) REFERENCES `moc_requests`(id) ON DELETE SET NULL,
  CONSTRAINT fk_mt_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------- Perlindungan Data Pribadi (UU PDP)
CREATE TABLE IF NOT EXISTS `pdp_retention` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `scope` VARCHAR(80) NULL,
  `description` TEXT NULL,
  `retention_years` INT NULL,
  `basis` TEXT NULL,
  `action_after` VARCHAR(40) NULL,
  `owner_id` INT NULL,
  `review_date` DATE NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  CONSTRAINT fk_pdpret_owner FOREIGN KEY (`owner_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `pdp_ropa` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `activity` VARCHAR(255) NULL,
  `purpose` TEXT NULL,
  `system_name` VARCHAR(190) NULL,
  `data_subjects` VARCHAR(60) NULL,
  `data_categories` TEXT NULL,
  `has_sensitive` VARCHAR(10) NULL DEFAULT 'Tidak',
  `sensitive_types` VARCHAR(80) NULL,
  `legal_basis` VARCHAR(80) NULL,
  `recipients` TEXT NULL,
  `cross_border` VARCHAR(10) NULL DEFAULT 'Tidak',
  `storage_location` VARCHAR(190) NULL,
  `retention_id` INT NULL,
  `access_roles` VARCHAR(255) NULL,
  `security_measures` TEXT NULL,
  `dpia_required` VARCHAR(10) NULL,
  `dpia_done_date` DATE NULL,
  `owner_id` INT NULL,
  `last_review` DATE NULL,
  `next_review` DATE NULL,
  `status` VARCHAR(20) NULL DEFAULT 'Aktif',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  CONSTRAINT fk_pdpropa_retention FOREIGN KEY (`retention_id`) REFERENCES `pdp_retention`(id) ON DELETE SET NULL,
  CONSTRAINT fk_pdpropa_owner FOREIGN KEY (`owner_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `pdp_breaches` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(190) NULL,
  `title` VARCHAR(255) NULL,
  `discovered_date` DATE NULL,
  `discovered_time` VARCHAR(5) NULL,
  `occurred_date` DATE NULL,
  `data_type` VARCHAR(60) NULL,
  `data_categories` TEXT NULL,
  `subjects_count` INT NULL,
  `cause_category` VARCHAR(60) NULL,
  `description` TEXT NULL,
  `containment` TEXT NULL,
  `risk_to_subjects` VARCHAR(20) NULL,
  `notify_deadline` DATETIME NULL,
  `subjects_notified_date` DATE NULL,
  `agency_notified_date` DATE NULL,
  `notification_content` TEXT NULL,
  `delay_reason` TEXT NULL,
  `notify_status` VARCHAR(30) NULL,
  `pic_id` INT NULL,
  `lessons` TEXT NULL,
  `status` VARCHAR(30) NULL DEFAULT 'Dilaporkan',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT NULL,
  KEY `k_deleted_at` (`deleted_at`),
  KEY `k_pdpb_status` (`status`),
  CONSTRAINT fk_pdpb_pic FOREIGN KEY (`pic_id`) REFERENCES `employees`(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tautan Temuan Audit <-> CAPA (ditambahkan setelah tabel findings dibuat)
ALTER TABLE `capa` ADD COLUMN `finding_id` INT NULL, ADD KEY `idx_capa_finding` (`finding_id`);
ALTER TABLE `capa` ADD CONSTRAINT `fk_capa_finding` FOREIGN KEY (`finding_id`) REFERENCES `findings`(id) ON DELETE SET NULL;
