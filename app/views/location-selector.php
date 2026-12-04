<?php
/**
 * Reusable cascading location selector.
 *
 * Expected variables before including this file:
 *   $locationData   - submitted/current record data (array)
 *   $locationErrors - validation errors keyed by field (array)
 */
$locationData = $locationData ?? [];
$locationErrors = $locationErrors ?? [];

$countryCode = strtoupper(trim((string) ($locationData['country_code'] ?? '')));
$country = $countryCode !== '' ? location_country($countryCode) : null;
$states = $country !== null ? location_states($country['iso2']) : [];
$stateName = trim((string) ($locationData['state_name'] ?? ''));
$stateCanonical = ($country !== null && $stateName !== '')
    ? location_canonical_state($country['iso2'], $stateName)
    : null;
$cities = ($country !== null && $stateCanonical !== null)
    ? location_cities($country['iso2'], $stateCanonical)
    : [];
$cityName = trim((string) ($locationData['city_name'] ?? ''));
$cityCanonical = ($country !== null && $stateCanonical !== null && $cityName !== '')
    ? location_canonical_city($country['iso2'], $stateCanonical, $cityName)
    : null;

$hasStates = $states !== [];
$hasCities = $cities !== [];
$stateValue = $stateCanonical ?? $stateName;
$cityValue = $cityCanonical ?? $cityName;

$usesPostal = $country === null || location_country_uses_postal($country);
$zipValue = $usesPostal ? trim((string) ($locationData['zip_code'] ?? '')) : '';
$zipHint = $country !== null ? location_zip_hint($country) : 'Select a country to see the postal code format.';

$stateSelectVisible = $country === null || $hasStates;
$stateSelectEnabled = $country !== null && $hasStates;
$stateTextVisible = $country !== null && !$hasStates;
$citySelectVisible = $country === null || $hasStates;
$cityTextVisible = $country !== null && ($hasStates ? ($stateCanonical !== null && !$hasCities) : true);
$citySelectEnabled = $stateCanonical !== null && $hasCities;
?>
<div class="location-selector field full" data-location-selector data-api-base="<?= e(app_url('api/locations')) ?>">
    <div class="location-grid">
        <div class="field location-field location-street">
            <label for="street_address">Street Address / Barangay</label>
            <input class="input <?= isset($locationErrors['street_address']) ? 'has-error' : '' ?>" type="text" id="street_address" name="street_address" value="<?= e($locationData['street_address'] ?? '') ?>" maxlength="255" autocomplete="address-line1" placeholder="House no., street, barangay">
            <?php if (isset($locationErrors['street_address'])): ?><span class="error"><?= e($locationErrors['street_address']) ?></span><?php endif; ?>
        </div>

        <div class="field location-field">
            <label for="country_code">Country <span class="req">*</span></label>
            <select class="input <?= isset($locationErrors['country_code']) ? 'has-error' : '' ?>" id="country_code" name="country_code" required autocomplete="country" data-location-country data-placeholder="Select country">
                <option value="">Select country</option>
                <?php foreach (location_countries() as $row): ?>
                    <option value="<?= e($row['iso2']) ?>"
                            data-postal="<?= location_country_uses_postal($row) ? '1' : '0' ?>"
                            data-postal-format="<?= e($row['postal_code_format'] ?? '') ?>"
                            <?= selected($row['iso2'], $countryCode) ?>>
                        <?= e($row['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($locationErrors['country_code'])): ?><span class="error"><?= e($locationErrors['country_code']) ?></span><?php endif; ?>
        </div>

        <div class="field location-field">
            <label for="<?= $stateTextVisible ? 'state_name_text' : 'state_name' ?>">State / Province / Region <?= $stateSelectEnabled ? '<span class="req">*</span>' : '' ?></label>
            <select class="input <?= isset($locationErrors['state_name']) ? 'has-error' : '' ?> <?= $stateSelectVisible ? '' : 'hidden' ?>" id="state_name" name="state_name" autocomplete="address-level1" data-location-state data-placeholder="Select state / province / region" <?= $stateSelectEnabled ? '' : 'disabled' ?> <?= $stateSelectEnabled ? 'required' : '' ?>>
                <option value=""><?= $country === null ? 'Select a country first' : 'Select state / province / region' ?></option>
                <?php foreach ($states as $stateOption): ?>
                    <option value="<?= e($stateOption) ?>" <?= selected($stateOption, $stateValue) ?>><?= e($stateOption) ?></option>
                <?php endforeach; ?>
            </select>
            <input class="input <?= isset($locationErrors['state_name']) ? 'has-error' : '' ?> <?= $stateTextVisible ? '' : 'hidden' ?>" type="text" id="state_name_text" name="state_name" value="<?= e($stateTextVisible ? $stateValue : '') ?>" placeholder="Enter state / province / region" autocomplete="address-level1" data-location-state-text <?= $stateTextVisible ? '' : 'disabled' ?>>
            <?php if (isset($locationErrors['state_name'])): ?><span class="error"><?= e($locationErrors['state_name']) ?></span><?php endif; ?>
        </div>

        <div class="field location-field">
            <label for="<?= $cityTextVisible ? 'city_name_text' : 'city_name' ?>">City / Municipality <?= $citySelectEnabled ? '<span class="req">*</span>' : '' ?></label>
            <select class="input <?= isset($locationErrors['city_name']) ? 'has-error' : '' ?> <?= $citySelectVisible ? '' : 'hidden' ?>" id="city_name" name="city_name" autocomplete="address-level2" data-location-city data-placeholder="Select city / municipality" <?= $citySelectEnabled ? '' : 'disabled' ?> <?= $citySelectEnabled ? 'required' : '' ?>>
                <option value=""><?= $country === null ? 'Select a country first' : ($stateCanonical === null ? 'Select a state first' : 'Select city / municipality') ?></option>
                <?php foreach ($cities as $cityOption): ?>
                    <option value="<?= e($cityOption) ?>" <?= selected($cityOption, $cityValue) ?>><?= e($cityOption) ?></option>
                <?php endforeach; ?>
            </select>
            <input class="input <?= isset($locationErrors['city_name']) ? 'has-error' : '' ?> <?= $cityTextVisible ? '' : 'hidden' ?>" type="text" id="city_name_text" name="city_name" value="<?= e($cityTextVisible ? $cityValue : '') ?>" placeholder="Enter city / municipality" autocomplete="address-level2" data-location-city-text <?= $cityTextVisible ? '' : 'disabled' ?>>
            <?php if (isset($locationErrors['city_name'])): ?><span class="error"><?= e($locationErrors['city_name']) ?></span><?php endif; ?>
        </div>

        <div class="field location-field">
            <label for="zip_code">ZIP / Postal Code</label>
            <input class="input <?= isset($locationErrors['zip_code']) ? 'has-error' : '' ?>" type="text" id="zip_code" name="zip_code" value="<?= e($zipValue) ?>" maxlength="20" autocomplete="postal-code" placeholder="<?= $usesPostal ? 'Postal code' : 'Not used in this country' ?>" data-location-zip <?= $usesPostal ? '' : 'disabled' ?>>
            <span class="hint" data-location-zip-hint><?= e($zipHint) ?></span>
            <?php if (isset($locationErrors['zip_code'])): ?><span class="error"><?= e($locationErrors['zip_code']) ?></span><?php endif; ?>
        </div>
    </div>
</div>
