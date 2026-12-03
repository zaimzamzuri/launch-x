<?php
if (!defined('ROOT_PATH')) {
    require_once 'watcher.php';

    $isSecure = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    require 'config.php';
    require 'database.php';
    require 'helpers.php';
    require 'middleware.php';
    require 'core.php';

    require 'models/BaseModel.php';
    require 'models/User.php';

    checkRememberLogin();
    auth_sync();
}

$faviconPath = setting('app_favicon');
if (empty($faviconPath)) {
    $faviconPath = file_exists(ROOT_PATH . '/public/assets/favicon.webp') ? 'assets/favicon.webp' : 'assets/favicon.png';
}
$favExt = pathinfo($faviconPath, PATHINFO_EXTENSION);
$favType = ($favExt === 'ico') ? 'image/x-icon' : 'image/' . ($favExt === 'svg' ? 'svg+xml' : $favExt);
$favUrl = url($faviconPath);

$docShades = theme_accent_shades(theme_accent());
$favVersion = '1.2';
$fullFavPath = ROOT_PATH . '/public/' . trim($faviconPath, '/');
if (file_exists($fullFavPath)) {
    $favVersion = filemtime($fullFavPath);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars((string) setting('app_name', 'LaunchX')) ?> - Documentation</title>
    <link rel="shortcut icon" href="<?= htmlspecialchars($favUrl) ?>?v=<?= (int) $favVersion ?>">
    <link rel="icon" type="<?= htmlspecialchars($favType) ?>" href="<?= htmlspecialchars($favUrl) ?>?v=<?= (int) $favVersion ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(url('assets/icons.css')) ?>?v=<?= (int) @filemtime(ROOT_PATH . '/public/assets/icons.css') ?>">
    <style>
        :root {
            --font-sans: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", sans-serif, "Apple Color Emoji", "Segoe UI Emoji";
            --primary: <?= theme_accent() ?>;
            --primary-fill: <?= theme_accent_shades(theme_accent())['fill'] ?>; /* behind white text */
            --primary-glow: color-mix(in srgb, var(--primary) 40%, transparent);
            --bg: #030712;
            --surface: rgba(17, 24, 39, 0.7);
            --text: #f8fafc;
            --text-light: #94a3b8;
            --text-muted: #475569;
            --border: #1e293b;
            --code-bg: #000000;
            --code-text: #38bdf8;
            /* Text in the theme colour, readable on this theme's page */
            --primary-ink: <?= $docShades['ink_dark'] ?>;
            --danger: #f87171;
            --success-ink: #34d399;
            --warn-ink: #fbbf24;
            color-scheme: dark;
        }

        body {
            color-scheme: dark;
        }

        body.light-mode {
            color-scheme: light;
            --primary-ink: <?= $docShades['ink_light'] ?>;
            --danger: #b91c1c;
            --success-ink: #065f46;
            --warn-ink: #92400e;
            --bg: #f8fafc;
            --surface: rgba(255, 255, 255, 0.85);
            --text: #0f172a;
            --text-light: #475569;
            --text-muted: #94a3b8;
            --border: #e2e8f0;
            --code-bg: #f1f5f9;
            --code-text: #036f0dff;
            background-image:
                radial-gradient(circle at 15% 50%, rgba(139, 92, 246, 0.08), transparent 25%),
                radial-gradient(circle at 85% 30%, rgba(56, 189, 248, 0.08), transparent 25%);
        }

        body.light-mode h1 {
            background: linear-gradient(to right, #0f172a, #475569);
            -webkit-background-clip: text;
        }

        body.light-mode h2 {
            color: #0f172a;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }

        body.light-mode h3 {
            color: #0f172a;
        }

        body.light-mode strong {
            color: #0f172a;
            text-shadow: none;
        }

        body.light-mode aside {
            box-shadow: inset -1px 0 0 rgba(0, 0, 0, 0.05);
        }

        body.light-mode .nav-link:hover,
        body.light-mode .nav-link.active {
            background: rgba(0, 0, 0, 0.04);
            box-shadow: none;
        }

        body.light-mode .nav-link:hover::before,
        body.light-mode .nav-link.active::before {
            box-shadow: none;
        }

        body.light-mode #docsSearch {
            background: rgba(255, 255, 255, 0.8);
            border-color: #cbd5e1;
        }

        body.light-mode #docsSearch:focus {
            background: #ffffff;
        }

        :focus-visible {
            outline: 2px solid var(--primary-ink);
            outline-offset: 2px;
        }

        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        main a:not([class]) {
            color: var(--primary-ink);
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        body.light-mode pre {
            box-shadow: none;
            border-color: #cbd5e1;
        }

        body.light-mode code {
            background: rgba(0, 0, 0, 0.04);
            border-color: rgba(0, 0, 0, 0.08);
            color: #036f0dff;
        }

        body.light-mode .step-item::before {
            box-shadow: 0 4px 10px rgba(139, 92, 246, 0.3);
        }

        body.light-mode .info-box {
            background: rgba(139, 92, 246, 0.05);
            box-shadow: none;
        }

        body.light-mode pre {
            background: #1e293b;
            border-color: #334155;
            color: #38bdf8;
        }

        body.light-mode pre code {
            color: inherit;
        }

        mark {
            background: var(--primary-fill);
            color: white;
            padding: 0 2px;
            border-radius: 2px;
        }

        .mini-toc {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 40px;
        }

        .mini-toc ul li a {
            color: var(--text-light);
            text-decoration: none;
            font-size: 14px;
            transition: color 0.3s;
            display: block;
            padding: 4px 0;
        }

        .mini-toc ul li a:hover {
            color: var(--primary-ink);
        }

        #backToTop {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 45px;
            height: 45px;
            background: var(--primary-fill);
            color: white;
            border: none;
            border-radius: 50%;
            cursor: pointer;
            display: none;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 15px var(--primary-glow);
            z-index: 1000;
            transition: all 0.3s;
        }

        #backToTop:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px var(--primary-glow);
        }

        /* Always visible, so keyboard and touch users can find it */
        .copy-btn {
            position: absolute;
            right: 8px;
            top: 8px;
            width: 32px;
            height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: #fff;
            padding: 0;
            border-radius: 6px;
            font-size: 13px;
            cursor: pointer;
            transition: background 0.2s, border-color 0.2s;
        }

        pre.has-copy {
            padding-right: 52px;
        }

        .copy-btn:focus-visible {
            outline-color: #fff;
        }

        .copy-btn:hover {
            background: var(--primary-fill);
            border-color: var(--primary-fill);
        }

        body.light-mode .logo-text {
            text-shadow: none;
        }

        body.light-mode #themeToggleBtn {
            background: rgba(0, 0, 0, 0.05) !important;
            border-color: #cbd5e1 !important;
            box-shadow: none !important;
            color: #475569 !important;
        }

        body.light-mode .mobile-topbar {
            background: rgba(255, 255, 255, 0.85);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }

        body.light-mode .mobile-menu-btn {
            text-shadow: none;
        }

        body.light-mode aside {
            background: rgba(255, 255, 255, 0.95);
            box-shadow: 10px 0 25px rgba(0, 0, 0, 0.1);
        }

        body.light-mode .mobile-overlay {
            background: rgba(15, 23, 42, 0.4);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: var(--font-sans);
            background: var(--bg);
            background-image:
                radial-gradient(circle at 15% 50%, rgba(139, 92, 246, 0.05), transparent 25%),
                radial-gradient(circle at 85% 30%, rgba(56, 189, 248, 0.05), transparent 25%);
            color: var(--text);
            line-height: 1.7;
            scroll-behavior: smooth;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        /* Layout */
        .docs-container {
            display: flex;
            width: 100%;
            min-height: 100vh;
        }

        /* Sidebar */
        aside {
            width: 280px;
            background: var(--surface);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-right: 1px solid var(--border);
            padding: 32px 24px;
            position: sticky;
            top: 0;
            height: 100vh;
            overflow-y: auto;
            box-shadow: inset -1px 0 0 rgba(255, 255, 255, 0.02);
        }

        /* Webkit Scrollbar */
        aside::-webkit-scrollbar {
            width: 4px;
        }

        aside::-webkit-scrollbar-track {
            background: transparent;
        }

        aside::-webkit-scrollbar-thumb {
            background: #334155;
            border-radius: 4px;
        }

        .logo-area {
            margin-bottom: 32px;
            padding: 0 12px;
        }

        .logo-text {
            font-size: 22px;
            font-weight: 800;
            color: var(--text);
            letter-spacing: 0.05em;
            text-transform: uppercase;
            text-shadow: 0 0 20px var(--primary-glow);
        }

        .nav-group {
            margin-bottom: 32px;
        }

        .nav-title {
            font-size: 12px;
            font-weight: 700;
            color: var(--primary-ink);
            margin-bottom: 12px;
            padding-left: 12px;
        }

        .nav-link {
            display: block;
            padding: 8px 12px;
            color: var(--text-light);
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            border-radius: 6px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            margin-bottom: 2px;
            position: relative;
            overflow: hidden;
        }

        .nav-link::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 3px;
            background: var(--primary);
            transform: translateX(-100%);
            transition: transform 0.3s ease;
        }

        .nav-link:hover,
        .nav-link.active {
            background: rgba(255, 255, 255, 0.03);
            color: var(--text);
            padding-left: 18px;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.2) inset;
        }

        .nav-link:hover::before,
        .nav-link.active::before {
            transform: translateX(0);
            box-shadow: 0 0 10px var(--primary);
        }

        /* Search Bar */
        #docsSearch {
            width: 100%;
            padding: 12px 14px 12px 35px;
            border-radius: 8px;
            border: 1px solid #64748b;
            background: rgba(0, 0, 0, 0.5);
            color: var(--text);
            font-size: 14px;
            font-family: var(--font-sans);
            transition: background 0.3s, border-color 0.3s;
        }

        #docsSearch::placeholder {
            color: var(--text-light);
        }

        #docsSearch:focus {
            background: #000000;
            border-color: var(--primary-ink);
        }

        #docsSearch:focus-visible {
            outline: 2px solid var(--primary-ink);
            outline-offset: 0;
        }

        body.light-mode #docsSearch {
            border-color: #64748b;
        }

        .theme-btn {
            background: color-mix(in srgb, var(--primary) 12%, transparent);
            border: 1px solid var(--border);
            color: var(--primary-ink);
            border-radius: 8px;
            width: 36px;
            height: 36px;
            flex-shrink: 0;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: background 0.3s;
        }

        body.light-mode .theme-btn {
            background: rgba(0, 0, 0, 0.05);
            border-color: #cbd5e1;
            color: #475569;
        }

        /* Content */
        main {
            flex: 1;
            padding: 64px 80px;
            max-width: 1000px;
        }

        section {
            margin-bottom: 80px;
        }

        h1 {
            font-size: 42px;
            font-weight: 800;
            margin-bottom: 16px;
            letter-spacing: -0.02em;
            background: linear-gradient(to right, #ffffff, #94a3b8);
            -webkit-background-clip: text;
            color: transparent;
        }

        h2 {
            font-size: 26px;
            font-weight: 700;
            margin-bottom: 20px;
            margin-top: 48px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            padding-bottom: 12px;
            color: #e2e8f0;
        }

        h3 {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 12px;
            margin-top: 32px;
            color: var(--primary-ink);
        }

        p {
            margin-bottom: 24px;
            color: var(--text-light);
            font-size: 16px;
        }

        ul {
            margin-bottom: 24px;
            color: var(--text-light);
            font-size: 16px;
            padding-left: 24px;
        }

        li {
            margin-bottom: 8px;
        }

        strong {
            color: #ffffff;
            font-weight: 600;
            text-shadow: 0 0 10px rgba(255, 255, 255, 0.1);
        }

        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 700;
            background: color-mix(in srgb, var(--primary) 12%, transparent);
            color: var(--primary-ink);
            margin-bottom: 16px;
            border: 1px solid color-mix(in srgb, var(--primary) 35%, transparent);
        }

        li .badge {
            margin-bottom: 0;
        }

        .badge-green {
            color: var(--success-ink);
            background: color-mix(in srgb, var(--success-ink) 12%, transparent);
            border-color: color-mix(in srgb, var(--success-ink) 35%, transparent);
        }

        .badge-amber {
            color: var(--warn-ink);
            background: color-mix(in srgb, var(--warn-ink) 12%, transparent);
            border-color: color-mix(in srgb, var(--warn-ink) 35%, transparent);
        }

        /* Code Blocks */
        pre {
            background: var(--code-bg);
            color: var(--code-text);
            padding: 20px;
            border-radius: 8px;
            font-family: 'Fira Code', 'Menlo', monospace;
            font-size: 13px;
            overflow-x: auto;
            margin-bottom: 24px;
            border: 1px solid #1e293b;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.5) inset;
        }

        code {
            font-family: 'Fira Code', 'Menlo', monospace;
            background: rgba(255, 255, 255, 0.05);
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 0.9em;
            color: #38bdf8;
            border: 1px solid rgba(56, 189, 248, 0.2);
        }

        pre code {
            background: transparent;
            padding: 0;
            color: inherit;
            border: none;
        }

        .info-box {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.05) 0%, rgba(0, 0, 0, 0) 100%);
            border: 1px solid var(--border);
            border-left: 4px solid var(--primary);
            padding: 20px 24px;
            border-radius: 8px;
            margin-bottom: 24px;
            box-shadow: 0 0 20px var(--primary-glow);
        }

        .info-box p:last-child {
            margin-bottom: 0;
        }

        .step-list {
            list-style: none;
            counter-reset: steps;
        }

        .step-item {
            position: relative;
            padding-left: 48px;
            margin-bottom: 32px;
        }

        .step-item::before {
            counter-increment: steps;
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            width: 30px;
            height: 30px;
            background: var(--primary-fill);
            border-radius: 4px;
            box-shadow: 0 0 15px var(--primary-glow);
            transform: rotate(45deg);
        }

        .step-item::after {
            content: counter(steps);
            position: absolute;
            left: 0;
            top: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            font-weight: 800;
            font-size: 14px;
            z-index: 10;
            text-shadow: 0 1px 3px rgba(0, 0, 0, 0.5);
        }

        /* Mobile Top Bar */
        .mobile-topbar {
            display: none;
            background: rgba(3, 7, 18, 0.8);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            padding: 12px 20px;
            border-bottom: 1px solid var(--border);
            position: sticky;
            top: 0;
            z-index: 50;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.5);
        }

        .mobile-menu-btn {
            background: none;
            border: none;
            border-radius: 8px;
            width: 40px;
            height: 40px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            color: var(--text);
            cursor: pointer;
        }

        .mobile-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .ai-prompt-box {
            background: var(--code-bg);
            border: 1px solid var(--border);
            border-radius: 8px;
            margin-top: 15px;
            overflow: hidden;
        }

        .ai-prompt-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding: 10px 12px 10px 16px;
            border-bottom: 1px solid var(--border);
            font-size: 13px;
            font-weight: 600;
            color: var(--text-light);
        }

        .ai-prompt-copy {
            background: var(--primary-fill);
            color: #fff;
            border: none;
            padding: 0 12px;
            min-height: 32px;
            border-radius: 6px;
            font-size: 13px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-family: var(--font-sans);
            font-weight: 600;
            white-space: nowrap;
        }

        #aiPromptText {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 13px;
            margin: 0;
            white-space: pre-wrap;
            overflow-wrap: break-word;
            line-height: 1.6;
            border: none;
            border-radius: 0;
            box-shadow: none;
        }

        @media (max-width: 1024px) {
            .docs-container {
                flex-direction: column;
            }

            .mobile-topbar {
                display: flex;
            }

            /* Links to #sections land below the sticky top bar */
            [id] {
                scroll-margin-top: 80px;
            }

            aside {
                position: fixed;
                left: -100%;
                top: 0;
                width: 300px;
                max-width: 85vw;
                height: 100vh;
                z-index: 100;
                /* hidden from Tab and screen readers while it is closed */
                visibility: hidden;
                transition: left 0.4s cubic-bezier(0.4, 0, 0.2, 1), visibility 0.4s;
                box-shadow: 20px 0 50px rgba(0, 0, 0, 0.8);
                background: rgba(3, 7, 18, 0.95);
            }

            aside.open {
                left: 0;
                visibility: visible;
            }

            .mobile-overlay {
                display: none;
                position: fixed;
                inset: 0;
                background: rgba(0, 0, 0, 0.7);
                z-index: 90;
                backdrop-filter: blur(4px);
                opacity: 0;
                transition: opacity 0.4s ease;
            }

            .mobile-overlay.open {
                display: block;
                opacity: 1;
            }

            main {
                padding: 30px 20px;
            }

            h1 {
                font-size: 32px;
            }

            h2 {
                font-size: 24px;
            }

            .logo-area {
                display: none;
            }

            /* Hide sidebar logo on mobile since it's in top bar */
            aside>div[style*="padding: 0 30px"] {
                padding: 20px !important;
                margin-top: 10px;
            }

        }
    </style>
</head>

<body class="light-mode">
    <script>
        // Use the saved theme, or the system setting when nothing is saved yet
        (function () {
            var saved = null;
            try { saved = localStorage.getItem('theme'); } catch (e) {}
            var dark = saved === 'dark' || (!saved && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (dark) document.body.classList.remove('light-mode');
        })();
    </script>
    <div class="mobile-topbar">
        <div class="logo-text" style="font-size: 20px;"><?= htmlspecialchars((string) setting('app_name', 'LaunchX')) ?> Docs</div>
        <div class="mobile-actions">
            <button type="button" class="theme-btn" onclick="toggleTheme()" aria-label="Dark mode" aria-pressed="false">
                <i class="fas fa-moon" aria-hidden="true"></i>
            </button>
            <button type="button" class="mobile-menu-btn" onclick="toggleMobileMenu()" aria-label="Menu" aria-expanded="false" aria-controls="docsSidebar">
                <i class="fas fa-bars" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <div class="mobile-overlay" onclick="toggleMobileMenu()"></div>

    <div class="docs-container">
        <aside id="docsSidebar" aria-label="Documentation">
            <div class="logo-area" style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <div class="logo-text"><?= htmlspecialchars((string) setting('app_name', 'LaunchX')) ?></div>
                    <div style="font-size: 12px; color: var(--text-light); font-weight: 500;">v<?= htmlspecialchars(defined('LAUNCHX_VERSION') ? LAUNCHX_VERSION : '') ?> documentation</div>
                </div>
                <button type="button" id="themeToggleBtn" class="theme-btn" onclick="toggleTheme()" aria-label="Dark mode" aria-pressed="false">
                    <i class="fas fa-moon" aria-hidden="true"></i>
                </button>
            </div>

            <div role="search" style="padding: 0 12px 24px 12px;">
                <label for="docsSearch" class="sr-only">Search the docs</label>
                <div style="position: relative;">
                    <i class="fas fa-search" aria-hidden="true"
                        style="position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: var(--text-light); font-size: 14px;"></i>
                    <input type="search" id="docsSearch" placeholder="Search the docs" autocomplete="off">
                </div>
            </div>

            <nav id="docsNav" aria-label="Sections">
                <div class="nav-group">
                    <div class="nav-title">Start here</div>
                    <a href="#intro" class="nav-link">Welcome to LaunchX</a>
                    <a href="#requirements" class="nav-link">Requirements</a>
                    <a href="#local-setup" class="nav-link">Local setup</a>
                    <a href="#vibe-ai" class="nav-link">Work with an AI coding agent</a>
                    <a href="#deploy-own" class="nav-link">Put it online with Project OWN (Open Web Node)</a>
                    <a href="#deployment" class="nav-link">Hosting and URL rewriting</a>
                </div>

                <div class="nav-group">
                    <div class="nav-title">Platform core</div>
                    <a href="#arch" class="nav-link">Folder structure</a>
                    <a href="#cron" class="nav-link">Scheduled jobs (cron)</a>
                    <a href="#developer-guidelines" class="nav-link">Developer guidelines</a>
                </div>

                <div class="nav-group">
                    <div class="nav-title">Admin reference</div>
                    <a href="#settings" class="nav-link">Admin settings</a>
                    <a href="#billing" class="nav-link">Billing and plans</a>
                    <a href="#discount-codes" class="nav-link">Discount codes</a>
                    <a href="#free-trials" class="nav-link">Free trials</a>
                    <a href="#teams" class="nav-link">Teams</a>
                    <a href="#plan-limits" class="nav-link">Plan limits and usage</a>
                    <a href="#failed-renewals" class="nav-link">Failed renewals</a>
                    <a href="#invoices" class="nav-link">Invoices</a>
                    <a href="#tax" class="nav-link">Tax by country</a>
                    <a href="#emails" class="nav-link">Email templates</a>
                    <a href="#languages" class="nav-link">Languages</a>
                </div>

                <div class="nav-group">
                    <div class="nav-title">Store and extras</div>
                    <a href="#store" class="nav-link">Store</a>
                    <a href="#explore" class="nav-link">Explore</a>
                    <a href="#extension" class="nav-link">Browser extension</a>
                </div>

                <div class="nav-group">
                    <div class="nav-title">Management tools</div>
                    <a href="#users" class="nav-link">Users and roles</a>
                    <a href="#affiliates" class="nav-link">Affiliate program</a>
                    <a href="#support" class="nav-link">Support tickets</a>
                </div>

                <div class="nav-group">
                    <div class="nav-title">Business insights</div>
                    <a href="#statistics" class="nav-link">Statistics</a>
                    <a href="#traffic" class="nav-link">Traffic</a>
                    <a href="#transactions" class="nav-link">Transactions</a>
                </div>

                <div class="nav-group">
                    <div class="nav-title">System utilities</div>
                    <a href="#filemanager" class="nav-link">File manager</a>
                    <a href="#backups" class="nav-link">Backups</a>
                    <a href="#activity" class="nav-link">Activity log</a>
                    <a href="#logs" class="nav-link">Error log</a>
                    <a href="#notifications" class="nav-link">Broadcasts and push</a>
                </div>
            </nav>
        </aside>

        <main>
            <section id="intro">
                <span class="badge">SaaS starter kit</span>
                <h1>Welcome to <?= htmlspecialchars((string) setting('app_name', 'LaunchX')) ?></h1>
                <p><?= htmlspecialchars((string) setting('app_name', 'LaunchX')) ?> is a SaaS starter kit built
                    with plain PHP. It gives you a small, fast base that you can start changing right away. It's made
                    for developers who want to skip the setup and get on with building their own features.</p>

                <div class="info-box">
                    <strong>Small by design:</strong> no framework, no Composer or npm packages and no build step. Just
                    PHP and MySQL, with parts you can change: subscriptions and payments, a store, affiliates, support
                    tickets, passkeys, two-step and SSO sign-in, an API with webhooks, push notifications and an installable app
                    (PWA).
                </div>
            </section>

            <section id="requirements">
                <h2>Requirements</h2>
                <p>To run LaunchX on your computer or on a server, you need:</p>
                <ul>
                    <li><strong>PHP:</strong> 8.1 or newer</li>
                    <li><strong>Database:</strong> MySQL 8.0 or newer, or MariaDB 10.4 or newer</li>
                    <li><strong>Web server:</strong> Apache (with mod_rewrite) or Nginx</li>
                    <li><strong>Tools:</strong> On Windows, <a href="https://zaimzamzuri.github.io/own-devkit/">OWN DevKit</a>
                        (free) installs PHP and MariaDB for you and serves the project at <code>FOLDER.localhost</code>.
                        Any other PHP and MySQL setup works too.
                    </li>
                </ul>
            </section>

            <section id="local-setup">
                <h2>Local setup</h2>
                <p>LaunchX is ready for development as it comes. Follow these steps to get it running.
                </p>

                <div class="step-list">
                    <div class="step-item">
                        <h3>1. Prepare your environment</h3>
                        <p><strong>With OWN DevKit (Windows):</strong> install it in PowerShell, add the project folder
                            in <em>Projects</em>, and let it install PHP and MariaDB. It serves the
                            <code>public</code> folder at <code>FOLDER.localhost</code>.</p>
                        <pre>irm https://github.com/zaimzamzuri/own-devkit/releases/latest/download/install.ps1 | iex</pre>
                        <p><strong>With anything else:</strong> point your web server at the <code>/public</code>
                            folder and make sure MySQL or MariaDB is running.</p>
                        <p>Then copy <code>config.example.php</code> to <code>config.php</code> and fill in the
                            database name, user and password.</p>
                    </div>
                    <div class="step-item">
                        <h3>2. Build the database and make your admin</h3>
                        <p>Open a terminal in the project folder and run:</p>
                        <pre>php migrate.php
php seed.php
php create-admin.php</pre>
                        <p><code>migrate</code> builds the tables, <code>seed</code> fills in the default settings,
                            plans and email templates, and <code>create-admin</code> asks for your name, email and a
                            password, then makes your admin account. No account is made with a password anyone knows.</p>
                    </div>
                    <div class="step-item">
                        <h3>3. Sign in and build</h3>
                        <p>Sign in at <code>/login</code> with the admin you just made. Members sign up on
                            <code>/register</code>. Then start changing the code: each feature is its own controller
                            and views, ready for your own logic.</p>
                    </div>
                    <div class="step-item" id="vibe-ai">
                        <h3>4. Work with an AI coding agent</h3>
                        <p>This step is optional. If you use an AI coding agent (such as Windsurf, Cursor or
                            Antigravity), paste this prompt first so it follows the project's structure:</p>
                        <div class="ai-prompt-box">
                            <div class="ai-prompt-head">
                                <span id="aiPromptLabel">Starting prompt</span>
                                <button type="button" class="ai-prompt-copy" onclick="copyAiPrompt(this)" aria-describedby="aiPromptLabel">
                                    <i class="fas fa-copy" aria-hidden="true"></i> <span>Copy prompt</span>
                                </button>
                            </div>
                            <pre id="aiPromptText">Before you change anything, read AGENTS.md and follow the rules in /.agents/rules/*.md.

Make the MySQL database if it doesn't exist yet (check that these details in config.php are right):
define('DB_HOST', 'localhost');
define('DB_NAME', 'launchx');
define('DB_USER', 'root');
define('DB_PASS', '');

Then run php migrate.php and php seed.php, then php create-admin.php.</pre>
                        </div>
                    </div>
                    <div class="step-item">
                        <h3>5. Read the development rules</h3>
                        <p>Before you change the code, read <code>AGENTS.md</code> (how the code fits together) and the
                            rules in the <code>/.agents/rules/</code> folder:</p>
                        <ul style="margin-top: 10px;">
                            <li><strong><code>development.md</code></strong>: plain PHP only. No frameworks, and no
                                Composer or npm packages, so the app stays small and fast.</li>
                            <li><strong><code>db-changes.md</code></strong>: every change to the database is a numbered
                                migration file with <code>up()</code> and <code>down()</code> methods, run with
                                <code>php migrate.php</code>. Never change the tables by hand.
                            </li>
                            <li><strong><code>payment-gateways.md</code></strong>: how the built-in payment services
                                (Stripe and Bayarcash) are connected to checkout. To add another payment method, see
                                <a href="#modular-payments">Adding a payment method</a>.</li>
                        </ul>
                        <p style="margin-top: 10px;">Following these rules keeps the code easy to understand for any
                            developer or AI agent.</p>
                    </div>
                </div>
            </section>

            <section id="deploy-own">
                <h2>Put it online with Project OWN (Open Web Node)</h2>
                <p><a href="https://zaimzamzuri.github.io/project-own/">Project OWN (Open Web Node)</a> is a free
                    server panel you install on your own Linux server. It makes the site, the database and the HTTPS
                    certificate, and deploys from Git, so none of the web server setup in the next section is needed.</p>
                <div class="step-list">
                    <div class="step-item">
                        <h3>1. Install the panel on your server</h3>
                        <pre>curl -fsSL https://zaimzamzuri.github.io/project-own/install | sudo bash</pre>
                    </div>
                    <div class="step-item">
                        <h3>2. Make the site and its database</h3>
                        <p>In the panel, add a <strong>PHP</strong> site (PHP 8.1 or newer) for your domain, with the
                            web root set to <code>public</code>, and add a <strong>MariaDB</strong> database for it.</p>
                    </div>
                    <div class="step-item">
                        <h3>3. Deploy from Git</h3>
                        <p>Point the site's deploys at your repository. Keep these in the site's shared folder, so every
                            deploy keeps them:</p>
                        <ul style="margin-top: 10px;">
                            <li><code>config.php</code>: your database details and keys</li>
                            <li><code>public/uploads/</code>: pictures uploaded from the admin (logo, favicon, products)</li>
                            <li><code>backups/</code>, <code>tmp/</code> and <code>config/</code></li>
                            <li><code>database/system_errors.sqlite</code>: the error log</li>
                        </ul>
                    </div>
                    <div class="step-item">
                        <h3>4. Set it up once</h3>
                        <p>Copy <code>config.example.php</code> to <code>config.php</code> in the shared folder and fill
                            in the database details, <code>APP_URL</code> (your <code>https://</code> address) and a long,
                            random <code>CRON_SECRET</code>. Then, in the site's folder:</p>
                        <pre>php migrate.php
php seed.php
php create-admin.php</pre>
                        <p>Run <code>php migrate.php</code> again after each deploy that brings new migrations.</p>
                    </div>
                    <div class="step-item">
                        <h3>5. Add the hourly task</h3>
                        <p>Add a scheduled task in the panel that runs every hour:</p>
                        <pre>curl -s "https://your-domain/run-cron?key=YOUR_CRON_SECRET"</pre>
                    </div>
                </div>
                <div class="info-box">
                    <strong>From OWN DevKit:</strong> <em>Publish</em> on a project sends it to your Project OWN server,
                    and can make the site and its database there for you.
                </div>
            </section>

            <section id="deployment">
                <h2>Hosting and URL rewriting</h2>
                <p>Use this section when you host <?= htmlspecialchars((string) setting('app_name', 'LaunchX')) ?>
                    yourself, for example on a server where you manage Nginx, or with aaPanel. Every request goes to one
                    file, <code>public/index.php</code>, which matches the address against <code>routes.php</code>. Your
                    web server needs <strong>one rewrite rule</strong> for this. Without it, <strong>every page except
                    the home page returns 404</strong> (or the browser downloads PHP files). Set it once and every page
                    works.</p>

                <div class="info-box" style="border-left-color: #ef4444;">
                    <strong><i class="fas fa-shield-halved"></i> Most important: the web root must be <code>/public</code>.</strong>
                    <p style="margin-top: 8px; margin-bottom: 0;">The app loads <code>config.php</code> (your database
                        password and payment keys) from <em>one level above</em> the web root. Point your site at the
                        project's <code>/public</code> folder, <strong>never</strong> at the project folder itself.
                        Otherwise anyone on the internet can download <code>https://yoursite.com/config.php</code>.</p>
                </div>

                <h3>The rewrite rule (Nginx)</h3>
                <p>This does on Nginx what the <code>.htaccess</code> file in <code>/public</code> does on
                    Apache:</p>
                <pre>location / {
    try_files $uri $uri/ /index.php?$query_string;
}</pre>
                <p>It means: <em>serve the file if it exists</em> (<code>$uri</code>, so CSS, JavaScript and images
                    load straight from disk, without PHP). Otherwise, pass the request to <code>index.php</code> and keep
                    the query string. The router reads the path from <code>REQUEST_URI</code>, so you do
                    <strong>not</strong> need the <code>index.php/$1</code> (PATH_INFO) form that the Apache rule uses.</p>

                <h3>Full Nginx server block</h3>
                <p>For a server where you manage Nginx yourself. Change <code>server_name</code>, the <code>root</code>
                    path and the PHP-FPM socket to match your server.</p>
                <pre>server {
    listen 80;
    server_name yoursite.com www.yoursite.com;

    # Document root points at public/, never the project root.
    root /www/wwwroot/launchx/public;
    index index.php;

    client_max_body_size 64M;   # >= PHP upload_max_filesize (File Manager / backups)

    # --- The rewrite ---
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # --- Execute PHP (try_files only routes the request; FPM runs it) ---
    location ~ \.php$ {
        try_files $uri /index.php?$query_string;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;     # or 127.0.0.1:9000
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_param HTTP_X_FORWARDED_PROTO $scheme;   # correct HTTPS links + secure cookies
    }

    # --- Hardening: never serve dotfiles, but keep ACME for SSL renewal ---
    location ~ /\.(?!well-known).* { deny all; }
}</pre>
                <div class="info-box">
                    <strong>Why you need the <code>location ~ \.php$</code> block.</strong>
                    <p style="margin-top: 8px; margin-bottom: 0;"><code>try_files</code> only decides <em>which</em>
                        file answers a request. It doesn't run PHP. Without a <code>fastcgi_pass</code> block, Nginx
                        sends <code>index.php</code> to the browser as a <strong>download</strong> instead of running
                        it.</p>
                </div>

                <h3>aaPanel, step by step</h3>
                <p>aaPanel writes the Nginx settings for you. You only set two things: the <strong>running
                    directory</strong> and the <strong>URL rewrite</strong>. aaPanel's default site settings already run
                    PHP and block dotfiles, so you don't add those blocks yourself.</p>
                <div class="step-list" style="margin-top: 24px;">
                    <div class="step-item">
                        <h3>Create the site</h3>
                        <p><strong>Website → Add site.</strong> Enter your domain and choose <strong>PHP 8.1 or
                            newer</strong>. Then upload the project, or <code>git clone</code> it, to a folder such as
                            <code>/www/wwwroot/launchx</code>. This is the project folder, which holds both
                            <code>config.php</code> and the <code>public/</code> folder.</p>
                    </div>
                    <div class="step-item">
                        <h3>Set the running directory to <code>/public</code></h3>
                        <p><strong>Website → (your site) → Settings → Site directory → Running directory → choose
                            <code>/public</code> → Save.</strong> This is the most important step: it keeps
                            <code>config.php</code> private. If you skip it, every page returns 404 and anyone can
                            download your secrets.</p>
                    </div>
                    <div class="step-item">
                        <h3>Add the URL rewrite</h3>
                        <p><strong>Website → (your site) → Settings → URL Rewrite.</strong> Pick the
                            <strong>Laravel</strong> preset (it is the same rule) or paste this rule:</p>
                        <pre>location / {
    try_files $uri $uri/ /index.php?$query_string;
}</pre>
                        <p>Save. aaPanel writes the rule to the site's rewrite file and reloads Nginx. Always use this
                            box: don't edit <code>location /</code> in the main site settings by hand, because aaPanel
                            overwrites it.</p>
                    </div>
                    <div class="step-item">
                        <h3>Turn on HTTPS</h3>
                        <p><strong>Website → (your site) → SSL → Let's Encrypt → Apply, then turn on "Force
                            HTTPS".</strong> The rule that blocks dotfiles still lets
                            <code>.well-known/acme-challenge</code> through, so certificate renewals keep working.</p>
                    </div>
                </div>

                <h3>HTTPS and reverse proxies</h3>
                <p>On every real server, set <code>APP_URL</code> in <code>config.php</code> to your
                    <code>https://</code> address. Links in emails, redirects and the callback addresses for sign-in
                    providers are built from it. When it is empty, the address is taken from the request, which is only
                    safe on your own computer. The session cookie is marked secure when the request came over HTTPS, so
                    behind Cloudflare, a load balancer or Nginx in front of Apache, the server in front
                    <strong>must</strong> pass on these headers:</p>
                <pre>proxy_set_header X-Forwarded-Proto $scheme;
proxy_set_header X-Forwarded-Host  $host;
proxy_set_header Host              $host;</pre>
                <p>Run the app at the root of a domain or a subdomain, not in a subfolder: the router reads the whole
                    path.</p>

                <h3>Payment webhooks</h3>
                <p>Payment services report payments to these addresses: Stripe to
                    <code>POST /subscription/stripe-webhook</code>, Bayarcash to <code>POST /subscription/webhook</code>
                    (store orders: <code>POST /store/webhook</code>), and payment methods you add to
                    <code>/pay/{id}/notify</code>. They are not files on disk, so the same <code>try_files</code> rule
                    sends them to <code>index.php</code>, and no extra Nginx rule is needed. Make sure they can be reached
                    over public HTTPS and aren't blocked by a <code>deny</code> or password rule.</p>

                <h3>Troubleshooting</h3>
                <ul style="margin-top: 10px;">
                    <li><strong>The home page works, every other address returns 404:</strong> the
                        <code>try_files</code> rewrite is missing. Add it (aaPanel: the URL Rewrite box) and reload
                        Nginx.</li>
                    <li><strong>The browser downloads <code>index.php</code> or shows PHP code:</strong> there is no
                        <code>location ~ \.php$</code> block, or no PHP version is set for the site.</li>
                    <li><strong>"No input file specified.":</strong> <code>root</code> doesn't point at
                        <code>/public</code>, or <code>SCRIPT_FILENAME</code> is wrong.</li>
                    <li><strong><code>config.php</code> downloads with your database password:</strong> the web root is
                        the project folder. Set the running directory to <code>/public</code>, then change the leaked
                        passwords and keys at once.</li>
                    <li><strong>Links start with <code>http://</code> on an HTTPS site:</strong> set
                        <code>APP_URL</code> in <code>config.php</code>, and pass the forwarded scheme (the proxy headers
                        above).</li>
                    <li><strong>Pages have no styles (CSS or JavaScript return 404):</strong> the web root isn't
                        <code>/public</code>, so the files in <code>public/assets</code> can't be found.</li>
                </ul>

                <div class="info-box" style="margin-top: 24px;">
                    <strong><i class="fas fa-circle-check"></i> Check that it works:</strong>
                    <pre style="margin-top: 12px; margin-bottom: 0;">nginx -t && systemctl reload nginx        # config valid + reloaded
curl -I https://yoursite.com/login         # expect 200/302, not 404
curl -I https://yoursite.com/config.php    # MUST be 403/404, never 200</pre>
                </div>
            </section>

            <section id="arch">
                <h2>Folder structure</h2>
                <p>There is no framework, so the code is easy to follow. The main folders and files are:</p>
                <ul style="margin-top: 10px;">
                    <li><strong><code>/public</code>:</strong> The only folder the web can reach. Its
                        <code>index.php</code> loads everything else and runs the route.
                    </li>
                    <li><strong><code>/public/assets</code>:</strong> Files that ship with the app, such as the icons and
                        <code>lx-chart.js</code>, which draws the admin charts (no chart library is used).</li>
                    <li><strong><code>/public/uploads</code>:</strong> Pictures uploaded from the admin (logo, favicon,
                        app icons, products). Uploads are never saved in <code>/public/assets</code>.</li>
                    <li><strong><code>/routes.php</code>:</strong> Every address, and the controller method that answers
                        it.</li>
                    <li><strong><code>/controllers</code>:</strong> The code that handles requests. Plain classes.
                    </li>
                    <li><strong><code>/views</code>:</strong> HTML templates (PHP files). <code>/views/layout.php</code>
                        is the shell around every page.</li>
                    <li><strong><code>/services</code>:</strong> Code that talks to other services: Stripe, Bayarcash,
                        Firebase, sign-in providers and webhooks.</li>
                    <li><strong><code>/payments</code>:</strong> Payment methods you add (see
                        <a href="#modular-payments">Adding a payment method</a>).</li>
                    <li><strong><code>/helpers.php</code>:</strong> Shared functions (such as
                        <code>setting()</code>, <code>url()</code>, <code>view()</code>).
                    </li>
                    <li><strong><code>/database</code>:</strong> Migrations, seeders and the error log
                        (<code>system_errors.sqlite</code>).</li>
                </ul>
            </section>

            <section id="cron">
                <h2>Scheduled jobs (cron)</h2>
                <p>LaunchX runs all its scheduled jobs from one address, <code>/run-cron</code>. You only need to set up
                    <strong>one scheduled task</strong> that calls this address every hour. Set a long, random
                    <code>CRON_SECRET</code> in <code>config.php</code> and add it to the address as
                    <code>?key=</code>: other callers then get a 404. While <code>CRON_SECRET</code> is empty, anyone who
                    finds the address can make the jobs run.</p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong><i class="fas fa-microchip"></i> What each run does:</strong>
                    <p style="margin-top: 10px;">Each time the address is called, LaunchX runs these jobs when they are
                        due:</p>
                    <ul style="margin-top: 10px;">
                        <li style="margin-bottom: 15px;">
                            <strong>1. Plan reminders:</strong>
                            <ul style="margin-top: 5px; font-size: 13px; color: var(--text-2);">
                                <li>Sends the "Plan expiry warning" email to members whose plan ends in about
                                    <strong>3 days</strong>.</li>
                                <li>Sends the "Plan expired" email, and the <code>subscription.expired</code> webhook,
                                    for members whose end date has passed. Their access already ended on that date: an
                                    account counts as paid only while its end date is in the future.
                                </li>
                            </ul>
                        </li>
                        <li style="margin-bottom: 15px;">
                            <strong>2. Affiliate payouts:</strong>
                            <ul style="margin-top: 5px; font-size: 13px; color: var(--text-2);">
                                <li>On or after your <strong>monthly payout day</strong>, it finds the affiliates whose
                                    unpaid earnings reach the <strong>minimum payout</strong>.</li>
                                <li>It makes a payout for each of them with the status "Processing", which you see on
                                    the Payouts page. This happens once a month.</li>
                            </ul>
                        </li>
                        <li style="margin-bottom: 15px;">
                            <strong>3. Backups:</strong>
                            <ul style="margin-top: 5px; font-size: 13px; color: var(--text-2);">
                                <li>Checks the database and files schedules you set on the Backups page.</li>
                                <li>When a backup is due, it starts it in the background and saves it in the
                                    <code>/backups</code> folder.</li>
                            </ul>
                        </li>
                        <li style="margin-bottom: 15px;">
                            <strong>4. Webhook retries:</strong>
                            <ul style="margin-top: 5px; font-size: 13px; color: var(--text-2);">
                                <li>Sends again the webhooks that failed and are due for another try.</li>
                            </ul>
                        </li>
                    </ul>
                </div>

                <div class="info-box"
                    style="background: rgba(245, 158, 11, 0.05); border-color: rgba(245, 158, 11, 0.1); margin-bottom: 30px;">
                    <strong><i class="fas fa-user-check"></i> If the scheduled task is missing:</strong>
                    <p style="margin-top: 5px;">Some jobs also run when people open these pages, so they still happen
                        when the scheduled task isn't set up or fails. Plan reminder emails and webhook retries need the
                        scheduled task.
                    </p>
                    <ul style="margin-top: 10px; margin-bottom: 1px; font-size: 13px;">
                        <li><code>/dashboard</code>: affiliate payouts and backups, when a signed-in user opens their
                            dashboard.</li>
                        <li><code>/affiliate</code>: affiliate payouts, when an affiliate opens their page.</li>
                    </ul>
                </div>

                <h3>Checking that jobs ran</h3>
                <p>Open <strong>Admin &gt; System &gt; Cron logs</strong>. It shows the full address to call (with your
                    key) and lists every run:</p>
                <ul style="margin-top: 10px; margin-bottom: 30px;">
                    <li><strong>Status:</strong> whether the run worked or failed.</li>
                    <li><strong>Took:</strong> how long the jobs took (usually under a second).</li>
                    <li><strong>Response:</strong> the details of the run, as JSON.</li>
                </ul>

                <div class="info-box" style="background: rgba(139, 92, 246, 0.05); border-color: var(--primary-ink); margin-bottom: 40px;">
                    <strong><i class="fas fa-lightbulb"></i> For developers:</strong>
                    <p style="margin-top: 5px; margin-bottom: 0;">To add a scheduled job, call your function inside the <code>runCron()</code> method in <code>controllers/HomeController.php</code>.</p>
                </div>

                <div class="step-list">
                    <div class="step-item">
                        <h3>Option A: a scheduled task on your server (cPanel, DirectAdmin)</h3>
                        <p>The best choice when your hosting has it. Run it <strong>every hour</strong>. If you use
                            webhooks, run it <strong>every 5 minutes</strong> instead: failed deliveries are sent again
                            at the first run after they are due. Use this command:</p>
                        <pre style="margin-top: 15px;">curl -s "https://your-domain.com/run-cron?key=YOUR_CRON_SECRET" > /dev/null 2>&1</pre>
                    </div>

                    <div class="step-item" style="margin-top: 30px;">
                        <h3>Option B: an online cron service (cron-job.org, EasyCron)</h3>
                        <p>If your hosting has no scheduled tasks, use a free service such as
                            <strong>cron-job.org</strong>:
                        </p>
                        <ol style="margin-top: 10px; padding-left: 20px; font-size: 14px; color: var(--text-2);">
                            <li style="margin-bottom: 8px;">Make a new job with the address
                                <code>https://your-domain.com/run-cron?key=YOUR_CRON_SECRET</code>.
                            </li>
                            <li style="margin-bottom: 8px;">Set how often it runs (for example every 15 minutes, or every
                                hour).</li>
                            <li>Turn on the service's run history, so you can see that it reaches your site.</li>
                        </ol>
                    </div>
                </div>
            </section>

            <section id="developer-guidelines">
                <h2>Developer guidelines</h2>
                <p>If you change or extend the LaunchX code, follow these rules so it stays simple and stable.
                    <code>AGENTS.md</code> explains how the code fits together. To connect other apps, LaunchX has a JSON
                    API and signed webhooks: turn them on under <strong>Admin &gt; System &gt; Developer</strong>, and
                    each member makes their own API keys on their profile page. The full reference is
                    <code>docs/API.md</code> in the project.</p>

                <div class="info-box">
                    <strong>Plain PHP only</strong>
                    <p style="margin-top: 8px;">Don't add a framework (full-stack or micro), and don't add Composer or
                        npm packages unless you really need one. The app is meant to stay small, fast and without
                        outside dependencies.</p>
                </div>

                <h3>Database changes</h3>
                <p>Never change the database tables by hand, with an SQL tool or with a one-off script. Every change
                    <strong>must</strong> be a migration:
                </p>
                <ol class="step-list" style="margin-top: 24px;">
                    <li class="step-item">Add a new PHP file in <code>database/migrations/</code>, numbered after the
                        last one (for example <code>010_add_status.php</code>).
                    </li>
                    <li class="step-item">The file returns an anonymous class with <code>up($pdo)</code> and
                        <code>down($pdo)</code> methods that run your SQL.
                    </li>
                    <li class="step-item">Run it with <code>php migrate.php</code>. <code>php migrate.php rollback</code>
                        undoes the last batch.
                    </li>
                </ol>

                <h3 id="debug-mode">Debug mode and error handling</h3>
                <p>LaunchX has two kinds of debug output, for development and for finding problems:
                </p>
                <ul style="margin-top: 10px; margin-bottom: 24px;">
                    <li style="margin-bottom: 12px;"><strong>1. Debug mode:</strong> the <strong>Debug mode</strong>
                        button on <strong>Admin &gt; System &gt; Errors</strong>. It creates the file
                        <code>/database/debug_mode.on</code>. While it is on, errors show the PHP message and stack trace
                        instead of the error page. <em>Turn it off on a live site.</em></li>
                    <li style="margin-bottom: 12px;"><strong>2. Payment debug mode:</strong> a switch on <strong>Admin
                            &gt; System &gt; Settings &gt; Payment Gateways</strong>. When a buyer comes back from Stripe
                        or Bayarcash, their plan page shows a "Payment Debug Info" card with the data the payment service
                        sent back and, for Bayarcash, whether the checksum matched. Buyers see this card too, so turn it
                        off when you are done.</li>
                </ul>

                <h3 id="modular-payments">Adding a payment method</h3>
                <p>Stripe and Bayarcash are built in. Any other payment service is added as one PHP file in the
                    <code>payments/</code> folder. LaunchX finds the file by itself: you don't change any other file.</p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong>How to add one:</strong>
                    <ul style="margin-top: 15px;">
                        <li style="margin-bottom: 10px;"><strong>Step 1: Get the blueprint</strong><br>
                            On <strong>Admin &gt; System &gt; Settings &gt; Payment Gateways</strong>, click
                            <strong>Add a payment method</strong>. It gives a guide, ready to paste into an AI assistant.
                            Its template is <code>docs/PAYMENT_GATEWAY_BLUEPRINT.md</code>, and
                            <code>payments/examples/ExampleGateway.php</code> is a complete example.
                        </li>

                        <li style="margin-bottom: 10px;"><strong>Step 2: Write the class</strong><br>
                            <code>payments/{Name}Gateway.php</code> holds one class, <code>{Name}Gateway</code>, that
                            extends <code>PaymentGateway</code> (<code>services/PaymentGateway.php</code>). It says what
                            it is (<code>id()</code>, <code>name()</code>, the <code>currencies()</code> it takes, the
                            <code>fields()</code> the admin fills in), starts a payment (<code>start()</code> returns the
                            address of the payment page), and checks a result with the payment service
                            (<code>confirm()</code>).
                        </li>

                        <li style="margin-bottom: 10px;"><strong>Step 3: The addresses</strong><br>
                            The payment service sends buyers back to <code>/pay/{id}/return</code> and its notifications
                            to <code>/pay/{id}/notify</code>. LaunchX then checks the order, the amount and the currency,
                            and grants the plan or delivers the product once.
                        </li>

                        <li><strong>Step 4: Turn it on</strong><br>
                            Upload the file to <code>payments/</code>, fill in its fields on the Payment Gateways card and
                            switch it on. A file that can't load is switched off, and the reason shows in Settings and on
                            <strong>Admin &gt; System &gt; Errors</strong>.
                        </li>
                    </ul>
                </div>
            </section>

            <section id="settings">
                <h2>Admin settings</h2>
                <p>Most of the platform is set up on <strong>Admin &gt; System &gt; Settings</strong>. Each card
                    saves on its own. Below is what the cards do. Three cards are explained elsewhere on this page:
                    <a href="#two-step">Two-step sign-in</a> (and <a href="#passkeys">passkeys</a>), <a href="#users">Social and SSO sign-in</a> and the
                    <a href="#affiliates">Affiliate Program</a>. Two more are short: <strong>Cloudflare Turnstile</strong>
                    adds a CAPTCHA to the sign-in and sign-up pages, and <strong>Extension</strong> names and brands the
                    browser extension that members download.</p>

                <div class="mini-toc">
                    <strong>On this page:</strong>
                    <ul
                        style="margin-top: 10px; list-style: none; padding-left: 0; display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                        <li><a href="#settings-identity"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 1. Identity and theme</a></li>
                        <li><a href="#settings-pixel"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 2. Pixels and ads tracking</a></li>
                        <li><a href="#settings-plans"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 3. Billing, pricing and plans</a></li>
                        <li><a href="#settings-announcement"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 4. Announcement banner</a></li>
                        <li><a href="#settings-promo"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 5. Full-page promo banner</a></li>
                        <li><a href="#settings-gateways"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 6. Payment gateways</a></li>
                        <li><a href="#settings-pwa"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 7. Install as app (PWA)</a></li>
                        <li><a href="#settings-push"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 8. Push notifications (FCM)</a>
                        </li>
                        <li><a href="#settings-campaign"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 9. Sales campaign</a></li>
                        <li><a href="#settings-maintenance"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 10. Maintenance mode</a></li>
                        <li><a href="#settings-email"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 11. Email and SMTP</a></li>
                        <li><a href="#settings-analytics"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 12. Visitor countries (IPinfo)</a></li>
                        <li><a href="#settings-legal"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 13. Legal pages</a></li>
                        <li><a href="#settings-consent"><i class="fas fa-chevron-right"
                                    style="font-size: 10px; margin-right: 5px;"></i> 14. Ads and analytics consent</a></li>
                    </ul>
                </div>

                <div class="settings-doc">
                    <h3 id="settings-identity">1. Identity and theme</h3>
                    <p>Your app's name, look, currency and search details:</p>
                    <ul style="margin-top: 10px; margin-bottom: 20px;">
                        <li><strong>Public home page and documentation page:</strong> turn each one on or off. With the
                            home page off, visitors go to the sign-in page. With this page off, visitors go to the home
                            page; admins can still open <code>/docs</code>.</li>
                        <li><strong>App name and favicon:</strong> the name shows in the top bar and the browser tab.
                            The favicon can be PNG, ICO, JPG or WebP.</li>
                        <li><strong>Primary accent color:</strong> pick a color or type a hex code (for example
                            <code>#8b5cf6</code>). Buttons and links use it.
                        </li>
                        <li><strong>Application timezone:</strong> for example <code>America/New_York</code>. Dates,
                            times and charts use it.</li>
                        <li><strong>Default country and phone number at sign-up:</strong> the country chosen first on
                            the sign-up form, and whether the phone number is needed or only asked for.</li>
                        <li><strong>Currency:</strong> the code (for example <code>USD</code>), the symbol
                            (<code>$</code>) and whether the symbol goes before or after the amount. With
                            <strong>Currency by sign-up address</strong>, members who sign up at
                            <code>/register/{region}</code> get that region's currency.</li>
                        <li><strong>SEO meta title and description:</strong> what search engines show for your
                            site.</li>
                        <li><strong>Sharing logo and sharing banner:</strong> a small logo, and a 1200 × 630 pixel
                            image. Apps such as WhatsApp or Discord show the banner when someone shares your link.</li>
                    </ul>
                    <p>Pictures you upload here, and on the other cards, are saved in <code>public/uploads/</code>, so
                        updating LaunchX never overwrites them.</p>

                    <h3 id="settings-pixel">2. Pixels and ads tracking</h3>
                    <p>Meta and TikTok pixels for three groups of visitors. LaunchX adds your pixel IDs to the pages,
                        and can also report purchases from the server. Pixels and scripts load only for visitors who
                        may be tracked: see <a href="#settings-consent">Ads and analytics consent</a>.</p>

                    <ul style="margin-top: 10px; margin-bottom: 20px;">
                        <li><strong>Domain verification:</strong> the <code>facebook-domain-verification</code> meta
                            tag for the whole site. Paste the code or the whole meta tag from Meta.
                        </li>
                    </ul>

                    <div class="info-box" style="margin-bottom: 20px;">
                        <strong>The three groups:</strong>
                        <ul style="margin-top: 10px;">
                            <li><strong>1. Cold audience:</strong> visitors to the public home page. Sends
                                <code>PageView</code> (Meta) and <code>Page</code> (TikTok) events.
                            </li>
                            <li><strong>2. Registered audience:</strong> signed-in members on the dashboard pages and
                                the plans page (<code>/subscription</code>). Sends <code>PageView</code> events, with
                                their email and name (hashed) to help match them.</li>
                            <li><strong>3. Paid audience:</strong> members with an active plan, on the same pages. When
                                it is off or empty, the registered audience pixels are used.</li>
                        </ul>
                    </div>

                    <p><strong>Plan purchases:</strong> after paying for a plan, the buyer comes back to the plans page.
                        If their return is what confirms the payment, the members' pixels there send
                        <code>Purchase</code> (Meta) and <code>PlaceAnOrder</code> (TikTok) once, with the order number
                        as the event ID. If the payment service's notification confirmed it first, only the server
                        reports it (when an access token is set). Store pages have their own pixels: see
                        <a href="#store">Store</a>.</p>

                    <p><strong>Meta and TikTok fields:</strong></p>
                    <ul style="margin-top: 10px; margin-bottom: 20px;">
                        <li><strong>Pixel ID:</strong> from the events manager of Meta or TikTok.</li>
                        <li><strong>Test code:</strong> use it while you set things up, to see events in the "Test
                            events" tab of the events manager. Remove it when it works.</li>
                        <li><strong>Access token:</strong> lets the server report purchases straight to Meta
                            (Conversions API) or TikTok (Events API), so they are counted even when a browser blocks the
                            pixel.</li>
                    </ul>

                    <p><strong>Custom scripts:</strong> each group has its own "Custom script" box, for Google Tag
                        Manager or any other script that should load only for that group.</p>

                    <h3 id="settings-plans">3. Billing, pricing and plans</h3>
                    <p><strong>Billing &amp; SaaS Settings</strong> turns paying features on or off. They are off after
                        a fresh <code>php seed.php</code>. While they are off, every signed-in user has full access, and
                        the cards for pricing, discounts, payment gateways, affiliates and sales campaigns are hidden.
                        <strong>Pricing Model Configuration</strong> chooses how people pay: a price per day for as many
                        days as they pick, or fixed plans. <strong>Subscription Discounts</strong> lowers the daily price
                        for longer periods. Fixed plans are made on <strong>Admin &gt; Insights &gt; Plans</strong> (see
                        <a href="#manage-plans">Manage plans</a>).</p>

                    <h3 id="settings-announcement" style="margin-top: 30px;">4. Announcement banner</h3>
                    <p>A bar of scrolling text at the top of the dashboard. Fields:</p>
                    <ul style="margin-top: 10px; margin-bottom: 20px;">
                        <li><strong>Text:</strong> for example "Planned maintenance tonight at 12 AM".</li>
                        <li><strong>Button text and URL:</strong> for example "Read more" and
                            <code>https://discord.gg/...</code></li>
                        <li><strong>Colors:</strong> the background, text and button colors.</li>
                    </ul>

                    <h3 id="settings-promo">5. Full-page promo banner</h3>
                    <p>A picture that opens over the dashboard each time a member opens it. They can close it, and tick
                        a box to hide it for the rest of the day. Fields:</p>
                    <ul style="margin-top: 10px; margin-bottom: 20px;">
                        <li><strong>Promo image:</strong> for example a poster for a sale.</li>
                        <li><strong>Redirect URL (optional):</strong> where a click on the picture goes (for example
                            <code>/subscription</code>).
                        </li>
                    </ul>

                    <h3 id="settings-gateways">6. Payment gateways</h3>
                    <p>Turn Stripe or Bayarcash on and fill in their keys. Each one has live keys, test keys and a
                        <strong>Sandbox mode</strong> switch that picks the test keys. To add another payment service,
                        use <strong>Add a payment method</strong> on this card (see <a href="#modular-payments"
                            style="color: var(--primary-ink);">Adding a payment method</a>).</p>
                    <div class="step-list" style="margin-bottom: 20px;">
                        <div class="step-item">
                            <h4>Stripe</h4>
                            <p><strong>Live mode:</strong><br>
                                1. Sign in to your <a href="https://dashboard.stripe.com/" target="_blank"
                                    style="color: var(--primary-ink);">Stripe Dashboard</a>.<br>
                                2. Make sure test mode is off.<br>
                                3. Go to <strong>Developers > API keys</strong> and copy the <code>pk_live_</code> and
                                <code>sk_live_</code> keys.<br>
                                4. Under <strong>Developers > Webhooks</strong>, add an endpoint with the
                                <strong>Webhook endpoint URL</strong> shown on this card, for the events
                                <code>checkout.session.completed</code> and <code>invoice.paid</code>. For subscriptions,
                                add <code>invoice.payment_failed</code>, <code>customer.subscription.updated</code> and
                                <code>customer.subscription.deleted</code> (the grace period, and cancelling in Stripe's
                                billing page). Add <code>charge.refunded</code> and <code>charge.dispute.created</code> to
                                take access back after a full refund or a dispute. Copy its signing secret (<code>whsec_</code>) into the
                                webhook secret field.
                            </p>
                            <p style="margin-top: 10px;"><strong>Test mode:</strong><br>
                                Turn test mode <strong>on</strong> in Stripe. Put the <code>pk_test_</code> and
                                <code>sk_test_</code> keys and a test webhook secret in the test fields, and turn on
                                Sandbox mode. Test payments use no real money.
                            </p>
                        </div>
                        <div class="step-item">
                            <h4>Bayarcash (Malaysia, FPX)</h4>
                            <p><strong>Live mode:</strong><br>
                                Sign in to the <a href="https://console.bayarcash.com/" target="_blank"
                                    style="color: var(--primary-ink);">Bayarcash portal</a> to get your API token, API
                                secret and portal key. Bayarcash takes payments in MYR only, and you choose which of its
                                channels (FPX, DuitNow QR, e-wallets and others) to offer.
                            </p>
                            <p style="margin-top: 10px;"><strong>Test mode:</strong><br>
                                Make a separate sandbox account at <a href="https://console.bayarcash-sandbox.com/"
                                    target="_blank" style="color: var(--primary-ink);">console.bayarcash-sandbox.com</a>.
                                Put its keys in the sandbox fields and turn on Sandbox mode to test bank payments without
                                real money.
                            </p>
                        </div>
                    </div>

                    <div class="info-box" style="margin-bottom: 20px;">
                        <strong><i class="fas fa-bug"></i> Payment debug mode:</strong>
                        <p style="margin-top: 5px;">When this switch is on and a buyer comes back from Stripe or
                            Bayarcash, their plan page shows the data the payment service sent back and, for Bayarcash,
                            whether the checksum matched. Use it to find out why a payment wasn't confirmed, then turn it
                            off: buyers see it too.</p>
                    </div>

                    <h3 id="settings-pwa">7. Install as app (PWA)</h3>
                    <p>Lets people install your site as an app on their phone or computer. Fields:</p>
                    <ul style="margin-top: 10px; margin-bottom: 20px;">
                        <li><strong>App name:</strong> the full name (for example <code>LaunchX Pro</code>).</li>
                        <li><strong>Short name:</strong> shown under the icon on the phone's home screen. Keep it to
                            about 12 characters (for example <code>LaunchX</code>).</li>
                        <li><strong>App description:</strong> one or two sentences about the app.</li>
                        <li><strong>Theme color:</strong> the color of the phone's status bar (where the battery and
                            Wi-Fi show) while the app is open.</li>
                        <li><strong>Background color:</strong> the color of the screen while the app starts.
                        </li>
                        <li><strong>192 × 192 and 512 × 512 icons:</strong> square PNG files of exactly these sizes.
                            A free tool such as <a href="https://favicon.io/" target="_blank"
                                style="color: var(--primary-ink);">favicon.io</a> can make them.</li>
                        <li><strong>Screenshots:</strong> a wide one for computers and a tall one for phones (for
                            example 1280 × 720 and 720 × 1280). Browsers show them in the install window.</li>
                    </ul>

                    <h3 id="settings-push">8. Push notifications (FCM)</h3>
                    <p>LaunchX uses Firebase Cloud Messaging (FCM v1) to send push notifications. Follow these steps
                        to get the values for this card:</p>

                    <div class="step-list" style="margin-top: 15px; margin-bottom: 20px;">
                        <div class="step-item">
                            <h4>1. Service account JSON (FCM v1)</h4>
                            <p>
                                1. Go to the <a href="https://console.firebase.google.com/" target="_blank"
                                    style="color: var(--primary-ink);">Firebase console</a>, then make and open your
                                project.<br>
                                2. Click the gear icon at the top left and choose <strong>Service
                                    accounts</strong>.<br>
                                3. Click "Generate new private key". A JSON file downloads.<br>
                                4. Upload this file in the "Service Account JSON (FCM v1)" field. It is kept in the
                                <code>config/</code> folder, outside the web root.
                            </p>
                        </div>

                        <div class="step-item">
                            <h4>2. VAPID public key</h4>
                            <p>
                                1. In Project settings, open the <strong>Cloud Messaging</strong> tab.<br>
                                2. Scroll down to <strong>Web configuration</strong>.<br>
                                3. Under "Web Push certificates", click <strong>Generate key pair</strong> (or copy the
                                one that is there).<br>
                                4. Copy the long text (it starts with <code>B</code>) into the "VAPID Public Key"
                                field.
                            </p>
                        </div>

                        <div class="step-item">
                            <h4>3. Firebase app config (API key, project ID and the rest)</h4>
                            <p>
                                1. In Project settings, open the <strong>General</strong> tab.<br>
                                2. Scroll down to "Your apps". If there is none, click the web icon
                                <code>&lt;/&gt;</code> to make one.<br>
                                3. Give the app a nickname, leave "Firebase Hosting" unticked, register the app and
                                continue to the console.<br>
                                4. Under "SDK setup and configuration", choose <strong>Config</strong>.<br>
                                5. Copy each value (apiKey, projectId, appId and the others) into the field with the same
                                name.
                            </p>
                        </div>
                    </div>

                    <h3 id="settings-campaign">9. Sales campaign</h3>
                    <p>A sale with a start and an end time. While it runs, a banner with a countdown shows on the
                        dashboard and the plan page, and the sale prices apply. When the end time passes, the banner
                        goes away and the usual prices come back: you don't need to turn it off.</p>
                    <ul style="margin-top: 10px; margin-bottom: 20px;">
                        <li><strong>Starts at and ends at:</strong> the dates and times the sale begins and ends.</li>
                        <li><strong>Campaign message:</strong> the banner text, for example "50% off all plans this
                            weekend".</li>
                        <li><strong>Colors, button text and button URL:</strong> for example "Claim discount" and
                            <code>/subscription</code>.
                        </li>
                        <li><strong>Sale discounts:</strong> with daily pricing, set them on this card for each length
                            of time. With fixed plans, set each plan's sale discount under <strong>Admin &gt; Insights
                            &gt; Plans</strong> (see <a href="#manage-plans">Manage plans</a>). The sale discounts are
                            used only while the campaign runs.
                        </li>
                    </ul>

                    <h3 id="settings-maintenance">10. Maintenance mode</h3>
                    <p>Only admins can use the site while it is on. The site does <u>not</u> unlock by itself when the
                        countdown ends: turn it off yourself when the site is ready.</p>
                    <ul style="margin-top: 10px; margin-bottom: 20px;">
                        <li><strong>Estimated completion:</strong> a date and time for the countdown on the lock screen.
                            It does <u>not</u> control the lock.</li>
                        <li><strong>Secret login path:</strong> a word such as <code>secret-gate</code> (the default is
                            <code>admin-access</code>). While the site is locked, admins sign in at
                            <code>your-domain.com/login/secret-gate</code>.</li>
                        <li><strong>Page previews:</strong> buttons that open the 403, 404, 419, 500 and maintenance
                            pages, so you can see them without breaking the site.</li>
                    </ul>

                    <h3 id="settings-email" style="margin-top: 30px;">11. Email and SMTP</h3>
                    <p>How the site sends email: verification codes, password resets, plan reminders and store
                        receipts. Fields:</p>
                    <ul style="margin-top: 10px; margin-bottom: 20px;">
                        <li><strong>Mailer:</strong> SMTP, or PHP's own <code>mail()</code>.</li>
                        <li><strong>Host, port and encryption:</strong> for example <code>smtp-relay.brevo.com</code>,
                            <code>587</code> and <code>TLS</code>.
                        </li>
                        <li><strong>Username and password:</strong> from your email provider (for example Brevo or
                            SendGrid).</li>
                        <li><strong>From address and name:</strong> for example <code>no-reply@your-domain.com</code>
                            and <code>LaunchX Billing</code>.
                        </li>
                        <li><strong>Disable email verification:</strong> new accounts are verified at once, without an
                            email.</li>
                        <li><strong>SMTP tester:</strong> type your own email address and click "Send Test". It uses the
                            values in the form, even before you save them.</li>
                    </ul>

                    <h3 id="settings-analytics">12. Visitor countries (IPinfo)</h3>
                    <p>This is the <strong>Analytics &amp; API Services</strong> card. The Traffic page shows which
                        country visitors come from. It finds the country in one of two ways:</p>
                    <ul style="margin-top: 10px;">
                        <li><strong>Behind Cloudflare:</strong> nothing to set up. The country comes from Cloudflare's
                            <code>CF-IPCountry</code> header.</li>
                        <li><strong>Otherwise, with an IPinfo token:</strong> each new visitor's address is looked up at
                            IPinfo (over HTTPS, once per visit). Without a token, no visitor's address is sent anywhere
                            and the country shows as Unknown.</li>
                    </ul>
                    <ol style="margin-top: 10px; margin-bottom: 20px;" class="step-list">
                        <li class="step-item">Go to <a href="https://ipinfo.io/signup" target="_blank" rel="noopener"
                                style="color: var(--primary-ink);">ipinfo.io</a> and make a free account (the free Lite
                            plan gives the country).</li>
                        <li class="step-item">Sign in. Your dashboard shows an "Access Token".</li>
                        <li class="step-item">Copy it into the <strong>IPInfo Token</strong> box.</li>
                        <li class="step-item">If you look visitors up this way, say so in your privacy policy: their IP
                            address is shared with IPinfo to find the country.</li>
                    </ol>

                    <h3 id="settings-legal" style="margin-top: 30px;">13. Legal pages</h3>
                    <p>Two boxes for your <strong>privacy policy</strong> and your <strong>terms and
                            conditions</strong>, in plain text or HTML. They show at <code>/privacy-policy</code> and
                        <code>/terms-and-conditions</code>, which the footer of the public pages links to, and each page
                        shows the day you last changed it. <strong>Preview page</strong> opens each one.</p>

                    <h3 id="settings-consent">14. Ads and analytics consent</h3>
                    <p>This is the <strong>Ask visitors first</strong> setting on the Pixel &amp; Ads card. Meta and
                        TikTok pixels and your own scripts load only for visitors who may be tracked. The setting
                        decides who sees the cookie banner:</p>
                    <ul style="margin-top: 10px;">
                        <li><strong>Visitors in the EU, EEA, UK and Switzerland</strong> (the default), whose law asks for
                            consent first, and visitors whose country isn't known.</li>
                        <li><strong>Every visitor</strong>, or <strong>Nobody</strong> (when you take care of consent
                            some other way).</li>
                        <li>Until a visitor accepts, nothing tracks them. Their answer is kept for six months, and they
                            can change it any time with <strong>Cookie settings</strong> in the footer or on their profile.</li>
                        <li>Purchases reported from the server (Meta's Conversions API, TikTok's Events API) are skipped
                            for buyers who said no.</li>
                        <li>With no pixel or script set, nobody is asked.</li>
                    </ul>
                </div>
            </section>

            <section id="billing">
                <h2>Billing and plans</h2>
                <p>With fixed plans as the pricing model, you sell plans such as Bronze, Silver and Gold, each with
                    its own prices, length and features. With daily pricing, buyers pick a number of days instead. Turn
                    paying features on first (see <a href="#settings-plans">Billing, pricing and plans</a>).</p>

                <h3 id="manage-plans">Manage plans (Admin &gt; Insights &gt; Plans)</h3>
                <p>This is where you make the plans you sell.
                </p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong>What a plan has:</strong>
                    <ul style="margin-top: 15px;">
                        <li style="margin-bottom: 12px;"><strong>Prices and duration:</strong> a price in each currency
                            you use, and how many days the plan lasts (for example 30 days for monthly, 365 for
                            yearly).</li>

                        <li style="margin-bottom: 12px;"><strong>Standard discount:</strong> a percentage or an amount
                            off, shown as a crossed-out price on normal days. For example, a price of $100 with 20% off
                            shows <s>$100</s> <strong>$80</strong>.</li>

                        <li style="margin-bottom: 12px;"><strong>Sales campaign discount:</strong> replaces the standard
                            discount while a <a href="#settings-campaign">sales campaign</a> runs, so you can run a sale
                            without changing your prices.</li>

                        <li style="margin-bottom: 12px;"><strong>Features:</strong> one per line. They show as a list on
                            the plan page.</li>

                        <li style="margin-bottom: 12px;"><strong>Recurring (Stripe Payment Link):</strong> optional. With
                            a Stripe Payment Link, the plan's button sends buyers to Stripe, which charges them again
                            each period. Each paid renewal adds the plan's days.</li>

                        <li style="margin-bottom: 12px;"><strong>Free trial (days):</strong> optional. New members can
                            try the plan for this many days with no card (see <a href="#free-trials">Free trials</a>).</li>

                        <li style="margin-bottom: 12px;"><strong>People per plan (seats):</strong> 1 for one person. More
                            makes it a team plan: the buyer invites people to share it (see <a href="#teams">Teams</a>).</li>

                        <li><strong>Active:</strong> turning a plan off hides it from new buyers at once. Members on that
                            plan keep their access until it ends.</li>
                    </ul>
                </div>

                <div class="info-box"
                    style="background: rgba(37, 99, 235, 0.05); border-color: rgba(37, 99, 235, 0.1); margin-bottom: 30px;">
                    <strong><i class="fas fa-id-badge"></i> How a member's access is decided:</strong>
                    <p style="margin-top: 5px;">Two columns of the <code>users</code> table decide it.
                    </p>
                    <ul style="margin-top: 10px;">
                        <li><strong>End date:</strong> the <code>expires_at</code> column. While this date is in the
                            future, the member has paid access.</li>
                        <li><strong>Plan:</strong> the <code>plan_id</code> column says which plan (for example Bronze,
                            Silver or Gold) the member is on.</li>
                        <li><strong>Ended:</strong> when the date has passed (or is empty), the account works as a free
                            account. Nothing needs to run for this. While paying features are off, every signed-in user
                            has full access.</li>
                    </ul>
                </div>

                <h3 id="plan-extension">Buying the same plan again</h3>
                <p>If a member buys the <strong>same</strong> plan they already have, the new days are
                    <strong>added</strong> to the days they have left. For example:</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li>The member has <strong>5 days</strong> left.</li>
                    <li>They buy the same <strong>30-day</strong> plan again.</li>
                    <li>The new end date is <code>current end date + 30 days</code>.</li>
                    <li>They now have <strong>35 days</strong>, so renewing early loses nothing.</li>
                </ul>

                <div class="info-box"
                    style="background: rgba(37, 99, 235, 0.05); border-color: rgba(37, 99, 235, 0.1); margin-bottom: 30px;">
                    <strong><i class="fas fa-sync"></i> When a plan ends:</strong>
                    <p style="margin-top: 5px;">The member keeps their account and data but loses the paid features
                        until they buy again. They get the "Plan expiry warning" email about 3 days before and the "Plan
                        expired" email afterwards (see <a href="#cron">Scheduled jobs</a>).</p>
                </div>

                <h3 id="plan-switching">Switching plans</h3>
                <p>A member can move to another plan at any time, up or down. The days they paid for and haven't
                    used aren't lost: they're worth what the member paid for them, and that comes off the new plan.</p>

                <div class="step-list" style="margin-top: 20px;">
                    <div class="step-item">
                        <h4>1. The real price, before paying</h4>
                        <p>Each other plan on the plan page shows what moving to it costs today, with the unused days
                            taken off ("With your unused days: $23.27 today"). <strong>How it's worked out</strong>
                            opens the sum: the new plan, a discount code, the unused days of the current plan and the
                            tax.</p>
                    </div>
                    <div class="step-item">
                        <h4>2. Paying the difference</h4>
                        <p>The member pays what's left, with any payment method. The new plan starts when the payment
                            goes through and runs for its full length from that day. The invoice shows the unused days
                            as a line taken off the price.</p>
                    </div>
                    <div class="step-item">
                        <h4>3. Or switching for free</h4>
                        <p>When the unused days are worth as much as the new plan or more, the switch is free: no
                            payment method, just a confirmation. The member gets as many whole days of the new plan as
                            their credit buys. A discount code isn't used up on a free switch, so it stays for later.</p>
                    </div>
                </div>

                <p><strong>Only money paid counts.</strong> Days from a free trial, days an admin gave and the part a
                    discount code paid for are worth nothing, so a member never gets back more than they paid. Days
                    left that weren't paid for are kept, on top of the new plan. Time is counted to the second, the
                    way Stripe does it, and the credit is rounded down to the cent. When tax is added to prices, the
                    credit is the price without the tax, and the new payment's tax is worked out again.</p>

                <p><strong>Plans that renew with Stripe</strong> switch through Stripe. A window shows what Stripe
                    will charge now, asked from Stripe itself. Stripe then charges the difference for the rest of the
                    period, less the part of the old plan not used, and renews at the new price. Moving to a cheaper
                    plan charges nothing now: Stripe keeps the rest toward the next payments. If the card is declined,
                    nothing changes and the member gets a link to pay on Stripe. This needs the new plan's
                    <strong>Stripe price ID</strong> (a recurring price, set on the plan); without one, the member is
                    asked to turn off renewal in Manage billing first, and their unused days then count as above. A plan
                    changed in Stripe's billing portal is followed here too.</p>

                <p><strong>Teams:</strong> when the new plan has fewer seats than the people on the member's team, its
                    card says how many would lose their seat. The ones who joined last lose access until a seat is
                    free.</p>

                <p>During a free trial nothing was paid, so there's nothing to take off: a plan bought then starts when
                    the trial ends. Each switch goes in the activity log and sends the <code>plan.changed</code>
                    webhook.</p>
            </section>

            <section id="discount-codes">
                <h2>Discount codes</h2>
                <p>Make codes under <strong>Admin &gt; Insights &gt; Discount codes</strong>. Members type them on their
                    plan page, and store buyers at checkout. The discount comes off the price before it goes to the
                    payment method, so codes work with Stripe, Bayarcash and every method you add.</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li style="margin-bottom: 12px;"><strong>What it takes off:</strong> a percentage, or an amount in
                        each currency. A code works only in the currencies it has an amount for.</li>
                    <li style="margin-bottom: 12px;"><strong>Where it works:</strong> plans, the store, or both, and only
                        the plans or products you tick, if any.</li>
                    <li style="margin-bottom: 12px;"><strong>When and how often:</strong> a start and an end in your time
                        zone, uses in all, uses per person, and "first purchase only".</li>
                    <li style="margin-bottom: 12px;"><strong>Links:</strong> <code>/subscription?code=SAVE20</code> puts
                        the code on a member's plan page, and <code>?code=SAVE20</code> on any store product or page
                        fills it in at checkout. A code's page shows both.</li>
                    <li style="margin-bottom: 12px;"><strong>Free orders:</strong> a code that takes off the whole price
                        completes the order at once, with no payment page.</li>
                    <li><strong>Counting:</strong> a use counts once the order is paid, and is given back when Stripe
                        refunds it. Deleting a code leaves it on the orders that used it.</li>
                </ul>
                <div class="info-box" style="margin-bottom: 30px;">
                    <strong>Plans sold with a Stripe payment link:</strong>
                    <p style="margin-top: 5px;">Stripe takes those payments, so the code has to exist in Stripe too.
                        Make a promotion code with the same name in Stripe, turn on <em>Allow promotion codes</em> on the
                        payment link, and tick <strong>Also on Stripe subscription links</strong> on the code. LaunchX
                        fills it in at Stripe's checkout.</p>
                </div>
            </section>

            <section id="free-trials">
                <h2>Free trials</h2>
                <p>Give a plan a number of <strong>Free trial (days)</strong> on its page, or, with pay as you go, set
                    <strong>Free trial for pay as you go (days)</strong> in Settings &gt; Pricing.</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li style="margin-bottom: 12px;">New members start it from the plan page, with no card.</li>
                    <li style="margin-bottom: 12px;">Once per member, after their email is verified, and not for anyone
                        who has paid before.</li>
                    <li style="margin-bottom: 12px;">About 3 days before it ends, they get the "Trial ending" email.</li>
                    <li>Paying for the same plan during the trial adds its days after the trial's. Choosing another plan
                        ends the trial and starts that plan at once.</li>
                </ul>
            </section>

            <section id="teams">
                <h2>Teams</h2>
                <p>Sell one plan to a whole team. Give a plan more than one <strong>seat</strong> on its page
                    (<strong>People per plan</strong>); the seats count the buyer, so a 5-seat plan covers the buyer and 4
                    more people.</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li style="margin-bottom: 12px;">The buyer, the team's owner, opens <strong>Team</strong> in the menu and
                        invites people by email. Each one gets the "Team invite" email, and the owner can also copy the
                        link and send it in a chat. Only the person with that email address can use it, and it works for
                        14 days.</li>
                    <li style="margin-bottom: 12px;">The person signs in, or makes a free account, with that email and
                        clicks <strong>Join the team</strong>. Someone who opens the link signed out comes back to it right
                        after signing in.</li>
                    <li style="margin-bottom: 12px;">Members have the owner's access, until the owner's end date. It's
                        worked out from the owner's account each time, so a renewal, a refund or a plan change reaches
                        the whole team at once. A member who also pays for a plan keeps whichever lasts longer.</li>
                    <li style="margin-bottom: 12px;">Invites waiting to be used hold a seat. If the owner moves to a plan with
                        fewer seats, the people who joined last lose access until a seat frees up; nobody is removed.</li>
                    <li style="margin-bottom: 12px;">The owner renames the team, sends an invite again (the old link stops
                        working), cancels invites and removes people. Members can leave. One team per person.</li>
                    <li>Plan cards say how many people a plan covers. The admin sees a member's team on their page under
                        Admin &gt; Users. The API's <code>/me</code> shows the team, and the
                        <code>team.member_joined</code> and <code>team.member_left</code> webhooks report changes.</li>
                </ul>
            </section>

            <section id="plan-limits">
                <h2>Plan limits and usage</h2>
                <p>Say what each plan includes, and LaunchX shows it, counts it and stops a member at the limit.
                    Open <strong>Admin &gt; Plans &gt; Limits</strong> and add a limit by name. It can be:</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li style="margin-bottom: 12px;"><strong>Each month</strong>: a number that starts again on the 1st
                        (exports, emails sent, AI credits).</li>
                    <li style="margin-bottom: 12px;"><strong>In all</strong>: a number that never starts again (projects,
                        sites, people on a list).</li>
                    <li style="margin-bottom: 12px;"><strong>On or off</strong>: a feature a plan has or doesn't (a custom
                        domain, priority support).</li>
                </ul>
                <p>The page is one grid: a row per limit and a column for Free and for each plan (and for pay as you go,
                    or other paid access). An empty box means no limit, 0 means not included. Someone on a team gets the
                    owner's plan, with a count of their own. Admins have no limits.</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li style="margin-bottom: 12px;">Plan cards on the plan page and the home page list what each plan
                        includes ("Exports: 300 a month"), unless you untick <strong>On cards</strong>.</li>
                    <li style="margin-bottom: 12px;">Members get a <strong>Usage</strong> page with a meter for each limit
                        and when it starts again, and the dashboard shows the one closest to full.</li>
                    <li style="margin-bottom: 12px;">Reaching a limit sends the "Usage limit reached" email (edit it under
                        Admin &gt; Emails) and the <code>usage.limit_reached</code> webhook, once a month at most.</li>
                    <li style="margin-bottom: 12px;">Going over shows a page that says so and offers the plans, with the
                        status 402.</li>
                    <li>Admin &gt; Users shows each member's usage, with <strong>Reset to 0</strong>.</li>
                </ul>
                <p>LaunchX counts two on its own once you list them: <strong>API requests</strong> (calls with a member's
                    key) and <strong>Support tickets</strong>. For the rest, count in your code, by the limit's key:</p>
                <pre>// Before the work: count one, or stop with the "limit reached" page
if (!usage_try('exports')) {
    limit_reached('exports');
}

// On or off
if (plan_allows('custom_domain')) { ... }

// What's left (null for no limit), or a count you keep yourself
$left = usage_left('exports');
usage_set('projects', $projectCount);</pre>
                <p>From another server, <code>POST /api/v1/admin/users/{id}/usage</code> counts the same way; see
                    <code>docs/API.md</code>. A key you count before listing it has no limit yet, and shows up on the
                    Limits page ready to get one.</p>
            </section>

            <section id="languages">
                <h2>Languages</h2>
                <p>Members read their pages and get their emails in their own language. LaunchX comes with English and
                    Bahasa Melayu; the admin panel stays in English.</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li style="margin-bottom: 12px;"><strong>Your default:</strong> Settings &gt; Identity and theme &gt;
                        Region. Pick the <strong>Language</strong> guests and new members get first, tick the
                        <strong>Languages members can pick</strong>, and choose whether guests get the language their
                        browser asks for. With one language ticked, members see no language menu.</li>
                    <li style="margin-bottom: 12px;"><strong>Members</strong> change theirs from the globe menu in the top bar
                        or under <strong>Language</strong> on their profile. It's kept on their account, so it follows them
                        to every device. A guest's choice is kept in a cookie, and someone who signs up keeps it.</li>
                    <li style="margin-bottom: 12px;"><strong>Links in one language:</strong> add <code>?lang=ms</code> to any
                        address (an ad, a post) to open the site in Malay.</li>
                    <li style="margin-bottom: 12px;"><strong>Emails:</strong> under Admin &gt; Emails, each template has a tab
                        per language. Members get the copy in their language, or the main email when there's none. Malay
                        copies of the shipped emails are included.</li>
                    <li><strong>Another language:</strong> copy <code>lang/ms.php</code> to <code>lang/fr.php</code> (or any
                        code), change its name and month names and translate each line. Run
                        <code>php scripts/lang.php fr</code> to see the lines still missing; a missing line shows in
                        English, so nothing breaks while you work. Then tick it in Settings.</li>
                </ul>
            </section>

            <section id="failed-renewals">
                <h2>Failed renewals</h2>
                <p>When Stripe can't charge a subscription's renewal, it tries again over the next days. Meanwhile:</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li style="margin-bottom: 12px;"><strong>Access continues</strong> for the grace period: 7 days by
                        default, set in Settings &gt; Pricing (0 turns it off).</li>
                    <li style="margin-bottom: 12px;"><strong>The member is emailed once</strong> how to pay, with Stripe's
                        invoice link, and their plan page shows an <strong>Update payment</strong> button. A few days
                        before the grace period ends, they get a reminder.</li>
                    <li style="margin-bottom: 12px;"><strong>Paid on a later try:</strong> the new period counts from the
                        day their paid access ended, so the grace days aren't given twice.</li>
                    <li><strong>Stripe gives up:</strong> when the subscription ends, the grace period ends with it.</li>
                </ul>
                <p>Every failed try is in the activity log and sends the <code>payment.failed</code> webhook. When a
                    member cancels or resumes in Stripe's billing page, their plan page says whether it renews by
                    itself. Members whose plan renews by itself don't get "plan ends soon" emails.</p>
            </section>

            <section id="invoices">
                <h2>Invoices</h2>
                <p>Every paid plan payment and store order gets a numbered invoice, whichever payment method took the
                    money. Find them under <strong>Admin &gt; Insights &gt; Invoices</strong>, and set them up with
                    <strong>Invoice and tax settings</strong> on that page.</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li style="margin-bottom: 12px;"><strong>Numbers:</strong> a prefix, the next number and how many
                        digits. <code>{YYYY}</code>, <code>{YY}</code> and <code>{MM}</code> in the prefix become the year
                        and month, so <code>INV-{YYYY}-</code> gives INV-2026-00001. Numbers never repeat and leave no
                        gaps, even when two payments land at once.</li>
                    <li style="margin-bottom: 12px;"><strong>Your details:</strong> business name, address, country, tax
                        ID, an email, and a note at the bottom, such as how to reach you.</li>
                    <li style="margin-bottom: 12px;"><strong>The buyer's details:</strong> members add a name or
                        company, address, country and tax ID under <strong>Billing details</strong> on their plan page.
                        Store buyers add them at checkout, under "Buying for a business?".</li>
                    <li style="margin-bottom: 12px;"><strong>Where buyers find them:</strong> an Invoice link in the
                        member's billing history, and on the store's thank-you page. Each invoice is a private page with
                        Print and Download PDF.</li>
                    <li style="margin-bottom: 12px;"><strong>Refunds:</strong> when Stripe reports a refund or a
                        dispute, the invoice is marked Refunded or Disputed.</li>
                    <li><strong>The list:</strong> search by number, order, name or email, filter by status and dates,
                        see the total in each currency, and download it as CSV.</li>
                </ul>
                <div class="info-box" style="margin-bottom: 30px;">
                    <strong>An invoice doesn't change once it's issued.</strong>
                    <p style="margin-top: 5px;">It keeps the details it was made with, so changing your settings or a
                        member's billing details later doesn't touch invoices already sent. To fix a typo or add a
                        missing company name or tax ID, use <strong>Edit buyer</strong> on the invoice: the amounts and
                        the number stay, and the change goes in the activity log.</p>
                </div>
            </section>

            <section id="tax">
                <h2>Tax by country</h2>
                <p>Turn on <strong>Charge tax</strong> in <strong>Invoice and tax settings</strong>, for plans, the
                    store, or both. In the store, tax applies to every item on a sales page and to products with
                    <strong>Add store tax</strong> ticked.</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li style="margin-bottom: 12px;"><strong>Rates:</strong> add a country, the tax's name (VAT, GST,
                        SST...) and its rate, for each country you charge tax in, and a rate for everywhere else. Leave
                        the list empty to charge one rate everywhere.</li>
                    <li style="margin-bottom: 12px;"><strong>Prices:</strong> choose whether tax is added at checkout
                        (20.00 plus 8% costs 21.60), or your prices already include it (21.60 costs 21.60, and the
                        invoice shows the 1.60 tax in it).</li>
                    <li style="margin-bottom: 12px;"><strong>Whose country:</strong> the buyer's billing details, else
                        the country they're browsing from. Store checkout asks for it, and the plan page shows the tax
                        with a link to change the country.</li>
                    <li style="margin-bottom: 12px;"><strong>Reverse charge:</strong> when it's on, a business that
                        gives its tax ID, in another country than yours, pays no tax, and its invoice says the buyer
                        accounts for it. Name the tax ID the way your buyers know it, such as "VAT number".</li>
                    <li>Each payment keeps the tax it was charged, so changing a rate never changes past payments or
                        invoices. Affiliates earn on the price without tax.</li>
                </ul>
                <div class="info-box" style="margin-bottom: 30px;">
                    <strong>Plans sold with a Stripe payment link:</strong>
                    <p style="margin-top: 5px;">Stripe charges the link's price, so LaunchX records each renewal as
                        including the member's tax at their country's rate, and its invoice shows that tax.</p>
                </div>
            </section>

            <section id="emails">
                <h2>Email templates</h2>
                <p>LaunchX sends its emails from HTML templates. You can change their text and look without
                    touching the code, on <strong>Admin &gt; Notifications &gt; Emails</strong>.
                </p>

                <h3>Template editor</h3>
                <p>Edit a template's subject and HTML, and switch to <strong>Preview</strong> to see the email with
                    sample values. <strong>Send a test email</strong> sends it to any address you type.</p>

                <h3>Templates that come with LaunchX</h3>
                <p>These templates cover the main moments in a member's life:</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li style="margin-bottom: 12px;"><strong>Email verification:</strong> sent right after someone signs
                        up, with a link and a 6-digit code to confirm their email address. It isn't sent when email
                        verification is turned off.</li>
                    <li style="margin-bottom: 12px;"><strong>Forgot password:</strong> sent when someone asks to reset
                        their password on the sign-in page. The link works for 60 minutes.</li>
                    <li style="margin-bottom: 12px;"><strong>Plan expiry warning:</strong> sent about <strong>3 days
                            before</strong> a member's plan ends, with a link to the plan page so they can renew.</li>
                    <li style="margin-bottom: 12px;"><strong>Plan expired:</strong> sent by the scheduled job after a
                        plan has ended, with a link to choose a new plan.</li>
                    <li style="margin-bottom: 12px;"><strong>Trial ending:</strong> sent about 3 days before a free trial
                        ends, with a link to choose a plan.</li>
                    <li style="margin-bottom: 12px;"><strong>Payment failed:</strong> sent once when Stripe can't charge a
                        renewal, with the date access lasts until and a link to pay.</li>
                    <li style="margin-bottom: 12px;"><strong>Payment retry reminder:</strong> sent a few days before the
                        grace period after a failed renewal ends.</li>
                    <li style="margin-bottom: 12px;"><strong>Order confirmation:</strong> sent to a store buyer after
                        payment, with what they bought (a download link or a licence key, for example).</li>
                    <li style="margin-bottom: 12px;"><strong>Team invite:</strong> sent when a team's owner invites someone
                        to share their plan, with the link to join.</li>
                </ul>

                <h3>Placeholders</h3>
                <p>Put these tags in a template's subject or body. LaunchX fills them in before sending. Each template
                    lists the tags it can use:</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li><code>{{name}}</code>: the person's name.</li>
                    <li><code>{{app_name}}</code>: your app's name (for example "LaunchX").</li>
                    <li><code>{{plan_name}}</code>: the name of their plan.</li>
                    <li><code>{{billing_url}}</code>: a link to their plan page.</li>
                    <li><code>{{verify_url}}</code> and <code>{{otp}}</code>: the verification link and the 6-digit
                        code.</li>
                    <li><code>{{reset_url}}</code>: the password reset link.</li>
                    <li><code>{{order_number}}</code>, <code>{{product_name}}</code>, <code>{{total}}</code>,
                        <code>{{delivery}}</code> and <code>{{order_url}}</code>: the store order's details.</li>
                </ul>

                <div class="info-box">
                    <strong>Sent emails:</strong> the same page lists every email the site has tried to send, with the
                    time, the address, and whether sending worked or failed (with the error).
                </div>
            </section>

            <section id="store">
                <h2>Store</h2>
                <p>The store sells to anyone, with or without an account. You write a sales page, list the items it
                    sells, and the page gets its own checkout box under its content. It is all under
                    <strong>Admin &gt; Store</strong>: <strong>Pages</strong>, <strong>Orders</strong> and
                    <strong>Store settings</strong>.</p>

                <div class="info-box" style="margin-bottom: 20px;">
                    <strong>Before you sell:</strong> the store is on by default. Turning it off under
                    <strong>Store settings</strong> hides the Store menu and stops checkout, but published pages stay
                    up. Buyers pay with the payment methods turned on under <strong>Admin &gt; System &gt; Settings
                    &gt; Payment gateways</strong>, a card that shows only while billing is on (see
                    <a href="#settings-gateways">Payment gateways</a>).
                </div>

                <h3>Sales pages</h3>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li><strong>Content:</strong> write it in the <strong>Rich text</strong> tab or in
                        <strong>HTML</strong>; both edit the same content. <strong>Preview page</strong> opens the whole
                        page, checkout included, without saving it.</li>
                    <li><strong>Address:</strong> pages live at <code>/p/{address}</code>. Change the <code>p</code>
                        under <strong>Store settings &gt; Address prefix for pages</strong>, or leave it blank for
                        <code>/{address}</code>.</li>
                    <li><strong>Published:</strong> a page that isn't published answers "not found".
                        <strong>Full width</strong> drops the site's header and footer.</li>
                </ul>

                <h3>Checkout</h3>
                <p>Add items in the page's <strong>Checkout</strong> card. Each item has a name, a price in each
                    currency, and optionally a sale price (the normal price is crossed out), a badge, a short
                    description, a quantity the buyer can change, a stock count, and "Coming soon". Items that are out
                    of stock or coming soon can't be bought. LaunchX doesn't lower the stock count when an item
                    sells, so update it yourself.</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li><strong>The buyer's details:</strong> name, mobile number and email, plus any
                        <strong>extra checkout fields</strong> you add (text, long text, email, number, or a list to
                        choose from; each can be required). The answers are saved with the order.</li>
                    <li><strong>Payment methods:</strong> tick the ones the page takes. With all of them ticked, the
                        page takes every method that is turned on, including ones added later. Buyers only see methods
                        that can charge their currency.</li>
                    <li><strong>Currencies:</strong> when <strong>Let buyers switch currency in the shop</strong> is on
                        in Store settings, buyers can pick any currency turned on for the site. Give every item a price
                        in each of them: an item with no price in a currency shows as free in it.</li>
                </ul>

                <h3>Guest checkout</h3>
                <p>Buyers don't need an account. If they are signed in, the order is also linked to their account.
                    After paying, they land on a thank-you page with a private address
                    (<code>/store/thank-you?o=…</code>) that shows the order and what they bought. The
                    <strong>Order confirmation</strong> email has the same link. If the payment isn't finished, they go
                    back to the sales page with a message.</p>

                <h3>Delivery</h3>
                <p>Each item has a <strong>Delivery</strong> choice: <strong>None</strong> (you deliver it yourself),
                    <strong>Download or link</strong>, or <strong>Licence text</strong>. What you type in
                    <strong>What the buyer gets</strong> is shown on the thank-you page once the order is paid, and
                    sent in the order confirmation email. Every buyer of an item gets the same text, so use it for a
                    download link, a shared key or a message, not for one-time keys.</p>

                <h3>Tax, shipping and fees</h3>
                <p>Tax is set with the invoices (see <a href="#tax">Tax by country</a>). The others are in
                    <strong>Store settings</strong>:</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li><strong>Payment fee:</strong> a label, a percentage of the subtotal plus tax, and a fixed
                        amount in each currency.</li>
                    <li><strong>Shipping fee:</strong> an amount in each currency. Sales pages don't charge
                        shipping.</li>
                </ul>
                <p>The checkout box shows the subtotal, the tax for the buyer's country, the fee and the total, and
                    updates them as the buyer picks a country. The server works them out again before charging, and the
                    order shows each amount.</p>

                <h3>Search, sharing and pixels for each page</h3>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li><strong>Search and sharing:</strong> a search title, a search description and a sharing image
                        for the page, used instead of the site-wide ones.</li>
                    <li><strong>Tracking pixels for this page:</strong> a Meta pixel ID and Conversions API token, and
                        a TikTok pixel ID and Events API token, separate from the site-wide pixels. The page sends
                        <code>PageView</code>, and <code>ViewContent</code> when it has a checkout;
                        <code>InitiateCheckout</code> when the checkout box loads and each time the buyer changes a
                        quantity; and <code>Purchase</code> (Meta) or <code>CompletePayment</code> (TikTok) on the
                        thank-you page. With a token, the server sends the purchase too. Both use the order number as
                        the event ID, so Meta and TikTok count it once.</li>
                    <li>Pixels load only for visitors who may be tracked (see
                        <a href="#settings-consent">Ads and analytics consent</a>), and never in a preview.</li>
                </ul>

                <h3>Orders</h3>
                <p><strong>Admin &gt; Store &gt; Orders</strong> lists orders, 20 a page, newest first. Search by order
                    number, email, name or item, and filter by status (pending, paid, failed, cancelled). An order shows
                    its amounts, the buyer, their extra fields and what was delivered. When an order is paid, LaunchX
                    sends the order confirmation email and the <code>order.paid</code> webhook.</p>

                <div class="info-box">
                    <strong>Products:</strong> the database also has a product catalogue (<code>/store</code>) with
                    pools of one-time licence keys, but this version has no admin screen for products. Sell through
                    sales pages.
                </div>
            </section>

            <section id="explore">
                <h2>Explore</h2>
                <p><strong>Explore more</strong> (<code>/explore</code>) is a page of cards that point members to your
                    other products. Every signed-in member has it in the menu; it has no on/off setting. Members see
                    the cards marked <strong>Visible to users</strong>. Admins see every card, hidden ones marked
                    "Hidden".</p>
                <p>Admins add cards with <strong>Add SaaS</strong> on the same page, and edit or delete them there.
                    Each card has:</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li><strong>Product Name</strong> and <strong>Link</strong> (both required; <code>https://</code>
                        is added if you leave it out). The link opens in a new tab.</li>
                    <li><strong>Description</strong>, an <strong>Icon / Logo</strong> and an <strong>OG Image</strong>
                        (PNG, JPG, WebP or GIF, saved in <code>public/uploads/explore/</code>).</li>
                    <li><strong>Sort:</strong> lower numbers come first.</li>
                </ul>
            </section>

            <section id="extension">
                <h2>Browser extension</h2>
                <p>LaunchX comes with a starter Chrome extension (Manifest V3) in <code>extensions/ext-app/</code>. It
                    opens in the browser's side panel and signs in with the member's account on your site. After
                    signing in it checks the member's access and the extension's version, then shows an empty
                    screen: the place to build your own tool.</p>

                <h3>Turn it on and brand it</h3>
                <p>On <strong>Admin &gt; System &gt; Settings &gt; Extension</strong> (off after a fresh
                    <code>php seed.php</code>):</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li>The switch shows the <strong>Extension</strong> page in the member menu and allows
                        downloads.</li>
                    <li><strong>App / Site URL</strong>, <strong>Extension Name</strong>, <strong>Extension Icon
                        (PNG)</strong> and <strong>Description</strong> are written into each download.</li>
                    <li><strong>Latest Version</strong> is the version of the download. <strong>Minimum
                        Version</strong> blocks older copies: they show "Update required" with a link to the
                        Extension page.</li>
                    <li><strong>Upload New Extension Build (.zip)</strong> unpacks your own build over
                        <code>extensions/ext-app/</code>.</li>
                </ul>

                <h3>How members get it</h3>
                <p>The <strong>Extension</strong> page (<code>/extension</code>) shows a member's access and a
                    <strong>Download extension</strong> button for members with an active plan or lifetime extension
                    access, and for admins (for everyone while billing is off). The ZIP is built when they download it.
                    The page explains how to install it: unzip it, turn on <strong>Developer mode</strong> in
                    <code>chrome://extensions</code>, choose <strong>Load unpacked</strong>, then open the side
                    panel.</p>

                <h3>How it signs in</h3>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li><code>POST /api/extension/login</code> takes the email and password, and the authenticator
                        code when two-step sign-in is on. The email must be verified, unless email verification is
                        turned off. It allows 8 tries per 15 minutes
                        for one address from one IP, and 30 from one IP.</li>
                    <li>It answers with a token, which the site keeps only as a hash. The extension sends it to
                        <code>GET /api/extension/session</code> to check the member's access and version, and
                        <code>POST /api/extension/logout</code> deletes it.</li>
                    <li>A member without an active plan sees a screen that links to the plans page.</li>
                    <li>Members who only sign in with Google or another provider have no password, so they can't sign
                        in to the extension.</li>
                </ul>
            </section>

            <section id="users">
                <h2>Users and roles</h2>
                <p>Manage everyone with an account on <strong>Admin &gt; People &gt; Users</strong>. You can search the
                    list by name, by email, or by the person who invited them. Members sign in with their email and
                    password, or with Google, GitHub, Microsoft, Apple, Facebook or your own single sign-on (any OpenID
                    Connect provider) once you turn these on under <strong>Admin &gt; System &gt; Settings &gt; Social
                    and SSO sign-in</strong>. Each provider there shows the callback URL to register with it.</p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong><i class="fas fa-users-cog"></i> What admins can do:</strong>
                    <ul style="margin-top: 15px;">
                        <li style="margin-bottom: 12px;"><strong>Create and edit accounts:</strong> <strong>Create a
                                user</strong> adds an account with its email already verified. <strong>Edit</strong>
                            changes the name, email, phone number and role, and can set a new password for someone who
                            lost access to their email.</li>

                        <li style="margin-bottom: 12px;"><strong>Plans and access:</strong>
                            <ul style="margin-top: 5px; font-size: 13px; color: var(--text-2);">
                                <li><strong>Plan column:</strong> the list shows each user's plan with the days left and
                                    the end date, or that they are on the free plan.</li>
                                <li><strong>Days left:</strong> in Edit, pick a plan or type how many days of access are
                                    left, for example to give a free trial or more time.</li>
                                <li><strong>Remove plan:</strong> takes away all paid access and makes them a free user
                                    again.</li>
                            </ul>
                        </li>

                        <li style="margin-bottom: 12px;"><strong>Who invited them:</strong> each row shows who invited
                            the user, and the affiliate commission the user earned this month and in total.</li>

                        <li style="margin-bottom: 12px;"><strong>Roles:</strong> there are two roles, User and
                            <strong>Admin</strong>. Make a user an admin to help you run the site, or change them back.
                        </li>

                        <li style="margin-bottom: 12px;"><strong>Impersonate:</strong> see the site as a member sees it,
                            to help with a problem, without their password. Admin accounts can't be impersonated. A
                            banner lets you go back to your own account.</li>

                        <li><strong>Activity and clean-up:</strong> see when each user joined and last signed in, verify
                            an email address by hand, or delete an account.</li>
                    </ul>
                </div>

                <h3 id="two-step">Two-step sign-in</h3>
                <p>Anyone can turn on two-step sign-in from their profile page: after the password (or a sign-in
                    provider) they also enter a 6-digit code from an authenticator app. Any app that makes these codes
                    works, including most password managers. They get ten recovery codes for a lost phone, each usable
                    once.</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li><strong>Lost phone and codes:</strong> open the user in <strong>Admin &gt; People &gt; Users
                            &gt; Edit</strong> and choose <strong>Turn it off</strong> under Two-step sign-in. Make sure
                        it is really them asking.</li>
                    <li><strong>Require it for admins:</strong> <strong>Admin &gt; System &gt; Settings &gt; Two-step
                            sign-in</strong>. Turn it on for yourself first. Admins without it are sent to their profile
                        page before they can open admin pages, and their admin API keys act as write keys until they
                        turn it on.</li>
                </ul>

                <h3 id="passkeys">Passkeys</h3>
                <p>Members can sign in with a passkey instead of a password: their face, fingerprint or the PIN of their
                    phone or computer. They add one on their profile page, typing their password first, and the sign-in
                    page shows a <strong>Sign in with a passkey</strong> button. Browsers that can also offer it right in
                    the email field. A passkey only works on the site it was made for, so a fake copy of your sign-in page
                    gets nothing, and there's no password to leak or guess. It counts as both steps of two-step
                    sign-in.</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li><strong>Where they work:</strong> browsers only offer passkeys on an https address with a domain
                        name, and on <code>localhost</code> for testing. Set <code>APP_URL</code> in <code>config.php</code>
                        to that address. Passkeys belong to it: if the site moves to another domain, members add new
                        ones.</li>
                    <li><strong>Synced or not:</strong> passkeys kept in iCloud Keychain, Google Password Manager or a
                        password manager follow the member to their other devices. The profile says which ones stay on one
                        device, and when each was last used.</li>
                    <li><strong>A heads-up by email:</strong> each new passkey sends the member the "passkey_added" email
                        (change its words in <strong>Admin &gt; Emails</strong>), in case it wasn't them. Removing one
                        signs out their other devices.</li>
                    <li><strong>Lost device:</strong> open the user in <strong>Admin &gt; People &gt; Users &gt;
                            Edit</strong> and choose <strong>Remove passkeys</strong>. It signs them out everywhere; they
                        sign in with their password, or reset it, and add new ones.</li>
                    <li><strong>Turn them off:</strong> <strong>Admin &gt; System &gt; Settings &gt; Two-step sign-in and
                            passkeys</strong>. They're on unless you turn them off.</li>
                </ul>

                <h3>Export users (CSV)</h3>
                <p>The <strong>Export</strong> button on the Users page downloads a CSV file of all users, free users
                    or paying users, for example for an email campaign or a spreadsheet:</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li><strong>What's in it:</strong> name, email, phone, role, sign-up and last sign-in dates, plan and
                        end date, who invited them, and their customer value (everything they have paid).
                    </li>
                    <li><strong>Payout details too:</strong> bank account, PayPal and Wise addresses, and crypto wallets.
                        Keep the file safe, and delete it when you're done.</li>
                </ul>
            </section>

            <section id="affiliates">
                <h2>Affiliate program</h2>
                <p>Members earn a commission on the payments of the people they refer. Free and paying members can
                    both take part, at different rates. Turn it on with the <strong>Affiliate Program</strong> card in
                    Settings (it needs paying features on).</p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong><i class="fas fa-user-friends"></i> What affiliates see (/affiliate):</strong>
                    <p style="margin-top: 5px;">Each member has their own affiliate page:</p>
                    <ul style="margin-top: 10px;">
                        <li style="margin-bottom: 12px;"><strong>Their own link:</strong> they choose a tag for their
                            referral link, such as <code>?i=james-promo</code>.</li>
                        <li style="margin-bottom: 12px;"><strong>Progress to payout:</strong> a bar shows how close
                            their unpaid earnings are to the <strong>minimum payout</strong>, one for each currency they
                            earn in.</li>
                        <li style="margin-bottom: 12px;"><strong>Referral details:</strong>
                            <ul>
                                <li><strong>Free members:</strong> see their referrals' names and emails partly hidden
                                    (for example <code>j****@gmail.com</code>).
                                </li>
                                <li><strong>Paying members:</strong> see full names and emails, so they can contact
                                    their referrals.</li>
                            </ul>
                        </li>
                        <li style="margin-bottom: 12px;"><strong>History and rankings:</strong> their earnings, their
                            payouts and each payout's status, and a <strong>ranking</strong> of the top affiliates this
                            month and of all time.</li>
                    </ul>
                </div>

                <h3>1. How the tracking works</h3>
                <p>A cookie remembers which affiliate sent each visitor.</p>
                <ol class="step-list" style="margin-top: 20px;">
                    <li class="step-item">An affiliate shares their link (for example
                        <code>your-domain.com/?i=PROMO</code>).
                    </li>
                    <li class="step-item">When a visitor opens it, a cookie remembers the affiliate. With <strong>referral
                            cookies</strong> on, it lasts the number of days you set (7 after a fresh seed). With them
                        off, the tag is kept only while the visitor follows links that carry it, such as the sign-up
                        button.</li>
                    <li class="step-item">If the visitor signs up while the cookie lasts, their account is linked to
                        that affiliate for good.</li>
                    <li class="step-item"><strong>The last link counts:</strong> if the visitor opens another
                        affiliate's link, the new one replaces the old one.</li>
                </ol>

                <h3 style="margin-top: 30px;">2. Commission rates</h3>
                <p>You can reward affiliates who pay for a plan themselves with a higher rate:</p>
                <ul style="margin-top: 10px; margin-bottom: 20px;">
                    <li style="margin-bottom: 10px;"><strong>Rate for subscribed users:</strong> for example 30% for
                        affiliates who have an active plan themselves.</li>
                    <li style="margin-bottom: 10px;"><strong>Rate for guest users:</strong> for example 10% for
                        affiliates on the free plan.</li>
                    <li style="margin-bottom: 10px;">The rate is chosen at the time of each sale. Affiliates earn on every payment their referrals
                        make, renewals included, on the price without tax. A full Stripe refund or a dispute takes back
                        commission that hasn't been paid out yet.</li>
                    <li><strong>In the currency paid:</strong> a commission is in the currency its payment was made in.
                        Balances, payouts and rankings keep each currency apart; amounts in different currencies are never
                        added together. Set a minimum payout for your main currency, and one for each other currency under
                        <strong>Minimum payout in other currencies</strong> (none means any balance is paid).</li>
                </ul>

                <h3 style="margin-top: 30px;">3. Monthly payouts</h3>
                <div class="info-box" style="margin-bottom: 20px;">
                    <strong><i class="fas fa-hand-holding-usd"></i> How payouts work:</strong>
                    <ol style="margin-top: 10px; padding-left: 20px;">
                        <li style="margin-bottom: 8px;"><strong>Made for you:</strong> on your <strong>monthly payout
                                day</strong>, LaunchX finds every affiliate whose unpaid earnings reach the minimum and
                            makes a payout with the status "Processing", one for each currency.</li>
                        <li style="margin-bottom: 8px;"><strong>Check them:</strong> go to <strong>Admin &gt; People
                                &gt; Payouts</strong> to see the payouts and each affiliate's bank or wallet details.
                            <strong>Process payout</strong> makes one by hand for any affiliate with a balance.
                        </li>
                        <li style="margin-bottom: 8px;"><strong>Send the money:</strong> pay them yourself, through your
                            bank, PayPal, Wise or a crypto wallet. LaunchX doesn't send money.</li>
                        <li><strong>Confirm:</strong> click <strong>Update</strong> and choose <strong>Completed</strong>.
                            The affiliate sees the new status on their page. Choosing <strong>Failed</strong> puts the
                            earnings back into their balance.</li>
                    </ol>
                </div>

                <div class="info-box"
                    style="background: rgba(16, 185, 129, 0.05); border-color: rgba(16, 185, 129, 0.1);">
                    <strong><i class="fas fa-coins"></i> Balances below the minimum:</strong>
                    <p style="margin-top: 5px;">If an affiliate's balance is below the minimum on the payout day (for
                        example $40 when the minimum is $50), it <strong>carries forward</strong> to the next month.
                        Nothing is lost: it keeps growing until it reaches the minimum.
                    </p>
                </div>
            </section>

            <section id="support">
                <h2>Support tickets</h2>
                <p>LaunchX has its own help desk. Instead of a contact form, each ticket is a
                    <strong>conversation</strong> between the member and the admins.
                </p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong><i class="fas fa-headset"></i> What members see (/support):</strong>
                    <ul style="margin-top: 10px;">
                        <li style="margin-bottom: 12px;"><strong>Their tickets:</strong> a list of their own tickets,
                            with counts of all, <strong>open</strong>, <strong>processing</strong> and
                            <strong>resolved</strong> tickets.
                        </li>
                        <li style="margin-bottom: 12px;"><strong>The conversation:</strong> opening a ticket shows every
                            message. Members read the admins' replies and answer them.</li>
                        <li style="margin-bottom: 12px;"><strong>Closed tickets:</strong> a closed ticket can't be
                            answered on the site; the member opens a new one. (A reply sent through the API opens a
                            closed ticket again.)</li>
                    </ul>
                </div>

                <div class="info-box"
                    style="margin-top: 20px; margin-bottom: 30px; background: color-mix(in srgb, var(--primary) 5%, transparent);">
                    <strong><i class="fas fa-user-shield"></i> What admins see (Admin &gt; People &gt; Tickets):</strong>
                    <ul style="margin-top: 10px;">
                        <li style="margin-bottom: 12px;"><strong>One queue:</strong> every ticket from every member, in
                            one list, newest first.</li>
                        <li style="margin-bottom: 12px;"><strong>Replies:</strong> admins reply in the ticket. A reply
                            sets the status to <strong>Processing</strong>, so the member knows someone is on it.
                        </li>
                        <li style="margin-bottom: 12px;"><strong>Status:</strong> admins set a ticket to "Closed" when it
                            is solved, or back to Open or Processing.</li>
                    </ul>
                </div>

                <h3>Ticket statuses</h3>
                <ul style="margin-top: 10px;">
                    <li style="margin-bottom: 8px;"><span class="badge badge-accent">Open</span>: a new ticket, or a
                        member's reply, that needs an admin.</li>
                    <li style="margin-bottom: 8px;"><span class="badge badge-amber">Processing</span>: an admin has
                        replied and is working on it.</li>
                    <li style="margin-bottom: 8px;"><span class="badge badge-green">Closed</span>: the problem is solved
                        and the ticket is kept as a record.</li>
                </ul>
            </section>

            <section id="statistics">
                <h2>Statistics</h2>
                <p><strong>Admin &gt; Insights &gt; Statistics</strong> shows how the business is doing, in money and
                    in users. The money figures show only while paying features are on.</p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong><i class="fas fa-chart-line"></i> The figures:</strong>
                    <ul style="margin-top: 15px;">
                        <li style="margin-bottom: 12px;"><strong>Sign-ins today:</strong> how many users signed in
                            today.</li>

                        <li style="margin-bottom: 12px;"><strong>Revenue:</strong> <strong>today</strong>,
                            <strong>this month</strong> and <strong>all time</strong>. When payments came in more than one
                            currency, <strong>Revenue in</strong> at the top picks which one: amounts in different
                            currencies are never added together.
                        </li>

                        <li style="margin-bottom: 12px;"><strong>Users:</strong> paying users and all users, and how
                            many <strong>joined today</strong> and <strong>this month</strong>.</li>

                        <li style="margin-bottom: 12px;"><strong>Affiliate payouts:</strong> the total still
                            <strong>processing</strong> (what you owe) and the total <strong>completed</strong> (what you
                            have paid).
                        </li>
                    </ul>
                </div>

                <div class="step-list">
                    <div class="step-item">
                        <h4>Revenue by month</h4>
                        <p>A line chart of paid revenue for each of the last 12 months, so you can see trends. Hover
                            or use the arrow keys to see each value, or open "Show the numbers" for a table. The charts
                            on the admin pages are drawn by <code>public/assets/lx-chart.js</code>, which comes with
                            LaunchX (no chart library).
                        </p>
                    </div>
                    <div class="step-item">
                        <h4>Payments by day</h4>
                        <p>A table of paid transactions grouped by day, with how many there were and the revenue.
                            <strong>Filter by dates</strong> (this month by default) to see the totals for any range.
                        </p>
                    </div>
                </div>
            </section>

            <section id="traffic">
                <h2>Traffic</h2>
                <p>Visitor numbers built into LaunchX, with no outside analytics service. Open <strong>Admin &gt;
                        Insights &gt; Traffic</strong>. Each visit to the public home page is logged with its browser,
                    referrer, country and language. While the home page is off, nothing is logged.</p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong><i class="fas fa-microchip"></i> What it shows:</strong>
                    <p style="margin-top: 10px;">For the page and dates you pick:</p>
                    <ul style="margin-top: 10px;">
                        <li style="margin-bottom: 12px;"><strong>Devices:</strong> the share of visits from
                            <strong>desktop</strong>, <strong>mobile</strong> and <strong>tablet</strong>.
                        </li>

                        <li style="margin-bottom: 12px;"><strong>Platforms and browsers:</strong> operating systems
                            (Windows, Mac, Linux, iOS, Android) and browsers (Chrome, Safari, Edge, Firefox and
                            others).</li>

                        <li style="margin-bottom: 12px;"><strong>Countries and languages:</strong> the <strong>top 10
                                countries</strong> (see <a href="#settings-analytics">Visitor countries</a>) and the
                            <strong>languages</strong> set in visitors' browsers.
                        </li>
                    </ul>
                </div>

                <div class="step-list">
                    <div class="step-item">
                        <h4>Pick a page and dates</h4>
                        <p>The <strong>Page</strong> list shows each page found in the visit log (out of the box, only
                            the home page, <code>/home/index</code>). <strong>From</strong> and <strong>To</strong> set
                            the dates for the figures and charts, including the chart of page views per day.</p>
                    </div>
                    <div class="step-item">
                        <h4>Where visitors come from</h4>
                        <p>Two lists:</p>
                        <ul style="margin-top: 5px; font-size: 13px; color: var(--text-2);">
                            <li><strong>Top sources:</strong> the sites (such as facebook.com or youtube.com) that send
                                you the most visitors.</li>
                            <li><strong>Referring pages:</strong> the <strong>exact pages</strong> where visitors
                                clicked your link, so you can see which post or ad worked.</li>
                        </ul>
                    </div>
                    <div class="step-item">
                        <h4>Page views by hour</h4>
                        <p>A bar chart of visits for each hour of the day, in the server's time zone. Use it to find your
                            <strong>busiest hours</strong> for announcements, and quiet hours for maintenance.</p>
                    </div>
                </div>

                <div class="info-box" style="background: color-mix(in srgb, var(--primary) 5%, transparent); margin-top: 30px;">
                    <strong><i class="fas fa-fingerprint"></i> Page views and unique visitors:</strong>
                    <p style="margin-top: 5px;"><strong>Page views</strong> count every time the page loads.
                        <strong>Unique visitors</strong> count different IP addresses, which is closer to the real
                        number of people.</p>
                </div>
            </section>

            <section id="transactions">
                <h2>Transactions</h2>
                <p><strong>Admin &gt; Insights &gt; Transactions</strong> lists every plan payment, including the ones
                    that weren't finished. Store orders are listed separately, under <strong>Admin &gt; Store &gt;
                        Orders</strong>.
                </p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong><i class="fas fa-receipt"></i> What you can do:</strong>
                    <ul style="margin-top: 10px;">
                        <li style="margin-bottom: 12px;"><strong>Filter by status:</strong> <strong>Paid</strong>,
                            <strong>Pending</strong>, <strong>Failed</strong> or <strong>Cancelled</strong>, and by
                            dates.
                        </li>

                        <li style="margin-bottom: 12px;"><strong>Search:</strong> by order number, payment ID, plan, or
                            the member's name or email.</li>

                        <li style="margin-bottom: 12px;"><strong>See where buyers stop:</strong> cards count paid,
                            pending, and failed or cancelled payments, so you can see how many people don't finish
                            paying.</li>

                        <li style="margin-bottom: 12px;"><strong>Revenue:</strong> the "Total revenue" card adds up the
                            paid payments that match your filters, for example for a date range, with one total for each
                            currency.</li>

                        <li style="margin-bottom: 12px;"><strong>Invoices:</strong> a paid payment with an invoice has a
                            button that opens it.</li>
                    </ul>
                </div>

                <div class="info-box"
                    style="background: rgba(245, 158, 11, 0.05); border-color: rgba(245, 158, 11, 0.1); margin-bottom: 30px;">
                    <strong><i class="fas fa-code"></i> Payment details:</strong>
                    <p style="margin-top: 5px;">Click the details button on a payment to see its order number, payment
                        ID, status and date, and the <strong>raw data</strong> the payment service (Stripe or Bayarcash)
                        sent. It helps when you look into a failed payment or a bank decline.
                    </p>
                </div>
            </section>

            <section id="filemanager">
                <h2>File manager</h2>
                <p>A file manager in the browser, with a simple code editor, for the files of your site. It is off
                    until you turn it on in <code>config.php</code> (see below).</p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong><i class="fas fa-folder-open"></i> What it does:</strong>
                    <ul style="margin-top: 15px;">
                        <li style="margin-bottom: 12px;"><strong>Code editor:</strong> opens any text file up to 2 MB,
                            with line numbers. Tab and Shift+Tab indent, Ctrl+S saves, and long lines can wrap. It has
                            no syntax highlighting. Files that aren't text are downloaded instead.
                        </li>

                        <li style="margin-bottom: 12px;"><strong>Trash:</strong> deleted items go to a hidden
                            <code>.trash</code> folder, which shows where each one came from and when it was deleted. To
                            put one back, move it to that folder. You can also empty the trash, or delete for good
                            without the trash.</li>

                        <li style="margin-bottom: 12px;"><strong>Zip files:</strong>
                            <ul style="margin-top: 5px; font-size: 13px; color: var(--text-2);">
                                <li><strong>Compress:</strong> select files or folders and make one
                                    <code>.zip</code> file of them.</li>
                                <li><strong>Extract:</strong> unzip a <code>.zip</code> file into the folder it is in, or
                                    into a folder you name.</li>
                            </ul>
                        </li>

                        <li style="margin-bottom: 12px;"><strong>Many files at once:</strong> tick the boxes (or
                            <strong>Select all</strong>) to <strong>copy</strong>, <strong>move</strong>,
                            <strong>delete</strong> or <strong>compress</strong> them together.
                        </li>

                        <li style="margin-bottom: 12px;"><strong>No surprise overwrites:</strong> before it copies,
                            moves or extracts files, it checks for files with the same names and asks before it replaces
                            them.</li>

                        <li style="margin-bottom: 12px;"><strong>Upload:</strong> drag files into the upload window to
                            put them in the folder you are in.</li>

                        <li><strong>SQLite Explorer:</strong> <code>.sqlite</code> files, such as the error log, open in
                            the SQLite Explorer, where you can browse tables, change rows and run SQL.</li>
                    </ul>
                </div>

                <div class="info-box"
                    style="background: rgba(220, 38, 38, 0.05); border-color: rgba(220, 38, 38, 0.1);">
                    <strong><i class="fas fa-shield-alt"></i> Off until you turn it on:</strong>
                    <p style="margin-top: 5px;">The file manager and the SQLite Explorer can change any file or database
                        of the site, which is the same as running any code on the server. So they stay off, and out of
                        the menu, until you add <code>define('ADMIN_FILE_TOOLS', true);</code> to
                        <code>config.php</code>; the admin panel can't turn them on. Only admins can open them, and they
                        type their password again first (it lasts 15 minutes). Every path is checked, so nobody can go
                        outside the project folder. On a live site, changing files over SSH or SFTP is safer: turn them
                        off again when you're done.
                    </p>
                </div>
            </section>

            <section id="backups">
                <h2>Backups</h2>
                <p>LaunchX backs up the <strong>database</strong> and the <strong>project files</strong> separately,
                    each on its own schedule, on <strong>Admin &gt; System &gt; Backups</strong>. The backups are saved
                    in the <code>/backups</code> folder.</p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong><i class="fas fa-save"></i> Two kinds of backup:</strong>
                    <p style="margin-top: 10px;">Each kind has its own schedule, set as a number of hours or days
                        (<strong>0</strong> turns that kind off):</p>
                    <ul style="margin-top: 10px;">
                        <li style="margin-bottom: 15px;">
                            <strong>1. Database backups (.sql):</strong>
                            <p style="font-size: 13px; color: var(--text-2);">Every user, subscription, setting and
                                support ticket. They are small and quick to make, so they can run often (every hour by
                                default).</p>
                        </li>
                        <li style="margin-bottom: 15px;">
                            <strong>2. File backups (.zip):</strong>
                            <p style="font-size: 13px; color: var(--text-2);">The whole project folder: the code,
                                <code>config.php</code> and the uploaded pictures. They are bigger, so they run less
                                often (every 7 days by default).</p>
                        </li>
                    </ul>
                </div>

                <h3>Backup settings</h3>
                <div class="step-list">
                    <div class="step-item">
                        <h4>How many to keep</h4>
                        <p>To keep your server from running out of disk space, set how many backups of each kind to
                            keep (48 database backups and 4 file backups by default). When a new backup is made, the
                            oldest ones over that number are deleted.</p>
                    </div>
                    <div class="step-item">
                        <h4>Files and folders to leave out</h4>
                        <p>The file backup skips the folders in this list (by default <code>backups</code>,
                            <code>tmp</code>, <code>node_modules</code>, <code>vendor</code> and <code>.git</code>).
                            Add large folders you don't need, to make backups smaller and faster.</p>
                    </div>
                    <div class="step-item">
                        <h4>Scheduled and manual backups</h4>
                        <p>Scheduled backups start from the <a href="#cron">scheduled job</a> or when a signed-in user
                            opens the dashboard, and run as a separate PHP process in the background, so pages don't
                            wait.
                            <strong>Back up database now</strong> and <strong>Back up files now</strong> run while you
                            wait and show whether it worked. Both need PHP to be allowed to start programs
                            (<code>exec()</code>); if it isn't, the Backups page explains what to change. If backups
                            don't start, set <code>PHP_CLI_PATH</code> in <code>config.php</code> to the command-line
                            PHP.</p>
                    </div>
                </div>

                <div class="info-box" style="background: color-mix(in srgb, var(--primary) 5%, transparent); margin-bottom: 30px;">
                    <strong><i class="fas fa-download"></i> Download and delete:</strong>
                    <p style="margin-top: 5px;">The Backups page lists every backup. Download one to your computer, or
                        delete old ones to free space.</p>
                </div>

                <h3>Copies somewhere else (offsite)</h3>
                <p>A backup on the same server is lost with the server. Under <strong>Offsite copies</strong>, choose
                    where each new backup also goes, and LaunchX sends a copy there as soon as it's made, scheduled
                    or by hand:</p>
                <div class="step-list">
                    <div class="step-item">
                        <h4>S3-compatible storage</h4>
                        <p>Amazon S3, Cloudflare R2, Backblaze B2, Wasabi, DigitalOcean Spaces, MinIO or any other
                            storage that speaks S3. Fill in the bucket, the access key ID and secret, the region
                            (<code>auto</code> for R2) and, for anything other than Amazon, the endpoint, such as
                            <code>https://&lt;account&gt;.r2.cloudflarestorage.com</code>. Big backups go up in parts,
                            so there's no 5 GB limit to worry about. Give the key access to that one bucket only.</p>
                    </div>
                    <div class="step-item">
                        <h4>Another server, over SFTP</h4>
                        <p>Any server you can reach with SSH: a second VPS, a storage box, a NAS at home. Fill in the
                            host, port and user, then a password or a private key without a passphrase (make one just
                            for this). Paste the server's <strong>fingerprint</strong> too
                            (<code>ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub</code> on that server shows it):
                            LaunchX then refuses to send anything to a server that isn't that one. Copies are written
                            under a temporary name and renamed when complete, so a copy cut short is never mistaken
                            for a good one.</p>
                    </div>
                    <div class="step-item">
                        <h4>Sealed with a passphrase</h4>
                        <p>Set a passphrase and every copy is encrypted on your server before it leaves (AES-256-GCM,
                            ending in <code>.enc</code>), so the storage company only ever holds unreadable files. A
                            sealed copy that was changed, cut short or put together in another order won't open.
                            <strong>Keep the passphrase somewhere safe, away from this server:</strong> without it, no
                            one can open the copies, us included.</p>
                    </div>
                    <div class="step-item">
                        <h4>Test it, and how many to keep there</h4>
                        <p><strong>Save and test</strong> sends a small file, lists it, reads it back and deletes it,
                            and says in plain words what went wrong if any step fails (a wrong secret, region, bucket,
                            password or fingerprint). Offsite, LaunchX keeps the newest 30 database and 8 file copies
                            by default and deletes older backup files in its <code>db/</code> and <code>files/</code>
                            folders there, so give it a folder of its own. Saved secrets are never shown again: leave
                            a box empty to keep the one saved.</p>
                    </div>
                </div>

                <h3>Restore</h3>
                <div class="step-list">
                    <div class="step-item">
                        <h4>Put a database backup back</h4>
                        <p>Each database backup has a <strong>Restore</strong> button. LaunchX asks first, then needs
                            your password and the word RESTORE. It saves a copy of the database as it is now
                            (<code>…_before-restore_….sql</code>), puts the backup back, and applies any database
                            changes made since that backup, so an older backup works with this version of LaunchX. If
                            the backup can't be read in, the database is put back as it was and nothing changes. To
                            undo a restore, restore the <code>before-restore</code> copy.</p>
                    </div>
                    <div class="step-item">
                        <h4>Bring back an offsite copy</h4>
                        <p><strong>See the copies there</strong> lists what's in the bucket or on the other server,
                            marking the sealed ones and the ones already on this server. <strong>Bring back</strong>
                            downloads one (and opens it with the saved passphrase, or the one you type), ready to
                            restore. This is how you start again on a new server: install LaunchX, set up the same
                            offsite copies, bring back the newest backup and restore it.</p>
                    </div>
                    <div class="step-item">
                        <h4>Upload one from your computer</h4>
                        <p><strong>Upload</strong> on the Database backups card takes a <code>.sql</code> backup, or a
                            sealed <code>.sql.enc</code> copy with its passphrase, and adds it to the list. Files that
                            aren't a LaunchX database backup are refused.</p>
                    </div>
                    <div class="step-item">
                        <h4>Files backups</h4>
                        <p>A files backup is a zip of the project: download it (or bring it back) and unzip what you
                            need. The <code>backups</code> folder is never inside it.</p>
                    </div>
                </div>

                <div class="info-box" style="background: color-mix(in srgb, var(--primary) 5%, transparent);">
                    <strong><i class="fas fa-bell"></i> When a backup fails:</strong>
                    <p style="margin-top: 5px;">The Backups page shows it, the reason goes to the error log and to
                        <code>backups/db/error.log</code> or <code>backups/files/error.log</code>, and the
                        <code>backup.failed</code> webhook tells your own server (with the kind, the step that failed,
                        the file and the error), so you can be alerted. A backup whose offsite copy failed is still
                        kept on this server.</p>
                </div>
            </section>

            <section id="activity">
                <h2>Activity log</h2>
                <p><strong>Admin &gt; System &gt; Activity log</strong> shows who changed what, and when: settings
                    (with the old and the new value), accounts, plans, payouts, the store, files, backups and more,
                    admins signing in, and signing in as a member. Changes made through the API are listed under the
                    key's owner.</p>
                <ul>
                    <li>Secrets are never written down. A changed key or password is only marked "changed".</li>
                    <li>Filter by kind, by who did it or by a word, and download what you see as a CSV file.</li>
                    <li>Choose how long entries are kept, from 3 months to 5 years. The cron job deletes older ones.</li>
                </ul>
                <p>The lists of payments, store orders, payouts and users download as CSV files too. They open in
                    Excel with accents intact, and a cell that starts like a formula is kept as plain text.</p>
            </section>

            <section id="logs">
                <h2>Error log</h2>
                <p>LaunchX records the site's errors itself, with no outside service. A small error catcher,
                    <code>watcher.php</code>, keeps them, and you read them on <strong>Admin &gt; System &gt;
                        Errors</strong>.</p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong><i class="fas fa-microscope"></i> What the watcher catches:</strong>
                    <p style="margin-top: 10px;">The watcher loads before anything else and records three kinds of
                        problem:</p>
                    <ul style="margin-top: 10px;">
                        <li style="margin-bottom: 12px;"><strong>1. Warnings and notices:</strong> PHP messages that may
                            point to a bug.</li>
                        <li style="margin-bottom: 12px;"><strong>2. Uncaught exceptions:</strong> errors in the code,
                            with the full stack trace to show where it failed.</li>
                        <li style="margin-bottom: 12px;"><strong>3. Fatal errors:</strong> crashes such as running out of
                            memory or a syntax error, which would otherwise leave a blank page. A shutdown function
                            catches these.</li>
                    </ul>
                </div>

                <div class="info-box"
                    style="background: rgba(16, 185, 129, 0.05); border-color: rgba(16, 185, 129, 0.1); margin-bottom: 30px;">
                    <strong><i class="fas fa-database"></i> Its own database:</strong>
                    <p style="margin-top: 5px;">The watcher writes to its own SQLite file,
                        <code>database/system_errors.sqlite</code>. If MySQL is down, errors are still recorded.</p>
                </div>

                <div class="step-list">
                    <div class="step-item">
                        <h4>Debug mode</h4>
                        <p>The <strong>Debug mode</strong> button on <strong>Admin &gt; System &gt; Errors</strong>
                            turns it on or off (see <a href="#debug-mode">Debug mode and error handling</a>).</p>
                        <ul style="margin-top: 10px; font-size: 13px; color: var(--text-2);">
                            <li style="margin-bottom: 8px;"><strong>On:</strong> for development. Errors show the PHP
                                message and stack trace in the browser, so you can fix them.</li>
                            <li><strong>Off:</strong> for a live site. Visitors see the normal error page (500), and the
                                details go to the error log.</li>
                        </ul>
                    </div>
                </div>

                <div class="info-box" style="margin-top: 30px;">
                    <strong><i class="fas fa-bug"></i> What each entry shows:</strong>
                    <p style="margin-top: 5px;">The level, the message, the <strong>address</strong> that was open,
                        the <strong>file</strong> and <strong>line</strong>, the time and the <strong>full stack
                            trace</strong>. <strong>Clear</strong> deletes every entry.</p>
                </div>
            </section>

            <section id="notifications">
                <h2>Broadcasts, the inbox and push</h2>
                <p>Tell members what's new from <strong>Admin &gt; Notifications &gt; Broadcast</strong>: write it once,
                    pick who gets it, and send it to their <strong>inbox</strong> on the site, to their
                    <strong>phone or browser</strong> as a push notification, and <strong>by email</strong>. The inbox
                    always works; push needs <a href="#settings-push">Push notifications (FCM)</a> and email needs a
                    From address in <a href="#settings-email">Settings &gt; Email</a>. A way that isn't set up is
                    greyed out, with a link to set it up.</p>

                <div class="info-box" style="margin-top: 20px; margin-bottom: 30px;">
                    <strong><i class="fas fa-bullhorn"></i> Who gets it:</strong>
                    <ul style="margin-top: 10px;">
                        <li style="margin-bottom: 12px;"><strong>Everyone</strong>, <strong>paying members</strong>
                            (a seat on a team plan counts) or <strong>free members</strong>.</li>
                        <li style="margin-bottom: 12px;"><strong>Narrow it down</strong> by plan, by the language
                            they read the site in, by country (the one on their billing details, else where they signed
                            up from), and by their last visit: seen in the last 30 days, or away for 30 days or more
                            (any number of days), for a "here's what you missed".</li>
                        <li style="margin-bottom: 12px;">The page counts as you pick: how many members it reaches, how
                            many by email and how many have push on. Only verified accounts get broadcasts.</li>
                        <li style="margin-bottom: 12px;"><strong>Email me a test</strong> sends the email to you
                            alone first.</li>
                    </ul>
                </div>

                <div class="step-list">
                    <div class="step-item">
                        <h4>Emails go out in the background</h4>
                        <p>Each member gets the email in their own language, from the <strong>Broadcast</strong>
                            template (restyle it under <strong>Admin &gt; Notifications &gt; Emails</strong>; it has a
                            Malay copy). They go out at the rate you set under <strong>Settings</strong> on the
                            Broadcast page (60 a minute unless you change it; 0 sends as fast as your mail server
                            takes them), so a big list stays under your mail provider's limit. The list of sent
                            broadcasts shows how many went, failed and unsubscribed. Where the host doesn't allow
                            background jobs, the <a href="#cron">cron job</a> sends them, and so does the Broadcast
                            page while it's open. A failed email is tried three times.</p>
                    </div>
                    <div class="step-item">
                        <h4>Unsubscribing</h4>
                        <p>Every broadcast email has an <strong>unsubscribe link</strong>, and the headers Gmail,
                            Yahoo and Apple Mail turn into an unsubscribe button (one click, RFC 8058). Members can also
                            switch <strong>News by email</strong> off and on from their profile. Receipts, password
                            resets and other emails about their account always reach them. Admin &gt; Users shows each
                            member's choice, country and last visit.</p>
                    </div>
                    <div class="step-item">
                        <h4>The sign-up box</h4>
                        <p>The sign-up form has an "Email me news and offers" box, ticked unless you change it.
                            For visitors in the EU and the UK, the law asks for a box they tick themselves: pick
                            <strong>A box, not ticked</strong> on the Broadcast page. <strong>No box</strong> gives
                            everyone news until they unsubscribe.</p>
                    </div>
                    <div class="step-item">
                        <h4>The member's inbox</h4>
                        <p>Members open it from <strong>Notifications</strong> in the menu or
                            <code>/notifications</code>. It shows the broadcasts sent to them since they joined, and a
                            broadcast sent by email or push only stays out of it. Opening it marks them read and
                            clears the count in the menu.</p>
                    </div>
                    <div class="step-item">
                        <h4>From your own code</h4>
                        <p><code>POST /api/v1/admin/notifications</code> sends one with an admin key, with the same
                            choices (see <code>docs/API.md</code>).</p>
                    </div>
                </div>

                <div class="info-box"
                    style="background: rgba(16, 185, 129, 0.05); border-color: rgba(16, 185, 129, 0.1); margin-top: 30px;">
                    <strong><i class="fas fa-mobile-screen-button"></i> Installed app (PWA):</strong>
                    <p style="margin-top: 5px;">When members install your site as an app (see <a
                            href="#settings-pwa">Install as app</a>), push notifications look like the notifications
                        of any other app on their phone.</p>
                </div>
            </section>






            <footer
                style="margin-top: 100px; padding-top: 40px; border-top: 1px solid var(--border); color: var(--text-light); font-size: 14px; text-align: center;">
                &copy; <?= date('Y') ?> <?= htmlspecialchars(setting('app_name', 'LaunchX')) ?>. All rights reserved.
            </footer>
        </main>
    </div>

    <button type="button" id="backToTop" aria-label="Back to top">
        <i class="fas fa-arrow-up" aria-hidden="true"></i>
    </button>

    <div id="docsLive" class="sr-only" aria-live="polite"></div>

    <script>
        // Theme buttons show the current state; the theme itself was set at the top of <body>
        function syncThemeButtons() {
            const dark = !document.body.classList.contains('light-mode');
            document.querySelectorAll('.theme-btn').forEach(function (btn) {
                btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
                const icon = btn.querySelector('i');
                if (icon) {
                    icon.classList.toggle('fa-moon', !dark);
                    icon.classList.toggle('fa-sun', dark);
                }
            });
        }
        syncThemeButtons();

        // Follow the system setting until the reader picks a theme here
        if (window.matchMedia) {
            const scheme = window.matchMedia('(prefers-color-scheme: dark)');
            const onScheme = function (e) {
                let saved = null;
                try { saved = localStorage.getItem('theme'); } catch (err) {}
                if (saved) return;
                document.body.classList.toggle('light-mode', !e.matches);
                syncThemeButtons();
            };
            if (scheme.addEventListener) scheme.addEventListener('change', onScheme);
        }

        function announce(msg) {
            const live = document.getElementById('docsLive');
            if (!live) return;
            live.textContent = '';
            setTimeout(function () { live.textContent = msg; }, 50);
        }

        // Clipboard Helper with Fallback
        async function copyToClipboard(text) {
            if (navigator.clipboard && window.isSecureContext) {
                return await navigator.clipboard.writeText(text);
            } else {
                const textArea = document.createElement("textarea");
                textArea.value = text;
                textArea.style.position = "fixed";
                textArea.style.left = "-9999px";
                textArea.style.top = "-9999px";
                document.body.appendChild(textArea);
                textArea.focus();
                textArea.select();
                try {
                    document.execCommand('copy');
                    textArea.remove();
                    return Promise.resolve();
                } catch (err) {
                    textArea.remove();
                    return Promise.reject(err);
                }
            }
        }

        function copyAiPrompt(btn) {
            const promptText = document.getElementById('aiPromptText').innerText;
            copyToClipboard(promptText).then(() => {
                const originalText = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check" aria-hidden="true"></i> <span>Copied</span>';
                btn.style.background = '#047857';
                announce('Prompt copied');
                setTimeout(() => {
                    btn.innerHTML = originalText;
                    btn.style.background = '';
                }, 2000);
            }).catch(err => {
                console.error('Failed to copy: ', err);
            });
        }

        function toggleTheme() {
            const isLight = document.body.classList.toggle('light-mode');
            try { localStorage.setItem('theme', isLight ? 'light' : 'dark'); } catch (e) {}
            syncThemeButtons();
        }

        // Mobile Menu Toggle
        function toggleMobileMenu(force) {
            const aside = document.querySelector('aside');
            const open = typeof force === 'boolean' ? force : !aside.classList.contains('open');
            aside.classList.toggle('open', open);
            document.querySelector('.mobile-overlay').classList.toggle('open', open);
            const menuBtn = document.querySelector('.mobile-menu-btn');
            if (menuBtn) menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                setTimeout(function () { const s = document.getElementById('docsSearch'); if (s) s.focus(); }, 50);
            } else if (menuBtn && aside.contains(document.activeElement)) {
                menuBtn.focus();
            }
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && document.querySelector('aside.open')) toggleMobileMenu(false);
        });

        // Smooth scroll for nav links
        document.querySelectorAll('.nav-link').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const targetId = this.getAttribute('href');
                const targetElement = document.querySelector(targetId);

                // Leave room for the sticky top bar on small screens
                const topGap = window.innerWidth <= 1024 ? 80 : 20;
                window.scrollTo({
                    top: targetElement.getBoundingClientRect().top + window.scrollY - topGap,
                    behavior: 'smooth'
                });

                // Update active state
                document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
                this.classList.add('active');

                // Close mobile menu if open, then move focus to the section
                if (window.innerWidth <= 1024) {
                    toggleMobileMenu(false);
                }
                if (targetElement) {
                    if (!targetElement.hasAttribute('tabindex')) targetElement.setAttribute('tabindex', '-1');
                    targetElement.focus({ preventScroll: true });
                }
            });
        });

        // Search functionality for sidebar (Deep Search)
        const searchInput = document.getElementById('docsSearch');
        const navGroups = document.querySelectorAll('.nav-group');

        const escHtml = s => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        const escRe = s => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

        searchInput.addEventListener('input', function (e) {
            const term = e.target.value.toLowerCase().trim();

            navGroups.forEach(group => {
                const links = group.querySelectorAll('.nav-link');
                let hasVisibleLink = false;

                links.forEach(link => {
                    const targetId = link.getAttribute('href');
                    const targetElement = document.querySelector(targetId);

                    const originalText = link.getAttribute('data-original-text') || link.textContent;
                    if (!link.hasAttribute('data-original-text')) {
                        link.setAttribute('data-original-text', originalText);
                    }

                    const linkText = originalText.toLowerCase();
                    const contentText = targetElement ? targetElement.textContent.toLowerCase() : '';

                    if (term === '') {
                        link.textContent = originalText;
                        link.style.display = 'block';
                        hasVisibleLink = true;
                    } else if (linkText.includes(term) || contentText.includes(term)) {
                        link.style.display = 'block';
                        hasVisibleLink = true;

                        // Highlight matching text in the link label
                        const regex = new RegExp('(' + escRe(escHtml(term)) + ')', 'gi');
                        link.innerHTML = escHtml(originalText).replace(regex, '<mark>$1</mark>');
                    } else {
                        link.style.display = 'none';
                    }
                });

                if (hasVisibleLink || term === '') {
                    group.style.display = 'block';
                } else {
                    group.style.display = 'none';
                }
            });
        });

        // Scroll Spy & Back to Top
        const backToTopBtn = document.getElementById('backToTop');
        window.addEventListener('scroll', function () {
            // Scroll Spy
            const sections = document.querySelectorAll('section[id]');
            const scrollPos = window.scrollY + 150;

            sections.forEach(section => {
                if (section.offsetTop <= scrollPos &&
                    section.offsetTop + section.offsetHeight > scrollPos) {
                    document.querySelectorAll('.nav-link').forEach(link => {
                        link.classList.remove('active');
                        if (link.getAttribute('href') === `#${section.id}`) {
                            link.classList.add('active');
                        }
                    });
                }
            });

            // Back to Top Visibility
            if (window.scrollY > 500) {
                backToTopBtn.style.display = 'flex';
            } else {
                backToTopBtn.style.display = 'none';
            }
        });

        backToTopBtn.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });

        // Add Copy Buttons to all pre blocks (the AI prompt has its own button)
        document.querySelectorAll('pre').forEach(pre => {
            if (pre.id === 'aiPromptText') return;
            const copyBtn = document.createElement('button');
            copyBtn.type = 'button';
            copyBtn.innerHTML = '<i class="fas fa-copy" aria-hidden="true"></i>';
            copyBtn.className = 'copy-btn';
            copyBtn.title = 'Copy code';
            copyBtn.setAttribute('aria-label', 'Copy code');

            copyBtn.onclick = () => {
                const textToCopy = pre.innerText.trim();
                copyToClipboard(textToCopy).then(() => {
                    copyBtn.innerHTML = '<i class="fas fa-check" aria-hidden="true"></i>';
                    announce('Code copied');
                    setTimeout(() => copyBtn.innerHTML = '<i class="fas fa-copy" aria-hidden="true"></i>', 2000);
                }).catch(err => {
                    console.error('Failed to copy: ', err);
                });
            };

            pre.style.position = 'relative';
            pre.classList.add('has-copy');
            pre.appendChild(copyBtn);
        });
    </script>
</body>

</html>