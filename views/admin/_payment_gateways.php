<?php
// Settings > Payment Gateways: a card for each gateway in payments/, its settings drawn from its
// fields(), and a note for each file there that couldn't be used. (Inside the gateways form.)
$customGateways = array_filter(payment_gateways(), fn($g) => !$g['builtin']);
$gatewayProblems = payment_gateway_problems();
?>
<?php foreach ($gatewayProblems as $problem): ?>
    <div style="margin-top: 24px; padding: 14px 16px; border-radius: 8px; background: var(--error-soft); color: var(--error); font-size: 13px; font-weight: 600;">
        <i class="fas fa-triangle-exclamation" style="margin-right: 6px;"></i><?= htmlspecialchars($problem) ?>
    </div>
<?php endforeach; ?>

<?php foreach ($customGateways as $gid => $gw):
    $fields = [];
    try {
        $fields = $gw['gateway']->fields();
    } catch (Throwable $e) {
        logSystemError('error', $gw['name'] . ': fields() failed: ' . $e->getMessage());
    }
    $returnUrl = url("pay/$gid/return");
    $notifyUrl = url("pay/$gid/notify");
    ?>
    <div class="card" style="margin-top: 24px; border: 1px solid var(--border);">
        <div class="card-header" data-acc
            style="background: var(--surface-2);">
            <div>
                <div style="font-weight:700; font-size:15px; color:var(--text); display: flex; align-items: center; gap: 8px;">
                    <i class="<?= htmlspecialchars($gw['icon']) ?>" style="color: var(--accent-ink); font-size: 18px;"></i>
                    <?= htmlspecialchars($gw['name']) ?>
                </div>
                <div style="font-size:11px; color:var(--text-3); margin-top:2px;">
                    <?= htmlspecialchars($gw['description'] !== '' ? $gw['description'] . ' · ' : '') ?><?= $gw['currencies'] ? htmlspecialchars(implode(', ', $gw['currencies'])) . ' only' : 'Any currency' ?>
                    · <?= htmlspecialchars($gw['file']) ?>
                </div>
            </div>
            <div class="acc-tools">
                <label class="switch" style="flex-shrink: 0;" onclick="event.stopPropagation()" aria-label="Turn <?= htmlspecialchars($gw['name']) ?> on or off">
                    <input type="hidden" name="gateway_<?= htmlspecialchars($gid) ?>_enabled" value="0">
                    <input type="checkbox" name="gateway_<?= htmlspecialchars($gid) ?>_enabled" value="1" <?= payment_gateway_enabled($gid) ? 'checked' : '' ?>>
                    <span class="slider"></span>
                </label>
                <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
            </div>
        </div>
        <div class="card-body" style="padding: 20px; background: var(--surface);">
            <?php foreach ([['Notification address (webhook)', $notifyUrl, 'Add it in ' . $gw['name'] . "'s dashboard if it asks for one. Payments are confirmed here."],
                            ['Return address', $returnUrl, 'Sent with each payment; only some services also ask for it in their dashboard.']] as [$label, $address, $hint]): ?>
                <div class="form-group">
                    <div class="form-label"><?= htmlspecialchars($label) ?></div>
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <code style="background: var(--surface-2); border: 1px solid var(--border); padding: 4px 8px; border-radius: 4px; user-select: all; font-weight: 600; font-size: 12px;"><?= htmlspecialchars($address) ?></code>
                        <button type="button" class="btn btn-ghost" style="padding: 4px 8px; font-size: 11px; height: auto;"
                            onclick="navigator.clipboard.writeText(<?= js($address) ?>); this.textContent = 'Copied';">
                            <i class="fas fa-copy"></i> Copy
                        </button>
                    </div>
                    <div style="font-size:11px; color:var(--text-3); margin-top:4px;"><?= htmlspecialchars($hint) ?></div>
                </div>
            <?php endforeach; ?>

            <?php foreach ($fields as $f):
                $key = (string) ($f['key'] ?? '');
                if (!preg_match('/^[a-z][a-z0-9_]{0,40}$/', $key)) {
                    continue;
                }
                $name = 'pay_' . $gid . '_' . $key;
                $type = in_array($f['type'] ?? 'text', ['text', 'secret', 'textarea', 'toggle', 'select'], true) ? ($f['type'] ?? 'text') : 'text';
                $value = (string) setting($name, (string) ($f['default'] ?? ''));
                $fieldId = 'pg_' . $gid . '_' . $key;
                ?>
                <div class="form-group">
                    <?php if ($type === 'toggle'): ?>
                        <label style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                            <span class="form-label" style="margin: 0;"><?= htmlspecialchars((string) ($f['label'] ?? $key)) ?></span>
                            <span class="switch" style="flex-shrink: 0;">
                                <input type="hidden" name="<?= $name ?>" value="0">
                                <input type="checkbox" name="<?= $name ?>" value="1" <?= $value === '1' ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </span>
                        </label>
                    <?php else: ?>
                        <label class="form-label" for="<?= $fieldId ?>"><?= htmlspecialchars((string) ($f['label'] ?? $key)) ?></label>
                        <?php if ($type === 'textarea'): ?>
                            <textarea id="<?= $fieldId ?>" name="<?= $name ?>" class="form-input" rows="4" placeholder="<?= htmlspecialchars((string) ($f['placeholder'] ?? '')) ?>"><?= htmlspecialchars($value) ?></textarea>
                        <?php elseif ($type === 'select'): ?>
                            <select id="<?= $fieldId ?>" name="<?= $name ?>" class="form-input">
                                <?php foreach ((array) ($f['options'] ?? []) as $ov => $ol): ?>
                                    <option value="<?= htmlspecialchars((string) $ov) ?>" <?= (string) $ov === $value ? 'selected' : '' ?>><?= htmlspecialchars((string) $ol) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input id="<?= $fieldId ?>" type="<?= $type === 'secret' ? 'password' : 'text' ?>" name="<?= $name ?>" class="form-input"
                                value="<?= htmlspecialchars($value) ?>" placeholder="<?= htmlspecialchars((string) ($f['placeholder'] ?? '')) ?>"
                                autocomplete="<?= $type === 'secret' ? 'new-password' : 'off' ?>" spellcheck="false">
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if (!empty($f['help'])): ?>
                        <div style="font-size:11px; color:var(--text-3); margin-top:4px;"><?= htmlspecialchars((string) $f['help']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endforeach; ?>

<div style="margin-top: 24px; padding: 16px 20px; border-radius: 8px; border: 1px dashed var(--border); display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
    <div>
        <div style="font-weight: 700; font-size: 14px; color: var(--text);"><i class="fas fa-plus" style="color: var(--accent-ink); margin-right: 6px;"></i>Add another payment method</div>
        <div style="font-size: 12px; color: var(--text-3); margin-top: 4px;">Any payment service with an API. Get the blueprint, give it to an AI assistant, upload the file it writes.</div>
    </div>
    <button type="button" class="btn btn-ghost" onclick="openPaymentModal(this)"><i class="fas fa-wand-magic-sparkles" style="margin-right: 6px;" aria-hidden="true"></i>Add a payment method</button>
</div>
