<?php
/* HTML článku od partnera: ostanú len povolené značky a žiadne atribúty okrem href (http/https) pri odkazoch.
   Partner s aktívnym balíkom publikuje bez kontroly admina, preto sa sem nesmie dostať onclick, style ani javascript:. */
function nj_cisty_html(string $html): string {
    $znacky = 'p|h2|h3|ul|ol|li|strong|em|br|blockquote|a';
    $html = strip_tags($html, explode('|', $znacky));
    $casti = preg_split('~(</?(?:' . $znacky . ')(?=[\s/>])[^>]*>)~i', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    $out = '';
    foreach ($casti as $i => $cast) {
        if ($i % 2 === 0) { $out .= strtr($cast, ['<' => '&lt;', '>' => '&gt;']); continue; }
        preg_match('~^<(/?)([a-z0-9]+)~i', $cast, $m);
        $znacka = strtolower($m[2]);
        if ($znacka === 'a' && !$m[1] && preg_match('~\shref\s*=\s*(["\'])(https?://[^"\'\s<>]+)\1~i', $cast, $o)) {
            $out .= '<a href="' . htmlspecialchars(html_entity_decode($o[2], ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8') . '" rel="nofollow">';
        } else $out .= '<' . $m[1] . $znacka . '>';
    }
    return $out;
}
