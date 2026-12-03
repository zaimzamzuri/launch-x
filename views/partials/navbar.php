<nav class="app-bar">
    <?php if (auth() && isset($view) && (!str_starts_with($view, 'home/') || $view === 'dashboard/notifications')): ?>
        <button type="button" class="menu-toggle" onclick="toggleSidebar()" aria-label="<?= te('Menu') ?>" aria-expanded="false" aria-controls="app-sidebar">
            <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
        </button>
    <?php endif; ?>

    <a href="<?= url('') ?>" class="nav-brand">
        <?= htmlspecialchars(setting('app_name', 'LaunchX')) ?>
    </a>

    <div class="nav-right">

        <?= locale_menu() ?>

        <button type="button" class="theme-toggle" onclick="toggleTheme()" title="<?= te('Switch between light and dark') ?>" aria-label="<?= te('Dark mode') ?>">
            <!-- Moon icon (shown in light mode) -->
            <svg class="icon-moon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
            </svg>
            <!-- Sun icon (shown in dark mode) -->
            <svg class="icon-sun" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364-6.364l-.707.707M6.343 17.657l-.707.707M17.657 17.657l-.707-.707M6.343 6.343l-.707-.707M12 8a4 4 0 100 8 4 4 0 000-8z" />
            </svg>
        </button>

        <?php if (auth()): ?>
            <?php if (isset($view) && str_starts_with($view, 'home/') && $view !== 'dashboard/notifications'): ?>
                <a href="<?= url('dashboard') ?>" class="nav-btn"><?= te('Dashboard') ?></a>
            <?php endif; ?>
            <form method="POST" action="<?= url('logout') ?>" style="display:inline;margin:0">
                <?php csrf_field(); ?>
                <button type="submit" class="nav-link" style="background:none;border:0;cursor:pointer"><?= te('Sign out') ?></button>
            </form>
        <?php else: ?>
            <?php // On the sign-in page the bar offers signing up, and the other way round: no link to the page you're on ?>
            <?php if (($view ?? '') !== 'auth/login'): ?>
                <a href="<?= url('login' . (!empty($_GET['i']) ? '?i=' . urlencode($_GET['i']) : '')) ?>" class="nav-link"><?= te('Sign in') ?></a>
            <?php endif; ?>
            <?php if (($view ?? '') !== 'auth/register'): ?>
                <a href="<?= url('register' . (!empty($_GET['i']) ? '?i=' . urlencode($_GET['i']) : '')) ?>" class="nav-btn"><?= te('Get started') ?></a>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</nav>