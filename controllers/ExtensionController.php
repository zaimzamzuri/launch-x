<?php

class ExtensionController
{
    // Web dashboard: download the extension + see access status.
    public function index()
    {
        if (setting('extension_enabled', '1') !== '1') {
            abort(404);
        }

        $hasAccess = isPro() || hasExtension() || hasRole('Admin');

        $me = User::find(auth()['id']);
        $expiresAt = $me ? access_until($me) : null;
        $daysLeft = !empty($expiresAt)
            ? max(0, (int) ceil((strtotime($expiresAt) - time()) / 86400))
            : null;

        view('extension/index', [
            'extName'   => setting('ext_name', setting('app_name', 'App') . ' Extension'),
            'version'   => ltrim((string) setting('ext_version', '1.0.0'), 'vV'),
            'hasAccess' => $hasAccess,
            'expiresAt' => $expiresAt,
            'daysLeft'  => $daysLeft,
        ]);
    }

    // Build the extension ZIP, injecting runtime config from the admin settings.
    public function downloadExtension()
    {
        if (setting('extension_enabled', '1') !== '1') {
            abort(404);
        }
        if (!isPro() && !hasRole('Admin')) {
            abort(403);
        }

        $sourceDir = ROOT_PATH . '/extensions/ext-app';
        if (!is_dir($sourceDir)) {
            die(t('Extension folder not found.'));
        }

        // Build-time configuration (all admin-driven).
        $version = ltrim((string) setting('ext_version', '1.0.0'), 'vV');
        if (!preg_match('/^\d+(\.\d+)*$/', $version)) {
            $version = '1.0.0';
        }
        $extName        = setting('ext_name', setting('app_name', 'App') . ' Extension');
        $extDescription = (string) setting('ext_description', '');
        $base           = rtrim(setting('app_url', BASE_URL), '/');
        $saasHost       = parse_url($base, PHP_URL_HOST);

        $tmpZip = ROOT_PATH . '/tmp/ext-app.zip';
        if (!is_dir(dirname($tmpZip))) {
            mkdir(dirname($tmpZip), 0755, true);
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            die(t('Failed to create ZIP.'));
        }

        // (1) Prepend runtime config to background.js AND sidebar.js.
        $config  = "const APP_VERSION='" . $version . "';";
        $config .= " const APP_BASE_URL='" . $base . "';";
        $config .= " const APP_API_URL='" . $base . "/api/extension';";
        $config .= ' const APP_NAME=' . json_encode($extName) . ";\n";

        foreach (['background.js', 'sidebar.js'] as $jsFile) {
            $path = $sourceDir . '/' . $jsFile;
            if (file_exists($path)) {
                $zip->addFromString($jsFile, $config . file_get_contents($path));
            }
        }

        // (2) Rewrite manifest.json: version, name, description, host_permissions.
        $manifest = json_decode((string) file_get_contents($sourceDir . '/manifest.json'), true) ?: [];
        $manifest['version'] = $version;
        $manifest['name'] = $extName;
        if ($extDescription !== '') {
            $manifest['description'] = $extDescription;
        }
        if (!isset($manifest['host_permissions']) || !is_array($manifest['host_permissions'])) {
            $manifest['host_permissions'] = [];
        }
        if ($saasHost) {
            $hostPerm = '*://' . $saasHost . '/*';
            if (!in_array($hostPerm, $manifest['host_permissions'], true)) {
                $manifest['host_permissions'][] = $hostPerm;
            }
        }
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        // (3) Override icon.png with the admin-uploaded PNG, if present.
        $iconSetting = (string) setting('ext_icon', '');
        $iconAbs = $iconSetting !== '' ? ROOT_PATH . '/public/' . ltrim($iconSetting, '/') : '';
        $iconWritten = false;
        if ($iconAbs !== '' && is_file($iconAbs)) {
            $zip->addFromString('icon.png', (string) file_get_contents($iconAbs));
            $iconWritten = true;
        }

        // Add every other source file verbatim (skipping the ones we already injected).
        $overridden = ['background.js', 'sidebar.js', 'manifest.json'];
        if ($iconWritten) {
            $overridden[] = 'icon.png';
        }
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($files as $file) {
            if ($file->isDir()) {
                continue;
            }
            $relativePath = str_replace('\\', '/', substr($file->getRealPath(), strlen($sourceDir) + 1));
            if (in_array($relativePath, $overridden, true)) {
                continue;
            }
            $zip->addFile($file->getRealPath(), $relativePath);
        }
        $zip->close();

        $safeName = trim(preg_replace('/[^a-z0-9]+/i', '-', strtolower((string) $extName)), '-') ?: 'extension';

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $safeName . '.zip"');
        header('Content-Length: ' . filesize($tmpZip));
        readfile($tmpZip);
        unlink($tmpZip);
        exit;
    }
}
