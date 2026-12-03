<?php ob_start(); ?>
<style>
    .plans-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 20px;
        margin-bottom: 25px;
    }

    @media (max-width: 768px) {
        .plans-header {
            flex-direction: column;
            align-items: stretch;
        }

        .plans-header div:last-child {
            justify-content: flex-start !important;
        }
        
        .hide-mobile {
            display: none;
        }

        .card-body th, .card-body td {
            padding: 12px 10px !important;
        }

        .card-title {
            font-size: 13px !important;
        }
    }

    .plans-table tbody tr:hover {
        background: var(--surface-2);
    }

    .plan-act {
        padding: 6px 14px;
        font-size: 12px;
        font-weight: 600;
        border-radius: 8px;
        min-height: 32px;
        line-height: 1.2;
        white-space: nowrap;
    }

    .plan-del {
        padding: 6px 10px;
        min-width: 32px;
        color: var(--error);
        border-color: color-mix(in srgb, var(--error) 35%, var(--border));
    }

    .plan-del:hover {
        background: var(--error-soft);
    }
</style>

<div class="page">
    <div class="plans-header">
        <div>
            <h1 class="page-title">Subscription plans</h1>
            <div class="page-desc">The fixed plans users can subscribe to.</div>
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">
            <a href="<?= url('admin/limits') ?>" class="btn btn-ghost" style="padding: 10px 20px; border-radius: 50px; border: 1px solid var(--input-border);">
                <i class="fas fa-gauge-high" aria-hidden="true"></i> Plan limits
            </a>
            <a href="<?= url('admin/plans/create') ?>" class="btn btn-primary" style="padding: 10px 20px; border-radius: 50px;">
                <i class="fas fa-plus" aria-hidden="true"></i> Create a plan
            </a>
        </div>
    </div>

    <div class="card" style="margin-top: 24px;">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <h2 class="card-title" style="margin: 0;">All plans</h2>
            <div style="font-size: 12px; color: var(--text-2); font-weight: 600;">
                <?= count($plans) ?> <?= count($plans) === 1 ? 'plan' : 'plans' ?>
            </div>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table class="plans-table" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                            <th style="padding: 16px; text-align: left; font-size: 12px; text-transform: uppercase; color: var(--text-3);">Plan</th>
                            <th style="padding: 16px; text-align: left; font-size: 12px; text-transform: uppercase; color: var(--text-3);">Pricing</th>
                            <th style="padding: 16px; text-align: left; font-size: 12px; text-transform: uppercase; color: var(--text-3);">Duration</th>
                            <th style="padding: 16px; text-align: left; font-size: 12px; text-transform: uppercase; color: var(--text-3);">Status</th>
                            <th style="padding: 16px; text-align: right; font-size: 12px; text-transform: uppercase; color: var(--text-3);"><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($plans)): ?>
                            <tr>
                                <td colspan="5" style="padding: 60px; text-align: center; color: var(--text-3);">
                                    <i class="fas fa-box-open" style="font-size: 40px; opacity: 0.35; margin: 0 auto 16px; display: block;" aria-hidden="true"></i>
                                    No plans yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($plans as $plan): ?>
                                <tr style="border-bottom: 1px solid var(--border); transition: background 0.2s;">
                                    <td style="padding: 16px;">
                                        <div style="font-weight: 700; color: var(--text); font-size: 15px;"><?= htmlspecialchars($plan['name']) ?></div>
                                        <div style="font-size: 11px; color: var(--text-2); margin-top: 2px;">ID <?= (int) $plan['id'] ?></div>
                                        <?php if (!empty($plan['payment_link_url'])): ?>
                                            <span style="display:inline-block; margin-top:6px; background: var(--accent-soft); color: var(--accent-ink); padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 700;"><i class="fab fa-stripe" aria-hidden="true"></i> Recurring, Stripe payment link</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 16px;">
                                        <?php
                                            $baseAmount = (float)$plan['amount'];
                                            $finalAmount = $baseAmount;
                                            $slashedAmount = null;

                                            $normalDiscountType = $plan['normal_discount_type'] ?? 'none';
                                            $normalDiscountValue = (float) ($plan['normal_discount_value'] ?? 0);
                                            
                                            if ($normalDiscountType !== 'none' && $normalDiscountValue > 0) {
                                                $slashedAmount = $baseAmount;
                                                if ($normalDiscountType === 'percentage') {
                                                    $finalAmount = $finalAmount * (1 - ($normalDiscountValue / 100));
                                                } elseif ($normalDiscountType === 'amount') {
                                                    $finalAmount = max(0, $finalAmount - $normalDiscountValue);
                                                }
                                            }
                                        ?>
                                        <div style="display: flex; flex-direction: column; gap: 4px;">
                                            <div style="font-weight: 800; color: var(--accent-ink); font-size: 15px;"><?= format_currency($finalAmount) ?></div>
                                            <?php if ($slashedAmount && $slashedAmount > $finalAmount): ?>
                                                <div style="font-size: 11px; color: var(--text-3); text-decoration: line-through;"><?= format_currency($slashedAmount) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td style="padding: 16px;">
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <div style="width: 32px; height: 32px; border-radius: 8px; background: var(--surface-2); display: flex; align-items: center; justify-content: center; color: var(--text-2);">
                                                <i class="far fa-calendar-alt" style="font-size: 14px;" aria-hidden="true"></i>
                                            </div>
                                            <div>
                                                <div style="font-weight: 600; font-size: 13px; white-space: nowrap;"><?= (int) $plan['duration_days'] ?> <?= (int) $plan['duration_days'] === 1 ? 'day' : 'days' ?></div>
                                                <div style="font-size: 11px; color: var(--text-2);"><?= (int) ($plan['trial_days'] ?? 0) > 0 ? (int) $plan['trial_days'] . '-day free trial' : 'Access length' ?></div>
                                                <?php if ((int) ($plan['seats'] ?? 1) > 1): ?><div style="font-size: 11px; color: var(--text-2); white-space: nowrap;"><i class="fas fa-user-group" aria-hidden="true"></i> <?= (int) $plan['seats'] ?> people</div><?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="padding: 16px;">
                                        <?php if ($plan['is_active']): ?>
                                            <span style="background: var(--success-soft); color: var(--success); padding: 4px 10px; border-radius: 50px; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 5px;">
                                                <span style="width: 6px; height: 6px; background: var(--success); border-radius: 50%;"></span> Active
                                            </span>
                                        <?php else: ?>
                                            <span style="background: var(--surface-2); color: var(--text-2); padding: 4px 10px; border-radius: 50px; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 5px;">
                                                <span style="width: 6px; height: 6px; background: var(--text-3); border-radius: 50%;"></span> Inactive
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 16px; text-align: right;">
                                        <div style="display: flex; gap: 8px; justify-content: flex-end;">
                                            <a href="<?= url('admin/plans/edit/' . $plan['id']) ?>" class="btn btn-ghost plan-act" aria-label="Edit <?= htmlspecialchars($plan['name']) ?>">
                                                Edit
                                            </a>
                                            <form action="<?= url('admin/plans/delete/' . $plan['id']) ?>" method="POST" style="display:inline; margin: 0;" onsubmit="return confirm('Delete this plan?');">
                                                <?php csrf_field(); ?>
                                                <button type="submit" class="btn btn-ghost plan-act plan-del" aria-label="Delete <?= htmlspecialchars($plan['name']) ?>">
                                                    <i class="far fa-trash-alt" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>
