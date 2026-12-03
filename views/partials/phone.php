<?php
// A phone number field: the country (for its calling code) and the number. Sends {name}_country and
// {name}; phone_e164() turns them into one international number. Set before including:
//   $phoneName      the field's name                $phoneValue   a saved number (+...), or ''
//   $phoneRequired  whether it must be filled in    $phoneClass   the inputs' CSS class
//   $phoneStyle     extra CSS for the number input (optional)
//   $phoneDisabled  show it turned off, as in a preview (optional)
// The closed country list shows just "US +1", so the number has room on a phone; the list itself
// has every country by name. Without JavaScript the list shows as a plain select.
[$phoneIso, $phoneNational] = phone_split($phoneValue ?? '');
if (!empty($_POST[$phoneName . '_country']) && isset(countries()[strtoupper((string) $_POST[$phoneName . '_country'])])) {
    $phoneIso = strtoupper((string) $_POST[$phoneName . '_country']);
    $phoneNational = (string) ($_POST[$phoneName] ?? '');
}
$phoneDial = countries()[$phoneIso][1] ?? '';
?>
<?php if (empty($GLOBALS['__phone_field_assets'])): $GLOBALS['__phone_field_assets'] = true; ?>
    <style>
        .phone-field { display: flex; gap: 8px; align-items: stretch; }
        .phone-field .phone-cc { position: relative; flex: 0 0 38%; max-width: 210px; min-width: 0; display: flex; }
        .phone-field .phone-cc select { width: 100%; min-width: 0; padding-left: 12px; padding-right: 8px; }
        .phone-field .phone-cc-label { display: none; }
        .phone-field.js .phone-cc { flex: 0 0 auto; max-width: none; }
        .phone-field.js .phone-cc-label { display: flex; align-items: center; gap: 6px; white-space: nowrap; pointer-events: none;
            padding-left: 14px !important; padding-right: 12px !important; }
        .phone-field.js .phone-cc select { position: absolute; inset: 0; height: 100%; opacity: 0; cursor: pointer; }
        .phone-field.js .phone-cc select:disabled { cursor: not-allowed; }
        .phone-field.js .phone-cc:focus-within .phone-cc-label { outline: 2px solid var(--accent-ink); outline-offset: 2px; }
        .phone-field .phone-cc-label .fa-chevron-down { font-size: 10px; color: var(--text-3); position: static; transform: none; }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.phone-field').forEach(function (box) {
                var sel = box.querySelector('select'), code = box.querySelector('.phone-cc-code');
                if (!sel || !code) return;
                var show = function () { code.textContent = sel.selectedOptions[0] ? sel.selectedOptions[0].dataset.short : ''; };
                sel.addEventListener('change', show);
                show();
                box.classList.add('js');
            });
        });
    </script>
<?php endif; ?>
<div class="phone-field">
    <div class="phone-cc">
        <span class="phone-cc-label <?= htmlspecialchars($phoneClass) ?>" aria-hidden="true"><span class="phone-cc-code"><?= $phoneIso ?> +<?= $phoneDial ?></span><i class="fa-solid fa-chevron-down"></i></span>
        <select name="<?= htmlspecialchars($phoneName) ?>_country" class="<?= htmlspecialchars($phoneClass) ?>" aria-label="<?= te('Country calling code') ?>"
            autocomplete="tel-country-code" <?= !empty($phoneDisabled) ? 'disabled' : '' ?>>
            <?php foreach (countries() as $iso => [$cname, $dial]): ?>
                <option value="<?= $iso ?>" data-short="<?= $iso ?> +<?= $dial ?>" <?= $iso === $phoneIso ? 'selected' : '' ?>><?= htmlspecialchars($cname) ?> (+<?= $dial ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
    <input type="tel" name="<?= htmlspecialchars($phoneName) ?>" class="<?= htmlspecialchars($phoneClass) ?>" inputmode="tel" autocomplete="tel-national"
        placeholder="<?= te('Phone number') ?>" aria-label="<?= te('Phone number') ?>" maxlength="40" value="<?= htmlspecialchars($phoneNational) ?>"
        style="flex: 1; min-width: 0; <?= $phoneStyle ?? '' ?>" <?= !empty($phoneRequired) ? 'required' : '' ?> <?= !empty($phoneDisabled) ? 'disabled' : '' ?>>
</div>
