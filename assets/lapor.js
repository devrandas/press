/* Form lapor near miss: foto dikompres di HP (maks. 1600 px JPEG) lalu DISIMPAN DULU ke antrean IndexedDB,
 * baru dikirim. Jadi laporan tidak hilang walau sinyal putus, tab ditutup, atau HP kehabisan baterai saat mengunggah.
 * Pengiriman ulang aman: server memakai UUID laporan untuk mencegah laporan ganda. */
(function () {
  'use strict';
  var MAX_PHOTOS = 10, MAX_SIDE = 1600, QUALITY = 0.8;
  var f = document.getElementById('f'); if (!f) return;
  var photos = [];                     // {name, blob, url}
  var $ = function (id) { return document.getElementById(id); };
  var uuid = newUuid(), busy = false;

  function newUuid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    var b = crypto.getRandomValues(new Uint8Array(16)); b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
    var h = Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
    return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
  }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function now() { var d = new Date(); return { date: d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()), time: pad(d.getHours()) + ':' + pad(d.getMinutes()) }; }
  var t0 = now(); $('date').value = t0.date; $('date').max = t0.date; $('time').value = t0.time;

  // ---------------------------------------------------------------- foto
  function decode(file) {
    if (window.createImageBitmap) return createImageBitmap(file, { imageOrientation: 'from-image' }).catch(function () { return viaImg(file); });
    return viaImg(file);
  }
  function viaImg(file) {
    return new Promise(function (res, rej) {
      var u = URL.createObjectURL(file), im = new Image();
      im.onload = function () { URL.revokeObjectURL(u); res(im); };
      im.onerror = function () { URL.revokeObjectURL(u); rej(new Error('format foto tidak didukung')); };
      im.src = u;
    });
  }
  function shrink(file) {
    return decode(file).then(function (img) {
      var w = img.width || img.naturalWidth, h = img.height || img.naturalHeight, k = Math.min(1, MAX_SIDE / Math.max(w, h));
      var c = document.createElement('canvas'); c.width = Math.round(w * k); c.height = Math.round(h * k);
      var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
      if (img.close) img.close();
      return new Promise(function (res, rej) { c.toBlob(function (b) { b ? res(b) : rej(new Error('gagal memproses foto')); }, 'image/jpeg', QUALITY); });
    });
  }
  function addFiles(list) {
    var files = Array.prototype.slice.call(list || []);
    var room = MAX_PHOTOS - photos.length;
    if (files.length > room) setErr('photos', 'Maksimal ' + MAX_PHOTOS + ' foto.');
    files.slice(0, Math.max(0, room)).reduce(function (p, file) {
      return p.then(function () {
        return shrink(file).then(function (blob) {
          photos.push({ name: 'foto-' + Date.now() + '-' + photos.length + '.jpg', blob: blob, url: URL.createObjectURL(blob) });
          renderThumbs();
        }).catch(function (e) { setErr('photos', (file.name || 'Foto') + ': ' + e.message); });
      });
    }, Promise.resolve());
  }
  function renderThumbs() {
    var box = $('thumbs'); box.innerHTML = '';
    photos.forEach(function (p, i) {
      var d = document.createElement('div'); d.className = 'm-thumb';
      var im = document.createElement('img'); im.src = p.url; im.alt = 'Foto ' + (i + 1);
      var x = document.createElement('button'); x.type = 'button'; x.setAttribute('aria-label', 'Hapus foto ' + (i + 1)); x.textContent = '×';
      x.onclick = function () { URL.revokeObjectURL(p.url); photos.splice(i, 1); renderThumbs(); };
      d.appendChild(im); d.appendChild(x); box.appendChild(d);
    });
    if (photos.length) setErr('photos', '');
  }
  ['cam', 'gal'].forEach(function (id) { $(id).addEventListener('change', function (e) { addFiles(e.target.files); e.target.value = ''; }); });

  // ---------------------------------------------------------------- validasi & kirim
  var fieldIds = ['photos', 'description', 'location'];
  function setErr(k, msg) {
    var e = $('e-' + k), g = $('g-' + k); if (e) e.textContent = msg || ''; if (g) g.classList.toggle('bad', !!msg);
  }
  function validate() {
    var ok = true; fieldIds.forEach(function (k) { setErr(k, ''); });
    if (!photos.length) { setErr('photos', 'Tambahkan minimal satu foto.'); ok = false; }
    if ($('description').value.trim().length < 10) { setErr('description', 'Ceritakan apa yang hampir terjadi (minimal 10 karakter).'); ok = false; }
    if (!$('location').value.trim()) { setErr('location', 'Lokasi wajib diisi.'); ok = false; }
    if (!ok) { var first = f.querySelector('.bad'); if (first) first.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    return ok;
  }
  function fields() {
    var o = {}; ['description', 'location', 'severity', 'date', 'time', 'department_id', 'immediate_action', 'lat', 'lng', 'acc', 'geo_src', 'reporter_name', 'reporter_phone', 'website'].forEach(function (n) {
      var el = f.elements[n]; if (!el) return;
      if (n === 'severity') { var c = f.querySelector('input[name=severity]:checked'); o[n] = c ? c.value : 'Rendah'; } else o[n] = el.value;
    });
    var eq = f.elements.equipment_id; if (eq && eq.value) o.equipment_id = eq.value;
    return o;
  }
  function showDone(kind, title, text) {
    f.hidden = true; var d = $('done'); d.hidden = false; d.dataset.kind = kind;
    $('done-h').textContent = title; $('done-p').textContent = text; window.scrollTo(0, 0);
  }
  function setBusy(b, label) { busy = b; var s = $('send'); s.disabled = b; s.lastChild.textContent = ' ' + (label || 'Kirim laporan'); }

  f.addEventListener('submit', function (ev) {
    ev.preventDefault(); if (busy) return;
    $('e-form').textContent = '';
    if (!validate()) return;
    setBusy(true, 'Menyimpan…');
    var rec = { uuid: uuid, fields: fields(), photos: photos.map(function (p) { return { name: p.name, blob: p.blob }; }) };
    QField.enqueue(rec).then(function () {
      setBusy(true, 'Mengirim…');
      var settled = false;
      function onSent(e) { if (e.detail.uuid !== uuid) return; settled = true; cleanup(); finish('sent', e.detail); }
      function onRej(e) { if (e.detail.uuid !== uuid) return; settled = true; cleanup(); QField.remove(uuid); setBusy(false); $('e-form').textContent = e.detail.error + ' Perbaiki isian lalu kirim lagi.'; uuid = newUuid(); }
      function cleanup() { document.removeEventListener('qfield:sent', onSent); document.removeEventListener('qfield:rejected', onRej); }
      document.addEventListener('qfield:sent', onSent); document.addEventListener('qfield:rejected', onRej);
      return QField.flush().then(function () {
        if (settled) return;
        cleanup();
        finish(QField.state.login ? 'login' : 'queued');
      });
    }).catch(function (e) {
      setBusy(false); $('e-form').textContent = 'Tidak dapat menyimpan laporan di HP: ' + (e && e.message ? e.message : 'penyimpanan penuh atau diblokir') + '. Coba lagi atau kosongkan ruang penyimpanan.';
    });
  });
  function finish(kind, d) {
    stopGeo();
    photos.forEach(function (p) { URL.revokeObjectURL(p.url); }); photos = [];
    if (kind === 'sent') showDone('ok', 'Laporan terkirim', 'Nomor laporan ' + (d && d.code ? d.code : '') + '. Terima kasih sudah melapor; tim HSE akan menindaklanjuti.');
    else if (kind === 'login') showDone('wait', 'Tersimpan di HP', 'Sesi Anda berakhir sehingga laporan belum terkirim. Masuk kembali; laporan akan terkirim otomatis.');
    else showDone('wait', 'Tersimpan di HP', 'Belum ada sinyal yang cukup. Laporan akan terkirim otomatis saat sinyal kembali (buka aplikasi ini lagi bila perlu).');
  }
  ['description', 'location'].forEach(function (k) { $(k).addEventListener('input', function () { setErr(k, ''); }); });

  // ---------------------------------------------------------------- GPS + Google Maps
  // Koordinat diambil otomatis saat form dibuka (akurasi terbaik selama ±12 detik), disimpan di kolom tersembunyi
  // lat / lng / acc / geo_src, dan ikut terkirim (juga lewat antrean offline). Peta Google hanya tampilan:
  // tanpa kunci API = pratinjau embed; dengan GMAPS_API_KEY = peta interaktif (pin bisa digeser / peta diketuk).
  var gKey = f.getAttribute('data-gmaps-key') || '';
  var geo = null, map = null, marker = null, gmReady = null, watchId = null, watchTimer = null;

  function geoUi(state, text) { var s = $('geo-status'); s.dataset.state = state; $('geo-text').textContent = text; }
  function fmt(v) { return v.toFixed(6); }
  function setHidden(lat, lng, acc, src) {
    $('lat').value = lat.toFixed(7); $('lng').value = lng.toFixed(7); $('acc').value = acc == null ? '' : Math.round(acc); $('geo_src').value = src;
  }
  function stopGeo() {
    if (watchId !== null && navigator.geolocation) navigator.geolocation.clearWatch(watchId);
    watchId = null; if (watchTimer) { clearTimeout(watchTimer); watchTimer = null; }
  }
  function applyGeo(lat, lng, acc, src) {
    geo = { lat: lat, lng: lng, acc: acc, src: src };
    setHidden(lat, lng, acc, src);
    var a = $('geo-open'); a.href = 'https://www.google.com/maps?q=' + lat.toFixed(7) + ',' + lng.toFixed(7); a.hidden = false;
    var weak = src === 'gps' && acc != null && acc > 100;
    geoUi(weak ? 'weak' : 'ok', (src === 'manual' ? 'Titik dipilih manual: ' : 'Lokasi tersimpan: ') + fmt(lat) + ', ' + fmt(lng) + (acc != null ? ' (±' + Math.round(acc) + ' m)' : '') + (weak ? '. Akurasi rendah; coba di tempat terbuka lalu ambil ulang.' : ''));
    $('geo-hint').textContent = gKey ? 'Geser pin atau ketuk peta untuk mengoreksi titik.' : '';
    showMap();
  }
  function showEmbed() {
    var box = $('geo-map'); box.hidden = false;
    var src = 'https://www.google.com/maps?q=' + geo.lat.toFixed(7) + ',' + geo.lng.toFixed(7) + '&z=18&output=embed';
    var fr = box.querySelector('iframe');
    if (!fr) { box.innerHTML = ''; fr = document.createElement('iframe'); fr.title = 'Peta lokasi'; fr.loading = 'lazy'; fr.referrerPolicy = 'no-referrer-when-downgrade'; box.appendChild(fr); }
    if (fr.getAttribute('src') !== src) fr.src = src;
  }
  function loadGmaps() {
    if (window.google && google.maps) return Promise.resolve();
    if (gmReady) return gmReady;
    gmReady = new Promise(function (res, rej) {
      window.__gmInit = res;
      var s = document.createElement('script');
      s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(gKey) + '&callback=__gmInit'; s.async = true;
      s.onerror = function () { gmReady = null; rej(new Error('maps')); };
      document.head.appendChild(s);
    });
    return gmReady;
  }
  function showMap() {
    if (!gKey) { showEmbed(); return; }
    var box = $('geo-map'); box.hidden = false;
    loadGmaps().then(function () {
      var pos = { lat: geo.lat, lng: geo.lng };
      if (!map) {
        box.innerHTML = '';
        map = new google.maps.Map(box, { center: pos, zoom: 18, mapTypeId: 'hybrid', streetViewControl: false, fullscreenControl: false, gestureHandling: 'greedy' });
        marker = new google.maps.Marker({ position: pos, map: map, draggable: true });
        marker.addListener('dragend', function () { var p = marker.getPosition(); applyGeo(p.lat(), p.lng(), null, 'manual'); });
        map.addListener('click', function (e) { marker.setPosition(e.latLng); applyGeo(e.latLng.lat(), e.latLng.lng(), null, 'manual'); });
      } else { map.setCenter(pos); marker.setPosition(pos); }
    }).catch(showEmbed);
  }
  function startGeo() {
    stopGeo();
    if (!navigator.geolocation) { geoUi('err', 'Perangkat ini tidak mendukung GPS. Laporan tetap bisa dikirim tanpa koordinat.'); return; }
    if (window.isSecureContext === false) { geoUi('err', 'GPS hanya berfungsi lewat HTTPS. Buka aplikasi lewat alamat https:// (minta admin memasang HTTPS).'); return; }
    geoUi('wait', 'Mengambil lokasi GPS…');
    var best = null;
    function done() {
      stopGeo();
      if (best) applyGeo(best.lat, best.lng, best.acc, 'gps');
      else geoUi('err', 'Sinyal GPS belum didapat. Pindah ke tempat terbuka lalu tekan “Ambil ulang lokasi”. Laporan tetap bisa dikirim.');
    }
    watchId = navigator.geolocation.watchPosition(function (p) {
      var c = p.coords;
      if (!best || c.accuracy < best.acc) { best = { lat: c.latitude, lng: c.longitude, acc: c.accuracy }; setHidden(best.lat, best.lng, best.acc, 'gps'); }
      geoUi('wait', 'Mencari sinyal terbaik… ±' + Math.round(best.acc) + ' m');
      if (best.acc <= 20) done();
    }, function (err) {
      if (best) { done(); return; }
      stopGeo();
      var m = { 1: 'Izin lokasi ditolak. Aktifkan izin lokasi untuk situs ini di pengaturan browser, lalu tekan “Ambil ulang lokasi”.', 2: 'Lokasi tidak tersedia (sinyal GPS lemah atau GPS dimatikan).', 3: 'Waktu habis saat mengambil lokasi.' };
      geoUi('err', (m[err.code] || 'Lokasi tidak dapat diambil.') + ' Laporan tetap bisa dikirim.');
    }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
    watchTimer = setTimeout(done, 12000);
  }
  $('geo-retry').addEventListener('click', startGeo);
  startGeo();
})();
