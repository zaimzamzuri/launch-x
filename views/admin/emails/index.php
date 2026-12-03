<?php ob_start(); ?>

<div class="page">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
        <div>
            <h1 class="page-title">Email templates</h1>
            <p class="page-desc">The emails the app sends to users, and a log of what was sent.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="min-width: 800px;">
                    <thead>
                        <tr>
                            <th>Template</th>
                            <th>Description</th>
                            <th>Placeholders</th>
                            <th style="text-align: right;"><span style="position:absolute;left:0;top:0;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($templates as $template):
                            $isBillingTemplate = in_array($template['slug'], ['plan_expiry_warning', 'plan_expired']);
                            $isBillingDisabled = setting('billing_enabled', '1') !== '1';
                            $isVerifyTemplate = $template['slug'] === 'email_verification';
                            $isVerifyDisabled = setting('disable_email_verify', '0') === '1';
                            $isDisabled = ($isBillingTemplate && $isBillingDisabled) || ($isVerifyTemplate && $isVerifyDisabled);
                        ?>
                            <tr>
                                <td>
                                    <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 4px 8px;">
                                        <div style="font-weight: 700; color: var(--text);">
                                            <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $template['slug']))) ?>
                                        </div>
                                        <?php foreach ($copies[(int) $template['id']] ?? [] as $lc): ?>
                                            <span title="Has a copy in <?= htmlspecialchars(available_locales()[$lc]['english'] ?? $lc) ?>" style="background: var(--surface-2); border: 1px solid var(--border); color: var(--text-2); padding: 1px 6px; border-radius: 4px; font-size: 11px; font-weight: 700;"><?= htmlspecialchars(strtoupper($lc)) ?></span>
                                        <?php endforeach; ?>
                                        <?php if ($isDisabled): ?>
                                            <span style="background: var(--error-soft); color: var(--error); padding: 2px 6px; border-radius: 4px; font-size: 11px; font-weight: 700;">Not sent</span>
                                        <?php endif; ?>
                                    </div>
                                    <div style="font-size: 11px; color: var(--text-2); font-family: monospace;">
                                        <?= htmlspecialchars($template['slug']) ?>
                                    </div>
                                </td>
                                <td style="font-size: 13px; color: var(--text-2);">
                                    <?= htmlspecialchars($template['description']) ?>
                                </td>
                                <td>
                                    <?php
                                    $tags = explode(',', $template['placeholders']);
                                    foreach ($tags as $tag): ?>
                                        <span
                                            style="display: inline-block; background: var(--surface-2); padding: 2px 8px; border-radius: 4px; font-size: 11px; font-family: monospace; border: 1px solid var(--border); margin: 0 4px 4px 0;">
                                            <?= htmlspecialchars(trim($tag)) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </td>
                                <td style="text-align: right;">
                                    <a href="<?= url('admin/emails/edit/' . $template['id']) ?>" class="btn btn-ghost"
                                        style="padding: 8px 12px;" aria-label="Edit <?= htmlspecialchars(str_replace('_', ' ', $template['slug'])) ?>">
                                        <i class="fas fa-edit" aria-hidden="true"></i> Edit
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card" style="margin-top: 40px;">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
            <h2 class="card-title" style="margin: 0;">
                <i class="fas fa-history" style="margin-right: 8px; color: var(--accent-ink);" aria-hidden="true"></i> Sent emails
            </h2>
            <div style="font-size: 12px; color: var(--text-2);">
                <?= number_format($totalLogs) ?> <?= (int) $totalLogs === 1 ? 'email' : 'emails' ?> in total
            </div>
        </div>
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <thead>
                        <tr style="background: var(--surface-2); border-bottom: 1px solid var(--border);">
                            <th style="padding: 12px 20px; text-align: left; font-weight: 600; color: var(--text-2);">
                                Date</th>
                            <th style="padding: 12px 20px; text-align: left; font-weight: 600; color: var(--text-2);">
                                Recipient</th>
                            <th style="padding: 12px 20px; text-align: left; font-weight: 600; color: var(--text-2);">
                                Subject and template</th>
                            <th style="padding: 12px 20px; text-align: left; font-weight: 600; color: var(--text-2);">
                                Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($logs)): ?>
                            <tr>
                                <td colspan="4" style="padding: 40px; text-align: center; color: var(--text-3);">
                                    <i class="fas fa-inbox"
                                        style="font-size: 24px; margin: 0 auto 10px; display: block; opacity: 0.5;" aria-hidden="true"></i>
                                    No emails sent yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($logs as $log): ?>
                                <tr style="border-bottom: 1px solid var(--border);">
                                    <td style="padding: 12px 20px; color: var(--text-2); white-space: nowrap;">
                                        <?= local_date($log['created_at'], 'M j, Y, g:i A') ?>
                                    </td>
                                    <td style="padding: 12px 20px; font-weight: 500; color: var(--text);">
                                        <?= htmlspecialchars($log['recipient']) ?>
                                    </td>
                                    <td style="padding: 12px 20px;">
                                        <div style="font-weight: 600; color: var(--text);">
                                            <?= htmlspecialchars($log['subject']) ?>
                                        </div>
                                        <div style="font-size: 11px; color: var(--text-2);">
                                            <?= htmlspecialchars($log['template_slug'] ?? 'Direct') ?>
                                        </div>
                                    </td>
                                    <td style="padding: 12px 20px;">
                                        <?php if ($log['status'] === 'success'): ?>
                                            <span
                                                style="background: var(--success-soft); color: var(--success); padding: 3px 8px; border-radius: 20px; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;">
                                                <i class="fas fa-check-circle" style="font-size: 10px;" aria-hidden="true"></i> Sent
                                            </span>
                                        <?php else: ?>
                                            <span
                                                style="background: var(--error-soft); color: var(--error); padding: 3px 8px; border-radius: 20px; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;"
                                                title="<?= htmlspecialchars((string) ($log['error_message'] ?? '')) ?>">
                                                <i class="fas fa-times-circle" style="font-size: 10px;" aria-hidden="true"></i> Failed
                                            </span>
                                            <?php if (!empty($log['error_message'])): ?>
                                                <div style="font-size: 11px; color: var(--text-2); margin-top: 4px; max-width: 260px; overflow-wrap: anywhere;"><?= htmlspecialchars(mb_substr((string) $log['error_message'], 0, 160)) ?></div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <div
                    style="padding: 20px; border-top: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <div style="font-size: 13px; color: var(--text-2);">
                        Showing page
                        <?= $page ?> of
                        <?= $totalPages ?>
                    </div>
                    <div style="display: flex; gap: 5px;">
                        <?php if ($page > 1): ?>
                            <a href="?page=<?= $page - 1 ?>" class="btn btn-ghost"
                                style="padding: 6px 12px; font-size: 12px;">Previous</a>
                        <?php endif; ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="?page=<?= $page + 1 ?>" class="btn btn-ghost"
                                style="padding: 6px 12px; font-size: 12px;">Next</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>