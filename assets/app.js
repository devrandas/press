// Tutup alert otomatis
document.querySelectorAll('.alert.green').forEach(a => setTimeout(() => { a.style.opacity = 0; setTimeout(() => a.remove(), 300); }, 3500));
// Tutup menu mobile saat link diklik
document.querySelectorAll('.sidebar nav a').forEach(a => a.addEventListener('click', () => document.body.classList.remove('nav-open')));

// Inspeksi aset: tandai baris checklist saat jawaban dipilih
document.querySelectorAll('.ck-row input[type=radio]').forEach(r => r.addEventListener('change', () => {
  const row = r.closest('.ck-row'); row.classList.remove('pass', 'fail');
  if (r.value === 'Sesuai') row.classList.add('pass'); else if (r.value === 'Tidak Sesuai') row.classList.add('fail');
}));

// Kelompok textarea (JSA & HIRA): tambah, hapus, urutkan; nama field g[i][kolom] dinomori ulang
document.querySelectorAll('[data-grp]').forEach(box => {
  const list = box.querySelector('.grp-list'), tpl = box.querySelector('.grp-tpl');
  const renumber = () => {
    const items = list.querySelectorAll('.grp-item');
    items.forEach((it, i) => {
      it.querySelector('.grp-no').textContent = i + 1;
      it.querySelectorAll('textarea[data-k]').forEach(t => { t.name = 'g[' + i + '][' + t.dataset.k + ']'; });
      it.querySelector('.grp-del').disabled = items.length < 2;
    });
  };
  box.querySelector('.grp-add').addEventListener('click', () => {
    list.appendChild(tpl.content.cloneNode(true)); renumber();
    const t = list.querySelector('.grp-item:last-child textarea'); if (t) t.focus();
  });
  box.addEventListener('click', ev => {
    const b = ev.target.closest('button'); const it = b && b.closest('.grp-item'); if (!it) return;
    if (b.classList.contains('grp-del')) {
      const filled = [...it.querySelectorAll('textarea')].some(t => t.value.trim());
      if (list.querySelectorAll('.grp-item').length > 1 && (!filled || confirm('Hapus kelompok ini?'))) { it.remove(); renumber(); }
    } else if (b.classList.contains('grp-up') && it.previousElementSibling) { list.insertBefore(it, it.previousElementSibling); renumber(); }
    else if (b.classList.contains('grp-down') && it.nextElementSibling) { list.insertBefore(it.nextElementSibling, it); renumber(); }
  });
  renumber();
});

// Menu samping: posisi gulung tetap saat pindah halaman (tidak kembali ke atas)
(() => {
  const nav = document.querySelector('.sidebar nav'); if (!nav) return;
  const K = 'qhses-nav-scroll';
  let y = null; try { y = sessionStorage.getItem(K); } catch (e) {}
  if (y !== null && !isNaN(+y)) nav.scrollTop = +y;
  else {   // kunjungan pertama: tampilkan menu aktif di tengah daftar
    const on = nav.querySelector('a.on');
    if (on) nav.scrollTop = on.getBoundingClientRect().top - nav.getBoundingClientRect().top + nav.scrollTop - (nav.clientHeight - on.offsetHeight) / 2;
  }
  const save = () => { try { sessionStorage.setItem(K, String(nav.scrollTop)); } catch (e) {} };
  nav.addEventListener('scroll', save, { passive: true });
  addEventListener('pagehide', save);
})();
