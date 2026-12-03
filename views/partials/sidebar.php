<?php 
$currentPath = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$baseUrlPath = trim(parse_url(url(), PHP_URL_PATH), '/');
$relativePath = $currentPath;
if (!empty($baseUrlPath) && strpos($currentPath, $baseUrlPath) === 0) {
    $relativePath = trim(substr($currentPath, strlen($baseUrlPath)), '/');
}
$isActive = function($path) use ($relativePath) {
    $path = trim($path, '/');
    if (strpos($path, 'admin/') === 0) {
        return strpos($relativePath, $path) === 0;
    }
    return $relativePath === $path;
};
?><div class="sidebar-section" style="margin-top: 4px;"><?= te('Menu') ?></div>

<a href="<?= url('dashboard') ?>" class="sidebar-link <?= $isActive('dashboard') ? 'active' : '' ?>">
    <i class="fas fa-th-large"></i> <span><?= te('Dashboard') ?></span>
</a>

<?php if (setting('fcm_enabled', '0') === '1'): ?>
<a href="<?= url('notifications') ?>" class="sidebar-link <?= $isActive('notifications') ? 'active' : '' ?>">
    <i class="fas fa-bell"></i> <span><?= te('Notifications') ?></span>
    <?php if ($unread = unread_notifications_count()): ?>
        <span style="margin-left:auto; background:#dc2626; color:#fff; font-size:11px; font-weight:700; padding:2px 7px; border-radius:10px;"><?= $unread ?><span class="sr-only"> <?= te('unread') ?></span></span>
    <?php endif; ?>
</a>
<?php endif; ?>

<a href="<?= url('user/' . hash_id(auth()['id'])) ?>" class="sidebar-link <?= $isActive('user/' . hash_id(auth()['id'])) ? 'active' : '' ?>">
    <i class="fas fa-user-circle"></i> <span><?= te('Profile') ?></span>
</a>

<?php if (setting('billing_enabled', '1') === '1'): ?>
<a href="<?= url('subscription') ?>" class="sidebar-link <?= $isActive('subscription') ? 'active' : '' ?>">
    <i class="fas fa-credit-card"></i> <span><?= te('Subscription') ?></span>
</a>
<a href="<?= url('team') ?>" class="sidebar-link <?= $isActive('team') ? 'active' : '' ?>">
    <i class="fas fa-user-group"></i> <span><?= te('Team') ?></span>
</a>
<?php endif; ?>

<?php if (class_exists('Limits', false) && Limits::any()): ?>
<a href="<?= url('usage') ?>" class="sidebar-link <?= $isActive('usage') ? 'active' : '' ?>">
    <i class="fas fa-gauge-high"></i> <span><?= te('Usage') ?></span>
</a>
<?php endif; ?>

<?php if (setting('billing_enabled', '1') === '1' && setting('affiliate_enabled', '1') === '1'): ?>
<a href="<?= url('affiliate') ?>" class="sidebar-link <?= $isActive('affiliate') ? 'active' : '' ?>">
    <i class="fas fa-users"></i> <span><?= te('Affiliate') ?></span>
</a>
<?php endif; ?>

<a href="<?= url('support') ?>" class="sidebar-link <?= $isActive('support') ? 'active' : '' ?>">
    <i class="fas fa-headset"></i> <span><?= te('Support') ?></span>
</a>

<?php if (setting('extension_enabled', '1') === '1'): ?>
<a href="<?= url('extension') ?>" class="sidebar-link <?= $isActive('extension') ? 'active' : '' ?>">
    <i class="fas fa-puzzle-piece"></i> <span><?= te('Extension') ?></span>
</a>
<?php endif; ?>

<a href="<?= url('explore') ?>" class="sidebar-link <?= $isActive('explore') ? 'active' : '' ?>">
    <i class="fas fa-compass"></i> <span><?= te('Explore more') ?></span>
</a>

<?php if (hasRole('Admin')): ?>
    <div class="sidebar-section" style="margin-top: 20px; color: var(--accent-ink); font-weight: 800;">ADMIN</div>

    <!-- Insights & Analytics -->
    <?php $groupActive = ($isActive('admin/statistics') || $isActive('admin/traffic') || $isActive('admin/transactions') || $isActive('admin/plans') || $isActive('admin/limits') || $isActive('admin/coupons') || $isActive('admin/invoices')); ?>
    <div class="sidebar-group <?= $groupActive ? 'expanded' : '' ?>" id="group-insights">
        <button type="button" class="sidebar-section collapsible" onclick="toggleSidebarGroup('insights')" aria-controls="links-insights" aria-expanded="<?= $groupActive ? 'true' : 'false' ?>">
            <span><i class="fas fa-chart-pie" style="margin-right: 4px; width: 16px;" aria-hidden="true"></i> Insights</span>
            <i class="fas fa-chevron-down" aria-hidden="true"></i>
        </button>
        <div class="sidebar-sub-links" id="links-insights">
            <a href="<?= url('admin/statistics') ?>" class="sidebar-link <?= $isActive('admin/statistics') ? 'active' : '' ?>">
                <i class="fas fa-chart-line"></i> <span>Statistics</span>
            </a>
            <a href="<?= url('admin/traffic') ?>" class="sidebar-link <?= $isActive('admin/traffic') ? 'active' : '' ?>">
                <i class="fas fa-chart-area"></i> <span>Traffic</span>
            </a>
            <?php if (setting('billing_enabled', '1') === '1'): ?>
            <a href="<?= url('admin/transactions') ?>" class="sidebar-link <?= $isActive('admin/transactions') ? 'active' : '' ?>">
                <i class="fas fa-receipt"></i> <span>Transactions</span>
            </a>
            <a href="<?= url('admin/plans') ?>" class="sidebar-link <?= $isActive('admin/plans') ? 'active' : '' ?>">
                <i class="fas fa-tags"></i> <span>Plans</span>
            </a>
            <?php endif; ?>
            <a href="<?= url('admin/limits') ?>" class="sidebar-link <?= $isActive('admin/limits') ? 'active' : '' ?>">
                <i class="fas fa-gauge-high"></i> <span>Plan limits</span>
            </a>
            <?php if (setting('billing_enabled', '1') === '1' || setting('store_enabled', '1') === '1'): ?>
            <a href="<?= url('admin/coupons') ?>" class="sidebar-link <?= $isActive('admin/coupons') ? 'active' : '' ?>">
                <i class="fas fa-ticket"></i> <span>Discount codes</span>
            </a>
            <a href="<?= url('admin/invoices') ?>" class="sidebar-link <?= $isActive('admin/invoices') ? 'active' : '' ?>">
                <i class="fas fa-file-invoice"></i> <span>Invoices</span>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- User Management -->
    <?php $groupActive = ($isActive('admin/users') || $isActive('admin/payouts') || $isActive('admin/tickets')); ?>
    <div class="sidebar-group <?= $groupActive ? 'expanded' : '' ?>" id="group-users">
        <button type="button" class="sidebar-section collapsible" onclick="toggleSidebarGroup('users')" aria-controls="links-users" aria-expanded="<?= $groupActive ? 'true' : 'false' ?>">
            <span><i class="fas fa-users-cog" style="margin-right: 4px; width: 16px;" aria-hidden="true"></i> People</span>
            <i class="fas fa-chevron-down" aria-hidden="true"></i>
        </button>
        <div class="sidebar-sub-links" id="links-users">
            <a href="<?= url('admin/users') ?>" class="sidebar-link <?= $isActive('admin/users') ? 'active' : '' ?>">
                <i class="fas fa-user-shield"></i> <span>Users</span>
            </a>
            <?php if (setting('billing_enabled', '1') === '1' && setting('affiliate_enabled', '1') === '1'): ?>
            <a href="<?= url('admin/payouts') ?>" class="sidebar-link <?= $isActive('admin/payouts') ? 'active' : '' ?>">
                <i class="fas fa-money-check-alt"></i> <span>Payouts</span>
            </a>
            <?php endif; ?>
            <a href="<?= url('admin/tickets') ?>" class="sidebar-link <?= $isActive('admin/tickets') ? 'active' : '' ?>">
                <i class="fas fa-ticket-alt"></i> <span>Tickets</span>
            </a>
        </div>
    </div>

    <!-- Notifications -->
    <?php $groupActive = ($isActive('admin/emails') || $isActive('admin/notifications')); ?>
    <div class="sidebar-group <?= $groupActive ? 'expanded' : '' ?>" id="group-notif">
        <button type="button" class="sidebar-section collapsible" onclick="toggleSidebarGroup('notif')" aria-controls="links-notif" aria-expanded="<?= $groupActive ? 'true' : 'false' ?>">
            <span><i class="fas fa-bullhorn" style="margin-right: 4px; width: 16px;" aria-hidden="true"></i> Notifications</span>
            <i class="fas fa-chevron-down" aria-hidden="true"></i>
        </button>
        <div class="sidebar-sub-links" id="links-notif">
            <a href="<?= url('admin/emails') ?>" class="sidebar-link <?= $isActive('admin/emails') ? 'active' : '' ?>">
                <i class="fas fa-envelope-open-text"></i> <span>Emails</span>
            </a>
            <?php if (setting('fcm_enabled', '0') === '1'): ?>
            <a href="<?= url('admin/notifications') ?>" class="sidebar-link <?= $isActive('admin/notifications') ? 'active' : '' ?>">
                <i class="fas fa-broadcast-tower"></i> <span>Broadcast</span>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- System & Logs -->
    <?php $groupActive = ($isActive('admin/file-manager') || $isActive('admin/settings') || $isActive('admin/developer') || $isActive('admin/backups') || $isActive('admin/activity') || $isActive('admin/cron-logs') || $isActive('admin/errors')); ?>
    <div class="sidebar-group <?= $groupActive ? 'expanded' : '' ?>" id="group-system">
        <button type="button" class="sidebar-section collapsible" onclick="toggleSidebarGroup('system')" aria-controls="links-system" aria-expanded="<?= $groupActive ? 'true' : 'false' ?>">
            <span><i class="fas fa-server" style="margin-right: 4px; width: 16px;" aria-hidden="true"></i> System</span>
            <i class="fas fa-chevron-down" aria-hidden="true"></i>
        </button>
        <div class="sidebar-sub-links" id="links-system">
            <?php if (admin_file_tools_enabled()): ?>
            <a href="<?= url('admin/file-manager') ?>" class="sidebar-link <?= $isActive('admin/file-manager') ? 'active' : '' ?>">
                <i class="fas fa-folder-open"></i> <span>File manager</span>
            </a>
            <?php endif; ?>
            <a href="<?= url('admin/settings') ?>" class="sidebar-link <?= $isActive('admin/settings') ? 'active' : '' ?>">
                <i class="fas fa-cog"></i> <span>Settings</span>
            </a>
            <a href="<?= url('admin/developer') ?>" class="sidebar-link <?= $isActive('admin/developer') ? 'active' : '' ?>">
                <i class="fas fa-code"></i> <span>Developer</span>
            </a>
            <a href="<?= url('admin/backups') ?>" class="sidebar-link <?= $isActive('admin/backups') ? 'active' : '' ?>">
                <i class="fas fa-database"></i> <span>Backups</span>
            </a>
            <a href="<?= url('admin/activity') ?>" class="sidebar-link <?= $isActive('admin/activity') ? 'active' : '' ?>">
                <i class="fas fa-clipboard-list"></i> <span>Activity log</span>
            </a>
            <a href="<?= url('admin/cron-logs') ?>" class="sidebar-link <?= $isActive('admin/cron-logs') ? 'active' : '' ?>">
                <i class="fas fa-clock"></i> <span>Cron logs</span>
            </a>
            <a href="<?= url('admin/errors') ?>" class="sidebar-link <?= $isActive('admin/errors') ? 'active' : '' ?>">
                <i class="fas fa-exclamation-triangle"></i> <span>Errors</span>
            </a>
        </div>
    </div>

    <!-- Store -->
    <?php if (setting('store_enabled', '1') === '1'): ?>
    <?php $groupActive = ($isActive('admin/store/orders') || $isActive('admin/store/pages') || $isActive('admin/store/products') || $isActive('admin/store/settings')); ?>
    <div class="sidebar-group <?= $groupActive ? 'expanded' : '' ?>" id="group-store">
        <button type="button" class="sidebar-section collapsible" onclick="toggleSidebarGroup('store')" aria-controls="links-store" aria-expanded="<?= $groupActive ? 'true' : 'false' ?>">
            <span><i class="fas fa-store" style="margin-right: 4px; width: 16px;" aria-hidden="true"></i> Store</span>
            <i class="fas fa-chevron-down" aria-hidden="true"></i>
        </button>
        <div class="sidebar-sub-links" id="links-store">
            <a href="<?= url('admin/store/pages') ?>" class="sidebar-link <?= $isActive('admin/store/pages') ? 'active' : '' ?>"><i class="fas fa-file-lines"></i> <span>Pages</span></a>
            <a href="<?= url('admin/store/products') ?>" class="sidebar-link <?= $isActive('admin/store/products') ? 'active' : '' ?>"><i class="fas fa-key"></i> <span>Products</span></a>
            <a href="<?= url('admin/store/orders') ?>" class="sidebar-link <?= $isActive('admin/store/orders') ? 'active' : '' ?>"><i class="fas fa-shopping-bag"></i> <span>Orders</span></a>
            <a href="<?= url('admin/store/settings') ?>" class="sidebar-link <?= $isActive('admin/store/settings') ? 'active' : '' ?>"><i class="fas fa-sliders"></i> <span>Store settings</span></a>
        </div>
    </div>
    <?php endif; ?>

    <style>
        .sidebar-section.collapsible {
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: color 0.2s;
            width: 100%;
            background: none;
            border: 0;
            border-radius: 6px;
            text-align: left;
            min-height: 32px;
        }
        .sidebar-section.collapsible:hover {
            color: var(--text-2);
        }
        .sidebar-section.collapsible i:last-child {
            font-size: 10px;
        }
        .sidebar-sub-links {
            max-height: 0;
            overflow: hidden;
            visibility: hidden;
            transition: max-height 0.3s cubic-bezier(0, 1, 0, 1), visibility 0s 0.3s;
        }
        .sidebar-group.expanded .sidebar-sub-links {
            max-height: 1000px;
            visibility: visible;
            transition: max-height 0.3s ease-in, visibility 0s;
        }
        .sidebar-link {
            padding-left: 20px;
        }
    </style>

    <script>
        function toggleSidebarGroup(id) {
            const group = document.getElementById('group-' + id);
            const open = group.classList.toggle('expanded');
            group.querySelector('.sidebar-section').setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    </script>
<?php endif; ?>

<?php if (setting('pwa_enabled', '0') === '1'): ?>
    <div id="pwa-install-btn" class="sidebar-link" style="display: none; cursor: pointer; color: var(--accent-ink); background: var(--accent-soft); margin-top: 20px; border: 1px solid var(--accent-border); border-radius: 12px; padding: 12px 16px; position: relative; transition: all 0.2s;" onclick="installPWA()">
        <i class="fas fa-download" style="width: 20px; font-size: 16px;"></i>
        <div style="flex: 1; font-weight: 600;"><?= te('Install as app') ?></div>
        <span style="font-size: 9px; background: var(--accent-fill); color: white; padding: 2px 6px; border-radius: 20px; text-transform: uppercase; letter-spacing: 0.5px;"><?= te('New') ?></span>
    </div>

    <style>
        #pwa-install-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px var(--accent-soft);
            background: var(--accent-fill);
            color: white !important;
        }
        #pwa-install-btn:hover span {
            background: white;
            color: var(--accent-ink);
        }
    </style>
<?php endif; ?>