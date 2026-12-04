<?php
/**
 * Reusable mobile number field with a flag + calling-code prefix.
 *
 * Expected variables before including this file:
 *   $phoneData   - submitted/current record data (array with contact_number / contact_country)
 *   $phoneErrors - validation errors keyed by field (array)
 *   $phoneFull   - optional, render the wrapping field at full grid width (bool)
 *
 * Saved numbers are stored as "+{dial} {digits}". When editing a record that
 * already holds a full international number, the code is split back out for
 * display so the alumni/admin only sees and edits the local part.
 */
$phoneData = $phoneData ?? [];
$phoneErrors = $phoneErrors ?? [];
$phoneFull = $phoneFull ?? false;

$phoneCountry = strtoupper(trim((string) ($phoneData['contact_country'] ?? '')));
$phoneNumber = trim((string) ($phoneData['contact_number'] ?? ''));

if (strpos($phoneNumber, '+') === 0) {
    $dialOptions = dial_code_options();
    usort($dialOptions, function (array $a, array $b): int {
        return strlen($b['dial']) <=> strlen($a['dial']);
    });
    foreach ($dialOptions as $dialOption) {
        if (preg_match('/^\+' . preg_quote($dialOption['dial'], '/') . '[\s\-]?(.*)$/', $phoneNumber, $phoneMatch)) {
            $phoneCountry = $dialOption['iso2'];
            $phoneNumber = trim($phoneMatch[1]);
            break;
        }
    }
}

$phoneSelected = ($phoneCountry !== '' ? dial_code_country($phoneCountry) : null);
$phoneIso = $phoneSelected !== null ? strtoupper($phoneCountry) : 'PH';
$phoneDial = $phoneSelected !== null ? $phoneSelected['phone_code'] : '63';
$phoneFlagPath = 'assets/img/flags/' . strtolower($phoneIso) . '.png';
$phoneHasFlagImg = is_file(BASE_PATH . '/public/' . $phoneFlagPath);
$phoneHasError = isset($phoneErrors['contact_country']) || isset($phoneErrors['contact_number']);
?>
<div class="field<?= $phoneFull ? ' full' : '' ?>">
    <label for="contact_number">Your Mobile Number <span class="req">(*)</span></label>
    <div class="phone-field<?= $phoneHasError ? ' has-error' : '' ?>" data-phone-picker>
        <button type="button" class="phone-prefix" data-phone-toggle aria-haspopup="listbox" aria-expanded="false" aria-label="Country calling code">
            <span class="phone-flag" data-phone-flag>
                <?php if ($phoneHasFlagImg): ?>
                    <img class="phone-flag-img" src="<?= e(asset_url($phoneFlagPath)) ?>" width="20" height="15" alt="">
                <?php else: ?>
                    <?= e(flag_emoji($phoneIso)) ?>
                <?php endif; ?>
            </span>
            <span class="phone-dial" data-phone-dial>+<?= e($phoneDial) ?></span>
            <span class="phone-caret" aria-hidden="true"></span>
        </button>
        <input type="hidden" name="contact_country" data-phone-country value="<?= e($phoneIso) ?>">
        <input class="phone-number" type="tel" id="contact_number" name="contact_number" value="<?= e($phoneNumber) ?>" placeholder="917 123 4567" required autocomplete="tel-national" inputmode="tel" maxlength="15">
        <div class="phone-menu" data-phone-menu hidden>
            <input class="phone-search" type="text" placeholder="Search country or code" aria-label="Search country or code" data-phone-search autocomplete="off">
            <ul class="phone-menu-list" role="listbox" aria-label="Country calling codes" data-phone-list>
                <?php foreach (dial_code_options() as $dialOption): ?>
                    <?php
                    $optionFlagPath = 'assets/img/flags/' . strtolower($dialOption['iso2']) . '.png';
                    $optionHasFlagImg = is_file(BASE_PATH . '/public/' . $optionFlagPath);
                    ?>
                    <li class="phone-option" role="option" aria-selected="<?= $dialOption['iso2'] === $phoneIso ? 'true' : 'false' ?>">
                        <button type="button"
                                data-iso="<?= e($dialOption['iso2']) ?>"
                                data-dial="<?= e($dialOption['dial']) ?>"
                                data-flag-emoji="<?= e(flag_emoji($dialOption['iso2'])) ?>"
                                <?= $optionHasFlagImg ? 'data-flag-img="' . e(asset_url($optionFlagPath)) . '"' : '' ?>>
                            <span class="phone-option-flag">
                                <?php if ($optionHasFlagImg): ?>
                                    <img class="phone-flag-img" src="<?= e(asset_url($optionFlagPath)) ?>" width="20" height="15" alt="" loading="lazy">
                                <?php else: ?>
                                    <?= e(flag_emoji($dialOption['iso2'])) ?>
                                <?php endif; ?>
                            </span>
                            <span class="phone-option-name"><?= e($dialOption['name']) ?></span>
                            <span class="phone-option-dial">+<?= e($dialOption['dial']) ?></span>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <span class="hint">Your number is saved together with the calling code on the left. Pick the code of the line you actually use &mdash; including a foreign number if you now live abroad.</span>
    <?php if (isset($phoneErrors['contact_country'])): ?><span class="error"><?= e($phoneErrors['contact_country']) ?></span><?php endif; ?>
    <?php if (isset($phoneErrors['contact_number'])): ?><span class="error"><?= e($phoneErrors['contact_number']) ?></span><?php endif; ?>
</div>
