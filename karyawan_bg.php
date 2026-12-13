<?php
// Gambar latar Kartu ID (?k=front|back). Bukan data pribadi, tetapi tetap hanya untuk pengguna yang login.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/idcard.php';
require_login();
emp_bg_send((string)($_GET['k'] ?? 'front'));
