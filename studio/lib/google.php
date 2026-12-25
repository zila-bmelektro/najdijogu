<?php
/* M-GOOGLE: Places API (New). Kľúč data/google_places_key.txt.
   Z Google ukladáme LEN place_id (ten smie zostať natrvalo). Hodnotenia, recenzie, adresy ani telefóny neukladáme a neukazujeme:
   podmienky Places nedovoľujú ich kopírovať a v EHP ich nedovoľujú použiť v zozname firiem s mapou. Na recenzie vedie odkaz do Google Máp. */
require_once __DIR__ . '/jadro.php';

function nj_places_hladaj(string $text): array {
    $key = nj_tajomstvo('google_places_key'); if (!$key) return [];
    $ch = curl_init('https://places.googleapis.com/v1/places:searchText');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: places.id,places.displayName,places.formattedAddress,places.location'],
        CURLOPT_POSTFIELDS => json_encode(['textQuery' => $text, 'languageCode' => 'sk', 'regionCode' => 'SK', 'maxResultCount' => 5])]);
    $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
    return array_map(fn($p) => ['id' => $p['id'], 'nazov' => $p['displayName']['text'] ?? '', 'adresa' => $p['formattedAddress'] ?? '', 'lat' => $p['location']['latitude'] ?? null, 'lng' => $p['location']['longitude'] ?? null], $r['places'] ?? []);
}
/* Odkaz do Google Máp podľa place_id (dokumentované Maps URLs, bez kľúča a bez poplatku). */
function nj_google_url(array $p): string {
    return empty($p['google_place_id']) ? '' : 'https://www.google.com/maps/search/?' . http_build_query(['api' => 1, 'query' => trim($p['nazov'] . ' ' . $p['mesto']), 'query_place_id' => $p['google_place_id']]);
}
/* Upratanie starších údajov z Places (hodnotenia v partneri.json, cache detailov a kandidátov). Beží v dennom CRONe, ďalšie behy už nič nenájdu. */
function nj_google_vycisti(): int {
    $n = 0;
    foreach (array_merge(glob(nj_data_dir() . '/cache/place-*.json') ?: [], glob(nj_data_dir() . '/cache/import-kandidati.json') ?: []) as $f) if (@unlink($f)) $n++;
    foreach (nj_partneri() as $p) {
        if (!isset($p['google_rating']) && !isset($p['google_pocet'])) continue;
        nj_uprav('partneri', function ($all) use ($p) { if (isset($all[$p['id']])) { $all[$p['id']]['google_rating'] = null; $all[$p['id']]['google_pocet'] = null; } return $all; }); $n++;
    }
    return $n;
}
/* Import kandidátov na nevlastnené profily (admin → Import). Text Search, až 3 strany po 20.
   Výsledok sa ukáže raz na obrazovke a nikam sa neukladá. Do profilu ide place_id a údaje, ktoré admin prepíše z webu jogovne. */
function nj_places_kandidati(string $dotaz, int $strany = 3): array {
    $key = nj_tajomstvo('google_places_key'); if (!$key) return [];
    $out = []; $tok = null;
    for ($i = 0; $i < $strany; $i++) {
        $telo = ['textQuery' => $dotaz, 'languageCode' => 'sk', 'regionCode' => 'SK', 'pageSize' => 20] + ($tok ? ['pageToken' => $tok] : []);
        $ch = curl_init('https://places.googleapis.com/v1/places:searchText');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: places.id,places.displayName,places.formattedAddress,places.websiteUri,places.nationalPhoneNumber,places.businessStatus,places.types,nextPageToken'],
            CURLOPT_POSTFIELDS => json_encode($telo)]);
        $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
        foreach ($r['places'] ?? [] as $p) {
            if (($p['businessStatus'] ?? 'OPERATIONAL') !== 'OPERATIONAL') continue;
            $out[$p['id']] = ['id' => $p['id'], 'nazov' => $p['displayName']['text'] ?? '', 'adresa' => $p['formattedAddress'] ?? '', 'web' => $p['websiteUri'] ?? '', 'telefon' => $p['nationalPhoneNumber'] ?? '', 'typy' => $p['types'] ?? []];
        }
        $tok = $r['nextPageToken'] ?? null; if (!$tok) break;
        sleep(2); // token je platný až po chvíli
    }
    return $out;
}
/* „Ulica 5, 974 01 Banská Bystrica, Slovensko“ → [ulica, mesto] */
function nj_rozloz_adresu(string $a): array {
    $c = array_map('trim', explode(',', $a));
    if (count($c) > 1 && preg_match('/^(Slovensko|Slovakia|Česko|Czechia)$/iu', end($c))) array_pop($c);
    $posledna = array_pop($c) ?? '';
    $mesto = trim(preg_replace('/^\d{3}\s?\d{2}\s+/u', '', $posledna));
    $mesto = trim(preg_replace('/\s+\d+$/u', '', $mesto)); // „Bratislava 1“ → „Bratislava“
    return [implode(', ', $c), $mesto];
}
/* Geokódovanie adresy cez OpenStreetMap Nominatim (max 1 dotaz/s; súradnice z Places nesmieme držať dlhšie ako 30 dní). */
function nj_geokod(string $adresa): ?array {
    static $posledny = 0.0;
    $cakaj = 1.1 - (microtime(true) - $posledny); if ($cakaj > 0) usleep((int)($cakaj * 1e6));
    $ch = curl_init('https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=sk,cz&q=' . rawurlencode($adresa));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['User-Agent: najdijogu.sk-import/1.0', 'Accept-Language: sk']]);
    $r = json_decode((string)curl_exec($ch), true); curl_close($ch); $posledny = microtime(true);
    return !empty($r[0]['lat']) ? ['lat' => (float)$r[0]['lat'], 'lng' => (float)$r[0]['lon']] : null;
}
