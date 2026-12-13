/* Logika murni Gerbang HP (tanpa DOM / IndexedDB agar bisa diuji): penilaian keputusan, status lokal, antrean, sinkron. */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory(); else root.QGateCore = factory();
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';
  var MON = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  function p2(n) { return (n < 10 ? '0' : '') + n; }
  function fmtDate(s) { var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s || ''); return m ? (parseInt(m[3], 10) + ' ' + MON[parseInt(m[2], 10) - 1] + ' ' + m[1]) : '-'; }
  /* tanggal 'YYYY-MM-DD' menurut zona waktu SERVER (tzMin menit), bukan zona HP */
  function localDate(ms, tzMin) { var d = new Date(ms + tzMin * 60000); return d.getUTCFullYear() + '-' + p2(d.getUTCMonth() + 1) + '-' + p2(d.getUTCDate()); }
  function fmtClock(ms, tzMin) { var d = new Date(ms + tzMin * 60000); return p2(d.getUTCHours()) + '.' + p2(d.getUTCMinutes()); }
  /* 'YYYY-MM-DD HH:MM:SS' (waktu server) -> epoch detik */
  function parseServer(s, tzMin) {
    var m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/.exec(s || ''); if (!m) return null;
    return Math.floor((Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0)) - tzMin * 60000) / 1000);
  }
  function uuid() {
    var c = (typeof crypto !== 'undefined') ? crypto : null;
    if (c && c.randomUUID) return c.randomUUID();
    var b = new Uint8Array(16); if (c && c.getRandomValues) c.getRandomValues(b); else for (var i = 0; i < 16; i++) b[i] = Math.floor(Math.random() * 256);
    b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
    var h = Array.prototype.map.call(b, function (x) { return (x + 256).toString(16).slice(1); }).join('');
    return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
  }

  /* Keputusan boleh masuk pada tanggal `today` berdasarkan entri daftar. Tidak pernah lebih longgar dari yang dihitung server. */
  function evalPerson(p, today) {
    var reasons = (p.rs || []).slice(), warn = (p.wr || []).slice(), dateHard = false;
    if (p.t === 'v') {
      if (p.from && today < p.from) reasons.push('Kunjungan dijadwalkan ' + fmtDate(p.from) + ' (belum berlaku).');
      if (p.until && today > p.until) { reasons.push('Masa kunjungan berakhir pada ' + fmtDate(p.until) + ' (pass kedaluwarsa).'); dateHard = true; }
    } else if (p.until && today > p.until) { reasons.push('Induksi atau sertifikat wajib berakhir pada ' + fmtDate(p.until) + '.'); dateHard = true; }
    var ok = reasons.length === 0;
    return { ok: ok, tone: ok ? (warn.length ? 'amber' : 'green') : ((p.hd || dateHard || p.t === 'w') ? 'red' : 'amber'),
             label: ok ? 'Boleh masuk' : 'Tidak boleh masuk', reasons: reasons, warnings: warn };
  }

  /* Status hadir efektif = status dari server + catatan offline yang belum terkirim (urut waktu). Catatan bergalat diabaikan. */
  function effective(p, queue, tzMin) {
    var on = p.on ? 1 : 0, inSec = p['in'] ? parseServer(p['in'], tzMin) : null, pending = 0;
    queue.filter(function (e) { return e.type === p.t && e.id === p.id && !e.error; })
      .sort(function (a, b) { return a.ts - b.ts; })
      .forEach(function (e) { pending++; if (e.action === 'in') { on = 1; inSec = e.ts; } else { on = 0; } });
    return { on: on, inSec: on ? inSec : null, pending: pending };
  }
  function muster(people, queue, tzMin) {
    var out = [];
    people.forEach(function (p) { var s = effective(p, queue, tzMin); if (s.on) out.push({ p: p, inSec: s.inSec, pending: s.pending }); });
    out.sort(function (a, b) { return (a.p.co || '').localeCompare(b.p.co || '') || (a.p.n || '').localeCompare(b.p.n || ''); });
    return out;
  }
  function buildEvent(p, action, nowMs, uid) {
    return { uuid: uuid(), type: p.t, id: p.id, action: action, ts: Math.floor(nowMs / 1000), uid: uid, n: p.n, c: p.c, co: p.co };
  }

  /* Kirim antrean. deps.store: {listQueue, removeQueue, putQueue, applyState}; deps.api: {ping(), sync(events, csrf)} -> {http, body}.
     Status: done | offline | login | retry. Catatan milik akun lain tidak dikirim. Catatan 'rejected' disimpan bergalat agar terlihat. */
  async function runSync(deps) {
    var sum = { status: 'done', ok: 0, warn: 0, dup: 0, skipped: 0, late: 0, rejected: 0, foreign: 0, left: 0, msgs: [] };
    var ping = await deps.api.ping();
    if (!ping || ping.http === 0) { sum.status = 'offline'; return sum; }
    if (ping.http === 401 || (ping.body && ping.body.login)) { sum.status = 'login'; return sum; }
    if (ping.http !== 200 || !ping.body || !ping.body.ok) { sum.status = 'retry'; return sum; }
    var uid = ping.body.uid, csrf = ping.body.csrf;
    var all = (await deps.store.listQueue()).filter(function (e) { return !e.error; }).sort(function (a, b) { return a.ts - b.ts; });
    var mine = all.filter(function (e) { return e.uid === uid; });
    sum.foreign = all.length - mine.length;
    for (var i = 0; i < mine.length; i += 100) {
      var chunk = mine.slice(i, i + 100), r = await deps.api.sync(chunk, csrf);
      if (r.http === 419) { var again = await deps.api.ping(); if (again && again.http === 200 && again.body) { csrf = again.body.csrf; r = await deps.api.sync(chunk, csrf); } }
      if (r.http === 401 || (r.body && r.body.login)) { sum.status = 'login'; break; }
      if (r.http === 0 || r.http >= 500 || r.http === 429 || r.http === 419) { sum.status = 'retry'; break; }
      if (r.http !== 200 || !r.body || !r.body.results) {   // 4xx lain = permintaan cacat: tandai agar tidak dikirim ulang tanpa akhir
        for (var k = 0; k < chunk.length; k++) { chunk[k].error = (r.body && r.body.error) || ('Ditolak server (' + r.http + ')'); await deps.store.putQueue(chunk[k]); sum.rejected++; }
        continue;
      }
      var byId = {}; chunk.forEach(function (e) { byId[e.uuid] = e; });
      for (var j = 0; j < r.body.results.length; j++) {
        var res = r.body.results[j], ev = byId[res.uuid]; if (!ev) continue;
        if (res.code === 'rejected' || res.code === 'error') {
          if (res.code === 'error') { sum.status = 'retry'; continue; }
          ev.error = res.msg || 'Ditolak server'; await deps.store.putQueue(ev); sum.rejected++; sum.msgs.push(ev.n + ': ' + ev.error); continue;
        }
        if (res.code === 'foreign') { sum.foreign++; continue; }
        await deps.store.removeQueue(ev.uuid);
        if (res.p) await deps.store.applyState(ev.type, ev.id, res.p);
        if (res.code === 'ok_warn') { sum.warn++; sum.msgs.push(ev.n + ': ' + res.msg); }
        else if (res.code === 'ok') sum.ok++;
        else if (res.code === 'dup') sum.dup++;
        else if (res.code === 'skipped') { sum.skipped++; sum.msgs.push(ev.n + ': ' + res.msg); }
        else if (res.code === 'late') { sum.late++; sum.msgs.push(ev.n + ': ' + res.msg); }
      }
    }
    sum.left = (await deps.store.listQueue()).filter(function (e) { return !e.error; }).length;
    return sum;
  }

  return { fmtDate: fmtDate, fmtClock: fmtClock, localDate: localDate, parseServer: parseServer, uuid: uuid, evalPerson: evalPerson,
           effective: effective, muster: muster, buildEvent: buildEvent, runSync: runSync };
});
