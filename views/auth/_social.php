<?php
// "Continue with ..." buttons for the sign-in providers the admin turned on (Admin > Settings >
// Social & SSO sign-in). Nothing is shown when none are on.
// $socialRegion (optional): the sign-up region, so an account made from /register/{region} keeps that currency.
$socialProviders = SocialAuthService::enabledProviders();
if (!empty($socialProviders)):
    $socialIcons = [
        'google' => '<svg viewBox="0 0 48 48" width="18" height="18"><path fill="#FFC107" d="M43.6 20.1H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 8 3l5.7-5.7C34 6.1 29.3 4 24 4 13 4 4 13 4 24s9 20 20 20 20-9 20-20c0-1.3-.1-2.6-.4-3.9z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 8 3l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.1H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.6-.4-3.9z"/></svg>',
        'github' => '<svg viewBox="0 0 16 16" width="18" height="18" fill="currentColor"><path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27.68 0 1.36.09 2 .27 1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8z"/></svg>',
        'microsoft' => '<svg viewBox="0 0 21 21" width="17" height="17"><rect x="1" y="1" width="9" height="9" fill="#f25022"/><rect x="11" y="1" width="9" height="9" fill="#7fba00"/><rect x="1" y="11" width="9" height="9" fill="#00a4ef"/><rect x="11" y="11" width="9" height="9" fill="#ffb900"/></svg>',
        'apple' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M12.15 6.9c-.95 0-2.42-1.08-3.96-1.04-2.04.03-3.91 1.18-4.96 3.01-2.12 3.68-.55 9.1 1.52 12.09 1.01 1.45 2.21 3.09 3.79 3.04 1.52-.07 2.09-.99 3.94-.99 1.83 0 2.35.99 3.96.95 1.64-.03 2.68-1.48 3.68-2.95 1.16-1.69 1.64-3.33 1.66-3.42-.04-.01-3.18-1.22-3.22-4.86-.03-3.04 2.48-4.49 2.6-4.56-1.43-2.09-3.62-2.32-4.39-2.38-2-.16-3.68 1.09-4.61 1.09zm3.38-3.07c.84-1.01 1.4-2.43 1.25-3.83-1.21.05-2.66.8-3.53 1.82-.78.9-1.45 2.34-1.27 3.71 1.34.1 2.71-.69 3.55-1.7"/></svg>',
        'facebook' => '<svg viewBox="0 0 24 24" width="18" height="18"><path fill="#1877F2" d="M24 12.07C24 5.4 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.05V9.41c0-3.02 1.79-4.69 4.53-4.69 1.31 0 2.68.24 2.68.24v2.97h-1.51c-1.49 0-1.96.93-1.96 1.89v2.25h3.33l-.53 3.49h-2.8V24C19.61 23.1 24 18.1 24 12.07z"/></svg>',
        'oidc' => '<i class="fa-solid fa-key" style="font-size:15px"></i>',
    ];
    $socialQuery = !empty($socialRegion) ? '?region=' . rawurlencode((string) $socialRegion) : '';
?>
<style>
    .social-auth { position: relative; z-index: 1; margin-bottom: 8px; }
    .social-btn {
        display: flex; align-items: center; justify-content: center; gap: 12px;
        width: 100%; min-height: 50px; padding: 12px 16px; margin-bottom: 12px;
        border-radius: 14px; border: 2px solid var(--input-border); background: var(--surface);
        color: var(--text); font-size: 15px; font-weight: 600; text-decoration: none;
        transition: border-color .2s, background .2s;
    }
    .social-btn:hover { border-color: var(--accent-ink); background: var(--surface-2); }
    .social-btn:focus-visible { outline: 2px solid var(--accent-ink); outline-offset: 2px; }
    .social-icon { display: inline-flex; width: 20px; justify-content: center; }
    .social-divider { display: flex; align-items: center; gap: 14px; margin: 20px 0 24px; color: var(--text-2); font-size: 13px; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; }
    .social-divider::before, .social-divider::after { content: ''; flex: 1; height: 1px; background: var(--border); }
</style>
<div class="social-auth">
    <?php foreach ($socialProviders as $socialKey => $socialLabel): ?>
        <a class="social-btn" href="<?= htmlspecialchars(url('auth/' . $socialKey) . $socialQuery) ?>" rel="nofollow">
            <span class="social-icon" aria-hidden="true"><?= $socialIcons[$socialKey] ?? '' ?></span>
            <span><?= te('Continue with {provider}', ['provider' => $socialLabel]) ?></span>
        </a>
    <?php endforeach; ?>
    <div class="social-divider"><span><?= te('or') ?></span></div>
</div>
<?php endif; ?>
