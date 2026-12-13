/* Pemindai QR Gerbang (BarcodeDetector: Chrome / Edge / Samsung Internet di Android).
 * Hanya menerima QR milik aplikasi ini: .../verify_akses.php?t=<32 hex>.
 * Mode Otomatis (bawaan): QR dipindai -> POST ke gate_scan.php -> check-in / check-out langsung tercatat, kamera tetap menyala untuk orang berikutnya.
 * Mode manual (kotak Otomatis dimatikan) atau GATE_AUTO=0: membuka halaman verifikasi seperti sebelumnya. */
(function () {
  'use strict';
  var box = document.getElementById('scan-box'), vid = document.getElementById('scan-video'), msg = document.getElementById('scan-msg');
  var btn = document.getElementById('scan-start'), fb = document.getElementById('scan-fallback'), res = document.getElementById('scan-result'), chk = document.getElementById('scan-auto');
  if (!btn) return;
  var serverAuto = box.getAttribute('data-auto') === '1', csrf = box.getAttribute('data-csrf') || '';
  if (!serverAuto && chk) { chk.checked = false; chk.disabled = true; }
  else if (chk) { try { if (localStorage.getItem('gate-auto') === '0') chk.checked = false; } catch (e) {} chk.addEventListener('change', function () { try { localStorage.setItem('gate-auto', chk.checked ? '1' : '0'); } catch (e) {} }); }
  var supported = 'BarcodeDetector' in window && navigator.mediaDevices && navigator.mediaDevices.getUserMedia;
  if (!supported) { btn.hidden = true; fb.hidden = false; return; }
  var stream = null, timer = null, det = null, hold = 0, busy = false;

  function parse(text) {
    try {
      var u = new URL(text, location.href), t = u.searchParams.get('t');
      if (u.origin === location.origin && /\/verify_akses\.php$/.test(u.pathname) && /^[a-f0-9]{32}$/.test(t || '')) return t;
    } catch (e) {}
    return null;
  }
  function stop() { clearInterval(timer); if (stream) stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
  function beep(ok) {
    try { if (navigator.vibrate) navigator.vibrate(ok ? 60 : [60, 40, 60]); } catch (e) {}
    try { var a = new (window.AudioContext || window.webkitAudioContext)(), o = a.createOscillator(), g = a.createGain(); o.frequency.value = ok ? 880 : 220; g.gain.value = .08; o.connect(g); g.connect(a.destination); o.start(); setTimeout(function () { o.stop(); a.close(); }, ok ? 120 : 320); } catch (e) {}
  }
  function el(tag, css, text) { var n = document.createElement(tag); if (css) n.style.cssText = css; if (text !== undefined) n.textContent = text; return n; }

  function refreshLists() {   // perbarui daftar hadir & riwayat tanpa memuat ulang halaman (kamera tetap jalan)
    fetch(location.pathname, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) {
      var d = new DOMParser().parseFromString(h, 'text/html');
      ['muster', 'riwayat'].forEach(function (id) { var n = document.getElementById(id), m = d.getElementById(id); if (n && m) n.innerHTML = m.innerHTML; });
    }).catch(function () {});
  }

  function show(j, token) {
    var colors = { green: '#15803d', gray: '#475569', amber: '#b45309', red: '#b91c1c' }, c = colors[j.tone] || colors.red;
    res.hidden = false; res.innerHTML = '';
    var card = el('div', 'border:3px solid ' + c + ';border-radius:12px;overflow:hidden;margin:0 0 10px;background:#fff');
    card.appendChild(el('div', 'background:' + c + ';color:#fff;padding:10px 14px;font-weight:700;font-size:16px', j.title || ''));
    var bd = el('div', 'padding:12px 14px;display:flex;gap:12px;align-items:flex-start');
    if (j.photo) { var im = el('img', 'width:84px;height:110px;object-fit:cover;border-radius:8px;border:1px solid #ccc'); im.src = j.photo; im.alt = 'Foto'; bd.appendChild(im); }
    var tx = el('div', 'min-width:0;flex:1');
    if (j.name) {
      tx.appendChild(el('div', 'font-size:18px;font-weight:700;line-height:1.2', j.name));
      tx.appendChild(el('div', 'font-size:13px;color:#555', (j.kind ? j.kind + ' · ' : '') + (j.company || '—') + (j.detail ? ' · ' + j.detail : '')));
    }
    tx.appendChild(el('div', 'margin-top:6px;font-size:13px', j.message || ''));
    (j.reasons || []).forEach(function (r) { tx.appendChild(el('div', 'font-size:12px;color:#7f1d1d', '• ' + r)); });
    (j.warnings || []).forEach(function (r) { tx.appendChild(el('div', 'font-size:12px;color:#92400e', '• ' + r)); });
    if (j.photo && j.ok && j.action === 'in') tx.appendChild(el('div', 'margin-top:4px;font-size:12px;color:#555', 'Cocokkan wajah dengan foto.'));
    if (j.needs_verify) {
      var v = el('div', 'margin-top:8px;display:flex;gap:8px;flex-wrap:wrap');
      var okb = el('button', 'padding:10px 14px;border:0;border-radius:8px;background:#15803d;color:#fff;font-weight:700', 'Identitas cocok — lanjutkan ' + (j.action === 'in' ? 'check-in' : 'check-out')); okb.type = 'button';
      okb.addEventListener('click', function () { okb.disabled = true; post(token, null, true); });
      var no = el('button', 'padding:10px 14px;border:1px solid #b91c1c;border-radius:8px;background:#fff;color:#b91c1c;font-weight:700', 'Tolak, jangan dicatat'); no.type = 'button';
      no.addEventListener('click', function () { res.hidden = true; res.innerHTML = ''; });
      v.appendChild(okb); v.appendChild(no); tx.appendChild(v);
      tx.appendChild(el('div', 'margin-top:6px;font-size:12px;color:#92400e', 'QR ini sudah otomatis di-flag untuk ditinjau admin.'));
    } else if (j.flagged && j.ok) tx.appendChild(el('div', 'margin-top:4px;font-size:12px;color:#92400e', 'QR ini ber-flag, menunggu keputusan admin.'));
    if (j.can_undo) {
      var u = el('button', 'margin-top:8px;padding:8px 12px;border:1px solid #999;border-radius:8px;background:#fff;font-weight:600', 'Salah? Batalkan');
      u.type = 'button';
      u.addEventListener('click', function () { u.disabled = true; post(token, j.action === 'in' ? 'out' : 'in'); });
      tx.appendChild(u);
    }
    bd.appendChild(tx); card.appendChild(bd); res.appendChild(card);
    res.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }

  function post(token, force, confirm) {
    busy = true; msg.textContent = 'Memproses…';
    var payload = { t: token }; if (force) payload['do'] = force; if (confirm) payload.confirm = 1;
    fetch('gate_scan.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(payload) })
      .then(function (r) { return r.json().catch(function () { return { ok: false, tone: 'red', title: 'GAGAL', message: 'Balasan server tidak terbaca (sesi mungkin berakhir). Muat ulang halaman.' }; }); })
      .then(function (j) {
        if (j.csrf) csrf = j.csrf;
        if (j.reload) { j.message += ' (Halaman dimuat ulang…)'; setTimeout(function () { location.reload(); }, 1500); }
        show(j, token); beep(!!j.ok && !j.needs_verify); if (j.ok || j.needs_verify) refreshLists();
        msg.textContent = 'Arahkan kamera ke QR berikutnya';
      })
      .catch(function () { show({ ok: false, tone: 'red', title: 'TIDAK ADA SINYAL', message: 'Tidak tersambung ke server. Catatan TIDAK tersimpan. Coba lagi atau pakai Mode HP (offline).' }, token); beep(false); })
      .then(function () { busy = false; hold = Date.now() + 2500; });
  }

  function loop() {
    if (vid.readyState < 2 || busy || Date.now() < hold) return;
    det.detect(vid).then(function (codes) {
      for (var i = 0; i < codes.length; i++) {
        var token = parse(codes[i].rawValue);
        if (!token) { msg.textContent = 'QR ini bukan pass / kartu pekerja aplikasi ini.'; continue; }
        if (chk && chk.checked && serverAuto) { hold = Date.now() + 2500; post(token, null); return; }
        stop(); msg.textContent = 'QR dikenali…'; location.href = 'verify_akses.php?t=' + token + '&manual=1'; return;
      }
    }).catch(function () {});
  }
  btn.addEventListener('click', function () {
    btn.disabled = true;
    navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false }).then(function (s) {
      stream = s; vid.srcObject = s; box.hidden = false; btn.hidden = true;
      det = new BarcodeDetector({ formats: ['qr_code'] });
      return vid.play().then(function () { timer = setInterval(loop, 200); });
    }).catch(function (e) {
      btn.disabled = false; fb.hidden = false;
      fb.textContent = (e && e.name === 'NotAllowedError') ? 'Izin kamera ditolak. Izinkan kamera untuk situs ini, atau pakai aplikasi Kamera bawaan HP.' : 'Kamera tidak dapat dibuka. Pakai aplikasi Kamera bawaan HP atau cari manual.';
    });
  });
  window.addEventListener('pagehide', stop);
})();
