/* offline: cache-first pre statické súbory, verzia sa mení pri každom nasadení */
const VERZIA = "nj-v17";
const SUBORY = ["./", "index.html", "style.css", "app.js", "postava.js", "sekvencie.js", "manifest.json", "ikona.svg"];
self.addEventListener("install", e => { e.waitUntil(caches.open(VERZIA).then(c => c.addAll(SUBORY)).then(() => self.skipWaiting())); });
self.addEventListener("activate", e => { e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k !== VERZIA).map(k => caches.delete(k)))).then(() => self.clients.claim())); });
self.addEventListener("fetch", e => {
  const u = new URL(e.request.url);
  /* len vlastné súbory; do offline kópie ide iba úspešná celá odpoveď (nie chybová stránka 429/5xx ani časť zvuku 206) */
  if (e.request.method !== "GET" || u.origin !== location.origin || u.search.length > 12) return;
  if (/^\/hlas\/.+\.mp3$/.test(u.pathname)) { e.respondWith(zvuk(e.request, u.pathname, e)); return; }
  e.respondWith(fetch(e.request).then(r => {
    if (r.status === 200) { const k = r.clone(); e.waitUntil(caches.open(VERZIA).then(c => c.put(e.request, k)).catch(() => {})); return r; }
    return r.status >= 500 || r.status === 429 ? caches.match(e.request).then(m => m || r) : r;
  }).catch(() => caches.match(e.request).then(m => m || Response.error())));
});
/* hlas: prehliadač si zvuk pýta po častiach (Range → 206) a tie sa uložiť nedajú; stiahne sa preto celá nahrávka, uloží sa
   a prehliadač dostane časť, ktorú chcel (Safari bez 206 neprehrá) → čo už raz zaznelo, hrá aj bez internetu */
async function zvuk(ziadost, cesta, e) {
  let r = await caches.match(cesta);
  if (!r) {
    r = await fetch(cesta).catch(() => null);
    if (!r) return Response.error();
    if (r.status !== 200) return r;
    const k = r.clone(); e.waitUntil(caches.open(VERZIA).then(c => c.put(cesta, k)).catch(() => {}));
  }
  const m = /^bytes=(\d+)-(\d*)$/.exec(ziadost.headers.get("range") || "");
  if (!m) return r;
  const b = await r.arrayBuffer(), od = +m[1], po = Math.min(m[2] ? +m[2] : Infinity, b.byteLength - 1);
  if (od > po) return new Response(null, { status: 416, headers: { "Content-Range": `bytes */${b.byteLength}` } });
  return new Response(b.slice(od, po + 1), { status: 206, headers: { "Content-Type": "audio/mpeg", "Accept-Ranges": "bytes", "Content-Length": String(po - od + 1), "Content-Range": `bytes ${od}-${po}/${b.byteLength}` } });
}
