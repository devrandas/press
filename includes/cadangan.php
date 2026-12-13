<?php
/**
 * Cadangan database terjadwal + uji pemulihan (PHP murni, tanpa mysqldump / exec).
 *
 * Berkas: <BACKUP_DIR>/qhses_YYYYmmdd_HHMMSS.sql.gz  (SQL biasa: dapat dipulihkan dengan  gunzip -c berkas | mysql nama_db)
 *         <BACKUP_DIR>/qhses_YYYYmmdd_HHMMSS.json    (manifest: sha256, jumlah baris per tabel, ujung rantai audit, sidik APP_KEY)
 *         <BACKUP_DIR>/tests.json                    (hasil uji pemulihan terakhir per berkas)
 * Isi dump: seluruh tabel (struktur + data) dari satu snapshot konsisten (InnoDB). TIDAK termasuk: pemicu (dibuat ulang otomatis oleh aplikasi),
 * berkas unggahan di folder uploads/ (cadangkan terpisah), dan .env / APP_KEY (simpan terpisah: tanpa APP_KEY rantai hash audit tidak bisa diverifikasi).
 *
 * Rantai hash audit: baris audit_log dan audit_chain_head disalin apa adanya (id, created_at, prev_hash, row_hash tidak diubah), sehingga hasil
 * pemulihan lolos audit_verify() selama APP_KEY sama. Uji pemulihan membuktikannya pada salinan sementara.
 */

const BK_SEP = "\n-- ;;\n";

function bk_dir(): string { return rtrim((string)env('BACKUP_DIR', '') ?: dirname(__DIR__, 2) . '/qhses_backups', '/'); }
function bk_keep(): int { return max(2, (int)env('BACKUP_KEEP', 14)); }

function bk_ensure_dir(): ?string
{
    $d = bk_dir();
    if (!is_dir($d) && !@mkdir($d, 0700, true)) return "Folder cadangan tidak dapat dibuat: $d (atur BACKUP_DIR di .env atau izin tulis)";
    if (!is_writable($d)) return "Folder cadangan tidak dapat ditulis: $d";
    $ht = $d . '/.htaccess';
    if (!is_file($ht)) @file_put_contents($ht, "Require all denied\nDeny from all\n");   // jaga-jaga bila folder berada di dalam web root
    return null;
}

/** Koneksi PDO khusus cadangan. $dbname: null = DB_NAME, '' = tanpa database. */
function bk_connect(?string $dbname = null, bool $unbuffered = false): PDO
{
    $dsn = 'mysql:host=' . DB_HOST . ($dbname === '' ? '' : ';dbname=' . ($dbname ?? DB_NAME)) . ';charset=utf8mb4';
    $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_STRINGIFY_FETCHES => true];
    if ($unbuffered) $opt[PDO::MYSQL_ATTR_USE_BUFFERED_QUERY] = false;
    return new PDO($dsn, DB_USER, DB_PASS, $opt);
}

function bk_key_fp(): string { return substr(hash('sha256', 'qhses-backup-fp|' . (string)env('APP_KEY', '')), 0, 12); }

function bk_sql_value($v, bool $binary, PDO $pdo): string
{
    if ($v === null) return 'NULL';
    if ($binary) return $v === '' ? "''" : '0x' . bin2hex((string)$v);
    return $pdo->quote((string)$v);
}

/** Statistik folder uploads (hanya untuk catatan di manifest) */
function bk_uploads_stat(): array
{
    $dir = dirname(__DIR__) . '/uploads'; $n = 0; $bytes = 0; $newest = 0;
    try {
        if (is_dir($dir)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (!$f->isFile()) continue; $n++; $bytes += $f->getSize(); $newest = max($newest, $f->getMTime());
        }
    } catch (Throwable $e) { /* abaikan */ }
    return ['files' => $n, 'bytes' => $bytes, 'newest' => $newest ? date('Y-m-d H:i:s', $newest) : null];
}

/** Buat cadangan. Mengembalikan ['ok'=>bool, 'file'=>nama, 'error'=>?, + isi manifest] */
function bk_run(): array
{
    @set_time_limit(0);
    if ($e = bk_ensure_dir()) return ['ok' => false, 'error' => $e];
    $dir = bk_dir(); $name = 'qhses_' . date('Ymd_His'); $final = "$dir/$name.sql.gz"; $part = $final . '.part';
    $gz = null;
    try {
        $meta = bk_connect();            // metadata (information_schema)
        $dump = bk_connect(null, true);  // data: snapshot konsisten, hasil query tidak di-buffer
        $tables = $meta->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN);
        if (!$tables) return ['ok' => false, 'error' => 'Tidak ada tabel di database.'];
        $gz = gzopen($part, 'wb6');
        if (!$gz) return ['ok' => false, 'error' => "Tidak dapat menulis $part"];
        $w = function (string $sql) use ($gz) { gzwrite($gz, rtrim($sql, ";\n ") . ';' . BK_SEP); };
        gzwrite($gz, "-- QHSES backup " . date('Y-m-d H:i:s') . ' db=' . DB_NAME . "\n-- Pulihkan: gunzip -c berkas.sql.gz | mysql nama_database\n");
        $one = function (string $sql) use ($dump) { $q = $dump->query($sql); $r = $q->fetch(PDO::FETCH_NUM); $q->closeCursor(); return $r; };   // koneksi tak ter-buffer: tutup kursor tiap query
        $dump->exec("SET time_zone='+00:00'");   // kolom TIMESTAMP dibaca & dipulihkan dalam UTC
        $dump->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $dump->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        $w('SET NAMES utf8mb4'); $w('SET FOREIGN_KEY_CHECKS=0'); $w("SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'"); $w("SET time_zone='+00:00'");
        $counts = []; $total = 0;
        foreach ($tables as $t) {
            $cols = []; $bin = [];
            $c = $meta->prepare('SELECT COLUMN_NAME, DATA_TYPE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION');
            $c->execute([$t]);
            foreach ($c->fetchAll() as $col) {
                if (stripos($col['EXTRA'], 'VIRTUAL GENERATED') !== false || stripos($col['EXTRA'], 'STORED GENERATED') !== false) continue;
                $cols[] = $col['COLUMN_NAME'];
                $bin[] = in_array(strtolower($col['DATA_TYPE']), ['binary', 'varbinary', 'blob', 'tinyblob', 'mediumblob', 'longblob', 'bit'], true);
            }
            $create = $one("SHOW CREATE TABLE `$t`")[1];
            $w("DROP TABLE IF EXISTS `$t`"); $w($create);
            $head = "INSERT INTO `$t` (`" . implode('`,`', $cols) . '`) VALUES ';
            $rs = $dump->query('SELECT `' . implode('`,`', $cols) . "` FROM `$t`");
            $buf = []; $size = 0; $n = 0;
            while (($row = $rs->fetch(PDO::FETCH_NUM)) !== false) {
                $vals = [];
                foreach ($row as $i => $v) $vals[] = bk_sql_value($v, $bin[$i], $dump);
                $one = '(' . implode(',', $vals) . ')';
                $buf[] = $one; $size += strlen($one); $n++;
                if (count($buf) >= 200 || $size > 400000) { $w($head . implode(',', $buf)); $buf = []; $size = 0; }
            }
            $rs->closeCursor();
            if ($buf) $w($head . implode(',', $buf));
            $counts[$t] = $n; $total += $n;
        }
        $w('SET FOREIGN_KEY_CHECKS=1');
        // ujung rantai audit dari snapshot yang sama
        $audit = ['rows' => 0, 'last_id' => 0, 'last_hash' => ''];
        if (isset($counts['audit_log'])) {
            $audit['rows'] = (int)$one("SELECT COUNT(*) FROM audit_log WHERE row_hash IS NOT NULL AND row_hash <> ''")[0];
            $last = $one("SELECT id, row_hash FROM audit_log WHERE row_hash IS NOT NULL AND row_hash <> '' ORDER BY id DESC LIMIT 1");
            if ($last) { $audit['last_id'] = (int)$last[0]; $audit['last_hash'] = (string)$last[1]; }
        }
        $dump->exec('COMMIT');
        gzclose($gz); $gz = null;
        if (!rename($part, $final)) throw new RuntimeException('Gagal menamai berkas cadangan.');
        @chmod($final, 0600);
        $man = ['name' => $name, 'created' => date('Y-m-d H:i:s'), 'db' => DB_NAME, 'bytes' => filesize($final), 'sha256' => hash_file('sha256', $final),
            'tables' => $counts, 'rows' => $total, 'audit' => $audit, 'key_fp' => bk_key_fp(), 'uploads' => bk_uploads_stat(),
            'mysql' => (string)$meta->query('SELECT VERSION()')->fetchColumn(), 'php' => PHP_VERSION];
        file_put_contents("$dir/$name.json", json_encode($man, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        @chmod("$dir/$name.json", 0600);
        bk_prune();
        audit_log('backup', 'database', null, $name, 'Cadangan dibuat: ' . count($counts) . ' tabel, ' . $total . ' baris, ' . round($man['bytes'] / 1048576, 2) . ' MB');
        return ['ok' => true, 'file' => $name . '.sql.gz'] + $man;
    } catch (Throwable $e) {
        if (is_resource($gz)) @gzclose($gz);
        @unlink($part);
        error_log('QHSES cadangan gagal: ' . $e->getMessage());
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/** Hapus cadangan terlama di atas batas BACKUP_KEEP */
function bk_prune(): void
{
    $files = glob(bk_dir() . '/qhses_*.sql.gz') ?: [];
    rsort($files);
    foreach (array_slice($files, bk_keep()) as $f) { @unlink($f); @unlink(substr($f, 0, -7) . '.json'); }
}

function bk_tests(): array
{
    $f = bk_dir() . '/tests.json';
    $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($j) ? $j : [];
}

/** Daftar cadangan terbaru dulu: [['file','manifest'|null,'test'|null], ...] */
function bk_list(): array
{
    $files = glob(bk_dir() . '/qhses_*.sql.gz') ?: []; rsort($files);
    $tests = bk_tests(); $out = [];
    foreach ($files as $f) {
        $b = basename($f); $mf = substr($f, 0, -7) . '.json';
        $out[] = ['file' => $b, 'size' => filesize($f), 'mtime' => filemtime($f),
            'man' => is_file($mf) ? (json_decode((string)file_get_contents($mf), true) ?: null) : null, 'test' => $tests[$b] ?? null];
    }
    return $out;
}

/** Baca statement dari dump (dipisah baris '-- ;;') dan jalankan pada $pdo. Mengembalikan jumlah statement. */
function bk_replay(string $path, PDO $pdo): int
{
    $h = gzopen($path, 'rb'); if (!$h) throw new RuntimeException('Berkas cadangan tidak dapat dibaca / bukan gzip yang valid.');
    $buf = ''; $n = 0;
    while (($line = gzgets($h)) !== false) {
        if (rtrim($line, "\r\n") === '-- ;;') {
            $sql = trim($buf); $buf = '';
            if ($sql === '') continue;
            $pdo->exec(rtrim($sql, ';')); $n++;
            continue;
        }
        if ($buf === '' && strncmp($line, '--', 2) === 0) continue;   // komentar kepala
        $buf .= $line;
    }
    $eof = gzeof($h); gzclose($h);
    if (!$eof || trim($buf) !== '') throw new RuntimeException('Dump terpotong (akhir berkas tidak lengkap).');
    return $n;
}

/** Siapkan database sementara untuk uji. [PDO, nama, dibuatSendiri] atau lempar galat. */
function bk_scratch(): array
{
    $fixed = trim((string)env('BACKUP_TEST_DB', ''));
    if ($fixed !== '') {
        if (strcasecmp($fixed, DB_NAME) === 0) throw new RuntimeException('BACKUP_TEST_DB tidak boleh sama dengan DB_NAME.');
        if (!preg_match('/(test|_rt|restore|scratch|uji)/i', $fixed)) throw new RuntimeException('Nama BACKUP_TEST_DB harus mengandung test / restore / scratch / uji (pengaman: seluruh tabelnya dihapus saat uji).');
        $pdo = bk_connect($fixed);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec("DROP TABLE IF EXISTS `$t`");
        return [$pdo, $fixed, false];
    }
    $name = preg_replace('/[^A-Za-z0-9_]/', '', DB_NAME) . '_rt_' . date('His');
    $root = bk_connect('');
    $root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    return [bk_connect($name), $name, true];
}

/**
 * Uji pemulihan satu cadangan. Langkah: checksum, sidik APP_KEY, pemulihan ke database sementara, cocokkan jumlah baris per tabel,
 * verifikasi rantai hash audit pada hasil pemulihan, bersihkan. status: 'ok' | 'partial' (pemulihan penuh tidak bisa dijalankan) | 'fail'.
 */
function bk_test(string $file): array
{
    @set_time_limit(0);
    $t0 = microtime(true); $steps = []; $status = 'ok';
    $file = basename($file);
    $add = function (string $s, bool $ok, string $msg) use (&$steps, &$status) { $steps[] = ['step' => $s, 'ok' => $ok, 'msg' => $msg]; if (!$ok) $status = 'fail'; };
    $res = function () use (&$steps, &$status, $t0, $file) {
        $r = ['file' => $file, 'at' => date('Y-m-d H:i:s'), 'status' => $status, 'secs' => round(microtime(true) - $t0, 1), 'steps' => $steps];
        $all = bk_tests(); $all[$file] = $r; ksort($all);
        if (!bk_ensure_dir()) @file_put_contents(bk_dir() . '/tests.json', json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $r;
    };
    $path = bk_dir() . '/' . $file; $mf = substr($path, 0, -7) . '.json';
    if (!preg_match('/^qhses_\d{8}_\d{6}\.sql\.gz$/', $file) || !is_file($path)) { $add('Berkas', false, 'Berkas cadangan tidak ditemukan.'); return $res(); }
    $man = is_file($mf) ? json_decode((string)file_get_contents($mf), true) : null;
    if (!$man) { $add('Manifest', false, 'Manifest (.json) tidak ada / rusak.'); return $res(); }
    $same = hash_equals((string)$man['sha256'], hash_file('sha256', $path));
    $add('Checksum', $same, $same ? 'SHA-256 berkas cocok dengan manifest.' : 'SHA-256 berkas BERBEDA dengan manifest (berkas berubah / rusak).');
    if (!$same) return $res();
    $keyOk = hash_equals((string)$man['key_fp'], bk_key_fp());
    $add('APP_KEY', $keyOk, $keyOk ? 'APP_KEY saat ini sama dengan saat cadangan dibuat.' : 'APP_KEY berbeda: rantai hash audit tidak akan lolos verifikasi. Pasang APP_KEY lama di .env.');

    $pdo = null; $name = ''; $own = false;
    try { [$pdo, $name, $own] = bk_scratch(); }
    catch (Throwable $e) {
        $steps[] = ['step' => 'Pemulihan penuh', 'ok' => false, 'msg' => 'Tidak dapat menyiapkan database sementara: ' . $e->getMessage() . ' Beri akun DB hak CREATE DATABASE, atau sediakan database kosong lewat BACKUP_TEST_DB di .env.'];
        if ($status === 'ok') $status = 'partial';
        return $res();
    }
    try {
        $n = bk_replay($path, $pdo);
        $add('Pemulihan', true, "$n statement dijalankan ke database sementara.");
        $bad = [];
        foreach ($man['tables'] as $t => $rows) { $c = (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(); if ($c !== (int)$rows) $bad[] = "$t ($c ≠ $rows)"; }
        $add('Jumlah baris', !$bad, $bad ? 'Tidak cocok: ' . implode(', ', array_slice($bad, 0, 8)) : count($man['tables']) . ' tabel, ' . $man['rows'] . ' baris cocok dengan manifest.');
        $v = audit_verify($pdo);
        $okChain = $v['ok'] && $v['rows'] === (int)$man['audit']['rows'] && $v['last_hash'] === (string)$man['audit']['last_hash'];
        $add('Rantai audit', $okChain, $okChain ? 'Rantai hash utuh pada hasil pemulihan: ' . $v['rows'] . ' catatan, ujung #' . $v['last_id'] . '.'
            : 'Verifikasi rantai gagal' . ($v['break'] ? ' di catatan #' . $v['break']['id'] . ': ' . $v['break']['reason'] : '') . ($keyOk ? '' : ' (APP_KEY berbeda)') . '.');
    } catch (Throwable $e) {
        $add('Pemulihan', false, $e->getMessage());
    }
    try {   // bersihkan: data pribadi tidak boleh tertinggal di database uji
        if ($own) bk_connect('')->exec("DROP DATABASE `$name`");
        else { $pdo->exec('SET FOREIGN_KEY_CHECKS=0'); foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec("DROP TABLE IF EXISTS `$t`"); }
    } catch (Throwable $e) { $steps[] = ['step' => 'Pembersihan', 'ok' => false, 'msg' => "Database uji `$name` gagal dibersihkan: " . $e->getMessage()]; }
    $r = $res();
    audit_log('backup', 'database', null, $file, 'Uji pemulihan: ' . $r['status'] . ' (' . $r['secs'] . ' dtk)');
    return $r;
}
