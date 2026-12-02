<?php ob_start(); ?>

<div class="page" style="max-width: 1200px; margin: 0 auto; padding-bottom: 40px;">
    
    <!-- Top Navigation & Status -->
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; gap: 20px; flex-wrap: wrap;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <a href="<?= url('admin/tickets') ?>" class="btn-ghost" aria-label="Back to tickets" style="width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; text-decoration: none; color: var(--text-2); border: 1px solid var(--border); background: var(--surface);">
                <i class="fas fa-arrow-left" style="font-size: 13px;" aria-hidden="true"></i>
            </a>
            <div>
                <h1 style="margin: 0; font-size: 22px; font-weight: 800; color: var(--text); letter-spacing: -0.02em;">Ticket #<?= str_pad($ticket['id'], 5, '0', STR_PAD_LEFT) ?></h1>
                <div style="font-size: 13px; color: var(--text-3); font-weight: 600; margin-top: 2px;">Managing support request from <?= htmlspecialchars($ticket['name']) ?></div>
            </div>
        </div>

        <div style="display: flex; align-items: center; gap: 12px;">
            <form action="<?= url('admin/tickets/' . $ticket['id'] . '/status') ?>" method="POST" style="display: flex; align-items: center; gap: 8px; background: var(--surface); padding: 6px; border-radius: 14px; border: 1px solid var(--border); box-shadow: 0 4px 12px rgba(0,0,0,0.03);">
                <?php csrf_field(); ?>
                <label for="ticketStatus" style="padding-left: 10px; font-size: 11px; font-weight: 800; color: var(--text-3); text-transform: uppercase; letter-spacing: 0.05em;">Status:</label>
                <select name="status" id="ticketStatus" class="form-input" style="padding: 6px 12px; border-radius: 8px; font-size: 13px; font-weight: 700; width: auto; background: var(--surface-2); cursor: pointer;">
                    <option value="open" <?= $ticket['status'] === 'open' ? 'selected' : '' ?>>Open</option>
                    <option value="processing" <?= $ticket['status'] === 'processing' ? 'selected' : '' ?>>Processing</option>
                    <option value="closed" <?= $ticket['status'] === 'closed' ? 'selected' : '' ?>>Closed</option>
                </select>
                <button type="submit" class="btn btn-primary" style="padding: 8px 16px; border-radius: 10px; font-size: 12px; font-weight: 700; display: flex; align-items: center; gap: 8px;">
                    Update <i class="fas fa-check-circle" style="font-size: 11px;"></i>
                </button>
            </form>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 340px; gap: 32px; align-items: start;">
        
        <!-- Left Side: Conversation (Following Support View Style) -->
        <div style="display: flex; flex-direction: column; gap: 0; background: var(--surface); border-radius: 24px; border: 1px solid var(--border); box-shadow: 0 15px 50px rgba(0,0,0,0.04); overflow: hidden;">
            
            <div style="padding: 24px 32px; border-bottom: 1px solid var(--border); background: rgba(0,0,0,0.01);">
                <h2 style="margin: 0; font-size: 18px; font-weight: 800; color: var(--text); line-height: 1.4;"><?= htmlspecialchars($ticket['subject']) ?></h2>
            </div>

            <div style="padding: 40px 32px; display: flex; flex-direction: column; gap: 32px; background: var(--surface);">
                
                <!-- User Initial Message -->
                <div style="display: flex; flex-direction: column; align-items: flex-start;">
                    <div style="max-width: 85%; background: var(--surface-2); color: var(--text); padding: 16px 22px; border-radius: 20px 20px 20px 4px; border: 1px solid var(--border); font-size: 14px; line-height: 1.6; white-space: pre-wrap;"><?= htmlspecialchars($ticket['message']) ?></div>
                    <div style="font-size: 11px; color: var(--text-3); margin-top: 8px; font-weight: 600; padding-left: 4px;">
                        <?= htmlspecialchars($ticket['name']) ?> (Customer) <span style="margin: 0 4px;" aria-hidden="true">•</span> <?= date('M j, Y, g:i A', strtotime($ticket['created_at'])) ?>
                    </div>
                </div>

                <!-- Discussion Replies -->
                <?php foreach ($replies as $reply): ?>
                    <div style="display: flex; flex-direction: column; <?= $reply['is_admin'] ? 'align-items: flex-end;' : 'align-items: flex-start;' ?>">
                        <div style="max-width: 85%; 
                                    background: <?= $reply['is_admin'] ? 'var(--accent-fill)' : 'var(--surface-2)' ?>; 
                                    color: <?= $reply['is_admin'] ? 'white' : 'var(--text)' ?>; 
                                    padding: 16px 22px; 
                                    border-radius: <?= $reply['is_admin'] ? '20px 20px 4px 20px' : '20px 20px 20px 4px' ?>; 
                                    border: <?= $reply['is_admin'] ? 'none' : '1px solid var(--border)' ?>;
                                    font-size: 14px; 
                                    line-height: 1.6; 
                                    white-space: pre-wrap;
                                    <?= $reply['is_admin'] ? 'box-shadow: 0 8px 20px color-mix(in srgb, var(--accent) 15%, transparent);' : '' ?>"><?= htmlspecialchars($reply['message']) ?></div>
                        <div style="font-size: 11px; color: var(--text-3); margin-top: 8px; font-weight: 600; padding: 0 4px;">
                            <?= $reply['is_admin'] ? 'You (Support)' : htmlspecialchars($ticket['name']) ?> 
                            <span style="margin: 0 4px;" aria-hidden="true">•</span> 
                            <?= date('M j, Y, g:i A', strtotime($reply['created_at'])) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Admin Reply Area -->
            <div style="padding: 24px 32px; background: rgba(0,0,0,0.01); border-top: 1px solid var(--border);">
                <form action="<?= url('admin/tickets/' . $ticket['id'] . '/reply') ?>" method="POST" style="display: flex; flex-direction: column; gap: 16px;">
                    <?php csrf_field(); ?>
                    <label for="ticketReply" class="sr-only" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;">Your reply</label>
                    <textarea name="message" id="ticketReply" class="form-input" rows="4" placeholder="Write your reply"
                              style="border-radius: 16px; padding: 16px 20px; background: var(--surface); font-size: 14px; line-height: 1.5; resize: vertical; min-height: 100px;" required></textarea>
                    
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                        <div style="font-size: 12px; color: var(--text-3); font-weight: 500;">
                            <i class="fas fa-info-circle" aria-hidden="true"></i> If the ticket is open, replying moves it to Processing.
                        </div>
                        <button type="submit" class="btn btn-primary" style="padding: 10px 24px; border-radius: 12px; font-weight: 700; font-size: 14px; display: flex; align-items: center; gap: 10px; box-shadow: 0 8px 20px rgba(var(--accent-rgb), 0.2);">
                            Send reply <i class="fas fa-paper-plane" style="font-size: 12px;"></i>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Right Side: Metadata & Quick Actions -->
        <div style="display: flex; flex-direction: column; gap: 24px;">
            
            <!-- Customer Profile Card -->
            <div class="card" style="border-radius: 20px; padding: 24px; border: 1px solid var(--border); background: var(--surface);">
                <h4 style="margin: 0 0 20px 0; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.1em; color: var(--text-3);">Customer</h4>
                
                <div style="display: flex; align-items: center; gap: 16px; margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px solid var(--border);">
                    <div style="width: 48px; height: 48px; border-radius: 14px; background: var(--accent-soft); color: var(--accent-ink); display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: 800;">
                        <?= htmlspecialchars(mb_strtoupper(mb_substr((string) $ticket['name'], 0, 1))) ?>
                    </div>
                    <div>
                        <div style="font-size: 15px; font-weight: 700; color: var(--text);"><?= htmlspecialchars($ticket['name']) ?></div>
                        <div style="font-size: 12px; color: var(--text-3); font-weight: 500;"><?= htmlspecialchars($ticket['email']) ?></div>
                    </div>
                </div>

                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php if ($ticket['user_id']): ?>
                        <a href="<?= url('admin/users/edit/' . $ticket['user_id']) ?>" class="btn btn-ghost" style="width: 100%; justify-content: flex-start; font-size: 13px; padding: 10px 14px; border-radius: 10px; font-weight: 700; background: var(--surface-2); color: var(--text-2);">
                            <i class="fas fa-user-circle" style="width: 20px;"></i> View profile
                        </a>
                    <?php endif; ?>
                    <a href="mailto:<?= htmlspecialchars($ticket['email']) ?>?subject=Re: <?= urlencode($ticket['subject']) ?>" class="btn btn-ghost" style="width: 100%; justify-content: flex-start; font-size: 13px; padding: 10px 14px; border-radius: 10px; font-weight: 700; border: 1px solid var(--border); color: var(--text-2);">
                        <i class="fas fa-envelope" style="width: 20px;"></i> Email customer
                    </a>
                </div>
            </div>

            <!-- Case Management Card -->
            <div class="card" style="border-radius: 20px; padding: 24px; border: 1px solid var(--border); background: var(--surface-2);">
                <h4 style="margin: 0 0 16px 0; font-size: 13px; font-weight: 800; color: var(--text);">Quick actions</h4>
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <form action="<?= url('admin/tickets/' . $ticket['id'] . '/status') ?>" method="POST">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="status" value="closed">
                        <button type="submit" class="btn btn-ghost" style="width: 100%; justify-content: center; color: var(--error); border: 1px solid color-mix(in srgb, var(--error) 35%, transparent); background: var(--error-soft); font-size: 13px; font-weight: 700; padding: 12px; border-radius: 10px;">
                            <i class="fas fa-check-double" style="margin-right: 8px;"></i> Resolve and close
                        </button>
                    </form>
                </div>
                
                <div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--border); font-size: 11px; color: var(--text-3); font-weight: 600; line-height: 1.5;">
                    <i class="fas fa-clock" style="margin-right: 6px;"></i> Opened on <?= date('M j, Y \a\t h:i A', strtotime($ticket['created_at'])) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    @media (max-width: 1100px) {
        .page > div:last-child {
            grid-template-columns: 1fr !important;
        }
    }
</style>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../../layout.php'; ?>
