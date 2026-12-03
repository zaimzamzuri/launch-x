<?php
// "May we use ads and analytics cookies?" Shown where the law asks for it (consent_required()) until
// the visitor answers; the pixels and scripts load only after a yes. No is as easy as yes.
$consentBack = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
?>
<div class="consent-bar" role="region" aria-label="<?= te('Cookie choices') ?>">
    <form method="POST" action="<?= url('consent') ?>" class="consent-inner">
        <?php csrf_field(); ?>
        <input type="hidden" name="back" value="<?= htmlspecialchars($consentBack) ?>">
        <p class="consent-text">
            <?= te("We'd like to use cookies for ads and analytics, to see what brings people here.") ?>
            <a href="<?= url('privacy-policy') ?>"><?= te('Privacy policy') ?></a>
        </p>
        <div class="consent-actions">
            <button type="submit" name="answer" value="no" class="btn btn-ghost consent-btn"><?= te('Decline') ?></button>
            <button type="submit" name="answer" value="yes" class="btn btn-primary consent-btn"><?= te('Accept') ?></button>
        </div>
    </form>
</div>
<style>
    .consent-bar { position: fixed; left: 16px; right: 16px; bottom: 16px; z-index: 9999; display: flex; justify-content: center; pointer-events: none; }
    .consent-inner { pointer-events: auto; max-width: 760px; width: 100%; display: flex; align-items: center; gap: 16px; flex-wrap: wrap;
        background: var(--surface); color: var(--text); border: 1px solid var(--border); border-radius: 14px;
        padding: 14px 18px; box-shadow: 0 12px 40px rgba(0, 0, 0, 0.25); margin: 0; }
    .consent-text { flex: 1 1 320px; margin: 0; font-size: 14px; line-height: 1.5; color: var(--text-2); }
    .consent-text a { color: var(--accent-ink); font-weight: 600; white-space: nowrap; }
    .consent-actions { display: flex; gap: 8px; flex: 0 0 auto; }
    .consent-btn { min-width: 104px; justify-content: center; }
    @media (max-width: 520px) { .consent-actions { flex: 1 1 100%; } .consent-btn { flex: 1; } }
</style>
