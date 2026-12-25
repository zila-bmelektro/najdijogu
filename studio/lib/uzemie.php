<?php
/* Územie Slovenska pre adresár jogovní: kraj › okres › obec a mapa s počtami.
   Kraj a okres sa pri jogovni NEUKLADAJÚ, odvodzujú sa z poľa mesto a zo súradníc podľa zoznamu 2 887 obcí
   (uzemie-data.php, generuje nastroje/mapa-generuj.mjs). Päť bratislavských a štyri košické okresy sú spojené. */
require_once __DIR__ . '/jadro.php';

function nj_uzemie(): array { static $u = null; return $u ??= require __DIR__ . '/uzemie-data.php'; }
/* názov obce → indexy obcí: presný názov aj tvar bez diakritiky */
function nj_obce_index(): array {
    static $x = null;
    if ($x === null) { $x = ['presne' => [], 'slug' => []]; foreach (nj_uzemie()['obce'] as $i => $o) { $x['presne'][mb_strtolower($o[0])][] = $i; $x['slug'][nj_slug($o[0])][] = $i; } }
    return $x;
}
/* Nájde obec podľa názvu (toleruje diakritiku, veľkosť písmen, „Bratislava - Ružinov“, „Košice 1“) a súradníc.
   Vráti ['nazov', 'okres', 'kraj', 'lat', 'lng', 'slug'] alebo null, ak obec nepoznáme alebo je názov nejednoznačný a chýba poloha. */
function nj_obec(string $mesto, ?float $lat = null, ?float $lng = null): ?array {
    static $pamat = []; $kluc = "$mesto|$lat|$lng"; if (array_key_exists($kluc, $pamat)) return $pamat[$kluc];
    $u = nj_uzemie(); $x = nj_obce_index(); $mesto = trim(preg_replace('/\s+/u', ' ', $mesto)); $kand = [];
    foreach ([$mesto, preg_replace('/\s+\d+$/u', '', $mesto), preg_split('/\s*[,(\/]\s*|\s+[-–]\s+/u', $mesto)[0], preg_split('/\s*[-–]\s*/u', $mesto)[0]] as $t) {
        if (trim($t) === '') continue;
        $kand = $x['presne'][mb_strtolower($t)] ?? $x['slug'][nj_slug($t)] ?? []; if ($kand) break;
    }
    $poloha = $lat && $lng; $naj = null; $najKm = INF;
    if ($poloha) {
        foreach ($kand as $i) { $km = nj_vzdialenost($lat, $lng, $u['obce'][$i][2], $u['obce'][$i][3]); if ($km < $najKm) { $najKm = $km; $naj = $i; } }
        if ($najKm > 25) { // názov nesedí s polohou (iný štát alebo mestská časť) → najbližšia obec do 5 km
            $naj = null; $najKm = 5;
            foreach ($u['obce'] as $i => $o) { if (abs($o[2] - $lat) > .05 || abs($o[3] - $lng) > .07) continue; $km = nj_vzdialenost($lat, $lng, $o[2], $o[3]); if ($km < $najKm) { $najKm = $km; $naj = $i; } }
        }
    } elseif (count($kand) === 1) $naj = $kand[0];
    if ($naj === null) return $pamat[$kluc] = null;
    [$nazov, $okres, $olat, $olng] = $u['obce'][$naj]; $slug = nj_slug($nazov);
    if (count($x['slug'][$slug]) > 1) $slug .= '-' . $u['okresy'][$okres]['slug']; // Višňové je v troch okresoch
    return $pamat[$kluc] = ['nazov' => $nazov, 'okres' => $okres, 'kraj' => $u['okresy'][$okres]['kraj'], 'lat' => $olat, 'lng' => $olng, 'slug' => $slug];
}
function nj_obec_partnera(array $p): ?array { return nj_obec((string)($p['mesto'] ?? ''), $p['lat'] !== null ? (float)$p['lat'] : null, $p['lng'] !== null ? (float)$p['lng'] : null); }
/* adresa stránky /joga/<slug>; obec mimo zoznamu (napr. v Česku) má slug z názvu */
function nj_mesto_slug(array $p): string { return nj_obec_partnera($p)['slug'] ?? nj_slug($p['mesto'] ?? ''); }
function nj_verejna(array $p): bool { return in_array($p['stav'] ?? '', ['schvalena', 'nevlastnena'], true); }
function nj_uzemie_podla_slugu(string $typ, string $slug): ?int { foreach (nj_uzemie()[$typ] as $id => $x) if ($x['slug'] === $slug) return $id; return null; }
function nj_jogovni(int $n): string { return $n . ' ' . ($n === 1 ? 'jogovňa' : ($n >= 2 && $n <= 4 ? 'jogovne' : 'jogovní')); }

/* Počty verejných jogovní: spolu, kraj, okres, obec (slug => [obec, pocet]), nezaradene. */
function nj_uzemie_pocty(): array {
    $r = ['spolu' => 0, 'kraj' => [], 'okres' => [], 'obec' => [], 'nezaradene' => 0];
    foreach (nj_partneri() as $p) {
        if (!nj_verejna($p)) continue;
        $o = nj_obec_partnera($p); if (!$o) { $r['nezaradene']++; continue; }
        $r['spolu']++; $r['kraj'][$o['kraj']] = ($r['kraj'][$o['kraj']] ?? 0) + 1; $r['okres'][$o['okres']] = ($r['okres'][$o['okres']] ?? 0) + 1;
        $r['obec'][$o['slug']] = [$o, ($r['obec'][$o['slug']][1] ?? 0) + 1];
    }
    uasort($r['obec'], fn($a, $b) => [$b[1], $a[0]['nazov']] <=> [$a[1], $b[0]['nazov']]);
    return $r;
}
/* Mapa: celé Slovensko (kraje) → kraj (okresy) → okres (obce). Funguje bez JavaScriptu, každé územie je odkaz.
   Popisky sú HTML nad SVG, aby ostali čitateľné aj na mobile. */
function nj_mapa(array $pocty, ?int $kraj = null, ?int $okres = null, string $obecSlug = ''): string {
    $u = nj_uzemie(); $box = $okres ? $u['okresy'][$okres]['box'] : ($kraj ? $u['kraje'][$kraj]['box'] : [0, 0, 1000, 499]);
    $ok = ($box[2] - $box[0]) * .04 + 2; [$x0, $y0, $s, $v] = [$box[0] - $ok, $box[1] - $ok, $box[2] - $box[0] + 2 * $ok, $box[3] - $box[1] + 2 * $ok];
    if ($s / $v < 1.5) { $x0 -= ($v * 1.5 - $s) / 2; $s = $v * 1.5; } // vysoké okresy nech nezaberú celú obrazovku
    $podklad = ''; $vrstva = ''; $popisky = '';
    $vidno = fn(array $b) => $b[0] < $x0 + $s && $b[2] > $x0 && $b[1] < $y0 + $v && $b[3] > $y0; // susedia mimo výrezu sa neposielajú
    $odtien = function (int $n, int $max): string { return $n ? 'm' . (1 + (int)min(3, floor(4 * log($n) / log(max($max, 2) + 1)))) : 'm0'; };
    $popis = function (float $x, float $y, string $nazov, int $n, string $trieda = '') use (&$popisky, $x0, $y0, $s, $v) {
        $popisky .= '<span class="mp ' . $trieda . '" style="left:' . round(($x - $x0) / $s * 100, 2) . '%;top:' . round(($y - $y0) / $v * 100, 2) . '%"><b>' . $n . '</b><i>' . h($nazov) . '</i></span>';
    };
    $tvar = fn(array $x, string $url, int $n, string $tr) => '<a href="' . $url . '#mapa" aria-label="' . h($x['nazov']) . ': ' . nj_jogovni($n) . '"><path class="' . $tr . '" d="' . $x['d'] . '"><title>' . h($x['nazov']) . ': ' . nj_jogovni($n) . '</title></path></a>';
    if ($okres) {
        foreach ($u['okresy'] as $id => $o) if ($id !== $okres && $vidno($o['box'])) $podklad .= '<path class="okolie" d="' . $o['d'] . '"/>';
        $vrstva = '<path class="vybrany" d="' . $u['okresy'][$okres]['d'] . '"/>'; $pr = $u['projekcia'];
        $xy = fn(float $lat, float $lng) => [($lng - $pr['z']) * $pr['kx'], ($pr['s'] - $lat) * $pr['ky']];
        foreach ($u['obce'] as $o) if ($o[1] === $okres) { [$x, $y] = $xy($o[2], $o[3]); $vrstva .= '<circle class="obec" cx="' . round($x, 1) . '" cy="' . round($y, 1) . '" r="' . round($s / 330, 2) . '"><title>' . h($o[0]) . '</title></circle>'; }
        foreach ($pocty['obec'] as $slug => [$o, $n]) if ($o['okres'] === $okres) { [$x, $y] = $xy($o['lat'], $o['lng']); $popis($x, $y, $o['nazov'], $n, 'bod' . ($slug === $obecSlug ? ' tu' : '')); $vrstva .= '<a href="/joga/' . h($slug) . '" aria-label="' . h($o['nazov']) . ': ' . nj_jogovni($n) . '"><circle class="klik" cx="' . round($x, 1) . '" cy="' . round($y, 1) . '" r="' . round($s / 28, 1) . '"/></a>'; }
    } elseif ($kraj) {
        $moje = array_filter($u['okresy'], fn($o) => $o['kraj'] === $kraj); $max = max(array_map(fn($id) => $pocty['okres'][$id] ?? 0, array_keys($moje)));
        foreach ($u['kraje'] as $id => $k) if ($id !== $kraj && $vidno($k['box'])) $podklad .= '<path class="okolie" d="' . $k['d'] . '"/>';
        foreach ($moje as $id => $o) { $n = $pocty['okres'][$id] ?? 0; $vrstva .= $tvar($o, '/jogovne/okres/' . $o['slug'], $n, $odtien($n, $max)); $popis($o['stred'][0], $o['stred'][1], $o['nazov'], $n, $n ? '' : 'nula'); }
    } else {
        $max = $pocty['kraj'] ? max($pocty['kraj']) : 0;
        foreach ($u['kraje'] as $id => $k) { $n = $pocty['kraj'][$id] ?? 0; $vrstva .= $tvar($k, '/jogovne/kraj/' . $k['slug'], $n, $odtien($n, $max)); $popis($k['stred'][0], $k['stred'][1], str_replace(' kraj', '', $k['nazov']), $n, $n ? '' : 'nula'); }
        foreach ($u['okresy'] as $o) $podklad .= '<path class="ciary" d="' . $o['d'] . '"/>';
        [$podklad, $vrstva] = ['', $vrstva . $podklad]; // hranice okresov idú nad výplň krajov
    }
    return '<div class="mapa-sk" style="aspect-ratio:' . round($s, 1) . '/' . round($v, 1) . '"><svg viewBox="' . implode(' ', array_map(fn($n) => round($n, 1), [$x0, $y0, $s, $v])) . '" role="group" aria-label="Mapa s počtom jogovní">' . $podklad . $vrstva . '</svg><div class="mapa-popisky" aria-hidden="true">' . $popisky . '</div></div>';
}
/* Celý blok: cesta Slovensko › kraj › okres › obec, mapa a zoznam území s počtami. */
function nj_mapa_blok(array $pocty, ?int $kraj = null, ?int $okres = null, ?array $obec = null): string {
    $u = nj_uzemie(); if ($obec) $okres = $obec['okres']; if ($okres) $kraj = $u['okresy'][$okres]['kraj'];
    $cesta = [['Slovensko', '/jogovne/#mapa', $pocty['spolu']]];
    if ($kraj) $cesta[] = [$u['kraje'][$kraj]['nazov'], '/jogovne/kraj/' . $u['kraje'][$kraj]['slug'] . '#mapa', $pocty['kraj'][$kraj] ?? 0];
    if ($okres) $cesta[] = ['okres ' . $u['okresy'][$okres]['nazov'], '/jogovne/okres/' . $u['okresy'][$okres]['slug'] . '#mapa', $pocty['okres'][$okres] ?? 0];
    if ($obec) $cesta[] = [$obec['nazov'], '', $pocty['obec'][$obec['slug']][1] ?? 0];
    $posledny = count($cesta) - 1;
    $html = '<section class="mapa-blok karta" id="mapa"><nav class="mapa-cesta" aria-label="Územie">' . implode('<span class="tlm">›</span>', array_map(fn($i, $c) => '<span>' . ($i === $posledny ? '<b>' . h($c[0]) . '</b>' : '<a href="' . h($c[1]) . '">' . h($c[0]) . '</a>') . ' <span class="pocet">' . $c[2] . '</span></span>', array_keys($cesta), $cesta)) . '</nav>';
    $html .= nj_mapa($pocty, $kraj, $okres, $obec['slug'] ?? '');
    $pol = [];
    if ($okres) { foreach ($pocty['obec'] as $slug => [$o, $n]) if ($o['okres'] === $okres) $pol[] = [$o['nazov'], '/joga/' . $slug, $n]; }
    elseif ($kraj) { foreach ($u['okresy'] as $id => $o) if ($o['kraj'] === $kraj) $pol[] = [$o['nazov'], '/jogovne/okres/' . $o['slug'] . '#mapa', $pocty['okres'][$id] ?? 0]; }
    else foreach ($u['kraje'] as $id => $k) $pol[] = [$k['nazov'], '/jogovne/kraj/' . $k['slug'] . '#mapa', $pocty['kraj'][$id] ?? 0];
    if (!$okres) usort($pol, fn($a, $b) => $b[2] <=> $a[2]); // pri zhode ostáva zemepisné poradie
    $html .= '<p class="mapa-navod drobne">' . ($okres ? ($pol ? 'Obce s jogovňou, bodky sú ostatné obce okresu:' : 'V tomto okrese zatiaľ žiadnu jogovňu nemáme. Bodky sú obce okresu.') : ($kraj ? 'Klikni na okres:' : 'Klikni na kraj:')) . '</p>';
    if ($pol) $html .= '<ul class="uzemia">' . implode('', array_map(fn($p) => '<li><a class="' . ($p[2] ? '' : 'nula') . '" href="' . h($p[1]) . '">' . h($p[0]) . ' <span class="pocet">' . $p[2] . '</span></a></li>', $pol)) . '</ul>';
    if ($pocty['nezaradene'] && !$kraj) $html .= '<p class="drobne mapa-mimo">Mimo mapy: ' . nj_jogovni($pocty['nezaradene']) . ' (v Česku alebo bez presnej polohy), nájdeš ich v zozname nižšie.</p>';
    return $html . '<p class="mapa-zdroj">Hranice: ZBGIS, ÚGKK SR</p></section>';
}
