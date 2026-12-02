<?php
/**
 * Standalone Watcher - Catching everything including Fatal Errors
 */

// Toggle Debug Mode based on flag file
if (file_exists(__DIR__ . '/database/debug_mode.on')) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    // We still report all to the watcher, just don't display to user
    error_reporting(E_ALL);
}

function watcher_log($level, $message, $file = null, $line = null, $trace = null) {
    try {
        // Path to SQLite file - keep it in a protected directory
        $dbFile = __DIR__ . '/database/system_errors.sqlite';
        
        // Ensure directory exists
        if (!is_dir(dirname($dbFile))) {
            mkdir(dirname($dbFile), 0755, true);
        }

        $pdo = new PDO("sqlite:" . $dbFile);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Auto-create table if it doesn't exist
        $pdo->exec("CREATE TABLE IF NOT EXISTS system_errors (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            level TEXT,
            message TEXT,
            file TEXT,
            line INTEGER,
            trace TEXT,
            url TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
        
        $stmt = $pdo->prepare("INSERT INTO system_errors (level, message, file, line, trace, url) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$level, $message, $file, $line, $trace, $url]);
    } catch (Exception $e) {
        // Last resort: standard PHP error log
        error_log("Watcher (SQLite) failed: " . $e->getMessage());
    }
}

// 1. Catch Normal Errors
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return;
    watcher_log('Error', $errstr, $errfile, $errline);

    if (file_exists(__DIR__ . '/database/debug_mode.on')) {
        return false;
    }
});

// 2. Catch Exceptions
set_exception_handler(function($e) {
    watcher_log('Exception', $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString());
    
    if (file_exists(__DIR__ . '/database/debug_mode.on')) {
        // Show ugly PHP error in Debug Mode
        http_response_code(500);
        echo "<div style='background:#f8d7da; color:#721c24; padding:20px; font-family:monospace; margin:20px; border:1px solid #f5c6cb; border-radius:5px;'>";
        echo "<h3>Uncaught Exception</h3>";
        echo "<strong>Message:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
        echo "<strong>File:</strong> " . htmlspecialchars($e->getFile()) . ":" . $e->getLine() . "<br><br>";
        echo "<strong>Stack Trace:</strong><br>";
        echo nl2br(htmlspecialchars($e->getTraceAsString()));
        echo "</div>";
    } else {
        // Production: Show generic 500 error
        if (function_exists('abort')) {
            abort(500);
        } else {
            http_response_code(500);
            echo "<h1>500 Internal Server Error</h1><p>The watcher caught a critical exception.</p>";
        }
    }
});

// 3. THE MAGIC: Catch Fatal Errors (Shutdown)
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== NULL && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        watcher_log('Fatal', $error['message'], $error['file'], $error['line']);
    }
});
