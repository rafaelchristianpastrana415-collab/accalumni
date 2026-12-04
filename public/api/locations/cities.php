<?php
require_once __DIR__ . '/../../../app/bootstrap.php';

$countryCode = strtoupper(query('country'));
$stateName = query('state');
$country = location_country($countryCode);

if ($country === null) {
    json_response(['ok' => false, 'message' => 'Please choose a valid country.'], 422);
}

$states = location_states($country['iso2']);
$canonicalState = null;

if ($stateName !== '') {
    $canonicalState = location_canonical_state($country['iso2'], $stateName);
    if ($states !== [] && $canonicalState === null) {
        json_response(['ok' => false, 'message' => 'Please choose a valid state or province.'], 422);
    }
}

$cities = $canonicalState !== null ? location_cities($country['iso2'], $canonicalState) : [];

json_cached_response([
    'ok'         => true,
    'state'      => $canonicalState ?? $stateName,
    'cities'     => $cities,
    'has_cities' => $cities !== [],
    'postal'     => [
        'has_postal'    => location_country_uses_postal($country),
        'postal_format' => $country['postal_code_format'],
        'postal_regex'  => $country['postal_code_regex'],
    ],
]);
