/* Service worker QHSES.
 * Prinsip keamanan: HANYA berkas statis dan 3 halaman mobile (m.php, lapor.php, gate_hp.php) yang disimpan untuk offline.
 * gate_hp.php hanya kerangka tanpa data orang; daftar gerbang & catatan check-in offline ada di IndexedDB 'qhses-gate' (assets/gate_hp.js).
 * Halaman lain (dokumen, PTW, CAPA, foto, dst.) selalu dari jaringan dan tidak pernah disimpan di HP.
 * Cache halaman dihapus saat pengguna keluar / membuka halaman login (pesan 'clear-pages').
 * Laporan near miss yang dibuat offline TIDAK disimpan di sini, melainkan di IndexedDB oleh assets/lapor.js.
 */
const VER = 'v13';
const SHELL = 'qhses-shell-' + VER;
const PAGES = 'qhses-pages-' + VER;
const SCOPE = self.registration.scope;
const u = (p) => new URL(p, SCOPE).href;
const SHELL_URLS = ['offline.html', 'assets/style.css', 'assets/mobile.css', 'assets/theme.css', 'assets/app.js', 'assets/pwa.js', 'assets/lapor.js', 'assets/gate_core.js', 'assets/gate_hp.js', 'assets/gate_hp.css',
  'assets/icons/icon-192.png', 'assets/icons/icon-512.png'].map(u);
const PAGE_PATHS = ['m.php', 'lapor.php', 'gate_hp.php'].map((p) => new URL(p, SCOPE).pathname);
const NET_TIMEOUT = 5000;   // sinyal lemah: lewat dari ini pakai salinan tersimpan bila ada

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(SHELL).then((c) => Promise.all(SHELL_URLS.map((x) => c.add(new Request(x, { cache: 'reload' })).catch(() => {})))).then(() => self.skipWaiting()));
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k.startsWith('qhses-') && k !== SHELL && k !== PAGES).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('message', (e) => {
  const t = e.data && e.data.type;
  if (t === 'clear-pages') e.waitUntil(caches.delete(PAGES));
  if (t === 'skip-waiting') self.skipWaiting();
});

function pageKey(url) { const x = new URL(url); return x.origin + x.pathname; }   // abaikan query string

async function networkFirstPage(req) {
  const cache = await caches.open(PAGES);
  const key = pageKey(req.url);
  const net = fetch(req).then((res) => {
    // jangan simpan hasil redirect ke login / galat
    if (res.ok && !res.redirected && res.type === 'basic') cache.put(key, res.clone());
    return res;
  });
  const timer = new Promise((resolve) => setTimeout(() => resolve(null), NET_TIMEOUT));
  try {
    const first = await Promise.race([net, timer]);
    if (first) return first;
    const cached = await cache.match(key);
    return cached || await net;          // tidak ada salinan: tunggu jaringan
  } catch (err) {
    const cached = await cache.match(key);
    return cached || (await caches.match(u('offline.html'))) || Response.error();
  }
}

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin) return;

  if (req.mode === 'navigate') {
    if (PAGE_PATHS.includes(url.pathname)) { e.respondWith(networkFirstPage(req)); return; }
    e.respondWith(fetch(req).catch(() => caches.match(u('offline.html'))));
    return;
  }
  // berkas statis aplikasi: pakai salinan tersimpan, perbarui di belakang layar
  if (url.pathname.startsWith(new URL('assets/', SCOPE).pathname)) {
    e.respondWith(caches.open(SHELL).then(async (c) => {
      const hit = await c.match(req);
      const fresh = fetch(req).then((res) => { if (res.ok) c.put(req, res.clone()); return res; }).catch(() => null);
      return hit || (await fresh) || Response.error();
    }));
  }
});
