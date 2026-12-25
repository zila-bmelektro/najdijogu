/* Generuje studio/lib/uzemie-data.php (kraje, okresy, obce pre mapu jogovní). Spúšťa sa len pri zmene územia, nie pri nasadení.
   Zdroje (stiahnuť mimo repa):
   - hranice okresov: ZBGIS (ÚGKK SR) ako GeoJSON, https://github.com/drakh/slovakia-gps-data → GeoJSON/epsg_4326/districts_epsg_4326.geojson
   - obce: Wikidata cez npm balík @geomelon/slovakia (CC0) → data.json
   - mapshaper (npm) na zjednodušenie hraníc bez medzier medzi okresmi
   Použitie: node nastroje/mapa-generuj.mjs <districts.geojson> <data.json> <cesta k bin/mapshaper> */
import { readFileSync, writeFileSync, mkdtempSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const [fOkresy, fObce, mapshaper] = process.argv.slice(2);
if (!mapshaper) { console.error('Použitie: node nastroje/mapa-generuj.mjs <districts.geojson> <data.json> <mapshaper>'); process.exit(1); }
const KRAJE = { 1: 'Bratislavský kraj', 2: 'Trnavský kraj', 3: 'Trenčiansky kraj', 4: 'Nitriansky kraj', 5: 'Žilinský kraj', 6: 'Banskobystrický kraj', 7: 'Prešovský kraj', 8: 'Košický kraj' };
/* body z Wikidata, ktoré padnú tesne za zjednodušenú hranicu alebo majú zlé súradnice */
const OPRAVY = { 'Michaľany': 811, 'Veľké Slemence': 807, 'Pastovce': 402 };
const BREZANY_ZA = [49.1889, 18.6733]; // Brezany pri Žiline, vo Wikidata majú polohu Brežian pri Prešove
const VOJENSKE = ['Lešť', 'Záhorie', 'Valaškovce'];
const slug = s => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');

const okresy = JSON.parse(readFileSync(fOkresy, 'utf8'));
/* päť bratislavských a štyri košické okresy spájame do jedného mesta */
for (const f of okresy.features) {
  let id = f.properties.IDN3, nazov = f.properties.NM3.replace(' - ', '-');
  if (id <= 105) { id = 101; nazov = 'Bratislava'; }
  if (id >= 802 && id <= 805) { id = 802; nazov = 'Košice'; }
  f.properties = { id, nazov, kraj: Math.floor(id / 100) };
}
const vnutri = (p, r) => { let c = false; for (let i = 0, j = r.length - 1; i < r.length; j = i++) if ((r[i][1] > p[1]) !== (r[j][1] > p[1]) && p[0] < (r[j][0] - r[i][0]) * (p[1] - r[i][1]) / (r[j][1] - r[i][1]) + r[i][0]) c = !c; return c; };
const cast = g => g.type === 'Polygon' ? [g.coordinates] : g.coordinates;
const okresBodu = p => okresy.features.find(f => cast(f.geometry).some(P => vnutri(p, P[0]) && !P.slice(1).some(d => vnutri(p, d))))?.properties.id;

/* projekcia: 1000 jednotiek na šírku Slovenska */
const Z = 16.83, S = 49.62, K = 1000 / (22.57 - 16.83), KY = K / Math.cos(48.7 * Math.PI / 180);
const bod = ([lng, lat]) => [+((lng - Z) * K).toFixed(1), +((S - lat) * KY).toFixed(1)];

const dir = mkdtempSync(join(tmpdir(), 'mapa-'));
writeFileSync(join(dir, 'o.json'), JSON.stringify(okresy));
const ms = (...a) => execFileSync(mapshaper, a, { stdio: ['ignore', 'ignore', 'inherit'] });
ms(join(dir, 'o.json'), '-snap', 'interval=0.0001', '-dissolve', 'id', 'copy-fields=nazov,kraj', '-filter-slivers', 'min-area=0.5km2', '-simplify', 'visvalingam', '14%', 'keep-shapes', '-clean', '-o', join(dir, 'okresy.json'), 'format=geojson');
ms(join(dir, 'okresy.json'), '-dissolve', 'kraj', '-o', join(dir, 'kraje.json'), 'format=geojson');
ms(join(dir, 'okresy.json'), '-points', 'inner', '-o', join(dir, 'okresy-b.json'), 'format=geojson');
ms(join(dir, 'kraje.json'), '-points', 'inner', '-o', join(dir, 'kraje-b.json'), 'format=geojson');
const citaj = f => JSON.parse(readFileSync(join(dir, f), 'utf8')).features;

const tvar = g => {
  let d = '', x0 = 1e9, y0 = 1e9, x1 = -1e9, y1 = -1e9;
  for (const P of cast(g)) for (const r of P) {
    d += 'M' + r.slice(0, -1).map(q => { const [x, y] = bod(q); x0 = Math.min(x0, x); x1 = Math.max(x1, x); y0 = Math.min(y0, y); y1 = Math.max(y1, y); return x + ' ' + y; }).join('L') + 'Z';
  }
  return { d, box: [x0, y0, x1, y1].map(n => +n.toFixed(1)) };
};
const kraje = {}, okr = {};
const stredK = Object.fromEntries(citaj('kraje-b.json').map(f => [f.properties.kraj, bod(f.geometry.coordinates)]));
for (const f of citaj('kraje.json')) { const n = KRAJE[f.properties.kraj]; kraje[f.properties.kraj] = { nazov: n, slug: slug(n.replace(' kraj', '')), stred: stredK[f.properties.kraj], ...tvar(f.geometry) }; }
const stredO = Object.fromEntries(citaj('okresy-b.json').map(f => [f.properties.id, bod(f.geometry.coordinates)]));
for (const f of citaj('okresy.json').sort((a, b) => a.properties.id - b.properties.id)) { const { id, nazov, kraj } = f.properties; okr[id] = { nazov, slug: slug(nazov), kraj, stred: stredO[id], ...tvar(f.geometry) }; }

const obce = [];
for (const c of JSON.parse(readFileSync(fObce, 'utf8')).cities) {
  if (!c.settlementTypes.includes('municipality of Slovakia')) continue;
  const nazov = c.translations?.sk ?? c.name;
  if (VOJENSKE.includes(nazov)) continue;
  let { latitude: lat, longitude: lng } = c;
  if (nazov === 'Brezany') [lat, lng] = BREZANY_ZA;
  const o = okresBodu([lng, lat]) ?? OPRAVY[nazov];
  if (!o) throw new Error('Obec bez okresu: ' + nazov);
  obce.push([nazov, o, +lat.toFixed(4), +lng.toFixed(4)]);
}
obce.sort((a, b) => a[1] - b[1] || a[0].localeCompare(b[0], 'sk'));

const php = v => Array.isArray(v) ? '[' + v.map(php).join(',') + ']' : v && typeof v === 'object' ? '[' + Object.entries(v).map(([k, x]) => (/^\d+$/.test(k) ? k : `'${k}'`) + '=>' + php(x)).join(',') + ']' : typeof v === 'number' ? String(v) : `'${v.replace(/['\\]/g, '\\$&')}'`;
const riadky = o => Object.entries(o).map(([k, v]) => `${k}=>${php(v)}`).join(",\n");
const ciel = join(dirname(fileURLToPath(import.meta.url)), '..', 'studio', 'lib', 'uzemie-data.php');
writeFileSync(ciel, `<?php\n/* GENEROVANÉ: node nastroje/mapa-generuj.mjs (zdroje sú opísané tam). Ručne neupravovať.\n   Súradnice tvarov: plátno 1000 × ${Math.ceil(Math.max(...Object.values(kraje).map(k => k.box[3])))}. Obec: [názov, okres, lat, lng]. */\nreturn ['kraje'=>[\n${riadky(kraje)}\n],\n'okresy'=>[\n${riadky(okr)}\n],\n'projekcia'=>${php({ z: Z, s: S, kx: +K.toFixed(4), ky: +KY.toFixed(4) })},\n'obce'=>[\n${obce.map(php).join(",\n")}\n]];\n`);
console.log(`${Object.keys(kraje).length} krajov, ${Object.keys(okr).length} okresov, ${obce.length} obcí`);
