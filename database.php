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
