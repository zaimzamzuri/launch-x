<?php ob_start(); ?>

<style>
    @media (max-width: 768px) {
        .notification-grid {
            grid-template-columns: 1fr !important;
        }
        
        .notification-grid > div {
            grid-column: span 1 !important;
        }
        
        .page-header {
            margin-bottom: 20px !important;
        }

        .hide-mobile {
            display: none;
        }
    }
</style>

<div class="page">
    <div class="page-header" style="margin-bottom: 32px;">
        <div>
            <h1 class="page-title">Broadcast</h1>
            <div class="page-desc">Send a message to your users and see what was sent before.</div>
        </div>
    </div>

    <?php if (setting('fcm_enabled', '0') !== '1'): ?>
        <div class="alert alert-error" style="margin-bottom: 24px; display: flex; align-items: center; gap: 12px; border-left-width: 4px;">
            <i class="fa-solid fa-triangle-exclamation" style="font-size: 18px;" aria-hidden="true"></i>
            <div>
                <strong style="display: block; margin-bottom: 2px;">Push notifications are off</strong>
                Messages still appear on each user's notifications page, but nothing is sent to their devices. You can turn push notifications on in <a href="<?= url('admin/settings?section=fcm') ?>" style="color: inherit; font-weight: 700; text-decoration: underline;">Settings</a>.
            </div>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success" style="margin-bottom: 24px;">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-error" style="margin-bottom: 24px;">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <div class="grid grid-3 notification-grid" style="align-items: flex-start; gap: 24px;">
        <!-- Send Notification Form -->
        <div class="card" style="grid-column: span 1;">
            <div class="card-header">
                <div>
                    <h2 class="card-title" style="margin: 0;">Send a message</h2>
                    <div class="card-sub" style="margin-top: 4px;">It appears on every user's notifications page.</div>
                </div>
            </div>
            <div class="card-body">
                <form action="<?= url('admin/notifications/send') ?>" method="POST">
                    <?php csrf_field(); ?>
                    <div class="form-group">
                        <label class="form-label" for="bc_target">Send to</label>
                        <select name="target_group" id="bc_target" class="form-input" aria-describedby="bc_target_hint">
                            <option value="all">Everyone</option>
                            <option value="free">Free users only</option>
                            <option value="pro">Paying users only</option>
                        </select>
                        <div id="bc_target_hint" style="font-size: 12px; color: var(--text-2); margin-top: 4px;">Only these people see it: on their notifications page, and as a push notification if they turned those on. People who sign up later don't see it.</div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="bc_title">Title</label>
                        <input type="text" name="title" id="bc_title" class="form-input" placeholder="e.g. New feature: team accounts" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="bc_message">Message</label>
                        <textarea name="message" id="bc_message" class="form-input" style="min-height: 100px;" placeholder="Links in the message can be clicked." required></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="bc_link">Link (optional)</label>
                        <input type="text" name="link" id="bc_link" class="form-input" value="<?= url('subscription') ?>" placeholder="<?= url('subscription') ?>" aria-describedby="bc_link_hint">
                        <div id="bc_link_hint" style="font-size: 12px; color: var(--text-2); margin-top: 4px;">The message gets a Go button that opens this address.</div>
                    </div>
                    <button type="submit" class="btn btn-primary w-full" style="margin-top: 12px;">
                        <i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Send message
                    </button>
                </form>
            </div>
        </div>

        <!-- Notification History -->
        <div class="card" style="grid-column: span 2;">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h2 class="card-title" style="margin: 0;">Sent messages</h2>
                    <div class="card-sub" style="margin-top: 4px;">Newest first.</div>
                </div>
                <?php if (!empty($notifications)): ?>
                    <a href="<?= url('admin/notifications?delete_all=1') ?>" 
                       class="btn btn-ghost" 
                       style="color: var(--error); border-color: color-mix(in srgb, var(--error) 35%, var(--border)); font-size: 12px; padding: 6px 12px; white-space: nowrap;"
                       onclick="return confirm('Delete every sent message? This can\'t be undone.')">
                        <i class="fa-solid fa-trash-can" aria-hidden="true"></i> Delete all
                    </a>
                <?php endif; ?>
            </div>
            <div class="card-body" style="padding: 0;">
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                                <th style="padding: 12px 20px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">Sent</th>
                                <th style="padding: 12px 20px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">Content</th>
                                <th class="hide-mobile" style="padding: 12px 20px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">Target</th>
                                <th class="hide-mobile" style="padding: 12px 20px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">URL</th>
                                <th style="padding: 12px 20px; text-align: right; font-size: 11px; color: var(--text-3); text-transform: uppercase;"><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($notifications)): ?>
                                <tr>
                                    <td colspan="5" style="padding: 40px; text-align: center; color: var(--text-2);">No messages sent yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($notifications as $n): ?>
                                    <tr style="border-bottom: 1px solid var(--border);">
                                        <td style="padding: 16px 20px; font-size: 12px; color: var(--text-2); white-space: nowrap;">
                                            <?= local_date($n['created_at'], 'M j, Y') ?><br>
                                            <small style="color: var(--text-2);"><?= local_date($n['created_at'], 'g:i A') ?></small>
                                        </td>
                                        <td style="padding: 16px 20px;">
                                            <div style="font-weight: 600; font-size: 14px;"><?= htmlspecialchars($n['title']) ?></div>
                                            <div style="font-size: 13px; color: var(--text-2); margin-top: 2px; line-height: 1.4;">
                                                <?= htmlspecialchars($n['body'] ?? '') ?>
                                            </div>
                                        </td>
                                        <td class="hide-mobile" style="padding: 16px 20px;">
                                            <?php if (($n['target_type'] ?? 'all') === 'pro'): ?>
                                                <span class="badge badge-green">Paying</span>
                                            <?php elseif (($n['target_type'] ?? 'all') === 'free'): ?>
                                                <span class="badge badge-accent">Free</span>
                                            <?php else: ?>
                                                <span class="badge badge-gray">Everyone</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="hide-mobile" style="padding: 16px 20px;">
                                            <?php if (!empty($n['url'])): ?>
                                                <a href="<?= htmlspecialchars($n['url']) ?>" target="_blank" rel="noopener" style="font-size: 12px; color: var(--accent-ink); text-decoration: none; display: inline-flex; align-items: center; gap: 4px; min-height: 24px;">
                                                    <i class="fa-solid fa-link" aria-hidden="true"></i> Open link
                                                </a>
                                            <?php else: ?>
                                                <span style="color: var(--text-2); font-size: 12px;">None</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="padding: 16px 20px; text-align: right;">
                                            <form method="POST" action="<?= url('admin/notifications/delete/' . (int) $n['id']) ?>" style="display: inline;" onsubmit="return confirm('Delete this message?')">
                                                <?= csrf_field() ?>
                                                <button type="submit" class="btn btn-ghost" style="width: 32px; height: 32px; padding: 0; color: var(--error); border-color: color-mix(in srgb, var(--error) 35%, var(--border));"
                                                   aria-label="Delete the message <?= htmlspecialchars($n['title']) ?>">
                                                    <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($totalPages > 1): ?>
                    <div style="padding: 16px 20px; border-top: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; background: var(--surface-2);">
                        <div style="font-size: 13px; color: var(--text-2);">
                            Showing page <strong><?= $page ?></strong> of <strong><?= $totalPages ?></strong> (<?= $total ?> total)
                        </div>
                        <div style="display: flex; gap: 8px;">
                            <?php if ($page > 1): ?>
                                <a href="<?= url('admin/notifications?page=' . ($page - 1)) ?>" class="btn btn-ghost" style="padding: 6px 12px; font-size: 12px;">
                                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Previous
                                </a>
                            <?php endif; ?>
                            
                            <?php if ($page < $totalPages): ?>
                                <a href="<?= url('admin/notifications?page=' . ($page + 1)) ?>" class="btn btn-ghost" style="padding: 6px 12px; font-size: 12px;">
                                    Next <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
