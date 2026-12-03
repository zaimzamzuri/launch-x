<?php
// The buyer's country (when tax differs by country) and their business details for the invoice, in
// both checkout forms (_checkout.php, _checkout_items.php). Field names: bill[country], bill[company],
// bill[tax_id], bill[address]. $preview disables them on the admin's page preview.
$billUser = auth();
$billAsk = Tax::asksCountry('store');
$billBiz = Invoices::enabled() || (Tax::on('store') && setting('tax_reverse_charge', '0') === '1');
$billGuess = Tax::guessCountry($billUser);
$billOff = !empty($preview) ? 'disabled' : '';
$billPre = [
    'company' => (string) ($billUser['billing_name'] ?? ''),
    'tax_id' => (string) ($billUser['tax_id'] ?? ''),
    'address' => (string) ($billUser['billing_address'] ?? ''),
];
$billOptions = function (string $selected) {
    foreach (countries() as $cc => $c) {
        echo '<option value="' . $cc . '"' . ($cc === $selected ? ' selected' : '') . '>' . htmlspecialchars($c[0]) . '</option>';
    }
};
?>
<?php if ($billAsk): ?>
    <div class="form-group">
        <label for="coCountry" class="form-label"><?= te('Country') ?> <span style="color:var(--error)">*</span></label>
        <select id="coCountry" name="bill[country]" class="form-input" required aria-describedby="coCountryHelp" <?= $billOff ?>><?php $billOptions($billGuess); ?></select>
        <div id="coCountryHelp" style="font-size:12px;color:var(--text-2);margin-top:4px;"><?= te('The tax is the rate for your country.') ?></div>
    </div>
<?php endif; ?>
<?php if ($billBiz): ?>
    <details class="co-biz" style="margin:4px 0 14px;" <?= array_filter($billPre) ? 'open' : '' ?>>
        <summary style="cursor:pointer;font-weight:600;font-size:14px;color:var(--accent-ink);padding:6px 0;"><?= te('Buying for a business? Add its details to the invoice') ?></summary>
        <div style="padding-top:8px;">
            <div class="form-group"><label for="coCompany" class="form-label"><?= te('Company name') ?></label>
                <input id="coCompany" type="text" name="bill[company]" class="form-input" maxlength="190" value="<?= htmlspecialchars($billPre['company']) ?>" autocomplete="organization" <?= $billOff ?>></div>
            <div class="form-group"><label for="coTaxId" class="form-label"><?= htmlspecialchars(Tax::idLabel()) ?></label>
                <input id="coTaxId" type="text" name="bill[tax_id]" class="form-input" maxlength="64" value="<?= htmlspecialchars($billPre['tax_id']) ?>" spellcheck="false" autocapitalize="characters" <?= $billOff ?>></div>
            <div class="form-group"><label for="coAddress" class="form-label"><?= te('Billing address') ?></label>
                <textarea id="coAddress" name="bill[address]" class="form-input" rows="2" maxlength="500" autocomplete="street-address" <?= $billOff ?>><?= htmlspecialchars($billPre['address']) ?></textarea></div>
            <?php if (!$billAsk): ?>
                <div class="form-group"><label for="coCountry" class="form-label"><?= te('Country') ?></label>
                    <select id="coCountry" name="bill[country]" class="form-input" <?= $billOff ?>><option value=""><?= te('Not given') ?></option><?php $billOptions(Tax::country($billUser['billing_country'] ?? '')); ?></select></div>
            <?php endif; ?>
        </div>
    </details>
<?php endif; ?>
