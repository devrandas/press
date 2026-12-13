/* Gerbang HP: pindai QR, check-in / check-out, daftar offline (IndexedDB 'qhses-gate'), antrean & sinkron.
 * Keputusan boleh/tidak masuk selalu dari server bila online; bila offline dari daftar di HP (lihat gate_core.js). */
(function () {
  'use strict';
  var C = window.QGateCore, root = document.getElementById('gh');
  if (!C || !root) return;
  var UID = parseInt(root.getAttribute('data-uid'), 10), ENABLED = root.getAttribute('data-offline') === '1';
  var DB = 'qhses-gate', $ = function (id) { return document.getElementById(id); };
  var meta = null, people = [], queue = [], lastSync = null, busy = false;
  var AUTO_SERVER = root.getAttribute('data-auto') !== '0', lastAuto = {};
  function autoOn() { var c = $('gh-auto'); return AUTO_SERVER && c && c.checked; }

  // ---------------------------------------------------------------- IndexedDB
  function openDb() {
    return new Promise(function (res, rej) {
      var r = indexedDB.open(DB, 1);
      r.onupgradeneeded = function () {
        var d = r.result;
        if (!d.objectStoreNames.contains('people')) d.createObjectStore('people', { keyPath: 'k' }).createIndex('h', 'h');
        if (!d.objectStoreNames.contains('queue')) d.createObjectStore('queue', { keyPath: 'uuid' });
        if (!d.objectStoreNames.contains('meta')) d.createObjectStore('meta', { keyPath: 'key' });
      };
      r.onsuccess = function () { res(r.result); }; r.onerror = function () { rej(r.error); };
    });
  }
  function tx(stores, mode, fn) {
    return openDb().then(function (db) {
      return new Promise(function (res, rej) {
        var t = db.transaction(stores, mode), out = fn(t);
        t.oncomplete = function () { db.close(); res(out && out.result !== undefined ? out.result : undefined); };
        t.onerror = t.onabort = function () { db.close(); rej(t.error); };
      });
    });
  }
  var idb = {
    all: function (s) { return tx([s], 'readonly', function (t) { return t.objectStore(s).getAll(); }); },
    put: function (s, v) { return tx([s], 'readwrite', function (t) { return t.objectStore(s).put(v); }); },
    del: function (s, k) { return tx([s], 'readwrite', function (t) { return t.objectStore(s).delete(k); }); },
    byHash: function (h) { return tx(['people'], 'readonly', function (t) { return t.objectStore('people').index('h').get(h); }); },
    replacePeople: function (list, m) {
      return tx(['people', 'meta'], 'readwrite', function (t) {
        var s = t.objectStore('people'); s.clear(); list.forEach(function (p) { s.put(p); }); t.objectStore('meta').put({ key: 'roster', v: m });
      });
    },
    purgeRoster: function () { return tx(['people', 'meta'], 'readwrite', function (t) { t.objectStore('people').clear(); t.objectStore('meta').clear(); }); }
  };
  var store = {
    listQueue: function () { return idb.all('queue'); },
    removeQueue: function (u) { return idb.del('queue', u); },
    putQueue: function (e) { return idb.put('queue', e); },
    applyState: function (type, id, st) {
      return tx(['people'], 'readwrite', function (t) {
        var s = t.objectStore('people'), g = s.get(type + id);
        g.onsuccess = function () { if (g.result) { g.result.on = st.on; g.result['in'] = st['in']; s.put(g.result); } };
      });
    }
  };

  // ---------------------------------------------------------------- waktu, jaringan
  function offsetMs() { return meta ? meta.offset : 0; }
  function nowMs() { return Date.now() + offsetMs(); }
  function tz() { return meta ? meta.tz : 420; }
  function today() { return C.localDate(nowMs(), tz()); }
  function ageH() { return meta ? (nowMs() - meta.gen * 1000) / 3600000 : Infinity; }
  function tmo(ms) { var c = new AbortController(); setTimeout(function () { c.abort(); }, ms); return c.signal; }
  function http(url, opt, ms) {
    opt = opt || {}; opt.credentials = 'same-origin'; opt.cache = 'no-store'; opt.signal = tmo(ms || 15000);
    return fetch(url, opt).then(function (r) {
      if (r.redirected || /text\/html/.test(r.headers.get('content-type') || '')) return { http: 401, body: { login: true } };   // sesi habis: dialihkan ke halaman login
      return r.json().then(function (b) { return { http: r.status, body: b }; }, function () { return { http: r.status, body: null }; });
    }).catch(function () { return { http: 0, body: null }; });
  }
  var api = {
    ping: function () { return http('gate_api.php?a=ping', {}, 8000); },
    sync: function (evs, csrf) {
      return http('gate_api.php?a=sync', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ events: evs.map(function (e) { return { uuid: e.uuid, type: e.type, id: e.id, action: e.action, ts: e.ts, uid: e.uid }; }) }) }, 30000);
    }
  };
  function sha256hex(s) {
    if (!(window.crypto && crypto.subtle)) return Promise.reject(new Error('nocrypto'));
    return crypto.subtle.digest('SHA-256', new TextEncoder().encode(s)).then(function (b) {
      return Array.prototype.map.call(new Uint8Array(b), function (x) { return (x + 256).toString(16).slice(1); }).join('');
    });
  }

  // ---------------------------------------------------------------- tampilan umum
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; }
  function banner(msg, kind) { var b = $('gh-banner'); if (!msg) { b.hidden = true; return; } b.className = 'gh-banner' + (kind ? ' ' + kind : ''); b.textContent = msg; b.hidden = false; }
  function clock(sec) { return sec ? C.fmtClock(sec * 1000, tz()) : '-'; }
  function stale() { return !meta || ageH() > meta.max_hours; }

  function paintRoster() {
    var box = document.querySelector('.gh-roster'), b = $('gh-roster'), s = $('gh-roster-sub');
    box.classList.remove('old', 'dead');
    if (!meta) { b.textContent = 'Daftar offline: belum diunduh'; s.textContent = 'Hubungkan sinyal lalu tekan Perbarui.'; box.classList.add('dead'); return; }
    var h = ageH();
    b.textContent = 'Daftar offline: ' + meta.count + ' orang · ' + C.fmtClock(meta.gen * 1000, tz());
    if (h > meta.max_hours) { s.textContent = 'Terlalu lama (' + Math.floor(h) + ' jam). Check-in offline ditolak, check-out tetap bisa.'; box.classList.add('dead'); }
    else if (h > 6) { s.textContent = Math.floor(h) + ' jam lalu. Perbarui bila ada sinyal.'; box.classList.add('old'); }
    else s.textContent = 'Terbaru' + (meta.capped ? ' (dibatasi jumlah maksimum)' : '') + '.';
  }
  function paintCounts() {
    var pend = queue.filter(function (e) { return !e.error; }).length;
    $('gh-n-q').textContent = queue.length;
    $('gh-n-on').textContent = C.muster(people, queue, tz()).length;
    return pend;
  }
  async function reload() {
    var m = await idb.all('meta'); meta = (m.filter(function (x) { return x.key === 'roster'; })[0] || {}).v || null;
    people = await idb.all('people'); queue = await idb.all('queue');
    queue.sort(function (a, b) { return a.ts - b.ts; });
    paintRoster(); paintCounts();
    if (!$('tab-muster').hidden) paintMuster(); if (!$('tab-queue').hidden) paintQueue();
  }

  // ---------------------------------------------------------------- daftar offline
  async function refreshRoster(manual) {
    if (!ENABLED) return;
    banner(manual ? 'Mengunduh daftar…' : '');
    var r = await http('gate_api.php?a=snapshot', {}, 30000);
    if (r.http === 401) { banner('Sesi berakhir. Masuk kembali untuk memperbarui daftar.', 'err'); return; }
    if (r.http !== 200 || !r.body || !r.body.ok) { if (manual) banner(r.http === 0 ? 'Tidak ada sinyal. Daftar lama tetap dipakai.' : ((r.body && r.body.error) || 'Gagal mengunduh daftar.'), 'err'); return; }
    var b = r.body;
    await idb.replacePeople(b.people, { gen: b.server_ts, fetched: Date.now(), offset: b.server_ts * 1000 - Date.now(), tz: b.tz, count: b.count, capped: b.capped,
      max_hours: b.max_hours, purge_hours: b.purge_hours });
    await reload();
    banner(manual ? 'Daftar diperbarui: ' + b.count + ' orang.' : '', manual ? 'ok' : '');
  }
  async function purgeIfDead() {
    if (meta && ageH() > meta.purge_hours) { await idb.purgeRoster(); meta = null; people = []; banner('Daftar offline sudah terlalu lama dan dihapus dari HP. Unduh ulang saat ada sinyal.', 'err'); }
  }

  // ---------------------------------------------------------------- sinkron
  async function flush(manual) {
    if (busy) return; busy = true;
    try {
      var s = await C.runSync({ store: store, api: api });
      lastSync = s;
      if (s.status === 'login') banner('Sesi berakhir. Masuk kembali; catatan di HP aman dan akan dikirim setelahnya.', 'err');
      else if (s.status === 'offline') { if (manual) banner('Belum ada sinyal. Catatan tetap tersimpan di HP.', 'err'); }
      else if (s.status === 'retry') banner('Server belum bisa dihubungi. Akan dicoba lagi otomatis.', 'err');
      else {
        var n = s.ok + s.warn + s.dup + s.late + s.skipped;
        if (n || s.rejected) banner('Sinkron: ' + (s.ok + s.warn + s.dup) + ' terkirim' + (s.late + s.skipped ? ', ' + (s.late + s.skipped) + ' dilewati' : '') + (s.rejected ? ', ' + s.rejected + ' ditolak (lihat Antrean)' : '') + (s.msgs.length ? '. ' + s.msgs[0] : '') + '.', s.rejected || s.warn ? '' : 'ok');
        else if (manual) banner('Tidak ada catatan yang perlu dikirim.', 'ok');
        if (n) refreshRoster(false);
      }
    } catch (e) { /* jaringan / IndexedDB: antrean tetap aman */ }
    busy = false; await reload();
  }

  // ---------------------------------------------------------------- hasil pindai / kartu orang
  async function resolveToken(token, hash) {
    if (navigator.onLine !== false) {
      var r = await http('gate_api.php?a=lookup&t=' + token, {}, 3500);
      if (r.http === 200 && r.body && r.body.person) { await idb.put('people', r.body.person); await reload(); return { p: r.body.person, src: 'server' }; }
      if (r.http === 404) return { none: true };
    }
    var p = await idb.byHash(hash);
    return p ? { p: p, src: 'offline' } : { missing: true };
  }
  function presence(p) {
    var s = C.effective(p, queue, tz());
    return s;
  }
  var CRIT_H = parseInt((document.getElementById('gh') || {dataset: {}}).dataset.critHours || '24', 10) || 24;
  function durText(sec) {
    sec = Math.max(0, Math.floor(sec)); var d = Math.floor(sec / 86400), h = Math.floor(sec % 86400 / 3600), m = Math.floor(sec % 3600 / 60), o = [];
    if (d) o.push(d + ' hari'); if (h || d) o.push(h + ' jam'); o.push(m + ' menit'); return o.join(' ');
  }
  function overCrit(p, st) { return p.t === 'w' && st.on && st.inSec && (nowMs() / 1000 - st.inSec) >= CRIT_H * 3600; }
  function showCard(p, src) {
    var box = $('gh-card'), d = C.evalPerson(p, today()), st = presence(p);
    box.hidden = false; box.innerHTML = ''; box.className = 'gh-card ' + d.tone;
    var hd = el('div', 'hd', d.label.toUpperCase()), bd = el('div', 'bd');
    bd.appendChild(el('h2', '', p.n));
    var line = el('div'); line.appendChild(el('span', 'gh-tag', p.t === 'v' ? 'Tamu' : 'Pekerja kontraktor'));
    line.appendChild(document.createTextNode(' ' + (p.co || '') + (p.c ? ' · ' + p.c : ''))); bd.appendChild(line);
    if (p.ar) bd.appendChild(el('div', '', 'Area: ' + p.ar));
    if (d.reasons.length) { var ul = el('ul'); d.reasons.forEach(function (x) { ul.appendChild(el('li', '', x)); }); bd.appendChild(ul); }
    if (d.warnings.length) { var uw = el('ul'); d.warnings.forEach(function (x) { uw.appendChild(el('li', '', x)); }); bd.appendChild(uw); }
    bd.appendChild(el('div', '', st.on ? 'Sedang di lokasi sejak ' + clock(st.inSec) + ' WIB' + (st.pending ? ' (belum tersinkron)' : '') : 'Belum tercatat di lokasi'));
    if (p.t === 'w' && st.on && st.inSec) {
      var el_s = nowMs() / 1000 - st.inSec;
      bd.appendChild(el('div', '', 'Durasi di site: ' + durText(el_s)));
      if (overCrit(p, st)) { var w = el('div', 'src', 'PERHATIAN: durasi di site melebihi ' + CRIT_H + ' jam (kelebihan ' + durText(el_s - CRIT_H * 3600) + '). Periksa dulu; isi keterangan overtime di menu Gerbang.'); w.style.cssText = 'color:#c0392b;font-weight:700'; bd.appendChild(w); window.alert('Durasi di site melebihi ' + CRIT_H + ' jam\nTotal sejak check-in: ' + durText(el_s)); }
    }
    bd.appendChild(el('div', 'src', src === 'server' ? 'Data langsung dari server.' : 'Dari daftar offline (' + (meta ? C.fmtClock(meta.gen * 1000, tz()) : '-') + ').'));
    var act = el('button', 'gh-big ' + (st.on ? 'out' : 'in'), st.on ? 'Check-out' : 'Check-in');
    act.type = 'button';
    var blockIn = !st.on && (!d.ok || (src === 'offline' && stale()));
    if (blockIn) { act.disabled = true; if (d.ok) bd.appendChild(el('div', 'src', 'Daftar offline terlalu lama: sambungkan sinyal dan perbarui sebelum check-in.')); }
    act.addEventListener('click', function () { act.disabled = true; commit(p, st.on ? 'out' : 'in', src); });
    var nx = el('button', 'gh-link', 'Tutup'); nx.type = 'button'; nx.addEventListener('click', function () { box.hidden = true; });
    bd.appendChild(act); bd.appendChild(nx);
    box.appendChild(hd); box.appendChild(bd);
    box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }
  async function commit(p, action, src) {
    var e = C.buildEvent(p, action, nowMs(), UID);
    await idb.put('queue', e);
    $('gh-card').hidden = true; $('gh-q').value = ''; $('gh-results').innerHTML = '';
    await reload();
    banner((action === 'in' ? 'Check-in ' : 'Check-out ') + p.n + ' ' + clock(e.ts) + ' tercatat' + (navigator.onLine === false ? ' di HP (menunggu sinyal).' : '.'), 'ok');
    if (navigator.vibrate) navigator.vibrate(action === 'in' ? 60 : [40, 40, 40]);
    if (navigator.onLine !== false) flush(false);
  }
  /* Mode otomatis: tanpa ketukan tambahan. Check-in hanya bila keputusan boleh masuk; yang ditolak tetap tampil sebagai kartu merah. */
  function showResult(p, action, ts, src) {
    var box = $('gh-card'); box.hidden = false; box.innerHTML = ''; box.className = 'gh-card ' + (action === 'in' ? 'green' : 'gray');
    var hd = el('div', 'hd', (action === 'in' ? 'CHECK-IN BERHASIL' : 'CHECK-OUT BERHASIL') + ' · ' + clock(ts) + ' WIB'), bd = el('div', 'bd'), row = el('div', 'gh-row');
    if (p.ph && navigator.onLine !== false) { var im = el('img', 'gh-ph'); im.src = p.ph; im.alt = 'Foto'; row.appendChild(im); }
    var tx = el('div'); tx.appendChild(el('h2', '', p.n));
    var line = el('div'); line.appendChild(el('span', 'gh-tag', p.t === 'v' ? 'Tamu' : 'Pekerja kontraktor')); line.appendChild(document.createTextNode(' ' + (p.co || '') + (p.c ? ' · ' + p.c : ''))); tx.appendChild(line);
    if (p.ph && action === 'in') tx.appendChild(el('div', 'src', 'Cocokkan wajah dengan foto.'));
    tx.appendChild(el('div', 'src', navigator.onLine === false ? 'Tersimpan di HP, dikirim saat ada sinyal.' : (src === 'server' ? 'Data langsung dari server.' : 'Dari daftar offline.')));
    row.appendChild(tx); bd.appendChild(row);
    var un = el('button', 'gh-link', 'Salah? Batalkan'); un.type = 'button';
    un.addEventListener('click', function () { un.disabled = true; lastAuto[p.t + p.id] = 0; commit(p, action === 'in' ? 'out' : 'in', src); });
    bd.appendChild(un); box.appendChild(hd); box.appendChild(bd);
    box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }
  var DUP_SEC = 120;
  function showVerify(p, action, src, ago, flagged) {
    var box = $('gh-card'); box.hidden = false; box.innerHTML = ''; box.className = 'gh-card amber';
    box.appendChild(el('div', 'hd', 'QR SUDAH DIPINDAI SEBELUMNYA'));
    var bd = el('div', 'bd'); bd.appendChild(el('h2', '', p.n)); bd.appendChild(el('div', '', (p.co || '') + (p.c ? ' · ' + p.c : '')));
    bd.appendChild(el('p', '', (ago !== null ? 'QR ini dipindai ' + ago + ' detik lalu di HP ini. ' : '') + (flagged ? 'QR ini sudah ber-flag dan menunggu keputusan admin. ' : '') + 'Verifikasi ulang identitas (cocokkan foto / ID) sebelum melanjutkan. QR akan otomatis di-flag untuk ditinjau admin.'));
    if (p.ph && navigator.onLine !== false) { var im = el('img', 'gh-ph'); im.src = p.ph; im.alt = 'Foto'; bd.appendChild(im); }
    var ok = el('button', 'gh-big', 'Identitas cocok — lanjutkan ' + (action === 'in' ? 'check-in' : 'check-out')); ok.type = 'button';
    ok.addEventListener('click', async function () {
      ok.disabled = true;
      var d = C.evalPerson(p, today());
      if (action === 'in' && !d.ok) { showCard(p, src); return; }
      await autoCommit(p, action, src, true);
    });
    var no = el('button', 'gh-link', 'Tolak, jangan dicatat'); no.type = 'button'; no.addEventListener('click', function () { box.hidden = true; box.innerHTML = ''; });
    bd.appendChild(ok); bd.appendChild(no); box.appendChild(bd);
    box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    if (navigator.vibrate) navigator.vibrate([80, 60, 80]);
  }
  async function autoCommit(p, action, src, verified) {
    var e = C.buildEvent(p, action, nowMs(), UID);
    await idb.put('queue', e); lastAuto[p.t + p.id] = Date.now();   // server mendeteksi & mem-flag QR ganda saat sinkron
    $('gh-q').value = ''; $('gh-results').innerHTML = '';
    await reload(); banner('');
    showResult(p, action, e.ts, src);
    if (navigator.vibrate) navigator.vibrate(action === 'in' ? 60 : [40, 40, 40]);
    if (navigator.onLine !== false) flush(false);
  }
  async function handleScanText(text) {
    var token = null;
    try { var u = new URL(text, location.href), t = u.searchParams.get('t');
      if (u.origin === location.origin && /\/verify_akses\.php$/.test(u.pathname) && /^[a-f0-9]{32}$/.test(t || '')) token = t; } catch (x) {}
    if (!token) { banner('QR ini bukan pass / kartu QHSES.', 'err'); return false; }
    var h; try { h = await sha256hex(token); } catch (x) { banner('Perlu HTTPS untuk memindai. Hubungi admin.', 'err'); return false; }
    var r = await resolveToken(token, h);
    if (r.none) { banner('QR tidak dikenal oleh sistem. Tolak masuk dan hubungi HSE.', 'err'); return true; }
    if (r.missing) { banner('QR tidak ada di daftar offline' + (navigator.onLine === false ? ' (daftar mungkin belum diperbarui atau pass baru dibuat). Cari manual atau sambungkan sinyal.' : '.'), 'err'); return true; }
    banner('');
    if (autoOn()) {
      var p = r.p, d = C.evalPerson(p, today()), st = presence(p), key = p.t + p.id;
      var act = st.on ? 'out' : 'in', ago = lastAuto[key] ? Math.round((Date.now() - lastAuto[key]) / 1000) : null;
      if ((ago !== null && ago < DUP_SEC) || p.fl) { showVerify(p, act, r.src, ago, !!p.fl); return true; }   // QR ganda: wajib verifikasi ulang
      if (st.on && overCrit(p, st)) { showCard(p, r.src); return true; }   // > 24 jam: tampilkan durasi dulu, jangan check-out otomatis
      if (st.on) { await autoCommit(p, 'out', r.src); return true; }
      if (d.ok && !(r.src === 'offline' && stale())) { await autoCommit(p, 'in', r.src); return true; }
    }
    showCard(r.p, r.src); return true;
  }

  // ---------------------------------------------------------------- kamera
  var stream = null, timer = null, det = null, hold = 0;
  var camOk = 'BarcodeDetector' in window && navigator.mediaDevices && navigator.mediaDevices.getUserMedia;
  function stopCam() { clearInterval(timer); if (stream) stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; $('gh-cam').hidden = true; $('gh-start').hidden = false; $('gh-stop').hidden = true; }
  function startCam() {
    $('gh-start').disabled = true;
    navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false }).then(function (s) {
      stream = s; var v = $('gh-video'); v.srcObject = s; $('gh-cam').hidden = false; $('gh-start').hidden = true; $('gh-stop').hidden = false;
      det = new BarcodeDetector({ formats: ['qr_code'] });
      return v.play().then(function () {
        timer = setInterval(function () {
          if (v.readyState < 2 || Date.now() < hold) return;
          det.detect(v).then(function (codes) {
            if (!codes.length) return; hold = Date.now() + 2500;   // jeda agar pindai ganda tidak membuka kartu berkali-kali
            handleScanText(codes[0].rawValue);
          }).catch(function () {});
        }, 250);
      });
    }).catch(function (e) { banner(e && e.name === 'NotAllowedError' ? 'Izin kamera ditolak. Izinkan kamera untuk situs ini.' : 'Kamera tidak dapat dibuka. Cari manual di bawah.', 'err'); })
      .then(function () { $('gh-start').disabled = false; });
  }

  // ---------------------------------------------------------------- cari manual
  function search(q) {
    var ul = $('gh-results'); ul.innerHTML = ''; q = q.trim().toLowerCase(); if (q.length < 2) return;
    people.filter(function (p) { return (p.n + ' ' + p.c + ' ' + p.co).toLowerCase().indexOf(q) >= 0; }).slice(0, 8).forEach(function (p) {
      var li = el('li'), b = el('button'); b.type = 'button'; b.appendChild(document.createTextNode(p.n));
      b.appendChild(el('small', '', (p.t === 'v' ? 'Tamu' : 'Pekerja') + ' · ' + (p.co || '-') + ' · ' + p.c));
      b.addEventListener('click', function () { showCard(p, 'offline'); }); li.appendChild(b); ul.appendChild(li);
    });
    if (!ul.children.length) ul.appendChild(el('li', 'gh-hint', 'Tidak ada yang cocok di daftar' + (meta ? '.' : ' (daftar belum diunduh).')));
  }

  // ---------------------------------------------------------------- tab Di lokasi & Antrean
  function paintMuster() {
    var list = C.muster(people, queue, tz()), box = $('gh-muster'), tv = list.filter(function (x) { return x.p.t === 'v'; }).length;
    $('gh-sum').textContent = 'Di lokasi: ' + list.length + ' orang (' + tv + ' tamu, ' + (list.length - tv) + ' pekerja)' + (meta ? ' · data ' + C.fmtClock(meta.gen * 1000, tz()) : '');
    box.innerHTML = ''; var cur = null, grp = null;
    list.forEach(function (x) {
      var g = x.p.co || (x.p.t === 'v' ? 'Tamu' : '-');
      if (g !== cur) { cur = g; grp = el('div', 'gh-grp'); grp.appendChild(el('h3', '', g)); box.appendChild(grp); }
      var row = el('div', 'gh-person'), l = el('div'); l.appendChild(document.createTextNode(x.p.n));
      l.appendChild(el('small', '', 'Masuk ' + clock(x.inSec) + (x.pending ? ' · belum tersinkron' : '') + (x.p.ar ? ' · ' + x.p.ar : '')));
      var b = el('button', 'gh-mini', 'Check-out'); b.type = 'button'; b.addEventListener('click', function () { if (confirm('Check-out ' + x.p.n + '?')) commit(x.p, 'out', 'offline'); });
      row.appendChild(l); row.appendChild(b); grp.appendChild(row);
    });
    if (!list.length) box.appendChild(el('p', 'gh-hint', meta ? 'Tidak ada orang tercatat di lokasi.' : 'Daftar belum diunduh.'));
  }
  function paintQueue() {
    var ul = $('gh-queue'); ul.innerHTML = '';
    var pend = queue.filter(function (e) { return !e.error && e.uid === UID; }).length;
    $('gh-qsum').textContent = queue.length ? queue.length + ' catatan di HP (' + pend + ' menunggu kirim)' : 'Antrean kosong. Semua catatan sudah terkirim.';
    queue.forEach(function (e) {
      var li = el('li', e.error ? 'err' : (e.uid !== UID ? 'other' : '')), row = el('div', 'row'), l = el('div');
      l.appendChild(document.createTextNode((e.action === 'in' ? 'Check-in' : 'Check-out') + ' · ' + e.n));
      l.appendChild(el('small', '', (e.co || '-') + ' · ' + clock(e.ts) + ' WIB' + (e.error ? ' · DITOLAK: ' + e.error : (e.uid !== UID ? ' · milik akun lain, masuk dengan akun itu untuk mengirim' : ' · menunggu kirim'))));
      var b = el('button', '', e.error ? 'Hapus' : 'Batalkan'); b.type = 'button';
      b.addEventListener('click', async function () { if (confirm((e.error ? 'Hapus' : 'Batalkan') + ' catatan ini dari HP? Tindakan ini tidak bisa dikembalikan.')) { await idb.del('queue', e.uuid); await reload(); } });
      row.appendChild(l); row.appendChild(b); li.appendChild(row); ul.appendChild(li);
    });
  }
  function tab(name) {
    ['scan', 'muster', 'queue'].forEach(function (t) { $('tab-' + t).hidden = t !== name; });
    document.querySelectorAll('.gh-tabs button').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-tab') === name); });
    if (name !== 'scan') stopCam();
    if (name === 'muster') paintMuster(); if (name === 'queue') paintQueue();
  }

  // ---------------------------------------------------------------- mulai
  document.querySelectorAll('.gh-tabs button').forEach(function (b) { b.addEventListener('click', function () { tab(b.getAttribute('data-tab')); }); });
  $('gh-start').addEventListener('click', function () { if (!camOk) { $('gh-nocam').hidden = false; return; } startCam(); });
  (function () { var c = $('gh-auto'); if (!c) return; if (!AUTO_SERVER) { c.checked = false; c.disabled = true; return; }
    try { if (localStorage.getItem('gh-auto') === '0') c.checked = false; } catch (x) {} c.addEventListener('change', function () { try { localStorage.setItem('gh-auto', c.checked ? '1' : '0'); } catch (x) {} }); })();
  $('gh-stop').addEventListener('click', stopCam);
  $('gh-refresh').addEventListener('click', function () { refreshRoster(true); });
  $('gh-sync').addEventListener('click', function () { flush(true); });
  $('gh-print').addEventListener('click', function () { window.print(); });
  $('gh-q').addEventListener('input', function () { search(this.value); });
  if (!camOk) { $('gh-nocam').hidden = false; $('gh-start').hidden = true; }
  window.addEventListener('online', function () { flush(false); refreshRoster(false); });
  window.addEventListener('pagehide', stopCam);
  document.addEventListener('visibilitychange', function () { if (document.hidden) stopCam(); else { purgeIfDead().then(function () { paintRoster(); }); if (navigator.onLine !== false) flush(false); } });
  setInterval(function () { paintRoster(); if (navigator.onLine !== false && queue.some(function (e) { return !e.error && e.uid === UID; })) flush(false); }, 30000);
  setInterval(function () { if (navigator.onLine !== false && !document.hidden) refreshRoster(false); }, 20 * 60000);

  if (!window.indexedDB) { banner('Browser ini tidak mendukung penyimpanan offline. Pakai Chrome / Edge.', 'err'); return; }
  reload().then(purgeIfDead).then(function () {
    if (navigator.onLine !== false) { flush(false).then(function () { if (!meta || ageH() > 0.5) refreshRoster(false); }); }
  }).catch(function () { banner('Penyimpanan HP tidak dapat dibuka.', 'err'); });
})();
