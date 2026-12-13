<?php
// Daftar insiden yang wajib dilaporkan ke Disnaker / BPJS Ketenagakerjaan, dengan hitung mundur 2 x 24 jam.
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/records.php';
require_login();
menu_require('incidents');
$only = !isset($_GET['all']);
$list = ext_overview($only);
$fl = flash();
layout_top('Lapor Eksternal', 'lapor_eksternal');
?>
<div class="page-head"><div><p class="mono eyebrow">MANAJEMEN INSIDEN · KEPATUHAN</p><h1>Pelaporan Kecelakaan Kerja Eksternal</h1>
  <p class="muted">Insiden yang wajib dilaporkan ke Disnaker (Permenaker 03/MEN/1998) dan BPJS Ketenagakerjaan (Tahap I dan II) dalam 2 x 24 jam. Peraturan dapat berubah; periksa ulang secara berkala.</p></div>
  <div class="head-acts"><a class="btn" href="lapor_eksternal.php<?= $only ? '?all=1' : '' ?>"><?= $only ? 'Tampilkan semua' : 'Hanya yang belum dilaporkan' ?></a></div></div>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="card"><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Insiden</th><th>Kejadian</th><th>Korban</th><th>Disnaker</th><th>BPJS Tahap I</th><th>BPJS Tahap II</th></tr></thead><tbody>
<?php if (!$list): ?><tr><td colspan="6" class="empty"><?= $only ? 'Tidak ada laporan eksternal yang belum dicatat.' : 'Belum ada insiden yang wajib dilaporkan.' ?></td></tr><?php endif ?>
<?php foreach ($list as $o): $i = $o['inc']; ?>
  <tr><td><a class="lnk mono" href="record_view.php?e=incident&amp;id=<?= (int)$i['id'] ?>#lapor-eksternal"><?= e($i['code']) ?></a><small class="muted" style="display:block"><?= badge($i['category']) ?></small></td>
    <td><?= e(fdate($i['incident_date'])) ?><small class="muted" style="display:block"><?= trim((string)$i['incident_time']) !== '' ? e(substr((string)$i['incident_time'], 0, 5)) : 'jam belum diisi' ?></small></td>
    <td><?= e($i['person_name'] ?: '—') ?></td>
    <?php foreach (['Disnaker', 'BPJS Tahap I', 'BPJS Tahap II'] as $a): $x = $o['rows'][$a] ?? null; ?>
      <td><?php if (!$x): ?><span class="muted">—</span><?php else: ?>
        <span class="badge b-<?= e($x['st']['tone']) ?>"<?= ($x['st']['open'] && $x['req']['deadline']) ? ' data-ext-deadline="' . (int)$x['req']['deadline'] . '"' : '' ?>><?= e($x['st']['label']) ?></span>
        <?php if ($x['rep']): ?><small class="muted" style="display:block">No. <?= e($x['rep']['report_no']) ?></small><?php endif ?><?php endif ?></td>
    <?php endforeach ?></tr>
<?php endforeach ?></tbody></table></div></div>
<script>(function(){function f(s){s=Math.abs(s);var d=Math.floor(s/86400),h=Math.floor(s%86400/3600),m=Math.floor(s%3600/60),p=[];if(d)p.push(d+' hari');if(h||d)p.push(h+' jam');p.push(m+' menit');return p.join(' ');}
function t(){var n=Date.now()/1000;document.querySelectorAll('[data-ext-deadline]').forEach(function(el){var l=parseInt(el.getAttribute('data-ext-deadline'),10)-n;el.textContent=l<0?'TERLAMBAT '+f(l):'Sisa '+f(l);el.className='badge b-'+(l<0||l<43200?'red':(l<86400?'amber':'blue'));});}t();setInterval(t,30000);})();</script>
<?php layout_bottom();
