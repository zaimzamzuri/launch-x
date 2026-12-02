<?php
// Admin > Settings > "Social & SSO sign-in": the site's users sign in with an outside account.
// Included from views/admin/settings.php. Saved by AdminController::settings (form_section = sso).
$ssoDefs = SocialAuthService::definitions();
$ssoHelp = [
    'google' => [
        'steps' => 'In the Google Cloud console go to APIs &amp; Services &rarr; Credentials &rarr; Create credentials &rarr; OAuth client ID, type <b>Web application</b>. Add the callback URL below under <b>Authorized redirect URIs</b>. Set up the OAuth consent screen too.',
        'id' => 'Client ID', 'secret' => 'Client secret', 'idHint' => '1234567890-abc.apps.googleusercontent.com',
    ],
    'github' => [
        'steps' => 'On GitHub go to Settings &rarr; Developer settings &rarr; <b>OAuth Apps</b> &rarr; New OAuth App. Use the callback URL below as the <b>Authorization callback URL</b>, then generate a client secret.',
        'id' => 'Client ID', 'secret' => 'Client secret', 'idHint' => 'Ov23li...',
    ],
    'microsoft' => [
        'steps' => 'In the Microsoft Entra admin center go to App registrations &rarr; New registration. Add a <b>Web</b> redirect URI with the callback URL below, then add a client secret under Certificates &amp; secrets. For work and school accounts, add the optional claims <b>email</b> and <b>xms_edov</b> (Token configuration), or their email address can&rsquo;t be used to match existing accounts.',
        'id' => 'Application (client) ID', 'secret' => 'Client secret value', 'idHint' => '00000000-0000-0000-0000-000000000000',
    ],
    'apple' => [
        'steps' => 'In Apple Developer go to Identifiers &rarr; <b>Services IDs</b>, make one and turn on Sign in with Apple with your domain and the callback URL below. Then under Keys make a key with Sign in with Apple and download the .p8 file. People can hide their email; to email them, register your sending domain under &ldquo;Sign in with Apple for Email Communication&rdquo;.',
        'id' => 'Services ID', 'secret' => '', 'idHint' => 'com.example.web',
    ],
    'facebook' => [
        'steps' => 'In Meta for Developers make an app with <b>Facebook Login</b>. Add the callback URL below under <b>Valid OAuth Redirect URIs</b>. The App ID and App Secret are under App settings &rarr; Basic.',
        'id' => 'App ID', 'secret' => 'App secret', 'idHint' => '123456789012345',
    ],
    'oidc' => [
        'steps' => 'Any OpenID Connect provider: Okta, Auth0, Keycloak, Authentik, Zitadel, Entra ID and more. Make a web (confidential) client, register the callback URL below as a redirect URI, and enter the issuer URL: the address that comes before <code>/.well-known/openid-configuration</code>.',
        'id' => 'Client ID', 'secret' => 'Client secret', 'idHint' => '',
    ],
];
$appUrlSet = defined('APP_URL') && APP_URL !== '';
?>
<style>
    .sso-provider { border: 1px solid var(--border); border-radius: 12px; padding: 18px; margin-bottom: 16px; background: var(--surface); }
    .sso-fields { margin-top: 4px; }
    .sso-fields[hidden] { display: none; }
    .sso-provider-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
    .sso-provider-name { font-weight: 700; font-size: 14px; color: var(--text); }
    .sso-status { font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 999px; margin-left: 8px; }
    .sso-status.on { background: rgba(16, 185, 129, .14); color: var(--success); }
    .sso-status.off { background: transparent; box-shadow: inset 0 0 0 1px var(--border); color: var(--text-2); }
    .sso-status.missing { background: rgba(245, 158, 11, .16); color: var(--warning); }
    .dark .sso-status.on { color: #6ee7b7; }
    .dark .sso-status.missing { color: #fcd34d; }
    .sso-steps { font-size: 12px; color: var(--text-2); line-height: 1.6; margin: 12px 0 14px; }
    .sso-copy { display: flex; gap: 8px; }
    .sso-copy input { flex: 1; min-width: 0; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; }
    .sso-hint { font-size: 11px; color: var(--text-2); margin-top: 6px; }
</style>

<form method="POST" data-section="sso">
    <?php csrf_field(); ?>
    <input type="hidden" name="form_section" value="sso">
    <div class="card">
        <div class="card-header" data-acc>
            <div>
                <div class="card-title">Social and SSO sign-in</div>
                <div class="card-sub" style="font-size: 11px; margin-top: 2px;">Pick the providers your users can sign
                    in with: Google, GitHub, Microsoft, Apple, Facebook or your own OpenID Connect provider. Only the ones you
                    switch on appear on the sign-in page.</div>
            </div>
            <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
        </div>
        <div class="card-body">
            <?php if (!$appUrlSet): ?>
                <div class="alert alert-error" style="margin-bottom: 20px; font-size: 12px;">
                    Set <code>APP_URL</code> in <code>config.php</code> (for example <code>https://app.example.com</code>)
                    before you register the callback URLs below. Without it they follow whatever address a visitor used.
                </div>
            <?php endif; ?>

            <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 16px;">
                <div>
                    <div style="font-weight: 700; font-size: 13px; color: var(--text);">New users can sign up with a provider</div>
                    <div style="font-size: 11px; color: var(--text-2);">Off: only people who already have an account can use the buttons.</div>
                </div>
                <label class="switch">
                    <input type="hidden" name="sso_signup_enabled" value="0">
                    <input aria-label="New users can sign up with a provider" type="checkbox" name="sso_signup_enabled" value="1" <?= setting('sso_signup_enabled', '1') === '1' ? 'checked' : '' ?>>
                    <span class="slider"></span>
                </label>
            </div>
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px solid var(--border);">
                <div>
                    <div style="font-weight: 700; font-size: 13px; color: var(--text);">Match existing accounts by verified email</div>
                    <div style="font-size: 11px; color: var(--text-2);">When the provider confirms the email address, connect it to the account that has
                        that address. Admin accounts are never matched this way; admins connect providers from their profile.</div>
                </div>
                <label class="switch">
                    <input type="hidden" name="sso_link_by_email" value="0">
                    <input aria-label="Match existing accounts by verified email" type="checkbox" name="sso_link_by_email" value="1" <?= setting('sso_link_by_email', '1') === '1' ? 'checked' : '' ?>>
                    <span class="slider"></span>
                </label>
            </div>

            <?php foreach ($ssoDefs as $p => $def):
                $help = $ssoHelp[$p];
                $on = setting("sso_{$p}_enabled", '0') === '1';
                $ready = SocialAuthService::configured($p);
                $status = $on && $ready ? ['on', 'On'] : ($on ? ['missing', 'Keys missing'] : ['off', 'Off']);
                $title = $p === 'oidc' ? 'OpenID Connect (any provider)' : $def['label'];
            ?>
                <div class="sso-provider">
                    <div class="sso-provider-head">
                        <div class="sso-provider-name"><?= htmlspecialchars($title) ?><span class="sso-status <?= $status[0] ?>"><?= $status[1] ?></span></div>
                        <label class="switch" aria-label="Enable <?= htmlspecialchars($title) ?>">
                            <input type="hidden" name="sso_<?= $p ?>_enabled" value="0">
                            <input type="checkbox" name="sso_<?= $p ?>_enabled" value="1" <?= $on ? 'checked' : '' ?> onchange="ssoShow(this)">
                            <span class="slider"></span>
                        </label>
                    </div>
                    <!-- Only the providers the admin switches on show their fields (and their buttons on the sign-in page). -->
                    <div class="sso-fields"<?= $on ? '' : ' hidden' ?>>
                    <div class="sso-steps"><?= $help['steps'] ?>
                        <?php if (!empty($def['console'])): ?>
                            <a href="<?= htmlspecialchars($def['console']) ?>" target="_blank" rel="noopener noreferrer" style="color: var(--accent-ink); font-weight: 600;">Open console</a>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="sso-callback-<?= $p ?>">Callback URL</label>
                        <div class="sso-copy">
                            <input type="text" id="sso-callback-<?= $p ?>" class="form-input" readonly value="<?= htmlspecialchars(SocialAuthService::callbackUrl($p)) ?>" onclick="this.select()">
                            <button type="button" class="btn btn-ghost" onclick="ssoCopy(this)">Copy</button>
                        </div>
                    </div>

                    <?php if ($p === 'oidc'): ?>
                        <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                            <div class="form-group">
                                <label for="f_sso_oidc_issuer" class="form-label">Issuer URL</label>
                                <input id="f_sso_oidc_issuer" type="url" name="sso_oidc_issuer" class="form-input" value="<?= htmlspecialchars(setting('sso_oidc_issuer', '')) ?>" placeholder="https://login.example.com/realms/main">
                            </div>
                            <div class="form-group">
                                <label for="f_sso_oidc_label" class="form-label">Button name</label>
                                <input id="f_sso_oidc_label" type="text" name="sso_oidc_label" class="form-input" maxlength="40" value="<?= htmlspecialchars(setting('sso_oidc_label', '')) ?>" placeholder="Okta, Company SSO, ...">
                                <div class="sso-hint">Shown as &ldquo;Continue with &hellip;&rdquo;. Default: SSO.</div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                        <div class="form-group">
                            <label for="f_sso_<?= $p ?>_client_id" class="form-label"><?= htmlspecialchars($help['id']) ?></label>
                            <input id="f_sso_<?= $p ?>_client_id" type="text" name="sso_<?= $p ?>_client_id" class="form-input" autocomplete="off" value="<?= htmlspecialchars(setting("sso_{$p}_client_id", '')) ?>" placeholder="<?= htmlspecialchars($help['idHint']) ?>">
                        </div>
                        <?php if ($p !== 'apple'): ?>
                            <div class="form-group">
                                <label for="f_sso_<?= $p ?>_client_secret" class="form-label"><?= htmlspecialchars($help['secret']) ?></label>
                                <input id="f_sso_<?= $p ?>_client_secret" type="password" name="sso_<?= $p ?>_client_secret" class="form-input" autocomplete="off" readonly onfocus="this.removeAttribute('readonly');" value="<?= htmlspecialchars(setting("sso_{$p}_client_secret", '')) ?>">
                            </div>
                        <?php else: ?>
                            <div class="form-group">
                                <label for="f_sso_apple_team_id" class="form-label">Team ID</label>
                                <input id="f_sso_apple_team_id" type="text" name="sso_apple_team_id" class="form-input" autocomplete="off" value="<?= htmlspecialchars(setting('sso_apple_team_id', '')) ?>" placeholder="ABCDE12345">
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($p === 'apple'): ?>
                        <div style="display:grid; grid-template-columns: 1fr 2fr; gap: 16px;">
                            <div class="form-group">
                                <label for="f_sso_apple_key_id" class="form-label">Key ID</label>
                                <input id="f_sso_apple_key_id" type="text" name="sso_apple_key_id" class="form-input" autocomplete="off" value="<?= htmlspecialchars(setting('sso_apple_key_id', '')) ?>" placeholder="XYZ987ABC1">
                            </div>
                            <div class="form-group">
                                <label for="f_sso_apple_private_key" class="form-label">Private key (.p8 file contents)</label>
                                <textarea id="f_sso_apple_private_key" name="sso_apple_private_key" class="form-input" rows="4" spellcheck="false" autocomplete="off" style="font-family: ui-monospace, monospace; font-size: 11px;" placeholder="-----BEGIN PRIVATE KEY-----&#10;...&#10;-----END PRIVATE KEY-----"><?= htmlspecialchars(setting('sso_apple_private_key', '')) ?></textarea>
                            </div>
                        </div>
                    <?php elseif ($p === 'microsoft'): ?>
                        <div class="form-group">
                            <label for="f_sso_microsoft_tenant" class="form-label">Who can sign in (tenant)</label>
                            <input id="f_sso_microsoft_tenant" type="text" name="sso_microsoft_tenant" class="form-input" value="<?= htmlspecialchars(setting('sso_microsoft_tenant', 'common')) ?>" placeholder="common">
                            <div class="sso-hint"><b>common</b>: any Microsoft account &middot; <b>organizations</b>: work or school only &middot; <b>consumers</b>: personal only &middot; or one organization&rsquo;s tenant ID. Must match &ldquo;Supported account types&rdquo; in the app registration.</div>
                        </div>
                    <?php elseif ($p === 'oidc'): ?>
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px;">
                            <div>
                                <div style="font-weight: 700; font-size: 12px; color: var(--text);">Trust email addresses from this provider</div>
                                <div class="sso-hint" style="margin-top: 2px;">Turn on only for a company directory you control that doesn&rsquo;t send <code>email_verified</code>. Otherwise unverified addresses are refused.</div>
                            </div>
                            <label class="switch">
                                <input type="hidden" name="sso_oidc_trust_email" value="0">
                                <input aria-label="Trust email addresses from this provider" type="checkbox" name="sso_oidc_trust_email" value="1" <?= setting('sso_oidc_trust_email', '0') === '1' ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>
                    <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <div style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save sign-in settings</button>
            </div>
        </div>
    </div>
</form>
<script>
    function ssoShow(box) {
        box.closest('.sso-provider').querySelector('.sso-fields').hidden = !box.checked;
    }
    function ssoCopy(btn) {
        const input = btn.parentElement.querySelector('input');
        const done = () => { const t = btn.textContent; btn.textContent = 'Copied!'; setTimeout(() => btn.textContent = t, 1500); };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(input.value).then(done);
        } else {
            input.select();
            document.execCommand('copy');
            done();
        }
    }
</script>
