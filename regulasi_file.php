<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

// Bukti evaluasi dapat dibaca pemegang menu Kewajiban Hukum. Wajib login.
if (!menu_can('reg_obligations') || !rg_ready()) { http_response_code(403); exit('Akses ditolak'); }

$r = rg_eval_fetch((int)($_GET['id'] ?? 0));
$path = $r ? rg_upload_path('regulasi', $r['file_stored']) : null;
if (!$r || !$path || !is_file($path)) { http_response_code(404); exit('Berkas tidak ditemukan atau Anda tidak berhak mengunduhnya.'); }
$o = rg_obligation_fetch((int)$r['obligation_id']);
rg_send_file($path, (string)$r['file_orig'], 'Bukti_' . ($o['code'] ?? 'kewajiban') . '_' . $r['eval_date']);
