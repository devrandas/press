<?php
// Pratinjau gambar latar sertifikat (default) atau logo khusus (?k=logo), khusus Admin, untuk form Program Pelatihan.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/pelatihan.php';
require_login();
if ((user()['role'] ?? '') !== 'admin') { http_response_code(403); exit('Akses ditolak'); }
if (!trn_ensure_schema()) { http_response_code(404); exit; }
$logo = ($_GET['k'] ?? '') === 'logo';
$s = db()->prepare('SELECT ' . ($logo ? 'cert_logo_image' : 'cert_bg_image') . ' FROM trainings WHERE id=? AND deleted_at IS NULL');
$s->execute([(int)($_GET['id'] ?? 0)]);
$f = $s->fetchColumn();
trn_send_bg($f === false || $f === null || $f === '' ? null : (string)$f . ($logo ? '.jpg' : ''));
