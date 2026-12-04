<?php
declare(strict_types=1);

/**
 * Global location directory helpers. Data is imported from GeoNames by
 * database/import-locations.php.
 */

function location_countries(): array
{
    static $countries = null;
    if ($countries === null) {
        $countries = [];
        foreach (db_all('SELECT id, iso2, iso3, name, phone_code, postal_code_format, postal_code_regex FROM countries ORDER BY name ASC') as $row) {
            $row['iso2'] = strtoupper($row['iso2']);
            $countries[$row['iso2']] = $row;
        }
    }
    return $countries;
}

function location_country(string $code): ?array
{
    $code = strtoupper(trim($code));
    return location_countries()[$code] ?? null;
}

/** Finds a country by its official name (case-insensitive). */
function location_country_by_name(string $name): ?array
{
    $name = mb_strtolower(trim($name));
    if ($name === '') {
        return null;
    }
    foreach (location_countries() as $country) {
        if (mb_strtolower($country['name']) === $name) {
            return $country;
        }
    }
    return null;
}

/** Returns the state/province names for a country, sorted alphabetically. */
function location_states(string $countryCode): array
{
    static $cache = [];
    $countryCode = strtoupper(trim($countryCode));
    if (!array_key_exists($countryCode, $cache)) {
        $country = location_country($countryCode);
        $cache[$countryCode] = $country === null ? [] : array_column(
            db_all('SELECT name FROM states WHERE country_id = ? ORDER BY name ASC', [$country['id']]),
            'name'
        );
    }
    return $cache[$countryCode];
}

/** Returns the canonical state name, or null when it is not in the directory. */
function location_canonical_state(string $countryCode, string $stateName): ?string
{
    $stateName = trim($stateName);
    if ($stateName === '') {
        return null;
    }
    return location_match_name(location_states($countryCode), $stateName);
}

/** Returns the city/municipality names for a country + state. */
function location_cities(string $countryCode, string $stateName): array
{
    static $cache = [];
    $countryCode = strtoupper(trim($countryCode));
    $stateName = trim($stateName);
    $key = $countryCode . '|' . mb_strtolower($stateName);
    if (!array_key_exists($key, $cache)) {
        $country = location_country($countryCode);
        if ($countryCode === 'PH' && mb_strtolower($stateName) === 'aklan') {
            // GeoNames includes extra localities; Aklan's form list is limited to its 17 municipalities.
            $cache[$key] = [
                'Altavas',
                'Balete',
                'Banga',
                'Batan',
                'Buruanga',
                'Ibajay',
                'Kalibo',
                'Lezo',
                'Libacao',
                'Madalag',
                'Makato',
                'Malay',
                'Malinao',
                'Nabas',
                'New Washington',
                'Numancia',
                'Tangalan',
            ];
        } elseif ($country === null || $stateName === '') {
            $cache[$key] = [];
        } else {
            $cache[$key] = array_column(
                db_all(
                    'SELECT ci.name
                     FROM cities ci
                     INNER JOIN states s ON s.id = ci.state_id
                     WHERE s.country_id = ? AND s.name = ?
                     ORDER BY ci.name ASC',
                    [$country['id'], $stateName]
                ),
                'name'
            );
        }
    }
    return $cache[$key];
}

/** Returns the canonical city name, or null when it is not in the directory. */
function location_canonical_city(string $countryCode, string $stateName, string $cityName): ?string
{
    $cityName = trim($cityName);
    if ($cityName === '') {
        return null;
    }
    return location_match_name(location_cities($countryCode, $stateName), $cityName);
}

/** Case-insensitive lookup that keeps the directory's official spelling. */
function location_match_name(array $names, string $needle): ?string
{
    $needle = mb_strtolower(trim($needle));
    foreach ($names as $name) {
        if (mb_strtolower($name) === $needle) {
            return $name;
        }
    }
    return null;
}

function location_country_uses_postal(array $country): bool
{
    return trim((string) ($country['postal_code_format'] ?? '')) !== ''
        || trim((string) ($country['postal_code_regex'] ?? '')) !== '';
}

/** Validates a postal code against the country's GeoNames format / regex. */
function location_zip_is_valid(array $country, string $zipCode): bool
{
    $zipCode = trim($zipCode);
    if ($zipCode === '' || !location_country_uses_postal($country)) {
        return true;
    }
    if (mb_strlen($zipCode) > 20) {
        return false;
    }

    // Some GeoNames rows expose a human format that disagrees with the regex
    // (for example AE shows "##### #####" but its regex expects a hyphen).
    // Accept either interpretation so the hint shown to the user is usable.
    $format = trim((string) ($country['postal_code_format'] ?? ''));
    if (strpbrk($format, '#@') !== false) {
        $pattern = '';
        foreach (mb_str_split($format) as $character) {
            $pattern .= match ($character) {
                '#' => '\d',
                '@' => '[A-Za-z]',
                default => preg_quote($character, '~'),
            };
        }
        if (@preg_match('~^' . $pattern . '$~u', $zipCode) === 1) {
            return true;
        }
    }

    $regex = trim((string) ($country['postal_code_regex'] ?? ''));
    if ($regex !== '') {
        $result = @preg_match('~' . str_replace('~', '\~', $regex) . '~u', $zipCode);
        if ($result !== false) {
            return $result === 1;
        }
    }

    $expected = substr_count($format, '#') + substr_count($format, '@');
    if ($expected > 0) {
        return mb_strlen($zipCode) === $expected;
    }

    return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-]{0,19}$/', $zipCode);
}

/** Returns the country row's postal-code hint for the form. */
function location_zip_hint(array $country): string
{
    if (!location_country_uses_postal($country)) {
        return 'This country does not use postal codes.';
    }
    $format = trim((string) ($country['postal_code_format'] ?? ''));
    return $format !== '' ? 'Format: ' . $format : 'Optional.';
}

/** Canonicalizes a submitted structured address. */
function normalize_location(array $data): array
{
    $country = location_country((string) ($data['country_code'] ?? ''));
    $data['country_code'] = $country['iso2'] ?? '';
    $data['country_name'] = $country['name'] ?? '';
    $data['state_name'] = trim((string) ($data['state_name'] ?? ''));
    $data['city_name'] = trim((string) ($data['city_name'] ?? ''));
    $data['zip_code'] = trim((string) ($data['zip_code'] ?? ''));
    $data['street_address'] = trim((string) preg_replace('/\s+/u', ' ', (string) ($data['street_address'] ?? '')));

    if ($country === null) {
        $data['state_name'] = '';
        $data['city_name'] = '';
        $data['zip_code'] = '';
        return $data;
    }

    $state = location_canonical_state($country['iso2'], $data['state_name']);
    if ($state !== null) {
        $data['state_name'] = $state;
        $city = location_canonical_city($country['iso2'], $state, $data['city_name']);
        if ($city !== null) {
            $data['city_name'] = $city;
        }
    }

    if (!location_country_uses_postal($country)) {
        $data['zip_code'] = '';
    }

    return $data;
}

/** Validates country/state/city hierarchy and postal code format. */
function validate_location(array $data): array
{
    $errors = [];
    $country = location_country((string) ($data['country_code'] ?? ''));
    $stateName = trim((string) ($data['state_name'] ?? ''));
    $cityName = trim((string) ($data['city_name'] ?? ''));
    $zipCode = trim((string) ($data['zip_code'] ?? ''));
    $street = trim((string) ($data['street_address'] ?? ''));

    if ($country === null) {
        $errors['country_code'] = 'Please select a country.';
    }

    if (mb_strlen($street) > 255) {
        $errors['street_address'] = 'Street address / barangay is too long.';
    }
    if (mb_strlen($zipCode) > 20) {
        $errors['zip_code'] = 'Postal code is too long.';
    }

    if ($country === null) {
        return $errors;
    }

    $states = location_states($country['iso2']);
    $state = null;

    if ($states !== []) {
        if ($stateName === '') {
            $errors['state_name'] = 'State / province / region is required.';
        } else {
            $state = location_canonical_state($country['iso2'], $stateName);
            if ($state === null) {
                $errors['state_name'] = 'Please select a state, province or region from the list.';
            }
        }
    } elseif (mb_strlen($stateName) > 150) {
        $errors['state_name'] = 'State / province / region is too long.';
    }

    if ($state !== null) {
        $cities = location_cities($country['iso2'], $state);
        if ($cities !== []) {
            if ($cityName === '') {
                $errors['city_name'] = 'City / municipality is required.';
            } elseif (location_canonical_city($country['iso2'], $state, $cityName) === null) {
                $errors['city_name'] = 'Please select a city or municipality from the list.';
            }
        } elseif (mb_strlen($cityName) > 150) {
            $errors['city_name'] = 'City / municipality is too long.';
        }
    } elseif ($states === [] && mb_strlen($cityName) > 150) {
        $errors['city_name'] = 'City / municipality is too long.';
    }

    if (location_country_uses_postal($country)) {
        if ($zipCode !== '' && !location_zip_is_valid($country, $zipCode)) {
            $errors['zip_code'] = 'Please enter a valid postal code for ' . $country['name'] . '.';
        }
    }

    return $errors;
}

/** Builds a single readable address line from the structured fields. */
function format_address(array $row): string
{
    $parts = [];
    $street = trim((string) ($row['street_address'] ?? ''));
    $city = trim((string) ($row['city_name'] ?? ''));
    $state = trim((string) ($row['state_name'] ?? ''));
    $zip = trim((string) ($row['zip_code'] ?? ''));
    $country = trim((string) ($row['country_name'] ?? ''));

    if ($street !== '') {
        $parts[] = $street;
    }
    if ($city !== '') {
        $parts[] = $city;
    }
    $region = trim($state . ($zip !== '' ? ' ' . $zip : ''));
    if ($region !== '') {
        $parts[] = $region;
    }
    if ($country !== '') {
        $parts[] = $country;
    }

    return implode(', ', $parts);
}
