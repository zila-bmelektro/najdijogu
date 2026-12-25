<?php
/* Prepojenie s Google Mapami: ukladáme len place_id, z profilu vedie odkaz na recenzie priamo v Google Mapách. */
require_once __DIR__ . '/../lib/google.php';
$kluc = (bool)nj_tajomstvo('google_places_key'); $vysledky = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    nj_over_csrf();
    if (isset($_POST['hladaj'])) { $vysledky = nj_places_hladaj(mb_substr(trim((string)$_POST['hladaj']), 0, 120)); if (!$vysledky) nj_sprava('Nič sa nenašlo. Skúste názov a mesto presne ako v Google Mapách.', 'chyba'); }
    if (isset($_POST['pripoj'])) {
        $pid = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$_POST['pripoj']);
        if ($pid !== '') { $partner['google_place_id'] = $pid; nj_partner_uloz($partner); nj_audit('google_pripojenie', ['partner' => $partner['id']]); nj_sprava('Pripojené. Z vášho profilu teraz vedie odkaz na recenzie v Google Mapách.'); }
        nj_presmeruj('google');
    }
    if (isset($_POST['odpoj'])) { $partner['google_place_id'] = ''; nj_partner_uloz($partner); nj_audit('google_odpojenie', ['partner' => $partner['id']]); nj_presmeruj('google'); }
}
?>
<h1>Google Mapy</h1>
<?php if ($partner['google_place_id']): ?>
<div class="karta"><h3>Profil je prepojený</h3><p>Na vašom verejnom profile je tlačidlo „Recenzie v Google Mapách“. Návštevník si tam prečíta všetky aktuálne hodnotenia.</p>
<form method="post" class="akcie"><input type="hidden" name="csrf" value="<?= nj_csrf() ?>"><a class="btn" href="<?= h(nj_google_url($partner)) ?>" target="_blank" rel="noopener">Vyskúšať odkaz ↗</a><button class="btn" name="odpoj" value="1" onclick="return confirm('Odpojiť Google Mapy?')">Odpojiť</button></form></div>
<?php else: ?>
<div class="karta"><p>Nájdite svoju jogovňu a pripojte ju. Na profile pribudne tlačidlo, ktoré vedie na vaše recenzie v Google Mapách.</p>
<?php if (!$kluc): ?><p class="sprava chyba">Vyhľadávanie v Google Mapách teraz nie je dostupné. Skúste to neskôr.</p><?php endif; ?>
<form method="post" class="formular"><input type="hidden" name="csrf" value="<?= nj_csrf() ?>"><label>Názov a mesto ako v Google Mapách <input name="hladaj" value="<?= h($_POST['hladaj'] ?? ($partner['nazov'] . ' ' . $partner['mesto'])) ?>" maxlength="120"></label><button class="btn primar" <?= $kluc ? '' : 'disabled' ?>>Hľadať</button></form>
<?php if ($vysledky): ?><table class="tab"><?php foreach ($vysledky as $v): ?><tr><td><b><?= h($v['nazov']) ?></b><br><span class="tlm"><?= h($v['adresa']) ?></span></td><td><form method="post"><input type="hidden" name="csrf" value="<?= nj_csrf() ?>"><button class="btn mini primar" name="pripoj" value="<?= h($v['id']) ?>">Toto je moja jogovňa</button></form></td></tr><?php endforeach; ?></table><p class="drobne">Zdroj: Google Maps</p><?php endif; ?>
</div>
<?php endif; ?>
<p class="drobne">Hodnotenia ani recenzie z Google u nás neukladáme a nekopírujeme, pravidlá Google to nedovoľujú.</p>
