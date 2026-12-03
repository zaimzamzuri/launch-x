<?php
// The payment method picker on the plan page. $gateways: the methods this buyer can use, each with
// id, name, description and icon (from SubscriptionController::index).
?>
<?php if (count($gateways) > 1): ?>
    <div class="gateway-selector" role="radiogroup" aria-label="<?= te('Payment method') ?>">
        <?php foreach ($gateways as $i => $gw): ?>
            <label class="gateway-option" title="<?= htmlspecialchars($gw['description']) ?>">
                <input type="radio" name="gateway" value="<?= htmlspecialchars($gw['id']) ?>" <?= $i === 0 ? 'checked' : '' ?>>
                <div class="gateway-card">
                    <div class="gateway-check"><i class="fas fa-check"></i></div>
                    <div class="gateway-icon"><i class="<?= htmlspecialchars($gw['icon']) ?>"></i></div>
                    <div class="gateway-name"><?= htmlspecialchars($gw['name']) ?></div>
                </div>
            </label>
        <?php endforeach; ?>
    </div>
<?php elseif (count($gateways) === 1): ?>
    <input type="hidden" name="gateway" value="<?= htmlspecialchars($gateways[0]['id']) ?>">
    <div style="margin-bottom: 12px; font-size: 12px; color: var(--text-3); text-align: center;">
        <i class="<?= htmlspecialchars($gateways[0]['icon']) ?>" style="margin-right: 4px;"></i> <?= te('Pay with {gateway}', ['gateway' => $gateways[0]['name']]) ?>
    </div>
<?php else: ?>
    <div style="margin-bottom: 16px; padding: 12px 14px; border-radius: 10px; background: var(--warning-soft); color: var(--warning); font-size: 13px; font-weight: 600;">
        <i class="fas fa-circle-info" style="margin-right: 6px;"></i> <?= te("Payments aren't set up yet. Please check back soon.") ?>
    </div>
<?php endif; ?>
