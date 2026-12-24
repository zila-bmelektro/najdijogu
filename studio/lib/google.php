<?php
/* M-GOOGLE: Places API (New). Kľúč data/google_places_key.txt. Cache 30 dní (pravidlá Google: place_id natrvalo, ostatné max 30 dní). */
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
/* rating + počet + 5 recenzií; cache 30 dní v data/cache/place-<id>.json */
function nj_places_detail(string $placeId, bool $vynut = false): ?array {
    $f = nj_data_dir() . '/cache/place-' . preg_replace('/[^A-Za-z0-9_-]/', '', $placeId) . '.json';
    if (!$vynut && is_file($f) && filemtime($f) > time() - 30 * 86400) return json_decode((string)file_get_contents($f), true);
    $key = nj_tajomstvo('google_places_key'); if (!$key) return is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    $ch = curl_init('https://places.googleapis.com/v1/places/' . rawurlencode($placeId) . '?languageCode=sk');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['X-Goog-Api-Key: ' . $key, 'X-Goog-FieldMask: id,displayName,rating,userRatingCount,googleMapsUri,reviews,formattedAddress,location,websiteUri,nationalPhoneNumber,currentOpeningHours']]);
    $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
    if (empty($r['id'])) return is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    $d = ['id' => $r['id'], 'nazov' => $r['displayName']['text'] ?? '', 'rating' => $r['rating'] ?? null, 'pocet' => $r['userRatingCount'] ?? null, 'maps' => $r['googleMapsUri'] ?? '', 'adresa' => $r['formattedAddress'] ?? '', 'lat' => $r['location']['latitude'] ?? null, 'lng' => $r['location']['longitude'] ?? null, 'web' => $r['websiteUri'] ?? '', 'telefon' => $r['nationalPhoneNumber'] ?? '', 'hodiny' => $r['currentOpeningHours']['weekdayDescriptions'] ?? [], 'stiahnute' => date('c'),
        'recenzie' => array_map(fn($x) => ['autor' => $x['authorAttribution']['displayName'] ?? '', 'autor_url' => $x['authorAttribution']['uri'] ?? '', 'foto' => $x['authorAttribution']['photoUri'] ?? '', 'hviezdy' => $x['rating'] ?? null, 'text' => $x['text']['text'] ?? '', 'kedy' => $x['relativePublishTimeDescription'] ?? ''], $r['reviews'] ?? [])];
    file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE)); chmod($f, 0600);
    return $d;
}
/* denný refresh ratingov všetkých partnerov s place_id (CRON) — len tie staršie ako 30 dní */
function nj_places_denne(): int {
    $n = 0;
    foreach (nj_partneri() as $p) {
        if (empty($p['google_place_id'])) continue;
        $f = nj_data_dir() . '/cache/place-' . preg_replace('/[^A-Za-z0-9_-]/', '', $p['google_place_id']) . '.json';
        if (is_file($f) && filemtime($f) > time() - 30 * 86400) continue;
        $d = nj_places_detail($p['google_place_id'], true); if (!$d) continue;
        $p['google_rating'] = $d['rating']; $p['google_pocet'] = $d['pocet']; nj_partner_uloz($p); $n++;
    }
    return $n;
}
/* Import kandidátov na nevlastnené profily (admin → Import). Text Search, až 3 strany po 20.
   Obsah z Places neukladáme natrvalo: kandidáti sú dočasne v cache (max 30 dní), do profilu ide place_id
   a údaje overené na webe jogovne (admin ich pred pridaním skontroluje a opraví). */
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
