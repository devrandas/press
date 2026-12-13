<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/idcard.php';
require_login();
emp_require_ready();

// UU PDP: foto karyawan = data pribadi. Hanya pemegang menu Karyawan atau karyawan yang bersangkutan.
$_pid = (int)($_GET['id'] ?? 0); $_me = user_employee();
if (!menu_can('employees') && (!$_me || (int)$_me['id'] !== $_pid)) { http_response_code(403); exit('Akses ditolak'); }

emp_send_photo(emp_filename((int)($_GET['id'] ?? 0)));
