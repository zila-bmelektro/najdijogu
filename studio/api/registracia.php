<?php /* odkaz z registračného e-mailu: klik = overený e-mail → rovno prihlási do Studia (bez nutnosti Google účtu).
   Google účet si jogovňa môže pripojiť neskôr (prihlásenie cez Google s rovnakým e-mailom funguje hneď, iný Google e-mail priradí admin). */
require __DIR__ . '/../lib/jadro.php'; nj_session();
$t = preg_replace('/[^a-f0-9]/', '', $_GET['t'] ?? ''); $tok = nj_citaj('reg_tokeny', []);
if (!$t || empty($tok[$t]) || $tok[$t]['do'] < time()) { http_response_code(410); exit('Odkaz je neplatný alebo vypršal. Prihláste sa na ' . NJ_STUDIO . ' (odkazom na e-mail alebo cez Google), prípadne nám napíšte na info@najdijogu.sk.'); }
$p = nj_partner($tok[$t]['partner']);
nj_uprav('reg_tokeny', function ($x) use ($t) { unset($x[$t]); return $x; });
if (!$p) { http_response_code(410); exit('Jogovňa sa nenašla. Napíšte nám na info@najdijogu.sk.'); }
if ($p['stav'] === 'nova') { $p['stav'] = 'registrovana'; $p['email_overeny'] = date('c'); $p = nj_partner_uloz($p); }
nj_prihlas($p['email']);
nj_audit('registracia_dokoncena', ['partner' => $p['id'], 'detail' => 'odkaz z e-mailu']);
$_SESSION['sprava'] = ['t' => $p['stav'] === 'schvalena' ? 'Profil je váš a je verejný. Doplňte popis, fotky a rozvrh, zmeny sa zobrazia hneď po uložení.' : 'Registrácia je dokončená. Doplňte adresu, popis a fotky. Profil zverejníme po krátkej kontrole.', 'typ' => 'ok'];
header('Location: ' . NJ_STUDIO . '/?p=profil'); exit;
