<?php
/* najdijogu.sk/jogovne/ — verejný adresár: zoznam podľa polohy + profil + články + registrácia.
   Cesty (cez .htaccess): /jogovne/ · /jogovne/pridat · /jogovne/<slug> · /jogovne/<slug>/clanky/<clanok> · /jogovne/udalost (POST štatistika)
   · /joga/<mesto> (= ?c=mesto/<mesto>, stránka mesta pre SEO; len mestá so schválenou jogovňou, inak 404)
   · /jogovne/kraj/<kraj> · /jogovne/okres/<okres> (mapa a zoznam územia; bez jogovne noindex) */
require __DIR__ . '/../studio/lib/uzemie.php'; require __DIR__ . '/../studio/lib/google.php';
$cesta = trim((string)($_GET['c'] ?? ''), '/'); $casti = $cesta === '' ? [] : explode('/', $cesta);
$view = 'zoznam'; $partner = null; $clanok = null;
if (($casti[0] ?? '') === 'pridat') $view = 'pridat';
elseif (($casti[0] ?? '') === 'pre-jogovne') $view = 'pre';
elseif (($casti[0] ?? '') === 'udalost') $view = 'udalost';
elseif (($casti[0] ?? '') === 'mesto' && !empty($casti[1])) $view = 'mesto';
elseif (in_array($casti[0] ?? '', ['kraj', 'okres'], true)) $view = 'uzemie';
elseif ($casti) { $partner = nj_partner_podla_slugu($casti[0]); if (!$partner || !in_array($partner['stav'], ['schvalena', 'nevlastnena'], true)) { http_response_code(404); $view = '404'; } elseif (in_array($casti[1] ?? '', ['prevziat', 'nahlasit'], true)) { $view = $casti[1]; } elseif (($casti[1] ?? '') === 'clanky' && !empty($casti[2])) { foreach (nj_clanky($partner['id']) as $c) if ($c['slug'] === $casti[2] && $c['stav'] === 'publikovany') $clanok = $c; $view = $clanok ? 'clanok' : '404'; if (!$clanok) http_response_code(404); } else $view = 'profil'; }

/* ---- štatistika (POST z prehliadača, bez cookies; kokpit sa nepočíta) ---- */
if ($view === 'udalost') {
    header('Content-Type: text/plain'); nj_rate_limit('udalost', 100, 60); if (nj_je_bot()) exit('ok'); $u = preg_replace('/[^a-z_]/', '', $_POST['u'] ?? ''); $pid = preg_replace('/[^a-z0-9]/', '', $_POST['p'] ?? ''); $o = preg_replace('/[^a-z0-9]/', '', $_POST['o'] ?? '');
    if ($pid && in_array($u, ['klik_web', 'klik_telefon', 'klik_rezervacia', 'klik_mapa', 'clanok_docitanie', 'clanok_klik_jogovna'], true) && nj_partner($pid)) nj_stat_zapis($pid, $u, $o);
    exit('ok');
}
/* ---- registrácia jogovne ---- */
$chyby = []; $odoslane = false;
if ($view === 'pridat' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    nj_rate_limit('registracia', 5, 3600);
    if (!empty($_POST['web2'])) exit('ok'); // honeypot
    $z = fn($k, $m = 200) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $m);
    $d = ['nazov' => $z('nazov', 80), 'email' => mb_strtolower($z('email', 120)), 'telefon' => $z('telefon', 40), 'web' => $z('web', 200), 'mesto' => $z('mesto', 60), 'adresa' => $z('adresa', 160), 'popis' => $z('popis', 1500), 'styly' => nj_styly_z_formulara($_POST)];
    if (mb_strlen($d['nazov']) < 2) $chyby[] = 'Napíšte názov jogovne.';
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $chyby[] = 'Napíšte platný e-mail.';
    if (mb_strlen($d['mesto']) < 2) $chyby[] = 'Napíšte mesto.';
    if (empty($_POST['suhlas'])) $chyby[] = 'Potvrďte súhlas so zverejnením profilu.';
    if (!$chyby && nj_partner_podla_emailu($d['email'])) $chyby[] = 'Tento e-mail už jogovňu má — prihláste sa do Studia.';
    if (!$chyby) {
        if ($d['web'] && !preg_match('~^https?://~', $d['web'])) $d['web'] = 'https://' . $d['web'];
        $p = nj_novy_partner($d);
        $tok = bin2hex(random_bytes(12)); nj_uprav('reg_tokeny', fn($t) => $t + [$tok => ['partner' => $p['id'], 'do' => time() + 7 * 86400]]);
        nj_audit('registracia', ['partner' => $p['id'], 'detail' => $p['nazov'] . ' · ' . $p['mesto']]);
        nj_email($d['email'], 'najdijogu: dokončite registráciu jogovne ' . $d['nazov'], '<p>Ďakujeme! Jogovňa <b>' . h($d['nazov']) . '</b> je zapísaná. Registráciu dokončíte jedným klikom — overíme tým e-mail a rovno vás prihlásime do Studia:</p><p><a href="' . NJ_STUDIO . '/api/registracia.php?t=' . $tok . '" style="display:inline-block;background:#1f6f5a;color:#fff;padding:10px 18px;border-radius:999px;text-decoration:none;font-weight:600">Dokončiť registráciu</a></p><p>Potom si v Studiu doplníte popis, fotky, služby a ceny. Profil zverejníme po krátkej kontrole (do 1 pracovného dňa).</p><p style="color:#5d6963;font-size:13px">Odkaz platí 7 dní. Ak ste jogovňu neprihlasovali vy, tento e-mail ignorujte.</p>');
        nj_email(NJ_ADMINI[0], 'najdijogu: nová jogovňa — ' . $d['nazov'] . ' (' . $d['mesto'] . ')', '<p>' . h($d['nazov']) . ', ' . h($d['mesto']) . ', ' . h($d['email']) . '</p><p><a href="' . NJ_STUDIO . '/?p=admin_partner&id=' . $p['id'] . '">Otvoriť v admine</a></p>');
        $odoslane = true;
    }
}
/* ---- prevzatie nevlastneného profilu a nahlásenie chyby ---- */
$prevzatieOk = false; $nahlasenieOk = false;
if (in_array($view, ['prevziat', 'nahlasit'], true) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    nj_rate_limit($view, 5, 3600);
    if (!empty($_POST['web2'])) exit('ok'); // honeypot
    $z = fn($k, $m = 200) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $m);
    if ($view === 'prevziat') {
        $d = ['meno' => $z('meno', 80), 'email' => mb_strtolower($z('email', 120)), 'telefon' => $z('telefon', 40), 'rola' => $z('rola', 40), 'sprava' => $z('sprava', 600), 'kedy' => date('c')];
        if ($partner['stav'] !== 'nevlastnena') $chyby[] = 'Tento profil už jogovňa spravuje. Ak je to omyl, napíšte nám.';
        if (mb_strlen($d['meno']) < 2) $chyby[] = 'Napíšte svoje meno.';
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $chyby[] = 'Napíšte platný e-mail.';
        if (empty($_POST['suhlas'])) $chyby[] = 'Potvrďte, že jogovňu zastupujete.';
        if (!$chyby && nj_partner_podla_emailu($d['email'])) $chyby[] = 'Tento e-mail už spravuje inú jogovňu. Napíšte nám, pridáme vám ďalšiu.';
        if (!$chyby) {
            $webDomena = preg_replace('/^www\./', '', (string)parse_url($partner['web'] ?? '', PHP_URL_HOST));
            $d['domena_zhoda'] = $webDomena !== '' && str_ends_with($d['email'], '@' . $webDomena);
            nj_uprav('partneri', function ($all) use ($partner, $d) { if (isset($all[$partner['id']])) $all[$partner['id']]['ziadosti_prevzatie'][] = $d; return $all; });
            nj_audit('prevzatie_ziadost', ['partner' => $partner['id'], 'detail' => $d['meno'] . ($d['domena_zhoda'] ? ' (e-mail z domény webu)' : '')]);
            nj_email(NJ_ADMINI[0], 'najdijogu: žiadosť o prevzatie — ' . $partner['nazov'], '<p>' . h($d['meno']) . ' (' . h($d['rola']) . ', ' . h($d['email']) . ', ' . h($d['telefon']) . ') chce prevziať profil <b>' . h($partner['nazov']) . '</b>, ' . h($partner['mesto']) . '.' . ($d['domena_zhoda'] ? ' E-mail je z domény webu jogovne.' : ' <b>E-mail nie je z domény webu — overte telefonicky.</b>') . '</p><p>' . h($d['sprava']) . '</p><p><a href="' . NJ_STUDIO . '/?p=admin_partner&id=' . $partner['id'] . '">Schváliť v admine</a></p>');
            nj_email($d['email'], 'najdijogu: žiadosť o prevzatie profilu ' . $partner['nazov'], '<p>Dobrý deň, dostali sme žiadosť o prevzatie profilu <b>' . h($partner['nazov']) . '</b>. Overíme, že jogovňu zastupujete (zvyčajne do 1 pracovného dňa), a pošleme vám odkaz na prihlásenie do Studia. Profil je a ostane zadarmo.</p>');
            $prevzatieOk = true;
        }
    } else {
        $d = ['partner' => $partner['id'], 'typ' => in_array($_POST['typ'] ?? '', ['chyba', 'zatvorene', 'odstranit'], true) ? $_POST['typ'] : 'chyba', 'sprava' => $z('sprava', 1000), 'email' => mb_strtolower($z('email', 120)), 'kedy' => date('c'), 'vybavene' => false];
        if ($d['sprava'] === '' && $d['typ'] === 'chyba') $chyby[] = 'Napíšte, čo treba opraviť.';
        if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $chyby[] = 'E-mail nie je platný.';
        if (!$chyby) {
            nj_uprav('nahlasenia', fn($n) => array_merge($n, [$d]));
            nj_audit('nahlasenie', ['partner' => $partner['id'], 'detail' => $d['typ']]);
            nj_email(NJ_ADMINI[0], 'najdijogu: nahlásenie (' . $d['typ'] . ') — ' . $partner['nazov'], '<p>' . h($d['sprava']) . '</p><p>Kontakt: ' . h($d['email'] ?: '—') . '</p><p><a href="' . NJ_STUDIO . '/?p=admin_partner&id=' . $partner['id'] . '">Otvoriť v admine</a> · vybaviť do 30 dní</p>');
            $nahlasenieOk = true;
        }
    }
}
/* ---- zoznam: poloha + filtre ---- */
/* poloha návštevníka sem nechodí: vzdialenosti počíta jogovne.js priamo v prehliadači */
$stylyVsetky = nj_styly_vsetky(); $styl = in_array($_GET['styl'] ?? '', $stylyVsetky, true) ? $_GET['styl'] : ''; $mestoQ = mb_strtolower(trim((string)($_GET['mesto'] ?? '')));
$zoznam = [];
if ($view === 'zoznam') {
    foreach (nj_partneri() as $p) {
        if (!in_array($p['stav'], ['schvalena', 'nevlastnena'], true)) continue;
        if ($styl && !in_array($styl, $p['styly'], true)) continue;
        if ($mestoQ && !str_contains(nj_slug($p['mesto'] . ' ' . $p['adresa']), nj_slug($mestoQ))) continue; // aj bez diakritiky
        $zoznam[] = $p;
    }
    usort($zoznam, 'nj_zorad');
    foreach ($zoznam as $p) nj_stat_zapis($p['id'], 'zobrazenie_v_zozname');
}
/* ---- mestá: stránka /joga/<mesto> + odkazy „Joga podľa mesta“ (len mestá so schválenou jogovňou) ---- */
$mesta = [];
foreach (nj_partneri() as $p) if (nj_verejna($p) && !empty($p['mesto'])) { $m = nj_mesto_slug($p); $mesta[$m]['nazov'] = $mesta[$m]['nazov'] ?? (nj_obec_partnera($p)['nazov'] ?? $p['mesto']); $mesta[$m]['pocet'] = ($mesta[$m]['pocet'] ?? 0) + 1; }
uasort($mesta, fn($a, $b) => [$b['pocet'], $a['nazov']] <=> [$a['pocet'], $b['nazov']]);
$mestoSlug = $view === 'mesto' ? preg_replace('/[^a-z0-9-]/', '', $casti[1]) : ''; $mestoNazov = $mesta[$mestoSlug]['nazov'] ?? '';
if ($view === 'mesto') {
    if (!$mestoNazov) { http_response_code(404); $view = '404'; }
    else {
        foreach (nj_partneri() as $p) if (nj_verejna($p) && nj_mesto_slug($p) === $mestoSlug) $zoznam[] = $p;
        usort($zoznam, 'nj_zorad');
        foreach ($zoznam as $p) nj_stat_zapis($p['id'], 'zobrazenie_v_zozname');
    }
}
/* ---- mapa: počty podľa kraja, okresu a obce; stránky /jogovne/kraj/… a /jogovne/okres/… ---- */
$uzKraj = null; $uzOkres = null; $uzNazov = ''; $mestoObec = null;
$pocty = in_array($view, ['zoznam', 'mesto', 'uzemie'], true) ? nj_uzemie_pocty() : [];
if ($view === 'mesto') $mestoObec = $pocty['obec'][$mestoSlug][0] ?? null;
if ($view === 'uzemie') {
    $id = isset($casti[2]) ? null : nj_uzemie_podla_slugu($casti[0] === 'kraj' ? 'kraje' : 'okresy', $casti[1] ?? '');
    if (!$id) { http_response_code(404); $view = '404'; }
    else {
        if ($casti[0] === 'kraj') { $uzKraj = $id; $uzNazov = nj_uzemie()['kraje'][$id]['nazov']; } else { $uzOkres = $id; $uzNazov = 'okres ' . nj_uzemie()['okresy'][$id]['nazov']; }
        foreach (nj_partneri() as $p) if (nj_verejna($p) && ($o = nj_obec_partnera($p)) && ($uzKraj ? $o['kraj'] === $uzKraj : $o['okres'] === $uzOkres)) $zoznam[] = $p;
        usort($zoznam, 'nj_zorad');
        foreach ($zoznam as $p) nj_stat_zapis($p['id'], 'zobrazenie_v_zozname');
    }
}
if ($view === 'profil') nj_stat_zapis($partner['id'], 'zobrazenie_profilu');
if ($view === 'clanok') nj_stat_zapis($partner['id'], 'clanok_zobrazenie', $clanok['id']);
$titul = ['zoznam' => 'Jogovne v tvojom okolí: jogové štúdiá na Slovensku a v Česku', 'pridat' => 'Prihlásiť jogovňu zadarmo', 'pre' => 'Pre majiteľov jogovní: profil, ktorý vám privedie ľudí z okolia', 'mesto' => 'Joga ' . $mestoNazov . ': jogovne a lekcie jogy', 'uzemie' => 'Joga ' . $uzNazov . ': jogovne a lekcie jogy', 'prevziat' => 'Prevziať profil ' . ($partner['nazov'] ?? ''), 'nahlasit' => 'Nahlásiť chybu · ' . ($partner['nazov'] ?? ''), 'profil' => ($partner['nazov'] ?? '') . ($partner ? ' – joga ' . $partner['mesto'] : ''), 'clanok' => $clanok['nadpis'] ?? '', '404' => 'Nenašli sme'][$view];
$popisMeta = ['zoznam' => 'Nájdi jogovňu podľa polohy, štýlu a mesta. Kurzy pre začiatočníkov, Mysore, skupinové lekcie na Slovensku a v Česku.', 'pridat' => 'Prihláste svoju jogovňu na najdijogu.sk — bezplatný profil, fotky, rozvrh, ceny a štatistiky.', 'pre' => 'Vediete jogovňu alebo jogové štúdio? Prevezmite si profil zadarmo: fotky, rozvrh, ceny, ponuka pre nováčikov a štatistiky klikov. Bez viazanosti.', 'mesto' => 'Kde cvičiť jogu v meste ' . $mestoNazov . ': ' . count($zoznam) . ' ' . (count($zoznam) === 1 ? 'jogovňa' : (count($zoznam) < 5 ? 'jogovne' : 'jogovní')) . ' so štýlmi, cenami a kontaktom.', 'uzemie' => 'Kde cvičiť jogu, ' . $uzNazov . ': ' . nj_jogovni(count($zoznam)) . ' na mape podľa okresov, miest a obcí, so štýlmi, cenami a kontaktom.', 'profil' => $partner ? mb_substr($partner['popis'] ?: ($partner['nazov'] . ', ' . $partner['mesto']), 0, 155) : '', 'clanok' => $clanok['meta'] ?? '', '404' => ''][$view] ?? '';
/* ---- SEO: canonical, robots, Open Graph, JSON-LD ---- */
$filtrovane = (bool)array_intersect(array_keys($_GET), ['lat', 'lng', 'mesto', 'km', 'styl', 'min', 'r']);
$kanon = ['zoznam' => '/jogovne/', 'pridat' => '/jogovne/pridat', 'pre' => '/pre-jogovne', 'mesto' => '/joga/' . $mestoSlug, 'uzemie' => '/jogovne/' . ($uzKraj ? 'kraj' : 'okres') . '/' . ($casti[1] ?? ''), 'profil' => '/jogovne/' . ($partner['slug'] ?? ''), 'clanok' => '/jogovne/' . ($partner['slug'] ?? '') . '/clanky/' . ($clanok['slug'] ?? ''), '404' => null][$view] ?? null;
$robots = ($view === '404' || ($view === 'uzemie' && !$zoznam) || $filtrovane || in_array($view, ['prevziat', 'nahlasit'], true)) ? 'noindex,follow' : 'index,follow,max-image-preview:large';
$ogObr = ($partner && $partner['fotky']) ? NJ_WEB . '/obrazky/jogovne/' . rawurlencode($partner['fotky'][0]) : NJ_WEB . '/og/najdijogu.png';
$omrv = function (array $z) { $z = array_values($z); return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn($i, $x) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $x[0], 'item' => NJ_WEB . $x[1]], array_keys($z), $z)]; };
$polozka = fn(array $p, int $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => NJ_WEB . '/jogovne/' . $p['slug'], 'name' => $p['nazov']];
$ld = [];
/* otázky na stránke pre majiteľov: jeden zdroj pre text aj FAQPage */
$otazky = [
    ['Koľko to stojí?', 'Profil je zadarmo a zadarmo ostáva. Partner stojí ' . NJ_BALIKY['partner12']['mesacne'] . ' € mesačne alebo ' . NJ_BALIKY['partner12']['cena'] . ' € ročne, Partner Pro ' . NJ_BALIKY['pro']['mesacne'] . ' € mesačne alebo ' . NJ_BALIKY['pro']['cena'] . ' € ročne. Ceny sú bez DPH.'],
    ['Musím sa k niečomu zaviazať?', 'Nie. Platený balík nemá viazanosť. Keď ho neobnovíte, profil ostane v adresári ako bezplatný.'],
    ['Na najdijogu.sk je už profil našej jogovne. Prečo?', 'Niektoré profily pripravujeme vopred z verejných zdrojov, najmä z webu jogovne, a označujeme ich ako neoverené. Prevzatím ich získate do svojej správy. Ak profil nechcete, na jeho stránke je tlačidlo na odstránenie.'],
    ['Ako overíte, že jogovňu zastupujem?', 'Najrýchlejšie podľa e-mailu z domény vášho webu. Inak vám zavoláme.'],
    ['Zoberiete nám rezervácie?', 'Nie. Tlačidlo rezervácie vedie do vášho systému, telefón a web priamo k vám. Provízie z lekcií neberieme.'],
    ['Čo robí AI v článkoch?', 'Zadáte námet, AI pripraví návrh a vy ho upravíte a schválite. S aktívnym plateným balíkom ho zverejníte rovno, inak ho zverejníme po našej kontrole.'],
];
if ($view === 'pre') { $ld[] = ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($o) => ['@type' => 'Question', 'name' => $o[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $o[1]]], $otazky)]; $ld[] = $omrv([['najdijogu.sk', '/'], ['Pre jogovne', '/pre-jogovne']]); }
if ($view === 'zoznam' && !$filtrovane) $ld[] = ['@type' => 'CollectionPage', 'name' => $titul, 'url' => NJ_WEB . '/jogovne/', 'inLanguage' => 'sk', 'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => array_map($polozka, $zoznam, array_keys($zoznam))]];
if ($view === 'mesto') { $ld[] = ['@type' => 'CollectionPage', 'name' => $titul, 'url' => NJ_WEB . $kanon, 'inLanguage' => 'sk', 'about' => ['@type' => 'City', 'name' => $mestoNazov], 'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => array_map($polozka, $zoznam, array_keys($zoznam))]]; $ld[] = $omrv([['najdijogu.sk', '/'], ['Jogovne', '/jogovne/'], ['Joga ' . $mestoNazov, $kanon]]); }
if ($view === 'uzemie') {
    $ld[] = ['@type' => 'CollectionPage', 'name' => $titul, 'url' => NJ_WEB . $kanon, 'inLanguage' => 'sk', 'about' => ['@type' => 'AdministrativeArea', 'name' => $uzNazov], 'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => array_map($polozka, $zoznam, array_keys($zoznam))]];
    $k = nj_uzemie()['kraje'][$uzKraj ?? nj_uzemie()['okresy'][$uzOkres]['kraj']];
    $ld[] = $omrv(array_merge([['najdijogu.sk', '/'], ['Jogovne', '/jogovne/'], [$k['nazov'], '/jogovne/kraj/' . $k['slug']]], $uzOkres ? [[$uzNazov, $kanon]] : []));
}
if ($view === 'profil') {
    /* hodnotenia z Google nepreberáme vôbec (podmienky Places), teda ani do schema.org */
    $ld[] = array_filter(['@type' => 'ExerciseGym', '@id' => NJ_WEB . $kanon . '#jogovna', 'name' => $partner['nazov'], 'url' => NJ_WEB . $kanon, 'description' => mb_substr($partner['popis'] ?? '', 0, 500) ?: null, 'telephone' => $partner['telefon'] ?: null,
        'image' => $partner['fotky'] ? array_map(fn($f) => NJ_WEB . '/obrazky/jogovne/' . rawurlencode($f), $partner['fotky']) : null,
        'address' => ['@type' => 'PostalAddress', 'streetAddress' => $partner['adresa'] ?: null, 'addressLocality' => $partner['mesto'], 'addressCountry' => $partner['krajina'] ?? 'SK'],
        'geo' => $partner['lat'] ? ['@type' => 'GeoCoordinates', 'latitude' => $partner['lat'], 'longitude' => $partner['lng']] : null,
        'sameAs' => array_values(array_filter([$partner['web'] ?? '', $partner['instagram'] ?? '', $partner['facebook'] ?? ''])) ?: null,
        'hasMap' => nj_google_url($partner) ?: null,
        'keywords' => $partner['styly'] ? implode(', ', $partner['styly']) : null,
        'makesOffer' => $partner['sluzby'] ? array_map(fn($x) => ['@type' => 'Offer', 'name' => $x['nazov'], 'description' => ($x['popis'] ?? '') ?: null, 'priceSpecification' => ['@type' => 'PriceSpecification', 'description' => $x['cena'] ?? '']], $partner['sluzby']) : null]);
    $ld[] = $omrv([['najdijogu.sk', '/'], ['Jogovne', '/jogovne/']] + ($partner['mesto'] && isset($mesta[nj_mesto_slug($partner)]) ? [2 => ['Joga ' . $partner['mesto'], '/joga/' . nj_mesto_slug($partner)]] : []) + [3 => [$partner['nazov'], $kanon]]);
}
if ($view === 'clanok') {
    $ld[] = array_filter(['@type' => 'Article', 'headline' => $clanok['nadpis'], 'description' => $clanok['perex'], 'url' => NJ_WEB . $kanon, 'mainEntityOfPage' => NJ_WEB . $kanon, 'inLanguage' => 'sk', 'datePublished' => $clanok['publikovane'], 'dateModified' => $clanok['upravene'] ?? $clanok['publikovane'], 'image' => $ogObr,
        'author' => ['@type' => 'Organization', 'name' => $partner['nazov'], 'url' => NJ_WEB . '/jogovne/' . $partner['slug']], 'publisher' => ['@type' => 'Organization', 'name' => 'najdijogu.sk', 'url' => NJ_WEB . '/', 'logo' => ['@type' => 'ImageObject', 'url' => NJ_WEB . '/logo/najdijogu-znak.svg']]]);
    $ld[] = $omrv([['najdijogu.sk', '/'], ['Jogovne', '/jogovne/'], [$partner['nazov'], '/jogovne/' . $partner['slug']], [$clanok['nadpis'], $kanon]]);
}
?><!DOCTYPE html>
<html lang="sk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($titul) ?> · najdijogu.sk</title><meta name="description" content="<?= h($popisMeta) ?>">
<link rel="icon" href="/ikona.svg"><link rel="stylesheet" href="/style.css"><link rel="stylesheet" href="/jogovne/jogovne.css?v=6">
<meta name="robots" content="<?= $robots ?>"><?php if ($kanon): ?><link rel="canonical" href="<?= h(NJ_WEB . $kanon) ?>"><?php endif; ?>
<meta property="og:type" content="<?= $view === 'clanok' ? 'article' : 'website' ?>"><meta property="og:site_name" content="najdijogu.sk"><meta property="og:locale" content="sk_SK"><meta property="og:title" content="<?= h($titul) ?>"><meta property="og:description" content="<?= h($popisMeta) ?>"><?php if ($kanon): ?><meta property="og:url" content="<?= h(NJ_WEB . $kanon) ?>"><?php endif; ?><meta property="og:image" content="<?= h($ogObr) ?>"><meta name="twitter:card" content="summary_large_image">
<?php if ($ld): ?><script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@graph' => $ld], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script><?php endif; ?>
</head><body class="jogovne-web">
<header class="hlavicka"><a class="logo" href="/"><svg class="logo-znak" viewBox="0 0 112 112" aria-hidden="true"><path d="M56 6c-24 0-40 17-40 39 0 28 40 60 40 60s40-32 40-60c0-22-16-39-40-39z" fill="#1f6f5a"/><g fill="none" stroke="#f3efe4" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><circle cx="56" cy="22" r="6.5" fill="#f3efe4" stroke="none"/><path d="M56 31v30M56 40l-12-13M56 40l12-13M56 61v24M56 61l11 8-11 7"/></g></svg>najdi<b>jogu</b><span class="tld">.sk</span></a><nav class="hlavicka-nav"><a href="/#dych">Cvičiť doma</a><a href="/cvicenia/">Zostavy</a><a href="/jogovne/">Jogovne</a><a href="/pre-jogovne">Pre jogovne</a></nav></header>
<main class="jg">
<?php if (in_array($view, ['zoznam', 'mesto', 'uzemie'], true)): ?>
<?php if ($view === 'uzemie'): ?>
<p class="omrvinky"><a href="/jogovne/">‹ Všetky jogovne</a></p>
<h1>Joga <?= h($uzNazov) ?></h1>
<?= nj_mapa_blok($pocty, $uzKraj, $uzOkres) ?>
<?php endif; ?>
<?php if ($view === 'mesto'): ?>
<p class="omrvinky"><a href="/jogovne/">‹ Všetky jogovne</a></p>
<h1>Joga <?= h($mestoNazov) ?>: jogovne a lekcie</h1>
<p class="perex">Kde cvičiť jogu v meste <?= h($mestoNazov) ?>: <?= count($zoznam) ?> <?= count($zoznam) === 1 ? 'jogovňa' : (count($zoznam) < 5 ? 'jogovne' : 'jogovní') ?> so štýlmi, cenami a kontaktom. Doma môžeš medzitým cvičiť s <a href="/cvicenia/">našimi zostavami</a> v tempe vlastného dychu.</p>
<?php if ($mestoObec) echo nj_mapa_blok($pocty, null, null, $mestoObec); ?>
<?php elseif ($view === 'zoznam'): ?>
<h1>Jogovne v tvojom okolí</h1>
<p class="perex">Doma je skvelý začiatok. Keď chceš učiteľa, ktorý ti opraví Chaturangu, alebo ľudí, ktorých joga baví ako teba — tu nájdeš, kam ísť.</p>
<form class="filtre" method="get" id="f-filtre">
  <button type="button" class="btn primar" id="btn-poloha">📍 Použiť moju polohu</button>
  <input name="mesto" value="<?= h($mestoQ) ?>" placeholder="alebo mesto…" class="pole" aria-label="Mesto">
  <select id="km" class="pole" aria-label="Okruh" hidden><?php foreach ([5, 10, 25, 50, 100, 200] as $k): ?><option value="<?= $k ?>" <?= $k === 25 ? 'selected' : '' ?>>do <?= $k ?> km</option><?php endforeach; ?></select>
  <select name="styl" class="pole" aria-label="Štýl jogy"><option value="">všetky štýly</option><?php foreach ($stylyVsetky as $s): ?><option <?= $s === $styl ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?></select>
  <button class="btn">Hľadať</button>
</form>
<?php if (!$filtrovane) echo nj_mapa_blok($pocty); ?>
<?php endif; ?>
<?php if (!$zoznam): ?><div class="karta prazdne"><p><?= $view === 'uzemie' ? 'Zatiaľ tu nemáme žiadnu jogovňu. Poznáš nejakú alebo ju vedieš? <a href="/jogovne/pridat">Prihlás ju</a>, je to zadarmo.' : (nj_partneri() ? 'V tomto okruhu sme nenašli žiadnu jogovňu. Skús väčší okruh alebo iné mesto.' : 'Prvé jogovne práve pridávame. Máš jogovňu? <a href="/jogovne/pridat">Prihlás ju</a> — je to zadarmo.') ?></p></div><?php endif; ?>
<p class="drobne" id="poloha-stav" role="status" hidden></p>
<div class="zoznam">
<?php foreach ($zoznam as $p): ?>
<a class="jog <?= nj_partner_aktivny($p) ? 'partner' : '' ?>" data-por="<?= nj_partner_poradie($p) ?>"<?= $p['lat'] ? ' data-lat="' . (float)$p['lat'] . '" data-lng="' . (float)$p['lng'] . '"' : '' ?> href="/jogovne/<?= h($p['slug']) ?>">
  <div class="foto"><?php if ($p['fotky']): ?><img src="/obrazky/jogovne/<?= h($p['fotky'][0]) ?>" alt="" loading="lazy"><?php else: ?><svg viewBox="0 0 112 112"><path d="M56 6c-24 0-40 17-40 39 0 28 40 60 40 60s40-32 40-60c0-22-16-39-40-39z" fill="#dfe8e2"/></svg><?php endif; ?></div>
  <div class="info"><h3><?= h($p['nazov']) ?><?= nj_partner_aktivny($p) ? ' <span class="odznak">partner</span>' : '' ?><?= $p['stav'] === 'nevlastnena' ? ' <span class="odznak neovereny" title="Profil sme pripravili z verejných zdrojov, jogovňa ho zatiaľ nespravuje">neoverený profil</span>' : '' ?></h3>
  <p class="meta"><?= h($p['mesto']) ?><span class="km"></span></p>
  <p class="styly"><?= h(implode(' · ', array_slice($p['styly'], 0, 4))) ?></p>
  <?php if ($ak = nj_akcie_platne($p)): ?><p class="akcia">🎁 <?= h($ak[0]['nazov']) ?></p><?php endif; ?></div>
</a>
<?php endforeach; ?>
</div>
<?php if ($mesta): ?><section class="mesta"><h2>Joga podľa mesta</h2><p><?= implode(' · ', array_map(fn($m, $x) => '<a href="/joga/' . h($m) . '">Joga ' . h($x['nazov']) . '</a> <span class="tlm">(' . $x['pocet'] . ')</span>', array_keys($mesta), $mesta)) ?></p></section><?php endif; ?>
<p class="drobne">Partneri sú zvýraznení. <a href="/jogovne/pridat">Chýba tu tvoja jogovňa?</a></p>

<?php elseif ($view === 'profil'): $akcie = nj_akcie_platne($partner); $cl = array_filter(nj_clanky($partner['id']), fn($c) => $c['stav'] === 'publikovany'); ?>
<p><a href="/jogovne/">‹ Jogovne</a><?php if ($partner['mesto'] && isset($mesta[nj_mesto_slug($partner)])): ?> · <a href="/joga/<?= h(nj_mesto_slug($partner)) ?>">Joga <?= h($partner['mesto']) ?></a><?php endif; ?></p>
<article class="profil" data-p="<?= h($partner['id']) ?>">
<header><h1><?= h($partner['nazov']) ?><?= nj_partner_aktivny($partner) ? ' <span class="odznak">partner najdijogu</span>' : '' ?></h1>
<p class="meta"><?= h($partner['adresa'] ?: $partner['mesto']) ?></p>
<p class="styly"><?= h(implode(' · ', $partner['styly'])) ?></p></header>
<?php if ($partner['stav'] === 'nevlastnena'): ?><div class="karta prevziat-pas"><p><b>Neoverený profil.</b> Pripravili sme ho z verejných zdrojov (najmä z webu jogovne). Údaje si overte priamo v jogovni.</p><p><a class="btn primar" href="/jogovne/<?= h($partner['slug']) ?>/prevziat">Toto je moja jogovňa — prevziať profil zadarmo</a> <a class="btn" href="/jogovne/<?= h($partner['slug']) ?>/nahlasit">Nahlásiť chybu alebo odstrániť</a></p><p class="drobne"><a href="/pre-jogovne">Čo vám prevzatie profilu prinesie</a></p></div><?php endif; ?>
<?php if ($partner['fotky']): ?><div class="galeria"><?php foreach ($partner['fotky'] as $f): ?><img src="/obrazky/jogovne/<?= h($f) ?>" alt="<?= h($partner['nazov']) ?>" loading="lazy"><?php endforeach; ?></div><?php endif; ?>
<div class="dvojstlpec">
<div>
<?php if ($partner['popis']): ?><section><h2>O jogovni</h2><?= nl2br(h($partner['popis'])) ?></section><?php endif; ?>
<?php if ($akcie): ?><section><h2>Akcie</h2><?php foreach ($akcie as $a): ?><div class="akcia-box"><b><?= h($a['nazov']) ?></b><?= $a['od'] || $a['do'] ? ' <span class="tlm">' . ($a['od'] ? nj_datum($a['od']) : '') . ($a['do'] ? ' – ' . nj_datum($a['do']) : '') . '</span>' : '' ?><?= $a['popis'] ? '<br>' . h($a['popis']) : '' ?></div><?php endforeach; ?></section><?php endif; ?>
<?php if ($partner['sluzby']): ?><section><h2>Služby a ceny</h2><table class="cennik"><?php foreach ($partner['sluzby'] as $s): ?><tr><td><b><?= h($s['nazov']) ?></b><?= $s['popis'] ? '<br><span class="tlm">' . h($s['popis']) . '</span>' : '' ?></td><td><?= h($s['dlzka']) ?></td><td class="cena"><?= h($s['cena']) ?></td></tr><?php endforeach; ?></table></section><?php endif; ?>
<?php if ($cl): ?><section><h2>Články z jogovne</h2><ul class="clanky-zoznam"><?php foreach ($cl as $c): ?><li><a href="/jogovne/<?= h($partner['slug']) ?>/clanky/<?= h($c['slug']) ?>"><?= h($c['nadpis']) ?></a> <span class="tlm"><?= nj_datum($c['publikovane']) ?></span><br><span class="tlm"><?= h($c['perex']) ?></span></li><?php endforeach; ?></ul></section><?php endif; ?>
</div>
<aside class="kontakt karta">
<?php if ($partner['rezervacie_url']): ?><a class="btn primar" href="<?= h($partner['rezervacie_url']) ?>" target="_blank" rel="noopener" data-u="klik_rezervacia">Rezervovať lekciu ↗</a><?php endif; ?>
<?php if ($partner['telefon']): ?><a class="btn" href="tel:<?= h(preg_replace('/\s+/', '', $partner['telefon'])) ?>" data-u="klik_telefon">📞 <?= h($partner['telefon']) ?></a><?php endif; ?>
<?php if ($partner['web']): ?><a class="btn" href="<?= h($partner['web']) ?>" target="_blank" rel="noopener" data-u="klik_web">🌐 web jogovne ↗</a><?php endif; ?>
<?php if ($partner['adresa']): ?><a class="btn" href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($partner['adresa'] . ', ' . $partner['mesto']) ?>" target="_blank" rel="noopener" data-u="klik_mapa">🗺 mapa ↗</a><?php endif; ?>
<?php if ($gu = nj_google_url($partner)): ?><a class="btn" href="<?= h($gu) ?>" target="_blank" rel="noopener" data-u="klik_mapa">Recenzie v Google Mapách ↗</a><?php endif; ?>
<?php if ($partner['hodiny']): ?><p><b>Hodiny</b><br><?= h($partner['hodiny']) ?></p><?php endif; ?>
<?php if (!empty($partner['instagram']) || !empty($partner['facebook'])): ?><p><?= !empty($partner['instagram']) ? '<a href="' . h($partner['instagram']) . '" target="_blank" rel="noopener">Instagram</a> ' : '' ?><?= !empty($partner['facebook']) ? '<a href="' . h($partner['facebook']) . '" target="_blank" rel="noopener">Facebook</a>' : '' ?></p><?php endif; ?>
<p class="drobne">Začni doma s <a href="/#dych">dychovým tréningom</a> a pozdravmi slnku — a potom príď sem.</p>
</aside>
</div>
</article>

<?php elseif ($view === 'clanok'): ?>
<p><a href="/jogovne/<?= h($partner['slug']) ?>">‹ <?= h($partner['nazov']) ?></a></p>
<article class="clanok" data-p="<?= h($partner['id']) ?>" data-c="<?= h($clanok['id']) ?>">
<h1><?= h($clanok['nadpis']) ?></h1><p class="meta"><?= nj_datum($clanok['publikovane']) ?> · <a href="/jogovne/<?= h($partner['slug']) ?>" data-u="clanok_klik_jogovna"><?= h($partner['nazov']) ?></a>, <?= h($partner['mesto']) ?></p>
<p class="perex"><?= h($clanok['perex']) ?></p>
<div class="telo"><?= $clanok['html'] ?></div>
<footer class="karta" id="koniec-clanku"><b><?= h($partner['nazov']) ?></b> — <?= h($partner['mesto']) ?><br><a class="btn primar" href="/jogovne/<?= h($partner['slug']) ?>" data-u="clanok_klik_jogovna">Pozrieť jogovňu a rozvrh</a></footer>
</article>

<?php elseif ($view === 'prevziat'): ?>
<p><a href="/jogovne/<?= h($partner['slug']) ?>">‹ <?= h($partner['nazov']) ?></a></p>
<h1>Prevziať profil <?= h($partner['nazov']) ?></h1>
<?php if ($prevzatieOk): ?><div class="karta" data-udalost="jogovna_prevzatie"><h2>Ďakujeme, žiadosť máme</h2><p>Overíme, že jogovňu zastupujete (zvyčajne do 1 pracovného dňa), a pošleme vám e-mailom odkaz na prihlásenie do Studia. Tam si doplníte fotky, rozvrh, ceny a ponuku pre nováčikov.</p></div>
<?php elseif ($partner['stav'] !== 'nevlastnena'): ?><div class="karta"><p>Tento profil už jogovňa spravuje. Ak je to omyl, napíšte nám na <a href="mailto:info@najdijogu.sk">info@najdijogu.sk</a>.</p></div>
<?php else: ?>
<div class="dvojstlpec">
<form method="post" class="formular karta"><?php if ($chyby): ?><div class="sprava chyba"><?= h(implode(' ', $chyby)) ?></div><?php endif; ?>
<div class="dvojica"><label>Vaše meno <input name="meno" required maxlength="80" value="<?= h($_POST['meno'] ?? '') ?>"></label><label>Vzťah k jogovni <select name="rola"><option>majiteľ/ka</option><option>lektor/ka</option><option>recepcia alebo marketing</option></select></label></div>
<div class="dvojica"><label>E-mail (bude vaše prihlásenie) <input name="email" type="email" required maxlength="120" value="<?= h($_POST['email'] ?? '') ?>"></label><label>Telefón (na overenie) <input name="telefon" maxlength="40" value="<?= h($_POST['telefon'] ?? '') ?>"></label></div>
<label>Poznámka (nepovinné) <textarea name="sprava" rows="3" maxlength="600"><?= h($_POST['sprava'] ?? '') ?></textarea></label>
<input name="web2" style="display:none" tabindex="-1" autocomplete="off">
<label class="prepinac"><input type="checkbox" name="suhlas" value="1" required> <span>Potvrdzujem, že jogovňu zastupujem, a súhlasím s <a href="/pravne/podmienky.html" target="_blank">podmienkami</a> a <a href="/pravne/ochrana-udajov.html" target="_blank">spracovaním údajov</a> na overenie.</span></label>
<button class="btn primar">Poslať žiadosť (zadarmo)</button>
<p class="drobne">Najrýchlejšie overíme e-mail z domény vášho webu<?= $partner['web'] ? ' (' . h(preg_replace('/^www\./', '', (string)parse_url($partner['web'], PHP_URL_HOST))) . ')' : '' ?>. Inak vám zavoláme.</p>
</form>
<aside class="karta"><h2>Po prevzatí zadarmo</h2><ul><li>Odznak overenej jogovne a opravy údajov kedykoľvek.</li><li>Fotky, popis, štýly, rozvrh, služby a ceny.</li><li>Ponuka pre nováčikov (napr. prvá lekcia zadarmo) priamo v zozname.</li><li>Štatistiky: koľko ľudí vás videlo a kliklo na web, telefón či rezerváciu.</li></ul><p class="drobne">Profil je zadarmo natrvalo. Platené balíky so zvýraznením si môžete zapnúť neskôr, ak budete chcieť.</p></aside>
</div>
<?php endif; ?>

<?php elseif ($view === 'nahlasit'): ?>
<p><a href="/jogovne/<?= h($partner['slug']) ?>">‹ <?= h($partner['nazov']) ?></a></p>
<h1>Nahlásiť chybu alebo odstrániť profil</h1>
<?php if ($nahlasenieOk): ?><div class="karta"><p>Ďakujeme. Nahlásenie vybavíme najneskôr do 30 dní, zvyčajne oveľa skôr.</p></div>
<?php else: ?>
<form method="post" class="formular karta"><?php if ($chyby): ?><div class="sprava chyba"><?= h(implode(' ', $chyby)) ?></div><?php endif; ?>
<fieldset><legend>Čo sa deje</legend>
<label class="prepinac"><input type="radio" name="typ" value="chyba" checked> Údaje sú nesprávne</label>
<label class="prepinac"><input type="radio" name="typ" value="zatvorene"> Jogovňa už nefunguje</label>
<label class="prepinac"><input type="radio" name="typ" value="odstranit"> Som zástupca jogovne a chcem profil odstrániť</label></fieldset>
<label>Popis <textarea name="sprava" rows="4" maxlength="1000"><?= h($_POST['sprava'] ?? '') ?></textarea></label>
<label>E-mail na odpoveď (nepovinné) <input name="email" type="email" maxlength="120" value="<?= h($_POST['email'] ?? '') ?>"></label>
<input name="web2" style="display:none" tabindex="-1" autocomplete="off">
<button class="btn primar">Odoslať</button>
<p class="drobne">Ako s údajmi narábame: <a href="/pravne/ochrana-udajov.html#nevlastnene">ochrana údajov</a>.</p>
</form>
<?php endif; ?>

<?php elseif ($view === 'pre'): ?>
<div class="pj">
<div class="pj-uvod"><div>
<p class="nadpis-mini">Pre majiteľov jogovní a jogových štúdií</p>
<h1>Ľudia, čo cvičia doma, raz chcú prísť na lekciu. Ukážte im, kde ste.</h1>
<p class="perex">Na najdijogu.sk sa cvičí zadarmo s hlasom a postavou. Komu doma niečo chýba, toho posielame do adresára jogovní v okolí. S vlastným profilom rozhodujete vy, čo tam o vás nájde.</p>
<form class="pj-hladaj" method="get" action="/jogovne/"><input name="mesto" required maxlength="60" placeholder="Mesto vašej jogovne" aria-label="Mesto vašej jogovne"><button class="btn primar">Nájsť môj profil</button></form>
<p class="drobne">Nenašli ste sa? <a href="/jogovne/pridat">Pridajte jogovňu zadarmo</a>, trvá to pár minút.</p>
</div>
<div class="karta pj-ukazka" aria-label="Ukážka profilu"><span class="stitok">ukážka</span>
<p><b>Vaša jogovňa</b><br><span class="tlm">Vinyasa · Yin · Meditácia</span></p>
<p><span class="akcia-box" style="display:block"><b>Prvá lekcia zadarmo</b><br>pre nových cvičiacich</span></p>
<p>Ranná vinyasa, 60 min <b style="float:right">12 €</b></p>
<p><span class="btn primar">Rezervovať lekciu ↗</span></p></div></div>

<h2>Prečo si profil prevziať</h2>
<div class="pj-karty">
<div class="karta"><h3>Správne údaje</h3><p>Rozvrh, ceny aj telefón upravíte kedykoľvek sami. Nikto nepríde na lekciu, ktorá už nie je.</p></div>
<div class="karta"><h3>Ponuka pre nováčikov</h3><p>Akciu, napríklad prvú lekciu zadarmo, vidí človek priamo pri vašej jogovni. Keď jej dáte dátum konca, po ňom sama zmizne.</p></div>
<div class="karta"><h3>Rezervácie ostávajú vaše</h3><p>Tlačidlo vedie do vášho rezervačného systému. Províziu z lekcií neberieme.</p></div>
<div class="karta"><h3>Vidíte, čo to prináša</h3><p>V štatistikách uvidíte počet zobrazení a klikov na web, telefón a rezerváciu.</p></div>
</div>

<h2>Ako na to</h2>
<ol class="pj-kroky"><li><b>Nájdite svoju jogovňu</b> v adresári, alebo ju <a href="/jogovne/pridat">pridajte</a>.</li><li><b>Pošlite žiadosť.</b> Overíme, že jogovňu zastupujete, zvyčajne do 1 pracovného dňa.</li><li><b>Doplňte fotky, rozvrh a ceny.</b> Prihlásite sa odkazom z e-mailu, heslo netreba.</li></ol>

<h2>Koľko to stojí</h2>
<div class="pj-karty">
<div class="karta"><h3>Profil</h3><p class="cena-v">0 €</p><ul><li>fotky, popis, štýly, rozvrh a hodiny</li><li>služby, ceny a akcie</li><li>odkaz na web, telefón a rezerváciu</li><li>štatistiky zobrazení a klikov</li></ul></div>
<div class="karta"><h3>Partner</h3><p class="cena-v"><?= NJ_BALIKY['partner12']['mesacne'] ?> € <span class="tlm">/ mesiac</span></p><p class="tlm">alebo <?= NJ_BALIKY['partner12']['cena'] ?> € na rok</p><ul><li>všetko z bezplatného profilu</li><li>zvýraznenie a prednostné poradie v zozname</li><li>4 AI články mesačne pod vašou hlavičkou</li></ul></div>
<div class="karta"><h3>Partner Pro</h3><p class="cena-v"><?= NJ_BALIKY['pro']['mesacne'] ?> € <span class="tlm">/ mesiac</span></p><p class="tlm">alebo <?= NJ_BALIKY['pro']['cena'] ?> € na rok</p><ul><li>všetko z balíka Partner</li><li>top pozícia v meste</li><li>8 AI článkov mesačne</li><li>prednostná podpora</li></ul></div>
</div>
<p class="drobne">Ceny bez DPH. Platený balík si zapnete až v Studiu, ak ho budete chcieť. Adresár práve plníme, preto začnite pokojne bezplatným profilom a balík zvážte podľa vlastných štatistík.</p>

<h2>Časté otázky</h2>
<div class="faq"><?php foreach ($otazky as [$o, $od]): ?><details><summary><?= h($o) ?></summary><p><?= h($od) ?></p></details><?php endforeach; ?></div>
<p class="akcie" style="margin-top:24px"><a class="btn primar" href="/jogovne/">Nájsť môj profil</a> <a class="btn" href="/jogovne/pridat">Pridať jogovňu</a></p>
<p class="drobne">Otázky: <a href="mailto:info@najdijogu.sk">info@najdijogu.sk</a></p>
</div>

<?php elseif ($view === 'pridat'): ?>
<h1>Prihláste svoju jogovňu</h1>
<?php if ($odoslane): ?><div class="karta" data-udalost="jogovna_registracia"><h2>Hotovo — pozrite si e-mail</h2><p>Poslali sme vám odkaz na dokončenie registrácie. Kliknutím naň sa rovno prihlásite do Studia, kde si doplníte fotky, služby a ceny. Profil zverejníme po krátkej kontrole.</p></div>
<?php else: ?>
<div class="dvojstlpec">
<form method="post" class="formular karta"><?php if ($chyby): ?><div class="sprava chyba"><?= h(implode(' ', $chyby)) ?></div><?php endif; ?>
<label>Názov jogovne <input name="nazov" required maxlength="80" value="<?= h($_POST['nazov'] ?? '') ?>"></label>
<div class="dvojica"><label>Mesto <input name="mesto" required maxlength="60" value="<?= h($_POST['mesto'] ?? '') ?>"></label><label>Adresa <input name="adresa" maxlength="160" value="<?= h($_POST['adresa'] ?? '') ?>"></label></div>
<div class="dvojica"><label>E-mail (bude vaše prihlásenie) <input name="email" type="email" required maxlength="120" value="<?= h($_POST['email'] ?? '') ?>"></label><label>Telefón <input name="telefon" maxlength="40" value="<?= h($_POST['telefon'] ?? '') ?>"></label></div>
<label>Web <input name="web" maxlength="200" placeholder="https://" value="<?= h($_POST['web'] ?? '') ?>"></label>
<input name="web2" style="display:none" tabindex="-1" autocomplete="off">
<fieldset><legend>Štýly jogy</legend><div class="chipy"><?php foreach (NJ_STYLY as $s): ?><label class="chip"><input type="checkbox" name="styly[]" value="<?= h($s) ?>" <?= in_array($s, (array)($_POST['styly'] ?? []), true) ? 'checked' : '' ?>> <?= h($s) ?></label><?php endforeach; ?></div>
<label class="styl-iny" style="margin:10px 0 2px">Iný štýl (nie je v zozname? napíšte ho, viac oddeľte čiarkou) <input name="styl_iny" maxlength="100" placeholder="napr. Jin-jang joga, Aerial joga" value="<?= h($_POST['styl_iny'] ?? '') ?>"></label></fieldset>
<label>Pár viet o jogovni <textarea name="popis" rows="4" maxlength="1500"><?= h($_POST['popis'] ?? '') ?></textarea></label>
<label class="prepinac"><input type="checkbox" name="suhlas" value="1" required> <span>Súhlasím so zverejnením profilu jogovne na najdijogu.sk, so spracovaním kontaktných údajov na účely registrácie (<a href="/pravne/ochrana-udajov.html" target="_blank">ochrana údajov</a>) a s <a href="/pravne/podmienky.html" target="_blank">podmienkami používania</a>.</span></label>
<button class="btn primar">Prihlásiť jogovňu (zadarmo)</button>
</form>
<aside class="karta"><h2>Čo získate</h2><ul><li><b>Zadarmo:</b> profil jogovne v zozname podľa okolia, fotky, rozvrh, služby a ceny, akcie, odkaz na web, rezervácie a recenzie v Google Mapách, štatistiky zobrazení a klikov.</li><li><b>Partner (19 €/mes. alebo 190 €/rok):</b> zvýraznenie a prednostné poradie v zozname, 4 AI články mesačne pod vašou hlavičkou (zadáte, upravíte a zverejníte sami).</li><li><b>Partner Pro (39 €/mes. alebo 390 €/rok):</b> + top pozícia v meste, 8 AI článkov mesačne, prednostná podpora.</li></ul><p class="drobne">Bez viazanosti — po skončení obdobia profil ostáva ako bezplatný listing. Ceny bez DPH.</p></aside>
</div>
<?php endif; ?>

<?php else: ?><h1>Nenašli sme</h1><p>Táto jogovňa alebo článok tu nie je. <a href="/jogovne/">Zoznam jogovní</a></p><?php endif; ?>
</main>
<footer class="pata">© <?= date('Y') ?> najdijogu.sk · Slovensko · Česko · <a href="/pre-jogovne">Pre jogovne</a> · <a href="/pravne/ochrana-udajov.html">Ochrana údajov</a> · <a href="/pravne/podmienky.html">Podmienky</a> · <a href="mailto:info@najdijogu.sk">info@najdijogu.sk</a></footer>
<script src="/jogovne/jogovne.js?v=5"></script>
<script src="https://kollego.sk/ekosystem/ekosystem.js" defer></script>
<script src="https://kollego.sk/ekosystem/pripomienky.php?w=najdijogu.sk" defer></script>
</body></html>
