<?php ob_start(); ?>
<div class="page">
    <div class="page-header" style="margin-bottom: 25px;">
        <div>
            <h1 class="page-title"><?= te('Notifications') ?></h1>
            <p class="page-desc"><?= te('Your inbox for all news and announcements.') ?></p>
        </div>
    </div>

    <!-- Persuasion Banner -->
    <div id="notif-persuasion-banner" style="display: none; background: linear-gradient(135deg, color-mix(in srgb, var(--accent-fill) 80%, black), #4338ca); color: white; padding: 24px; border-radius: 16px; margin-bottom: 24px; position: relative; overflow: hidden; box-shadow: 0 10px 20px -5px rgba(var(--accent-rgb), 0.3);">
        <div style="position: absolute; right: -20px; bottom: -20px; font-size: 120px; opacity: 0.1; transform: rotate(-15deg);">
            <i class="fa-solid fa-bell"></i>
        </div>
        <div style="position: relative; z-index: 1; display: flex; align-items: center; justify-content: space-between; gap: 20px; flex-wrap: wrap;">
            <div style="max-width: 500px;">
                <h2 style="font-size: 20px; font-weight: 700; margin-bottom: 8px; color: white;"><?= te('Get notified right away') ?></h2>
                <p style="font-size: 14px; line-height: 1.5; margin-bottom: 0; color: white;"><?= te('Turn on notifications to hear about news, offers and your account as soon as they happen, even when this page is closed.') ?></p>
            </div>
            <button type="button" onclick="requestNotifPermission()" class="btn" style="background: white; color: #1e1b4b; padding: 12px 24px; font-weight: 700; border-radius: 10px; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.1); white-space: nowrap;">
                <?= te('Turn on notifications') ?>
            </button>
        </div>
    </div>

    <!-- Blocked Status Details -->
    <div id="notif-blocked-details" style="display: none; background: var(--surface); border: 1px solid var(--border); border-left: 4px solid #ef4444; padding: 24px; border-radius: 12px; margin-bottom: 24px; box-shadow: var(--shadow-sm);">
        <div style="display: flex; gap: 20px; flex-wrap: wrap;">
            <div style="width: 48px; height: 48px; border-radius: 50%; background: rgba(239, 68, 68, 0.1); color: var(--error); display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 20px;">
                <i class="fa-solid fa-bell-slash"></i>
            </div>
            <div style="flex: 1; min-width: 250px;">
                <h3 style="font-size: 18px; font-weight: 700; color: var(--text); margin-bottom: 8px;"><?= te('Notifications are blocked') ?></h3>
                <p style="font-size: 13px; color: var(--text-2); line-height: 1.6; margin-bottom: 20px;"><?= te('We noticed that notifications are disabled in your browser settings. To receive real-time updates, please follow these steps to re-enable them:') ?></p>
                
                <div style="background: var(--surface-2); padding: 16px; border-radius: 8px; font-size: 13px; border: 1px solid var(--border);">
                    <strong style="display: block; margin-bottom: 12px; color: var(--text); border-bottom: 1px solid var(--border); padding-bottom: 8px;"><?= te('How to unblock them:') ?></strong>
                    <ul style="margin: 0; padding-left: 18px; color: var(--text-2); display: flex; flex-direction: column; gap: 8px;">
                        <li><?= th('Click the {lock} or {settings} in your browser\'s address bar (next to the URL).', ['lock' => '<strong>' . te('lock icon') . '</strong> <i class="fa-solid fa-lock" style="font-size: 11px;"></i>', 'settings' => '<strong>' . te('settings icon') . '</strong>']) ?></li>
                        <li><?= th('Find the {name} toggle in the menu that appears.', ['name' => '<strong>' . te('Notifications') . '</strong>']) ?></li>
                        <li><?= th('Set the permission to {allow} or click {reset}.', ['allow' => '<strong>' . te('Allow') . '</strong>', 'reset' => '<strong>' . te('Reset permission') . '</strong>']) ?></li>
                        <li><?= th('Click {refresh} below to start getting alerts.', ['refresh' => '<strong>' . te('Refresh') . '</strong>']) ?></li>
                        <li style="margin-top:8px; padding-top:8px; border-top:1px dashed var(--border); font-style:italic; font-size:11px;"><?= te('Note: It is recommended to uninstall the app first if you are using the installed version.') ?></li>
                    </ul>
                </div>
                <button onclick="location.reload()" class="btn btn-primary" style="margin-top: 20px; padding: 10px 24px; border-radius: 8px;">
                    <i class="fa-solid fa-sync" style="margin-right: 8px;"></i> <?= te('I\'ve unblocked them. Refresh') ?>
                </button>
            </div>
        </div>
    </div>

    <!-- Enabled Appreciation Banner -->
    <div id="notif-enabled-banner" style="display: none; background: rgba(16, 185, 129, 0.05); border: 1px solid rgba(16, 185, 129, 0.2); padding: 12px 20px; border-radius: 12px; margin-bottom: 24px; border-left: 4px solid #10b981;">
        <div style="display: flex; align-items: center; gap: 12px; color: var(--success); font-size: 14px;">
            <i class="fa-solid fa-circle-check"></i>
            <div><strong><?= te('Notifications are on.') ?></strong> <?= te('You\'ll hear about discounts, payouts and news as soon as they happen.') ?></div>
        </div>
    </div>

    <div class="card">
        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr>
                            <th style="width: 140px;"><?= te('Date') ?></th>
                            <th style="width: 200px;"><?= te('Title') ?></th>
                            <th><?= te('Message') ?></th>
                            <th style="width: 80px; text-align: right;"><?= te('Action') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($notifications)): ?>
                            <tr>
                                <td colspan="4" style="text-align: center; padding: 60px; color: var(--text-3);">
                                    <i class="fas fa-inbox" aria-hidden="true" style="font-size: 40px; margin: 0 auto 12px; display: block; opacity: 0.45;"></i>
                                    <?= te('No notifications yet.') ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($notifications as $notification): ?>
                                <tr class="notification-row" style="<?= !$notification['is_read'] ? 'background: rgba(var(--accent-rgb), 0.02);' : '' ?>">
                                    <td style="white-space: nowrap; font-size: 13px; color: var(--text-3);">
                                        <?= local_date($notification['created_at'], 'M j, H:i') ?>
                                    </td>
                                    <td style="font-weight: 600; color: var(--text);">
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <?php if (!$notification['is_read']): ?>
                                                <div style="width: 6px; height: 6px; border-radius: 50%; background: var(--accent-fill); flex-shrink: 0;"></div>
                                            <?php endif; ?>
                                            <?= htmlspecialchars($notification['title']) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <div class="notif-body-text" style="color: var(--text-2); font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 400px; flex: 1;">
                                                <?= htmlspecialchars($notification['body']) ?>
                                            </div>
                                            <span style="color: var(--accent-ink); font-size: 11px; font-weight: 700; cursor: pointer; white-space: nowrap;" 
                                                    onclick="openNotifModal(this)"
                                                    data-title="<?= htmlspecialchars($notification['title']) ?>"
                                                    data-body="<?= htmlspecialchars($notification['body']) ?>"
                                                    data-url="<?= htmlspecialchars($notification['url'] ?? '') ?>"
                                                    data-date="<?= local_date($notification['created_at'], 'M j, Y • g:i A') ?>">
                                                <?= te('Read more') ?>
                                            </span>
                                        </div>
                                    </td>
                                    <td style="text-align: right;">
                                        <?php if (!empty($notification['url'])): ?>
                                            <a href="<?= htmlspecialchars($notification['url']) ?>" class="btn btn-ghost" style="padding: 4px 10px; font-size: 11px; color: var(--accent-ink);">
                                                <?= te('Open') ?>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $pagerPage = $page ?? 1;
            $pagerPages = $totalPages ?? 1;
            $pagerUrl = fn($p) => url('notifications?page=' . $p);
            require __DIR__ . '/../partials/pager.php';
            ?>
        </div>
    </div>
</div>

<!-- Notification Modal -->
<div id="notifModal" style="display: none; position: fixed; inset: 0; z-index: 1000; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; backdrop-filter: blur(4px);">
    <div style="background: var(--surface); width: 100%; max-width: 500px; border-radius: 12px; box-shadow: var(--shadow-lg); overflow: hidden; margin: 20px; display: flex; flex-direction: column; max-height: 80vh;">
        <div style="padding: 20px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; background: var(--surface-2);">
            <h3 style="font-size: 16px; font-weight: 700; color: var(--text); margin: 0;" id="modalTitle"><?= te('Notification') ?></h3>
            <button type="button" onclick="closeNotifModal()" aria-label="<?= te('Close') ?>" style="background: transparent; border: none; font-size: 18px; color: var(--text-3); cursor: pointer;">&times;</button>
        </div>
        <div style="padding: 24px; overflow-y: auto; flex: 1;">
            <div style="font-size: 11px; color: var(--text-3); margin-bottom: 15px;" id="modalDate"></div>
            <div style="font-size: 14px; color: var(--text); line-height: 1.6; white-space: pre-wrap;" id="modalBody"></div>
            
            <div id="modalAction" style="margin-top: 24px; display: none;">
                <a href="" id="modalUrl" class="btn btn-primary" style="width: 100%; justify-content: center; padding: 10px;">
                    <?= te('Continue') ?> <i class="fa-solid fa-arrow-right" style="margin-left: 8px;"></i>
                </a>
            </div>
        </div>
    </div>
</div>

<script>
    function linkify(text) {
        var urlRegex =/(\b(https?|ftp|file):\/\/[-A-Z0-9+&@#\/%?=~_|!:,.;]*[-A-Z0-9+&@#\/%=~_|])/ig;
        return text.replace(urlRegex, function(url) {
            return '<a href="' + url + '" target="_blank" style="color:var(--accent-ink);text-decoration:underline;">' + url + '</a>';
        });
    }

    function openNotifModal(btn) {
        document.getElementById('modalTitle').textContent = btn.getAttribute('data-title');
        const rawBody = btn.getAttribute('data-body');
        document.getElementById('modalBody').innerHTML = linkify(rawBody.replace(/\n/g, '<br>'));
        document.getElementById('modalDate').textContent = btn.getAttribute('data-date');
        const url = btn.getAttribute('data-url');
        const actionBox = document.getElementById('modalAction');
        const urlBtn = document.getElementById('modalUrl');
        if (url && url.trim() !== '') {
            actionBox.style.display = 'block';
            urlBtn.href = url;
        } else {
            actionBox.style.display = 'none';
        }
        document.getElementById('notifModal').style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }

    function closeNotifModal() {
        document.getElementById('notifModal').style.display = 'none';
        document.body.style.overflow = '';
    }

    document.getElementById('notifModal').addEventListener('click', function(e) {
        if (e.target === this) closeNotifModal();
    });

    function updateNotifStatusUI() {
        const persuasion = document.getElementById('notif-persuasion-banner');
        const blocked = document.getElementById('notif-blocked-details');
        const enabled = document.getElementById('notif-enabled-banner');
        
        if (!('Notification' in window)) return;

        if (Notification.permission === 'granted') {
            if (persuasion) persuasion.style.display = 'none';
            if (blocked) blocked.style.display = 'none';
            if (enabled) enabled.style.display = 'block';
        } else if (Notification.permission === 'denied') {
            if (persuasion) persuasion.style.display = 'none';
            if (blocked) blocked.style.display = 'block';
            if (enabled) enabled.style.display = 'none';
        } else {
            // default
            if (persuasion) persuasion.style.display = 'block';
            if (blocked) blocked.style.display = 'none';
            if (enabled) enabled.style.display = 'none';
        }
    }

    async function requestNotifPermission() {
        const permission = await Notification.requestPermission();
        if (permission === 'granted') location.reload();
        else updateNotifStatusUI();
    }

    <?php if (setting('fcm_enabled', '0') === '1' && setting('fcm_vapid_key') && setting('fcm_project_id')): ?>
    document.addEventListener('DOMContentLoaded', () => {
        updateNotifStatusUI();
    });
    <?php endif; ?>
</script>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
