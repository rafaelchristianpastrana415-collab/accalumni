<?php
require_once __DIR__ . '/../../../app/bootstrap.php';

$countryCode = strtoupper(query('country'));
$country = location_country($countryCode);

if ($country === null) {
    json_response(['ok' => false, 'message' => 'Please choose a valid country.'], 422);
}

$states = location_states($country['iso2']);

json_cached_response([
    'ok'         => true,
    'country'    => [
        'code'       => $country['iso2'],
        'name'       => $country['name'],
        'has_postal' => location_country_uses_postal($country),
        'postal_format' => $country['postal_code_format'],
        'postal_regex'  => $country['postal_code_regex'],
    ],
    'states'     => $states,
    'has_states' => $states !== [],
]);
