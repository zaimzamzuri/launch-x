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

        @media (max-width: 768px) {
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

        .tk-table th { padding: 12px 20px; background: var(--surface-2); }
        .tk-table td { padding: 14px 20px; vertical-align: middle; }
        .tk-table tbody tr:hover { background: var(--surface-2); }
        .tk-subject { min-width: 200px; max-width: 320px; }
        .tk-date { font-size: 13px; color: var(--text-2); font-weight: 600; white-space: nowrap; }
        .tk-action { text-align: right; }
        .tk-sr { position: absolute; left: 0; top: 0; width: 1px; height: 1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; }

        /* Phones: one card per ticket instead of a table that scrolls sideways */
        @media (max-width: 640px) {
            .tk-table thead { display: none; }
            .tk-table, .tk-table tbody { display: block; }
            .tk-table tr {
                display: grid;
                grid-template-columns: auto 1fr;
                grid-template-areas: "subject subject" "who who" "status date" "action action";
                gap: 8px 12px;
                align-items: center;
                padding: 14px 16px;
                border-bottom: 1px solid var(--border);
            }
            .tk-table td { display: block; padding: 0; border: 0; }
            .tk-table td[colspan] { grid-column: 1 / -1; padding: 40px 0; }
            .tk-subject { grid-area: subject; min-width: 0; max-width: none; }
            .tk-who { grid-area: who; }
            .tk-status { grid-area: status; }
            .tk-date { grid-area: date; }
            .tk-action { grid-area: action; text-align: left; }
        }
    </style>

    <div class="page-header">
        <h1 class="page-title">Support tickets</h1>
        <p class="page-desc">Read and answer support requests from your users.</p>
    </div>

    <div class="stat-grid">
        <div class="stat-card card">
            <div class="stat-card-icon" style="background: var(--surface-2); color: var(--text-2);">
                <i class="fa-solid fa-inbox" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">All tickets</div>
                <div class="stat-card-value"><?= $counts['total'] ?></div>
            </div>
        </div>
        <div class="stat-card card">
            <div class="stat-card-icon" style="background: var(--accent-soft); color: var(--accent-ink);">
                <i class="fas fa-envelope-open" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Open</div>
                <div class="stat-card-value"><?= $counts['open'] ?></div>
            </div>
        </div>
        <div class="stat-card card">
            <div class="stat-card-icon" style="background: var(--warning-soft); color: var(--warning);">
                <i class="fas fa-sync-alt" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Processing</div>
                <div class="stat-card-value"><?= $counts['processing'] ?></div>
            </div>
        </div>
        <div class="stat-card card">
            <div class="stat-card-icon" style="background: var(--success-soft); color: var(--success);">
                <i class="fas fa-check-circle" aria-hidden="true"></i>
            </div>
            <div>
                <div class="stat-card-label">Resolved</div>
                <div class="stat-card-value"><?= $counts['closed'] ?></div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title" style="margin: 0; font-size: 15px; font-weight: 700;">All support tickets</h2>
        </div>
        <div style="overflow-x: auto;">
            <table class="tk-table">
                <thead>
                    <tr>
                        <th>Submitter</th>
                        <th>Subject</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th style="text-align: right;"><span class="tk-sr">Action</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($tickets)): ?>
                        <tr>
                            <td colspan="5" style="padding: 60px 20px; text-align: center; color: var(--text-3); font-size: 14px;">
                                No support tickets yet.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($tickets as $ticket): ?>
                            <?php
                            $bg = 'var(--surface-2)'; $color = 'var(--text-2)';
                            if ($ticket['status'] === 'open') { $bg = 'var(--accent-soft)'; $color = 'var(--accent-ink)'; }
                            if ($ticket['status'] === 'processing') { $bg = 'var(--warning-soft)'; $color = 'var(--warning)'; }
                            if ($ticket['status'] === 'closed') { $bg = 'var(--success-soft)'; $color = 'var(--success)'; }
                            ?>
                            <tr>
                                <td class="tk-who">
                                    <div style="font-weight: 700; color: var(--text); font-size: 14px; margin-bottom: 2px;"><?= htmlspecialchars($ticket['name']) ?></div>
                                    <div style="font-size: 12px; color: var(--text-3); font-weight: 500; overflow-wrap: anywhere;"><?= htmlspecialchars($ticket['email']) ?></div>
                                </td>
                                <td class="tk-subject">
                                    <div style="font-weight: 700; color: var(--accent-ink); font-size: 13px; margin-bottom: 2px;"><?= htmlspecialchars($ticket['subject']) ?></div>
                                    <div style="font-size: 12px; color: var(--text-2); display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden;"><?= htmlspecialchars($ticket['message']) ?></div>
                                </td>
                                <td class="tk-status">
                                    <span style="display: inline-flex; align-items: center; background: <?= $bg ?>; color: <?= $color ?>; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; white-space: nowrap;">
                                        <?= htmlspecialchars(ucfirst((string) $ticket['status'])) ?>
                                    </span>
                                </td>
                                <td class="tk-date">
                                    <?= date('M j, Y', strtotime($ticket['created_at'])) ?>
                                </td>
                                <td class="tk-action">
                                    <a href="<?= url('admin/tickets/' . $ticket['id']) ?>" class="btn btn-ghost" style="font-size: 12px; font-weight: 700; padding: 6px 14px; border-radius: 8px; white-space: nowrap;">
                                        View ticket
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="card-footer" style="padding: 16px 20px; border-top: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div style="font-size: 13px; color: var(--text-3);">
                    Showing <span style="font-weight: 600; color: var(--text-2);"><?= count($tickets) ?></span> of <span style="font-weight: 600; color: var(--text-2);"><?= $totalTickets ?></span> tickets
                </div>
                <div style="display: flex; gap: 6px;">
                    <?php if ($page > 1): ?>
                        <a href="<?= url('admin/tickets?p=' . ($page - 1)) ?>" class="btn btn-ghost" style="padding: 6px 12px; font-size: 12px;">« Previous</a>
                    <?php endif; ?>

                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                        <a href="<?= url('admin/tickets?p=' . $i) ?>" class="btn <?= $page == $i ? 'btn-primary' : 'btn-ghost' ?>" style="padding: 6px 12px; font-size: 12px;"<?= $page == $i ? ' aria-current="page"' : '' ?>>
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?= url('admin/tickets?p=' . ($page + 1)) ?>" class="btn btn-ghost" style="padding: 6px 12px; font-size: 12px;">Next »</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
