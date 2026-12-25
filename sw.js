/* offline: cache-first pre statické súbory, verzia sa mení pri každom nasadení */
const VERZIA = "nj-v14";
const SUBORY = ["./", "index.html", "style.css", "app.js", "postava.js", "sekvencie.js", "manifest.json", "ikona.svg"];
self.addEventListener("install", e => { e.waitUntil(caches.open(VERZIA).then(c => c.addAll(SUBORY)).then(() => self.skipWaiting())); });
self.addEventListener("activate", e => { e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k !== VERZIA).map(k => caches.delete(k)))).then(() => self.clients.claim())); });
self.addEventListener("fetch", e => {
  const u = new URL(e.request.url);
  /* len vlastné súbory; do offline kópie ide iba úspešná celá odpoveď (nie chybová stránka 429/5xx ani časť zvuku 206) */
  if (e.request.method !== "GET" || u.origin !== location.origin || u.search.length > 12) return;
  e.respondWith(fetch(e.request).then(r => {
    if (r.status === 200) { const k = r.clone(); e.waitUntil(caches.open(VERZIA).then(c => c.put(e.request, k)).catch(() => {})); return r; }
    return r.status >= 500 || r.status === 429 ? caches.match(e.request).then(m => m || r) : r;
  }).catch(() => caches.match(e.request).then(m => m || Response.error())));
});
