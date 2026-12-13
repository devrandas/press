/* Pemindai QR di dalam aplikasi memakai BarcodeDetector (Chrome / Edge / Samsung Internet di Android).
 * Browser tanpa BarcodeDetector (mis. Safari iOS): pengguna memakai kamera bawaan HP atau mengetik kode aset. */
(function () {
  'use strict';
  var box = document.getElementById('scan-box'), vid = document.getElementById('scan-video'), msg = document.getElementById('scan-msg');
  var btn = document.getElementById('scan-start'), fb = document.getElementById('scan-fallback');
  if (!btn) return;
  var supported = 'BarcodeDetector' in window && navigator.mediaDevices && navigator.mediaDevices.getUserMedia;
  if (!supported) { btn.hidden = true; fb.hidden = false; return; }
  var stream = null, timer = null, det = null;

  // hanya terima QR milik aplikasi ini: .../scan.php?t=<32 hex>
  function target(text) {
    try { var u = new URL(text, location.href); var t = u.searchParams.get('t');
      if (u.origin === location.origin && /\/scan\.php$/.test(u.pathname) && /^[a-f0-9]{32}$/.test(t || '')) return 'scan.php?t=' + t; } catch (e) {}
    return null;
  }
  function stop() { clearInterval(timer); if (stream) stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
  function loop() {
    if (vid.readyState < 2) return;
    det.detect(vid).then(function (codes) {
      for (var i = 0; i < codes.length; i++) {
        var go = target(codes[i].rawValue);
        if (go) { stop(); msg.textContent = 'Aset ditemukan…'; location.href = go; return; }
        msg.textContent = 'QR ini bukan label aset QHSES.';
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
      fb.textContent = (e && e.name === 'NotAllowedError') ? 'Izin kamera ditolak. Izinkan kamera untuk situs ini, atau pakai aplikasi Kamera bawaan HP.' : 'Kamera tidak dapat dibuka. Pakai aplikasi Kamera bawaan HP atau ketik kode aset.';
    });
  });
  window.addEventListener('pagehide', stop);
})();
