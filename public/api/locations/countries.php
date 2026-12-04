<?php
require_once __DIR__ . '/../../../app/bootstrap.php';

$countries = [];
foreach (location_countries() as $country) {
    $countries[] = [
        'code'          => $country['iso2'],
        'name'          => $country['name'],
        'has_postal'    => location_country_uses_postal($country),
        'postal_format' => $country['postal_code_format'],
        'postal_regex'  => $country['postal_code_regex'],
    ];
}

json_cached_response([
    'ok'        => true,
    'countries' => $countries,
]);
