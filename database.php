<?php

// The MySQL / MariaDB address. utf8mb4 on the connection, so every script and emoji in names and
// messages is stored and read back as typed. DB_PORT is optional (3306 when not set).
function db_dsn(bool $withDatabase = true): string
{
    $dsn = 'mysql:host=' . DB_HOST;
    if (defined('DB_PORT') && DB_PORT) {
        $dsn .= ';port=' . (int) DB_PORT;
    }
    if ($withDatabase) {
        $dsn .= ';dbname=' . DB_NAME;
    }
    return $dsn . ';charset=utf8mb4';
}

function db()
{
    static $pdo;

    if (!$pdo) {
        try {
            $pdo = new PDO(
                db_dsn(),
                DB_USER,
                DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch (PDOException $e) {
            // Check if error is "Unknown database" (SQLSTATE HY000, Error 1049)
            if ($e->getCode() == 1049 || strpos($e->getMessage(), 'Unknown database') !== false) {
                // Connect without a database name to create it
                $tempPdo = new PDO(
                    db_dsn(false),
                    DB_USER,
                    DB_PASS,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
                $tempPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $tempPdo = null;

                // Retry connecting to the created database
                $pdo = new PDO(
                    db_dsn(),
                    DB_USER,
                    DB_PASS,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
            } else {
                throw $e;
            }
        }
    }

    return $pdo;
}

// Runs the migrations a database hasn't had yet, in order (migrate.php, and after a restore).
// Returns how many ran; $say gets a line for each.
function migrations_up(PDO $pdo, ?callable $say = null): int
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS migrations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        migration VARCHAR(255) NOT NULL,
        batch INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $applied = $pdo->query("SELECT migration FROM migrations")->fetchAll(PDO::FETCH_COLUMN);
    $files = glob(__DIR__ . '/database/migrations/*.php') ?: [];
    sort($files);
    $batch = ((int) $pdo->query("SELECT MAX(batch) FROM migrations")->fetchColumn()) + 1;
    $ran = 0;
    foreach ($files as $file) {
        $name = basename($file, '.php');
        if (in_array($name, $applied, true)) {
            continue;
        }
        $migration = require $file;
        if ($say) {
            $say("Migrating: $name...");
        }
        $migration->up($pdo);
        $pdo->prepare("INSERT INTO migrations (migration, batch) VALUES (?, ?)")->execute([$name, $batch]);
        if ($say) {
            $say("  \u{2713} Migrated $name");
        }
        $ran++;
    }
    return $ran;
}
