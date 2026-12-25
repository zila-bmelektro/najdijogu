<?php
/* najdijogu.sk — dynamická sitemap (/sitemap.xml → sitemap.php cez .htaccess):
   úvod + statické stránky zo seo-stranky.json (generuje nastroje/seo-generuj.mjs) + schválené jogovne, mestá a články. */
require __DIR__ . '/studio/lib/uzemie.php';
header('Content-Type: application/xml; charset=UTF-8');
$u = [];
$pridaj = function (string $cesta, ?string $lastmod, float $prio) use (&$u) { $u[$cesta] = [$lastmod ? substr($lastmod, 0, 10) : null, $prio]; };
$pridaj('/', null, 1.0);
foreach (json_decode((string)@file_get_contents(__DIR__ . '/seo-stranky.json'), true) ?: [] as $s) $pridaj($s['url'], $s['lastmod'] ?? null, (float)($s['priorita'] ?? 0.6));
$pridaj('/jogovne/', null, 0.8);
$pridaj('/pre-jogovne', null, 0.6);
$pridaj('/jogovne/pridat', null, 0.4);
$mesta = []; $uzemia = [];
foreach (nj_partneri() as $p) {
    if (!in_array($p['stav'] ?? '', ['schvalena', 'nevlastnena'], true)) continue;
    $pridaj('/jogovne/' . $p['slug'], $p['upravene'] ?? null, 0.7);
    if (!empty($p['mesto'])) { $m = nj_mesto_slug($p); $mesta[$m] = max($mesta[$m] ?? '', (string)($p['upravene'] ?? '')); }
    if ($o = nj_obec_partnera($p)) foreach (['/jogovne/kraj/' . nj_uzemie()['kraje'][$o['kraj']]['slug'], '/jogovne/okres/' . nj_uzemie()['okresy'][$o['okres']]['slug']] as $c) $uzemia[$c] = max($uzemia[$c] ?? '', (string)($p['upravene'] ?? ''));
    foreach (nj_clanky($p['id']) as $c) if (($c['stav'] ?? '') === 'publikovany') $pridaj('/jogovne/' . $p['slug'] . '/clanky/' . $c['slug'], $c['upravene'] ?? ($c['publikovane'] ?? null), 0.5);
}
foreach ($uzemia as $c => $t) $pridaj($c, $t ?: null, 0.6);
foreach ($mesta as $m => $t) $pridaj('/joga/' . $m, $t ?: null, 0.7);
$pridaj('/pravne/ochrana-udajov.html', null, 0.2);
$pridaj('/pravne/podmienky.html', null, 0.2);
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($u as $cesta => [$lm, $prio]) echo '  <url><loc>' . h(NJ_WEB . $cesta) . '</loc>' . ($lm ? '<lastmod>' . h($lm) . '</lastmod>' : '') . '<priority>' . number_format($prio, 1) . '</priority></url>' . "\n";
echo '</urlset>' . "\n";
