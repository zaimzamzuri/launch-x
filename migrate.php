<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require 'config.php';
require 'database.php';

$pdo = db();

// Ensure migrations table exists
$pdo->exec("
CREATE TABLE IF NOT EXISTS migrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    migration VARCHAR(255) NOT NULL,
    batch INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$action = $argv[1] ?? 'up';

$migrationsDir = __DIR__ . '/database/migrations';
if (!is_dir($migrationsDir)) {
    mkdir($migrationsDir, 0755, true);
}

if ($action === 'rollback') {
    // Get last batch number
    $stmt = $pdo->query("SELECT MAX(batch) as max_batch FROM migrations");
    $maxBatch = (int)$stmt->fetchColumn();

    if ($maxBatch === 0) {
        echo "Nothing to rollback.\n";
        exit;
    }

    echo "Rolling back batch {$maxBatch}...\n";

    // Get migrations for the last batch
    $stmt = $pdo->prepare("SELECT id, migration FROM migrations WHERE batch = ? ORDER BY id DESC");
    $stmt->execute([$maxBatch]);
    $migrations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($migrations as $m) {
        $file = $migrationsDir . '/' . $m['migration'] . '.php';
        if (file_exists($file)) {
            $migrationClass = require $file;
            echo "Rolling back: {$m['migration']}...\n";
            $migrationClass->down($pdo);
        } else {
            echo "Warning: Migration file {$file} not found. Skipped executing down().\n";
        }
        
        // Remove from tracking
        $delStmt = $pdo->prepare("DELETE FROM migrations WHERE id = ?");
        $delStmt->execute([$m['id']]);
        echo "  ✓ Rolled back {$m['migration']}\n";
    }

    echo "Rollback completed.\n";

} else {
    // Run migrations
    $ran = migrations_up($pdo, function ($line) {
        echo $line, "\n";
    });
    echo $ran ? "Migration completed successfully.\n" : "Nothing to migrate.\n";
}
