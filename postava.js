/* Obrysová postava: SVG kostra z kľúčových bodov + plynulý prechod medzi pózami.
   `aktualna` drží VŽDY to, čo je práve nakreslené (aj uprostred prechodu) — ďalší pohyb
   preto nadväzuje na skutočnú polohu, nie na naposledy dokončenú pózu. */

class Postava {
  constructor(svg, farba, akcent) {
    this.svg = svg;
    this.farba = farba || "currentColor";
    this.akcent = akcent || "#ff9f43";   /* farba zvýraznenia pohybu (šípky, časť tela, ktorá sa hýbe) */
    this.svg.innerHTML = `
      <line class="zem" x1="4" y1="181" x2="250" y2="181"/>
      <g class="rekvizita" fill="none" stroke="${this.farba}" stroke-width="3" stroke-linecap="round" opacity=".35"></g>
      <g class="znaky" fill="none" stroke="${this.akcent}" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"></g>
      <g class="telo" fill="none" stroke="${this.farba}" stroke-width="5" stroke-linecap="round" stroke-linejoin="round">
        <polyline id="nohaL" opacity=".55" stroke-width="4"/><polyline id="rukaL" opacity=".55" stroke-width="4"/>
        <polyline id="chrbat"/><polyline id="plece"/>
        <polyline id="nohaR"/><polyline id="rukaR"/>
        <circle id="hlava" r="9" fill="${this.farba}" stroke="none"/>
      </g>`;
    this.el = {};
    ["nohaL","rukaL","chrbat","plece","nohaR","rukaR","hlava"].forEach(id => this.el[id] = this.svg.querySelector("#"+id));
    this.znakyG = this.svg.querySelector(".znaky"); this.zvyraznene = [];
    this.rekv = this.svg.querySelector(".rekvizita"); this.rekvMeno = "";
    this.aktualna = this.abs(POZY.samasthiti, false);   // absolútne súradnice (zrkadlenie už zapracované)
    this.anim = null;
    this.kresli(this.aktualna);
  }
  klon(p) { const o = {}; for (const k in p) o[k] = [p[k][0], p[k][1]]; return o; }
  /* zrk: true = zrkadlo okolo stredu podložky (pohľad spredu, druhá strana); "nohy" = len výmena ľavej/pravej
     (pohľad z boku: vpredu je druhá noha, postava ostáva na tom istom mieste podložky) */
  /* r = rameno (plece); bez neho je rameno v bode krku n. Pri krúžení ramenami sa hýbe r, hlava ostáva na mieste. */
  /* s = stred chrbta (mačka, krava: chrbát do oblúka); póza bez neho má chrbát rovný (stred medzi krkom a panvou) */
  abs(p, zrk) {
    const o = {};
    if (zrk === "nohy") { for (const k in p) o[k] = [p[k][0], p[k][1]]; for (const [a, b] of [["kL","kR"],["fL","fR"],["eL","eR"],["wL","wR"]]) [o[a], o[b]] = [o[b], o[a]]; }
    else for (const k in p) o[k] = zrk ? [254 - p[k][0], p[k][1]] : [p[k][0], p[k][1]];
    if (!o.s) o.s = [(o.n[0] + o.p[0]) / 2, (o.n[1] + o.p[1]) / 2];
    if (!o.r) o.r = [o.n[0], o.n[1]];
    return o;
  }
  /* rekvizita pod postavou (stolička) podľa REKVIZITY[póza] v sekvencie.js */
  rekvizita(nazov, zrk) {
    const r = (typeof REKVIZITY !== "undefined" && REKVIZITY[nazov]) || "", kl = r + (zrk === true ? "|z" : "");
    if (!this.rekv || kl === this.rekvMeno) return;
    this.rekvMeno = kl;
    const tvar = (typeof REKVIZITY_TVAR !== "undefined" && REKVIZITY_TVAR[r]) || "";
    this.rekv.innerHTML = tvar ? `<path d="${tvar}"${zrk === true ? ' transform="translate(254 0) scale(-1 1)"' : ""}/>` : "";
  }
  kresli(p) {
    const pl = (id, ks) => this.el[id].setAttribute("points", ks.map(k => p[k].join(",")).join(" "));
    pl("nohaL", ["p","kL","fL"]); pl("nohaR", ["p","kR","fR"]);
    pl("rukaL", ["r","eL","wL"]); pl("rukaR", ["r","eR","wR"]);
    pl("chrbat", ["n","s","p"]); pl("plece", ["n","r"]);
    this.el.hlava.setAttribute("cx", p.h[0]); this.el.hlava.setAttribute("cy", p.h[1]);
  }
  /* prejdi z TERAJŠEJ polohy do pózy za `ms` milisekúnd; `cez` = medzipoloha (napr. skok: ruky na mieste, panva hore) */
  prejdi(nazov, ms, zrk, hotovo, cez) {
    if (!POZY[nazov]) return;
    const ciel = this.abs(POZY[nazov], zrk || false);
    this.rekvizita(nazov, zrk);
    if (this.anim) cancelAnimationFrame(this.anim);
    const body = [this.klon(this.aktualna)], podiel = [];
    if (cez && POZY[cez]) { body.push(this.abs(POZY[cez], zrk || false)); podiel.push(.45); podiel.push(.55); } else podiel.push(1);
    body.push(ciel);
    const t0 = performance.now();
    const ease = t => t < .5 ? 2*t*t : -1 + (4 - 2*t)*t;
    const krok = now => {
      const u = Math.min(1, (now - t0) / Math.max(1, ms));
      let s = 0, i = 0; while (i < podiel.length - 1 && u > s + podiel[i]) { s += podiel[i]; i++; }
      const e = ease(Math.min(1, (u - s) / podiel[i])), od = body[i], k2 = body[i + 1];
      const p = {};
      for (const k in ciel) p[k] = [od[k][0] + (k2[k][0]-od[k][0])*e, od[k][1] + (k2[k][1]-od[k][1])*e];
      this.aktualna = p;
      this.kresli(p);
      if (u < 1) this.anim = requestAnimationFrame(krok);
      else { this.anim = null; if (hotovo) hotovo(); }
    };
    this.anim = requestAnimationFrame(krok);
  }
  skoc(nazov, zrk) { if (this.anim) cancelAnimationFrame(this.anim); this.anim = null; this.rekvizita(nazov, zrk); this.aktualna = this.abs(POZY[nazov], zrk || false); this.kresli(this.aktualna); }
  /* Zvýraznenie pohybu (krok `znak` v sekvencie.js): pole prvkov v súradniciach viewBoxu 254×200 (pohľad bez zrkadlenia)
     { cast:"chrbat" }                 časť tela v akcentovej farbe (chrbat, plece, rukaL/R, nohaL/R, hlava)
     { bod:[x,y] }                     krúžok okolo kĺbu (napr. plece)
     { sip:[x1,y1,x2,y2] }             rovná šípka
     { obl:[cx,cy,r,a1,a2] }           oblúková šípka od uhla a1 po a2 (stupne, 0 = vpravo, 90 = dole)
     { elip:[cx,cy,rx,ry,a1,a2] }      šípka po elipse (otočenie trupu: 90 = vpredu)
     zrk true = zrkadlo okolo stredu podložky; "nohy" = vymení ľavú/pravú časť tela */
  znaky(zoznam, zrk) {
    this.zvyraznene.forEach(id => { this.el[id].style.stroke = ""; this.el[id].style.strokeWidth = ""; this.el[id].style.fill = ""; this.el[id].style.opacity = ""; });
    this.zvyraznene = [];
    if (!this.znakyG) return;
    const X = x => zrk === true ? 254 - x : x, U = a => zrk === true ? 180 - a : a, rad = a => a * Math.PI / 180;
    const hrot = (x, y, ux, uy) => {                                    /* hrot šípky v bode x,y smerom ux,uy */
      const d = Math.hypot(ux, uy) || 1, a = ux / d, b = uy / d, L = 7, W = 4.5;
      return `<path d="M${x - a*L + b*W} ${y - b*L - a*W} L${x} ${y} L${x - a*L - b*W} ${y - b*L + a*W}"/>`;
    };
    const elip = (cx, cy, rx, ry, a1, a2) => {
      const n = 24, b = [];
      for (let i = 0; i <= n; i++) { const a = rad(a1 + (a2 - a1) * i / n); b.push([cx + rx * Math.cos(a), cy + ry * Math.sin(a)]); }
      const [x, y] = b[n], [px, py] = b[n - 1];
      return `<polyline points="${b.map(p => p.join(",")).join(" ")}"/>` + hrot(x, y, x - px, y - py);
    };
    let h = "";
    (zoznam || []).forEach(z => {
      if (z.cast) {
        let id = z.cast; if (zrk === "nohy") id = id.replace(/L$/, "_").replace(/R$/, "L").replace(/_$/, "R");
        const e = this.el[id]; if (!e) return;
        e.style.stroke = this.akcent; e.style.opacity = "1"; if (id === "hlava") e.style.fill = this.akcent; if (id === "plece") e.style.strokeWidth = "10";
        this.zvyraznene.push(id);
      } else if (z.bod) h += `<circle cx="${X(z.bod[0])}" cy="${z.bod[1]}" r="${z.bod[2] || 6}"/>`;
      else if (z.sip) { const [x1, y1, x2, y2] = z.sip; h += `<line x1="${X(x1)}" y1="${y1}" x2="${X(x2)}" y2="${y2}"/>` + hrot(X(x2), y2, X(x2) - X(x1), y2 - y1); }
      else if (z.obl) { const [cx, cy, r, a1, a2] = z.obl; h += elip(X(cx), cy, r, r, U(a1), U(a2)); }
      else if (z.elip) { const [cx, cy, rx, ry, a1, a2] = z.elip; h += elip(X(cx), cy, rx, ry, U(a1), U(a2)); }
    });
    this.znakyG.innerHTML = h;
    this.znakyG.classList.remove("blika"); void this.znakyG.getBoundingClientRect(); if (h) this.znakyG.classList.add("blika");
  }
}
