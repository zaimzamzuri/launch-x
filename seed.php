<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require 'config.php';
require 'database.php';

$pdo = db();

$seedersDir = __DIR__ . '/database/seeders';
if (!is_dir($seedersDir)) {
    mkdir($seedersDir, 0755, true);
}

$files = glob($seedersDir . '/*.php');
sort($files);

if (empty($files)) {
    echo "No seeders found in database/seeders.\n";
    exit;
}

echo "Running seeders...\n\n";

foreach ($files as $file) {
    $seederName = basename($file, '.php');
    echo "Running: {$seederName}...\n";
    
    $seederClass = require $file;
    $seederClass->run($pdo);
    
    echo "  ✓ Completed {$seederName}\n\n";
}

echo "Seed completed successfully.\n";
