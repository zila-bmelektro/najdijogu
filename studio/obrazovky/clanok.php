<?php
require_once __DIR__ . '/../lib/ai.php';
require_once __DIR__ . '/../lib/html.php';
$c = nj_clanok((string)($_GET['id'] ?? ''));
if (!$c || $c['partner'] !== $partner['id']) { nj_sprava('Článok sa nenašiel.', 'chyba'); nj_presmeruj('clanky'); }
$napisany = ($c['slug'] ?? '') !== ''; /* adresa vznikne prvým konceptom a ostáva, aj keď niekto text vymaže */ $prepisane = (int)($c['prepisane'] ?? 0); $prepisat_ostava = max(0, NJ_AI_PREPISANIA - $prepisane);
$strop = 'Tento článok ste už dali napísať znova ' . NJ_AI_PREPISANIA . '-krát, viac sa nedá. Text upravte ručne.';
if (!empty($_GET['generuj']) && $c['stav'] === 'namet') {
    $povodny = $c['pred_prepisom'] ?? 'koncept'; unset($c['pred_prepisom']);
    if ($napisany && !$prepisat_ostava) { $c['stav'] = $povodny; nj_clanok_uloz($c); nj_sprava($strop, 'chyba'); header('Location: ' . NJ_STUDIO . '/?p=clanok&id=' . $c['id']); exit; }
    $k = nj_ai_koncept($partner, $c);
    if ($k) { $c = array_merge($c, $k, ['stav' => 'koncept'], $napisany ? ['prepisane' => $prepisane + 1] : []); $c['slug'] = nj_slug($k['nadpis']); nj_clanok_uloz($c); nj_audit('clanok_koncept', ['partner' => $partner['id'], 'clanok' => $c['id']]); nj_sprava('Koncept je napísaný. Prečítajte, upravte, čo treba, a schváľte.'); }
    elseif ($napisany) { $c['stav'] = $povodny; nj_clanok_uloz($c); nj_sprava('Článok sa nepodarilo napísať znova (AI nedostupná). Pôvodný text ostal, skúste to o chvíľu.', 'chyba'); }
    else nj_sprava('Koncept sa nepodarilo napísať (AI nedostupná). Skúste o chvíľu tlačidlom „Napísať koncept“.', 'chyba');
    header('Location: ' . NJ_STUDIO . '/?p=clanok&id=' . $c['id']); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    nj_over_csrf();
    if (isset($_POST['nadpis'], $_POST['perex'], $_POST['html'])) { // aj pri „Napísať znova“, aby výpadok AI nezahodil rozpísané úpravy
        $c['nadpis'] = mb_substr(strip_tags(trim((string)$_POST['nadpis'])), 0, 120);
        $c['perex'] = mb_substr(strip_tags(trim((string)$_POST['perex'])), 0, 300);
        $c['html'] = nj_cisty_html((string)$_POST['html']);
        $c['meta'] = mb_substr(strip_tags(trim((string)($_POST['meta'] ?? ''))), 0, 160);
        if (!$c['slug']) $c['slug'] = nj_slug($c['nadpis']);
    }
    if (isset($_POST['uloz']) || isset($_POST['schval'])) {
        if (isset($_POST['schval']) && $c['stav'] === 'koncept') {
            $c['schvalene_cas'] = date('c'); nj_audit('clanok_schvalenie', ['partner' => $partner['id'], 'clanok' => $c['id']]);
            /* samoobsluha: schválená jogovňa s aktívnym balíkom publikuje hneď sama; admin dostane len info a môže článok stiahnuť.
               Ostatné (bezplatný listing, jogovňa ešte neschválená, článok raz vrátený alebo stiahnutý adminom) idú do fronty admina ako doteraz. */
            if ($partner['stav'] === 'schvalena' && nj_partner_aktivny($partner) && empty($c['kontrola_admina'])) {
                $c['stav'] = 'publikovany'; $c['publikovane'] = $c['publikovane'] ?? date('c'); $c['publikoval'] = 'partner';
                nj_audit('clanok_publikovanie', ['partner' => $partner['id'], 'clanok' => $c['id'], 'detail' => 'samoobsluha']);
                $url = NJ_WEB . '/jogovne/' . $partner['slug'] . '/clanky/' . $c['slug'];
                nj_email(NJ_ADMINI[0], 'najdijogu: nový článok publikovaný — ' . $partner['nazov'], '<p><b>' . h($partner['nazov']) . '</b> publikoval článok <a href="' . h($url) . '">' . h($c['nadpis']) . '</a>.</p><p>Nič netreba robiť. Ak sa vám nepáči, stiahnete ho v <a href="' . NJ_STUDIO . '/?p=admin_clanky&id=' . $c['id'] . '">admine</a>.</p>');
                nj_sprava('Článok je publikovaný na najdijogu.sk.');
            } else {
                $c['stav'] = 'schvalene';
                nj_email(NJ_ADMINI[0], 'najdijogu: článok na publikovanie — ' . $partner['nazov'], '<p>Partner <b>' . h($partner['nazov']) . '</b> schválil článok <b>' . h($c['nadpis']) . '</b>.</p><p><a href="' . NJ_STUDIO . '/?p=admin_clanky&id=' . $c['id'] . '">Otvoriť a publikovať</a></p>');
                nj_sprava('Článok je schválený. Publikujeme ho spravidla do 24 hodín.');
            }
        }
        else { nj_audit('clanok_uprava', ['partner' => $partner['id'], 'clanok' => $c['id']]); nj_sprava('Uložené.'); }
        nj_clanok_uloz($c);
    }
    if (isset($_POST['znova']) && $napisany && !$prepisat_ostava) { nj_clanok_uloz($c); nj_sprava($strop, 'chyba'); header('Location: ' . NJ_STUDIO . '/?p=clanok&id=' . $c['id']); exit; }
    if (isset($_POST['znova'])) { $c['pred_prepisom'] = $c['stav']; $c['stav'] = 'namet'; $c['poznamka'] = mb_substr(trim((string)($_POST['poznamka'] ?? '')), 0, 600); nj_clanok_uloz($c); header('Location: ' . NJ_STUDIO . '/?p=clanok&id=' . $c['id'] . '&generuj=1'); exit; }
    if (isset($_POST['zmaz']) && $c['stav'] !== 'publikovany') { @unlink(nj_data_dir() . '/clanky/' . $c['id'] . '.json'); nj_audit('clanok_zmazanie', ['partner' => $partner['id'], 'clanok' => $c['id']]); nj_sprava('Článok zmazaný.'); nj_presmeruj('clanky'); }
    header('Location: ' . NJ_STUDIO . '/?p=clanok&id=' . $c['id']); exit;
}
$st = nj_stat_citaj($partner['id'], 365)['spolu_objekty'] ?? [];
?>
<p><a href="/?p=clanky">‹ Články</a></p>
<h1><?= h($c['nadpis'] ?: $c['namet']) ?> <small class="stav stav-<?= h($c['stav']) ?>"><?= h($c['stav']) ?></small></h1>
<?php if ($c['stav'] === 'namet'): ?>
<div class="karta"><p>Námet: <b><?= h($c['namet']) ?></b></p><form method="post"><input type="hidden" name="csrf" value="<?= nj_csrf() ?>"><div class="akcie"><a class="btn primar" href="/?p=clanok&id=<?= h($c['id']) ?>&generuj=1">Napísať koncept (AI, ~20 s)</a> <button class="btn" name="zmaz" value="1">Zmazať</button></div></form></div>
<?php elseif ($c['stav'] === 'publikovany'): ?>
<div class="dlazdice"><div class="dl"><b><?= (int)($st['clanok_zobrazenie:' . $c['id']] ?? 0) ?></b><span>zobrazení</span></div><div class="dl"><b><?= (int)($st['clanok_docitanie:' . $c['id']] ?? 0) ?></b><span>dočítaní do konca</span></div><div class="dl"><b><?= (int)($st['clanok_klik_jogovna:' . $c['id']] ?? 0) ?></b><span>klikov na jogovňu z článku</span></div></div>
<p>Publikovaný <?= nj_datum($c['publikovane']) ?>: <a href="<?= NJ_WEB ?>/jogovne/<?= h($partner['slug']) ?>/clanky/<?= h($c['slug']) ?>" target="_blank"><?= NJ_WEB ?>/jogovne/<?= h($partner['slug']) ?>/clanky/<?= h($c['slug']) ?> ↗</a></p>
<article class="nahlad"><h2><?= h($c['nadpis']) ?></h2><p class="perex"><?= h($c['perex']) ?></p><?= $c['html'] ?></article>
<?php else: ?>
<form method="post" class="formular"><input type="hidden" name="csrf" value="<?= nj_csrf() ?>">
<button name="uloz" value="1" tabindex="-1" aria-hidden="true" style="position:absolute;width:1px;height:1px;padding:0;border:0;opacity:0;pointer-events:none"></button><?php /* Enter v poli = uložiť, nie publikovať (prehliadač stlačí prvé tlačidlo formulára) */ ?>
<label>Nadpis <input name="nadpis" value="<?= h($c['nadpis']) ?>" maxlength="120" required></label>
<label>Perex (1–2 vety) <textarea name="perex" rows="2" maxlength="300"><?= h($c['perex']) ?></textarea></label>
<label>Text článku (HTML: odseky, nadpisy h2, zoznamy) <textarea name="html" rows="22" id="html-editor"><?= h($c['html']) ?></textarea></label>
<label>Popis pre vyhľadávače (do 155 znakov) <input name="meta" value="<?= h($c['meta']) ?>" maxlength="160"></label>
<div class="akcie">
<?php if ($c['stav'] === 'koncept'): ?><button class="btn primar" name="schval" value="1"><?= ($partner['stav'] === 'schvalena' && nj_partner_aktivny($partner) && empty($c['kontrola_admina'])) ? 'Schváliť a publikovať' : 'Schváliť na publikovanie' ?></button><?php endif; ?>
<button class="btn" name="uloz" value="1">Uložiť úpravy</button>
<?php if ($c['stav'] === 'schvalene'): ?><span class="drobne">Schválené <?= nj_datum($c['schvalene_cas'] ?? null) ?> · čaká na publikovanie (do 24 h).</span><?php endif; ?>
<button class="btn" name="zmaz" value="1" onclick="return confirm('Zmazať článok?')">Zmazať</button>
</div>
<?php if ($prepisat_ostava): ?><details class="karta"><summary>Nepáči sa mi, napísať znova s poznámkou (<?= nj_ostava($prepisat_ostava) ?> z <?= NJ_AI_PREPISANIA ?>)</summary><label>Čo zmeniť <input name="poznamka" maxlength="600" placeholder="kratšie, viac o začiatočníkoch, spomeň naše ranné kurzy" onkeydown="if(event.key==='Enter'){event.preventDefault();this.form.znova.click()}"></label><button class="btn" name="znova" value="1">Napísať znova</button></details><?php else: ?><p class="drobne"><?= $strop ?></p><?php endif; ?>
</form>
<h3>Náhľad</h3><article class="nahlad"><h2><?= h($c['nadpis']) ?></h2><p class="perex"><?= h($c['perex']) ?></p><?= $c['html'] ?></article>
<?php endif; ?>
