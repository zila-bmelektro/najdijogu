<?php
require_once __DIR__ . '/../lib/ai.php';
$cl = nj_clanky($partner['id']);
$aktivny = nj_partner_aktivny($partner); $mesiac = max(count(array_filter($cl, fn($c) => ($c['vytvorene'] ?? '') >= date('Y-m-01'))), (int)($partner['namety_mesiac'][date('Y-m')] ?? 0)); // počítadlo: zmazaný námet sa do mesiaca počíta tiež
$limit = $aktivny ? ($partner['balik'] === 'pro' ? 8 : 4) : 1;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    nj_over_csrf();
    if (isset($_POST['novy_namet'])) {
        $n = mb_substr(trim((string)$_POST['namet']), 0, 600);
        if ($mesiac >= $limit) { nj_sprava('Tento mesiac ste už vyčerpali námety vo svojom balíku (' . $limit . '). Ďalší pridáte od 1. dňa nového mesiaca.', 'chyba'); nj_presmeruj('clanky'); }
        if ($n === '') { nj_sprava('Napíšte námet.', 'chyba'); nj_presmeruj('clanky'); }
        $c = ['id' => 'c' . substr(bin2hex(random_bytes(6)), 0, 10), 'partner' => $partner['id'], 'namet' => $n, 'poznamka' => mb_substr(trim((string)($_POST['poznamka'] ?? '')), 0, 600), 'stav' => 'namet', 'vytvorene' => date('c'), 'nadpis' => '', 'perex' => '', 'html' => '', 'meta' => '', 'slug' => '', 'publikovane' => null];
        nj_clanok_uloz($c); $partner['namety_mesiac'] = [date('Y-m') => $mesiac + 1]; nj_partner_uloz($partner); nj_audit('clanok_namet', ['partner' => $partner['id'], 'clanok' => $c['id'], 'detail' => $n]);
        header('Location: ' . NJ_STUDIO . '/?p=clanok&id=' . $c['id'] . '&generuj=1'); exit;
    }
    if (isset($_POST['navrhni'])) {
        if (nj_ai_navrhy_mesiac($partner) >= NJ_AI_NAVRHY) { nj_sprava('Tento mesiac ste si dali navrhnúť témy ' . NJ_AI_NAVRHY . '-krát, viac sa nedá. Ďalšie návrhy budú od 1. dňa nového mesiaca, vlastný námet môžete napísať aj teraz.', 'chyba'); nj_presmeruj('clanky'); }
        $nove = nj_ai_namety($partner);
        if (!$nove) { nj_sprava('Témy sa nepodarilo navrhnúť (AI nedostupná). Skúste to o chvíľu.', 'chyba'); nj_presmeruj('clanky'); }
        $_SESSION['navrhy_nametov'] = $nove;
        nj_uprav('partneri', function ($all) use ($partner) { $all[$partner['id']]['navrhy_mesiac'] = [date('Y-m') => nj_ai_navrhy_mesiac($all[$partner['id']]) + 1]; return $all; });
        nj_audit('clanok_navrhy', ['partner' => $partner['id']]); nj_presmeruj('clanky');
    }
}
$navrhy = $_SESSION['navrhy_nametov'] ?? []; $navrhy_ostava = max(0, NJ_AI_NAVRHY - nj_ai_navrhy_mesiac($partner));
$stavy = ['namet' => 'námet', 'koncept' => 'koncept — na úpravu a schválenie', 'schvalene' => 'schválené vami · čaká na publikovanie', 'publikovany' => 'publikovaný', 'zamietnuty' => 'zamietnutý'];
?>
<h1>Články</h1>
<p class="drobne">Tento mesiac: <?= $mesiac ?> z <?= $limit ?> námetov<?= $aktivny ? '' : ' (bezplatný profil má 1 článok mesačne, Partner štyri, Pro osem)' ?>. Postup: námet → AI napíše koncept → vy ho upravíte a schválite → <?= ($partner['stav'] === 'schvalena' && $aktivny) ? 'článok sa hneď zverejní' : 'my ho zverejníme (do 24 h)' ?> pod hlavičkou vašej jogovne na najdijogu.sk.</p>
<div class="karta">
<form method="post" class="formular"><input type="hidden" name="csrf" value="<?= nj_csrf() ?>">
<label>Nový námet (o čom má článok byť) <input name="namet" maxlength="600" placeholder="Ako začať s jogou po štyridsiatke" <?= $mesiac >= $limit ? 'disabled' : '' ?> list="navrhy"></label>
<datalist id="navrhy"><?php foreach ($navrhy as $n): ?><option value="<?= h($n) ?>"><?php endforeach; ?></datalist>
<label>Poznámka pre autora (nepovinné) <input name="poznamka" maxlength="600" placeholder="spomeň náš ranný Mysore kurz od októbra"></label>
<div class="akcie"><button class="btn primar" name="novy_namet" value="1" <?= $mesiac >= $limit ? 'disabled' : '' ?>>Napísať koncept</button> <button class="btn" name="navrhni" value="1" <?= $navrhy_ostava ? '' : 'disabled' ?>>Navrhni mi témy</button></div>
<p class="drobne">Návrhy tém tento mesiac: <?= nj_ostava($navrhy_ostava) ?> z <?= NJ_AI_NAVRHY ?>.</p>
<?php if ($navrhy): ?><p class="drobne">Návrhy: <?php foreach ($navrhy as $n): ?><a href="#" class="navrh" data-t="<?= h($n) ?>"><?= h($n) ?></a> · <?php endforeach; ?></p><?php endif; ?>
</form></div>
<table class="tab"><thead><tr><th>Článok</th><th>Stav</th><th>Zobrazenia</th><th>Zmenené</th></tr></thead><tbody>
<?php $st = nj_stat_citaj($partner['id'], 365); foreach ($cl as $c): ?>
<tr><td><a href="/?p=clanok&id=<?= h($c['id']) ?>"><?= h($c['nadpis'] ?: $c['namet']) ?></a></td><td><span class="stav stav-<?= h($c['stav']) ?>"><?= h($stavy[$c['stav']] ?? $c['stav']) ?></span></td><td><?= (int)($st['spolu_objekty']['clanok_zobrazenie:' . $c['id']] ?? 0) ?></td><td><?= nj_datum($c['upravene']) ?></td></tr>
<?php endforeach; if (!$cl): ?><tr><td colspan="4" class="tlm">Zatiaľ žiadny článok. Začnite námetom hore.</td></tr><?php endif; ?>
</tbody></table>
