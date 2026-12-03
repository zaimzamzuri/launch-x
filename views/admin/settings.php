<?php
ob_start();
if (!function_exists('preview_url')) {
    function preview_url($path)
    {
        if (empty($path))
            return '';
        $url = url($path);
        $fullPath = ROOT_PATH . '/public/' . trim($path, '/');
        if (file_exists($fullPath)) {
            $url .= '?v=' . filemtime($fullPath);
        }
        return $url;
    }
}
?>
<style>
    .card {
        margin-bottom: 16px;
        overflow: hidden;
    }

    .card-header {
        cursor: pointer;
        user-select: none;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 16px 20px;
        transition: background-color 0.2s;
        gap: 15px;
    }

    /* The title block of each section header is its open/close control (see the script at the end) */
    .acc-toggle {
        flex: 1 1 0%;
        min-width: 0;
        border-radius: 6px;
    }

    .acc-tools {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-shrink: 0;
    }

    .acc-action {
        white-space: nowrap;
        background: var(--accent-soft);
        color: var(--accent-ink);
        border: 1px solid var(--accent-border);
        padding: 6px 12px;
        min-height: 28px;
        border-radius: 6px;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        line-height: 1.2;
    }

    .acc-action:hover {
        background: color-mix(in srgb, var(--accent) 20%, transparent);
    }

    .settings-preview-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 28px;
        padding: 0 6px;
        font-size: 12px;
        font-weight: 600;
        color: var(--accent-ink);
        text-decoration: none;
        border-radius: 6px;
    }

    .settings-preview-link:hover {
        background: var(--accent-soft);
    }

    /* Region -> currency rows */
    .cm-row input[type="checkbox"],
    .cm-row input[type="radio"] {
        width: 18px;
        height: 18px;
        margin: 0;
        flex-shrink: 0;
    }

    .cm-check {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        white-space: nowrap;
        min-height: 24px;
        cursor: pointer;
    }

    .cm-del {
        min-width: 36px;
        min-height: 36px;
        padding: 6px 10px !important;
    }

    .pixel-row {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 8px;
    }

    .pixel-row-label {
        min-width: 56px;
        font-weight: 700;
        font-size: 11px;
        color: var(--text-2);
    }

    .sandbox-head {
        margin-bottom: 16px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px 16px;
    }

    .card-header:hover {
        background-color: var(--surface-2);
    }

    .card-body {
        display: none;
        /* Hide by default */
        border-top: 1px solid var(--border);
        padding: 24px;
    }

    .card.active>.card-body {
        display: block !important;
    }

    .chevron-icon {
        transition: transform 0.3s ease;
        color: var(--text-3);
    }

    .card.active>.card-header .chevron-icon {
        transform: rotate(180deg);
    }

    .form-group {
        margin-bottom: 20px;
    }

    .form-group:last-child {
        margin-bottom: 0;
    }

    @media (max-width: 768px) {
        .page-header {
            margin-bottom: 20px;
        }

        .card-header {
            padding: 14px 16px;
        }

        .card-body {
            padding: 16px;
        }

        /* Target all grid layouts in settings */
        .page div[style*="display:grid"],
        .page div[style*="display: grid"] {
            grid-template-columns: 1fr !important;
            gap: 15px !important;
        }

        /* Specialized fixes for color swatches and channels */
        .color-swatches {
            gap: 8px !important;
        }

        .form-input {
            max-width: 100% !important;
        }

        .pixel-row {
            flex-wrap: wrap;
        }

        .pixel-row > div[style*="flex"] {
            flex: 1 1 100% !important;
        }

        .cm-row {
            grid-template-columns: 1fr 1fr !important;
        }
    }

    /* Phones: buttons in a section header go on their own line under the title */
    @media (max-width: 600px) {
        .card-header {
            flex-wrap: wrap;
            align-items: flex-start;
        }

        .card-header .chevron-icon {
            margin-top: 4px;
        }

        .acc-tools {
            display: contents;
        }

        .card-header:has(.acc-action) {
            row-gap: 0;
        }

        .acc-tools > .acc-action {
            order: 3;
            margin-top: 10px;
        }

        .card-header::after {
            content: "";
            order: 2;
            flex-basis: 100%;
            height: 0;
        }

        .card-header:not(:has(.acc-action))::after {
            display: none;
        }
    }
</style>

<div class="page">
    <div class="page-header">
        <h1 class="page-title">Settings</h1>
        <div class="page-desc">App-wide preferences. Each section has its own save button.</div>
    </div>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const urlParams = new URLSearchParams(window.location.search);
            const section = urlParams.get('section');
            if (section) {
                const card = document.querySelector(`form[data-section="${section}"] .card`);
                if (card) {
                    setSectionOpen(card, true);
                    card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            } else {
                // All cards closed by default
            }
        });

        function submitSection(btn) {
            const form = btn.closest('form');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            // Use requestSubmit() so the native 'submit' event fires — on-submit serializers
            // (e.g. the Region → Currency Map hidden input) only run on the real submit event,
            // which form.submit() bypasses (that left currency_map empty and wiped the map).
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                // Old-browser fallback: fire the submit event manually, then submit.
                if (form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }))) {
                    form.submit();
                }
            }
        }
    </script>

    <!-- Dedicated Decoy Form for Browser Autofill -->
    <form style="display:none" aria-hidden="true">
        <input type="text" name="username_decoy" id="username_decoy" autocomplete="username">
        <input type="password" name="password_decoy" id="password_decoy" autocomplete="current-password">
    </form>

    <!-- Application Identity -->
    <form method="POST" enctype="multipart/form-data" data-section="identity">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="identity">
        <div class="card">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title">Identity and theme</div>
                    <div class="card-sub" style="font-size: 11px; margin-top: 2px;">Configure your app's name, branding,
                        and core colors.</div>
                </div>
                <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
            </div>
            <div class="card-body">
                <div
                    style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px solid var(--border);">
                    <div>
                        <div style="font-weight: 700; font-size: 13px; color: var(--text);">Show the public home page
                        </div>
                        <div style="font-size: 11px; color: var(--text-3);">Toggle to show or hide the marketing landing
                            page on the root URL. If disabled, visitors will be redirected to the login page.</div>
                    </div>
                    <label class="switch">
                        <input type="hidden" name="home_enabled" value="0">
                        <input aria-label="Show the public home page" type="checkbox" name="home_enabled" value="1" <?= setting('home_enabled', '1') === '1' ? 'checked' : '' ?>>
                        <span class="slider"></span>
                    </label>
                </div>

                <div
                    style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px solid var(--border);">
                    <div>
                        <div style="font-weight: 700; font-size: 13px; color: var(--text);">Show the documentation page
                        </div>
                        <div style="font-size: 11px; color: var(--text-3);">Toggle to show or hide the
                            <code>/docs</code> page. If disabled, visitors are redirected to the home page — admins can
                            still view it.</div>
                    </div>
                    <label class="switch">
                        <input type="hidden" name="docs_enabled" value="0">
                        <input aria-label="Show the documentation page" type="checkbox" name="docs_enabled" value="1" <?= setting('docs_enabled', '1') === '1' ? 'checked' : '' ?>>
                        <span class="slider"></span>
                    </label>
                </div>

                <div class="form-group">
                    <label for="f_app_name" class="form-label">App name</label>
                    <input id="f_app_name" type="text" name="app_name" class="form-input"
                        value="<?= htmlspecialchars(setting('app_name', 'LaunchX')) ?>" placeholder="LaunchX" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="favicon-input">App favicon</label>
                    <div style="display: flex; align-items: flex-start; gap: 20px; margin-bottom: 12px;">
                        <div
                            style="width: 64px; height: 64px; border-radius: 12px; background: var(--surface-2); border: 2px dashed var(--border); display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;">
                            <?php
                            $currentFav = setting('app_favicon');
                            if (empty($currentFav)) {
                                $currentFav = file_exists(ROOT_PATH . '/public/assets/favicon.webp') ? 'assets/favicon.webp' : 'assets/favicon.png';
                            }
                            $hasFav = !empty($currentFav) && file_exists(ROOT_PATH . '/public/' . $currentFav);
                            ?>
                            <img id="favicon-preview" alt="Current favicon" src="<?= preview_url($currentFav) ?>"
                                style="width: 100%; height: 100%; object-fit: contain; <?= $hasFav ? '' : 'display:none;' ?>">
                            <?php if (!$hasFav): ?>
                                <i id="favicon-placeholder" class="fas fa-image"
                                    style="color: var(--text-3); font-size: 20px;"></i>
                            <?php endif; ?>
                        </div>
                        <div style="flex: 1;">
                            <input type="file" name="favicon" id="favicon-input" class="form-input"
                                accept="image/png,image/x-icon,image/vnd.microsoft.icon,image/jpeg,image/webp"
                                onchange="previewImage(this, 'favicon-preview', 'favicon-placeholder')">
                            <div style="font-size:11px; color:var(--text-3); margin-top:6px; line-height: 1.4;">
                                Upload a square image (32x32 or 64x64). <br>
                                Supports .ico, .png, .jpg, .webp.
                            </div>
                        </div>
                    </div>
                </div>

                <div style="padding-top:16px; margin-top:16px; border-top:1px solid var(--border);">
                    <div style="font-weight:700; font-size:13px; margin-bottom:12px; color:var(--text);">Theme</div>

                    <div class="form-group">
                        <label for="theme_color_input" class="form-label">Accent color</label>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div id="color-preview"
                                style="width:36px;height:36px;border-radius:7px;border:1px solid var(--border);flex-shrink:0;background:<?= htmlspecialchars(setting('theme_color', '#2563eb')) ?>;">
                            </div>
                            <input type="text" name="theme_color" id="theme_color_input" class="form-input"
                                value="<?= htmlspecialchars(setting('theme_color', '#2563eb')) ?>" placeholder="#2563eb"
                                style="max-width:160px;" pattern="^#[0-9A-Fa-f]{6}$"
                                title="Enter a valid hex color like #2563eb">
                            <input type="color" id="color_picker" aria-label="Pick the accent colour"
                                value="<?= htmlspecialchars(setting('theme_color', '#2563eb')) ?>"
                                style="width:36px;height:36px;border:1px solid var(--border);border-radius:7px;cursor:pointer;padding:2px;background:var(--surface);">
                        </div>
                    </div>

                    <div class="color-swatches" style="margin-bottom: 20px;">
                        <?php
                        $swatches = ['#2563eb', '#4f46e5', '#7c3aed', '#db2777', '#dc2626', '#ea580c', '#ca8a04', '#16a34a', '#0891b2', '#0f172a'];
                        $current = setting('theme_color', '#2563eb');
                        foreach ($swatches as $color):
                            ?>
                            <button type="button" class="swatch <?= $color === $current ? 'selected' : '' ?>"
                                style="background:<?= $color ?>; padding:0;" onclick="selectColor('<?= $color ?>', this)"
                                title="<?= $color ?>" aria-label="Use <?= $color ?>"></button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div style="padding-top:16px; margin-top:16px; border-top:1px solid var(--border);">
                    <div style="font-weight:700; font-size:13px; margin-bottom:12px; color:var(--text);">Region and currency</div>

                    <div class="form-group">
                        <label for="f_app_timezone" class="form-label">Time zone</label>
                        <select id="f_app_timezone" name="app_timezone" class="form-input" style="max-width: 400px;">
                            <?php
                            $timezones = DateTimeZone::listIdentifiers();
                            $currentTimezone = setting('app_timezone', 'UTC');
                            foreach ($timezones as $tz):
                                $dt = new DateTime('now', new DateTimeZone($tz));
                                $offset = $dt->format('P');
                                ?>
                                <option value="<?= $tz ?>" <?= $tz === $currentTimezone ? 'selected' : '' ?>>
                                    (GMT<?= $offset ?>) <?= str_replace('_', ' ', $tz) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Dates and times across the app
                            use this time zone.</div>
                    </div>

                    <?php $allLangs = available_locales(); $offeredLangs = enabled_locales(); ?>
                    <div class="form-group" style="margin-top: 16px;">
                        <label for="f_default_locale" class="form-label">Language</label>
                        <select id="f_default_locale" name="default_locale" class="form-input" style="max-width: 400px;">
                            <?php foreach ($allLangs as $code => $l): ?>
                                <option value="<?= htmlspecialchars($code) ?>" <?= $code === default_locale() ? 'selected' : '' ?>><?= htmlspecialchars($l['name']) ?><?= $l['english'] !== $l['name'] ? ' (' . htmlspecialchars($l['english']) . ')' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div style="font-size:11px; color:var(--text-3); margin-top:4px;">What guests and new members see first, and the
                            language of emails to members who haven't picked one. The admin panel stays in English.</div>
                    </div>
                    <?php if (count($allLangs) > 1): ?>
                        <div class="form-group">
                            <span class="form-label" id="langsOffered">Languages members can pick</span>
                            <input type="hidden" name="locales_form" value="1">
                            <div class="cm-row" role="group" aria-labelledby="langsOffered" style="display:flex; flex-wrap:wrap; gap:10px 22px; margin-top:6px;">
                                <?php foreach ($allLangs as $code => $l): ?>
                                    <label style="display:inline-flex; align-items:center; gap:8px; font-size:13px; color:var(--text); cursor:pointer;">
                                        <input type="checkbox" name="locales_enabled[]" value="<?= htmlspecialchars($code) ?>" <?= isset($offeredLangs[$code]) ? 'checked' : '' ?>>
                                        <span lang="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($l['name']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div style="font-size:11px; color:var(--text-3); margin-top:6px;">With more than one, members get a language menu and
                                a Language field on their profile. To add a language, copy lang/ms.php to lang/<em>code</em>.php and translate it:
                                <code>php scripts/lang.php <em>code</em></code> lists the lines it still needs.</div>
                        </div>
                        <div class="cm-row" style="display:flex; align-items:center; gap:8px; margin-bottom: 4px;">
                            <input type="hidden" name="locale_detect" value="0">
                            <input type="checkbox" id="f_locale_detect" name="locale_detect" value="1" <?= setting('locale_detect', '1') === '1' ? 'checked' : '' ?>>
                            <label for="f_locale_detect" style="font-size:13px; color:var(--text); cursor:pointer;">Show guests the language their browser asks for, when it's offered</label>
                        </div>
                    <?php endif; ?>

                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap:20px; margin-top: 16px; max-width: 820px;">
                        <div class="form-group">
                            <label class="form-label" for="setDefaultCountry">Default country</label>
                            <select id="setDefaultCountry" name="default_country" class="form-input">
                                <?php $siteCountry = strtoupper((string) setting('default_country', 'US')); ?>
                                <?php foreach (countries() as $iso => [$cname, $dial]): ?>
                                    <option value="<?= $iso ?>" <?= $iso === $siteCountry ? 'selected' : '' ?>><?= htmlspecialchars($cname) ?> (+<?= $dial ?>)</option>
                                <?php endforeach; ?>
                            </select>
                            <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Phone number fields start on this
                                country, unless the visitor's own is known (behind Cloudflare). A number typed without its country
                                code is taken to be from here.</div>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="setSignupPhone">Phone number at sign-up</label>
                            <select id="setSignupPhone" name="signup_phone" class="form-input">
                                <?php $sp = setting('signup_phone', 'optional'); ?>
                                <option value="optional" <?= $sp === 'optional' ? 'selected' : '' ?>>Asked for, not needed</option>
                                <option value="required" <?= $sp === 'required' ? 'selected' : '' ?>>Needed</option>
                                <option value="off" <?= $sp === 'off' ? 'selected' : '' ?>>Not asked</option>
                            </select>
                            <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Numbers are saved in international
                                form (+14155550123), so each one belongs to one account.</div>
                        </div>
                    </div>

                    <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:20px; margin-top: 16px;">
                        <div class="form-group">
                            <label for="f_currency_code" class="form-label">Currency code</label>
                            <input id="f_currency_code" type="text" name="currency_code" class="form-input"
                                value="<?= htmlspecialchars(global_currency()['code']) ?>"
                                placeholder="e.g. MYR, USD, EUR">
                            <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Used in API calls
                                (Stripe).</div>
                        </div>
                        <div class="form-group">
                            <label for="f_currency_symbol" class="form-label">Currency symbol</label>
                            <input id="f_currency_symbol" type="text" name="currency_symbol" class="form-input"
                                value="<?= htmlspecialchars(global_currency()['symbol']) ?>"
                                placeholder="e.g. RM, $, €">
                            <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Displayed to users.</div>
                        </div>
                        <div class="form-group">
                            <label for="f_currency_position" class="form-label">Symbol position</label>
                            <select id="f_currency_position" name="currency_position" class="form-input">
                                <option value="prefix" <?= setting('currency_position', 'prefix') === 'prefix' ? 'selected' : '' ?>>Prefix ($ 10)</option>
                                <option value="postfix" <?= setting('currency_position') === 'postfix' ? 'selected' : '' ?>>Postfix (10 $)</option>
                            </select>
                            <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Where the symbol
                                goes.</div>
                        </div>
                    </div>

                    <div style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border);">
                        <div class="form-label" style="font-weight:700;">Currency by sign-up address</div>
                        <div style="font-size:11px; color:var(--text-3); margin:4px 0 12px;">
                            Each row maps a <b>registration URL segment</b> to a currency. A user who signs up via
                            <code>/register/&lt;region&gt;</code> is permanently tied to that currency. The <b>Default</b>
                            row is used for plain <code>/register</code> and any unknown segment. Disabled rows are ignored.
                            Set each plan's price in each currency in the plan editor.
                        </div>
                        <div id="currencyMapRows"></div>
                        <button type="button" class="btn btn-ghost" id="addCurrencyRow" style="margin-top:10px;">
                            <i class="fas fa-plus" style="margin-right:6px;"></i> Add currency
                        </button>
                        <input type="hidden" name="currency_map" id="currencyMapInput">
                    </div>
                    <script>
                        (function () {
                            var DATA = <?php
                                $cm = setting('currency_map', '');
                                $cmArr = $cm ? json_decode($cm, true) : [];
                                echo json_encode(is_array($cmArr) ? $cmArr : []);
                            ?>;
                            var rows = document.getElementById('currencyMapRows');
                            var hidden = document.getElementById('currencyMapInput');
                            function esc(v) { return (v == null ? '' : String(v)).replace(/"/g, '&quot;'); }
                            function rowHtml(c) {
                                c = c || {};
                                var pos = (c.position === 'postfix') ? 'postfix' : 'prefix';
                                return '<div class="cm-row" style="display:grid; grid-template-columns: 1fr 1fr 0.7fr 1fr auto auto auto; gap:8px; align-items:center; margin-bottom:8px;">'
                                    + '<input class="form-input cm-region" aria-label="Region (sign-up address segment)" placeholder="region (en)" value="' + esc(c.region) + '">'
                                    + '<input class="form-input cm-code" aria-label="Currency code" placeholder="USD" value="' + esc(c.code) + '">'
                                    + '<input class="form-input cm-symbol" aria-label="Currency symbol" placeholder="$" value="' + esc(c.symbol) + '">'
                                    + '<select class="form-input cm-position" aria-label="Symbol position"><option value="prefix"' + (pos === 'prefix' ? ' selected' : '') + '>Prefix</option><option value="postfix"' + (pos === 'postfix' ? ' selected' : '') + '>Postfix</option></select>'
                                    + '<label class="cm-check"><input type="checkbox" class="cm-enabled"' + (c.enabled ? ' checked' : '') + '> On</label>'
                                    + '<label class="cm-check"><input type="radio" name="cm_default" class="cm-default"' + (c.is_default ? ' checked' : '') + '> Default</label>'
                                    + '<button type="button" class="btn btn-ghost cm-del" aria-label="Remove this currency"><i class="fas fa-trash" aria-hidden="true"></i></button>'
                                    + '</div>';
                            }
                            function render() {
                                rows.innerHTML = '';
                                var list = DATA.length ? DATA : [{ region: '', code: '', symbol: '', position: 'prefix', enabled: 1, is_default: 1 }];
                                list.forEach(function (c) { rows.insertAdjacentHTML('beforeend', rowHtml(c)); });
                            }
                            function serialize() {
                                var out = [];
                                rows.querySelectorAll('.cm-row').forEach(function (r) {
                                    var code = r.querySelector('.cm-code').value.trim();
                                    var region = r.querySelector('.cm-region').value.trim();
                                    if (!code && !region) return;
                                    out.push({
                                        region: region,
                                        code: code.toUpperCase(),
                                        symbol: r.querySelector('.cm-symbol').value.trim(),
                                        position: r.querySelector('.cm-position').value,
                                        enabled: r.querySelector('.cm-enabled').checked ? 1 : 0,
                                        is_default: r.querySelector('.cm-default').checked ? 1 : 0
                                    });
                                });
                                return out;
                            }
                            rows.addEventListener('click', function (e) {
                                var del = e.target.closest('.cm-del');
                                if (del) { del.closest('.cm-row').remove(); }
                            });
                            document.getElementById('addCurrencyRow').addEventListener('click', function () {
                                rows.insertAdjacentHTML('beforeend', rowHtml({ position: 'prefix', enabled: 1 }));
                            });
                            var form = hidden.closest('form');
                            if (form) {
                                form.addEventListener('submit', function () { hidden.value = JSON.stringify(serialize()); });
                            }
                            render();
                        })();
                    </script>
                </div>

                <div style="padding-top:16px; margin-top:16px; border-top:1px solid var(--border);">
                    <div style="font-weight:700; font-size:13px; margin-bottom:12px; color:var(--text);">Search engines (SEO)</div>

                    <div class="form-group">
                        <label for="f_seo_title" class="form-label">SEO title</label>
                        <input id="f_seo_title" type="text" name="seo_title" class="form-input"
                            value="<?= htmlspecialchars(setting('seo_title', '')) ?>"
                            placeholder="e.g. LaunchX - SaaS launcher">
                        <div style="font-size:11px; color:var(--text-3); margin-top:4px;">The title tag helps search
                            engines understand what your page is about.</div>
                    </div>

                    <div class="form-group">
                        <label for="f_seo_description" class="form-label">SEO description</label>
                        <textarea id="f_seo_description" name="seo_description" class="form-input" style="min-height:80px;"
                            placeholder="Describe your application for search results..."><?= htmlspecialchars(setting('seo_description', '')) ?></textarea>
                        <div style="font-size:11px; color:var(--text-3); margin-top:4px;">A brief summary of your site's
                            content (recommended 150-160 characters).</div>
                    </div>

                    <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
                        <div class="form-group">
                            <label for="f_og_locale" class="form-label">OG locale</label>
                            <input id="f_og_locale" type="text" name="og_locale" class="form-input"
                                value="<?= htmlspecialchars(setting('og_locale', 'en_US')) ?>"
                                placeholder="e.g. en_US, ms_MY">
                            <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Defines the locale of your
                                site for social crawlers.</div>
                        </div>
                        <div class="form-group">
                            <label for="f_og_logo" class="form-label">Social sharing logo (OG logo)</label>
                            <input id="f_og_logo" type="file" name="og_logo" class="form-input"
                                accept="image/png,image/jpeg,image/webp">
                            <?php if (setting('og_logo_path')): ?>
                                <div style="font-size:11px; color:var(--success); margin-top:6px;">
                                    <i class="fas fa-check-circle"></i> Custom OG logo uploaded.
                                </div>
                            <?php else: ?>
                                <div style="font-size:11px; color:var(--text-3); margin-top:6px;">Defaults to your favicon
                                    if not set.</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="og-input">Social sharing banner (OG image)</label>
                        <div style="margin-bottom: 16px;">
                            <div
                                style="width: 100%; max-width: 400px; aspect-ratio: 1200/630; border-radius: 12px; background: var(--surface-2); border: 2px dashed var(--border); display: flex; align-items: center; justify-content: center; overflow: hidden; position: relative;">
                                <?php
                                $currentOG = setting('app_sharing_banner', 'assets/og_banner.webp');
                                $hasOG = !empty($currentOG) && file_exists(ROOT_PATH . '/public/' . $currentOG);
                                ?>
                                <img id="og-preview" alt="Current sharing banner" src="<?= preview_url($currentOG) ?>"
                                    style="width: 100%; height: 100%; object-fit: cover; <?= $hasOG ? '' : 'display:none;' ?>">
                                <?php if ($hasOG): ?>
                                    <div id="og-view-full" style="position: absolute; bottom: 8px; right: 8px;">
                                        <a href="<?= htmlspecialchars(url($currentOG)) ?>" target="_blank" class="btn btn-ghost"
                                            style="padding: 4px 8px; font-size: 10px; height: auto; background: rgba(0,0,0,0.7); color: white; border: none; backdrop-filter: blur(4px);">
                                            View full size
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <div id="og-placeholder" style="text-align: center; color: var(--text-3);">
                                        <i class="fas fa-photo-film" style="font-size: 32px; margin-bottom: 8px;"></i>
                                        <div style="font-size: 12px; font-weight: 500;">No banner uploaded</div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <input type="file" name="sharing_banner" id="og-input" class="form-input"
                            accept="image/png,image/jpeg,image/webp"
                            onchange="previewImage(this, 'og-preview', 'og-placeholder', 'og-view-full')">
                        <div style="font-size:11px; color:var(--text-3); margin-top:8px;">Recommended size: 1200x630px.
                            Used for Facebook, Twitter, LinkedIn, and WhatsApp shares.</div>
                    </div>
                </div>
                <div
                    style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save identity
                        settings</button>
                </div>
            </div>
        </div>
    </form>

    <!-- Billing & SaaS Model Settings -->
    <form method="POST" data-section="billing_settings">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="billing_settings">
        <div class="card">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title">Billing and SaaS</div>
                    <div class="card-sub" style="font-size: 11px; margin-top: 2px;">Turn payment features and SaaS
                        features on or off.</div>
                </div>
                <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
            </div>
            <div class="card-body">
                <div class="form-group"
                    style="background: var(--surface-2); padding: 16px; border-radius: 12px; border: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; margin-bottom: 0;">
                    <div>
                        <div style="font-weight: 700; font-size: 14px; color: var(--text);">Enable paid features (SaaS
                            model)</div>
                        <div style="font-size: 11px; color: var(--text-3); margin-top: 4px; max-width: 550px;">
                            Toggle off to run the application as a completely free/plain system. This hides all
                            checkout, subscription, transactions, payouts, and commissions features, and automatically
                            grants all authenticated users premium access.
                        </div>
                    </div>
                    <label class="switch"
                        style="position:relative; display:inline-block; width:44px; height:24px; flex-shrink: 0;">
                        <input type="hidden" name="billing_enabled" value="0">
                        <input aria-label="Enable paid features (SaaS model)" type="checkbox" name="billing_enabled" value="1" <?= setting('billing_enabled', '1') === '1' ? 'checked' : '' ?> style="opacity:0; width:0; height:0;">
                        <span class="slider"></span>
                    </label>
                </div>
                <div
                    style="margin-top: 20px; padding-top: 15px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save SaaS
                        settings</button>
                </div>
            </div>
        </div>
    </form>



    <!-- Meta Pixel & Audience Settings -->
    <form method="POST" data-section="pixels">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="pixels">
        <div class="card">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title">Pixels and ad audiences</div>
                    <div class="card-sub" style="font-size: 11px; margin-top: 2px;">Set up Google Tag Manager, and TikTok
                        and Meta pixels with their conversions APIs.</div>
                </div>
                <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
            </div>
            <div class="card-body">

                <!-- Global Settings -->
                <div class="form-group"
                    style="margin-bottom: 24px; padding-bottom: 24px; border-bottom: 1px solid var(--border);">
                    <label for="f_meta_domain_verification" class="form-label" style="font-weight: 700; display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-globe" style="color: var(--text-3);"></i> Meta domain verification
                    </label>
                    <input id="f_meta_domain_verification" type="text" name="meta_domain_verification" class="form-input"
                        value="<?= htmlspecialchars(setting('meta_domain_verification', '')) ?>"
                        placeholder="e.g. toix410hhros4mdjqyxch1sn3cpu74">
                    <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">Renders the
                        <code>facebook-domain-verification</code> meta tag across the entire site. Paste just the
                        verification code <em>or</em> the whole <code>&lt;meta&gt;</code> tag — we'll extract the code automatically.
                    </div>
                </div>

                <!-- Consent: the pixels and scripts below load only after the visitor's yes -->
                <div class="form-group"
                    style="margin-bottom: 24px; padding-bottom: 24px; border-bottom: 1px solid var(--border);">
                    <label class="form-label" for="setConsentMode" style="font-weight: 700; display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-cookie-bite" style="color: var(--text-3);"></i> Ask visitors first
                    </label>
                    <select id="setConsentMode" name="consent_mode" class="form-input" style="max-width: 520px;">
                        <?php $cm = setting('consent_mode', 'eu'); ?>
                        <option value="eu" <?= $cm === 'eu' ? 'selected' : '' ?>>Visitors in the EU, EEA, UK and Switzerland (and anyone whose country isn't known)</option>
                        <option value="all" <?= $cm === 'all' ? 'selected' : '' ?>>Every visitor</option>
                        <option value="off" <?= $cm === 'off' ? 'selected' : '' ?>>Nobody: I take care of consent some other way</option>
                    </select>
                    <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">The pixels and scripts below, and a
                        store page's own, load only after the visitor accepts the cookie banner. Their answer also decides
                        whether purchases are sent to Meta and TikTok from the server. A visitor's country comes from
                        Cloudflare; without it, everyone is asked.</div>
                </div>

                <!-- 1. Cold Audience -->
                <div class="card"
                    style="margin-bottom: 24px; border: 1px solid rgba(59, 130, 246, 0.1); background: rgba(59, 130, 246, 0.03);">
                    <div class="card-header" data-acc>
                        <div
                            style="font-weight: 700; font-size: 15px; color: var(--info); display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-user-plus" aria-hidden="true"></i> 1. New visitors (tracked on the home page)
                        </div>
                        <i class="fas fa-chevron-down chevron-icon"></i>
                    </div>
                    <div class="card-body" style="padding: 20px; background: var(--surface);">
                        <!-- Compact Meta Section -->
                        <div class="pixel-row">
                            <div class="pixel-row-label">Meta</div>
                            <div style="flex: 1;"><input type="text" name="meta_pixel_id_cold" aria-label="Meta pixel ID, new visitors" class="form-input"
                                    style="height: 32px; font-size: 12px;"
                                    value="<?= htmlspecialchars(setting('meta_pixel_id_cold', '')) ?>"
                                    placeholder="Pixel ID"></div>
                            <div style="flex: 1;"><input type="text" name="meta_test_event_cold" aria-label="Meta test event code, new visitors" class="form-input"
                                    style="height: 32px; font-size: 12px;"
                                    value="<?= htmlspecialchars(setting('meta_test_event_cold', '')) ?>"
                                    placeholder="Test event code"></div>
                            <div style="flex: 2;"><input type="text" name="meta_capi_token_cold" aria-label="Meta Conversions API access token, new visitors" class="form-input"
                                    style="height: 32px; font-size: 12px; font-family: monospace;"
                                    value="<?= htmlspecialchars(setting('meta_capi_token_cold', '')) ?>"
                                    placeholder="Conversions API access token"></div>
                        </div>

                        <!-- Meta Tracking Info -->
                        <div
                            style="margin-bottom: 16px; display: flex; gap: 20px; font-size: 10px; padding: 6px 12px; background: var(--surface); border: 1px solid var(--border); border-radius: 6px;">
                            <div><span
                                    style="color: var(--text-2); font-weight: 700; margin-right: 4px;">Events:</span><span
                                    style="color: var(--info); font-weight: 600;">PageView</span></div>
                            <div><span
                                    style="color: var(--text-2); font-weight: 700; margin-right: 4px;">Matching:</span><span
                                    style="color: var(--text-2); font-weight: 600;">Anonymous</span></div>
                        </div>

                        <!-- Compact TikTok Section -->
                        <div class="pixel-row">
                            <div class="pixel-row-label">TikTok</div>
                            <div style="flex: 1;"><input type="text" name="tiktok_pixel_id_cold" aria-label="TikTok pixel ID, new visitors" class="form-input"
                                    style="height: 32px; font-size: 12px;"
                                    value="<?= htmlspecialchars(setting('tiktok_pixel_id_cold', '')) ?>"
                                    placeholder="Pixel ID"></div>
                            <div style="flex: 1;"><input type="text" name="tiktok_test_event_cold" aria-label="TikTok test event code, new visitors" class="form-input"
                                    style="height: 32px; font-size: 12px;"
                                    value="<?= htmlspecialchars(setting('tiktok_test_event_cold', '')) ?>"
                                    placeholder="Test event code"></div>
                            <div style="flex: 2;"><input type="text" name="tiktok_access_token_cold" aria-label="TikTok Events API access token, new visitors" class="form-input"
                                    style="height: 32px; font-size: 12px; font-family: monospace;"
                                    value="<?= htmlspecialchars(setting('tiktok_access_token_cold', '')) ?>"
                                    placeholder="Events API access token"></div>
                        </div>

                        <!-- TikTok Tracking Info -->
                        <div
                            style="margin-bottom: 16px; display: flex; gap: 20px; font-size: 10px; padding: 6px 12px; background: var(--surface); border: 1px solid var(--border); border-radius: 6px;">
                            <div><span
                                    style="color: var(--text-2); font-weight: 700; margin-right: 4px;">Events:</span><span
                                    style="color: var(--info); font-weight: 600;">Page</span></div>
                            <div><span
                                    style="color: var(--text-2); font-weight: 700; margin-right: 4px;">Matching:</span><span
                                    style="color: var(--text-2); font-weight: 600;">Anonymous</span></div>
                        </div>

                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="f_custom_script_cold" class="form-label"
                                style="font-size: 11px; font-weight: 700; color: var(--text-2);"><i
                                    class="fas fa-code"></i> Google Tag Manager or custom script</label>
                            <textarea name="custom_script_cold" id="f_custom_script_cold" class="form-input"
                                style="min-height: 80px; font-family: monospace; font-size: 11px; background: var(--surface);"
                                placeholder="<!-- Paste GTM or other scripts here -->"><?= htmlspecialchars(setting('custom_script_cold', '')) ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- 2. Registered Audience -->
                <div class="card"
                    style="margin-bottom: 24px; border: 1px solid rgba(245, 158, 11, 0.1); background: rgba(245, 158, 11, 0.03);">
                    <div class="card-header" data-acc>
                        <div
                            style="font-weight: 700; font-size: 15px; color: var(--warning); display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-user-tag" aria-hidden="true"></i> 2. Signed-up users (tracked on the dashboard)
                        </div>
                        <i class="fas fa-chevron-down chevron-icon"></i>
                    </div>
                    <div class="card-body" style="padding: 20px; background: var(--surface);">
                        <!-- Compact Meta Section -->
                        <div class="pixel-row">
                            <div class="pixel-row-label">Meta</div>
                            <div style="flex: 1;"><input type="text" name="meta_pixel_id_registered" aria-label="Meta pixel ID, signed-up users" class="form-input"
                                    style="height: 32px; font-size: 12px;"
                                    value="<?= htmlspecialchars(setting('meta_pixel_id_registered', '')) ?>"
                                    placeholder="Pixel ID"></div>
                            <div style="flex: 1;"><input type="text" name="meta_test_event_registered" aria-label="Meta test event code, signed-up users"
                                    class="form-input" style="height: 32px; font-size: 12px;"
                                    value="<?= htmlspecialchars(setting('meta_test_event_registered', '')) ?>"
                                    placeholder="Test event code"></div>
                            <div style="flex: 2;"><input type="text" name="meta_capi_token_registered" aria-label="Meta Conversions API access token, signed-up users"
                                    class="form-input" style="height: 32px; font-size: 12px; font-family: monospace;"
                                    value="<?= htmlspecialchars(setting('meta_capi_token_registered', '')) ?>"
                                    placeholder="Conversions API access token"></div>
                        </div>

                        <!-- Meta Tracking Info -->
                        <div
                            style="margin-bottom: 16px; display: flex; gap: 20px; font-size: 10px; padding: 6px 12px; background: var(--surface); border: 1px solid var(--border); border-radius: 6px;">
                            <div><span
                                    style="color: var(--text-2); font-weight: 700; margin-right: 4px;">Events:</span><span
                                    style="color: var(--info); font-weight: 600;">PageView, Purchase</span></div>
                            <div><span
                                    style="color: var(--text-2); font-weight: 700; margin-right: 4px;">Matching:</span><span
                                    style="color: var(--text-2); font-weight: 600;">Email, first name</span></div>
                        </div>

                        <!-- Compact TikTok Section -->
                        <div class="pixel-row">
                            <div class="pixel-row-label">TikTok</div>
                            <div style="flex: 1;"><input type="text" name="tiktok_pixel_id_registered" aria-label="TikTok pixel ID, signed-up users"
                                    class="form-input" style="height: 32px; font-size: 12px;"
                                    value="<?= htmlspecialchars(setting('tiktok_pixel_id_registered', '')) ?>"
                                    placeholder="Pixel ID"></div>
                            <div style="flex: 1;"><input type="text" name="tiktok_test_event_registered" aria-label="TikTok test event code, signed-up users"
                                    class="form-input" style="height: 32px; font-size: 12px;"
                                    value="<?= htmlspecialchars(setting('tiktok_test_event_registered', '')) ?>"
                                    placeholder="Test event code"></div>
                            <div style="flex: 2;"><input type="text" name="tiktok_access_token_registered" aria-label="TikTok Events API access token, signed-up users"
                                    class="form-input" style="height: 32px; font-size: 12px; font-family: monospace;"
                                    value="<?= htmlspecialchars(setting('tiktok_access_token_registered', '')) ?>"
                                    placeholder="Events API access token"></div>
                        </div>

                        <!-- TikTok Tracking Info -->
                        <div
                            style="margin-bottom: 16px; display: flex; gap: 20px; font-size: 10px; padding: 6px 12px; background: var(--surface); border: 1px solid var(--border); border-radius: 6px;">
                            <div><span
                                    style="color: var(--text-2); font-weight: 700; margin-right: 4px;">Events:</span><span
                                    style="color: var(--info); font-weight: 600;">Page, PlaceAnOrder</span></div>
                            <div><span
                                    style="color: var(--text-2); font-weight: 700; margin-right: 4px;">Matching:</span><span
                                    style="color: var(--text-2); font-weight: 600;">Email, first name</span></div>
                        </div>

                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="f_custom_script_registered" class="form-label"
                                style="font-size: 11px; font-weight: 700; color: var(--text-2);"><i
                                    class="fas fa-code"></i> Google Tag Manager or custom script</label>
                            <textarea name="custom_script_registered" id="f_custom_script_registered" class="form-input"
                                style="min-height: 80px; font-family: monospace; font-size: 11px; background: var(--surface);"
                                placeholder="<!-- Paste GTM or other scripts here -->"><?= htmlspecialchars(setting('custom_script_registered', '')) ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- 3. Paid Audience -->
                <div class="card"
                    style="margin-top: 32px; border: 1px solid rgba(16, 185, 129, 0.1); background: rgba(16, 185, 129, 0.03);">
                    <div class="card-header" data-acc>
                        <div
                            style="font-weight: 700; font-size: 15px; color: var(--success); display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-user-check" aria-hidden="true"></i> 3. Paying users (tracked on the dashboard)
                        </div>
                        <div class="acc-tools">
                            <label class="switch" style="flex-shrink: 0;" onclick="event.stopPropagation()">
                                <input type="checkbox" name="meta_pixel_paid_enabled" value="1" aria-label="Use separate pixels for paying users"
                                    <?= setting('meta_pixel_paid_enabled', '0') === '1' ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                            <i class="fas fa-chevron-down chevron-icon"></i>
                        </div>
                    </div>
                    <div class="card-body" style="padding: 20px; background: var(--surface);">
                        <div
                            style="font-size: 11px; color: var(--text-3); margin-bottom: 16px; padding: 10px; background: var(--surface); border-radius: 6px; border: 1px dashed var(--border);">
                            When this is on, paying users get these pixels. When it's off or they're empty, paying users
                            get the
                            <b>Signed-up users</b> pixels.
                        </div>

                        <!-- Compact Meta Section -->
                        <div class="pixel-row">
                            <div class="pixel-row-label">Meta</div>
                            <div style="flex: 1;"><input type="text" name="meta_pixel_id_paid" aria-label="Meta pixel ID, paying users" class="form-input"
                                    style="height: 32px; font-size: 12px;"
                                    value="<?= htmlspecialchars(setting('meta_pixel_id_paid', '')) ?>"
                                    placeholder="Pixel ID"></div>
                            <div style="flex: 1;"><input type="text" name="meta_test_event_paid" aria-label="Meta test event code, paying users" class="form-input"
                                    style="height: 32px; font-size: 12px;"
                                    value="<?= htmlspecialchars(setting('meta_test_event_paid', '')) ?>"
                                    placeholder="Test event code"></div>
                            <div style="flex: 2;"><input type="text" name="meta_capi_token_paid" aria-label="Meta Conversions API access token, paying users" class="form-input"
                                    style="height: 32px; font-size: 12px; font-family: monospace;"
                                    value="<?= htmlspecialchars(setting('meta_capi_token_paid', '')) ?>"
                                    placeholder="Conversions API access token"></div>
                        </div>

                        <!-- Meta Tracking Info -->
                        <div
                            style="margin-bottom: 16px; display: flex; gap: 20px; font-size: 10px; padding: 6px 12px; background: var(--surface); border: 1px solid var(--border); border-radius: 6px;">
                            <div><span
                                    style="color: var(--text-2); font-weight: 700; margin-right: 4px;">Events:</span><span
                                    style="color: var(--info); font-weight: 600;">PageView, Purchase</span></div>
                            <div><span
                                    style="color: var(--text-2); font-weight: 700; margin-right: 4px;">Matching:</span><span
                                    style="color: var(--text-2); font-weight: 600;">Email, first name</span></div>
                        </div>

                        <!-- Compact TikTok Section -->
                        <div class="pixel-row">
                            <div class="pixel-row-label">TikTok</div>
                            <div style="flex: 1;"><input type="text" name="tiktok_pixel_id_paid" aria-label="TikTok pixel ID, paying users" class="form-input"
                                    style="height: 32px; font-size: 12px;"
                                    value="<?= htmlspecialchars(setting('tiktok_pixel_id_paid', '')) ?>"
                                    placeholder="Pixel ID"></div>
                            <div style="flex: 1;"><input type="text" name="tiktok_test_event_paid" aria-label="TikTok test event code, paying users" class="form-input"
                                    style="height: 32px; font-size: 12px;"
                                    value="<?= htmlspecialchars(setting('tiktok_test_event_paid', '')) ?>"
                                    placeholder="Test event code"></div>
                            <div style="flex: 2;"><input type="text" name="tiktok_access_token_paid" aria-label="TikTok Events API access token, paying users" class="form-input"
                                    style="height: 32px; font-size: 12px; font-family: monospace;"
                                    value="<?= htmlspecialchars(setting('tiktok_access_token_paid', '')) ?>"
                                    placeholder="Events API access token"></div>
                        </div>

                        <!-- TikTok Tracking Info -->
                        <div
                            style="margin-bottom: 16px; display: flex; gap: 20px; font-size: 10px; padding: 6px 12px; background: var(--surface); border: 1px solid var(--border); border-radius: 6px;">
                            <div><span
                                    style="color: var(--text-2); font-weight: 700; margin-right: 4px;">Events:</span><span
                                    style="color: var(--info); font-weight: 600;">Page, PlaceAnOrder</span></div>
                            <div><span
                                    style="color: var(--text-2); font-weight: 700; margin-right: 4px;">Matching:</span><span
                                    style="color: var(--text-2); font-weight: 600;">Email, first name</span></div>
                        </div>

                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="f_custom_script_paid" class="form-label"
                                style="font-size: 11px; font-weight: 700; color: var(--text-2);"><i
                                    class="fas fa-code"></i> Google Tag Manager or custom script</label>
                            <textarea name="custom_script_paid" id="f_custom_script_paid" class="form-input"
                                style="min-height: 80px; font-family: monospace; font-size: 11px; background: var(--surface);"
                                placeholder="<!-- Paste GTM or other scripts here -->"><?= htmlspecialchars(setting('custom_script_paid', '')) ?></textarea>
                        </div>
                    </div>
                </div>
                <div
                    style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save pixel
                        settings</button>
                </div>
            </div>
        </div>
    </form>

    <?php if (setting('extension_hide', '0') !== '1'): ?>
        <!-- User Extension Selectors -->
        <form method="POST" enctype="multipart/form-data" data-section="extension">
            <?php csrf_field(); ?>
            <input type="hidden" name="form_section" value="extension">
            <div class="card">
                <div class="card-header" data-acc>
                    <div>
                        <div class="card-title">Extension</div>
                        <div class="card-sub" style="font-size: 11px; margin-top: 2px;">Brand the browser extension,
                            set the version gate, and ship a new build — settings inject into the ZIP on download.</div>
                    </div>
                    <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
                </div>
                <div class="card-body">
                    <div
                        style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px solid var(--border);">
                        <div>
                            <div style="font-weight: 700; font-size: 13px; color: var(--text);">Enable the extension page and
                                download</div>
                            <div style="font-size: 11px; color: var(--text-3);">Turns the browser extension features
                                and download page on or off.</div>
                        </div>
                        <label class="switch">
                            <input type="hidden" name="extension_enabled" value="0">
                            <input aria-label="Enable the extension page and download" type="checkbox" name="extension_enabled" value="1" <?= setting('extension_enabled', '1') === '1' ? 'checked' : '' ?>>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <div class="form-group">
                        <label for="f_app_url" class="form-label">Site URL</label>
                        <input id="f_app_url" type="url" name="app_url" class="form-input"
                            value="<?= htmlspecialchars(setting('app_url', BASE_URL)) ?>"
                            placeholder="https://your-domain.com">
                        <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">
                            Base URL injected into the extension as its API endpoint. <strong>Important:</strong> if you
                            change this, users must re-download the extension.
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                        <div class="form-group">
                            <label for="f_ext_name" class="form-label">Extension name</label>
                            <input id="f_ext_name" type="text" name="ext_name" class="form-input"
                                value="<?= htmlspecialchars(setting('ext_name', setting('app_name', 'App') . ' Extension')) ?>"
                                placeholder="e.g. Acme Extension">
                        </div>
                        <div class="form-group">
                            <label for="f_ext_icon" class="form-label">Extension icon (PNG)</label>
                            <input id="f_ext_icon" type="file" name="ext_icon" class="form-input" accept="image/png">
                            <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">
                                <?php if (setting('ext_icon')): ?>
                                    <i class="fas fa-check-circle" style="color:var(--success);"></i> Custom icon set.
                                <?php else: ?>
                                    Optional 128px PNG. Overrides the bundled icon on download.
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="f_ext_description" class="form-label">Description</label>
                        <input id="f_ext_description" type="text" name="ext_description" class="form-input"
                            value="<?= htmlspecialchars(setting('ext_description', '')) ?>"
                            placeholder="Short description shown in the extension manifest.">
                    </div>

                    <div
                        style="padding: 20px; background: var(--surface-2); border-radius: 12px; border: 1px solid var(--border); margin-bottom: 24px;">
                        <div
                            style="font-weight: 700; font-size: 14px; margin-bottom: 16px; color: var(--text); display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-file-export" style="color: var(--accent-ink);"></i> Distribution
                        </div>

                        <div class="form-group">
                            <label for="f_ext_zip" class="form-label">Upload a new extension build (.zip)</label>
                            <input id="f_ext_zip" type="file" name="ext_zip" class="form-input" accept=".zip">
                            <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">
                                Uploading a new ZIP extracts over <code>/extensions/ext-app/</code> — ship a new build
                                without a redeploy.
                                <?php if (setting('ext_last_upload_file')): ?>
                                    <div style="margin-top: 4px; color: var(--success);">
                                        <i class="fas fa-check-circle"></i> Last uploaded:
                                        <strong><?= htmlspecialchars(setting('ext_last_upload_file')) ?></strong>
                                        (<?= htmlspecialchars((string) setting('ext_last_upload_time')) ?>)
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                            <div class="form-group">
                                <label for="f_ext_version" class="form-label">Latest version</label>
                                <input id="f_ext_version" type="text" name="ext_version" class="form-input"
                                    value="<?= htmlspecialchars(setting('ext_version', '1.0.0')) ?>"
                                    placeholder="e.g. 1.2.3">
                                <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">
                                    Stamped into the manifest on download.
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="f_ext_min_version" class="form-label">Minimum version</label>
                                <input id="f_ext_min_version" type="text" name="ext_min_version" class="form-input"
                                    value="<?= htmlspecialchars(setting('ext_min_version', '1.0.0')) ?>"
                                    placeholder="e.g. 1.0.0">
                                <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">
                                    Installs below this are blocked until updated.
                                </div>
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="f_ext_last_updated" class="form-label">Last updated</label>
                                <input id="f_ext_last_updated" type="text" name="ext_last_updated" class="form-input"
                                    value="<?= htmlspecialchars(setting('ext_last_updated', date('d M Y'))) ?>"
                                    placeholder="e.g. 15 May 2026">
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="f_ext_mirror_link" class="form-label">Mirror download link</label>
                                <input id="f_ext_mirror_link" type="url" name="ext_mirror_link" class="form-input"
                                    value="<?= htmlspecialchars(setting('ext_mirror_link', '')) ?>"
                                    placeholder="https://drive.google.com/...">
                            </div>
                        </div>
                    </div>
                    <div
                        style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                        <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save extension settings</button>
                    </div>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <?php if (setting('billing_enabled', '1') === '1'): ?>
        <!-- Pricing Model Configuration -->
        <form method="POST" data-section="pricing">
            <?php csrf_field(); ?>
            <input type="hidden" name="form_section" value="pricing">
            <div class="card">
                <div class="card-header" data-acc>
                    <div>
                        <div class="card-title">Pricing</div>
                        <div class="card-sub" style="font-size: 11px; margin-top: 2px;">Choose how your subscription plans
                            are structured.</div>
                    </div>
                    <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <label for="pricingModelSelect" class="form-label" style="font-weight: 700;">Pricing model</label>
                        <select name="pricing_model" class="form-input" id="pricingModelSelect">
                            <option value="flexible" <?= setting('pricing_model', 'flexible') === 'flexible' ? 'selected' : '' ?>>Flexible daily pricing (daily rate x days)</option>
                            <option value="fixed" <?= setting('pricing_model') === 'fixed' ? 'selected' : '' ?>>Fixed
                                subscription plans (e.g. Bronze, Silver, Gold)</option>
                        </select>
                        <div style="font-size: 12px; color: var(--text-3); margin-top: 8px;">
                            <strong>Flexible:</strong> users choose a number of days and pay the daily rate for
                            each.<br>
                            <strong>Fixed:</strong> users pick one of your plans, each with its own features and
                            length.
                        </div>
                    </div>

                    <div id="flexiblePricingConfig"
                        style="margin-top:20px; padding:20px; border-radius:12px; border: 1px solid var(--border); background: var(--surface-2); <?= setting('pricing_model', 'flexible') === 'flexible' ? 'display:block;' : 'display:none;' ?>">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="f_daily_price" class="form-label" style="font-weight: 700;">Price per day
                                (<?= htmlspecialchars(global_currency()['symbol']) ?>)</label>
                            <div style="display: flex; align-items: center; gap: 12px;">
                                <div
                                    style="background: var(--surface); border: 1px solid var(--border); padding: 0 12px; height: 38px; border-radius: 8px; display: flex; align-items: center; font-weight: 800; color: var(--text-3); font-size: 14px;">
                                    <?= htmlspecialchars(global_currency()['symbol']) ?>
                                </div>
                                <input id="f_daily_price" type="number" name="daily_price" class="form-input"
                                    value="<?= htmlspecialchars(setting('daily_price', '1.00')) ?>" step="<?= currency_step(global_currency()['code']) ?>" min="0"
                                    style="max-width: 150px; height: 38px;">
                            </div>
                            <div style="font-size: 11px; color: var(--text-3); margin-top: 10px; line-height: 1.5;">
                                Users choose between 3 and 365 days. The total is this price times the days, less any
                                duration discount.
                            </div>
                        </div>
                    </div>

                    <div id="fixedPlansConfigAlert"
                        style="margin-top:20px; padding:20px; border-radius:12px; border: 1px solid var(--border); background: var(--surface-2); <?= setting('pricing_model') === 'fixed' ? 'display:block;' : 'display:none;' ?>">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                            <div
                                style="width: 40px; height: 40px; border-radius: 10px; background: var(--accent-soft); color: var(--accent-ink); display: flex; align-items: center; justify-content: center; font-size: 18px;">
                                <i class="fas fa-layer-group"></i>
                            </div>
                            <div>
                                <div style="font-weight:700; color: var(--text);">Fixed plans are on</div>
                                <div style="font-size: 12px; color: var(--text-3);">Manage your subscription
                                    plans.</div>
                            </div>
                        </div>
                        <div style="font-size: 13px; color: var(--text-2); margin-bottom: 16px; line-height: 1.5;">You're
                            using <strong>fixed plans</strong>. You can create plans (e.g. Monthly,
                            Yearly), each with its own features.</div>
                        <a href="<?= url('admin/plans') ?>" class="btn btn-primary"
                            style="text-decoration:none; display:inline-flex; align-items: center; gap: 8px; font-size:13px; padding: 10px 20px;"><i
                                class="fas fa-external-link-alt" style="font-size: 11px;"></i> Go to plans</a>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-top: 24px;">
                        <div class="form-group" style="margin: 0;" id="trialDaysField">
                            <label for="f_trial_days" class="form-label" style="font-weight: 700;">Free trial for pay as you go (days)</label>
                            <input id="f_trial_days" type="number" name="trial_days" class="form-input" min="0" max="365" value="<?= (int) setting('trial_days', '0') ?>">
                            <div style="font-size: 12px; color: var(--text-2); margin-top: 6px;">0 for none. New members can try it free once, with no card. Fixed plans each have their own, in <b>Plans</b>.</div>
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label for="f_billing_grace_days" class="form-label" style="font-weight: 700;">Grace period after a failed renewal (days)</label>
                            <input id="f_billing_grace_days" type="number" name="billing_grace_days" class="form-input" min="0" max="60" value="<?= (int) setting('billing_grace_days', '7') ?>">
                            <div style="font-size: 12px; color: var(--text-2); margin-top: 6px;">When Stripe can't take a renewal, members keep access this long while Stripe tries again. They're emailed how to pay, and reminded before it ends. 0 to end access when the paid time does.</div>
                        </div>
                    </div>
                    <div
                        style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                        <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save pricing</button>
                    </div>
                </div>
            </div>
        </form>



        <!-- Subscription Discounts -->
        <form method="POST" data-section="discounts">
            <?php csrf_field(); ?>
            <input type="hidden" name="form_section" value="discounts">
            <div class="card" id="discountsCard"
                style="<?= setting('pricing_model', 'flexible') === 'fixed' ? 'display:none;' : '' ?>">
                <div class="card-header" data-acc>
                    <div>
                        <div class="card-title">Subscription discounts</div>
                        <div class="card-sub">Discounts for longer subscriptions.</div>
                    </div>
                    <div style="margin-left:auto;">
                        <i class="fas fa-chevron-down chevron-icon"></i>
                    </div>
                </div>
                <div class="card-body">
                    <div class="form-group"
                        style="background: var(--surface-2); padding: 12px 16px; border-radius: 10px; border: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                        <div>
                            <div style="font-weight: 700; font-size: 13px; color: var(--text);">Enable duration discounts
                            </div>
                            <div style="font-size: 11px; color: var(--text-3);">Gives an automatic discount based on
                                how long the subscription is.</div>
                        </div>
                        <label class="switch">
                            <input type="hidden" name="discount_enabled" value="0">
                            <input aria-label="Enable duration discounts" type="checkbox" name="discount_enabled" value="1" <?= setting('discount_enabled', '0') === '1' ? 'checked' : '' ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                    <div style="display:grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap:20px;">
                        <div class="form-group">
                            <label for="f_discount_30_89" class="form-label" style="font-size:12px; font-weight:700;">30 to 89 days (%)</label>
                            <input id="f_discount_30_89" type="number" name="discount_30_89" class="form-input"
                                value="<?= htmlspecialchars(setting('discount_30_89', '10')) ?>" min="0" max="100">
                        </div>
                        <div class="form-group">
                            <label for="f_discount_90_179" class="form-label" style="font-size:12px; font-weight:700;">90 to 179 days (%)</label>
                            <input id="f_discount_90_179" type="number" name="discount_90_179" class="form-input"
                                value="<?= htmlspecialchars(setting('discount_90_179', '15')) ?>" min="0" max="100">
                        </div>
                        <div class="form-group">
                            <label for="f_discount_180_364" class="form-label" style="font-size:12px; font-weight:700;">180 to 364 days (%)</label>
                            <input id="f_discount_180_364" type="number" name="discount_180_364" class="form-input"
                                value="<?= htmlspecialchars(setting('discount_180_364', '25')) ?>" min="0" max="100">
                        </div>
                        <div class="form-group">
                            <label for="f_discount_365" class="form-label" style="font-size:12px; font-weight:700;">365 days (%)</label>
                            <input id="f_discount_365" type="number" name="discount_365" class="form-input"
                                value="<?= htmlspecialchars(setting('discount_365', '35')) ?>" min="0" max="100">
                        </div>
                    </div>
                    <div style="font-size:11px; color:var(--text-3); margin-top:10px;">
                        A user who picks a number of days in one of these ranges gets that percentage off their
                        total.
                    </div>
                    <div
                        style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                        <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save discounts</button>
                    </div>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <!-- Announcement Banner -->
    <form method="POST" data-section="announcement">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="announcement">
        <div class="card">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title">Announcement banner</div>
                    <div class="card-sub">Display a scrolling notification banner on the dashboard.</div>
                </div>
                <div style="margin-left:auto;">
                    <i class="fas fa-chevron-down chevron-icon"></i>
                </div>
            </div>
            <div class="card-body">
                <div class="form-group"
                    style="background: var(--surface-2); padding: 12px 16px; border-radius: 10px; border: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                    <div>
                        <div style="font-weight: 700; font-size: 13px; color: var(--text);">Show the announcement banner
                        </div>
                        <div style="font-size: 11px; color: var(--text-3);">Shows the scrolling banner at the top
                            of the page to all users.</div>
                    </div>
                    <label class="switch">
                        <input type="hidden" name="announcement_enabled" value="0">
                        <input aria-label="Show the announcement banner" type="checkbox" name="announcement_enabled" value="1" <?= setting('announcement_enabled', '0') === '1' ? 'checked' : '' ?>>
                        <span class="slider"></span>
                    </label>
                </div>
                <div class="form-group">
                    <label for="f_announcement_text" class="form-label">Banner text</label>
                    <input id="f_announcement_text" type="text" name="announcement_text" class="form-input"
                        value="<?= htmlspecialchars(setting('announcement_text', 'Welcome to our platform! Check out the new features.')) ?>"
                        placeholder="Enter text that will scroll across the banner...">
                </div>

                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
                    <div class="form-group">
                        <label for="f_announcement_btn_text" class="form-label">Button text</label>
                        <input id="f_announcement_btn_text" type="text" name="announcement_btn_text" class="form-input"
                            value="<?= htmlspecialchars(setting('announcement_btn_text', 'Learn more')) ?>"
                            placeholder="e.g. Upgrade now">
                    </div>
                    <div class="form-group">
                        <label for="f_announcement_btn_url" class="form-label">Button link</label>
                        <input id="f_announcement_btn_url" type="text" name="announcement_btn_url" class="form-input"
                            value="<?= htmlspecialchars(setting('announcement_btn_url', '')) ?>"
                            placeholder="e.g. /subscription">
                    </div>
                </div>

                <div
                    style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:20px; margin-top: 10px; border-top: 1px solid var(--border); padding-top: 20px;">
                    <div class="form-group">
                        <label for="f_announcement_bg_color" class="form-label">Banner background</label>
                        <input id="f_announcement_bg_color" type="color" name="announcement_bg_color" class="form-input"
                            style="height:44px; padding:4px;"
                            value="<?= htmlspecialchars(setting('announcement_bg_color', '#fef9c3')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="f_announcement_text_color" class="form-label">Text color</label>
                        <input id="f_announcement_text_color" type="color" name="announcement_text_color" class="form-input"
                            style="height:44px; padding:4px;"
                            value="<?= htmlspecialchars(setting('announcement_text_color', '#854d0e')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="f_announcement_btn_color" class="form-label">Button color</label>
                        <input id="f_announcement_btn_color" type="color" name="announcement_btn_color" class="form-input"
                            style="height:44px; padding:4px;"
                            value="<?= htmlspecialchars(setting('announcement_btn_color', '#ca8a04')) ?>">
                    </div>
                </div>
                <div
                    style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save
                        announcement</button>
                </div>
            </div>
        </div>
    </form>

    <!-- Full Page Promo Banner -->
    <form method="POST" enctype="multipart/form-data" data-section="promo">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="promo">
        <div class="card">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title">Full-page promo</div>
                    <div class="card-sub">Show a full-page image popup to users visiting the dashboard.</div>
                </div>
                <div style="margin-left:auto;">
                    <i class="fas fa-chevron-down chevron-icon"></i>
                </div>
            </div>
            <div class="card-body">
                <div class="form-group"
                    style="background: var(--surface-2); padding: 12px 16px; border-radius: 10px; border: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                    <div>
                        <div style="font-weight: 700; font-size: 13px; color: var(--text);">Show the promo popup</div>
                        <div style="font-size: 11px; color: var(--text-3);">Shows a large image popup
                            to your users.</div>
                    </div>
                    <label class="switch">
                        <input type="hidden" name="promo_enabled" value="0">
                        <input aria-label="Show the promo popup" type="checkbox" name="promo_enabled" value="1" <?= setting('promo_enabled', '0') === '1' ? 'checked' : '' ?>>
                        <span class="slider"></span>
                    </label>
                </div>
                <div class="form-group">
                    <label class="form-label" for="promo-input">Promo image</label>
                    <div style="margin-bottom: 16px;">
                        <div
                            style="width: 100%; max-width: 300px; border-radius: 12px; background: var(--surface-2); border: 2px dashed var(--border); display: flex; align-items: center; justify-content: center; overflow: hidden; position: relative;">
                            <?php
                            $currentPromo = setting('promo_image');
                            $hasPromo = !empty($currentPromo) && file_exists(ROOT_PATH . '/public/' . $currentPromo);
                            ?>
                            <img id="promo-preview" alt="Current promo image" src="<?= preview_url($currentPromo ?: '') ?>"
                                style="width: 100%; height: auto; display: <?= $hasPromo ? 'block' : 'none' ?>;">

                            <?php if ($hasPromo): ?>
                                <div id="promo-view-full" style="position: absolute; bottom: 8px; right: 8px;">
                                    <a href="<?= htmlspecialchars(url($currentPromo)) ?>" target="_blank" class="btn btn-ghost"
                                        style="padding: 4px 8px; font-size: 10px; height: auto; background: rgba(0,0,0,0.7); color: white; border: none; backdrop-filter: blur(4px);">
                                        View full size
                                    </a>
                                </div>
                            <?php endif; ?>

                            <div id="promo-placeholder"
                                style="padding: 40px 20px; text-align: center; color: var(--text-3); <?= $hasPromo ? 'display:none;' : '' ?>">
                                <i class="fas fa-image" style="font-size: 32px; margin-bottom: 8px;"></i>
                                <div style="font-size: 12px; font-weight: 500;">No promo image uploaded</div>
                            </div>
                        </div>
                    </div>
                    <input type="file" name="promo_image" id="promo-input" class="form-input"
                        accept="image/png,image/jpeg,image/webp"
                        onchange="previewImage(this, 'promo-preview', 'promo-placeholder', 'promo-view-full')">
                    <div style="font-size:11px; color:var(--text-3); margin-top:8px;">Upload a high-quality vertical or
                        horizontal banner (e.g. 800x1000px).</div>
                </div>

                <div class="form-group">
                    <label for="f_promo_link" class="form-label">Link (optional)</label>
                    <input id="f_promo_link" type="text" name="promo_link" class="form-input"
                        value="<?= htmlspecialchars(setting('promo_link', '')) ?>" placeholder="e.g. /subscription">
                    <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Where users go when they click
                        the promo image.</div>
                </div>
                <div
                    style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save promo
                        settings</button>
                </div>
            </div>
        </div>
    </form>

    <?php if (setting('billing_enabled', '1') === '1'): ?>
        <!-- Payment Gateways -->
        <form method="POST" data-section="gateways">
            <?php csrf_field(); ?>
            <input type="hidden" name="form_section" value="gateways">
            <div class="card">
                <div class="card-header" data-acc>
                    <div>
                        <div class="card-title">Payment gateways</div>
                        <div class="card-sub" style="font-size: 11px; margin-top: 2px;">Configure your payment integrations.
                        </div>
                    </div>
                    <div class="acc-tools">
                        <button type="button" class="acc-action" onclick="event.stopPropagation(); openPaymentModal(this);">
                            <i class="fas fa-plus" style="font-size: 12px;" aria-hidden="true"></i> Add a payment method
                        </button>
                        <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
                    </div>
                </div>
                <div class="card-body">
                    <div
                        style="margin-bottom: 24px; padding: 16px 20px; border-radius: 8px; background: rgba(0,0,0,0.02); display: flex; justify-content: space-between; align-items: center; border: 1px dashed var(--border);">
                        <div>
                            <div
                                style="font-weight:700; font-size:14px; color:var(--text); display: flex; align-items: center; gap: 8px;">
                                <i class="fas fa-bug" style="color: var(--text-3);"></i> Payment debug mode
                            </div>
                            <div style="font-size:12px; color:var(--text-3); margin-top:4px;">Displays raw callback data on
                                the subscription page (Stripe and Bayarcash).</div>
                        </div>
                        <label class="switch" style="flex-shrink: 0;">
                            <input type="hidden" name="payment_debug" value="0">
                            <input aria-label="Payment debug mode" type="checkbox" name="payment_debug" value="1" <?= setting('payment_debug', '0') === '1' ? 'checked' : '' ?>>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Stripe Integration -->
                    <div class="card" style="margin-bottom: 24px; border: 1px solid var(--border);">
                        <div class="card-header" data-acc
                            style="background: var(--surface-2);">
                            <div>
                                <div
                                    style="font-weight:700; font-size:15px; color:var(--text); display: flex; align-items: center; gap: 8px;">
                                    <i class="fab fa-stripe" style="color: #635bff; font-size: 22px;"></i> Stripe
                                    (international)
                                </div>
                                <div style="font-size:11px; color:var(--text-3); margin-top:2px;">Cards, Apple Pay
                                    and other methods worldwide.</div>
                            </div>
                            <div class="acc-tools">
                                <label class="switch" style="flex-shrink: 0;" onclick="event.stopPropagation()">
                                    <input type="hidden" name="gateway_stripe_enabled" value="0">
                                    <input type="checkbox" name="gateway_stripe_enabled" value="1" aria-label="Turn Stripe on or off"
                                        <?= setting('gateway_stripe_enabled', '0') === '1' ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                                <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
                            </div>
                        </div>
                        <div class="card-body" style="padding: 20px; background: var(--surface);">
                            <!-- Live Credentials -->
                            <div
                                style="margin-bottom: 24px; padding: 16px; border: 1px solid var(--border); border-radius: 8px; background: rgba(0,0,0,0.02);">
                                <div
                                    style="font-weight: 700; font-size: 14px; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                                    <span style="width: 8px; height: 8px; background: #10b981; border-radius: 50%;"></span>
                                    Live credentials
                                </div>
                                <div class="form-group">
                                    <label for="f_stripe_pk_live" class="form-label">Live public key (pk_live_...)</label>
                                    <input id="f_stripe_pk_live" type="text" name="stripe_pk_live" class="form-input"
                                        value="<?= htmlspecialchars(setting('stripe_pk_live', '')) ?>" autocomplete="off">
                                </div>
                                <div class="form-group">
                                    <label for="f_stripe_sk_live" class="form-label">Live secret key (sk_live_...)</label>
                                    <input id="f_stripe_sk_live" type="password" name="stripe_sk_live" class="form-input"
                                        value="<?= htmlspecialchars(setting('stripe_sk_live', '')) ?>"
                                        autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly');">
                                </div>
                                <div class="form-group">
                                    <label for="f_stripe_webhook_secret_live" class="form-label">Live webhook secret (whsec_...)</label>
                                    <input id="f_stripe_webhook_secret_live" type="password" name="stripe_webhook_secret_live" class="form-input"
                                        value="<?= htmlspecialchars(setting('stripe_webhook_secret_live', '')) ?>"
                                        autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly');">
                                </div>
                            </div>

                            <!-- Sandbox Credentials -->
                            <div
                                style="margin-bottom: 16px; padding: 16px; border: 1px solid var(--border); border-radius: 8px; background: rgba(0,0,0,0.02);">
                                <div class="sandbox-head">
                                    <div
                                        style="font-weight: 700; font-size: 14px; display: flex; align-items: center; gap: 8px;">
                                        <span
                                            style="width: 8px; height: 8px; background: #f59e0b; border-radius: 50%;"></span>
                                        Sandbox credentials
                                    </div>
                                    <div style="display:flex; align-items:center; gap:8px; white-space:nowrap;">
                                        <span style="font-size:12px; color:var(--text-2); font-weight: 600;">Sandbox mode</span>
                                        <label class="switch" style="flex-shrink: 0;" onclick="event.stopPropagation()">
                                            <input type="hidden" name="stripe_sandbox" value="0">
                                            <input aria-label="Sandbox mode" type="checkbox" name="stripe_sandbox" value="1"
                                                <?= setting('stripe_sandbox', '1') === '1' ? 'checked' : '' ?>>
                                            <span class="slider"></span>
                                        </label>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="f_stripe_pk_test" class="form-label">Test public key (pk_test_...)</label>
                                    <input id="f_stripe_pk_test" type="text" name="stripe_pk_test" class="form-input"
                                        value="<?= htmlspecialchars(setting('stripe_pk_test', '')) ?>" autocomplete="off">
                                </div>
                                <div class="form-group">
                                    <label for="f_stripe_sk_test" class="form-label">Test secret key (sk_test_...)</label>
                                    <input id="f_stripe_sk_test" type="password" name="stripe_sk_test" class="form-input"
                                        value="<?= htmlspecialchars(setting('stripe_sk_test', '')) ?>"
                                        autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly');">
                                </div>
                                <div class="form-group">
                                    <label for="f_stripe_webhook_secret_test" class="form-label">Test webhook secret (whsec_...)</label>
                                    <input id="f_stripe_webhook_secret_test" type="password" name="stripe_webhook_secret_test" class="form-input"
                                        value="<?= htmlspecialchars(setting('stripe_webhook_secret_test', '')) ?>"
                                        autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly');">
                                </div>
                            </div>

                            <!-- Common Stripe Settings -->
                            <div class="form-group">
                                <div class="form-label">Webhook endpoint URL</div>
                                <div
                                    style="font-size:11px; color:var(--text-3); margin-top:4px; margin-bottom:8px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <code
                                        style="background: var(--surface); border: 1px solid var(--border); padding: 4px 8px; border-radius: 4px; user-select: all; font-weight: 600;"
                                        id="stripeWebhookUrl"><?= url('subscription/stripe-webhook') ?></code>
                                    <button type="button" class="btn btn-ghost"
                                        style="padding: 4px 8px; font-size: 11px; height: auto;"
                                        onclick="navigator.clipboard.writeText(document.getElementById('stripeWebhookUrl').innerText); this.innerHTML='<i class=\'fas fa-check\' style=\'color:var(--success);\'></i> Copied!'; setTimeout(() => this.innerHTML='<i class=\'fas fa-copy\'></i> Copy', 2000);">
                                        <i class="fas fa-copy"></i> Copy
                                    </button>
                                    <span style="margin-left: 8px;">(Send the events
                                        <code>checkout.session.completed</code>, <code>invoice.paid</code> (each renewal),
                                        <code>invoice.payment_failed</code> (the grace period),
                                        <code>customer.subscription.updated</code>, <code>customer.subscription.deleted</code>,
                                        <code>charge.refunded</code> and <code>charge.dispute.created</code>.)</span>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="f_stripe_methods" class="form-label">Allowed payment methods</label>
                                <input id="f_stripe_methods" type="text" name="stripe_methods" class="form-input"
                                    value="<?= htmlspecialchars(setting('stripe_methods', '')) ?>"
                                    placeholder="e.g. card,link">
                                <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Leave empty to offer the
                                    methods turned on in your Stripe dashboard for the buyer's currency (recommended). Or
                                    list Stripe payment method types, comma separated; each must work in your currencies.</div>
                            </div>

                            <div class="form-group">
                                <label for="f_stripe_portal_url" class="form-label">Stripe customer portal link <span
                                        style="font-weight:400; color:var(--text-3);">(optional)</span></label>
                                <input id="f_stripe_portal_url" type="text" name="stripe_portal_url" class="form-input"
                                    value="<?= htmlspecialchars(setting('stripe_portal_url', '')) ?>"
                                    placeholder="https://billing.stripe.com/p/login/...">
                                <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Members who paid with
                                    Stripe already get <b>Manage billing</b>, which opens their own page in Stripe's
                                    customer portal (card, invoices, cancelling). Paste the portal's login link here to show
                                    the button to everyone else too: they sign in to it with their email. Stripe Dashboard →
                                    Settings → Billing → <b>Customer portal</b>.</div>
                            </div>
                        </div>
                    </div>

                    <!-- Bayarcash Integration -->
                    <div class="card" style="border: 1px solid var(--border);">
                        <div class="card-header" data-acc
                            style="background: var(--surface-2);">
                            <div>
                                <div
                                    style="font-weight:700; font-size:15px; color:var(--text); display: flex; align-items: center; gap: 8px;">
                                    <i class="fas fa-building-columns" style="color: var(--success); font-size: 18px;"></i> Bayarcash (Malaysia, MYR)
                                </div>
                                <div style="font-size:11px; color:var(--text-3); margin-top:2px;">FPX online banking,
                                    DuitNow and e-wallets in Malaysia. Takes MYR only.</div>
                            </div>
                            <div class="acc-tools">
                                <label class="switch" style="flex-shrink: 0;" onclick="event.stopPropagation()">
                                    <input type="hidden" name="gateway_bayarcash_enabled" value="0">
                                    <input type="checkbox" name="gateway_bayarcash_enabled" value="1" aria-label="Turn Bayarcash on or off"
                                        <?= setting('gateway_bayarcash_enabled', '0') === '1' ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                                <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
                            </div>
                        </div>
                        <div class="card-body" style="padding: 20px; background: var(--surface);">
                            <!-- Live Credentials -->
                            <div
                                style="margin-bottom: 24px; padding: 16px; border: 1px solid var(--border); border-radius: 8px; background: rgba(0,0,0,0.02);">
                                <div
                                    style="font-weight: 700; font-size: 14px; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                                    <span style="width: 8px; height: 8px; background: #10b981; border-radius: 50%;"></span>
                                    Live credentials
                                </div>
                                <div class="form-group">
                                    <label for="f_bayarcash_api_token_live" class="form-label">Live API token</label>
                                    <textarea id="f_bayarcash_api_token_live" name="bayarcash_api_token_live" class="form-input"
                                        style="min-height:80px; font-family:monospace; font-size:12px;"><?= htmlspecialchars(setting('bayarcash_api_token_live', '')) ?></textarea>
                                </div>
                                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
                                    <div class="form-group">
                                        <label for="f_bayarcash_api_secret_live" class="form-label">Live API secret</label>
                                        <input id="f_bayarcash_api_secret_live" type="text" name="bayarcash_api_secret_live" class="form-input"
                                            value="<?= htmlspecialchars(setting('bayarcash_api_secret_live', '')) ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="f_bayarcash_portal_key_live" class="form-label">Live portal key</label>
                                        <input id="f_bayarcash_portal_key_live" type="text" name="bayarcash_portal_key_live" class="form-input"
                                            value="<?= htmlspecialchars(setting('bayarcash_portal_key_live', '')) ?>">
                                    </div>
                                </div>
                                <div class="form-group" style="margin-top:20px;">
                                    <label for="f_bayarcash_base_uri_live" class="form-label">Live API base URI</label>
                                    <input id="f_bayarcash_base_uri_live" type="text" name="bayarcash_base_uri_live" class="form-input"
                                        value="<?= htmlspecialchars(setting('bayarcash_base_uri_live', 'https://api.console.bayar.cash/v3/')) ?>">
                                    <div style="font-size:11px; color:var(--text-3); margin-top:6px;">Production API
                                        endpoint. Leave as default unless Bayarcash changes it; must end with
                                        <code>/v3/</code>.</div>
                                </div>
                            </div>

                            <!-- Sandbox Credentials -->
                            <div
                                style="margin-bottom: 16px; padding: 16px; border: 1px solid var(--border); border-radius: 8px; background: rgba(0,0,0,0.02);">
                                <div class="sandbox-head">
                                    <div
                                        style="font-weight: 700; font-size: 14px; display: flex; align-items: center; gap: 8px;">
                                        <span
                                            style="width: 8px; height: 8px; background: #f59e0b; border-radius: 50%;"></span>
                                        Sandbox credentials
                                    </div>
                                    <div style="display:flex; align-items:center; gap:8px; white-space:nowrap;">
                                        <span style="font-size:12px; color:var(--text-2); font-weight: 600;">Sandbox mode</span>
                                        <label class="switch" style="flex-shrink: 0;" onclick="event.stopPropagation()">
                                            <input type="hidden" name="bayarcash_sandbox" value="0">
                                            <input aria-label="Sandbox mode" type="checkbox" name="bayarcash_sandbox" value="1"
                                                <?= setting('bayarcash_sandbox', '1') === '1' ? 'checked' : '' ?>>
                                            <span class="slider"></span>
                                        </label>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="f_bayarcash_api_token_sandbox" class="form-label">Sandbox API token</label>
                                    <textarea id="f_bayarcash_api_token_sandbox" name="bayarcash_api_token_sandbox" class="form-input"
                                        style="min-height:80px; font-family:monospace; font-size:12px;"><?= htmlspecialchars(setting('bayarcash_api_token_sandbox', '')) ?></textarea>
                                </div>
                                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
                                    <div class="form-group">
                                        <label for="f_bayarcash_api_secret_sandbox" class="form-label">Sandbox API secret</label>
                                        <input id="f_bayarcash_api_secret_sandbox" type="text" name="bayarcash_api_secret_sandbox" class="form-input"
                                            value="<?= htmlspecialchars(setting('bayarcash_api_secret_sandbox', '')) ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="f_bayarcash_portal_key_sandbox" class="form-label">Sandbox portal key</label>
                                        <input id="f_bayarcash_portal_key_sandbox" type="text" name="bayarcash_portal_key_sandbox" class="form-input"
                                            value="<?= htmlspecialchars(setting('bayarcash_portal_key_sandbox', '')) ?>">
                                    </div>
                                </div>
                                <div class="form-group" style="margin-top:20px;">
                                    <label for="f_bayarcash_base_uri_sandbox" class="form-label">Sandbox API base URI</label>
                                    <input id="f_bayarcash_base_uri_sandbox" type="text" name="bayarcash_base_uri_sandbox" class="form-input"
                                        value="<?= htmlspecialchars(setting('bayarcash_base_uri_sandbox', 'https://api.console.bayarcash-sandbox.com/v3/')) ?>">
                                    <div style="font-size:11px; color:var(--text-3); margin-top:6px;">Sandbox API
                                        endpoint. Leave as default unless Bayarcash changes it; must end with
                                        <code>/v3/</code>.</div>
                                </div>
                            </div>


                            <div style="border-top:1px solid var(--border); padding-top:20px; margin-top:20px;">
                                <div class="form-label"
                                    style="font-weight: 700; margin-bottom: 16px; display: block;">Payment
                                    methods</div>
                                <div
                                    style="display:grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap:16px;">
                                    <?php
                                    $channels = [
                                        '1' => 'FPX online banking',
                                        '12' => 'Credit card',
                                        '16' => 'TNG eWallet',
                                        '18' => 'GrabPay',
                                        '21' => 'ShopeePay',
                                        '6' => 'DuitNow QR',
                                        '17' => 'Boost wallet'
                                    ];
                                    foreach ($channels as $id => $name): ?>
                                        <div
                                            style="display:flex; justify-content:space-between; align-items:center; padding: 12px; border: 1px solid var(--border); border-radius: 8px;">
                                            <div style="font-size: 13px; font-weight: 500;"><?= $name ?></div>
                                            <label class="switch"
                                                style="position:relative; display:inline-block; width:44px; height:24px;">
                                                <input type="hidden" name="bayarcash_channel_<?= $id ?>" value="0">
                                                <input aria-label="<?= htmlspecialchars($name) ?>" type="checkbox" name="bayarcash_channel_<?= $id ?>" value="1"
                                                    <?= setting("bayarcash_channel_$id", '1') === '1' ? 'checked' : '' ?>
                                                    style="opacity:0; width:0; height:0;">
                                                <span class="slider"></span>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div style="font-size:11px; color:var(--text-3); margin-top:12px;">Users see only the methods
                                    that are on. If all are off, Bayarcash shows its own
                                    defaults.</div>
                            </div>
                        </div> <!-- End Bayarcash card-body -->
                    </div> <!-- End Bayarcash card -->

                    <?php require __DIR__ . '/_payment_gateways.php'; ?>

                    <!-- Bayarcash Redemption Settings -->
                    <div class="card" style="margin-top: 24px; border: 1px solid var(--border);">
                        <div class="card-header" data-acc
                            style="background: var(--surface-2);">
                            <div>
                                <div
                                    style="font-weight:700; font-size:15px; color:var(--text); display: flex; align-items: center; gap: 8px;">
                                    <i class="fas fa-ticket-alt" style="color: var(--info); font-size: 18px;"></i> Redeem payment link purchases
                                </div>
                                <div style="font-size:11px; color:var(--text-3); margin-top:2px;">Members who paid through a
                                    Bayarcash payment link can turn its order number into lifetime access.</div>
                            </div>
                            <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
                        </div>
                        <div class="card-body" style="padding: 20px; background: var(--surface);">
                            <div class="form-group">
                                <label for="f_bayarcash_redeem_portals" class="form-label" style="font-weight: 700;">Payment link portals</label>
                                <input id="f_bayarcash_redeem_portals" type="text" name="bayarcash_redeem_portals" class="form-input"
                                    value="<?= htmlspecialchars(setting('bayarcash_redeem_portals', '')) ?>">
                                <div style="font-size:11px; color:var(--text-3); margin-top:6px;">
                                    The portal names as Bayarcash shows them, separated by commas (capitals don't matter).
                                    Only purchases from these portals can be redeemed, by the member whose email paid, once.
                                    Use portals that sell only lifetime access. Leave empty to turn redeeming off.
                                </div>
                            </div>
                        </div>
                    </div>
                    <div
                        style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                        <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save payment
                            gateways</button>
                    </div>
                </div> <!-- End card-body -->
            </div> <!-- End card -->
        </form>
    <?php endif; ?>

    <!-- Progressive Web App (PWA) -->
    <form method="POST" enctype="multipart/form-data" data-section="pwa">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="pwa">
        <div class="card">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title">Install as an app (PWA)</div>
                    <div class="card-sub">Configure how your application looks when installed on mobile or desktop.
                    </div>
                </div>
                <div style="margin-left:auto;">
                    <i class="fas fa-chevron-down chevron-icon"></i>
                </div>
            </div>
            <div class="card-body">
                <div class="form-group"
                    style="background: var(--surface-2); padding: 12px 16px; border-radius: 10px; border: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                    <div>
                        <div style="font-weight: 700; font-size: 13px; color: var(--text);">Let users install the app</div>
                        <div style="font-size: 11px; color: var(--text-3);">Users can install your site as an app
                            on their phone or computer.</div>
                    </div>
                    <label class="switch">
                        <input type="hidden" name="pwa_enabled" value="0">
                        <input aria-label="Let users install the app" type="checkbox" name="pwa_enabled" value="1" <?= setting('pwa_enabled', '0') === '1' ? 'checked' : '' ?>>
                        <span class="slider"></span>
                    </label>
                </div>
                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
                    <div class="form-group">
                        <label for="f_pwa_name" class="form-label">App name (manifest)</label>
                        <input id="f_pwa_name" type="text" name="pwa_name" class="form-input"
                            value="<?= htmlspecialchars(setting('pwa_name', 'LaunchX')) ?>" placeholder="LaunchX">
                    </div>
                    <div class="form-group">
                        <label for="f_pwa_short_name" class="form-label">Short name</label>
                        <input id="f_pwa_short_name" type="text" name="pwa_short_name" class="form-input"
                            value="<?= htmlspecialchars(setting('pwa_short_name', 'LaunchX')) ?>" placeholder="LaunchX">
                    </div>
                </div>

                <div class="form-group">
                    <label for="f_pwa_description" class="form-label">App description</label>
                    <textarea id="f_pwa_description" name="pwa_description" class="form-input" style="min-height:80px;"
                        placeholder="Describe your app for the installation prompt..."><?= htmlspecialchars(setting('pwa_description', '')) ?></textarea>
                </div>

                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
                    <div class="form-group">
                        <label for="f_pwa_theme_color" class="form-label">Theme color</label>
                        <input id="f_pwa_theme_color" type="color" name="pwa_theme_color" class="form-input" style="height:44px; padding:4px;"
                            value="<?= htmlspecialchars(setting('pwa_theme_color', '#2563eb')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="f_pwa_bg_color" class="form-label">Background color</label>
                        <input id="f_pwa_bg_color" type="color" name="pwa_bg_color" class="form-input" style="height:44px; padding:4px;"
                            value="<?= htmlspecialchars(setting('pwa_bg_color', '#ffffff')) ?>">
                    </div>
                </div>

                <div
                    style="display:grid; grid-template-columns: 1fr 1fr; gap:20px; margin-top: 16px; border-top: 1px solid var(--border); padding-top: 16px;">
                    <div class="form-group">
                        <label for="f_pwa_icon_192" class="form-label">Icon (192x192 PNG)</label>
                        <div style="display: flex; align-items: flex-start; gap: 12px;">
                            <div
                                style="width: 48px; height: 48px; border-radius: 8px; background: var(--surface-2); border: 1px dashed var(--border); display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;">
                                <?php
                                $icon192 = setting('pwa_icon_192', 'assets/icon_192.png');
                                ?>
                                <img id="pwa-192-preview" alt="Current 192 by 192 app icon" src="<?= preview_url($icon192) ?>"
                                    style="width: 100%; height: 100%; object-fit: contain;">
                            </div>
                            <input id="f_pwa_icon_192" type="file" name="pwa_icon_192" class="form-input" accept="image/png"
                                onchange="previewImage(this, 'pwa-192-preview')">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="f_pwa_icon_512" class="form-label">Icon (512x512 PNG)</label>
                        <div style="display: flex; align-items: flex-start; gap: 12px;">
                            <div
                                style="width: 48px; height: 48px; border-radius: 8px; background: var(--surface-2); border: 1px dashed var(--border); display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;">
                                <?php
                                $icon512 = setting('pwa_icon_512', 'assets/icon_512.png');
                                ?>
                                <img id="pwa-512-preview" alt="Current 512 by 512 app icon" src="<?= preview_url($icon512) ?>"
                                    style="width: 100%; height: 100%; object-fit: contain;">
                            </div>
                            <input id="f_pwa_icon_512" type="file" name="pwa_icon_512" class="form-input" accept="image/png"
                                onchange="previewImage(this, 'pwa-512-preview')">
                        </div>
                    </div>
                </div>


                <div style="margin-top: 16px; border-top: 1px solid var(--border); padding-top: 16px;">

                    <div style="font-weight:700; font-size:13px; margin-bottom:12px; color:var(--text);">App screenshots
                        (for a richer install prompt)</div>

                    <div class="form-group">
                        <label for="f_pwa_screenshot_desktop" class="form-label">Desktop screenshot (wide)</label>
                        <div style="margin-bottom: 12px;">
                            <div
                                style="width: 100%; max-width: 320px; aspect-ratio: 16/9; border-radius: 8px; background: var(--surface-2); border: 1px dashed var(--border); display: flex; align-items: center; justify-content: center; overflow: hidden;">
                                <?php
                                $ssDesktop = setting('pwa_screenshot_desktop', 'assets/ss_desktop.webp');
                                ?>
                                <img id="pwa-ss-desktop-preview" alt="Current desktop screenshot" src="<?= preview_url($ssDesktop) ?>"
                                    style="width: 100%; height: 100%; object-fit: cover;">
                            </div>
                        </div>
                        <input id="f_pwa_screenshot_desktop" type="file" name="pwa_screenshot_desktop" class="form-input"
                            accept="image/png,image/jpeg,image/webp"
                            onchange="previewImage(this, 'pwa-ss-desktop-preview')">
                        <div style="font-size:11px; color:var(--text-3); margin-top:6px;">Recommended: 1280x720px or
                            similar (16:9). Used in the install prompt on computers.</div>
                    </div>

                    <div class="form-group">
                        <label for="f_pwa_screenshot_mobile" class="form-label">Mobile screenshot (portrait)</label>
                        <div style="margin-bottom: 12px;">
                            <div
                                style="width: 180px; aspect-ratio: 9/16; border-radius: 8px; background: var(--surface-2); border: 1px dashed var(--border); display: flex; align-items: center; justify-content: center; overflow: hidden;">
                                <?php
                                $ssMobile = setting('pwa_screenshot_mobile', 'assets/ss_mobile.webp');
                                ?>
                                <img id="pwa-ss-mobile-preview" alt="Current mobile screenshot" src="<?= preview_url($ssMobile) ?>"
                                    style="width: 100%; height: 100%; object-fit: cover;">
                            </div>
                        </div>
                        <input id="f_pwa_screenshot_mobile" type="file" name="pwa_screenshot_mobile" class="form-input"
                            accept="image/png,image/jpeg,image/webp"
                            onchange="previewImage(this, 'pwa-ss-mobile-preview')">
                        <div style="font-size:11px; color:var(--text-3); margin-top:6px;">Recommended: 720x1280px or
                            similar (9:16). Used in the install prompt on phones.</div>
                    </div>
                </div>
                <div
                    style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save PWA
                        settings</button>
                </div>
            </div>
        </div>
    </form>

    <!-- Push Notifications (FCM) -->
    <form method="POST" enctype="multipart/form-data" data-section="fcm">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="fcm">
        <div class="card" style="margin-top: 24px;">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title">Push notifications (FCM)</div>
                    <div class="card-sub">Configure Firebase Cloud Messaging to send push notifications to your users.
                    </div>
                </div>
                <div class="acc-tools">
                    <button type="button" class="acc-action" onclick="event.stopPropagation(); openFcmTutorial(this);">
                        <i class="fa-solid fa-circle-info" style="font-size: 12px;" aria-hidden="true"></i> Setup guide
                    </button>
                    <i class="fas fa-chevron-down chevron-icon"></i>
                </div>
            </div>
            <div class="card-body">
                <div class="form-group"
                    style="background: var(--surface-2); padding: 12px 16px; border-radius: 10px; border: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                    <div>
                        <div style="font-weight: 700; font-size: 13px; color: var(--text);">Enable push notifications
                        </div>
                        <div style="font-size: 11px; color: var(--text-3);">Sends push notifications to your users
                            through Firebase.</div>
                    </div>
                    <label class="switch">
                        <input type="hidden" name="fcm_enabled" value="0">
                        <input aria-label="Enable push notifications" type="checkbox" name="fcm_enabled" value="1" <?= setting('fcm_enabled', '0') === '1' ? 'checked' : '' ?>>
                        <span class="slider"></span>
                    </label>
                </div>
                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
                    <div class="form-group">
                        <label for="f_fcm_service_account" class="form-label">Service account JSON (FCM v1)</label>
                        <input id="f_fcm_service_account" type="file" name="fcm_service_account" class="form-input" accept=".json">
                        <?php if (setting('fcm_service_account_path')): ?>
                            <div
                                style="font-size:11px; color:var(--success); margin-top:6px; display:flex; align-items:center; justify-content:space-between;">
                                <span><i class="fas fa-check-circle"></i> Service account key uploaded.</span>
                                <button type="button" onclick="deleteFcmJson()" class="btn btn-ghost"
                                    style="color:var(--error); padding:2px 8px; font-size:10px; height:auto; border:1px solid rgba(239, 68, 68, 0.2); background:transparent;">Delete
                                    file</button>
                            </div>
                            <input type="hidden" name="delete_fcm_json" id="delete_fcm_json" value="0">
                        <?php else: ?>
                            <div style="font-size:11px; color:var(--text-3); margin-top:6px;">Upload the JSON key from
                                Google Cloud Console.</div>
                        <?php endif; ?>

                        <script>
                            function deleteFcmJson() {
                                if (confirm('Delete the service account JSON file? Push notifications will stop working.')) {
                                    const form = document.querySelector('form[data-section="fcm"]');
                                    document.getElementById('delete_fcm_json').value = '1';
                                    form.submit();
                                }
                            }
                        </script>
                    </div>
                    <div class="form-group">
                        <label for="f_fcm_vapid_key" class="form-label">VAPID public key</label>
                        <input id="f_fcm_vapid_key" type="text" name="fcm_vapid_key" class="form-input"
                            value="<?= htmlspecialchars(setting('fcm_vapid_key', '')) ?>" placeholder="B... ">
                        <div style="font-size:11px; color:var(--text-3); margin-top:6px;">Found in Cloud Messaging > Web
                            configuration > Web Push certificates.</div>
                    </div>
                </div>


                <div style="margin-top: 16px; border-top: 1px solid var(--border); padding-top: 16px;">
                    <div style="font-weight:700; font-size:13px; margin-bottom:12px; color:var(--text);">Firebase app
                        settings</div>
                    <div class="grid grid-3">
                        <div class="form-group">
                            <label for="f_fcm_api_key" class="form-label">API key</label>
                            <input id="f_fcm_api_key" type="text" name="fcm_api_key" class="form-input"
                                value="<?= htmlspecialchars(setting('fcm_api_key', '')) ?>">
                        </div>
                        <div class="form-group">
                            <label for="f_fcm_project_id" class="form-label">Project ID</label>
                            <input id="f_fcm_project_id" type="text" name="fcm_project_id" class="form-input"
                                value="<?= htmlspecialchars(setting('fcm_project_id', '')) ?>">
                        </div>
                        <div class="form-group">
                            <label for="f_fcm_sender_id" class="form-label">Messaging sender ID</label>
                            <input id="f_fcm_sender_id" type="text" name="fcm_sender_id" class="form-input"
                                value="<?= htmlspecialchars(setting('fcm_sender_id', '')) ?>">
                        </div>
                    </div>
                    <div class="grid grid-3" style="margin-top: 12px;">
                        <div class="form-group">
                            <label for="f_fcm_auth_domain" class="form-label">Auth domain</label>
                            <input id="f_fcm_auth_domain" type="text" name="fcm_auth_domain" class="form-input"
                                value="<?= htmlspecialchars(setting('fcm_auth_domain', '')) ?>">
                        </div>
                        <div class="form-group">
                            <label for="f_fcm_storage_bucket" class="form-label">Storage bucket</label>
                            <input id="f_fcm_storage_bucket" type="text" name="fcm_storage_bucket" class="form-input"
                                value="<?= htmlspecialchars(setting('fcm_storage_bucket', '')) ?>">
                        </div>
                        <div class="form-group">
                            <label for="f_fcm_app_id" class="form-label">App ID</label>
                            <input id="f_fcm_app_id" type="text" name="fcm_app_id" class="form-input"
                                value="<?= htmlspecialchars(setting('fcm_app_id', '')) ?>">
                        </div>
                    </div>
                </div>
                <div
                    style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save notification
                        settings</button>
                </div>
            </div>
        </div>
    </form>


    <?php if (setting('billing_enabled', '1') === '1'): ?>
        <!-- Affiliate Program -->
        <form method="POST" data-section="affiliate">
            <?php csrf_field(); ?>
            <input type="hidden" name="form_section" value="affiliate">
            <div class="card">
                <div class="card-header" data-acc>
                    <div>
                        <div class="card-title">Affiliate program</div>
                        <div class="card-sub">Configure commission rates for your affiliate program.</div>
                    </div>
                    <div style="margin-left:auto;">
                        <i class="fas fa-chevron-down chevron-icon"></i>
                    </div>
                </div>
                <div class="card-body">
                    <div class="form-group"
                        style="background: var(--surface-2); padding: 12px 16px; border-radius: 10px; border: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                        <div>
                            <div style="font-weight: 700; font-size: 13px; color: var(--text);">Enable the affiliate program
                            </div>
                            <div style="font-size: 11px; color: var(--text-3);">Allow users to earn commissions by referring
                                new customers.</div>
                        </div>
                        <label class="switch">
                            <input type="hidden" name="affiliate_enabled" value="0">
                            <input aria-label="Enable the affiliate program" type="checkbox" name="affiliate_enabled" value="1" <?= setting('affiliate_enabled', '1') === '1' ? 'checked' : '' ?>
                                onchange="document.getElementById('affiliate-settings-fields').style.display = this.checked ? 'block' : 'none'">
                            <span class="slider"></span>
                        </label>
                    </div>
                    <div id="affiliate-settings-fields"
                        style="<?= setting('affiliate_enabled', '1') === '1' ? '' : 'display:none;' ?>">
                        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
                            <div class="form-group">
                                <label for="f_affiliate_rate_pro" class="form-label" style="font-weight:700;">Rate for subscribers (%)</label>
                                <input id="f_affiliate_rate_pro" type="number" name="affiliate_rate_pro" class="form-input"
                                    value="<?= htmlspecialchars(setting('affiliate_rate_pro', '30')) ?>" min="0" max="100">
                                <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Commission rate given to
                                    affiliates who have an active subscription.</div>
                            </div>
                            <div class="form-group">
                                <label for="f_affiliate_rate_free" class="form-label" style="font-weight:700;">Rate for free users (%)</label>
                                <input id="f_affiliate_rate_free" type="number" name="affiliate_rate_free" class="form-input"
                                    value="<?= htmlspecialchars(setting('affiliate_rate_free', '10')) ?>" min="0" max="100">
                                <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Commission rate given to
                                    affiliates who don't have an active subscription.</div>
                            </div>
                        </div>

                        <div
                            style="margin-top:20px; border-top:1px solid var(--border); padding-top:20px; display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
                            <div class="form-group">
                                <label for="f_affiliate_payout_day" class="form-label" style="font-weight:700;">Monthly payout day</label>
                                <div style="display:flex; align-items:center; gap:10px;">
                                    <input id="f_affiliate_payout_day" type="number" name="affiliate_payout_day" class="form-input"
                                        value="<?= htmlspecialchars(setting('affiliate_payout_day', '15')) ?>" min="1"
                                        max="31" style="max-width:120px;">
                                    <span style="font-size:13px; color:var(--text-2);">of every month</span>
                                </div>
                                <div style="font-size:11px; color:var(--text-3); margin-top:4px;">
                                    The day of the month when unpaid commissions are automatically set to 'processing'.
                                </div>
                            </div>
                            <div class="form-group">
                                <?php $minCur = default_currency(); ?>
                                <label for="f_affiliate_minimum_payout" class="form-label" style="font-weight:700;">Minimum payout (<?= htmlspecialchars($minCur['code']) ?>)</label>
                                <div style="display:flex; align-items:center; gap:10px;">
                                    <span
                                        style="font-size:13px; color:var(--text-2); font-weight: 800;"><?= htmlspecialchars($minCur['symbol']) ?></span>
                                    <input id="f_affiliate_minimum_payout" type="number" name="affiliate_minimum_payout" class="form-input"
                                        value="<?= htmlspecialchars(setting('affiliate_minimum_payout', '50')) ?>" min="0"
                                        step="<?= currency_step($minCur['code']) ?>" style="max-width:120px;">
                                </div>
                                <div style="font-size:11px; color:var(--text-3); margin-top:4px;">
                                    The minimum unpaid balance required before a payout is made.
                                </div>
                            </div>
                        </div>
                        <?php
                        // Each currency is paid on its own, so each has its own minimum
                        $otherCurrencies = [];
                        foreach (get_currency_map() as $mc) {
                            $mcCode = strtoupper((string) ($mc['code'] ?? ''));
                            if (!empty($mc['enabled']) && $mcCode !== '' && $mcCode !== strtoupper($minCur['code'])) {
                                $otherCurrencies[$mcCode] = normalize_currency($mc);
                            }
                        }
                        $savedMins = json_decode((string) setting('affiliate_minimum_payouts', ''), true) ?: [];
                        if ($otherCurrencies): ?>
                            <div class="form-group" style="margin-top:16px;">
                                <div class="form-label" style="font-weight:700;">Minimum payout in other currencies</div>
                                <div style="font-size:11px; color:var(--text-3); margin:-2px 0 10px;">
                                    Commissions are paid in the currency the customer paid in, and each currency is paid on its own.
                                    Leave a currency blank to pay any balance in it.
                                </div>
                                <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(170px, 1fr)); gap:12px;">
                                    <?php foreach ($otherCurrencies as $mcCode => $mc): ?>
                                        <label style="display:flex; align-items:center; gap:8px; font-size:13px; color:var(--text-2); font-weight:700;">
                                            <span style="min-width:36px;"><?= htmlspecialchars($mcCode) ?></span>
                                            <input type="number" name="affiliate_min_payout[<?= htmlspecialchars($mcCode) ?>]" class="form-input"
                                                value="<?= isset($savedMins[$mcCode]) ? htmlspecialchars((string) $savedMins[$mcCode]) : '' ?>"
                                                min="0" step="<?= currency_step($mcCode) ?>" placeholder="None"
                                                aria-label="Minimum payout in <?= htmlspecialchars($mcCode) ?>" style="max-width:120px;">
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div style="margin-top:20px; border-top:1px dashed var(--border); padding-top:20px;">
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:16px; margin-bottom:15px;">
                                <div>
                                    <label class="form-label" style="font-weight:700; margin-bottom:0;">Enable referral
                                        cookies</label>
                                    <div style="font-size:11px; color:var(--text-3);">Remember who referred a visitor,
                                        even after they leave the site.</div>
                                </div>
                                <label class="switch"
                                    style="position:relative; display:inline-block; width:44px; height:24px; margin-left:auto;">
                                    <input type="hidden" name="affiliate_cookies_enabled" value="0">
                                    <input aria-label="Enable referral cookies" type="checkbox" name="affiliate_cookies_enabled" value="1"
                                        <?= setting('affiliate_cookies_enabled', '1') === '1' ? 'checked' : '' ?>
                                        style="opacity:0; width:0; height:0;">
                                    <span class="slider"></span>
                                </label>
                            </div>
                            <div class="form-group">
                                <label for="f_affiliate_cookie_duration" class="form-label" style="font-weight:700;">Referral cookie duration (days)</label>
                                <div style="display:flex; align-items:center; gap:10px;">
                                    <input id="f_affiliate_cookie_duration" type="number" name="affiliate_cookie_duration" class="form-input"
                                        value="<?= htmlspecialchars(setting('affiliate_cookie_duration', '30')) ?>" min="1"
                                        max="365" style="max-width:120px;">
                                    <span style="font-size:13px; color:var(--text-2);">days</span>
                                </div>
                                <div style="font-size:11px; color:var(--text-3); margin-top:6px;">
                                    How long the referral link remains active in the visitor's browser. If they click a
                                    different referral link later, it will replace the existing one and restart the timer.
                                </div>
                            </div>
                        </div>
                    </div>
                    <div
                        style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                        <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save affiliate
                            program</button>
                    </div>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <?php if (setting('billing_enabled', '1') === '1'): ?>
        <!-- Sales Campaign -->
        <form method="POST" data-section="campaign">
            <?php csrf_field(); ?>
            <input type="hidden" name="form_section" value="campaign">
            <div class="card" style="<?= isCampaignActive() ? 'border-color: color-mix(in srgb, var(--pink) 35%, var(--border)); background: color-mix(in srgb, var(--pink) 4%, var(--surface));' : '' ?>">
                <div class="card-header" data-acc>
                    <div>
                        <div class="card-title" style="<?= isCampaignActive() ? 'color: var(--pink);' : '' ?>">
                            Sales campaign
                            <?php if (isCampaignActive()): ?>
                                <span
                                    style="font-size:10px; background:#be185d; color:#fff; padding:2px 8px; border-radius:10px; margin-left:8px;">LIVE</span>
                            <?php endif; ?>
                        </div>
                        <div class="card-sub">Schedule a sale. Its discounts replace the usual ones while it runs.</div>
                    </div>
                    <div style="margin-left:auto;">
                        <i class="fas fa-chevron-down chevron-icon"></i>
                    </div>
                </div>
                <div class="card-body">
                    <div class="form-group"
                        style="background: <?= isCampaignActive() ? 'color-mix(in srgb, var(--pink) 6%, var(--surface))' : 'var(--surface-2)' ?>; padding: 12px 16px; border-radius: 10px; border: 1px solid <?= isCampaignActive() ? 'color-mix(in srgb, var(--pink) 35%, var(--border))' : 'var(--border)' ?>; display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                        <div>
                            <div
                                style="font-weight: 700; font-size: 13px; color: <?= isCampaignActive() ? 'var(--pink)' : 'var(--text)' ?>;">
                                Turn the sale on</div>
                            <div style="font-size: 11px; color: var(--text-3);">Shows the sale banner and uses the sale
                                discounts between the start and end dates.</div>
                        </div>
                        <label class="switch">
                            <input type="hidden" name="campaign_enabled" value="0">
                            <input aria-label="Turn the sale on" type="checkbox" name="campaign_enabled" value="1" <?= setting('campaign_enabled', '0') === '1' ? 'checked' : '' ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                    <div id="fixedCampaignNote"
                        style="margin-bottom: 20px; padding: 16px; border-radius: 10px; background: color-mix(in srgb, var(--pink) 6%, var(--surface)); border: 1px dashed color-mix(in srgb, var(--pink) 35%, var(--border)); display: <?= setting('pricing_model', 'flexible') === 'fixed' ? 'flex' : 'none' ?>; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <i class="fas fa-tags" style="color: var(--pink); font-size: 18px;" aria-hidden="true"></i>
                            <span style="font-size: 13px; color: var(--text-2); font-weight: 600;">With fixed plans, each plan has
                                its own sale price.</span>
                        </div>
                        <a href="<?= url('admin/plans') ?>" class="btn"
                            style="background: #be185d; color: #fff; padding: 8px 16px; font-size: 12px; border-radius: 6px; white-space: nowrap;">
                            Set sale prices in Plans <i class="fas fa-arrow-right"
                                style="margin-left: 6px;" aria-hidden="true"></i>
                        </a>
                    </div>
                    <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px; margin-bottom:20px;">
                        <div class="form-group">
                            <label for="f_campaign_start" class="form-label">Starts</label>
                            <input id="f_campaign_start" type="datetime-local" name="campaign_start" class="form-input"
                                value="<?= htmlspecialchars(setting('campaign_start', '')) ?>">
                        </div>
                        <div class="form-group">
                            <label for="f_campaign_end" class="form-label">Ends</label>
                            <input id="f_campaign_end" type="datetime-local" name="campaign_end" class="form-input"
                                value="<?= htmlspecialchars(setting('campaign_end', '')) ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="f_campaign_text" class="form-label">Sale message</label>
                        <input id="f_campaign_text" type="text" name="campaign_text" class="form-input"
                            value="<?= htmlspecialchars(setting('campaign_text', 'Sale: up to 50% off for a limited time.')) ?>"
                            placeholder="e.g. Year-end sale: 30% off every plan.">
                    </div>

                    <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:20px; margin-top:20px;">
                        <div class="form-group">
                            <label for="f_campaign_bg_color" class="form-label">Background color</label>
                            <input id="f_campaign_bg_color" type="color" name="campaign_bg_color" class="form-input"
                                style="height:40px; padding:2px;"
                                value="<?= htmlspecialchars(setting('campaign_bg_color', '#db2777')) ?>">
                        </div>
                        <div class="form-group">
                            <label for="f_campaign_text_color" class="form-label">Text color</label>
                            <input id="f_campaign_text_color" type="color" name="campaign_text_color" class="form-input"
                                style="height:40px; padding:2px;"
                                value="<?= htmlspecialchars(setting('campaign_text_color', '#ffffff')) ?>">
                        </div>
                        <div class="form-group">
                            <label for="f_campaign_accent_color" class="form-label">Accent (badge and timer)</label>
                            <input id="f_campaign_accent_color" type="color" name="campaign_accent_color" class="form-input"
                                style="height:40px; padding:2px;"
                                value="<?= htmlspecialchars(setting('campaign_accent_color', '#ffffff')) ?>">
                        </div>
                    </div>

                    <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px; margin-top:10px;">
                        <div class="form-group">
                            <label for="f_campaign_btn_text" class="form-label">Button text (optional)</label>
                            <input id="f_campaign_btn_text" type="text" name="campaign_btn_text" class="form-input"
                                value="<?= htmlspecialchars(setting('campaign_btn_text', '')) ?>"
                                placeholder="e.g. Claim now">
                        </div>
                        <div class="form-group">
                            <label for="f_campaign_btn_url" class="form-label">Button link</label>
                            <input id="f_campaign_btn_url" type="text" name="campaign_btn_url" class="form-input"
                                value="<?= htmlspecialchars(setting('campaign_btn_url', '')) ?>"
                                placeholder="e.g. /subscription">
                        </div>
                    </div>

                    <div id="campaignDiscountsSection"
                        style="margin-top:20px; padding:15px; border:1px solid var(--border); border-radius:12px; background:var(--surface); <?= setting('pricing_model', 'flexible') === 'fixed' ? 'display:none;' : '' ?>">
                        <div class="form-label" style="display:block; margin-bottom:15px; font-weight:700;">Sale discounts
                            (these replace the usual ones)</div>
                        <div style="display:grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap:15px;">
                            <div class="form-group">
                                <label for="f_campaign_discount_30_89" class="form-label" style="font-size:11px;">30 to 89 days (%)</label>
                                <input id="f_campaign_discount_30_89" type="number" name="campaign_discount_30_89" class="form-input"
                                    value="<?= htmlspecialchars(setting('campaign_discount_30_89', '15')) ?>">
                            </div>
                            <div class="form-group">
                                <label for="f_campaign_discount_90_179" class="form-label" style="font-size:11px;">90 to 179 days (%)</label>
                                <input id="f_campaign_discount_90_179" type="number" name="campaign_discount_90_179" class="form-input"
                                    value="<?= htmlspecialchars(setting('campaign_discount_90_179', '20')) ?>">
                            </div>
                            <div class="form-group">
                                <label for="f_campaign_discount_180_364" class="form-label" style="font-size:11px;">180 to 364 days (%)</label>
                                <input id="f_campaign_discount_180_364" type="number" name="campaign_discount_180_364" class="form-input"
                                    value="<?= htmlspecialchars(setting('campaign_discount_180_364', '30')) ?>">
                            </div>
                            <div class="form-group">
                                <label for="f_campaign_discount_365" class="form-label" style="font-size:11px;">365 days (%)</label>
                                <input id="f_campaign_discount_365" type="number" name="campaign_discount_365" class="form-input"
                                    value="<?= htmlspecialchars(setting('campaign_discount_365', '40')) ?>">
                            </div>
                        </div>
                    </div>
                    <div
                        style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                        <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save campaign</button>
                    </div>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <!-- Maintenance Mode -->
    <form method="POST" data-section="maintenance">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="maintenance">
        <div class="card"
            style="<?= setting('maintenance_enabled', '0') === '1' ? 'border-color: color-mix(in srgb, var(--error) 40%, var(--border)); background: color-mix(in srgb, var(--error) 4%, var(--surface));' : '' ?>">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title"
                        style="<?= setting('maintenance_enabled', '0') === '1' ? 'color: var(--error);' : '' ?>">Maintenance
                        mode</div>
                    <div class="card-sub">Lock the platform for updates. Only admins can remain logged in.</div>
                </div>
                <div style="margin-left:auto;">
                    <i class="fas fa-chevron-down chevron-icon"></i>
                </div>
            </div>
            <div class="card-body">
                <div class="form-group"
                    style="background: <?= setting('maintenance_enabled', '0') === '1' ? 'var(--error-soft)' : 'var(--surface-2)' ?>; padding: 12px 16px; border-radius: 10px; border: 1px solid <?= setting('maintenance_enabled', '0') === '1' ? 'color-mix(in srgb, var(--error) 40%, var(--border))' : 'var(--border)' ?>; display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                    <div>
                        <div
                            style="font-weight: 700; font-size: 13px; color: <?= setting('maintenance_enabled', '0') === '1' ? 'var(--error)' : 'var(--text)' ?>;">
                            Turn maintenance mode on</div>
                        <div style="font-size: 11px; color: var(--text-3);">Closes the site to everyone but admins
                            while you work on it.</div>
                    </div>
                    <label class="switch">
                        <input type="hidden" name="maintenance_enabled" value="0">
                        <input aria-label="Turn maintenance mode on" type="checkbox" name="maintenance_enabled" value="1" <?= setting('maintenance_enabled', '0') === '1' ? 'checked' : '' ?>>
                        <span class="slider"></span>
                    </label>
                </div>
                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
                    <div class="form-group">
                        <label class="form-label" for="maintenance_until_input">Estimated completion</label>
                        <div style="display: flex;">
                            <input type="datetime-local" name="maintenance_until" id="maintenance_until_input"
                                class="form-input"
                                style="border-top-right-radius: 0; border-bottom-right-radius: 0; flex: 1;"
                                value="<?= htmlspecialchars(setting('maintenance_until', '')) ?>">
                            <button type="button" class="btn btn-ghost"
                                style="padding: 0 15px; border: 1px solid var(--border); border-left: none; border-top-left-radius: 0; border-bottom-left-radius: 0; background: var(--surface-2);"
                                onclick="document.getElementById('maintenance_until_input').value=''" aria-label="Clear the date">
                                <i class="fas fa-times" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Used for the countdown timer
                            on the maintenance page.</div>
                    </div>
                    <div class="form-group">
                        <label for="f_maintenance_secret" class="form-label">Secret sign-in path</label>
                        <div style="display:flex; gap:5px; align-items:center;">
                            <span style="font-size:12px; color:var(--text-3);">/login/</span>
                            <input id="f_maintenance_secret" type="text" name="maintenance_secret" class="form-input"
                                value="<?= htmlspecialchars(setting('maintenance_secret', 'admin-access')) ?>"
                                placeholder="e.g. secret-gate">
                        </div>
                        <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Admins sign in at this address
                            while maintenance mode is on.</div>
                    </div>
                </div>

                <?php if (setting('maintenance_enabled', '0') === '1'): ?>
                    <div
                        style="margin-top:15px; padding:12px; background:var(--error-soft); border-radius:8px; display:flex; gap:10px; align-items:center; color:var(--error); font-size:13px; font-weight:600;">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span>The site is closed to everyone but admins.</span>
                    </div>
                <?php endif; ?>

                <div style="margin-top: 32px; border-top: 1px solid var(--border); padding-top: 24px;">
                    <div style="font-weight: 700; font-size: 13px; margin-bottom: 12px; color: var(--text);">Preview the
                        system pages</div>
                    <div
                        style="display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px;">
                        <a href="<?= url('admin/preview-page/403') ?>" target="_blank" class="btn btn-ghost"
                            style="justify-content: flex-start; padding: 12px; height: auto; border: 1px solid var(--border);">
                            <div style="text-align: left;">
                                <div style="font-weight: 700; font-size: 16px; color: var(--error);">403</div>
                                <div style="font-size: 11px; color: var(--text-3);">Access denied</div>
                            </div>
                        </a>
                        <a href="<?= url('admin/preview-page/404') ?>" target="_blank" class="btn btn-ghost"
                            style="justify-content: flex-start; padding: 12px; height: auto; border: 1px solid var(--border);">
                            <div style="text-align: left;">
                                <div style="font-weight: 700; font-size: 16px; color: var(--warning);">404</div>
                                <div style="font-size: 11px; color: var(--text-3);">Page not found</div>
                            </div>
                        </a>
                        <a href="<?= url('admin/preview-page/419') ?>" target="_blank" class="btn btn-ghost"
                            style="justify-content: flex-start; padding: 12px; height: auto; border: 1px solid var(--border);">
                            <div style="text-align: left;">
                                <div style="font-weight: 700; font-size: 16px; color: var(--purple);">419</div>
                                <div style="font-size: 11px; color: var(--text-3);">Session expired</div>
                            </div>
                        </a>
                        <a href="<?= url('admin/preview-page/500') ?>" target="_blank" class="btn btn-ghost"
                            style="justify-content: flex-start; padding: 12px; height: auto; border: 1px solid var(--border);">
                            <div style="text-align: left;">
                                <div style="font-weight: 700; font-size: 16px; color: var(--error);">500</div>
                                <div style="font-size: 11px; color: var(--text-3);">Server error</div>
                            </div>
                        </a>
                        <a href="<?= url('admin/preview-page/maintenance') ?>" target="_blank" class="btn btn-ghost"
                            style="justify-content: flex-start; padding: 12px; height: auto; border: 1px solid var(--border);">
                            <div style="text-align: left;">
                                <div style="font-weight: 700; font-size: 16px; color: var(--purple);">Maintenance</div>
                                <div style="font-size: 11px; color: var(--text-3);">Coming soon</div>
                            </div>
                        </a>
                    </div>
                </div>

                <div
                    style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save
                        maintenance</button>
                </div>
            </div>
        </div>
    </form>

    <!-- Cloudflare Turnstile (CAPTCHA) -->
    <form method="POST" data-section="turnstile">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="turnstile">
        <div class="card">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title">Cloudflare Turnstile (CAPTCHA)</div>
                    <div class="card-sub" style="font-size: 11px; margin-top: 2px;">Protect your login and registration
                        pages from bots with Cloudflare Turnstile.</div>
                </div>
                <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
            </div>
            <div class="card-body">
                <div
                    style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px solid var(--border);">
                    <div>
                        <div style="font-weight: 700; font-size: 13px; color: var(--text);">Use it on sign-in and
                            sign-up</div>
                        <div style="font-size: 11px; color: var(--text-3);">Shows the CAPTCHA on the login and register
                            pages and verifies it on submit. Both keys below are required.</div>
                    </div>
                    <label class="switch">
                        <input type="hidden" name="turnstile_enabled" value="0">
                        <input aria-label="Use it on sign-in and sign-up" type="checkbox" name="turnstile_enabled" value="1" <?= setting('turnstile_enabled', '0') === '1' ? 'checked' : '' ?>>
                        <span class="slider"></span>
                    </label>
                </div>
                <div class="form-group">
                    <label for="f_turnstile_site_key" class="form-label">Site key</label>
                    <input id="f_turnstile_site_key" type="text" name="turnstile_site_key" class="form-input"
                        value="<?= htmlspecialchars(setting('turnstile_site_key', '')) ?>" placeholder="0x4AAAAAAA...">
                    <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">Public key rendered in the
                        widget. Cloudflare dashboard → Turnstile → your site.</div>
                </div>
                <div class="form-group">
                    <label for="f_turnstile_secret_key" class="form-label">Secret key</label>
                    <input id="f_turnstile_secret_key" type="password" name="turnstile_secret_key" class="form-input"
                        value="<?= htmlspecialchars(setting('turnstile_secret_key', '')) ?>" autocomplete="off" readonly
                        onfocus="this.removeAttribute('readonly');" placeholder="0x4AAAAAAA...">
                    <div style="font-size: 11px; color: var(--text-3); margin-top: 6px;">Private key used to verify
                        challenges server-side. Keep this secret.</div>
                </div>
                <div
                    style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save CAPTCHA
                        settings</button>
                </div>
            </div>
        </div>
    </form>

    <!-- Two-step sign-in -->
    <form method="POST" data-section="twofa">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="twofa">
        <div class="card">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title">Two-step sign-in and passkeys</div>
                    <div class="card-sub" style="font-size: 11px; margin-top: 2px;">A code from an authenticator app after
                        the password, or a passkey instead of it. Members set both up on their profile page.</div>
                </div>
                <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
            </div>
            <div class="card-body">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px;">
                    <div>
                        <div style="font-weight: 700; font-size: 13px; color: var(--text);">Require it for admins</div>
                        <div style="font-size: 11px; color: var(--text-3);">Admins without it are sent to their profile
                            page to turn it on before they can open the admin pages, and their admin API keys act as
                            write keys until they do.</div>
                    </div>
                    <label class="switch">
                        <input type="hidden" name="twofa_admins_required" value="0">
                        <input type="checkbox" name="twofa_admins_required" value="1" aria-label="Require two-step sign-in for admins" <?= setting('twofa_admins_required', '0') === '1' ? 'checked' : '' ?>>
                        <span class="slider"></span>
                    </label>
                </div>
                <?php if (setting('twofa_admins_required', '0') !== '1' && !twofa_enabled(auth())): ?>
                    <div style="font-size: 12px; color: var(--text-2); margin-top: 14px;">Turn it on for yourself first, on
                        <a href="<?= url('user/' . hash_id(auth()['id'])) ?>#two-step" style="color: var(--accent-ink); font-weight: 600;">your profile page</a>.</div>
                <?php endif; ?>
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-top: 20px; padding-top: 20px; border-top: 1px solid var(--border);">
                    <div>
                        <div style="font-weight: 700; font-size: 13px; color: var(--text);">Passkeys</div>
                        <div style="font-size: 11px; color: var(--text-3);">Members add one on their profile page, then sign in with
                            their face, fingerprint or device PIN: no password to type, and nothing a fake site can catch. A passkey
                            counts as both steps, so it doesn't ask for a code.</div>
                    </div>
                    <label class="switch">
                        <input type="hidden" name="passkeys_enabled" value="0">
                        <input type="checkbox" name="passkeys_enabled" value="1" aria-label="Let members sign in with passkeys" <?= Passkeys::enabled() ? 'checked' : '' ?>>
                        <span class="slider"></span>
                    </label>
                </div>
                <?php if (!Passkeys::siteCanUse()): ?>
                    <div style="font-size: 12px; color: var(--text-2); margin-top: 14px;">
                        <i class="fa-solid fa-circle-info" aria-hidden="true" style="color: var(--accent-ink);"></i>
                        Browsers only offer passkeys on an https address with a domain name (or on localhost), so they stay
                        hidden at <strong style="color: var(--text);"><?= htmlspecialchars(BASE_URL) ?></strong> until the site
                        has one. Then set APP_URL in config.php to it.</div>
                <?php endif; ?>
                <div
                    style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save</button>
                </div>
            </div>
        </div>
    </form>

    <!-- Social & SSO sign-in -->
    <?php require __DIR__ . '/_sso_settings.php'; ?>

    <!-- Email & SMTP -->
    <form method="POST" data-section="email">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="email">
        <div class="card">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title">Email and SMTP</div>
                    <div class="card-sub" style="font-size: 11px; margin-top: 2px;">Set up your mail server for
                        registrations and notifications.</div>
                </div>
                <i class="fas fa-chevron-down chevron-icon" style="line-height: 1;"></i>
            </div>
            <div class="card-body">
                <div
                    style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px solid var(--border);">
                    <div>
                        <div style="font-weight: 700; font-size: 13px; color: var(--text);">Skip email verification
                        </div>
                        <div style="font-size: 11px; color: var(--text-3);">When this is on, new users skip the verification
                            email and are signed in immediately after registering.</div>
                    </div>
                    <label class="switch">
                        <input type="hidden" name="disable_email_verify" value="0">
                        <input aria-label="Skip email verification" type="checkbox" name="disable_email_verify" value="1" <?= setting('disable_email_verify', '0') === '1' ? 'checked' : '' ?>>
                        <span class="slider"></span>
                    </label>
                </div>
                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label for="f_mail_mailer" class="form-label">Mailer</label>
                        <select id="f_mail_mailer" name="mail_mailer" class="form-input">
                            <option value="smtp" <?= setting('mail_mailer', 'smtp') === 'smtp' ? 'selected' : '' ?>>SMTP
                            </option>
                            <option value="mail" <?= setting('mail_mailer') === 'mail' ? 'selected' : '' ?>>PHP mail
                                (default)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="f_mail_encryption" class="form-label">Encryption</label>
                        <select id="f_mail_encryption" name="mail_encryption" class="form-input">
                            <option value="tls" <?= setting('mail_encryption', 'tls') === 'tls' ? 'selected' : '' ?>>TLS
                                (recommended)</option>
                            <option value="ssl" <?= setting('mail_encryption') === 'ssl' ? 'selected' : '' ?>>SSL</option>
                            <option value="none" <?= setting('mail_encryption') === 'none' ? 'selected' : '' ?>>None
                            </option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="f_mail_host" class="form-label">SMTP host</label>
                    <input id="f_mail_host" type="text" name="mail_host" class="form-input"
                        value="<?= htmlspecialchars(setting('mail_host', '')) ?>" placeholder="e.g. smtp.gmail.com">
                </div>

                <div style="display:grid; grid-template-columns: 1fr 2fr; gap:20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label for="f_mail_port" class="form-label">Port</label>
                        <input id="f_mail_port" type="number" name="mail_port" class="form-input"
                            value="<?= htmlspecialchars(setting('mail_port', '587')) ?>" placeholder="587">
                    </div>
                    <div class="form-group">
                        <label for="f_mail_username" class="form-label">Username</label>
                        <input id="f_mail_username" type="text" name="mail_username" class="form-input"
                            value="<?= htmlspecialchars(setting('mail_username', '')) ?>" autocomplete="off" readonly
                            onfocus="this.removeAttribute('readonly');">
                    </div>
                </div>

                <div class="form-group">
                    <label for="f_mail_password" class="form-label">Password</label>
                    <input id="f_mail_password" type="password" name="mail_password" class="form-input"
                        value="<?= htmlspecialchars(setting('mail_password', '')) ?>" autocomplete="mail-pw" readonly
                        onfocus="this.removeAttribute('readonly');">
                </div>

                <div
                    style="display:grid; grid-template-columns: 1fr 1fr; gap:20px; border-top: 1px solid var(--border); padding-top: 20px;">
                    <div class="form-group">
                        <label for="f_mail_from_address" class="form-label">From address</label>
                        <input id="f_mail_from_address" type="email" name="mail_from_address" class="form-input"
                            value="<?= htmlspecialchars(setting('mail_from_address', '')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="f_mail_from_name" class="form-label">From name</label>
                        <input id="f_mail_from_name" type="text" name="mail_from_name" class="form-input"
                            value="<?= htmlspecialchars(setting('mail_from_name', 'LaunchX')) ?>">
                    </div>
                </div>

                <!-- SMTP Tester -->
                <div
                    style="margin-top: 24px; padding: 16px; border-radius: 10px; background: var(--surface-2); border: 1px dashed var(--border);">
                    <div
                        style="font-weight: 700; font-size: 13px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-paper-plane" style="color: var(--accent-ink);"></i>
                        Send a test email
                    </div>
                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <input type="email" id="test_email_target" class="form-input" style="flex: 1;"
                            aria-label="Send a test email to" placeholder="Recipient email address">
                        <button type="button" onclick="testSMTP()" id="test_smtp_btn" class="btn btn-ghost"
                            style="background: var(--surface);">Send test</button>
                    </div>
                    <div id="smtp_test_result" style="margin-top: 10px; font-size: 12px; display: none;"></div>
                    <!-- <div
                        style="margin-top: 15px; font-size: 11px; color: var(--text-3); background: var(--surface); padding: 10px; border-radius: 8px; border: 1px solid var(--border);">
                        <strong>💡 Troubleshooting Tip:</strong><br>
                        If you get <strong>Connection refused (111)</strong> on live hosting:<br>
                        1. Try <strong>Port 465</strong> with <strong>SSL</strong> encryption.<br>
                        2. Check if <strong>SMTP Restrictions</strong> is enabled in your cPanel.<br>
                        3. Contact your hosting provider to ensure outbound SMTP ports (465/587) are open.
                    </div> -->
                </div>
                <div
                    style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save email
                        settings</button>
                </div>
            </div>
        </div>
    </form>

    <!-- Analytics & API Services -->
    <form method="POST" data-section="analytics">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="analytics">
        <div class="card">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title">Analytics and API services</div>
                    <div class="card-sub">Third-party services the app uses.</div>
                </div>
                <i class="fas fa-chevron-down chevron-icon"></i>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label for="f_ipinfo_token" class="form-label">IPinfo token (for location lookups)</label>
                    <input id="f_ipinfo_token" type="text" name="ipinfo_token" class="form-input"
                        value="<?= htmlspecialchars(setting('ipinfo_token', '')) ?>">
                    <div style="font-size:11px; color:var(--text-3); margin-top:6px; line-height: 1.5;">
                        <strong>Recommended:</strong> a token gives you higher, more reliable request
                        limits. Without one, the app uses a public API, which may be rate-limited
                        under heavy traffic.<br>
                        Sign up for free and get your token at <a href="https://ipinfo.io/dashboard/token"
                            target="_blank" style="color: var(--accent-ink);">https://ipinfo.io/dashboard/token</a>.
                    </div>
                </div>
                <div
                    style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save analytics</button>
                </div>
            </div>
        </div>
    </form>

    <!-- Legal Agreements -->
    <form method="POST" data-section="legal">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_section" value="legal">
        <div class="card">
            <div class="card-header" data-acc>
                <div>
                    <div class="card-title">Legal pages</div>
                    <div class="card-sub">Your privacy policy and terms, shown at /privacy-policy and /terms-and-conditions. Each page shows the day you last changed it.</div>
                </div>
                <i class="fas fa-chevron-down chevron-icon"></i>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <div
                        style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <label for="f_privacy_policy" class="form-label" style="margin-bottom: 0;">Privacy policy</label>
                        <a href="<?= url('privacy-policy') ?>" target="_blank" class="settings-preview-link">
                            <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Preview page
                        </a>
                    </div>
                    <textarea id="f_privacy_policy" name="privacy_policy" class="form-input"
                        style="min-height:200px; font-family: monospace; font-size: 13px; line-height: 1.6;"
                        placeholder="Enter your privacy policy content here..."><?= htmlspecialchars(setting('privacy_policy', '')) ?></textarea>
                    <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Supports plain text or HTML. This
                        content will appear on the /privacy-policy page.</div>
                </div>

                <div class="form-group" style="border-top: 1px solid var(--border); padding-top: 20px;">
                    <div
                        style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <label for="f_terms_conditions" class="form-label" style="margin-bottom: 0;">Terms and conditions</label>
                        <a href="<?= url('terms-and-conditions') ?>" target="_blank" class="settings-preview-link">
                            <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Preview page
                        </a>
                    </div>
                    <textarea id="f_terms_conditions" name="terms_conditions" class="form-input"
                        style="min-height:200px; font-family: monospace; font-size: 13px; line-height: 1.6;"
                        placeholder="Enter your terms and conditions here..."><?= htmlspecialchars(setting('terms_conditions', '')) ?></textarea>
                    <div style="font-size:11px; color:var(--text-3); margin-top:4px;">Supports plain text or HTML. This
                        content will appear on the /terms-and-conditions page.</div>
                </div>
                <div
                    style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border); text-align: right;">
                    <button type="button" class="btn btn-primary" onclick="submitSection(this)">Save legal
                        pages</button>
                </div>
            </div>
        </div>
    </form>

</div>

<script>
    // Global color selector
    window.selectColor = function (hex, target) {
        const textInput = document.getElementById('theme_color_input');
        const colorPicker = document.getElementById('color_picker');
        const preview = document.getElementById('color-preview');

        if (textInput) textInput.value = hex;
        if (colorPicker) colorPicker.value = hex;
        if (preview) preview.style.background = hex;

        document.querySelectorAll('.swatch').forEach(s => s.classList.remove('selected'));
        if (target) target.classList.add('selected');
    };

    // Global SMTP test
    window.testSMTP = function () {
        const emailInput = document.getElementById('test_email_target');
        const btn = document.getElementById('test_smtp_btn');
        const result = document.getElementById('smtp_test_result');
        const email = emailInput ? emailInput.value : '';

        if (!email) {
            alert('Please enter a recipient email address.');
            return;
        }

        btn.disabled = true;
        const originalText = btn.innerText;
        btn.innerText = 'Sending...';
        result.style.display = 'block';
        result.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Testing SMTP connection...';
        result.style.color = 'var(--text-3)';

        const formData = new FormData();
        formData.append('test_email', email);
        formData.append('_csrf', <?= json_encode($_SESSION['_csrf'] ?? '') ?>);

        const fields = [
            'mail_mailer', 'mail_host', 'mail_port', 'mail_username',
            'mail_password', 'mail_encryption', 'mail_from_address', 'mail_from_name'
        ];

        fields.forEach(f => {
            const el = document.querySelector(`[name="${f}"]`);
            if (el) formData.append(f, el.value);
        });

        fetch(<?= json_encode(url('admin/settings/test-email')) ?>, {
            method: 'POST',
            body: formData
        })
            .then(response => response.json())
            .then(data => {
                btn.disabled = false;
                btn.innerText = originalText;
                if (data.success) {
                    result.style.color = 'var(--text)';
                    result.innerHTML = '<i class="fas fa-check-circle"></i> '; result.append(document.createTextNode(data.message));
                } else {
                    result.style.color = 'var(--error)';
                    result.innerHTML = '<i class="fas fa-times-circle"></i> '; result.append(document.createTextNode(data.message));
                }
            })
            .catch(err => {
                btn.disabled = false;
                btn.innerText = originalText;
                result.style.color = 'var(--error)';
                result.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Network error or server issue.';
                console.error(err);
            });
    };

    document.addEventListener('DOMContentLoaded', function () {
        const textInput = document.getElementById('theme_color_input');
        const colorPicker = document.getElementById('color_picker');
        const preview = document.getElementById('color-preview');

        if (textInput && colorPicker && preview) {
            textInput.addEventListener('input', function () {
                const v = this.value;
                if (/^#[0-9A-Fa-f]{6}$/.test(v)) {
                    colorPicker.value = v;
                    preview.style.background = v;
                }
            });

            colorPicker.addEventListener('input', function () {
                textInput.value = this.value;
                preview.style.background = this.value;
                document.querySelectorAll('.swatch').forEach(s => s.classList.remove('selected'));
            });
        }
    });
    function previewImage(input, previewId, placeholderId, viewFullId = null) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function (e) {
                const preview = document.getElementById(previewId);
                const placeholder = document.getElementById(placeholderId);
                const viewFull = viewFullId ? document.getElementById(viewFullId) : null;

                if (preview) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                }
                if (placeholder) placeholder.style.display = 'none';
                if (viewFull) viewFull.style.display = 'none'; // Hide "View Full" for temp preview
            };
            reader.readAsDataURL(input.files[0]);
        }
    }
    // Dialogs: focus moves in on open and back to the button that opened it on close
    let settingsDialogOpener = null;
    function openSettingsDialog(id, opener) {
        settingsDialogOpener = opener || document.activeElement;
        const dlg = document.getElementById(id);
        dlg.style.display = 'flex';
        const close = dlg.querySelector('button[aria-label="Close"]');
        if (close) close.focus();
    }
    function closeSettingsDialog(id) {
        document.getElementById(id).style.display = 'none';
        if (settingsDialogOpener && settingsDialogOpener.focus) settingsDialogOpener.focus();
        settingsDialogOpener = null;
    }
    function openFcmTutorial(opener) { openSettingsDialog('fcm-tutorial-modal', opener); }
    function closeFcmTutorial() { closeSettingsDialog('fcm-tutorial-modal'); }
    function openPaymentModal(opener) { openSettingsDialog('payment-arch-modal', opener); }
    function closePaymentModal() { closeSettingsDialog('payment-arch-modal'); }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && document.getElementById('fcm-tutorial-modal').style.display === 'flex') {
            closeFcmTutorial();
        }
    });

    // Section headers: the title block opens and closes its section, by mouse or keyboard
    (function () {
        let n = 0;
        window.setSectionOpen = function (card, open) {
            card.classList.toggle('active', open);
            const head = card.querySelector(':scope > .card-header > .acc-toggle');
            if (head) head.setAttribute('aria-expanded', open ? 'true' : 'false');
        };
        document.querySelectorAll('.card-header[data-acc]').forEach(function (head) {
            const card = head.closest('.card');
            const body = card.querySelector(':scope > .card-body');
            const toggle = head.firstElementChild;
            if (!toggle || !body) return;
            n++;
            if (!body.id) body.id = 'settings-section-' + n;
            toggle.classList.add('acc-toggle');
            toggle.setAttribute('role', 'button');
            toggle.setAttribute('tabindex', '0');
            toggle.setAttribute('aria-controls', body.id);
            toggle.setAttribute('aria-expanded', card.classList.contains('active') ? 'true' : 'false');
            const title = toggle.querySelector('.card-title');
            const sub = toggle.querySelector('.card-sub');
            if (title) {
                title.id = title.id || 'settings-title-' + n;
                toggle.setAttribute('aria-labelledby', title.id);
            }
            if (sub) {
                sub.id = sub.id || 'settings-sub-' + n;
                toggle.setAttribute('aria-describedby', sub.id);
            }
            head.querySelectorAll('.chevron-icon').forEach(function (i) { i.setAttribute('aria-hidden', 'true'); });
            head.addEventListener('click', function (e) {
                if (e.target.closest('button, a, input, select, textarea, label')) return;
                setSectionOpen(card, !card.classList.contains('active'));
            });
            toggle.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    setSectionOpen(card, !card.classList.contains('active'));
                }
            });
        });
    })();
</script>

<!-- FCM Tutorial Modal -->
<div id="fcm-tutorial-modal" role="dialog" aria-modal="true" aria-labelledby="fcmGuideTitle"
    style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center; padding:20px; backdrop-filter:blur(4px);">
    <div
        style="background:var(--surface); width:100%; max-width:800px; max-height:90vh; border-radius:16px; display:flex; flex-direction:column; box-shadow:0 25px 50px -12px rgba(0,0,0,0.5); border:1px solid var(--border);">
        <div
            style="padding:24px; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between;">
            <h2 id="fcmGuideTitle" style="margin:0; font-weight:700; font-size:18px; color:var(--text);">Firebase setup guide</h2>
            <button type="button" onclick="closeFcmTutorial()" aria-label="Close"
                style="background:none; border:none; color:var(--text-2); cursor:pointer; font-size:20px; width:36px; height:36px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px;">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
        <div style="padding:32px; overflow-y:auto; line-height:1.6;">
            <!-- Step 1: Service Account -->
            <div style="margin-bottom:32px;">
                <div style="display:flex; align-items:center; gap:12px; margin-bottom:12px;">
                    <div
                        style="background:var(--accent-fill); color:white; width:24px; height:24px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:12px; font-weight:700;">
                        1</div>
                    <div style="font-weight:700; color:var(--text);">Service account JSON (FCM v1)</div>
                </div>
                <div style="color:var(--text-2); font-size:14px; padding-left:36px;">
                    1. Go to <a href="https://console.firebase.google.com/" target="_blank"
                        style="color:var(--accent-ink);">Firebase console</a>, create and open your project.<br>
                    2. Click the <b>gear icon ⚙️</b> at the top left and select <b>Service accounts</b>.<br>
                    3. Click <b>"Generate new private key"</b> at the bottom. A JSON file will be downloaded.<br>
                    4. Upload this JSON file into the "Service account JSON (FCM v1)" field.
                </div>
            </div>

            <!-- Step 2: VAPID Key -->
            <div style="margin-bottom:32px;">
                <div style="display:flex; align-items:center; gap:12px; margin-bottom:12px;">
                    <div
                        style="background:var(--accent-fill); color:white; width:24px; height:24px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:12px; font-weight:700;">
                        2</div>
                    <div style="font-weight:700; color:var(--text);">VAPID public key</div>
                </div>
                <div style="color:var(--text-2); font-size:14px; padding-left:36px;">
                    1. In Project settings, go to the <b>Cloud Messaging</b> tab.<br>
                    2. Scroll down to <b>Web configuration</b>.<br>
                    3. Under "Web Push certificates", click <b>Generate key pair</b> (or copy the existing one).<br>
                    4. Copy the long string (e.g., <i>B...</i>) into the "VAPID public key" field.
                </div>
            </div>

            <!-- Step 3: App Config -->
            <div>
                <div style="display:flex; align-items:center; gap:12px; margin-bottom:12px;">
                    <div
                        style="background:var(--accent-fill); color:white; width:24px; height:24px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:12px; font-weight:700;">
                        3</div>
                    <div style="font-weight:700; color:var(--text);">Firebase app settings (API key, project ID, etc.)
                    </div>
                </div>
                <div style="color:var(--text-2); font-size:14px; padding-left:36px;">
                    1. In Project settings, go to <b>General</b> tab.<br>
                    2. Scroll down to <b>"Your apps"</b> (if you don't have one, click the <b>Web icon &lt;/&gt;</b> to
                    create one).<br>
                    3. Fill in the app nickname, leave 'Firebase Hosting' unticked, register the app and continue to the
                    console.<br>
                    4. Scroll down to "SDK setup and configuration" and select the <b>Config</b> radio button.<br>
                    5. You will see a list of values in green like <i>apiKey</i>, <i>projectId</i>, <i>appId</i>,
                    etc.<br>
                    6. Copy each value into the matching field in these settings.
                </div>
            </div>
        </div>
        <div style="padding:20px; border-top:1px solid var(--border); text-align:right; background:var(--surface-2);">
            <button type="button" class="btn btn-primary" onclick="closeFcmTutorial()">Done</button>
        </div>
    </div>
</div>

<!-- Modular Payment Architecture Modal -->
<div id="payment-arch-modal" role="dialog" aria-modal="true" aria-labelledby="paymentBlueprintTitle"
    style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center; padding:20px; backdrop-filter:blur(4px);">
    <div
        style="background:var(--surface); width:100%; max-width:820px; max-height:90vh; border-radius:16px; display:flex; flex-direction:column; box-shadow:0 25px 50px -12px rgba(0,0,0,0.5); border:1px solid var(--border);">
        <div style="padding:20px 24px; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between;">
            <div id="paymentBlueprintTitle" style="font-weight:700; font-size:18px; color:var(--text); display:flex; align-items:center; gap:10px;">
                <i class="fas fa-wand-magic-sparkles" style="color: var(--accent-ink);"></i> Add a payment method
            </div>
            <button type="button" onclick="closePaymentModal()" aria-label="Close"
                style="background:none; border:none; color:var(--text-2); cursor:pointer; font-size:20px; width:36px; height:36px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px;">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
        <div style="padding:24px; overflow-y:auto; line-height:1.6; color:var(--text-2); font-size:14px;">
            <p style="margin:0 0 12px;">You can add any payment service that has an API, without writing the code yourself:</p>
            <ol style="margin:0 0 16px; padding-left:20px;">
                <li>Copy the blueprint below.</li>
                <li>Paste it into the AI assistant you use. In its last section, fill in the service's name and a link to its API documentation.</li>
                <li>The assistant writes one file, such as <code>PaypalGateway.php</code>. Upload it to the <code>payments</code> folder of your site, next to <code>config.php</code>.</li>
                <li>Refresh this page. The new method gets its own card here. Fill in its settings, add its notification address in the service's dashboard, and make a test payment in the service's test mode. Then turn it on.</li>
            </ol>
            <div style="margin-bottom:16px; padding:12px 14px; border-radius:8px; background:var(--warning-soft); color:var(--warning); font-size:13px;">
                <i class="fas fa-shield-halved" style="margin-right:6px;"></i>The file handles your money. If you can, have a developer read it.
                Before you turn it on, try a paid, a failed and a cancelled payment. A file that can't load is switched off on its own, and the reason shows on this page.
            </div>
            <label for="paymentBlueprintText" class="form-label">The blueprint</label>
            <textarea id="paymentBlueprintText" class="form-input" readonly rows="12" spellcheck="false"
                style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size:12px; line-height:1.5; white-space:pre-wrap; resize:vertical;"><?= htmlspecialchars(payment_blueprint()) ?></textarea>
        </div>
        <div style="padding:16px 24px; border-top:1px solid var(--border); display:flex; justify-content:flex-end; gap:10px; flex-wrap:wrap; background:var(--surface-2); border-radius:0 0 16px 16px;">
            <button type="button" class="btn btn-ghost" onclick="downloadPaymentBlueprint()"><i class="fas fa-download" style="margin-right:6px;"></i>Download .md</button>
            <button type="button" class="btn btn-primary" id="paymentBlueprintCopy" onclick="copyPaymentBlueprint()"><i class="fas fa-copy" style="margin-right:6px;"></i>Copy the blueprint</button>
        </div>
    </div>
</div>
<script>
    function copyPaymentBlueprint() {
        const text = document.getElementById('paymentBlueprintText');
        const btn = document.getElementById('paymentBlueprintCopy');
        const done = () => { btn.innerHTML = '<i class="fas fa-check" style="margin-right:6px;"></i>Copied'; };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text.value).then(done, () => { text.select(); document.execCommand('copy'); done(); });
        } else {
            text.select();
            document.execCommand('copy');
            done();
        }
    }
    function downloadPaymentBlueprint() {
        const blob = new Blob([document.getElementById('paymentBlueprintText').value], { type: 'text/markdown' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'payment-method-blueprint.md';
        document.body.appendChild(a);
        a.click();
        setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 0);
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && document.getElementById('payment-arch-modal').style.display === 'flex') {
            closePaymentModal();
        }
    });
</script>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>