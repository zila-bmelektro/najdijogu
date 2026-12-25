<?php
/* Admin → Import jogovní: predvyplnené nevlastnené profily (stav 'nevlastnena') na prevzatie.
   A) Google Places: nájde jogovne po mestách, výsledok sa ukáže raz a neukladá sa → admin prepíše údaje z webu jogovne a pridá.
   B) CSV: údaje overené z webov jogovní (napr. od AI agenta). Súradnice geokódujeme cez OpenStreetMap, nie z Google. */
require_once __DIR__ . '/../lib/google.php';
if (is_file(__DIR__ . '/../lib/uzemie.php')) require_once __DIR__ . '/../lib/uzemie.php'; // nj_obec() z mapy jogovní (PR 8)
/* poradie podľa Bohuša (25.12.2026): Banská Bystrica, okresné mestá podľa vzdialenosti od BB, potom menšie mestá podľa vzdialenosti */
const NJ_IMPORT_MESTA = 'Banská Bystrica, Zvolen, Turčianske Teplice, Žiar nad Hronom, Detva, Banská Štiavnica, Brezno, Prievidza, Ružomberok, Martin, Žarnovica, Krupina, Liptovský Mikuláš, Dolný Kubín, Partizánske, Poltár, Lučenec, Veľký Krtíš, Žilina, Bánovce nad Bebravou, Zlaté Moravce, Kysucké Nové Mesto, Považská Bystrica, Bytča, Levice, Revúca, Ilava, Tvrdošín, Topoľčany, Púchov, Rimavská Sobota, Námestovo, Čadca, Trenčín, Poprad, Nitra, Nové Mesto nad Váhom, Piešťany, Rožňava, Kežmarok, Hlohovec, Spišská Nová Ves, Levoča, Nové Zámky, Šaľa, Myjava, Galanta, Trnava, Stará Ľubovňa, Senica, Komárno, Gelnica, Dunajská Streda, Senec, Skalica, Pezinok, Sabinov, Košice, Prešov, Malacky, Bratislava, Bardejov, Vranov nad Topľou, Svidník, Trebišov, Stropkov, Humenné, Michalovce, Medzilaborce, Snina, Sobrance, Kremnica, Handlová, Hriňová, Bojnice, Nováky, Vrútky, Nová Baňa, Liptovský Hrádok, Rajec, Tisovec, Hnúšťa, Fiľakovo, Dubnica nad Váhom, Nová Dubnica, Trstená, Vráble, Turzovka, Svit, Dobšiná, Vysoké Tatry, Tornaľa, Šurany, Spišská Belá, Štúrovo, Sereď, Hurbanovo, Sládkovičovo, Krompachy, Moldava nad Bodvou, Lipany, Modra, Holíč, Gbely, Šamorín, Stupava, Giraltovce, Strážske, Kráľovský Chlmec, Veľké Kapušany';
$kand = []; $mestaZvysok = null;
$existuje = function (string $placeId, string $nazov, string $mesto, string $web): ?array {
    $host = $web ? preg_replace('/^www\./', '', (string)parse_url($web, PHP_URL_HOST)) : '';
    foreach (nj_partneri() as $p) {
        if ($placeId && ($p['google_place_id'] ?? '') === $placeId) return $p;
        if ($host && $p['web'] && preg_replace('/^www\./', '', (string)parse_url($p['web'], PHP_URL_HOST)) === $host) return $p;
        if (nj_slug($p['nazov'] . ' ' . $p['mesto']) === nj_slug($nazov . ' ' . $mesto)) return $p;
    }
    return null;
};
$pridaj = function (array $d) use ($existuje): ?array {
    if (mb_strlen($d['nazov']) < 2 || mb_strlen($d['mesto']) < 2 || $existuje($d['place_id'] ?? '', $d['nazov'], $d['mesto'], $d['web'] ?? '')) return null;
    if (!empty($d['web']) && !preg_match('~^https?://~', $d['web'])) $d['web'] = 'https://' . $d['web'];
    $p = nj_novy_partner(['nazov' => $d['nazov'], 'email' => '', 'telefon' => $d['telefon'] ?? '', 'web' => $d['web'] ?? '', 'mesto' => $d['mesto'], 'adresa' => $d['adresa'] ?? '', 'popis' => $d['popis'] ?? '', 'styly' => array_values(array_intersect(NJ_STYLY, $d['styly'] ?? []))]);
    $p['stav'] = 'nevlastnena'; $p['google_place_id'] = $d['place_id'] ?? ''; $p['zdroj'] = ['kedy' => date('c'), 'odkial' => $d['zdroj'] ?? 'import'];
    $g = nj_geokod(trim(($p['adresa'] ? $p['adresa'] . ', ' : '') . $p['mesto']));
    if ($g) { $p['lat'] = $g['lat']; $p['lng'] = $g['lng']; }
    /* úradný názov obce (pre mapu podľa kraja a okresu); keď geokódovanie zlyhá, stred obce */
    if (function_exists('nj_obec')) {
        $o = nj_obec($p['mesto'], $p['lat'], $p['lng']);
        if ($o) { $p['mesto'] = $o['nazov']; if (!$p['lat'] && !empty($o['lat'])) { $p['lat'] = $o['lat']; $p['lng'] = $o['lng']; } }
        else { $p['poznamka_admin'] = 'Obec „' . $p['mesto'] . '“ sa nenašla v zozname obcí alebo je nejednoznačná – skontrolovať mesto a polohu.'; $GLOBALS['nj_import_upozornenia'][] = $p['nazov']; }
    }
    return nj_partner_uloz($p);
};
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    nj_over_csrf(); @set_time_limit(300);
    if (isset($_POST['hladaj'])) {
        $mesta = array_slice(array_filter(array_map('trim', explode(',', (string)$_POST['mesta']))), 0, 5);
        foreach ($mesta as $m) foreach (nj_places_kandidati(trim($_POST['dotaz'] ?: 'joga') . ' ' . $m) as $id => $k) {
            [, $mesto] = nj_rozloz_adresu($k['adresa']);
            if (!isset($kand[$id]) && !$existuje($id, $k['nazov'], $mesto, $k['web'])) $kand[$id] = $k + ['hladane' => $m];
        }
        nj_audit('import_hladanie', ['detail' => implode(', ', $mesta) . ' → ' . count($kand) . ' nových kandidátov']);
        /* bez presmerovania: výsledky z Google sa nikam neukladajú, ukážu sa len v tejto odpovedi */
        $mestaZvysok = implode(', ', array_slice(array_filter(array_map('trim', explode(',', (string)$_POST['mesta']))), 5));
        $_SESSION['import_mesta'] = $mestaZvysok;
    }
    if (isset($_POST['pridaj_vybrane'])) {
        $n = 0;
        foreach (array_slice((array)($_POST['vyber'] ?? []), 0, 25) as $id) {
            $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$id); $e = $_POST['k'][$id] ?? [];
            $p = $pridaj(['nazov' => mb_substr(trim((string)($e['nazov'] ?? '')), 0, 80), 'mesto' => mb_substr(trim((string)($e['mesto'] ?? '')), 0, 60), 'adresa' => mb_substr(trim((string)($e['adresa'] ?? '')), 0, 160), 'web' => mb_substr(trim((string)($e['web'] ?? '')), 0, 200), 'telefon' => mb_substr(trim((string)($e['telefon'] ?? '')), 0, 40), 'place_id' => $id, 'zdroj' => 'web jogovne', 'styly' => (array)($e['styly'] ?? [])]);
            if ($p) $n++; else $vynechane = ($vynechane ?? 0) + 1;
        }
        nj_audit('import_pridanie', ['detail' => "$n profilov"]); nj_sprava("Pridaných $n nevlastnených profilov." . (!empty($vynechane) ? " Vynechaných $vynechane (chýba názov či mesto alebo už existuje)." : '') . (!empty($GLOBALS['nj_import_upozornenia']) ? ' Skontrolujte obec pri: ' . implode(', ', $GLOBALS['nj_import_upozornenia']) . '.' : '')); nj_presmeruj('admin_import');
    }
    if (isset($_POST['csv'])) {
        $n = 0; $preskocene = 0;
        foreach (array_slice(preg_split('/\R/', (string)$_POST['csv']), 0, 60) as $r) {
            if (trim($r) === '' || str_starts_with(trim($r), 'nazov;')) continue;
            $c = array_map('trim', str_getcsv($r, ';'));
            $p = $pridaj(['nazov' => mb_substr($c[0] ?? '', 0, 80), 'mesto' => mb_substr($c[1] ?? '', 0, 60), 'adresa' => mb_substr($c[2] ?? '', 0, 160), 'web' => mb_substr($c[3] ?? '', 0, 200), 'telefon' => mb_substr($c[4] ?? '', 0, 40), 'styly' => array_map('trim', explode('|', $c[5] ?? '')), 'place_id' => preg_replace('/[^A-Za-z0-9_-]/', '', $c[6] ?? ''), 'popis' => mb_substr($c[7] ?? '', 0, 600), 'zdroj' => 'web jogovne (CSV)']);
            $p ? $n++ : $preskocene++;
        }
        nj_audit('import_csv', ['detail' => "$n pridaných, $preskocene preskočených"]); nj_sprava("CSV: pridaných $n, preskočených $preskocene (duplicita alebo chýba názov či mesto). Naraz najviac 60 riadkov." . (!empty($GLOBALS['nj_import_upozornenia']) ? ' Skontrolujte obec pri: ' . implode(', ', $GLOBALS['nj_import_upozornenia']) . '.' : '')); nj_presmeruj('admin_import');
    }
}
$mestaPredvolene = ($_SESSION['import_mesta'] ?? '') ?: NJ_IMPORT_MESTA;
$kluc = (bool)nj_tajomstvo('google_places_key');
?>
<p><a href="/?p=admin">‹ Partneri</a></p>
<h1>Import jogovní <small class="drobne"><?= count(array_filter(nj_partneri(), fn($p) => $p['stav'] === 'nevlastnena')) ?> nevlastnených profilov</small></h1>
<p class="drobne">Nevlastnené profily sú verejné s označením „neoverený profil“ a tlačidlom na prevzatie. Ukladajte len to, čo jogovňa sama zverejnila (web, Facebook). Bez fotiek. Každý profil má odkaz na nahlásenie chyby alebo odstránenie.</p>

<div class="karta"><h3>A) Hľadať v Google Mapách</h3>
<?php if (!$kluc): ?><p class="sprava chyba">Chýba kľúč Google Places (data/google_places_key.txt).</p><?php endif; ?>
<form method="post" class="formular"><input type="hidden" name="csrf" value="<?= nj_csrf() ?>">
<label>Dotaz <input name="dotaz" value="joga" maxlength="40"></label>
<label>Mestá (oddelené čiarkou, naraz sa spracuje 5) <textarea name="mesta" rows="3"><?= h($mestaPredvolene) ?></textarea></label>
<button class="btn primar" name="hladaj" value="1" <?= $kluc ? '' : 'disabled' ?>>Hľadať ďalších 5 miest</button></form></div>

<?php if ($mestaZvysok !== null && !$kand): ?><p class="sprava">V týchto mestách sa nenašla žiadna nová jogovňa.</p><?php endif; ?>
<?php if ($kand): ?>
<form method="post" class="karta"><input type="hidden" name="csrf" value="<?= nj_csrf() ?>">
<h3>Nájdené jogovne (<?= count($kand) ?>)</h3>
<p class="drobne">Otvorte web jogovne, údaje prepíšte z neho a riadok zaškrtnite. Stĺpec z Google je len pomôcka na nájdenie, neukladá sa a po obnovení stránky zmizne. Riadky, ktoré nepridáte teraz, treba neskôr vyhľadať znova. Naraz sa pridá najviac 25 (určenie polohy trvá asi 1 s na jogovňu).</p>
<table class="tab edit"><thead><tr><th></th><th>Google Maps</th><th>Názov</th><th>Mesto</th><th>Ulica</th><th>Web</th><th>Telefón</th><th>Štýly</th></tr></thead><tbody>
<?php foreach ($kand as $id => $k): ?><tr>
<td><input type="checkbox" name="vyber[]" value="<?= h($id) ?>"></td>
<td><b><?= h($k['nazov']) ?></b><br><span class="tlm"><?= h($k['adresa']) ?></span><?php if (preg_match('~^https?://~', $k['web'])): ?><br><a href="<?= h($k['web']) ?>" target="_blank" rel="noopener">otvoriť web ↗</a><?php endif; ?></td>
<td><input name="k[<?= h($id) ?>][nazov]" maxlength="80"></td>
<td><input name="k[<?= h($id) ?>][mesto]" value="<?= h($k['hladane']) ?>" size="12"></td>
<td><input name="k[<?= h($id) ?>][adresa]" size="18"></td>
<td><input name="k[<?= h($id) ?>][web]" size="18" placeholder="https://"></td>
<td><input name="k[<?= h($id) ?>][telefon]" size="12"></td>
<td><select name="k[<?= h($id) ?>][styly][]" multiple size="3"><?php foreach (NJ_STYLY as $s): ?><option><?= h($s) ?></option><?php endforeach; ?></select></td>
</tr><?php endforeach; ?></tbody></table>
<div class="akcie"><button class="btn primar" name="pridaj_vybrane" value="1">Pridať vybrané ako nevlastnené profily</button></div>
</form>
<?php endif; ?>

<div class="karta"><h3>B) Vložiť CSV (údaje overené z webov jogovní)</h3>
<form method="post" class="formular"><input type="hidden" name="csrf" value="<?= nj_csrf() ?>">
<label>Riadky v tvare <code>nazov;mesto;ulica a číslo;web;telefon;štýl1|štýl2;google_place_id;krátky popis</code> (place_id a popis nepovinné, max. 60 riadkov)
<textarea name="csv" rows="8" placeholder="Joga v parku;Žilina;Hlinkovo nám. 5;https://example.sk;0900 000 000;Hatha|Vinyasa;;"></textarea></label>
<button class="btn primar">Importovať</button></form>
<p class="drobne">Štýly musia presne zodpovedať zoznamu: <?= h(implode(', ', NJ_STYLY)) ?>.</p></div>
