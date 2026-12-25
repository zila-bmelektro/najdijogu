<?php require_once __DIR__ . '/../lib/predplatne.php';
$pp = nj_partner((string)($_GET['id'] ?? '')); if (!$pp) { nj_sprava('Partner sa nenašiel.', 'chyba'); nj_presmeruj('admin'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    nj_over_csrf();
    if (isset($_POST['stav']) && in_array($_POST['stav'], ['nova', 'registrovana', 'schvalena', 'pozastavena', 'nevlastnena'], true)) { $pp['stav'] = $_POST['stav']; $pp['schvalene'] = $pp['stav'] === 'schvalena'; nj_partner_uloz($pp); nj_audit('admin_stav', ['partner' => $pp['id'], 'detail' => $pp['stav']]); if ($pp['stav'] === 'schvalena' && $pp['email']) nj_email($pp['email'], 'najdijogu: vaša jogovňa je schválená', '<p>Jogovňa <b>' . h($pp['nazov']) . '</b> je na najdijogu.sk schválená a viditeľná: <a href="' . NJ_WEB . '/jogovne/' . $pp['slug'] . '">' . NJ_WEB . '/jogovne/' . $pp['slug'] . '</a></p><p>Spravovať ju môžete v <a href="' . NJ_STUDIO . '/">Studiu</a>.</p>'); nj_sprava('Stav zmenený.'); }
    if (isset($_POST['aktivuj']) && isset(NJ_BALIKY[$_POST['aktivuj']])) { nj_aktivuj_balik($pp['id'], $_POST['aktivuj'], 'admin:' . $ja['email'], 12); $pp = nj_partner($pp['id']); nj_sprava('Balík ' . NJ_BALIKY[$pp['balik']]['nazov'] . ' je aktívny do ' . nj_datum($pp['plati_do']) . '.'); }
    /* úhrada konkrétnej objednávky prevodom: obdobie aj balík určuje objednávka, ostatné čakajúce ostávajú */
    if (isset($_POST['uhradene'])) {
        $oid = (string)$_POST['uhradene']; $obj = null;
        nj_uprav('objednavky', function ($o) use ($oid, $pp, &$obj) { if (($o[$oid]['partner'] ?? '') === $pp['id'] && $o[$oid]['stav'] === 'caka_prevod') { $o[$oid]['stav'] = 'zaplatene'; $o[$oid]['zaplatene'] = date('c'); $obj = $o[$oid]; } return $o; });
        if ($obj) { nj_aktivuj_balik($pp['id'], $obj['balik'], 'prevod:' . $oid, (int)($obj['mesiace'] ?? 12)); $pp = nj_partner($pp['id']); nj_sprava('Úhrada zapísaná: ' . NJ_BALIKY[$obj['balik']]['nazov'] . ' na ' . nj_obdobie((int)($obj['mesiace'] ?? 12)) . ', platí do ' . nj_datum($pp['plati_do']) . '.'); }
        else nj_sprava('Objednávka už nečaká na úhradu.', 'chyba');
    }
    if (isset($_POST['zrus_objednavku'])) { $oid = (string)$_POST['zrus_objednavku']; nj_uprav('objednavky', function ($o) use ($oid, $pp) { if (($o[$oid]['partner'] ?? '') === $pp['id'] && $o[$oid]['stav'] === 'caka_prevod') $o[$oid]['stav'] = 'zrusene'; return $o; }); nj_sprava('Objednávka zrušená.'); }
    /* prevzatie nevlastneného profilu: e-mail žiadateľa sa stane prihlásením, profil je overený, pošleme odkaz do Studia */
    if (isset($_POST['schval_prevzatie']) && $pp['stav'] === 'nevlastnena' && isset($pp['ziadosti_prevzatie'][(int)$_POST['schval_prevzatie']])) {
        $z = $pp['ziadosti_prevzatie'][(int)$_POST['schval_prevzatie']];
        if (nj_partner_podla_emailu($z['email'])) { nj_sprava('Tento e-mail už má inú jogovňu.', 'chyba'); }
        else {
            $pp['email'] = $z['email']; $pp['stav'] = 'schvalena'; $pp['schvalene'] = true; $pp['prevzate'] = ['kedy' => date('c'), 'kto' => $z['meno'], 'rola' => $z['rola'] ?? '']; $pp['ziadosti_prevzatie'] = [];
            if (!$pp['telefon'] && !empty($z['telefon'])) $pp['telefon'] = $z['telefon'];
            nj_partner_uloz($pp);
            $tok = bin2hex(random_bytes(12)); nj_uprav('reg_tokeny', fn($t) => $t + [$tok => ['partner' => $pp['id'], 'do' => time() + 7 * 86400]]);
            nj_email($pp['email'], 'najdijogu: profil ' . $pp['nazov'] . ' je váš', '<p>Dobrý deň, overili sme vás a profil <b>' . h($pp['nazov']) . '</b> na najdijogu.sk teraz spravujete vy. Je zadarmo.</p><p><a href="' . NJ_STUDIO . '/api/registracia.php?t=' . $tok . '" style="display:inline-block;background:#1f6f5a;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Otvoriť Studio</a></p><p>Odkaz platí 7 dní. V Studiu si doplníte fotky, popis, rozvrh, ceny a ponuku pre nováčikov a uvidíte, koľko ľudí si váš profil pozrelo.</p>');
            nj_audit('prevzatie_schvalene', ['partner' => $pp['id'], 'detail' => $z['meno']]); nj_sprava('Prevzatie schválené, odkaz do Studia odoslaný.');
        }
    }
    if (isset($_POST['zamietni_prevzatie']) && isset($pp['ziadosti_prevzatie'][(int)$_POST['zamietni_prevzatie']])) { array_splice($pp['ziadosti_prevzatie'], (int)$_POST['zamietni_prevzatie'], 1); nj_partner_uloz($pp); nj_audit('prevzatie_zamietnute', ['partner' => $pp['id']]); nj_sprava('Žiadosť zamietnutá.'); }
    if (isset($_POST['vybav_nahlasenie'])) { $i = (int)$_POST['vybav_nahlasenie']; nj_uprav('nahlasenia', function ($n) use ($i) { if (isset($n[$i])) $n[$i]['vybavene'] = date('c'); return $n; }); nj_sprava('Nahlásenie vybavené.'); }
    if (isset($_POST['zmaz_profil']) && $pp['stav'] === 'nevlastnena') { nj_uprav('partneri', function ($all) use ($pp) { unset($all[$pp['id']]); return $all; }); nj_audit('profil_zmazany', ['partner' => $pp['id'], 'detail' => $pp['nazov']]); nj_sprava('Nevlastnený profil odstránený.'); nj_presmeruj('admin'); }
    if (isset($_POST['uloz_poznamku'])) { $pp['poznamka_admin'] = mb_substr((string)$_POST['poznamka'], 0, 1000); nj_partner_uloz($pp); nj_sprava('Poznámka uložená.'); }
    if (isset($_POST['pridaj_email'])) { $e = mb_strtolower(trim((string)$_POST['pridaj_email'])); if (filter_var($e, FILTER_VALIDATE_EMAIL)) { $pp['google_emaily'][] = $e; $pp['google_emaily'] = array_values(array_unique($pp['google_emaily'])); nj_partner_uloz($pp); nj_audit('admin_email_priradenie', ['partner' => $pp['id'], 'detail' => $e]); nj_sprava('E-mail priradený.'); } }
    if (isset($_POST['pozerat_ako'])) { $_SESSION['partner_id'] = $pp['id']; nj_presmeruj('prehlad'); }
    header('Location: ' . NJ_STUDIO . '/?p=admin_partner&id=' . $pp['id']); exit;
}
$st = nj_stat_citaj($pp['id'], 30)['spolu']; $cl = nj_clanky($pp['id']);
?>
<p><a href="/?p=admin">‹ Partneri</a></p>
<h1><?= h($pp['nazov']) ?> <small class="stav stav-<?= h($pp['stav']) ?>"><?= h($pp['stav']) ?></small></h1>
<div class="dlazdice"><div class="dl"><b><?= h(NJ_BALIKY[$pp['balik']]['nazov']) ?></b><span>balík · platí do <?= nj_datum($pp['plati_do']) ?></span></div><div class="dl"><b><?= (int)($st['zobrazenie_profilu'] ?? 0) ?></b><span>zobrazení profilu 30 d</span></div><div class="dl"><b><?= count($cl) ?></b><span>článkov</span></div></div>
<div class="karta"><table class="tab"><tr><td>E-mail</td><td><?= h($pp['email']) ?> · Google účty: <?= h(implode(', ', $pp['google_emaily']) ?: '—') ?></td></tr><tr><td>Kontakt</td><td><?= h($pp['telefon']) ?> · <?= h($pp['web']) ?></td></tr><tr><td>Adresa</td><td><?= h($pp['adresa']) ?>, <?= h($pp['mesto']) ?> · poloha <?= $pp['lat'] ? round($pp['lat'], 4) . ', ' . round($pp['lng'], 4) : 'chýba' ?></td></tr><tr><td>Verejný profil</td><td><a href="<?= NJ_WEB ?>/jogovne/<?= h($pp['slug']) ?>" target="_blank"><?= NJ_WEB ?>/jogovne/<?= h($pp['slug']) ?></a></td></tr><tr><td>Vytvorené</td><td><?= nj_datum($pp['vytvorene']) ?> · upravené <?= nj_datum($pp['upravene']) ?></td></tr></table></div>
<?php $nahl = array_filter(nj_citaj('nahlasenia', []), fn($n) => $n['partner'] === $pp['id'] && !$n['vybavene']); if (!empty($pp['ziadosti_prevzatie']) || $nahl): ?>
<form method="post" class="karta"><input type="hidden" name="csrf" value="<?= nj_csrf() ?>">
<?php if (!empty($pp['ziadosti_prevzatie'])): ?><h3>Žiadosti o prevzatie profilu</h3><table class="tab"><?php foreach ($pp['ziadosti_prevzatie'] as $i => $z): ?><tr><td><b><?= h($z['meno']) ?></b> · <?= h($z['rola'] ?? '') ?><br><span class="tlm"><?= h($z['email']) ?> · <?= h($z['telefon']) ?> · <?= nj_datum($z['kedy']) ?></span><?= $z['sprava'] ? '<br>' . h($z['sprava']) : '' ?></td><td><?= !empty($z['domena_zhoda']) ? '✔ e-mail z domény webu' : '⚠ overiť telefonicky' ?></td><td><button class="btn mini primar" name="schval_prevzatie" value="<?= $i ?>" onclick="return confirm('Odovzdať profil tomuto e-mailu?')">Schváliť</button> <button class="btn mini" name="zamietni_prevzatie" value="<?= $i ?>">Zamietnuť</button></td></tr><?php endforeach; ?></table><?php endif; ?>
<?php if ($nahl): ?><h3>Nahlásenia (vybaviť do 30 dní)</h3><table class="tab"><?php foreach ($nahl as $i => $n): ?><tr><td><b><?= h($n['typ']) ?></b> · <?= nj_datum($n['kedy']) ?><br><?= h($n['sprava']) ?><br><span class="tlm"><?= h($n['email'] ?: 'bez kontaktu') ?></span></td><td><button class="btn mini" name="vybav_nahlasenie" value="<?= $i ?>">Vybavené</button></td></tr><?php endforeach; ?></table><?php endif; ?>
</form>
<?php endif; ?>
<?php $caka = array_filter(nj_citaj('objednavky', []), fn($o) => $o['partner'] === $pp['id'] && $o['stav'] === 'caka_prevod'); if ($caka): ?>
<form method="post" class="karta"><input type="hidden" name="csrf" value="<?= nj_csrf() ?>"><h3>Objednávky, ktoré čakajú na úhradu prevodom</h3><table class="tab"><?php foreach ($caka as $o): ?><tr><td><?= nj_datum($o['vytvorene']) ?></td><td><?= h(NJ_BALIKY[$o['balik']]['nazov']) ?> · <?= nj_obdobie((int)($o['mesiace'] ?? 12)) ?></td><td><?= (int)$o['suma'] ?> €</td><td>VS <?= h($o['vs'] ?? substr(preg_replace('/\D/', '', $o['id'] . '1'), 0, 10)) ?></td><td><button class="btn mini primar" name="uhradene" value="<?= h($o['id']) ?>" onclick="return confirm('Prišla platba <?= (int)$o['suma'] ?> € na účet?')">Uhradené, aktivovať</button> <button class="btn mini" name="zrus_objednavku" value="<?= h($o['id']) ?>">Zrušiť</button></td></tr><?php endforeach; ?></table></form>
<?php endif; ?>
<form method="post" class="karta formular"><input type="hidden" name="csrf" value="<?= nj_csrf() ?>">
<h3>Akcie</h3>
<div class="akcie"><?php foreach (['schvalena' => 'Schváliť', 'pozastavena' => 'Pozastaviť', 'registrovana' => 'Vrátiť na schválenie'] as $k => $t): if ($pp['stav'] !== $k): ?><button class="btn mini" name="stav" value="<?= $k ?>"><?= $t ?></button><?php endif; endforeach; ?>
<button class="btn mini" name="aktivuj" value="partner12" onclick="return confirm('Aktivovať Partner na 12 mesiacov bez objednávky?')">Partner na 12 mes. bez objednávky</button><button class="btn mini" name="aktivuj" value="pro" onclick="return confirm('Aktivovať Partner Pro na 12 mesiacov bez objednávky?')">Pro na 12 mes. bez objednávky</button>
<button class="btn mini" name="pozerat_ako" value="1">Pozerať Studio ako partner</button><?php if ($pp['stav'] === 'nevlastnena'): ?> <button class="btn mini" name="zmaz_profil" value="1" onclick="return confirm('Natrvalo odstrániť tento nevlastnený profil?')">Odstrániť profil</button><?php endif; ?></div>
<label>Priradiť ďalší Google e-mail (partner sa prihlási iným účtom) <input name="pridaj_email" type="email" placeholder="meno@gmail.com"> <button class="btn mini">Priradiť</button></label>
<label>Poznámka admina <textarea name="poznamka" rows="2"><?= h($pp['poznamka_admin']) ?></textarea> <button class="btn mini" name="uloz_poznamku" value="1">Uložiť poznámku</button></label>
</form>
<div class="karta"><h3>Články</h3><table class="tab"><?php foreach ($cl as $c): ?><tr><td><?= h($c['nadpis'] ?: $c['namet']) ?></td><td><span class="stav stav-<?= h($c['stav']) ?>"><?= h($c['stav']) ?></span></td><td><a href="/?p=admin_clanky&id=<?= h($c['id']) ?>">otvoriť</a></td></tr><?php endforeach; ?></table></div>
<div class="karta"><h3>Aktivity</h3><table class="tab"><?php foreach (nj_audit_citaj(40, $pp['id']) as $a): ?><tr><td><?= date('j.n. H:i', strtotime($a['t'])) ?></td><td><?= h($a['kto']) ?></td><td><?= h($a['akcia']) ?></td><td class="tlm"><?= h($a['detail'] ?? '') ?></td></tr><?php endforeach; ?></table></div>
