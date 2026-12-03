<?php ob_start(); ?>
<?php $statusLabels = ['open' => t('open'), 'processing' => t('processing'), 'closed' => t('closed')]; ?>

<div class="page" style="max-width: 850px; margin: 0 auto; padding-bottom: 40px;">
    <!-- Main Conversation Card Wrapper -->
    <div class="card" style="border-radius: 24px; border: 1px solid var(--border); background: var(--surface); box-shadow: 0 20px 60px rgba(0,0,0,0.04); overflow: hidden; display: flex; flex-direction: column; min-height: 80vh;">
        
        <!-- Internal Header -->
        <div style="padding: 24px 32px; border-bottom: 1px solid var(--border); background: rgba(0,0,0,0.01); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 20px;">
            <div style="display: flex; align-items: center; gap: 16px;">
                <a href="<?= url('support') ?>" class="btn-ghost" style="width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; text-decoration: none; color: var(--text-2); border: 1px solid var(--border); background: var(--surface);">
                    <i class="fas fa-arrow-left" style="font-size: 13px;"></i>
                </a>
                <div>
                    <h1 style="margin: 0; font-size: 18px; font-weight: 800; color: var(--text); letter-spacing: -0.01em;"><?= te('Ticket #{id}', ['id' => str_pad($ticket['id'], 5, '0', STR_PAD_LEFT)]) ?></h1>
                    <div style="font-size: 12px; color: var(--text-3); font-weight: 600; margin-top: 2px;"><?= te('Subject: {subject}', ['subject' => $ticket['subject']]) ?></div>
                </div>
            </div>
            
            <?php
            $statusColor = '#6b7280'; $statusBg = 'rgba(107, 114, 128, 0.08)';
            if ($ticket['status'] === 'open') { $statusColor = 'var(--accent)'; $statusBg = 'var(--accent-soft)'; }
            if ($ticket['status'] === 'processing') { $statusColor = 'var(--warning)'; $statusBg = 'rgba(245, 158, 11, 0.08)'; }
            if ($ticket['status'] === 'closed') { $statusColor = 'var(--success)'; $statusBg = 'rgba(16, 185, 129, 0.08)'; }
            ?>
            <div style="font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em; color: <?= $statusColor ?>; background: <?= $statusBg ?>; padding: 6px 14px; border-radius: 10px; display: flex; align-items: center; gap: 8px;">
                <span style="width: 6px; height: 6px; background: <?= $statusColor ?>; border-radius: 50%;"></span>
                <?= htmlspecialchars($statusLabels[$ticket['status']] ?? $ticket['status']) ?>
            </div>
        </div>

        <!-- Conversation Body -->
        <div style="flex: 1; padding: 40px 32px; display: flex; flex-direction: column; gap: 32px; overflow-y: auto;">
            
            <!-- User Initial Message -->
            <div style="display: flex; flex-direction: column; align-items: flex-end;">
                <div style="max-width: 85%; background: var(--accent-fill); color: white; padding: 16px 22px; border-radius: 20px 20px 4px 20px; font-size: 14px; line-height: 1.6; white-space: pre-wrap; box-shadow: 0 8px 20px rgba(var(--accent-rgb), 0.15);"><?= htmlspecialchars($ticket['message']) ?></div>
                <div style="font-size: 11px; color: var(--text-3); margin-top: 8px; font-weight: 600; display: flex; align-items: center; gap: 6px;">
                    <?= te('You') ?> <span style="width: 3px; height: 3px; background: var(--border); border-radius: 50%;"></span> <?= local_date($ticket['created_at'], 'h:i A') ?>
                </div>
            </div>

            <!-- Discussion Replies -->
            <?php foreach ($replies as $reply): ?>
                <div style="display: flex; flex-direction: column; <?= $reply['is_admin'] ? 'align-items: flex-start;' : 'align-items: flex-end;' ?>">
                    <div style="max-width: 85%; 
                                background: <?= $reply['is_admin'] ? 'var(--surface-2)' : 'var(--accent)' ?>; 
                                color: <?= $reply['is_admin'] ? 'var(--text)' : 'white' ?>; 
                                padding: 16px 22px; 
                                border-radius: <?= $reply['is_admin'] ? '20px 20px 20px 4px' : '20px 20px 4px 20px' ?>; 
                                border: <?= $reply['is_admin'] ? '1px solid var(--border)' : 'none' ?>;
                                font-size: 14px; 
                                line-height: 1.6; 
                                white-space: pre-wrap;
                                <?= $reply['is_admin'] ? '' : 'box-shadow: 0 8px 20px rgba(var(--accent-rgb), 0.15);' ?>"><?= htmlspecialchars($reply['message']) ?></div>
                    <div style="font-size: 11px; color: var(--text-3); margin-top: 8px; font-weight: 600; display: flex; align-items: center; gap: 6px;">
                        <?= $reply['is_admin'] ? '<i class="fas fa-shield-alt" style="color: var(--accent-ink); font-size: 10px;"></i> ' . te('Support team') : te('You') ?> 
                        <span style="width: 3px; height: 3px; background: var(--border); border-radius: 50%;"></span> 
                        <?= local_date($reply['created_at'], 'h:i A') ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Footer Reply Area -->
        <div class="reply-container" style="padding: 24px 32px; background: rgba(0,0,0,0.01); border-top: 1px solid var(--border); margin-top: 0;">
            <?php if ($ticket['status'] !== 'closed'): ?>
                <form action="<?= url('support/' . hash_id($ticket['id']) . '/reply') ?>" method="POST" style="display: flex; gap: 16px; align-items: flex-end;">
                    <?php csrf_field(); ?>
                    <div style="flex: 1;">
                        <textarea name="message" class="form-input" rows="1" placeholder="<?= te('Type your response...') ?>" 
                                  style="border-radius: 16px; padding: 14px 20px; background: var(--surface); border: 1px solid var(--border); font-size: 15px; line-height: 1.5; resize: none; min-height: 50px; max-height: 200px; transition: all 0.2s ease; box-shadow: inset 0 2px 4px rgba(0,0,0,0.02);"
                                  oninput="this.style.height = ''; this.style.height = this.scrollHeight + 'px'" required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary" style="height: 50px; padding: 0 30px; border-radius: 14px; font-weight: 700; font-size: 14px; display: flex; align-items: center; gap: 10px; box-shadow: 0 8px 20px rgba(var(--accent-rgb), 0.2);">
                        <?= te('Send') ?> <i class="fas fa-paper-plane" style="font-size: 13px;"></i>
                    </button>
                </form>
            <?php else: ?>
                <div style="text-align: center; color: var(--text-3); font-size: 14px; font-weight: 600; padding: 10px;">
                    <i class="fas fa-lock" style="margin-right: 8px;"></i> <?= te('This conversation is closed and archived.') ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
    .form-input:focus {
        border-color: var(--accent) !important;
        background: var(--surface) !important;
        box-shadow: 0 0 0 4px var(--accent-soft) !important;
        outline: none;
    }
    
    @media (max-width: 768px) {
        .page {
            padding: 0 !important;
        }
        .card {
            border-radius: 0 !important;
            border: none !important;
            min-height: 100vh !important;
            box-shadow: none !important;
        }
        .reply-container {
            position: fixed !important;
            bottom: 0;
            left: 0;
            right: 0;
            z-index: 100;
            background: var(--surface) !important;
            padding: 12px 20px !important;
            box-shadow: 0 -4px 20px rgba(0,0,0,0.05) !important;
        }
        .page-header {
            padding: 15px 20px !important;
        }
        .conversation-body {
            padding-bottom: 100px !important;
        }
    }
</style>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
