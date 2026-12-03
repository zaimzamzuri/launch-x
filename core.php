<?php

// Global Error Handlers
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return;
    logSystemError('Error', $errstr, $errfile, $errline);
    
    // In Debug Mode, let PHP's internal handler show the error (Warnings, Notices, etc.)
    if (file_exists(ROOT_PATH . '/database/debug_mode.on')) {
        return false;
    }
});

set_exception_handler(function($e) {
    logSystemError('Exception', $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString());
    
    if (file_exists(ROOT_PATH . '/database/debug_mode.on')) {
        http_response_code(500);
        echo "<div style='background:#fef2f2; color:#991b1b; padding:24px; font-family:ui-monospace, monospace; margin:20px; border:1px solid #fecaca; border-radius:12px; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);'>";
        echo "<h3 style='margin-top:0; color:#dc2626; border-bottom:1px solid #fecaca; padding-bottom:12px; margin-bottom:16px;'>Uncaught Exception</h3>";
        echo "<strong>Message:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
        echo "<strong>File:</strong> " . htmlspecialchars($e->getFile()) . ":" . $e->getLine() . "<br><br>";
        echo "<strong>Stack Trace:</strong><br>";
        echo "<pre style='background:#fff; padding:12px; border-radius:6px; border:1px solid #fecaca; font-size:12px; overflow-x:auto;'>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
        echo "</div>";
        exit;
    }
    
    abort(500);
});

$routes = [];

function get($uri, $action, $middleware = [])
{
    global $routes;
    $routes['GET'][] = compact('uri', 'action', 'middleware');
}

function post($uri, $action, $middleware = [])
{
    global $routes;
    $routes['POST'][] = compact('uri', 'action', 'middleware');
}

function dispatch()
{
    // The developer API answers on its own: JSON, signed in with a key (no session, form token or
    // maintenance page). See controllers/ApiController.php.
    $path = trim((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    if (str_starts_with($path, 'index.php')) {
        $path = trim(substr($path, 9), '/');
    }
    if ($path === 'api/v1' || str_starts_with($path, 'api/v1/')) {
        ApiController::handle($_SERVER['REQUEST_METHOD'] ?? 'GET', substr($path, 6));
        return;
    }
    handleAffiliateTracking();
    try {
        global $routes;

        checkMaintenance();
        verify_csrf();

        $uri = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');

        if (str_starts_with($uri, 'index.php')) {
            $uri = trim(substr($uri, 9), '/');
        }

        $method = $_SERVER['REQUEST_METHOD'];

        foreach ($routes[$method] ?? [] as $route) {

            $pattern = preg_replace('#\{[^}]+\}#', '([^/]+)', $route['uri']);
            $pattern = "#^$pattern$#";

            if (preg_match($pattern, $uri, $matches)) {

                array_shift($matches);

                foreach ($route['middleware'] as $m) {
                    call_user_func($m);
                }

                // The admin panel stays in English (see admin_page_locale())
                if ($uri === 'admin' || str_starts_with($uri, 'admin/')) {
                    admin_page_locale();
                }

                if (is_array($route['action'])) {

                    [$controller, $method] = $route['action'];

                    $instance = new $controller;

                    return call_user_func_array([$instance, $method], $matches);
                }

                return call_user_func_array($route['action'], $matches);
            }
        }

        abort(404);
    } catch (Throwable $e) {
        logSystemError('Critical', $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString());
        
        if (file_exists(ROOT_PATH . '/database/debug_mode.on')) {
            http_response_code(500);
            echo "<div style='background:#f8d7da; color:#721c24; padding:20px; font-family:monospace; margin:20px; border:1px solid #f5c6cb; border-radius:5px;'>";
            echo "<h3>Critical Routing Error</h3>";
            echo "<strong>Message:</strong> " . htmlspecialchars($e->getMessage()) . "<br>";
            echo "<strong>File:</strong> " . htmlspecialchars($e->getFile()) . ":" . $e->getLine() . "<br><br>";
            echo "<strong>Stack Trace:</strong><br>";
            echo nl2br(htmlspecialchars($e->getTraceAsString()));
            echo "</div>";
            exit;
        }
        
        abort(500);
    }
}
