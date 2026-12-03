<?php 
$counts = [
    'open' => 0,
    'processing' => 0,
    'closed' => 0,
    'total' => count($tickets)
];
foreach($tickets as $t) {
    if (isset($counts[$t['status']])) $counts[$t['status']]++;
}
$statusLabels = ['open' => t('open'), 'processing' => t('processing'), 'closed' => t('closed')];
ob_start(); 
?>

<div class="page">
    <style>
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 24px;
        }

        .stat-card {
            padding: 24px; 
            display: flex; 
            align-items: center; 
            gap: 20px;
        }

        .stat-card-icon {
            width: 48px; 
            height: 48px; 
            border-radius: 12px; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            font-size: 20px;
            flex-shrink: 0;
        }

        .stat-card-label {
            font-size: 11px; 
            font-weight: 700; 
            color: var(--text-3); 
            text-transform: uppercase; 
            letter-spacing: 0.05em;
        }

        .stat-card-value {
            font-size: 24px; 
            font-weight: 700; 
            color: var(--text); 
            line-height: 1.2; 
            margin-top: 4px;
        }

        .support-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 32px;
            flex-wrap: wrap;
            gap: 24px;
        }

        @media (max-width: 768px) {
            .support-header {
                flex-direction: column;
                text-align: center;
                justify-content: center;
            }
            .support-header-action {
                display: flex;
                justify-content: center;
                width: 100%;
            }
            .stat-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 10px;
            }
            .stat-card {
                padding: 15px;
                gap: 12px;
            }
            .stat-card-icon {
                width: 36px;
                height: 36px;
                font-size: 16px;
            }
            .stat-card-value {
                font-size: 18px;
            }
        }
    </style>

    <!-- Responsive Header Section -->
    <div class="support-header">
        <div class="support-header-text">
            <h1 class="page-title" style="margin: 0; font-size: 24px; font-weight: 800; letter-spacing: -0.01em; color: var(--text);"><?= te('My support tickets') ?></h1>
            <p class="page-desc" style="font-size: 13px; margin-top: 4px; color: var(--text-2); font-weight: 500;"><?= te('Your support requests and their replies.') ?></p>
        </div>
        
        <div class="support-header-action">
            <a href="<?= url('support/create') ?>" class="btn btn-primary" style="padding: 10px 24px; border-radius: 50px; font-weight: 700; font-size: 13px; display: flex; align-items: center; gap: 10px; box-shadow: 0 8px 25px rgba(var(--accent-rgb), 0.2);">
                <i class="fas fa-plus" style="font-size: 11px;"></i> <?= te('New ticket') ?>
            </a>
        </div>
    </div>

    <!-- Stats Grid Following Traffic Analytics Styling -->
    <div class="stat-grid">
        <div class="stat-card card">
            <div class="stat-card-icon" style="background: var(--surface-2); color: var(--text-2);">
                <i class="fas fa-ticket-alt"></i>
            </div>
            <div>
                <div class="stat-card-label"><?= te('All tickets') ?></div>
                <div class="stat-card-value"><?= $counts['total'] ?></div>
            </div>
        </div>
        <div class="stat-card card">
            <div class="stat-card-icon" style="background: var(--accent-soft); color: var(--accent-ink);">
                <i class="fas fa-envelope-open"></i>
            </div>
            <div>
                <div class="stat-card-label"><?= htmlspecialchars($statusLabels['open']) ?></div>
                <div class="stat-card-value"><?= $counts['open'] ?></div>
            </div>
        </div>
        <div class="stat-card card">
            <div class="stat-card-icon" style="background: rgba(245, 158, 11, 0.1); color: var(--warning);">
                <i class="fas fa-sync-alt"></i>
            </div>
            <div>
                <div class="stat-card-label"><?= htmlspecialchars($statusLabels['processing']) ?></div>
                <div class="stat-card-value"><?= $counts['processing'] ?></div>
            </div>
        </div>
        <div class="stat-card card">
            <div class="stat-card-icon" style="background: rgba(16, 185, 129, 0.1); color: var(--success);">
                <i class="fas fa-check-circle"></i>
            </div>
            <div>
                <div class="stat-card-label"><?= te('Resolved') ?></div>
                <div class="stat-card-value"><?= $counts['closed'] ?></div>
            </div>
        </div>
    </div>

    <!-- Main List Section -->
    <div class="card" style="border-radius: 12px; border: 1px solid var(--border); background: var(--surface); overflow: hidden;">
        <div class="card-header" style="padding: 16px 20px; background: rgba(0,0,0,0.01); border-bottom: 1px solid var(--border);">
            <h3 class="card-title" style="margin: 0; font-size: 15px; font-weight: 700;"><?= te('Recent tickets') ?></h3>
        </div>
        
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: var(--surface-2); border-bottom: 1px solid var(--border);">
                        <th style="padding: 12px 20px; text-align: left; font-size: 11px; font-weight: 700; color: var(--text-3); text-transform: uppercase;"><?= te('Subject') ?></th>
                        <th style="padding: 12px 20px; text-align: left; font-size: 11px; font-weight: 700; color: var(--text-3); text-transform: uppercase;"><?= te('Status') ?></th>
                        <th style="padding: 12px 20px; text-align: left; font-size: 11px; font-weight: 700; color: var(--text-3); text-transform: uppercase;"><?= te('Date') ?></th>
                        <th style="padding: 12px 20px; text-align: right; font-size: 11px; font-weight: 700; color: var(--text-3); text-transform: uppercase;"><?= te('Action') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($tickets)): ?>
                        <tr>
                            <td colspan="4" style="padding: 60px 20px; text-align: center; color: var(--text-3); font-size: 14px;">
                                <?= te('No support tickets found.') ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($tickets as $ticket): ?>
                            <tr style="border-bottom: 1px solid var(--border); transition: background 0.15s;">
                                <td style="padding: 14px 20px; max-width: 300px;">
                                    <div style="font-weight: 700; color: var(--accent-ink); font-size: 13px; margin-bottom: 2px;">
                                        <?= htmlspecialchars($ticket['subject']) ?>
                                    </div>
                                    <div style="font-size: 12px; color: var(--text-2); display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden;">
                                        <?= htmlspecialchars($ticket['message']) ?>
                                    </div>
                                </td>
                                <td style="padding: 14px 20px;">
                                    <?php
                                    $bg = 'rgba(107, 114, 128, 0.1)'; $color = '#6b7280';
                                    if ($ticket['status'] === 'open') { $bg = 'rgba(var(--accent-rgb), 0.1)'; $color = 'var(--accent-ink)'; }
                                    if ($ticket['status'] === 'processing') { $bg = 'rgba(245, 158, 11, 0.1)'; $color = 'var(--warning)'; }
                                    if ($ticket['status'] === 'closed') { $bg = 'rgba(16, 185, 129, 0.1)'; $color = 'var(--success)'; }
                                    ?>
                                    <div style="display: inline-flex; align-items: center; gap: 6px; background: <?= $bg ?>; color: <?= $color ?>; padding: 4px 10px; border-radius: 6px; font-size: 10px; font-weight: 800; text-transform: uppercase;">
                                        <?= htmlspecialchars($statusLabels[$ticket['status']] ?? $ticket['status']) ?>
                                    </div>
                                </td>
                                <td style="padding: 14px 20px;">
                                    <div style="font-size: 13px; color: var(--text-2); font-weight: 600;"><?= local_date($ticket['created_at'], 'M j, Y') ?></div>
                                </td>
                                <td style="padding: 14px 20px; text-align: right;">
                                    <a href="<?= url('support/' . hash_id($ticket['id'])) ?>" class="btn btn-ghost" style="border: 1px solid var(--border); font-size: 12px; font-weight: 700; padding: 6px 14px; border-radius: 8px; white-space: nowrap;">
                                        <?= te('View ticket') ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="card-footer" style="padding: 16px 20px; border-top: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; background: rgba(0,0,0,0.01);">
                <div style="font-size: 13px; color: var(--text-3);">
                    <?= th('Showing {count} of {total} tickets', ['count' => '<span style="font-weight: 600; color: var(--text-2);">' . count($tickets) . '</span>', 'total' => '<span style="font-weight: 600; color: var(--text-2);">' . (int) $totalTickets . '</span>']) ?>
                </div>
                <div style="display: flex; gap: 6px;">
                    <?php if ($page > 1): ?>
                        <a href="<?= url('support?p=' . ($page - 1)) ?>" class="btn btn-ghost" style="padding: 6px 12px; font-size: 12px; border: 1px solid var(--border);">« <?= te('Prev') ?></a>
                    <?php endif; ?>

                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                        <a href="<?= url('support?p=' . $i) ?>" class="btn <?= $page == $i ? 'btn-primary' : 'btn-ghost' ?>" style="padding: 6px 12px; font-size: 12px; <?= $page != $i ? 'border: 1px solid var(--border);' : '' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?= url('support?p=' . ($page + 1)) ?>" class="btn btn-ghost" style="padding: 6px 12px; font-size: 12px; border: 1px solid var(--border);"><?= te('Next') ?> »</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    </div>
</div>

<style>
    .page tr:hover { background: var(--surface-2) !important; }

    @media (max-width: 768px) {
        .tickets-table thead {
            display: none;
        }
        .tickets-table tr {
            display: block;
            margin-bottom: 0;
            padding: 15px 5px;
        }
        .tickets-table td {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 15px !important;
            border: none !important;
            text-align: right;
        }
        .tickets-table td::before {
            content: attr(data-label);
            font-weight: 800;
            font-size: 10px;
            text-transform: uppercase;
            color: var(--text-3);
            letter-spacing: 0.05em;
        }
        .tickets-table td[data-label="Subject"] {
            display: block;
            text-align: left;
            margin-bottom: 5px;
        }
        .tickets-table td[data-label="Subject"]::before {
            display: block;
            margin-bottom: 4px;
        }
        .tickets-table td[data-label="Action"] {
            justify-content: flex-end;
            margin-top: 10px;
            padding-top: 15px !important;
            border-top: 1px solid var(--surface-2) !important;
        }
    }
</style>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
