<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/inspeksi.php';
require_login();
menu_require('checklist_templates');   // Akses Menu User
insp_require_ready();

$id = (int)($_GET['id'] ?? 0);
$pdo = db();
$s = $pdo->prepare('SELECT * FROM checklist_templates WHERE id = ? AND deleted_at IS NULL'); $s->execute([$id]);
$t = $s->fetch();
if (!$t) { http_response_code(404); exit('Template tidak ditemukan.'); }
$self = 'checklist_view.php?id=' . $id;
$canW = can_write();

// ---------- POST: tambah / ubah / hapus butir, gandakan template
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canW) { http_response_code(403); exit('Akses ditolak'); }
    $do = (string)($_POST['do'] ?? '');
    $q = mb_substr(trim((string)($_POST['question'] ?? '')), 0, 255);
    $c = mb_substr(trim((string)($_POST['criteria'] ?? '')), 0, 255);
    $k = !empty($_POST['critical']) ? 1 : 0;
    if ($do === 'add') {
        if ($q === '') flash('Pertanyaan wajib diisi.', 'red');
        else {
            $max = $pdo->prepare('SELECT COALESCE(MAX(seq),0) FROM checklist_items WHERE template_id = ? AND deleted_at IS NULL'); $max->execute([$id]);
            $pdo->prepare('INSERT INTO checklist_items (template_id, seq, question, criteria, critical) VALUES (?,?,?,?,?)')
                ->execute([$id, (int)$max->fetchColumn() + 1, $q, $c !== '' ? $c : null, $k]);
            audit_log('update', 'checklist_templates', $id, audit_code_of('checklist_templates', $id), 'Butir checklist ditambahkan',
                ['item' => ['label' => 'Butir', 'new' => mb_strimwidth($q, 0, 200, '…') . ($k ? ' [KRITIS]' : '')]]);
            flash('Butir ditambahkan.');
        }
    } elseif ($do === 'update') {
        if ($q === '') flash('Pertanyaan wajib diisi.', 'red');
        else {
            $iid = (int)($_POST['item_id'] ?? 0);
            $o = $pdo->prepare('SELECT seq, question, criteria, critical FROM checklist_items WHERE id = ? AND template_id = ? AND deleted_at IS NULL'); $o->execute([$iid, $id]);
            $oldItem = $o->fetch();
            $pdo->prepare('UPDATE checklist_items SET seq = ?, question = ?, criteria = ?, critical = ? WHERE id = ? AND template_id = ? AND deleted_at IS NULL')
                ->execute([max(1, (int)($_POST['seq'] ?? 1)), $q, $c !== '' ? $c : null, $k, $iid, $id]);
            if ($oldItem) {
                $new = ['seq' => max(1, (int)($_POST['seq'] ?? 1)), 'question' => $q, 'criteria' => $c !== '' ? $c : null, 'critical' => $k];
                $lab = ['seq' => 'Urutan', 'question' => 'Pertanyaan', 'criteria' => 'Kriteria', 'critical' => 'Kritis (0/1)'];
                $ch = [];
                foreach ($new as $f => $v) if ((string)($oldItem[$f] ?? '') !== (string)($v ?? '')) $ch[$f] = ['label' => 'Butir #' . $oldItem['seq'] . ' - ' . $lab[$f], 'old' => (string)$oldItem[$f] === '' ? null : mb_strimwidth((string)$oldItem[$f], 0, 300, '…'), 'new' => ($v === null || $v === '') ? null : mb_strimwidth((string)$v, 0, 300, '…')];
                if ($ch) audit_log('update', 'checklist_templates', $id, audit_code_of('checklist_templates', $id), 'Butir checklist diubah', $ch);
            }
            flash('Butir diperbarui.');
        }
    } elseif ($do === 'delete') {
        if (!can_delete()) { http_response_code(403); exit('Akses ditolak'); }
        $iid = (int)($_POST['item_id'] ?? 0);
        $o = $pdo->prepare('SELECT seq, question FROM checklist_items WHERE id = ? AND template_id = ? AND deleted_at IS NULL'); $o->execute([$iid, $id]);
        $oldItem = $o->fetch();
        if ($oldItem) {
            [$delAt, $delBy] = audit_del_params();
            $pdo->prepare('UPDATE checklist_items SET deleted_at = ?, deleted_by = ? WHERE id = ? AND template_id = ? AND deleted_at IS NULL')->execute([$delAt, $delBy, $iid, $id]);
            audit_log('update', 'checklist_templates', $id, audit_code_of('checklist_templates', $id), 'Butir checklist dihapus (dapat dipulihkan dari Data Terhapus)',
                ['item' => ['label' => 'Butir #' . $oldItem['seq'], 'old' => mb_strimwidth((string)$oldItem['question'], 0, 200, '…')]]);
        }
        flash('Butir dihapus. Butir masih tersimpan dan dapat dipulihkan dari menu Data Terhapus.');
    } elseif ($do === 'duplicate') {
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO checklist_templates (name, equipment_type, frequency_days, description, status) VALUES (?,?,?,?,?)')
                ->execute([mb_substr('Salinan ' . $t['name'], 0, 190), $t['equipment_type'], $t['frequency_days'], $t['description'], 'Nonaktif']);
            $nid = (int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE checklist_templates SET code = ? WHERE id = ?')->execute([sprintf('CL-%s-%04d', date('Y'), $nid), $nid]);
            $pdo->prepare('INSERT INTO checklist_items (template_id, seq, question, criteria, critical) SELECT ?, seq, question, criteria, critical FROM checklist_items WHERE template_id = ? AND deleted_at IS NULL')->execute([$nid, $id]);
            $pdo->commit();
            audit_log('create', 'checklist_templates', $nid, sprintf('CL-%s-%04d', date('Y'), $nid), 'Template digandakan dari ' . ($t['code'] ?? ('#' . $id)));
            flash('Template digandakan (status Nonaktif). Ubah lalu aktifkan bila sudah siap.');
            header('Location: checklist_view.php?id=' . $nid); exit;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); flash('Gagal menggandakan template: ' . $e->getMessage(), 'red'); }
    }
    header('Location: ' . $self); exit;
}

$s = $pdo->prepare('SELECT * FROM checklist_items WHERE template_id = ? AND deleted_at IS NULL ORDER BY seq, id'); $s->execute([$id]);
$items = $s->fetchAll();
$s = $pdo->prepare('SELECT COUNT(*) FROM asset_inspections WHERE template_id = ? AND deleted_at IS NULL'); $s->execute([$id]);
$used = (int)$s->fetchColumn();
$crit = count(array_filter($items, fn($i) => $i['critical']));

layout_top('Template Checklist', 'checklist_templates');
$fl = flash();
?>
<?php if ($fl): ?><div class="alert <?= $fl[1] === 'ok' ? 'green' : 'red' ?>"><?= e($fl[0]) ?></div><?php endif ?>
<div class="page-head">
  <div><p class="mono eyebrow">INSPEKSI &amp; KEPATUHAN · TEMPLATE CHECKLIST</p>
    <h1><?= e($t['name']) ?></h1>
    <p class="muted"><?= e($t['code']) ?> · tipe aset <?= e($t['equipment_type'] ?: 'bebas') ?> · setiap <?= (int)$t['frequency_days'] ?> hari · <?= badge($t['status']) ?></p></div>
  <div class="head-acts">
    <a class="btn" href="module.php?m=checklist_templates"><?= icon('back', 15) ?> Kembali</a>
    <?php if ($canW): ?>
      <a class="btn" href="module.php?m=checklist_templates&a=edit&id=<?= $id ?>"><?= icon('edit', 15) ?> Ubah template</a>
      <form method="post" style="display:inline"><input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="duplicate"><button class="btn"><?= icon('copy', 15) ?> Gandakan</button></form>
    <?php endif ?>
  </div>
</div>

<section class="card pad">
  <h3>Butir pemeriksaan <span class="muted pcount-h"><?= count($items) ?> butir · <?= $crit ?> kritis</span></h3>
  <div class="alert amber-note">Perubahan hanya berlaku untuk inspeksi yang dibuat setelahnya. Inspeksi yang sudah berjalan memakai salinan butir saat dibuat<?= $used ? ' (' . $used . ' inspeksi memakai template ini)' : '' ?>. Butir <b>kritis</b> yang tidak sesuai membuat aset berstatus Rusak dan CAPA bertarget <?= INSP_DUE_CRITICAL ?> hari.</div>
  <?php if (!$items): ?><p class="muted">Belum ada butir. Tambahkan butir pertama di bawah.</p><?php endif ?>
  <div class="ck-list">
  <?php foreach ($items as $i): ?>
    <?php if ($canW): ?>
    <form method="post" class="ck-edit">
      <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="item_id" value="<?= (int)$i['id'] ?>">
      <input type="number" name="seq" value="<?= (int)$i['seq'] ?>" min="1" class="ck-seq" title="Urutan">
      <input type="text" name="question" value="<?= e($i['question']) ?>" maxlength="255" required placeholder="Pertanyaan">
      <input type="text" name="criteria" value="<?= e($i['criteria'] ?? '') ?>" maxlength="255" placeholder="Kriteria sesuai">
      <label class="ck-crit"><input type="checkbox" name="critical" value="1"<?= $i['critical'] ? ' checked' : '' ?>> Kritis</label>
      <button class="btn sm" name="do" value="update">Simpan</button>
      <?php if (can_delete()): ?><button class="btn sm" name="do" value="delete" onclick="return confirm('Hapus butir ini?')">Hapus</button><?php endif ?>
    </form>
    <?php else: ?>
    <div class="ck-row"><div class="ck-q"><span class="ck-no"><?= (int)$i['seq'] ?></span><?= e($i['question']) ?> <?= $i['critical'] ? '<span class="badge b-red">Kritis</span>' : '' ?><small><?= e($i['criteria'] ?? '') ?></small></div></div>
    <?php endif ?>
  <?php endforeach ?>
  </div>
</section>

<?php if ($canW): ?>
<section class="card pad no-print">
  <h3>Tambah butir</h3>
  <form method="post" class="ck-edit" style="margin-top:12px">
    <input type="hidden" name="_csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="add">
    <input type="text" name="question" maxlength="255" required placeholder="Pertanyaan, mis. Tekanan jarum pada indikator">
    <input type="text" name="criteria" maxlength="255" placeholder="Kriteria sesuai, mis. Jarum di zona hijau">
    <label class="ck-crit"><input type="checkbox" name="critical" value="1"> Kritis</label>
    <button class="btn primary sm"><?= icon('plus', 14) ?> Tambah</button>
  </form>
</section>
<?php endif ?>
<?php layout_bottom();
