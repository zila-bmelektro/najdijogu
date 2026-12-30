#!/usr/bin/env node
/* najdijogu.sk — generátor statických SEO stránok zo sekvencie.js (bez závislostí, Node 18+).
   Spusti z koreňa repa:  node nastroje/seo-generuj.mjs
   Vyrobí (a commitni ich):
     /cvicenia/index.html              prehľad zostáv (aštanga + krátke cvičenia)
     /cvicenia/<zostava>/index.html    každá zostava krok za krokom (postava, dych, drishti) + HowTo JSON-LD
     /asany/index.html                 slovník ásan (slovensky, sanskrit, výslovnosť)
     /asany/<asana>/index.html         každá ásana: postava, popis, pohyb s dychom, kde sa cvičí + DefinedTerm JSON-LD
     /llms.txt, /llms-full.txt         prehľad webu pre AI vyhľadávače (llmstxt.org)
     /seo-stranky.json                 zoznam statických URL + lastmod pre /sitemap.php
   Spúšťaj po každej zmene sekvencie.js (nové cviky, texty) — stránky inak ostanú so starým obsahom.
   Slovník ásan a úvody zostáv sú nižšie (ASANY, ZOSTAVY): bez zdravotných sľubov, len čo pozícia je a ako sa robí. */
import fs from "node:fs";
import path from "node:path";
import vm from "node:vm";
import { fileURLToPath } from "node:url";

const KOREN = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const WEB = "https://najdijogu.sk";
const DNES = new Date().toISOString().slice(0, 10);
const OG_OBR = WEB + "/og/najdijogu.png";

/* ---------- načítanie sekvencie.js (čisté konštanty, bez DOM) ---------- */
const zdroj = fs.readFileSync(path.join(KOREN, "sekvencie.js"), "utf8");
const D = vm.runInNewContext(zdroj + "\n;({ POZY, SEKVENCIE, REKVIZITY, REKVIZITY_TVAR, COUNT, COUNT_SK })", {});
const { POZY, SEKVENCIE, REKVIZITY, REKVIZITY_TVAR, COUNT } = D;

/* ---------- zostavy: slug, poradie a úvodný text (krátke cvičenia majú text priamo v sekvencie.js) ---------- */
const ZOSTAVY = {
  A: { slug: "pozdrav-slnku-a", h1: "Pozdrav slnku A (Surya Namaskara A)",
    uvod: "Surya Namaskara A je základ každej aštanga praxe: deväť pohybov (vinyás), každý na jeden nádych alebo výdych. Z vzpriameného stoja cez predklon, nízky klik a psa hlavou hore do psa hlavou dole, v ktorom sa drží päť dychov, a skokom späť do stoja. Tradične sa cvičí päťkrát za sebou.",
    pre: "Pre začiatočníkov aj pokročilých; začiatočník môže v nízkom kliku položiť kolená na zem a namiesto skoku prejsť krokom." },
  B: { slug: "pozdrav-slnku-b", h1: "Pozdrav slnku B (Surya Namaskara B)",
    uvod: "Surya Namaskara B má sedemnásť vinyás. Oproti pozdravu A pribúda stolička (Utkatasana) na začiatku a na konci a bojovník (Virabhadrasana A) na pravú a ľavú stranu, vždy prepojený nízkym klikom a psom hlavou hore a dole. Tradične sa cvičí päťkrát po pozdravoch A.",
    pre: "Náročnejší ako pozdrav A; odporúčame najprv zvládnuť plynulý pozdrav A vo svojom tempe dychu." },
  STOJ: { slug: "stojace-pozicie", h1: "Stojace pozície aštangy (fundamentálne pozície)",
    uvod: "Stojace pozície nasledujú po pozdravoch slnku: predklony Padangusthasana a Padahastasana, trojuholník a točený trojuholník, bočný uhol a točený bočný uhol, štyri varianty predklonu v širokom stoji (Prasarita Padottanasana A až D) a Parsvottanasana. V každej pozícii sa drží päť dychov, na obe strany.",
    pre: "Pre každého, kto zvláda pozdravy slnku; v predklonoch môžeš pokrčiť kolená." },
  ZAVER: { slug: "zaverecna-sekvencia", h1: "Záverečná sekvencia aštangy (finishing)",
    uvod: "Záverečná sekvencia uzatvára každú aštanga prax: stoj na lopatkách, pluh, kolená k ušiam, lotos na lopatkách, embryo, ryba, kotúľ dozadu, stoj na hlave, poloha dieťaťa, zviazaný lotos, jóga mudrá, lotos, zdvih v lotose a záverečné ležanie (Savasana).",
    pre: "Obsahuje obrátené pozície (stoj na lopatkách a na hlave). Pri vysokom krvnom tlaku, glaukóme, v tehotenstve, pri ťažkostiach krčnej chrbtice a bez skúsenosti ich vynechaj a cvič záver bez inverzií." },
  ZAVER_BEZ: { slug: "zaver-bez-inverzii", h1: "Záver bez inverzií: lotos a záverečné ležanie",
    uvod: "Skrátený záver bez obrátených pozícií: zviazaný lotos, jóga mudrá, lotos, zdvih v lotose a záverečné ležanie. Vhodná alternatíva k celej záverečnej sekvencii pre začiatočníkov.",
    pre: "Ak lotos nie je pohodlný, seď so skríženými nohami." },
  CHRBAT: { slug: "joga-na-zdravy-chrbat", h1: "Joga na chrbát: krátke cvičenie v ľahu a na štyroch" },
  VECER: { slug: "vecerna-joga-na-spanok", h1: "Večerná joga na spánok: pokojné cvičenie v sede a v ľahu" },
  KANCELARIA: { slug: "joga-v-kancelarii-na-stolicke", h1: "Joga v kancelárii: cvičenie na stoličke" },
  DYCH: { slug: "dychove-cvicenie", h1: "Dychové cvičenie: päť minút pokojného dýchania" },
};

/* ---------- slovník ásan: kľúč = sanskrit zo sekvencie.js (Prasarita A–D spolu) ---------- */
const ASANY = {
  "Samasthitiḥ": ["samasthiti", "Stoj", "Vzpriamený stoj, ktorým sa v aštange začína a končí každý pozdrav slnku: chodidlá spolu, ruky pri tele, váha rovnomerne na oboch chodidlách, pohľad k nosu."],
  "Ūrdhva Hastāsana": ["urdhva-hastasana", "Ruky hore", "Prvý pohyb pozdravu slnku A: s nádychom zdvihneš ruky cez strany nad hlavu, dlane sa stretnú a pohľad smeruje na palce."],
  "Uttānāsana": ["uttanasana", "Predklon v stoji", "Hlboký predklon zo stoja, dlane na zemi vedľa chodidiel a hlava k nohám. Kto nedosiahne, pokrčí kolená; chrbát nemusí byť rovný."],
  "Ardha Uttānāsana": ["ardha-uttanasana", "Polovičný predklon", "Z predklonu s nádychom zdvihneš hlavu a vyrovnáš chrbát, prsty ostávajú na zemi alebo na holeniach. Pohľad smeruje medzi obočie (tretie oko)."],
  "Chaturaṅga Daṇḍāsana": ["chaturanga-dandasana", "Nízky klik", "Telo v jednej línii tesne nad zemou, lakte pri tele, váha na dlaniach a prstoch na nohách. Začiatočník môže položiť kolená na zem."],
  "Ūrdhva Mukha Śvānāsana": ["urdhva-mukha-svanasana", "Pes hlavou hore", "Záklon na vystretých rukách: hrudník ide dopredu a hore, stehná sú nad zemou, chodidlá vystreté. Ramená ťahaj od uší."],
  "Adho Mukha Śvānāsana": ["adho-mukha-svanasana", "Pes hlavou dole", "Obrátené V: dlane a chodidlá na zemi, panva je najvyšším bodom. V aštange sa v pozdrave slnku drží päť dychov a pohľad smeruje k pupku. Päty nemusia byť na zemi."],
  "Utkaṭāsana": ["utkatasana", "Stolička", "Podrep s rukami nad hlavou, váha na pätách, kolená a chodidlá spolu. Prvý a posledný pohyb pozdravu slnku B."],
  "Vīrabhadrāsana A": ["virabhadrasana-a", "Bojovník I", "Výpad: predné koleno pokrčené nad členkom, zadná noha vystretá s pätou na zemi, ruky nad hlavou, pohľad na palce. V pozdrave slnku B sa robí na pravú aj ľavú stranu."],
  "Pādāṅguṣṭhāsana": ["padangusthasana", "Predklon s chytením palcov", "Prvá stojaca pozícia aštangy: chodidlá na šírku päste, predklon a ukazovák s prostredníkom chytia palce na nohách. S nádychom hlava hore, s výdychom predklon."],
  "Pādahastāsana": ["padahastasana", "Predklon s dlaňami pod chodidlami", "Nasleduje hneď po Padangusthasane: dlane vsunieš pod chodidlá, prsty na nohách siahajú k zápästiam, a predkloníš sa k nohám."],
  "Utthita Trikoṇāsana": ["utthita-trikonasana", "Trojuholník", "Široký stoj, predné chodidlo vytočené von, trup sa nakloní nad prednú nohu. Spodná ruka chytí palec na nohe alebo holeň, horná ruka smeruje k stropu a pohľad na ňu."],
  "Parivṛtta Trikoṇāsana": ["parivrtta-trikonasana", "Točený trojuholník", "Trojuholník s rotáciou trupu: opačná ruka ide k vonkajšej strane prednej nohy, druhá ruka hore, pohľad na hornú ruku."],
  "Utthita Pārśvakoṇāsana": ["utthita-parsvakonasana", "Bočný uhol", "Hlboký výpad do strany: predné koleno nad členkom, dlaň pri vonkajšej strane prednej nohy, horná ruka predĺžená šikmo nad hlavu."],
  "Parivṛtta Pārśvakoṇāsana": ["parivrtta-parsvakonasana", "Točený bočný uhol", "Bočný uhol s rotáciou trupu: opačná ruka ide k vonkajšej strane prednej nohy, horná ruka predĺžená nad hlavu, pohľad hore."],
  "Prasārita Pādottānāsana": ["prasarita-padottanasana", "Predklon v širokom stoji (A, B, C, D)", "Štyri varianty predklonu v širokom stoji s chodidlami rovnobežne: A s dlaňami na zemi, B s rukami v bok, C s rukami spojenými za chrbtom a D s chytením palcov na nohách. Temeno smeruje k zemi."],
  "Pārśvottānāsana": ["parsvottanasana", "Predklon nad prednú nohu", "Úzky výkročný stoj, dlane spojené za chrbtom (alebo chytené lakte) a predklon nad prednú nohu. Posledná zo stojacich pozícií pred ďalšou časťou zostavy."],
  "Sālamba Sarvāṅgāsana": ["salamba-sarvangasana", "Stoj na lopatkách (sviečka)", "Obrátená pozícia: nohy vystreté hore, váha na lopatkách a ramenách, nie na krku, dlane podopierajú chrbát. V aštange sa drží desať dychov. Pri ťažkostiach krčnej chrbtice, vysokom tlaku, glaukóme a v tehotenstve ju vynechaj."],
  "Halāsana": ["halasana", "Pluh", "Zo stoja na lopatkách položíš vystreté nohy za hlavu na zem, ruky môžu byť prepletené za chrbtom."],
  "Karṇapīḍāsana": ["karnapidasana", "Kolená k ušiam", "Z pluhu pokrčíš kolená a položíš ich k ušiam na zem, ruky ostávajú za chrbtom."],
  "Ūrdhva Padmāsana": ["urdhva-padmasana", "Lotos na lopatkách", "V stoji na lopatkách prekrížiš nohy do lotosu a dlane položíš pod kolená."],
  "Piṇḍāsana": ["pindasana", "Embryo (lotos k hrudi)", "Z lotosu na lopatkách spustíš kolená k hrudi a objímeš stehná rukami."],
  "Matsyāsana": ["matsyasana", "Ryba", "Vyrovnávacia pozícia po stoji na lopatkách: v ľahu na chrbte s nohami v lotose sa hrudník zdvihne, temeno sa oprie o zem a ruky chytia chodidlá."],
  "Uttāna Pādāsana": ["uttana-padasana", "Ryba s nohami hore", "Z ryby vystrieš nohy šikmo hore a ruky natiahneš rovnobežne s nohami, temeno ostáva na zemi."],
  "Chakrāsana": ["chakrasana", "Kotúľ dozadu", "Z ľahu na chrbte prekotúľaš nohy cez hlavu dozadu do nízkeho kliku. Kto si nie je istý, kotúľ vynechá a prejde na štyri."],
  "Śīrṣāsana": ["sirsasana", "Stoj na hlave", "Obrátená pozícia na predlaktiach s prepletenými prstami a temenom na zemi, váha je hlavne na predlaktiach. V aštange sa drží desať dychov. Bez skúsenosti a dozoru učiteľa ju nerob; pri vysokom tlaku, glaukóme, ťažkostiach krčnej chrbtice a v tehotenstve ju vynechaj."],
  "Ūrdhva Daṇḍāsana": ["urdhva-dandasana", "Stoj na hlave s nohami vodorovne", "V stoji na hlave spustíš vystreté nohy do vodorovnej polohy a držíš ich tam."],
  "Bālāsana": ["balasana", "Poloha dieťaťa", "Sed na pätách s čelom na zemi a rukami pri tele alebo pred sebou. Oddychová pozícia, do ktorej sa môžeš vrátiť kedykoľvek počas cvičenia."],
  "Baddha Padmāsana": ["baddha-padmasana", "Zviazaný lotos", "Sed v lotose, ruky sa prekrížia za chrbtom a chytia palce na nohách."],
  "Yoga Mudrā": ["yoga-mudra", "Jóga mudrá (predklon v zviazanom lotose)", "Zo zviazaného lotosu sa predkloníš a bradu alebo čelo položíš k zemi."],
  "Padmāsana": ["padmasana", "Lotos", "Sed so skríženými nohami, chodidlá ležia na opačných stehnách, dlane na kolenách. V záverečnej sekvencii sa drží desať dychov."],
  "Utpluthiḥ": ["utpluthih", "Zdvih v lotose", "Z lotosu sa zaprieš dlaňami o zem a zdvihneš celé telo nad podložku, desať dychov."],
  "Śavāsana": ["savasana", "Záverečné ležanie", "Ležíš na chrbte, ruky voľne pri tele dlaňami hore, oči zatvorené a dych voľný. Uzatvára každé cvičenie."],
  "Setu Bandhāsana": ["setu-bandhasana", "Mostík", "V ľahu na chrbte s pokrčenými kolenami a chodidlami na zemi pomaly zdvihneš panvu a zase ju položíš; v krátkom cvičení len do pohodlnej výšky."],
  "Ardha Apānāsana": ["ardha-apanasana", "Koleno k hrudi", "V ľahu na chrbte pritiahneš jedno koleno rukami k hrudi, druhá noha ostáva pokrčená s chodidlom na zemi."],
  "Apānāsana": ["apanasana", "Kolená k hrudi", "V ľahu na chrbte pritiahneš obe kolená rukami k hrudi a jemne ich priťahuješ s výdychom."],
  "Bitilāsana": ["bitilasana", "Krava", "Na štyroch s nádychom necháš brucho klesnúť k zemi a hrudník posunieš dopredu. Strieda sa s mačkou."],
  "Mārjaryāsana": ["marjaryasana", "Mačka", "Na štyroch s výdychom vyhrbíš chrbát do oblúka a bradu priblížiš k hrudi. Strieda sa s kravou; dá sa robiť aj na stoličke."],
  "Sukhāsana": ["sukhasana", "Pohodlný sed", "Sed so skríženými nohami, chrbát vzpriamený, ruky na kolenách. Ak je to nepohodlné, sadni si na zrolovanú deku."],
  "Parivṛtta Sukhāsana": ["parivrtta-sukhasana", "Rotácia v sede", "V pohodlnom sede s nádychom predĺžiš chrbát a s výdychom sa jemne otočíš do strany, len kam je to pohodlné."],
  "Supta Baddha Koṇāsana": ["supta-baddha-konasana", "Motýľ v ľahu", "V ľahu na chrbte spojíš chodidlá a necháš kolená voľne klesnúť do strán, bez napätia v bedrách."],
};
const zakladSan = s => s.replace(/ [A-D]$/, "").replace(/^(Vīrabhadrāsana) A$/, "$1 A");
const kluc = san => (ASANY[san] ? san : ASANY[zakladSan(san)] ? zakladSan(san) : null);

/* ---------- pomôcky ---------- */
const h = s => String(s ?? "").replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
const prvy = s => (s ? s[0].toUpperCase() + s.slice(1) : s);
const cislo = n => String(Math.round(n * 10) / 10).replace(".", ",");
const DR = { "tretie oko": "medzi obočie (tretie oko)", hore: "hore", palce: "na palce rúk", nos: "na špičku nosa", pupok: "na pupok", "pravá ruka": "na pravú ruku", "ľavá ruka": "na ľavú ruku", "ruka hore": "na hornú ruku", "oči zatvorené": "oči zatvorené" };

/* rovnaký výpočet trvania ako app.js (zostavProgram) pri predvolenom nastavení: tempo 5/5 s, 3 kolá, pes 5, výdrž 5 */
const PREDV = { in: 5, out: 5, kola: 3, pes: 5, drz: 5 };
function rozvin(b) {
  const S = SEKVENCIE[b], out = [];
  S.kroky.forEach(k => { const sk = k.opak ? k : { opak: 1, kroky: [k] }; for (let r = 1; r <= sk.opak; r++) sk.kroky.forEach(x => out.push({ ...x, tip: x.tip || sk.tip })); });
  return out;
}
function trvanie(b) {
  const S = SEKVENCIE[b], T = S.tempo || PREDV, kol = S.kola ? PREDV.kola : 1, volny = (T.in + T.out) / 2;
  const prog = []; for (let i = 0; i < kol; i++) prog.push(...rozvin(b));
  let sek = 0;
  prog.forEach((x, j) => {
    const hold = x.hold === "pes" ? PREDV.pes : x.hold === "drz" ? PREDV.drz : (+x.hold || 0);
    const dl = x.d === "volne" ? (x.trv || 1) * volny : x.d === "in" ? T.in : T.out;
    if (S.kratky) { sek += dl + hold * volny; return; }
    const d2 = prog[j + 1], faz = hold ? 2 * hold - (d2 && d2.d === x.d ? 1 : 0) : 0;
    sek += dl + hold * (T.in + T.out) - (faz % 2 ? (x.d === "in" ? T.in : T.out) : 0);
  });
  return Math.max(1, Math.round(sek / 60));
}

/* ---------- statická postava (tie isté body a čiary ako postava.js) ---------- */
function body(nazov, zrk) {
  const p = POZY[nazov]; if (!p) return null;
  const o = {};
  if (zrk === "nohy") { for (const k in p) o[k] = [...p[k]]; for (const [a, b] of [["kL", "kR"], ["fL", "fR"], ["eL", "eR"], ["wL", "wR"]]) [o[a], o[b]] = [o[b], o[a]]; }
  else for (const k in p) o[k] = zrk ? [254 - p[k][0], p[k][1]] : [...p[k]];
  if (!o.s) o.s = [(o.n[0] + o.p[0]) / 2, (o.n[1] + o.p[1]) / 2];
  return o;
}
function svg(nazov, zrk, popis, trieda = "fig") {
  const p = body(nazov, zrk); if (!p) return "";
  const pl = ks => ks.map(k => p[k].map(v => Math.round(v * 10) / 10).join(",")).join(" ");
  const r = REKVIZITY[nazov], tvar = r && REKVIZITY_TVAR[r];
  return `<svg class="${trieda}" viewBox="0 0 254 200" role="img" aria-label="${h(popis)}"><line x1="4" y1="181" x2="250" y2="181" class="zem"/>` +
    (tvar ? `<path d="${tvar}" class="rekv"${zrk === true ? ' transform="translate(254 0) scale(-1 1)"' : ""}/>` : "") +
    `<g class="telo"><polyline points="${pl(["p", "kL", "fL"])}" class="vzadu"/><polyline points="${pl(["n", "eL", "wL"])}" class="vzadu"/>` +
    `<polyline points="${pl(["n", "s", "p"])}"/><polyline points="${pl(["p", "kR", "fR"])}"/><polyline points="${pl(["n", "eR", "wR"])}"/>` +
    `<circle cx="${p.h[0]}" cy="${p.h[1]}" r="9"/></g></svg>`;
}

/* ---------- šablóna stránky ---------- */
const LOGO = `<svg class="logo-znak" viewBox="0 0 112 112" aria-hidden="true"><path d="M56 6c-24 0-40 17-40 39 0 28 40 60 40 60s40-32 40-60c0-22-16-39-40-39z" fill="#1f6f5a"/><g fill="none" stroke="#f3efe4" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><circle cx="56" cy="22" r="6.5" fill="#f3efe4" stroke="none"/><path d="M56 31v30M56 40l-12-13M56 40l12-13M56 61v24M56 61l11 8-11 7"/></g></svg>`;
function stranka({ url, titul, popis, ld, telo, typ = "article" }) {
  return `<!DOCTYPE html>
<html lang="sk">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${h(titul)}</title>
<meta name="description" content="${h(popis)}">
<link rel="canonical" href="${WEB}${url}">
<meta property="og:type" content="${typ}"><meta property="og:site_name" content="najdijogu.sk"><meta property="og:locale" content="sk_SK">
<meta property="og:title" content="${h(titul)}"><meta property="og:description" content="${h(popis)}"><meta property="og:url" content="${WEB}${url}">
<meta property="og:image" content="${OG_OBR}"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#0f1a17">
<link rel="icon" href="/ikona.svg" type="image/svg+xml">
<link rel="stylesheet" href="/style.css"><link rel="stylesheet" href="/cvicenia/cvicenia.css?v=2">
<script type="application/ld+json">${JSON.stringify({ "@context": "https://schema.org", "@graph": ld }).replace(/</g, "\\u003c")}</script>
</head>
<body class="seo-web">
<header class="hlavicka"><a class="logo" href="/">${LOGO}najdi<b>jogu</b><span class="tld">.sk</span></a><nav class="hlavicka-nav"><a href="/#kratke">Krátke cvičenie</a><a href="/cvicenia/">Zostavy</a><a href="/asany/">Ásany</a><a href="/jogovne/">Jogovne</a></nav></header>
<main class="sw">
${telo}
</main>
<footer class="pata">© 2026 najdijogu.sk · Slovensko · Česko · <a href="/cvicenia/">Zostavy</a> · <a href="/asany/">Slovník ásan</a> · <a href="/jogovne/">Jogovne</a> · <a href="/pravne/ochrana-udajov.html">Ochrana údajov</a> · <a href="/pravne/podmienky.html">Podmienky</a> · <a href="mailto:info@najdijogu.sk">info@najdijogu.sk</a></footer>
<script src="https://kollego.sk/ekosystem/ekosystem.js" defer></script>
<script src="https://kollego.sk/ekosystem/pripomienky.php?w=najdijogu.sk" defer></script>
</body>
</html>
`;
}
const ORG = { "@type": "Organization", "@id": WEB + "/#org", name: "najdijogu.sk", url: WEB + "/", logo: WEB + "/logo/najdijogu-znak.svg" };
const omrvinky = (zoz) => ({ "@type": "BreadcrumbList", itemListElement: zoz.map(([n, u], i) => ({ "@type": "ListItem", position: i + 1, name: n, item: WEB + u })) });
const omrvinkyHtml = zoz => `<nav class="omrvinky" aria-label="Omrvinky">${zoz.map(([n, u], i) => i < zoz.length - 1 ? `<a href="${u}">${h(n)}</a>` : `<span>${h(n)}</span>`).join(" › ")}</nav>`;
const BEZP = `<p class="upoz"><b>Cvičenie nenahrádza lekársku starostlivosť.</b> Cvič len v pohodlnom rozsahu, nikdy do bolesti, a dych nezadržiavaj. Pri zdravotných ťažkostiach, v tehotenstve alebo po zranení sa vopred poraď s lekárom.</p>`;

/* ---------- index ásan: kde sa ktorá vyskytuje ---------- */
const PORADIE = ["A", "B", "STOJ", "ZAVER", "ZAVER_BEZ", "CHRBAT", "VECER", "KANCELARIA", "DYCH"].filter(b => SEKVENCIE[b]);
const vyskyt = {}; // kľúč ásany → { b: [kroky] }
for (const b of PORADIE) rozvin(b).forEach(k => { const kk = k.san && kluc(k.san); if (!kk) return; (vyskyt[kk] ??= {}); (vyskyt[kk][b] ??= []).push(k); });
const neznáme = [...new Set(PORADIE.flatMap(b => rozvin(b)).filter(k => k.san && !kluc(k.san)).map(k => k.san))];
if (neznáme.length) { console.error("Chýba popis v ASANY pre: " + neznáme.join(", ") + " — doplň ich do nastroje/seo-generuj.mjs"); process.exit(1); }
const asanaUrl = kk => `/asany/${ASANY[kk][0]}/`;
const zostavaUrl = b => `/cvicenia/${ZOSTAVY[b].slug}/`;
const nazovZostavy = b => SEKVENCIE[b].nazovSk + (SEKVENCIE[b].nazov !== SEKVENCIE[b].nazovSk ? ` (${SEKVENCIE[b].nazov})` : "");
const uvodZostavy = b => ZOSTAVY[b].uvod || SEKVENCIE[b].text || "";

/* ---------- stránka zostavy ---------- */
function popisKroku(k, S) {
  const dych = k.d === "in" ? "nádych" : k.d === "out" ? "výdych" : "voľný dych";
  const hold = k.hold === "pes" ? PREDV.pes : k.hold === "drz" ? PREDV.drz : (+k.hold || 0);
  return { dych, hold, cnt: !S.kratky && k.c ? COUNT[k.c] && COUNT[k.c][0] : "" };
}
function krokHtml(k, S, b) {
  const { dych, hold, cnt } = popisKroku(k, S), kk = k.san && kluc(k.san);
  const meno = kk ? `<a href="${asanaUrl(kk)}">${h(k.san)}</a>` : "";
  return `<li class="krok">${svg(k.poza, k.zrkadlo, (k.sk || "") + (k.san ? " – " + k.san : ""))}<div><p class="krok-sk"><span class="dych ${k.d}">${dych}${cnt ? ` · ${h(cnt)} (${k.c})` : ""}</span> ${h(prvy(k.sk || ""))}</p>` +
    `<p class="krok-meta">${meno}${meno && k.vysl ? ` <span class="tlm">[${h(k.vysl)}]</span>` : ""}${k.dr ? `${meno ? " · " : ""}pohľad ${h(DR[k.dr] || k.dr)}` : ""}${hold ? ` · výdrž ${hold} ${hold === 1 ? "dych" : hold < 5 ? "dychy" : "dychov"}` : ""}</p>` +
    `${k.tip ? `<p class="krok-tip">${h(k.tip)}</p>` : ""}</div></li>`;
}
function zostavaStranka(b) {
  const S = SEKVENCIE[b], Z = ZOSTAVY[b], url = zostavaUrl(b), min = trvanie(b), T = S.tempo || PREDV;
  const obsah = [];
  S.kroky.forEach(k => {
    if (k.opak) obsah.push(`<li class="skupina"><p class="skup-h">${k.opak}× opakuj${k.tip ? ` <span class="tlm">· ${h(k.tip)}</span>` : ""}</p><ol>${k.kroky.map(x => krokHtml({ ...x, tip: x.tip }, S, b)).join("")}</ol></li>`);
    else obsah.push(krokHtml(k, S, b));
  });
  const asany = [...new Set(rozvin(b).map(k => k.san && kluc(k.san)).filter(Boolean))];
  const kroky = [];
  S.kroky.forEach(k => { if (k.opak) kroky.push({ "@type": "HowToStep", name: `${k.opak}× ${k.kroky.map(x => x.kr || x.sk).filter(Boolean).join(" – ")}`, text: k.kroky.map(x => prvy(x.sk)).join(". ") + "." }); else kroky.push({ "@type": "HowToStep", name: prvy(k.sk), text: `${prvy(k.sk)} (${k.d === "in" ? "nádych" : k.d === "out" ? "výdych" : "voľný dych"})${k.san ? ` – ${k.san}` : ""}.` }); });
  const titul = `${Z.h1} | najdijogu.sk`;
  const popis = (uvodZostavy(b).split(/(?<=\.)\s/)[0] + ` Asi ${min} min, krok za krokom s dychom.`).slice(0, 158);
  const tempoTxt = `nádych ${cislo(T.in)} s, výdych ${cislo(T.out)} s`;
  const telo = `${omrvinkyHtml([["najdijogu.sk", "/"], ["Zostavy", "/cvicenia/"], [S.nazovSk, url]])}
<article class="zostava">
<header class="sw-hlava">${svg(S.zaciatok || S.kroky[0].poza || "samasthiti", false, S.nazovSk, "fig velka")}<div>
<p class="nadpis-mini">${S.kratky ? "Krátke cvičenie" : "Aštanga joga"} · asi ${min} min</p>
<h1>${h(Z.h1)}</h1>
<p class="perex">${h(uvodZostavy(b))}</p>
<ul class="fakty"><li><b>Trvanie:</b> asi ${min} minút${S.kola ? ` (${PREDV.kola} kolá)` : ""}</li><li><b>Tempo dychu:</b> ${tempoTxt} (meníš ho v appke)</li><li><b>Poloha:</b> ${h(S.popis)}</li><li><b>Pomôcky:</b> ${b === "KANCELARIA" ? "pevná stolička bez koliesok" : "podložka na jogu, prípadne deka"}</li></ul>
<p class="akcie"><a class="btn primar" href="/#start=${b}">▶ Cvičiť s hlasom a postavou</a></p>
</div></header>
${Z.pre ? `<p class="pre">${h(Z.pre)}</p>` : ""}
${BEZP}
<h2>Postup krok za krokom</h2>
<p class="drobne">${S.kratky ? "Pohyby idú v pokojnom dychu, výdrže vo voľnom dychu." : "Každý pohyb je na jeden nádych alebo výdych (vinyása). Číslo je tradičné sanskritské počítanie (ekam, dve, trīṇi…): nepárne nádych, párne výdych."}</p>
<ol class="kroky">${obsah.join("\n")}</ol>
<h2>Ásany v tejto zostave</h2>
<ul class="chipy-odkazy">${asany.map(kk => `<li><a href="${asanaUrl(kk)}">${h(ASANY[kk][1])} <span class="tlm">${h(kk)}</span></a></li>`).join("")}</ul>
<h2>Ďalšie zostavy</h2>
<ul class="chipy-odkazy">${PORADIE.filter(x => x !== b).map(x => `<li><a href="${zostavaUrl(x)}">${h(SEKVENCIE[x].nazovSk)}</a></li>`).join("")}</ul>
</article>`;
  const ld = [ORG, omrvinky([["najdijogu.sk", "/"], ["Zostavy", "/cvicenia/"], [S.nazovSk, url]]),
    { "@type": "HowTo", "@id": WEB + url + "#postup", name: Z.h1, description: uvodZostavy(b), url: WEB + url, inLanguage: "sk", totalTime: `PT${min}M`,
      image: OG_OBR, supply: [{ "@type": "HowToSupply", name: b === "KANCELARIA" ? "stolička" : "podložka na jogu" }], step: kroky,
      about: { "@type": "ExercisePlan", name: S.nazovSk, exerciseType: S.kratky ? "joga, krátke cvičenie" : "aštanga joga", activityDuration: `PT${min}M` },
      publisher: { "@id": WEB + "/#org" } }];
  return { url, html: stranka({ url, titul, popis, ld, telo }) };
}

/* ---------- stránka ásany ---------- */
function asanaStranka(kk) {
  const [slug, sk, opis] = ASANY[kk], url = asanaUrl(kk), vy = vyskyt[kk] || {};
  const prve = Object.values(vy)[0] || [];
  const vysl = (prve.find(k => k.vysl) || {}).vysl || "";
  const varianty = [...new Set(prve.map(k => k.san))];
  /* pózy na obrázku: rôzne polohy postavy v poradí, ako idú v prvej zostave (max 4) */
  const pozy = []; for (const k of prve) { const id = k.poza + "|" + (k.zrkadlo || ""); if (!pozy.find(x => x.id === id)) pozy.push({ id, k }); }
  const hlavna = (prve.find(k => k.hold) || prve[prve.length - 1] || {});
  const zostavy = Object.keys(vy);
  const kroky = (b) => { const S = SEKVENCIE[b]; return vy[b].filter((k, i, a) => a.findIndex(x => x.sk === k.sk && x.d === k.d) === i).slice(0, 10).map(k => { const { dych, hold } = popisKroku(k, S); return `<li><span class="dych ${k.d}">${dych}</span> ${h(prvy(k.sk))}${k.dr ? ` <span class="tlm">· pohľad ${h(DR[k.dr] || k.dr)}</span>` : ""}${hold ? ` <span class="tlm">· výdrž ${hold}</span>` : ""}</li>`; }).join(""); };
  const tipy = [...new Set(Object.values(vy).flat().map(k => k.tip).filter(Boolean))];
  const titul = `${sk} – ${kk}: ako na to | najdijogu.sk`;
  const popis = `${kk} (${sk.toLowerCase()}): ${opis}`.slice(0, 158);
  const telo = `${omrvinkyHtml([["najdijogu.sk", "/"], ["Ásany", "/asany/"], [sk, url]])}
<article class="asana">
<header class="sw-hlava">${svg(hlavna.poza || "samasthiti", hlavna.zrkadlo, sk + " – " + kk, "fig velka")}<div>
<p class="nadpis-mini">Ásana · ${h(varianty.join(", "))}</p>
<h1>${h(sk)} <span class="san">${h(kk)}</span></h1>
${vysl ? `<p class="vysl">Výslovnosť: <b>${h(vysl.replace(/ [áéc]é?$/, ""))}</b></p>` : ""}
<p class="perex">${h(opis)}</p>
<p class="akcie"><a class="btn primar" href="${zostavaUrl(zostavy[0])}">Cvičiť v zostave ${h(SEKVENCIE[zostavy[0]].nazovSk)}</a></p>
</div></header>
${pozy.length > 1 ? `<div class="pozy">${pozy.slice(0, 4).map(({ k }) => `<figure>${svg(k.poza, k.zrkadlo, prvy(k.sk))}<figcaption>${h(prvy(k.sk))}</figcaption></figure>`).join("")}</div>` : ""}
<h2>Ako na to: pohyb s dychom</h2>
${zostavy.map(b => `<h3>V zostave <a href="${zostavaUrl(b)}">${h(SEKVENCIE[b].nazovSk)}</a></h3><ol class="pohyb">${kroky(b)}</ol>`).join("\n")}
${tipy.length ? `<h2>Na čo dať pozor</h2><ul>${tipy.map(t => `<li>${h(t)}</li>`).join("")}</ul>` : ""}
${BEZP}
<h2>Kde ju nájdeš</h2>
<ul class="chipy-odkazy">${zostavy.map(b => `<li><a href="${zostavaUrl(b)}">${h(nazovZostavy(b))}</a></li>`).join("")}</ul>
<p><a href="/asany/">‹ Celý slovník ásan</a></p>
</article>`;
  const ld = [ORG, omrvinky([["najdijogu.sk", "/"], ["Ásany", "/asany/"], [sk, url]]),
    { "@type": "DefinedTerm", "@id": WEB + url + "#asana", name: kk, alternateName: [sk, vysl].filter(Boolean), description: opis, url: WEB + url, inLanguage: "sk",
      inDefinedTermSet: { "@type": "DefinedTermSet", "@id": WEB + "/asany/#slovnik", name: "Slovník ásan najdijogu.sk", url: WEB + "/asany/" } },
    { "@type": "WebPage", "@id": WEB + url, url: WEB + url, name: titul, inLanguage: "sk", about: { "@id": WEB + url + "#asana" }, isPartOf: { "@id": WEB + "/#web" } }];
  return { url, html: stranka({ url, titul, popis, ld, telo }) };
}

/* ---------- prehľady ---------- */
function kartaZostavy(b) {
  const S = SEKVENCIE[b];
  return `<a class="sw-karta" href="${zostavaUrl(b)}">${svg(S.zaciatok || "samasthiti", false, S.nazovSk)}<span><b>${h(S.nazovSk)}</b><span class="tlm">${S.kratky ? "krátke cvičenie" : "aštanga"} · asi ${trvanie(b)} min · ${h(S.popis)}</span><span class="opis">${h(uvodZostavy(b).split(/(?<=\.)\s/)[0])}</span></span></a>`;
}
function zostavyIndex() {
  const url = "/cvicenia/", krat = PORADIE.filter(b => SEKVENCIE[b].kratky), ast = PORADIE.filter(b => !SEKVENCIE[b].kratky);
  const titul = "Joga doma: zostavy aštangy a krátke cvičenia krok za krokom | najdijogu.sk";
  const popis = "Pozdrav slnku A a B, stojace pozície, záverečná sekvencia a krátke cvičenia na chrbát, večer, do kancelárie a na dych. Každý krok s dychom a obrázkom.";
  const telo = `${omrvinkyHtml([["najdijogu.sk", "/"], ["Zostavy", url]])}
<h1>Zostavy na cvičenie jogy doma</h1>
<p class="perex">Každá zostava krok za krokom: obrysová postava ukáže polohu, pri každom pohybe vidíš, či ide na nádych alebo výdych, kam smeruje pohľad (drishti) a koľko dychov v pozícii ostať. V <a href="/">aplikácii najdijogu.sk</a> ju potom zacvičíš so slovenským hlasom a metronómom dychu, zadarmo a bez registrácie.</p>
<h2>Krátke cvičenia (5 až 12 minút)</h2>
<div class="sw-karty">${krat.map(kartaZostavy).join("")}</div>
<h2>Aštanga joga</h2>
<p>Tradičné poradie aštanga praxe: pozdravy slnku A a B, stojace pozície a záverečná sekvencia. Počítanie vinyás podľa Pattabhi Joisa a Sharatha Joisa.</p>
<div class="sw-karty">${ast.map(kartaZostavy).join("")}</div>
${BEZP}
<p>Všetky pozície s výslovnosťou nájdeš v <a href="/asany/">slovníku ásan</a>.</p>`;
  const ld = [ORG, omrvinky([["najdijogu.sk", "/"], ["Zostavy", url]]),
    { "@type": "CollectionPage", "@id": WEB + url, url: WEB + url, name: titul, description: popis, inLanguage: "sk", isPartOf: { "@id": WEB + "/#web" },
      mainEntity: { "@type": "ItemList", itemListElement: PORADIE.map((b, i) => ({ "@type": "ListItem", position: i + 1, name: SEKVENCIE[b].nazovSk, url: WEB + zostavaUrl(b) })) } }];
  return { url, html: stranka({ url, titul, popis, ld, telo, typ: "website" }) };
}
function asanyIndex() {
  const url = "/asany/", kl = Object.keys(vyskyt).sort((a, b) => ASANY[a][1].localeCompare(ASANY[b][1], "sk"));
  const titul = "Slovník ásan: názvy jogových pozícií slovensky a v sanskrite | najdijogu.sk";
  const popis = `${kl.length} jogových pozícií (ásan) zo zostáv aštangy a krátkych cvičení: slovenský názov, sanskrit, výslovnosť, obrázok a postup s dychom.`;
  const telo = `${omrvinkyHtml([["najdijogu.sk", "/"], ["Ásany", url]])}
<h1>Slovník ásan</h1>
<p class="perex">Jogové pozície (ásany), ktoré cvičíš v najdijogu.sk: slovenský názov, sanskritský názov s výslovnosťou a odkaz na postup s dychom a obrázkom.</p>
<table class="slovnik"><thead><tr><th>Slovensky</th><th>Sanskrit</th><th>Výslovnosť</th><th>Zostavy</th></tr></thead><tbody>
${kl.map(kk => { const v = Object.values(vyskyt[kk])[0].find(k => k.vysl); return `<tr><td><a href="${asanaUrl(kk)}">${h(ASANY[kk][1])}</a></td><td lang="sa-Latn">${h(kk)}</td><td>${h(v ? v.vysl.replace(/ [áéc]é?$/, "") : "")}</td><td>${Object.keys(vyskyt[kk]).map(b => `<a href="${zostavaUrl(b)}">${h(SEKVENCIE[b].nazovSk)}</a>`).join(", ")}</td></tr>`; }).join("\n")}
</tbody></table>`;
  const ld = [ORG, omrvinky([["najdijogu.sk", "/"], ["Ásany", url]]),
    { "@type": "DefinedTermSet", "@id": WEB + "/asany/#slovnik", name: "Slovník ásan najdijogu.sk", url: WEB + url, inLanguage: "sk", description: popis,
      hasDefinedTerm: kl.map(kk => ({ "@type": "DefinedTerm", name: kk, alternateName: ASANY[kk][1], url: WEB + asanaUrl(kk) })) }];
  return { url, html: stranka({ url, titul, popis, ld, telo, typ: "website" }) };
}

/* ---------- llms.txt + llms-full.txt ---------- */
function llms() {
  const zost = PORADIE.map(b => `- [${SEKVENCIE[b].nazovSk}](${WEB}${zostavaUrl(b)}): ${SEKVENCIE[b].kratky ? "krátke cvičenie" : "aštanga"}, asi ${trvanie(b)} min, ${SEKVENCIE[b].popis}. ${uvodZostavy(b).split(/(?<=\.)\s/)[0]}`).join("\n");
  const as = Object.keys(vyskyt).map(kk => `- [${ASANY[kk][1]} – ${kk}](${WEB}${asanaUrl(kk)})`).join("\n");
  const kratky = `# najdijogu.sk

> Bezplatná webová aplikácia na cvičenie jogy doma v tempe vlastného dychu (Slovensko, Česko, po slovensky). Obrysová postava predcvičí každý cvik, slovenský hlas povie pokyn a metronóm naznačí nádych a výdych. Aštanga joga (pozdrav slnku A a B, stojace pozície, záverečná sekvencia) a krátke cvičenia na 5 až 12 minút (chrbát, večer na spánok, kancelária na stoličke, dych). Na mobile, tablete aj televízore, bez registrácie, funguje offline. K tomu adresár jogovní (jogových štúdií) na Slovensku a v Česku.

Prevádzkovateľ: BM Elektro, s.r.o. (divízia Kollego Digital), Banská Bystrica, Slovensko. Kontakt: info@najdijogu.sk.
Zdravotné upozornenie: cvičenie nenahrádza lekársku starostlivosť; texty nesľubujú liečbu.

## Aplikácia

- [Cvičenie a dychový tréner](${WEB}/): aplikácia priamo na úvodnej stránke (nastavenie tempa dychu, výber zostáv, režim tablet a televízor)
- [Zostavy krok za krokom](${WEB}/cvicenia/): všetky zostavy s dychom, pohľadom (drishti) a obrázkami
- [Slovník ásan](${WEB}/asany/): slovenské a sanskritské názvy jogových pozícií s výslovnosťou

## Zostavy

${zost}

## Jogovne

- [Adresár jogovní](${WEB}/jogovne/): jogové štúdiá podľa polohy, štýlu a kraja; profily so službami, cenami a článkami
- [Pre majiteľov jogovní](${WEB}/pre-jogovne): čo prináša profil v adresári, ceny a postup prevzatia
- [Prihlásiť jogovňu](${WEB}/jogovne/pridat): bezplatný profil pre jogové štúdiá

## Ásany

${as}

## Optional

- [Celý obsah zostáv v texte](${WEB}/llms-full.txt)
- [Sitemap](${WEB}/sitemap.xml)
- [Ochrana údajov](${WEB}/pravne/ochrana-udajov.html) · [Podmienky](${WEB}/pravne/podmienky.html)
`;
  const plny = [`# najdijogu.sk – zostavy jogy krok za krokom\n\n> Úplný textový obsah zostáv z ${WEB}/cvicenia/ (vygenerované ${DNES}). Pohyb „nádych/výdych" = jeden pohyb na jeden dych; výdrž = počet dychov v pozícii. Predvolené tempo aštangy 5 s nádych a 5 s výdych, mení sa v aplikácii.\n`];
  for (const b of PORADIE) {
    const S = SEKVENCIE[b], T = S.tempo || PREDV;
    plny.push(`## ${ZOSTAVY[b].h1}\n\nURL: ${WEB}${zostavaUrl(b)}\nTrvanie: asi ${trvanie(b)} min${S.kola ? ` (${PREDV.kola} kolá)` : ""} · tempo nádych ${cislo(T.in)} s, výdych ${cislo(T.out)} s · ${S.popis}\n\n${uvodZostavy(b)}${ZOSTAVY[b].pre ? "\n\n" + ZOSTAVY[b].pre : ""}\n`);
    let i = 0;
    S.kroky.forEach(k => {
      const riadok = (x, odsad) => { const { dych, hold, cnt } = popisKroku(x, S); return `${odsad}${odsad ? "-" : ++i + "."} ${dych}${cnt ? ` (${cnt})` : ""}: ${prvy(x.sk)}${x.san ? ` – ${x.san}` : ""}${x.dr ? `, pohľad ${DR[x.dr] || x.dr}` : ""}${hold ? `, výdrž ${hold} dychov` : ""}${x.tip ? ` (${x.tip})` : ""}`; };
      if (k.opak) plny.push(`${++i}. ${k.opak}× opakuj${k.tip ? ` (${k.tip})` : ""}:\n${k.kroky.map(x => riadok(x, "   ")).join("\n")}`);
      else plny.push(riadok(k, ""));
    });
    plny.push("");
  }
  plny.push(`## Slovník ásan\n`);
  for (const kk of Object.keys(vyskyt)) plny.push(`- ${ASANY[kk][1]} (${kk}): ${ASANY[kk][2]} ${WEB}${asanaUrl(kk)}`);
  return { kratky, plny: plny.join("\n") + "\n" };
}

/* ---------- zápis ---------- */
const stranky = [zostavyIndex(), asanyIndex(), ...PORADIE.map(zostavaStranka), ...Object.keys(vyskyt).map(asanaStranka)];
const zoznamF = path.join(KOREN, "seo-stranky.json");
const stary = fs.existsSync(zoznamF) ? JSON.parse(fs.readFileSync(zoznamF, "utf8")) : [];
const novy = [];
/* zmazať stránky, ktoré už nevznikajú (premenovaná ásana/zostava) */
for (const s of stary) if (!stranky.find(x => x.url === s.url)) { const d = path.join(KOREN, s.url); if (fs.existsSync(path.join(d, "index.html"))) { fs.rmSync(path.join(d, "index.html")); try { fs.rmdirSync(d); } catch (e) {} } }
for (const s of stranky) {
  const f = path.join(KOREN, s.url, "index.html"); fs.mkdirSync(path.dirname(f), { recursive: true });
  const bol = fs.existsSync(f) ? fs.readFileSync(f, "utf8") : null;
  const st = stary.find(x => x.url === s.url);
  if (bol !== s.html) fs.writeFileSync(f, s.html);
  novy.push({ url: s.url, lastmod: bol === s.html && st ? st.lastmod : DNES, priorita: s.url.split("/").length > 3 ? 0.6 : 0.8 });
}
fs.writeFileSync(zoznamF, JSON.stringify(novy, null, 1) + "\n");
const L = llms();
fs.writeFileSync(path.join(KOREN, "llms.txt"), L.kratky);
fs.writeFileSync(path.join(KOREN, "llms-full.txt"), L.plny);
console.log(`hotovo: ${stranky.length} stránok (${PORADIE.length} zostáv, ${Object.keys(vyskyt).length} ásan) + llms.txt, llms-full.txt, seo-stranky.json`);
