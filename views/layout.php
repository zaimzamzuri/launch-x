<!DOCTYPE html>
<?php $pageLocale = current_locale(); ?>
<html lang="<?= htmlspecialchars($pageLocale) ?>" dir="<?= available_locales()[$pageLocale]['dir'] ?? 'ltr' ?>" id="html-root">

<head>
    <script>
        // Apply theme immediately to avoid flash
        (function () {
            const saved = localStorage.getItem('theme');
            if (saved === 'dark' || (!saved && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- SEO & Identity -->
    <?php
    $seoTitle = setting('seo_title');
    $appName = setting('app_name', 'LaunchX');
    $pageTitle = !empty($seoTitle) ? $seoTitle : $appName;
    $seoDesc = setting('seo_description') ?? t('Experience the next generation SaaS launcher with complete user and subscription management with {app}.', ['app' => $appName]);
    $favicon = setting('app_favicon');
    if (empty($favicon)) {
        $favicon = file_exists(ROOT_PATH . '/public/assets/favicon.webp') ? 'assets/favicon.webp' : 'assets/favicon.png';
    }
    $sharingBanner = setting('app_sharing_banner');

    $faviconPath = $favicon;
    $favExt = pathinfo($faviconPath, PATHINFO_EXTENSION);
    $favType = ($favExt === 'ico') ? 'image/x-icon' : 'image/' . ($favExt === 'svg' ? 'svg+xml' : $favExt);
    $favUrl = url($faviconPath);

    $favVersion = '1.2';
    $fullFavPath = ROOT_PATH . '/public/' . trim($faviconPath, '/');
    if (file_exists($fullFavPath)) {
        $favVersion = filemtime($fullFavPath);
    }
    ?>

    <?php
    // Per-page SEO override — store products / CMS pages pass a $seo array via view data.
    if (!empty($seo) && is_array($seo)) {
        if (!empty($seo['title'])) { $pageTitle = $seo['title'] . ' — ' . $appName; }
        if (!empty($seo['description'])) { $seoDesc = $seo['description']; }
        if (!empty($seo['og_image'])) { $sharingBanner = $seo['og_image']; }
    }
    // Pages inside the app: the page's own heading first in the tab title ("Plans · LaunchX"), so
    // tabs and history can be told apart. The home page keeps the SEO title.
    if (!empty($tabTitle)) {
        $pageTitle = $tabTitle . ' · ' . $appName;
    } elseif (empty($seo['title']) && isset($view, $content) && !str_starts_with($view, 'home/index')
        && preg_match('#<h1\b[^>]*>(.*?)</h1>#s', preg_replace('#<!--.*?-->#s', '', $content), $headingMatch)) {
        $heading = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($headingMatch[1]), ENT_QUOTES, 'UTF-8')));
        if ($heading !== '' && mb_strlen($heading) <= 80) {
            $pageTitle = $heading . ' · ' . $appName;
        }
    }
    ?>
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <meta name="description" content="<?= htmlspecialchars($seoDesc) ?>">

    <link rel="shortcut icon" href="<?= htmlspecialchars($favUrl) ?>?v=<?= (int) $favVersion ?>">
    <link rel="icon" type="<?= htmlspecialchars($favType) ?>" href="<?= htmlspecialchars($favUrl) ?>?v=<?= (int) $favVersion ?>">

    <?php if (setting('pwa_enabled', '0') === '1'): ?>
        <link rel="manifest" href="/manifest.json">
        <meta name="theme-color" content="<?= htmlspecialchars(setting('pwa_theme_color', '#2563eb')) ?>">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="<?= htmlspecialchars($appName) ?>">
        <link rel="apple-touch-icon" href="<?= url(setting('pwa_icon_192', 'assets/icon_192.png')) ?>">
    <?php endif; ?>

    <?php
    // Use BASE_URL for consistency in OG tags
    $currentPath = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    $canonicalUrl = url($currentPath);
    ?>
    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?= htmlspecialchars($canonicalUrl) ?>">
    <meta property="og:title" content="<?= htmlspecialchars($pageTitle) ?>">
    <meta property="og:description" content="<?= htmlspecialchars($seoDesc) ?>">
    <meta property="og:site_name" content="<?= htmlspecialchars($appName) ?>">
    <meta property="og:locale" content="<?= htmlspecialchars($pageLocale === default_locale() ? setting('og_locale', 'en_US') : (lang_file($pageLocale)['og'] ?? setting('og_locale', 'en_US'))) ?>">
    <meta property="og:logo" content="<?= url(setting('og_logo_path', $faviconPath)) ?>">
    <?php if ($sharingBanner): ?>
        <meta property="og:image" content="<?= htmlspecialchars(url($sharingBanner)) ?>">
        <meta property="og:image:secure_url" content="<?= htmlspecialchars(url($sharingBanner)) ?>">
        <meta property="og:image:type" content="image/jpeg">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
    <?php endif; ?>

    <!-- Twitter -->
    <meta property="twitter:card" content="summary_large_image">
    <meta property="twitter:url" content="<?= htmlspecialchars($canonicalUrl) ?>">
    <meta property="twitter:title" content="<?= htmlspecialchars($pageTitle) ?>">
    <meta property="twitter:description" content="<?= htmlspecialchars($seoDesc) ?>">
    <?php if ($sharingBanner): ?>
        <meta property="twitter:image" content="<?= htmlspecialchars(url($sharingBanner)) ?>">
    <?php endif; ?>

    <link rel="stylesheet" href="<?= htmlspecialchars(url('assets/icons.css')) ?>?v=<?= (int) @filemtime(ROOT_PATH . '/public/assets/icons.css') ?>">
    <style>
        *,
        *::before,
        *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        <?php $accent = theme_accent(); $shades = theme_accent_shades($accent); ?>
        :root {
            --font-sans: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", sans-serif, "Apple Color Emoji", "Segoe UI Emoji";
            /* The admin's theme colour, and readable versions of it (see theme_accent_shades()):
               --accent-fill behind white text, --accent-ink for text in the theme colour. */
            --accent: <?= $accent ?>;
            --accent-rgb: <?= implode(', ', array_map('hexdec', str_split(substr($accent, 1), 2))) ?>;
            --accent-fill: <?= $shades['fill'] ?>;
            --accent-ink: <?= $shades['ink_light'] ?>;
            --accent-hover: color-mix(in srgb, var(--accent-fill) 85%, black);
            --accent-soft: color-mix(in srgb, var(--accent) 12%, transparent);
            --accent-border: color-mix(in srgb, var(--accent) 30%, transparent);
            color-scheme: light;

            /* Light mode */
            --bg: #f8f9fa;
            --surface: #ffffff;
            --surface-2: #f1f3f5;
            --surface-3: #e9ecef;
            --shadow-sm: 0 1px 2px rgba(15, 23, 42, 0.06);
            --shadow-lg: 0 12px 32px rgba(15, 23, 42, 0.12);
            --border: #e5e7eb;
            /* Borders of inputs, checkboxes and switches: 3:1 against the page, so a field can be seen */
            --input-border: #8a919c;
            --text: #111827;
            --text-2: #4b5563;
            --text-3: #636b78;
            --error: #b91c1c;
            --success: #047857;
            --warning: #92400e;
            --info: #1d4ed8;
            --purple: #6d28d9;
            --pink: #be185d;
            --success-soft: rgba(16, 185, 129, 0.12);
            --error-soft: rgba(239, 68, 68, 0.12);
            --warning-soft: rgba(245, 158, 11, 0.14);
            --info-soft: rgba(59, 130, 246, 0.12);
            --nav-bg: #ffffff;
            --nav-border: #e5e7eb;
            --sidebar-bg: #fafafa;
            --sidebar-border: #e5e7eb;
            --sidebar-hover: #f1f3f5;
            --sidebar-active: var(--accent-soft);
            --sidebar-text: #374151;
        }

        .dark {
            color-scheme: dark;
            --input-border: #6b7385;
            --accent-ink: <?= $shades['ink_dark'] ?>;
            --bg: #0f1117;
            --surface: #1a1d27;
            --surface-2: #20232e;
            --surface-3: #272a36;
            --shadow-sm: 0 1px 2px rgba(0, 0, 0, 0.3);
            --shadow-lg: 0 12px 32px rgba(0, 0, 0, 0.45);
            --border: #2a2d3a;
            --text: #f1f5f9;
            --text-2: #94a3b8;
            --text-3: #8391a7;
            --error: #fecaca;
            --success: #34d399;
            --warning: #fbbf24;
            --info: #93c5fd;
            --purple: #c4b5fd;
            --pink: #f9a8d4;
            --nav-bg: #13151f;
            --nav-border: #2a2d3a;
            --sidebar-bg: #13151f;
            --sidebar-border: #2a2d3a;
            --sidebar-hover: #20232e;
            --sidebar-active: var(--accent-soft);
            --sidebar-text: #cbd5e1;
        }

        html,
        body {
            min-height: 100vh;
        }

        body {
            font-family: var(--font-sans);
            background: var(--bg);
            color: var(--text);
            font-size: 14px;
            line-height: 1.6;
            transition: background 0.2s, color 0.2s;
        }

        /* Form controls use the page's font (browsers give them their own) */
        button, input, select, textarea {
            font-family: inherit;
        }

        /* Checkboxes, radios and sliders in the theme colour */
        input, progress {
            accent-color: var(--accent-fill);
        }

        /* A link in text, with no class of its own: the theme colour, not the browser's blue */
        a:not([class]) {
            color: var(--accent-ink);
        }

        /* Keyboard focus is always visible */
        :focus-visible {
            outline: 2px solid var(--accent-ink);
            outline-offset: 2px;
        }

        /* A link to #something lands below the sticky top bar, not under it */
        [id] {
            scroll-margin-top: 72px;
        }

        /* NAV: the top bar only (pagers and pickers are <nav> too) */
        nav.app-bar {
            background: var(--nav-bg);
            border-bottom: 1px solid var(--nav-border);
            height: 56px;
            display: flex;
            align-items: center;
            padding: 0 24px;
            position: sticky;
            top: 0;
            z-index: 100;
            gap: 0;
        }

        .nav-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            font-weight: 700;
            font-size: 15px;
            color: var(--text);
            letter-spacing: -0.3px;
        }

        .nav-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--accent-fill);
            flex-shrink: 0;
            outline: 1px solid rgba(0,0,0,0.1);
        }

        .nav-right {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
            padding-left: 8px;
        }

        /* Buttons keep to one line in every language; a long app name gives way instead */
        .nav-link,
        .nav-btn {
            white-space: nowrap;
        }

        @media (max-width: 480px) {
            nav.app-bar { padding: 0 14px; }
            .nav-brand { display: block; min-width: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
            .nav-right { gap: 6px; }
            .nav-link { padding: 6px 8px; }
            .nav-btn { padding: 6px 11px; }
            .lang-pick { padding: 0 9px; }
            .lang-pick i { display: none; }
        }

        .nav-link {
            text-decoration: none;
            color: var(--text-2);
            font-size: 13px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            min-height: 32px;
            padding: 6px 12px;
            border-radius: 6px;
            transition: color 0.15s, background 0.15s;
        }

        .nav-link:hover {
            color: var(--text);
            background: var(--surface-2);
        }

        .nav-divider {
            width: 1px;
            height: 18px;
            background: var(--border);
            margin: 0 4px;
        }

        .nav-btn {
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            background: var(--accent-fill);
            color: #fff;
            border: none;
            cursor: pointer;
            transition: background 0.15s;
        }

        .nav-btn:hover {
            background: var(--accent-hover);
        }

        .nav-btn-ghost {
            background: transparent;
            color: var(--text-2);
            border: 1px solid var(--border);
        }

        .nav-btn-ghost:hover {
            background: var(--surface-2);
            color: var(--text);
        }

        /* Theme Toggle */
        .theme-toggle {
            width: 34px;
            height: 34px;
            border-radius: 7px;
            background: var(--surface-2);
            border: 1px solid var(--border);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-2);
            transition: all 0.15s;
        }

        .theme-toggle:hover {
            color: var(--text);
            background: var(--border);
        }

        /* Language menu (helpers.php locale_menu) */
        .lang-menu { margin: 0; display: inline-flex; }
        .lang-pick { position: relative; display: inline-flex; align-items: center; gap: 6px; height: 34px; padding: 0 10px; border-radius: 7px;
            background: var(--surface-2); border: 1px solid var(--border); color: var(--text-2); font-size: 12px; font-weight: 700;
            letter-spacing: .04em; cursor: pointer; transition: color .15s, background .15s; }
        .lang-pick:hover { color: var(--text); background: var(--border); }
        .lang-pick:focus-within { outline: 2px solid var(--accent); outline-offset: 2px; }
        .lang-pick i { font-size: 13px; }
        .lang-pick select { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; font-size: 16px; border: 0; }

        .icon-sun,
        .icon-moon {
            width: 15px;
            height: 15px;
        }

        .dark .icon-sun {
            display: block;
        }

        .dark .icon-moon {
            display: none;
        }

        .icon-sun {
            display: none;
        }

        .icon-moon {
            display: block;
        }

        /* AVATAR */
        .avatar {
            width: 28px;
            height: 28px;
            border-radius: 6px;
            background: var(--accent-fill);
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* LAYOUT */
        .app-shell {
            display: flex;
            min-height: calc(100vh - 56px);
        }

        /* Full-canvas page: navbar/footer are suppressed, so reclaim the full viewport height. */
        body.full-canvas .app-shell {
            min-height: 100vh;
        }

        /* SIDEBAR */
        aside {
            width: 220px;
            background: var(--sidebar-bg);
            border-right: 1px solid var(--sidebar-border);
            flex-shrink: 0;
            display: none;
            flex-direction: column;
            padding: 4px 12px 16px;
            gap: 2px;
            overflow-y: auto;
            scrollbar-width: none; /* Firefox */
            -ms-overflow-style: none; /* IE/Edge */
        }

        aside::-webkit-scrollbar {
            display: none; /* Chrome/Safari */
        }

        @media (min-width: 768px) {
            aside {
                display: flex;
                position: sticky;
                top: 56px;
                height: calc(100vh - 56px);
            }
        }

        /* Mobile Adjustments */
        @media (max-width: 767px) {
            aside {
                position: fixed;
                width: 250px;
                left: -250px;
                top: 0;
                bottom: 0;
                z-index: 1000;
                background: var(--surface);
                transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), visibility 0s 0.3s;
                display: flex;
                visibility: hidden;
            }

            aside.open {
                transform: translateX(250px);
                box-shadow: 10px 0 30px rgba(0, 0, 0, 0.1);
                visibility: visible;
                transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), visibility 0s;
            }

            .sidebar-overlay {
                position: fixed;
                inset: 0;
                background: rgba(0, 0, 0, 0.4);
                backdrop-filter: blur(2px);
                z-index: 999;
                display: none;
                opacity: 0;
                transition: opacity 0.3s ease;
            }

            .sidebar-overlay.open {
                display: block;
                opacity: 1;
            }

            .menu-toggle {
                display: flex !important;
            }
        }

        .menu-toggle {
            display: none;
            width: 34px;
            height: 34px;
            border-radius: 7px;
            background: var(--surface-2);
            border: 1px solid var(--border);
            cursor: pointer;
            align-items: center;
            justify-content: center;
            color: var(--text-2);
            margin-right: 12px;
        }

        .menu-toggle:hover {
            color: var(--text);
            background: var(--border);
        }

        .sidebar-section {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--text-3);
            padding: 10px 8px 6px;
            margin-top: 6px;
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 7px 10px;
            border-radius: 6px;
            text-decoration: none;
            color: var(--sidebar-text);
            font-size: 13px;
            font-weight: 500;
            transition: background 0.12s, color 0.12s;
        }

        .sidebar-link:hover {
            background: var(--sidebar-hover);
            color: var(--text);
        }

        .sidebar-link.active {
            background: var(--accent-soft);
            /* a shade darker than --accent-ink: the tinted background takes some contrast away */
            color: color-mix(in srgb, var(--accent-ink) 82%, black);
            font-weight: 700;
            position: relative;
        }

        .dark .sidebar-link.active {
            color: var(--accent-ink);
        }

        .sidebar-link.active::before {
            content: "";
            position: absolute;
            left: 0;
            top: 20%;
            bottom: 20%;
            width: 3px;
            background: var(--accent-fill);
            border-radius: 0 4px 4px 0;
        }

        .sidebar-link i {
            width: 20px;
            text-align: center;
            font-size: 14px;
            opacity: 0.7;
            transition: opacity 0.15s;
        }

        .sidebar-link:hover i,
        .sidebar-link.active i {
            opacity: 1;
        }

        .sidebar-spacer {
            flex: 1;
        }

        /* MAIN */
        main {
            flex: 1;
            overflow: auto;
        }

        /* PAGE CONTAINER */
        .page {
            max-width: 1200px;
            margin: 0 auto;
            padding: 32px 24px 40px;
        }

        @media (max-width: 768px) {
            .page {
                padding: 20px 15px 30px;
            }
        }

        .flash-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 32px 24px 0;
        }

        @media (max-width: 768px) {
            .flash-container {
                padding: 20px 15px 0;
            }
        }

        .flash-container + .page {
            padding-top: 16px;
        }

        @media (max-width: 768px) {
            .flash-container + .page {
                padding-top: 10px;
            }
        }

        .page-wide {
            padding: 0;
        }

        /* CARD */
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
            overflow: hidden;
        }

        .card-header {
            padding: 16px 20px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .card-body {
            padding: 20px;
        }

        @media (max-width: 768px) {
            .card-header {
                padding: 12px 16px;
            }
            .card-body {
                padding: 15px;
            }
        }

        .card-title {
            font-size: 14px;
            font-weight: 600;
            color: var(--text);
        }

        .card-sub {
            font-size: 12px;
            color: var(--text-2);
            margin-top: 2px;
        }

        /* STATS */
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 16px;
        }

        .grid {
            display: grid;
            gap: 32px;
        }

        .grid-2 {
            grid-template-columns: repeat(2, 1fr);
        }

        .grid-3 {
            grid-template-columns: repeat(3, 1fr);
        }

        @media (max-width: 992px) {
            .grid-3 {
                grid-template-columns: 1fr;
                gap: 24px;
            }
        }

        @media (max-width: 768px) {
            .grid-2 {
                grid-template-columns: 1fr;
                gap: 20px;
            }
        }

        .stat {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 16px 20px;
        }

        .stat-label {
            font-size: 12px;
            color: var(--text-2);
            font-weight: 600;
            margin-bottom: 6px;
        }

        .stat-value {
            font-size: 22px;
            font-weight: 700;
            color: var(--text);
        }

        /* FORMS */
        .form-group {
            margin-bottom: 16px;
        }

        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--text-2);
            margin-bottom: 6px;
        }

        .form-input {
            width: 100%;
            padding: 9px 12px;
            border: 1px solid var(--input-border);
            border-radius: 7px;
            background: var(--surface);
            color: var(--text);
            font-size: 14px;
            font-family: inherit;
            transition: border-color 0.15s, box-shadow 0.15s;
            outline: none;
        }

        .form-input:focus {
            border-color: var(--accent-ink);
            box-shadow: 0 0 0 1px var(--accent-ink), 0 0 0 4px var(--accent-soft);
        }

        .form-input::placeholder {
            color: var(--text-3);
        }

        /* BUTTONS */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 9px 18px;
            border-radius: 7px;
            font-size: 13px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.15s;
            font-family: inherit;
        }

        .btn-primary {
            background: var(--accent-fill);
            color: #fff;
        }

        .btn-primary:hover {
            background: var(--accent-hover);
        }

        .btn-ghost {
            background: transparent;
            color: var(--text-2);
            border: 1px solid var(--border);
        }

        .btn-ghost:hover {
            background: var(--surface-2);
            color: var(--text);
        }

        .btn-danger {
            background: transparent;
            color: var(--error);
            border: 1px solid #fca5a5;
        }

        .btn-danger:hover {
            background: var(--error-soft);
        }

        .dark .btn-danger:hover {
            background: rgba(239, 68, 68, 0.1);
        }

        /* PAGE HEADERS */
        .page-header {
            margin-bottom: 24px;
        }

        .page-title {
            font-size: 20px;
            font-weight: 700;
            color: var(--text);
        }

        .page-desc {
            font-size: 13px;
            color: var(--text-2);
            margin-top: 4px;
        }

        /* BADGES */
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
        }

        .badge-accent {
            background: var(--accent-soft);
            color: var(--accent-ink);
        }

        .badge-green {
            background: var(--success-soft);
            color: var(--success);
        }

        .dark .badge-green {
            background: rgba(22, 163, 74, 0.15);
        }

        .badge-gray {
            background: var(--surface-2);
            color: var(--text-2);
        }

        .badge-danger {
            background: var(--error-soft);
            color: var(--error);
        }

        /* Read by screen readers, not shown. left/top keep it from widening the page on phones */
        .sr-only {
            position: absolute;
            left: 0;
            top: 0;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        /* DIVIDER */
        .divider {
            height: 1px;
            background: var(--border);
            margin: 16px 0;
        }

        /* TABLE */
        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-2);
            padding: 10px 16px;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }

        td {
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
            color: var(--text);
            font-size: 13px;
        }

        tr:last-child td {
            border-bottom: none;
        }

        tr:hover td {
            background: var(--surface-2);
        }

        /* ALERT */
        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 16px;
        }

        .alert-error {
            background: var(--error-soft);
            color: var(--error);
            border: 1px solid #fecaca;
            border-left: 4px solid #ef4444;
            animation: alertShake 0.4s cubic-bezier(.36,.07,.19,.97) both;
        }

        @keyframes alertShake {
            10%, 90% { transform: translate3d(-1px, 0, 0); }
            20%, 80% { transform: translate3d(2px, 0, 0); }
            30%, 50%, 70% { transform: translate3d(-4px, 0, 0); }
            40%, 60% { transform: translate3d(4px, 0, 0); }
        }

        .dark .alert-error {
            background: rgba(239, 68, 68, 0.1);
            border-color: rgba(239, 68, 68, 0.3);
            border-left-color: #ef4444;
            color: var(--error);
        }

        .alert-success {
            background: var(--success-soft);
            color: #15803d;
            border: 1px solid #bbf7d0;
            border-left: 4px solid #10b981;
        }

        .dark .alert-success {
            background: rgba(34, 197, 94, 0.1);
            border-color: rgba(34, 197, 94, 0.3);
            border-left-color: #22c55e;
            color: #86efac;
        }

        /* UTILS */
        .link {
            color: var(--accent-ink);
            text-decoration: none;
            transition: color 0.2s;
        }

        .link:hover {
            color: var(--accent-hover);
            text-decoration: underline;
        }

        .dark .link {
            color: color-mix(in srgb, var(--accent), #fff 60%);
        }

        /* FOOTER */
        footer {
            border-top: 1px solid var(--border);
            padding: 20px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 12px;
            color: var(--text-3);
            background: var(--surface);
        }

        @media (max-width: 768px) {
            footer {
                flex-direction: column;
                gap: 16px;
                text-align: center;
                padding: 30px 16px;
            }
            footer div {
                justify-content: center;
                flex-wrap: wrap;
            }
        }

        footer a {
            color: var(--accent-ink);
            text-decoration: none;
        }

        /* Color swatch for settings */
        .color-swatches {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 10px;
        }

        .swatch {
            width: 28px;
            height: 28px;
            border-radius: 6px;
            cursor: pointer;
            border: 2px solid transparent;
            transition: transform 0.1s, border-color 0.1s;
        }

        .swatch:hover {
            transform: scale(1.1);
        }

        .swatch.selected {
            border-color: var(--text);
        }

        /* Toggle Switch */
        .switch {
            position: relative;
            display: inline-block;
            width: 44px;
            height: 24px;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .switch .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: var(--input-border);
            transition: .3s;
            border-radius: 34px;
        }

        .switch input:focus-visible+.slider {
            outline: 2px solid var(--accent-ink);
            outline-offset: 2px;
        }

        .switch .slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: .3s;
            border-radius: 50%;
        }

        .switch input:checked+.slider {
            background-color: var(--accent-fill) !important;
        }

        .switch input:checked+.slider:before {
            transform: translateX(20px);
        }

        /* Announcement Banner */
        .announcement-banner {
            width: 100%;
            overflow: hidden;
            white-space: nowrap;
            display: flex;
            align-items: center;
            height: 48px;
            position: relative;
            z-index: 50;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }

        .marquee-container {
            flex: 1;
            overflow: hidden;
            display: flex;
            align-items: center;
        }

        .marquee-content {
            display: inline-block;
            padding-left: 100%;
            animation: marquee 20s linear infinite;
            font-weight: 600;
            font-size: 14px;
        }

        @keyframes marquee {
            0% {
                transform: translate(0, 0);
            }

            100% {
                transform: translate(-100%, 0);
            }
        }

        .announcement-btn {
            padding: 8px 20px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            margin-right: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            transition: transform 0.2s, box-shadow 0.2s;
            flex-shrink: 0;
        }

        .announcement-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.15);
        }

            /* Promo Modal */
            .promo-overlay {
                position: fixed;
                inset: 0;
                background: rgba(0, 0, 0, 0.85);
                backdrop-filter: blur(8px);
                z-index: 2000;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
                opacity: 0;
                visibility: hidden;
                transition: all 0.3s ease;
            }

            .promo-overlay.show {
                opacity: 1;
                visibility: visible;
            }

            .promo-container {
                max-width: 500px;
                width: 100%;
                display: flex;
                flex-direction: column;
                gap: 15px;
                transform: scale(0.9);
                transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
            }

            .promo-overlay.show .promo-container {
                transform: scale(1);
            }

            .promo-img-wrapper {
                position: relative;
                border-radius: 12px;
                overflow: hidden;
                box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
                background: #000;
                line-height: 0;
            }

            .promo-img {
                width: 100%;
                height: auto;
                display: block;
                cursor: pointer;
            }

            .promo-footer {
                display: flex;
                flex-direction: column;
                align-items: center;
                gap: 12px;
                color: #fff;
            }

            .promo-close-btn {
                background: rgba(255, 255, 255, 0.1);
                border: 1px solid rgba(255, 255, 255, 0.2);
                color: #fff;
                padding: 8px 24px;
                border-radius: 100px;
                cursor: pointer;
                font-size: 13px;
                font-weight: 600;
                transition: all 0.2s;
            }

            .promo-close-btn:hover {
                background: rgba(255, 255, 255, 0.2);
                transform: translateY(-1px);
            }

            .promo-opt-out {
                display: flex;
                align-items: center;
                gap: 8px;
                font-size: 12px;
                color: rgba(255, 255, 255, 0.6);
                cursor: pointer;
                user-select: none;
            }

            .promo-opt-out input {
                cursor: pointer;
            }
    </style>

    <!-- Meta Tracker Injection -->
    <?php
    $metaVerify = fb_domain_verification_token(setting('meta_domain_verification'));
    if ($metaVerify) {
        echo '<meta name="facebook-domain-verification" content="' . htmlspecialchars($metaVerify) . '" />' . PHP_EOL;
    }

    $currentUri = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    $userAuth = auth();
    $isLoggedIn = $userAuth !== null;
    $isPaid = false;
    if ($isLoggedIn) {
        $isPaid = !empty($userAuth['expires_at']) && strtotime($userAuth['expires_at']) > time();
    }

    // Ads and analytics only with the visitor's yes, where the law asks for it (consent_required())
    $trackingOk = tracking_allowed();

    // Determine target pixel based on audience segment
    $targetPixelId = null;
    $isCold = (empty($currentUri) || $currentUri === 'home' || $currentUri === 'home/index');
    // Members' pages: the dashboard, and the plans page buyers come back to after paying
    $isDashboard = str_starts_with($currentUri, 'dashboard') || $currentUri === 'subscription';

    // The purchase to report, if the buyer's own request just paid: taken once, on a members' page,
    // so it reaches the members' pixels (and a page without them doesn't use it up)
    $pData = null;
    if ($isDashboard && $isLoggedIn) {
        $pData = $_SESSION['meta_purchase_data'] ?? null;
        unset($_SESSION['meta_purchase_data']);
    }

    if ($isCold) {
        $targetPixelId = setting('meta_pixel_id_cold');
    } elseif ($isDashboard && $isLoggedIn) {
        // Handle Paid Audience logic
        $paidEnabled = setting('meta_pixel_paid_enabled', '0') === '1';
        $paidPixelId = setting('meta_pixel_id_paid');

        if ($isPaid && $paidEnabled && !empty($paidPixelId)) {
            $targetPixelId = $paidPixelId;
        } else {
            $targetPixelId = setting('meta_pixel_id_registered');
        }
    }

    if ($targetPixelId && $trackingOk):
        // Prepare Advanced Matching Data (Hashed)
        $matchingData = [];
        if ($isLoggedIn) {
            $matchingData['em'] = hash('sha256', strtolower(trim($userAuth['email'])));
            $nameParts = explode(' ', trim($userAuth['name']));
            $matchingData['fn'] = hash('sha256', strtolower($nameParts[0]));
            if (count($nameParts) > 1) {
                $matchingData['ln'] = hash('sha256', strtolower($nameParts[count($nameParts)-1]));
            }
        }
    ?>
    <?php
    $audienceLabel = 'Cold';
    if (!$isCold) {
        if ($targetPixelId === setting('meta_pixel_id_paid')) {
            $audienceLabel = 'Paid';
        } else {
            $audienceLabel = 'Registered';
        }
    }
    ?>
    <!-- Meta Pixel Code (Audience: <?= $audienceLabel ?>) -->
    <script>
    !function(f,b,e,v,n,t,s)
    {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
    n.callMethod.apply(n,arguments):n.queue.push(arguments)};
    if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
    n.queue=[];t=b.createElement(e);t.async=!0;
    t.src=v;s=b.getElementsByTagName(e)[0];
    s.parentNode.insertBefore(t,s)}(window, document,'script',
    'https://connect.facebook.net/en_US/fbevents.js');
    fbq('init', '<?= htmlspecialchars($targetPixelId) ?>', <?= !empty($matchingData) ? json_encode($matchingData) : '{}' ?>);
    fbq('track', 'PageView');



    <?php if ($pData): ?>
    fbq('track', 'Purchase', {
        value: <?= (float)$pData['value'] ?>,
        currency: '<?= htmlspecialchars($pData['currency']) ?>',
        content_name: 'Subscription Plan',
        content_ids: [<?= json_encode((string) $pData['order_id']) ?>],
        content_type: 'product'
    }, { eventID: <?= json_encode((string) $pData['order_id']) ?> });
    <?php endif; ?>
    </script>
    <noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=<?= htmlspecialchars($targetPixelId) ?>&ev=PageView&noscript=1" /></noscript>
    <!-- End Meta Pixel Code -->
    <?php endif; ?>

    <!-- TikTok Pixel Injection -->
    <?php
    $tiktokPixelId = null;
    $ttTestCode = null;

    if ($isCold) {
        $tiktokPixelId = setting('tiktok_pixel_id_cold');
        $ttTestCode = setting('tiktok_test_event_cold');
    } elseif ($isLoggedIn && $isDashboard) {
        $paidEnabled = setting('meta_pixel_paid_enabled', '0') === '1'; // Using same toggle for both
        $paidTikTokId = setting('tiktok_pixel_id_paid');

        if ($isPaid && $paidEnabled && !empty($paidTikTokId)) {
            $tiktokPixelId = $paidTikTokId;
            $ttTestCode = setting('tiktok_test_event_paid');
        } else {
            $tiktokPixelId = setting('tiktok_pixel_id_registered');
            $ttTestCode = setting('tiktok_test_event_registered');
        }
    }

    if ($tiktokPixelId && $trackingOk): ?>
    <script>
    !function (w, d, t) {
      w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"],ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e},ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=i,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};var o=d.createElement("script");o.type="text/javascript",o.async=!0,o.src=i+"?sdkid="+e+"&lib="+t;var a=d.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};

      ttq.load('<?= htmlspecialchars($tiktokPixelId) ?>');
      <?php if ($ttTestCode): ?>
      ttq.instance('<?= htmlspecialchars($tiktokPixelId) ?>').debug();
      <?php endif; ?>

      <?php if ($isLoggedIn && !empty($matchingData)): ?>
      ttq.identify({
        email: '<?= $matchingData['em'] ?>',
        <?php if (isset($matchingData['fn'])): ?>first_name: '<?= $matchingData['fn'] ?>',<?php endif; ?>
        <?php if (isset($matchingData['ln'])): ?>last_name: '<?= $matchingData['ln'] ?>',<?php endif; ?>
      });
      <?php endif; ?>

      ttq.page();

      <?php if ($pData): ?>
      ttq.track('PlaceAnOrder', {
        value: <?= (float)$pData['value'] ?>,
        currency: '<?= htmlspecialchars($pData['currency']) ?>',
        content_id: <?= json_encode((string) $pData['order_id']) ?>,
        content_type: 'product'
      }, { event_id: <?= json_encode((string) $pData['order_id']) ?> });
      <?php endif; ?>
    }(window, document, 'ttq');
    </script>
    <?php endif; ?>

    <!-- Custom Audience Scripts (GTM / Other) -->
    <?php
    $customScript = null;
    if ($isCold) {
        $customScript = setting('custom_script_cold');
    } elseif ($isLoggedIn && $isDashboard) {
        $paidEnabled = setting('meta_pixel_paid_enabled', '0') === '1';
        $paidScript = setting('custom_script_paid');

        if ($isPaid && $paidEnabled && !empty($paidScript)) {
            $customScript = $paidScript;
        } else {
            $customScript = setting('custom_script_registered');
        }
    }

    if ($customScript && $trackingOk) {
        echo $customScript . PHP_EOL;
    }
    // Whether this page has anything to ask about: the site's pixels and scripts, or a store page's own
    $tracksHere = $targetPixelId || $tiktokPixelId || $customScript || !empty($pixels['meta_id']) || !empty($pixels['tiktok_id']);
    ?>
</head>

<body class="<?= !empty($fullCanvas) ? 'full-canvas' : '' ?>">
    <?php if (empty($fullCanvas)): ?>
        <?php include __DIR__ . '/partials/navbar.php'; ?>
    <?php endif; ?>

    <?php
    $viewName = isset($view) ? $view : '';
    if (auth() && isCampaignActive() && ($viewName === 'dashboard/index' || $viewName === 'subscription/index')):
        $endTime = setting('campaign_end');
        $bgC = safe_color(setting('campaign_bg_color', '#be185d'), '#be185d');
        $txtC = safe_color(setting('campaign_text_color', '#ffffff'), '#ffffff');
        $accC = safe_color(setting('campaign_accent_color', '#ffffff'), '#ffffff');
        $btnT = setting('campaign_btn_text');
        $btnU = setting('campaign_btn_url');
    ?>
    <style> @keyframes camp-flash { 0%,100%{opacity:1} 50%{opacity:0.2} } </style>
    <div style="display:flex; align-items:center; width:100%; height:48px; background:<?= $bgC ?>; color:<?= $txtC ?>; overflow:hidden; border-bottom:1px solid rgba(0,0,0,0.1); box-sizing:border-box;">
        <!-- Scrolling text -->
        <div style="flex:1; overflow:hidden; white-space:nowrap;">
            <div style="display:inline-block; padding-left:100%; animation:marquee 20s linear infinite; font-weight:600; font-size:14px;">
                <?= htmlspecialchars(setting('campaign_text') ?? t('Sale on now')) ?>
                &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
                <?= htmlspecialchars(setting('campaign_text') ?? t('Sale on now')) ?>
            </div>
        </div>
        <!-- Timer -->
        <div id="camp-time-left" style="font-family:monospace; font-weight:800; font-size:15px; padding:0 16px; white-space:nowrap; flex-shrink:0; animation:camp-flash 1s step-start infinite; color:<?= $accC ?>;">00:00:00</div>
        <!-- Button -->
        <?php if ($btnT): ?>
            <a href="<?= htmlspecialchars(url($btnU)) ?>" style="background:<?= $accC ?>; color:<?= $bgC ?>; padding:8px 20px; margin-right:12px; border-radius:4px; font-weight:700; font-size:13px; text-decoration:none; white-space:nowrap; flex-shrink:0;"><?= htmlspecialchars($btnT) ?></a>
        <?php endif; ?>
    </div>

    <script>
        (function() {
            const end = new Date(<?= json_encode(setting('campaign_end')) ?>).getTime();
            const timerEl = document.getElementById('camp-time-left');

            function update() {
                if (!end) return;
                const now = new Date().getTime();
                const remaining = end - now;

                if (remaining <= 0) {
                    window.location.reload();
                    return;
                }

                const h = Math.floor(remaining / (1000 * 60 * 60));
                const m = Math.floor((remaining % (1000 * 60 * 60)) / (1000 * 60));
                const s = Math.floor((remaining % (1000 * 60)) / 1000);
                const timeStr = `${h.toString().padStart(2, '0')}:${m.toString().padStart(2, '0')}:${s.toString().padStart(2, '0')}`;

                if(timerEl) timerEl.innerText = timeStr;
            }
            setInterval(update, 1000);
            update();
        })();
    </script>
    <?php endif; ?>

    <?php
    $viewName = isset($view) ? $view : '';
    if (auth() && setting('announcement_enabled', '0') === '1' && ($viewName === 'dashboard/index')):
        $annBg = safe_color(setting('announcement_bg_color', '#fef9c3'), '#fef9c3');
        $annText = safe_color(setting('announcement_text_color', '#854d0e'), '#854d0e');
        $annBtn = safe_color(setting('announcement_btn_color', '#a16207'), '#a16207');
        ?>
        <div class="announcement-banner" style="background: <?= $annBg ?>; color: <?= $annText ?>;">
            <div class="marquee-container">
                <div class="marquee-content">
                    <?= htmlspecialchars(setting('announcement_text', '')) ?>
                    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
                    <?= htmlspecialchars(setting('announcement_text', '')) ?>
                </div>
            </div>
            <?php if ($btnText = setting('announcement_btn_text')): ?>
                <a href="<?= url(setting('announcement_btn_url', '')) ?>" class="announcement-btn"
                    style="background: <?= $annBtn ?>; color: #fff;">
                    <?= htmlspecialchars($btnText) ?>
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (isImpersonating()): ?>
        <div
            style="background: #fbbf24; color: #78350f; padding: 8px 24px; font-size: 12px; font-weight: 600; text-align: center; border-bottom: 1px solid #d97706;">
            <?= th('You are currently impersonating {name}.', ['name' => '<strong>' . htmlspecialchars(auth()['name']) . '</strong>']) ?>
            <form method="POST" action="<?= url('admin/stop-impersonating') ?>" style="display:inline; margin:0">
                <?php csrf_field(); ?>
                <button type="submit" style="margin-left: 15px; color: #78350f; text-decoration: underline; background: none; border: 0; padding: 0; font: inherit; cursor: pointer;"><?= te('Back to admin') ?></button>
            </form>
        </div>
    <?php endif; ?>

    <div class="app-shell">
        <?php if (auth() && isset($view) && ((!str_starts_with($view, 'home/') && !str_starts_with($view, 'store/')) || $view === 'dashboard/notifications')): ?>
            <aside id="app-sidebar" aria-label="<?= te('Menu') ?>">
                <?php include __DIR__ . '/partials/sidebar.php'; ?>
            </aside>
        <?php endif; ?>

        <main>
            <?php if (isset($_SESSION['flash_success']) || isset($_SESSION['flash_error'])): ?>
            <div class="flash-container">
                <?php if (isset($_SESSION['flash_success'])): ?>
                    <div class="alert alert-success">
                        <i class="fa-solid fa-check-circle" style="margin-right: 8px;"></i>
                        <?= htmlspecialchars((string) $_SESSION['flash_success']); unset($_SESSION['flash_success']); ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['flash_error'])): ?>
                    <div class="alert alert-error">
                        <i class="fa-solid fa-triangle-exclamation" style="margin-right: 8px;"></i>
                        <?= htmlspecialchars((string) $_SESSION['flash_error']); unset($_SESSION['flash_error']); ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php echo $content ?? ''; ?>
        </main>
    </div>

    <div class="sidebar-overlay" id="sidebar-overlay" onclick="closeSidebar()"></div>

    <?php if ($tracksHere && consent_required() && consent_answer() === null): ?>
        <?php include __DIR__ . '/partials/consent.php'; ?>
    <?php endif; ?>

    <?php if (isset($view) && (str_starts_with($view, 'home/') || str_starts_with($view, 'store/')) && $view !== 'dashboard/notifications' && empty($fullCanvas)): ?>
        <?php include __DIR__ . '/partials/footer.php'; ?>
    <?php endif; ?>

    <script>
        function toggleSidebar() {
            const sidebar = document.querySelector('aside');
            if (sidebar.classList.contains('open')) {
                closeSidebar();
                return;
            }
            sidebar.classList.add('open');
            document.getElementById('sidebar-overlay').classList.add('open');
            document.querySelectorAll('.menu-toggle').forEach(b => b.setAttribute('aria-expanded', 'true'));
            const first = sidebar.querySelector('a, button');
            if (first) setTimeout(() => first.focus(), 50);
        }

        function closeSidebar() {
            const sidebar = document.querySelector('aside');
            if (!sidebar) return;
            const wasOpen = sidebar.classList.contains('open');
            sidebar.classList.remove('open');
            document.getElementById('sidebar-overlay').classList.remove('open');
            document.querySelectorAll('.menu-toggle').forEach(b => b.setAttribute('aria-expanded', 'false'));
            const toggle = document.querySelector('.menu-toggle');
            if (wasOpen && toggle && sidebar.contains(document.activeElement)) toggle.focus();
        }

        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && document.querySelector('aside.open')) closeSidebar();
        });

        function toggleTheme() {
            const html = document.documentElement;
            html.classList.toggle('dark');
            localStorage.setItem('theme', html.classList.contains('dark') ? 'dark' : 'light');
            syncThemeButton();
        }

        // The theme button says whether dark mode is on
        function syncThemeButton() {
            const on = document.documentElement.classList.contains('dark');
            document.querySelectorAll('.theme-toggle').forEach(b => b.setAttribute('aria-pressed', on ? 'true' : 'false'));
        }
        syncThemeButton();

        // Active sidebar link
        const currentPath = window.location.pathname.replace(/\/$/, '');
        document.querySelectorAll('.sidebar-link').forEach(link => {
            const hrefAttr = link.getAttribute('href');
            if (!hrefAttr) return; // Skip if no href (e.g. PWA install button)

            const href = hrefAttr.replace(/\/$/, '');
            if (currentPath === href || (href !== '' && currentPath.startsWith(href))) {
                link.classList.add('active');
            }
        });

        // Promo Modal logic
        function closePromo() {
            const overlay = document.getElementById('promo-modal');
            const checkbox = document.getElementById('promo-opt-out-check');

            if (checkbox && checkbox.checked) {
                const today = new Date().toISOString().split('T')[0];
                localStorage.setItem('promo_dismissed_date', today);
            }

            overlay.classList.remove('show');
            setTimeout(() => overlay.style.display = 'none', 300);
        }

        window.addEventListener('load', () => {
            const promo = document.getElementById('promo-modal');
            if (promo) {
                const dismissedDate = localStorage.getItem('promo_dismissed_date');
                const today = new Date().toISOString().split('T')[0];

                if (dismissedDate !== today) {
                    promo.style.display = 'flex';
                    setTimeout(() => promo.classList.add('show'), 50);
                }
            }
        });
    </script>

    <?php if (auth() && setting('promo_enabled', '0') === '1' && ($viewName === 'dashboard/index') && ($promoImg = setting('promo_image'))): ?>
        <?php $promoUrl = setting('promo_link', ''); ?>
        <div class="promo-overlay" id="promo-modal" style="display: none;">
            <div class="promo-container">
                <div class="promo-img-wrapper" <?= !empty($promoUrl) ? 'onclick="window.location.href=\'' . url($promoUrl) . '\'"' : '' ?>
                    style="<?= empty($promoUrl) ? 'cursor: default;' : 'cursor: pointer;' ?>">
                    <img src="<?= htmlspecialchars(url($promoImg)) ?>" alt="<?= te('Promotion') ?>" class="promo-img">
                </div>
                <div class="promo-footer">
                    <button class="promo-close-btn" onclick="closePromo()"><?= te('Close') ?></button>
                    <label class="promo-opt-out">
                        <input type="checkbox" id="promo-opt-out-check">
                        <?= te("Don't show this for today") ?>
                    </label>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <!-- PWA & Push Registration -->
    <?php if (setting('pwa_enabled', '0') === '1' || setting('fcm_enabled', '0') === '1'): ?>
    <?php
    // Google's Firebase scripts load only where push notifications are really set up for this
    // visitor: signed in, push on, and the keys filled in. Everyone else gets no outside script.
    $fcmLive = auth() && setting('fcm_enabled', '0') === '1' && setting('fcm_vapid_key') && setting('fcm_project_id');
    ?>
    <?php if ($fcmLive): ?>
    <script src="https://www.gstatic.com/firebasejs/9.6.10/firebase-app-compat.js"></script>
    <script src="https://www.gstatic.com/firebasejs/9.6.10/firebase-messaging-compat.js"></script>
    <?php endif; ?>
    <script>
        if ('serviceWorker' in navigator) {
            if (!window.isSecureContext) {
                // Only warn if insecure, as it's a critical blocker
                console.warn('Push notifications require HTTPS or localhost.');
            }
            const registerSW = () => {
                navigator.serviceWorker.register('<?= url('service-worker.js') ?>')
                    .then(registration => {
                        return navigator.serviceWorker.ready;
                    })
                    .then(reg => {
                        // Push Notifications Setup
                        <?php if ($fcmLive && ($vapidKey = setting('fcm_vapid_key'))): ?>
                            const firebaseConfig = {
                                apiKey: <?= json_encode((string) setting('fcm_api_key', ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>,
                                authDomain: <?= json_encode((string) setting('fcm_auth_domain', ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>,
                                projectId: <?= json_encode((string) setting('fcm_project_id', ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>,
                                storageBucket: <?= json_encode((string) setting('fcm_storage_bucket', ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>,
                                messagingSenderId: <?= json_encode((string) setting('fcm_sender_id', ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>,
                                appId: <?= json_encode((string) setting('fcm_app_id', ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>
                            };

                            if (firebaseConfig.projectId) {
                                firebase.initializeApp(firebaseConfig);
                                const messaging = firebase.messaging();
                                messaging.getToken({ vapidKey: <?= json_encode((string) $vapidKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>, serviceWorkerRegistration: reg })
                                    .then((currentToken) => {
                                        if (currentToken) {
                                            const lastToken = localStorage.getItem('fcm_token');
                                            const lastSave = localStorage.getItem('fcm_token_date');
                                            const now = new Date().getTime();
                                            const sevenDays = 7 * 24 * 60 * 60 * 1000;

                                            if (lastToken !== currentToken || !lastSave || (now - lastSave > sevenDays)) {
                                                fetch(<?= json_encode(url('fcm/save-token'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>, {
                                                    method: 'POST',
                                                    headers: { 'Content-Type': 'application/json' },
                                                    body: JSON.stringify({ token: currentToken, _csrf: '<?= csrf() ?>' })
                                                }).then(res => res.json()).then(data => {
                                                    if (data.success) {
                                                        localStorage.setItem('fcm_token', currentToken);
                                                        localStorage.setItem('fcm_token_date', now);
                                                    }
                                                });
                                            }
                                        }
                                    }).catch((err) => {
                                        // Silent fail in production
                                    });

                                messaging.onMessage((payload) => {
                                    if (Notification.permission === 'granted') {
                                        new Notification(payload.notification.title, {
                                            body: payload.notification.body,
                                            icon: payload.notification.icon || '<?= url(setting('pwa_icon_192', 'assets/icon_192.png')) ?>'
                                        });
                                    }
                                });
                            }
                        <?php endif; ?>
                    })
                    .catch(err => {
                        // Silent fail
                    });
            };

            if (document.readyState === 'complete') {
                registerSW();
            } else {
                window.addEventListener('load', registerSW);
            }
        }

        let deferredPrompt;
        window.addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            deferredPrompt = e;
            // Show install button if it exists
            const installBtn = document.getElementById('pwa-install-btn');
            if (installBtn) installBtn.style.display = 'flex';
        });

        async function installPWA() {
            if (!deferredPrompt) return;
            deferredPrompt.prompt();
            const { outcome } = await deferredPrompt.userChoice;
            if (outcome === 'accepted') {
                const installBtn = document.getElementById('pwa-install-btn');
                if (installBtn) installBtn.style.display = 'none';
            }
            deferredPrompt = null;
        }
    </script>
    <?php endif; ?>
    <?php if (($tzUser = auth()) && !isImpersonating()):
        $tzSaved = (string) ($tzUser['timezone'] ?? '');
        if ($tzSaved === '' || str_starts_with($tzSaved, 'auto:')): ?>
    <script>
        (function () {
            try {
                var zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
                if (!zone || zone === <?= json_encode(substr($tzSaved, 5), JSON_HEX_TAG) ?>) return;
                var body = new FormData();
                body.append('_csrf', <?= json_encode(csrf()) ?>);
                body.append('timezone', zone);
                fetch(<?= json_encode(url('user/timezone'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true });
            } catch (e) {}
        })();
    </script>
    <?php endif; endif; ?>
</body>

</html>
