-- =====================================================================================
-- QHSES ERP - HAPUS DATA DEMO (kebalikan seed_demo.sql). Jalankan di phpMyAdmin pada database qhses_erp.
-- Hanya menghapus baris demo (ID 101-199) dan mengembalikan perubahan pada karyawan bawaan. Data lain tidak disentuh.
-- =====================================================================================
SET NAMES utf8mb4;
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
-- Kembalikan perubahan pada karyawan bawaan
UPDATE `employees` SET ptw_submit=0 WHERE id=1;
UPDATE `employees` SET ptw_hse_sign=0, ptw_hse_by=NULL, ptw_hse_at=NULL WHERE id=2;
UPDATE `employees` SET ptw_submit=0 WHERE id=5;
UPDATE `employees` SET email=NULL WHERE id IN (1,2,5,6) AND email LIKE 'demo.%@padli.local';
SET FOREIGN_KEY_CHECKS=1;
-- Foto contoh (uploads/hazard/d3a1*.jpg dan uploads/ptw2/d3b2*.jpg) dapat dihapus manual dari server.
