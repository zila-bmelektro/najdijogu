<?php
/* Prihlásenie odkazom z e-mailu (pre jogovne bez Google účtu alebo ako záloha).
   POST email → ak k nemu existuje jogovňa (alebo admin), pošle jednorazový odkaz (30 min). Odpoveď je vždy rovnaká (neprezradí, či e-mail existuje).
   GET t=… → overí token, prihlási a presmeruje. */
require __DIR__ . '/../lib/jadro.php';
nj_session();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    nj_over_csrf();
    nj_rate_limit('odkaz', 5, 900);
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) && (nj_partner_podla_emailu($email) || in_array($email, NJ_ADMINI, true))) {
        $url = nj_login_odkaz($email, '/');
        nj_email($email, 'najdijogu: prihlásenie do Studia', '<p>Prihlásite sa kliknutím na tlačidlo:</p><p><a href="' . h($url) . '" style="display:inline-block;background:#1f6f5a;color:#fff;padding:10px 18px;border-radius:999px;text-decoration:none;font-weight:600">Prihlásiť sa do Studia</a></p><p style="color:#5d6963;font-size:13px">Odkaz platí 30 minút a dá sa použiť raz. Ak ste o prihlásenie nežiadali, e-mail ignorujte.</p>');
        nj_audit('login_odkaz_poslany', ['detail' => $email]);
    }
    $_SESSION['sprava'] = ['t' => 'Ak je e-mail priradený k jogovni, prihlasovací odkaz už je na ceste. Pozrite aj priečinok Spam.', 'typ' => 'ok'];
    header('Location: ' . NJ_STUDIO . '/?p=prihlasenie'); exit;
}
$t = preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? ''));
$h = $t ? hash('sha256', $t) : '';
$zaznam = null;
if ($h) nj_uprav('login_tokeny', function ($x) use ($h, &$zaznam) { $zaznam = $x[$h] ?? null; unset($x[$h]); return $x; });
if (!$zaznam || ($zaznam['do'] ?? 0) < time()) { http_response_code(410); exit('Prihlasovací odkaz je neplatný alebo vypršal. Vyžiadajte si nový na ' . NJ_STUDIO . '/?p=prihlasenie'); }
nj_prihlas($zaznam['email']);
nj_audit('prihlasenie', ['partner' => nj_moj_partner()['id'] ?? '', 'detail' => 'odkaz z e-mailu']);
$spat = (string)($zaznam['spat'] ?? '/');
header('Location: ' . NJ_STUDIO . (str_starts_with($spat, '/') && !str_starts_with($spat, '//') ? $spat : '/')); exit;
