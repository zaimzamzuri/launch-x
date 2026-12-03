<style>
    .footer-link { color: var(--text-3); text-decoration: none; display: inline-flex; align-items: center; min-height: 32px; padding: 0; font-size: inherit; transition: color .15s; }
    .footer-link:hover { color: var(--accent-ink); }
</style>
<footer>
    <span>© <?= date('Y') ?> <?= htmlspecialchars(setting('app_name', 'LaunchX')) ?>. <?= te('All rights reserved.') ?></span>
    <div style="display:flex;gap:8px 20px;flex-wrap:wrap;align-items:center;">
        <!-- <a href="<?= url('') ?>" class="footer-link"><?= te('Home') ?></a> -->
        <a href="<?= url('privacy-policy') ?>" class="footer-link"><?= te('Privacy policy') ?></a>
        <a href="<?= url('terms-and-conditions') ?>" class="footer-link"><?= te('Terms and conditions') ?></a>
        <?php if (setting('consent_mode', 'eu') !== 'off'): ?>
            <form method="POST" action="<?= url('consent') ?>" style="margin:0;display:inline;">
                <?php csrf_field(); ?>
                <input type="hidden" name="answer" value="ask">
                <input type="hidden" name="back" value="<?= htmlspecialchars((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)) ?>">
                <button type="submit" class="footer-link" style="background:none;border:0;cursor:pointer;"><?= te('Cookie settings') ?></button>
            </form>
        <?php endif; ?>
        <!-- <a href="<?= url('login') ?>" class="footer-link"><?= te('Sign in') ?></a> -->
    </div>
</footer>
