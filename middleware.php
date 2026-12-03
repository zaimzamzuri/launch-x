<?php

function authMiddleware()
{
    if (!auth()) {
        redirect(url('login'));
    }
}

// The File Manager and SQLite Explorer: off unless config.php turns them on, and only for an admin
// who typed their password in the last 15 minutes.
function adminFileToolsMiddleware()
{
    roleMiddleware('Admin');
    if (!admin_file_tools_enabled()) {
        http_response_code(403);
        view('admin/tools-off');
        exit;
    }
    if (password_recently_confirmed()) {
        return;
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $page = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'text/html') && empty($_SERVER['HTTP_X_REQUESTED_WITH']);
    if ($page) {
        // (A form sent after the 15 minutes is lost: they confirm, then do it again.)
        $next = $method === 'GET' ? ($_SERVER['REQUEST_URI'] ?? '') : (parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH) ?: '');
        redirect(url('admin/confirm-password?next=' . rawurlencode((string) $next)));
    }
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Please confirm your password again: reload the page.', 'message' => 'Please confirm your password again: reload the page.']);
    exit;
}

function roleMiddleware($roles)
{
    if (!hasRole($roles)) {
        abort(403);
    }
    if (in_array('Admin', (array) $roles, true) && twofa_required_for(auth()) && !twofa_enabled(auth())) {
        $_SESSION['twofa_msg'] = ['error', t('This site asks admins to use two-step sign-in. Turn it on here to open the admin pages.')];
        redirect(url('user/' . hash_id(auth()['id'])) . '#two-step');
    }
}
