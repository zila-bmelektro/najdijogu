/* verejný adresár: poloha (počíta sa len v prehliadači, na server nechodí) + anonymné štatistiky (bez cookies) */
(() => {
  const b = document.getElementById('btn-poloha');
  if (b) {
    const zoznam = document.querySelector('.zoznam'), okruh = document.getElementById('km'), stav = document.getElementById('poloha-stav');
    const karty = [...zoznam.children], KLUC = 'nj-poloha', NAPIS = b.textContent;
    let ja = null; try { ja = JSON.parse(sessionStorage.getItem(KLUC)); } catch (e) {}
    const rad = x => x * Math.PI / 180;
    const km = (a, o) => { const s = Math.sin(rad(o.lat - a.lat) / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(o.lat)) * Math.sin(rad(o.lng - a.lng) / 2) ** 2; return 12742 * Math.atan2(Math.sqrt(s), Math.sqrt(1 - s)); };
    const pouzi = () => {
      okruh.hidden = stav.hidden = !ja;
      b.textContent = ja ? '📍 Zrušiť moju polohu' : NAPIS;
      if (!ja) { karty.forEach(k => { k.hidden = false; k.querySelector('.km').textContent = ''; zoznam.append(k); }); return; }
      const max = +okruh.value;
      const s = karty.map(k => ({ k, por: +k.dataset.por, d: k.dataset.lat ? km(ja, { lat: +k.dataset.lat, lng: +k.dataset.lng }) : Infinity }));
      s.sort((x, y) => y.por - x.por || (x.d === y.d ? 0 : x.d - y.d)); /* zvýraznení partneri prví, potom podľa vzdialenosti */
      let n = 0;
      s.forEach(({ k, d }) => { k.hidden = d > max; if (d <= max) n++; k.querySelector('.km').textContent = d < Infinity ? ' · ' + d.toFixed(1).replace('.', ',') + ' km' : ''; zoznam.append(k); });
      stav.textContent = n ? 'V okruhu ' + max + ' km: ' + n + ' ' + (n === 1 ? 'jogovňa' : n < 5 ? 'jogovne' : 'jogovní') + '. Tvoja poloha ostáva v prehliadači.' : 'V okruhu ' + max + ' km zatiaľ nemáme žiadnu jogovňu. Skús väčší okruh.';
    };
    b.onclick = () => {
      if (ja) { ja = null; try { sessionStorage.removeItem(KLUC); } catch (e) {} return pouzi(); }
      if (!navigator.geolocation) { b.textContent = '📍 poloha nie je dostupná, zadaj mesto'; return; }
      b.textContent = 'zisťujem…';
      navigator.geolocation.getCurrentPosition(p => { ja = { lat: p.coords.latitude, lng: p.coords.longitude }; try { sessionStorage.setItem(KLUC, JSON.stringify(ja)); } catch (e) {} pouzi(); }, () => { b.textContent = '📍 poloha nepovolená, zadaj mesto'; }, { timeout: 8000 });
    };
    okruh.onchange = pouzi;
    if (ja) pouzi();
  }
  const posli = (p, u, o) => { const fd = new FormData(); fd.append('p', p); fd.append('u', u); fd.append('o', o || ''); navigator.sendBeacon('/jogovne/udalost', fd); };
  const art = document.querySelector('[data-p]'); if (!art) return;
  const pid = art.dataset.p, cid = art.dataset.c || '';
  document.querySelectorAll('[data-u]').forEach(a => a.addEventListener('click', () => posli(pid, a.dataset.u, cid)));
  const kon = document.getElementById('koniec-clanku');
  if (kon && 'IntersectionObserver' in window) { let ok = false; new IntersectionObserver(e => { if (e[0].isIntersecting && !ok) { ok = true; posli(pid, 'clanok_docitanie', cid); } }).observe(kon); }
})();
/* meranie: odoslaná žiadosť o prevzatie alebo registrácia (GA4 zo spoločnej lišty, bez údajov z formulára) */
window.addEventListener("load", () => { const e = document.querySelector("[data-udalost]"); if (e && window.gtag) window.gtag("event", e.dataset.udalost); });
