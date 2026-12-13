/* PWA QHSES: service worker, status jaringan, tombol pasang, dan ANTREAN LAPORAN OFFLINE (IndexedDB).
 * Dimuat di semua halaman supaya antrean terkirim di mana pun pengguna berada begitu sinyal kembali.
 * Catatan platform: iOS tidak menjalankan sinkron latar belakang; antrean terkirim saat aplikasi dibuka kembali. */
(function () {
  'use strict';
  var DB = 'qhses-field', STORE = 'reports', SEND_URL = 'lapor_submit.php', TOKEN_URL = 'lapor_token.php';
  var state = { net: 'online', flushing: false, login: false, lastErr: '' };

  // ------------------------------------------------------------ IndexedDB
  function openDb() {
    return new Promise(function (res, rej) {
      if (!window.indexedDB) return rej(new Error('IndexedDB tidak tersedia'));
      var r = indexedDB.open(DB);
      r.onupgradeneeded = function () { if (!r.result.objectStoreNames.contains(STORE)) r.result.createObjectStore(STORE, { keyPath: 'uuid' }); };
      r.onsuccess = function () {
        var db = r.result;
        if (db.objectStoreNames.contains(STORE)) return res(db);
        var v = db.version + 1; db.close();          // DB kosong dari versi lama: tambahkan store
        var r2 = indexedDB.open(DB, v);
        r2.onupgradeneeded = function () { r2.result.createObjectStore(STORE, { keyPath: 'uuid' }); };
        r2.onsuccess = function () { res(r2.result); }; r2.onerror = function () { rej(r2.error); };
      };
      r.onerror = function () { rej(r.error); };
    });
  }
  function tx(mode, fn) {
    return openDb().then(function (db) {
      return new Promise(function (res, rej) {
        var t = db.transaction(STORE, mode), out = fn(t.objectStore(STORE));
        t.oncomplete = function () { db.close(); res(out && out.result !== undefined ? out.result : undefined); };
        t.onerror = t.onabort = function () { db.close(); rej(t.error); };
      });
    });
  }
  function list() { return tx('readonly', function (s) { return s.getAll(); }); }
  function put(rec) { return tx('readwrite', function (s) { return s.put(rec); }); }
  function del(uuid) { return tx('readwrite', function (s) { return s.delete(uuid); }); }

  // ------------------------------------------------------------ tampilan status
  function $(id) { return document.getElementById(id); }
  function paint() {
    list().catch(function () { return []; }).then(function (items) {
      var n = items.length, failed = items.filter(function (x) { return x.error; }).length;
      var pill = $('net-pill'), bar = $('net-bar');
      var st = state.flushing ? 'syncing' : (state.net === 'offline' ? 'offline' : 'online');
      if (pill) {
        pill.dataset.state = st;
        pill.querySelector('span').textContent = st === 'syncing' ? 'Mengirim…' : (st === 'offline' ? 'Offline' : 'Online') + (n ? ' · ' + n : '');
      }
      if (bar) {
        var msg = '';
        if (state.login && n) msg = n + ' laporan menunggu. Masuk kembali untuk mengirim.';
        else if (state.net === 'offline') msg = 'Tidak ada sinyal. Laporan near miss tetap bisa dibuat; tersimpan di HP dan terkirim otomatis.' + (n ? ' Menunggu terkirim: ' + n + '.' : '');
        else if (n - failed > 0) msg = n - failed + ' laporan menunggu terkirim…';
        else if (failed) msg = failed + ' laporan ditolak server. Buka Beranda untuk memeriksa.';
        bar.hidden = !msg;
        bar.dataset.tone = state.net === 'offline' || state.login || failed ? 'amber' : 'info';
        bar.innerHTML = '';
        if (msg) {
          bar.appendChild(document.createTextNode(msg));
          if (state.login && n) { var a = document.createElement('a'); a.href = 'login.php?next=m.php'; a.textContent = ' Masuk'; bar.appendChild(a); }
        }
      }
      document.dispatchEvent(new CustomEvent('qfield:change', { detail: { count: n, failed: failed, items: items } }));
    });
  }
  function setNet(on) { state.net = on ? 'online' : 'offline'; paint(); if (on) flush(); }
  window.addEventListener('online', function () { setNet(true); });
  window.addEventListener('offline', function () { setNet(false); });

  // ------------------------------------------------------------ pengiriman antrean
  function getToken() {
    return fetch(TOKEN_URL, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
      var ct = r.headers.get('content-type') || '';
      if (r.redirected || ct.indexOf('json') < 0 || r.status === 401 || r.status === 403) { var e = new Error('login'); e.login = true; throw e; }
      return r.json();
    }).then(function (j) { if (!j.csrf) { var e = new Error('login'); e.login = true; throw e; } return j.csrf; });
  }
  function buildForm(rec, csrf) {
    var fd = new FormData();
    Object.keys(rec.fields).forEach(function (k) { fd.append(k, rec.fields[k]); });
    fd.append('uuid', rec.uuid); fd.append('_csrf', csrf);
    rec.photos.forEach(function (p) { fd.append('photos[]', p.blob, p.name); });
    return fd;
  }
  function post(rec, csrf) {
    var ctl = 'AbortController' in window ? new AbortController() : null, to = ctl && setTimeout(function () { ctl.abort(); }, 90000);
    return fetch(SEND_URL, { method: 'POST', body: buildForm(rec, csrf), credentials: 'same-origin', signal: ctl && ctl.signal, headers: { Accept: 'application/json' } })
      .then(function (r) {
        clearTimeout(to);
        var ct = r.headers.get('content-type') || '';
        if (r.redirected || ct.indexOf('json') < 0) { var e = new Error('login'); e.login = true; throw e; }
        return r.json().then(function (j) { return { status: r.status, body: j }; });
      }, function (err) { clearTimeout(to); throw err; });
  }

  // kirim satu laporan. Hasil: 'sent' | 'rejected' | 'retry' (jaringan / server sibuk) | 'login'
  function sendOne(rec) {
    return getToken().then(function (csrf) {
      return post(rec, csrf).then(function (r) {
        if (r.status === 419) return getToken().then(function (c2) { return post(rec, c2); });   // token basi: sekali ulang
        return r;
      });
    }).then(function (r) {
      var b = r.body || {};
      if (r.status === 200 && b.ok) return del(rec.uuid).then(function () { document.dispatchEvent(new CustomEvent('qfield:sent', { detail: { uuid: rec.uuid, code: b.code, duplicate: !!b.duplicate } })); return { r: 'sent', body: b }; });
      if (b.login || r.status === 401) return { r: 'login', body: b };
      if (r.status >= 500 || r.status === 429 || r.status === 419 || b.retry) return { r: 'retry', body: b };
      rec.error = b.error || 'Ditolak server (' + r.status + ')';
      return put(rec).then(function () { document.dispatchEvent(new CustomEvent('qfield:rejected', { detail: { uuid: rec.uuid, error: rec.error } })); return { r: 'rejected', body: b }; });
    }).catch(function (e) {
      if (e && e.login) return { r: 'login', body: {} };
      return { r: 'retry', body: { error: 'Tidak ada koneksi' } };    // TypeError / abort: sinyal putus
    });
  }
  function withLock(fn) {
    if (navigator.locks && navigator.locks.request) return navigator.locks.request('qhses-flush', { ifAvailable: true }, function (l) { return l ? fn() : { skipped: true }; });
    return fn();
  }
  function flush() {
    if (state.flushing) return Promise.resolve({ busy: true });
    state.flushing = true; state.login = false; paint();
    return withLock(function () {
      return list().then(function (items) {
        items = items.filter(function (x) { return !x.error; }).sort(function (a, b) { return a.created - b.created; });
        var out = { sent: 0, left: 0 };
        return items.reduce(function (p, rec) {
          return p.then(function (stop) {
            if (stop) { out.left++; return stop; }
            return sendOne(rec).then(function (x) {
              if (x.r === 'sent') { out.sent++; state.net = 'online'; return false; }
              if (x.r === 'login') { state.login = true; out.left++; return true; }
              if (x.r === 'retry') { out.left++; if (x.body && x.body.error === 'Tidak ada koneksi') state.net = 'offline'; return true; }
              return false;            // rejected: lanjut ke laporan berikutnya
            });
          });
        }, Promise.resolve(false)).then(function () { return out; });
      });
    }).catch(function () { return { sent: 0, left: -1 }; }).then(function (out) {
      state.flushing = false; paint(); return out;
    });
  }

  window.QField = {
    count: function () { return list().then(function (a) { return a.length; }); },
    list: list, remove: function (u) { return del(u).then(paint); },
    enqueue: function (rec) { rec.created = rec.created || Date.now(); return put(rec).then(function () { paint(); return rec; }); },
    flush: flush, retry: function (uuid) { return list().then(function (a) { var r = a.filter(function (x) { return x.uuid === uuid; })[0]; if (r) { delete r.error; return put(r); } }).then(flush); },
    state: state
  };

  // ------------------------------------------------------------ service worker, pasang, logout
  function clearPages() {
    if (navigator.serviceWorker && navigator.serviceWorker.controller) navigator.serviceWorker.controller.postMessage({ type: 'clear-pages' });
    purgeGateRoster();
  }
  // daftar orang Gerbang offline dihapus dari HP saat keluar akun (antrean catatan check-in TETAP agar tidak hilang). Hanya bila DB-nya sudah ada.
  function purgeGateRoster() {
    try {
      if (!window.indexedDB || !indexedDB.databases) return;
      indexedDB.databases().then(function (l) {
        if (!l.some(function (d) { return d.name === 'qhses-gate'; })) return;
        var r = indexedDB.open('qhses-gate');
        r.onsuccess = function () {
          var db = r.result, n = ['people', 'meta'].filter(function (x) { return db.objectStoreNames.contains(x); });
          if (!n.length) { db.close(); return; }
          var t = db.transaction(n, 'readwrite'); n.forEach(function (x) { t.objectStore(x).clear(); });
          t.oncomplete = t.onerror = t.onabort = function () { db.close(); };
        };
      }).catch(function () {});
    } catch (e) {}
  }
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () { navigator.serviceWorker.register('sw.js').catch(function () {}); });
  }
  // salinan halaman di HP dihapus saat keluar / membuka halaman login (HP bersama)
  if (document.body && document.body.classList.contains('login')) clearPages();
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href^="logout.php"]');
    if (a) clearPages();
  });

  var deferred = null;
  var standalone = window.matchMedia && matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  function dismissed() { try { return localStorage.getItem('qhses-install-x') === '1'; } catch (e) { return false; } }
  function showInstall(txt, canPrompt) {
    var box = $('install'); if (!box || standalone || dismissed()) return;
    $('install-txt').textContent = txt; $('install-btn').hidden = !canPrompt; box.hidden = false;
  }
  window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); deferred = e; showInstall('Pasang aplikasi di layar HP agar terbuka cepat dan tetap jalan saat sinyal lemah.', true); });
  window.addEventListener('appinstalled', function () { var b = $('install'); if (b) b.hidden = true; deferred = null; });
  document.addEventListener('DOMContentLoaded', function () {
    var b = $('install-btn'), x = $('install-x');
    if (b) b.addEventListener('click', function () { if (deferred) { deferred.prompt(); deferred = null; $('install').hidden = true; } });
    if (x) x.addEventListener('click', function () { $('install').hidden = true; try { localStorage.setItem('qhses-install-x', '1'); } catch (e) {} });
    var ios = /iphone|ipad|ipod/i.test(navigator.userAgent) && !window.MSStream;
    if (ios && !standalone) showInstall('Untuk memasang: ketuk tombol Bagikan lalu "Tambah ke Layar Utama".', false);
    state.net = navigator.onLine === false ? 'offline' : 'online';
    paint();
    if (state.net === 'online') flush();
  });
  document.addEventListener('visibilitychange', function () { if (!document.hidden && navigator.onLine !== false) flush(); });
  setInterval(function () { if (!document.hidden && navigator.onLine !== false) QField.count().then(function (n) { if (n && !state.flushing) flush(); }); }, 60000);
})();
