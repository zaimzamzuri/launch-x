<?php ob_start(); ?>
<style>
    .users-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 20px;
        margin-bottom: 25px;
    }

    .search-container {
        flex: 1;
        max-width: 350px;
    }

    @media (max-width: 768px) {
        .users-header {
            flex-direction: column;
            align-items: stretch;
        }

        .users-header div:last-child {
            justify-content: center !important;
        }

        .search-container {
            max-width: 100%;
        }

        .pagination-container {
            flex-direction: column;
            gap: 15px !important;
            align-items: center !important;
        }
        
        .hide-mobile {
            display: none !important;
        }
        
        .show-mobile {
            display: flex !important;
        }

        .card-body th, .card-body td {
            padding: 12px 8px !important;
        }

        .card-title {
            font-size: 14px !important;
            font-weight: 700;
        }
    }

    /* Row actions: fixed slots, so the same button sits in the same place on every row */
    .ua-icons {
        display: grid;
        grid-auto-flow: column;
        grid-auto-columns: 36px;
        gap: 4px;
        justify-content: end;
    }

    .ua-icon {
        width: 36px;
        height: 36px;
        padding: 0;
        font-size: 14px;
    }

    .ua-wide {
        width: 100%;
        min-height: 32px;
        padding: 6px 10px;
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
    }

    .ua-you {
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 32px;
        border-radius: 7px;
        background: var(--surface-2);
        color: var(--text-2);
    }

    .users-modal-close {
        background: none;
        border: none;
        cursor: pointer;
        color: var(--text-2);
        width: 36px;
        height: 36px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        font-size: 16px;
    }

    .users-modal-close:hover {
        background: var(--surface-2);
        color: var(--text);
    }
</style>

<div class="page">
    <div class="users-header">
        <div>
            <h1 class="page-title">Users</h1>
            <div class="page-desc">Everyone with an account, and their subscriptions.</div>
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 10px;">
            <div style="position: relative;" class="dropdown">
                <button type="button" class="btn btn-ghost" style="padding: 10px 20px; border-radius: 50px; font-weight: 700; display: flex; align-items: center; gap: 8px;" aria-expanded="false" aria-controls="exportDropdown" onclick="const o = document.getElementById('exportDropdown').classList.toggle('show'); this.setAttribute('aria-expanded', o ? 'true' : 'false');">
                    <i class="fas fa-file-export" aria-hidden="true"></i> <span>Export</span> <i class="fas fa-chevron-down" style="font-size: 10px;" aria-hidden="true"></i>
                </button>
                <div id="exportDropdown" class="dropdown-content" style="position: absolute; right: 0; top: 110%; background: var(--surface); border: 1px solid var(--border); border-radius: 12px; box-shadow: var(--shadow-lg); z-index: 100; min-width: 180px; display: none;">
                    <a href="<?= url('admin/users/export?type=all') ?>" style="display: block; padding: 12px 16px; font-size: 13px; color: var(--text); text-decoration: none; border-bottom: 1px solid var(--border);">
                        <i class="fas fa-users" style="width: 20px; color: var(--text-2);" aria-hidden="true"></i> All users
                    </a>
                    <a href="<?= url('admin/users/export?type=free') ?>" style="display: block; padding: 12px 16px; font-size: 13px; color: var(--text); text-decoration: none; border-bottom: 1px solid var(--border);">
                        <i class="fas fa-user" style="width: 20px; color: var(--text-2);" aria-hidden="true"></i> Free users
                    </a>
                    <a href="<?= url('admin/users/export?type=paid') ?>" style="display: block; padding: 12px 16px; font-size: 13px; color: var(--text); text-decoration: none;">
                        <i class="fas fa-crown" style="width: 20px; color: var(--warning);" aria-hidden="true"></i> Paying users
                    </a>
                </div>
            </div>
            <a href="<?= url('admin/users/create') ?>" class="btn btn-primary" style="padding: 10px 20px; border-radius: 50px;">
                <i class="fas fa-plus" aria-hidden="true"></i> <span>Create a user</span>
            </a>
        </div>
        <style>
            .dropdown-content.show { display: block !important; }
            .dropdown-content a:hover { background: var(--surface-2); }
        </style>
        <script>
            function closeUserDropdowns() {
                document.querySelectorAll('.dropdown-content.show').forEach(function (d) { d.classList.remove('show'); });
                document.querySelectorAll('.dropdown > button[aria-expanded]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
            }
            document.addEventListener('click', function (event) {
                if (!event.target.closest('.dropdown')) closeUserDropdowns();
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && document.querySelector('.dropdown-content.show')) {
                    closeUserDropdowns();
                    document.querySelector('.dropdown > button').focus();
                }
            });
        </script>
    </div>

    <?php if ($flashOk = flash_take('success')): ?>
        <div class="alert alert-success"><?= htmlspecialchars($flashOk) ?></div>
    <?php endif; ?>
    <?php if ($flashErr = flash_take('error')): ?>
        <div class="alert alert-error"><?= htmlspecialchars($flashErr) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <h2 class="card-title" style="margin: 0 10px 0 0;">All users</h2>
            <div class="search-container">
                <form action="<?= url('admin/users') ?>" method="GET" style="display: flex; gap: 8px; align-items: center;">
                    <div style="position: relative; flex: 1;">
                        <i class="fas fa-search" aria-hidden="true"
                            style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-2); font-size: 13px;"></i>
                        <input type="search" name="q" value="<?= htmlspecialchars($search ?? '') ?>"
                            placeholder="Name or email" class="form-input" aria-label="Search users"
                            style="padding-left: 36px; padding-right: 36px; border-radius: 8px; background: var(--surface-2); font-size: 13px; height: 38px; width: 100%;">
                        <?php if (!empty($search)): ?>
                            <a href="<?= url('admin/users') ?>" aria-label="Clear the search"
                                style="position: absolute; right: 6px; top: 50%; transform: translateY(-50%); color: var(--text-2); width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center; border-radius: 6px;">
                                <i class="fas fa-times-circle" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                    <button type="submit" class="btn btn-primary" aria-label="Search" style="height: 38px; padding: 0 15px; border-radius: 8px; flex-shrink: 0;">
                        <i class="fas fa-search" style="margin-right: 0px; font-size: 13px;" aria-hidden="true"></i> <span class="hide-mobile">Search</span>
                    </button>
                </form>
            </div>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                            <th style="padding: 16px; text-align: left;">User</th>
                            <?php if (setting('billing_enabled', '1') === '1' && setting('affiliate_enabled', '1') === '1'): ?>
                            <th style="padding: 16px; text-align: left;" class="hide-mobile">Commissions</th>
                            <?php endif; ?>
                            <?php if (setting('billing_enabled', '1') === '1'): ?>
                            <th style="padding: 16px; text-align: left;" class="hide-mobile">Plan</th>
                            <?php endif; ?>
                            <th style="padding: 16px; text-align: left;" class="hide-mobile">Activity</th>
                            <th style="padding: 16px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr style="border-bottom: 1px solid var(--border);">
                                <td style="padding: 16px;">
                                    <div style="display: flex; flex-direction: column; gap: 4px;">
                                        <div style="font-weight: 700; color: var(--text); font-size: 15px;">
                                            <?= htmlspecialchars($user['name']) ?>
                                        </div>
                                        <div style="font-size: 12px; color: var(--text-2); margin-bottom: 6px; overflow-wrap: anywhere;">
                                            <?= htmlspecialchars($user['email']) ?>
                                        </div>

                                        <!-- Mobile-only details -->
                                        <div class="show-mobile" style="display: none; flex-direction: column; gap: 10px; margin-top: 8px; padding: 10px; background: var(--surface-2); border-radius: 8px; border: 1px solid var(--border);">
                                            <div style="display: grid; grid-template-columns: <?= (setting('billing_enabled', '1') === '1' && setting('affiliate_enabled', '1') === '1') ? '1fr 1fr' : '1fr' ?>; gap: 10px;">
                                                <?php if (setting('billing_enabled', '1') === '1' && setting('affiliate_enabled', '1') === '1'): ?>
                                                <div>
                                                    <div style="font-size: 11px; color: var(--text-2); font-weight: 700;">Earnings</div>
                                                    <div style="font-size: 12px; font-weight: 600; color: var(--accent-ink);">
                                                        <?= format_amounts_html($user['lifetime_comm'] ?? []) ?>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                                <div>
                                                    <div style="font-size: 11px; color: var(--text-2); font-weight: 700;">Plan</div>
                                                    <div style="font-size: 12px;">
                                                        <?php if ($user['expires_at'] && strtotime($user['expires_at']) > time()): ?>
                                                            <span style="color: var(--success); font-weight: 700;"><?= htmlspecialchars($user['plan_name'] ?? 'Pro') ?></span>
                                                        <?php else: ?>
                                                            <span style="color: var(--text-2);">Free</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-2); border-top: 1px solid var(--border); padding-top: 8px;">
                                                <i class="far fa-clock" style="margin-right: 4px;" aria-hidden="true"></i> Joined <?= local_date($user['created_at'], 'M j, Y') ?>
                                            </div>
                                        </div>

                                        <div style="margin-top: 4px;">
                                            <?php if ($user['inviter_name']): ?>
                                                <div style="font-size: 11px; color: var(--text-2); display: flex; align-items: center; gap: 6px;">
                                                    <i class="fas fa-link" style="font-size: 10px;" aria-hidden="true"></i>
                                                    <div>
                                                        Invited by <span style="color: var(--text); font-weight: 600;"><?= htmlspecialchars($user['inviter_name']) ?></span>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <div style="font-size: 11px; color: var(--text-2);">Signed up directly</div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <?php if (setting('billing_enabled', '1') === '1' && setting('affiliate_enabled', '1') === '1'): ?>
                                <td style="padding: 16px;" class="hide-mobile">
                                    <div style="font-size: 11px; color: var(--text-3); text-transform: uppercase;">Monthly</div>
                                    <div style="font-weight: 700; color: <?= !empty($user['monthly_comm']) ? 'var(--success)' : 'var(--text-3)' ?>; font-size: 13px;">
                                        <?= format_amounts_html($user['monthly_comm'] ?? []) ?>
                                    </div>
                                    <div style="font-size: 11px; color: var(--text-3); text-transform: uppercase; margin-top: 4px;">Lifetime</div>
                                    <div style="font-weight: 700; color: <?= !empty($user['lifetime_comm']) ? 'var(--text)' : 'var(--text-3)' ?>; font-size: 13px;">
                                        <?= format_amounts_html($user['lifetime_comm'] ?? []) ?>
                                    </div>
                                </td>
                                <?php endif; ?>
                                <?php if (setting('billing_enabled', '1') === '1'): ?>
                                <td style="padding: 16px;" class="hide-mobile">
                                    <?php
                                    $isUserPro = $user['expires_at'] && strtotime($user['expires_at']) > time();
                                    if ($isUserPro):
                                        $timeLeft = strtotime($user['expires_at']) - time();
                                        $daysLeft = ceil($timeLeft / 86400);
                                        ?>
                                        <span class="badge badge-green" style="margin-bottom: 4px;">
                                            <?= !empty($user['plan_name']) ? htmlspecialchars($user['plan_name']) : 'Paid' ?>
                                        </span>
                                        <div style="font-size: 11px; color: var(--text-2); font-weight: 600;">
                                            <?= (int) $daysLeft ?> <?= (int) $daysLeft === 1 ? 'day' : 'days' ?> left
                                        </div>
                                        <div style="font-size: 11px; color: var(--text-2);">
                                            Until <?= local_date($user['expires_at'], 'M j, Y') ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge badge-gray">Free</span>
                                    <?php endif; ?>
                                </td>
                                <?php endif; ?>
                                <td style="padding: 16px;" class="hide-mobile">
                                    <div style="font-size: 11px; color: var(--text-3); text-transform: uppercase;">Joined</div>
                                    <div style="font-size: 13px; color: var(--text); font-weight: 500;">
                                        <?= local_date($user['created_at'], 'M j, Y') ?>
                                    </div>
                                    <div style="font-size: 11px; color: var(--text-3); text-transform: uppercase; margin-top: 4px;">Last sign-in</div>
                                    <div style="font-size: 13px; color: var(--text); font-weight: 500;">
                                        <?= $user['last_login_at'] ? local_date($user['last_login_at'], 'M j, Y g:i A') : '<span style="color: var(--text-2);">Never</span>' ?>
                                    </div>
                                </td>
                                <td style="padding: 16px; text-align: right;">
                                    <div style="display: inline-flex; flex-direction: column; align-items: stretch; gap: 6px;">
                                        <div class="ua-icons">
                                            <a href="<?= url('admin/users/edit/' . $user['id']) ?>" class="btn btn-ghost ua-icon" title="Edit user" aria-label="Edit <?= htmlspecialchars($user['name']) ?>">
                                                <i class="fas fa-edit" aria-hidden="true"></i>
                                            </a>
                                            <?php if (setting('billing_enabled', '1') === '1'): ?>
                                            <button
                                                <?php
                                                    $remDays = 0;
                                                    if ($user['expires_at'] && strtotime($user['expires_at']) > time()) {
                                                        $remDays = ceil((strtotime($user['expires_at']) - time()) / 86400);
                                                    }
                                                ?>
                                                onclick="openProModal(<?= (int) $user['id'] ?>, <?= js((string) $user['name']) ?>, <?= js((string) ($user['plan_id'] ?? '')) ?>, <?= (int) $remDays ?>)"
                                                class="btn btn-ghost ua-icon" title="Set plan" aria-label="Set the plan for <?= htmlspecialchars($user['name']) ?>">
                                                <i class="fas fa-crown" aria-hidden="true"></i>
                                            </button>
                                            <?php endif; ?>
                                            <?php if ($user['id'] != auth()['id']): ?>
                                            <form method="POST" action="<?= url('admin/users/delete/' . $user['id']) ?>" style="margin: 0;" onsubmit="return confirm('Delete this user permanently? This also removes all their related data and cannot be undone.')">
                                                <?php csrf_field(); ?>
                                                <button type="submit" class="btn btn-ghost ua-icon" style="color: var(--error);" title="Delete user" aria-label="Delete <?= htmlspecialchars($user['name']) ?>">
                                                    <i class="fas fa-trash" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                            <?php else: ?>
                                            <span aria-hidden="true"></span>
                                            <?php endif; ?>
                                            <?php if (empty($user['email_verified_at'])): ?>
                                            <form method="POST" action="<?= url('admin/users/verify/' . $user['id']) ?>" style="margin: 0;" onsubmit="return confirm('Mark this user as verified?')">
                                                <?php csrf_field(); ?>
                                                <button type="submit" class="btn btn-ghost ua-icon" style="color: var(--success);" title="Mark email as verified" aria-label="Mark the email of <?= htmlspecialchars($user['name']) ?> as verified">
                                                    <i class="fas fa-user-check" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($user['id'] != auth()['id'] && ($user['role'] ?? '') !== 'Admin'): ?>
                                            <form method="POST" action="<?= url('admin/impersonate/' . $user['id']) ?>" style="margin:0; width:100%">
                                                <?php csrf_field(); ?>
                                                <button type="submit" class="btn btn-ghost ua-wide" style="color: var(--accent-ink);" aria-label="Impersonate <?= htmlspecialchars($user['name']) ?>">
                                                    Impersonate
                                                </button>
                                            </form>
                                        <?php elseif ($user['id'] == auth()['id']): ?>
                                            <span class="ua-wide ua-you">You</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php if ($totalPages > 1): ?>
            <div class="card-footer pagination-container"
                style="padding: 16px 24px; border-top: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; background: var(--surface-2);">
                <div style="font-size: 13px; color: var(--text-3);">
                    Showing <span style="font-weight: 600; color: var(--text-2);"><?= count($users) ?></span> of <span
                        style="font-weight: 600; color: var(--text-2);"><?= $totalUsers ?></span> users
                </div>
                <div style="display: flex; gap: 6px;">
                    <?php if ($currentPage > 1): ?>
                        <a href="<?= url('admin/users?p=' . ($currentPage - 1) . '&q=' . urlencode($search ?? '')) ?>"
                            class="btn btn-ghost" style="padding: 6px 12px; font-size: 12px;">« Previous</a>
                    <?php endif; ?>

                    <?php for ($i = max(1, $currentPage - 2); $i <= min($totalPages, $currentPage + 2); $i++): ?>
                        <a href="<?= url('admin/users?p=' . $i . '&q=' . urlencode($search ?? '')) ?>"
                            class="btn <?= $currentPage == $i ? 'btn-primary' : 'btn-ghost' ?>"
                            style="padding: 6px 12px; font-size: 12px; <?= $currentPage != $i ? 'border: 1px solid var(--border);' : '' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($currentPage < $totalPages): ?>
                        <a href="<?= url('admin/users?p=' . ($currentPage + 1) . '&q=' . urlencode($search ?? '')) ?>"
                            class="btn btn-ghost"
                            style="padding: 6px 12px; font-size: 12px; border: 1px solid var(--border);">Next »</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal for adding PRO days -->
<div id="proModal" role="dialog" aria-modal="true" aria-labelledby="proModalTitle"
    style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center; padding:20px;">
    <div class="card" style="max-width:400px; width:100%; max-height: calc(100vh - 40px); overflow-y: auto;">
        <div class="card-header">
            <h2 class="card-title" id="proModalTitle" style="margin: 0;">Set plan</h2>
            <button type="button" class="users-modal-close" onclick="closeProModal()" aria-label="Close"><i class="fas fa-times" aria-hidden="true"></i></button>
        </div>
        <div class="card-body">
            <p style="font-size: 13px; color: var(--text-2); margin-bottom: 16px;" id="proModalUser"></p>
            <form id="proForm" method="POST" action="">
                <?php csrf_field(); ?>
                <div class="form-group" style="margin-bottom: 20px;">
                    <label class="form-label" for="planPicker">Plan</label>
                    <div style="position: relative;">
                        <select class="form-input" name="plan_id" id="planPicker" onchange="
                            const selectedOption = this.options[this.selectedIndex];
                            const days = selectedOption ? selectedOption.getAttribute('data-days') : null;
                            if (days) {
                                document.getElementById('daysInput').value = days;
                                updateExpiryEstimate();
                                document.getElementById('daysInput').focus();
                            }
                        " style="appearance: none; padding-right: 36px; background-color: var(--surface-2);">
                            <option value="">No plan</option>
                            <?php if (!empty($plans)): foreach($plans as $plan): ?>
                                <option value="<?= htmlspecialchars($plan['id']) ?>" data-days="<?= $plan['duration_days'] ?>">
                                    <?= htmlspecialchars($plan['name']) ?> (<?= (int) $plan['duration_days'] ?> <?= (int) $plan['duration_days'] === 1 ? 'day' : 'days' ?>)
                                </option>
                            <?php endforeach; else: ?>
                                <option value="">No plans yet</option>
                            <?php endif; ?>
                        </select>
                        <i class="fas fa-chevron-down" style="position: absolute; right: 14px; top: 12px; color: var(--text-2); pointer-events: none; font-size: 12px;" aria-hidden="true"></i>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="daysInput">Days of access</label>
                    <input type="number" name="days" id="daysInput" class="form-input" placeholder="e.g. 30" required min="1" oninput="updateExpiryEstimate()" aria-describedby="expiryEstimate daysHint">
                    <div id="expiryEstimate" aria-live="polite" style="font-size: 12px; color: var(--accent-ink); font-weight: 700; margin-top: 8px; min-height: 16px;"></div>
                    <small id="daysHint" style="color: var(--text-2); font-size: 12px; margin-top: 4px; display: block;">The subscription ends this many days from today.</small>
                </div>
                <div style="display:flex; justify-content:flex-end; gap:10px; margin-top: 20px;">
                    <button type="button" onclick="closeProModal()" class="btn btn-ghost">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>

            <div style="margin-top: 24px; padding-top: 16px; border-top: 1px dashed var(--border);">
                <p style="font-size: 11px; color: var(--text-2); margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px; font-weight: 700;">Remove access</p>
                <form id="removePlanForm" method="POST" action="" onsubmit="return confirm('Remove this user\'s paid access?')">
                    <?php csrf_field(); ?>
                    <button type="submit" class="btn" style="width: 100%; justify-content: center; background-color: var(--error-soft); color: var(--error); border: 1px solid color-mix(in srgb, var(--error) 35%, var(--border));">Remove paid access</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    let proModalOpener = null;
    function openProModal(id, name, currentPlanId, remainingDays) {
        proModalOpener = document.activeElement;
        const modal = document.getElementById('proModal');
        const form = document.getElementById('proForm');
        const removeForm = document.getElementById('removePlanForm');
        const userText = document.getElementById('proModalUser');
        const planPicker = document.getElementById('planPicker');
        const daysInput = document.getElementById('daysInput');

        form.action = '<?= url('admin/users/add-pro-days') ?>/' + id;
        removeForm.action = '<?= url('admin/users/remove-plan') ?>/' + id;
        // The name is shown as text, never as HTML
        userText.textContent = 'Set how long ';
        const strong = document.createElement('strong');
        strong.textContent = name;
        userText.append(strong, ' has access.');
        
        if (planPicker) {
            // Select current plan or default to first
            if (currentPlanId) {
                planPicker.value = currentPlanId;
            } else if (planPicker.options.length > 1) {
                planPicker.selectedIndex = 1; 
            }
            
            if (remainingDays > 0) {
                // If user is already PRO, set the input to match their remaining time left
                daysInput.value = remainingDays;
            } else {
                // If user is FREE, set the input to match the selected plan's duration
                const selectedOption = planPicker.options[planPicker.selectedIndex >= 0 ? planPicker.selectedIndex : 0];
                const planDays = selectedOption ? selectedOption.getAttribute('data-days') : '';
                daysInput.value = planDays || '';
            }
            updateExpiryEstimate();
        }

        modal.style.display = 'flex';
        (planPicker || daysInput).focus();
    }

    function updateExpiryEstimate() {
        const daysInput = document.getElementById('daysInput');
        const target = document.getElementById('expiryEstimate');
        const days = parseInt(daysInput.value) || 0;
        
        if (days > 0) {
            const d = new Date();
            d.setDate(d.getDate() + days);
            const options = { month: 'short', day: 'numeric', year: 'numeric' };
            target.innerHTML = '<i class="fas fa-calendar-alt" style="margin-right: 6px;" aria-hidden="true"></i> Ends on ' + d.toLocaleDateString('en-US', options);
        } else {
            target.innerHTML = '';
        }
    }

    function closeProModal() {
        document.getElementById('proModal').style.display = 'none';
        if (proModalOpener && proModalOpener.focus) proModalOpener.focus();
        proModalOpener = null;
    }

    document.getElementById('proModal').addEventListener('click', function (event) {
        if (event.target === this) closeProModal();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && document.getElementById('proModal').style.display === 'flex') closeProModal();
    });
</script>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>