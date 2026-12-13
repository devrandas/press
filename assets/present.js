/* Mode presentasi Laporan Direksi: satu bagian per layar. Panah / PageUp / PageDown / spasi untuk berpindah, Esc keluar. */
(function () {
  var start = document.getElementById('pres-start'), bar = document.getElementById('pres-bar');
  if (!start || !bar) return;
  var secs = [], i = 0, on = false;
  function show() {
    secs.forEach(function (s, k) { s.classList.toggle('cur', k === i); });
    document.getElementById('pres-pos').textContent = (i + 1) + ' / ' + secs.length + ' · ' + (secs[i].getAttribute('data-title') || '');
    window.scrollTo(0, 0);
  }
  function go(d) { i = Math.max(0, Math.min(secs.length - 1, i + d)); show(); }
  function enter() {
    secs = Array.prototype.slice.call(document.querySelectorAll('#rp .rp-sec'));
    if (!secs.length) return;
    on = true; i = 0; document.body.classList.add('pres'); bar.hidden = false; show();
    var el = document.documentElement; if (el.requestFullscreen) el.requestFullscreen().catch(function () {});
  }
  function leave() {
    if (!on) return; on = false; document.body.classList.remove('pres'); bar.hidden = true;
    secs.forEach(function (s) { s.classList.remove('cur'); });
    if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(function () {});
  }
  start.addEventListener('click', enter);
  document.getElementById('pres-next').addEventListener('click', function () { go(1); });
  document.getElementById('pres-prev').addEventListener('click', function () { go(-1); });
  document.getElementById('pres-exit').addEventListener('click', leave);
  document.addEventListener('keydown', function (e) {
    if (!on) return;
    if (e.key === 'ArrowRight' || e.key === 'PageDown' || e.key === ' ') { e.preventDefault(); go(1); }
    else if (e.key === 'ArrowLeft' || e.key === 'PageUp') { e.preventDefault(); go(-1); }
    else if (e.key === 'Escape') leave();
  });
  document.addEventListener('fullscreenchange', function () { if (on && !document.fullscreenElement) leave(); });
})();
