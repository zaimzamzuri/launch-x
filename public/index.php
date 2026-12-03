<?php
require_once '../watcher.php';

// Apple sends a visitor back from "Sign in with Apple" with a cross-site POST, and a payment gateway
// can send a buyer back the same way. That carries no session cookie (SameSite=Lax), and starting a
// session here would replace the visitor's own and sign them out. So bounce it, before any session
// starts, to a GET of the same address, which does carry it. Only the fields each one sends are kept.
$bouncePath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$bounceFields = null;
if (preg_match('#^/(?:index\.php/)?auth/[a-z]+/callback$#', $bouncePath)) {
    $bounceFields = ['code', 'state', 'user', 'error', 'error_description'];
} elseif (preg_match('#^/(?:index\.php/)?(?:subscription|store)/callback$#', $bouncePath)) {
    $bounceFields = ['record_type', 'transaction_id', 'exchange_reference_number', 'exchange_transaction_id', 'order_number',
        'currency', 'amount', 'payer_name', 'payer_email', 'payer_bank_name', 'status', 'status_description', 'checksum'];
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $bounceFields !== null) {
    $keep = array_intersect_key($_POST, array_flip($bounceFields));
    $keep = array_filter($keep, 'is_string');
    header('Cache-Control: no-store');
    // A relative address, so a site installed in a sub-folder works too.
    header('Location: callback?' . http_build_query($keep), true, 303);
    exit;
}
// The same for a buyer coming back from a gateway added in payments/ (/pay/{id}/return): its fields
// aren't known here, so every short text field is kept, with the order number from the address.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && preg_match('#^/(?:index\.php/)?pay/[a-z][a-z0-9_]{0,31}/return$#', $bouncePath)) {
    $keep = [];
    foreach (array_merge($_POST, $_GET) as $k => $v) {
        if (is_string($k) && is_string($v) && strlen($k) <= 64 && strlen($v) <= 2048 && count($keep) < 40) {
            $keep[$k] = $v;
        }
    }
    header('Cache-Control: no-store');
    header('Location: return?' . http_build_query($keep), true, 303);
    exit;
}

$isSecure = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $isSecure,
    'httponly' => true,
    'samesite' => 'Lax',
]);
// The developer API signs in with a key on each request: it gets no session (and no cookie)
if (preg_match('#^/(?:index\.php/)?api/v1(?:/|$)#', $bouncePath)) {
    $_SESSION = [];
} else {
    session_start();
}

require '../config.php';
require '../database.php';
require '../helpers.php';
require '../middleware.php';
require '../core.php';

require '../models/BaseModel.php';
require '../models/User.php';

require '../controllers/HomeController.php';
require '../controllers/AuthController.php';
require '../controllers/DashboardController.php';
require '../controllers/UserController.php';
require '../controllers/AdminController.php';
require '../controllers/SubscriptionController.php';
require '../controllers/ExtAuthController.php';
require '../controllers/ExtensionController.php';
require '../controllers/AffiliateController.php';
require '../controllers/SupportController.php';
require '../controllers/BackupController.php';
require '../controllers/FileManagerController.php';
require '../controllers/SqliteController.php';
require '../controllers/StoreController.php';
require '../controllers/StoreAdminController.php';
require '../controllers/EmailTemplateController.php';
require '../controllers/ExploreController.php';
require '../controllers/SocialAuthController.php';
require '../controllers/PaymentController.php';
require '../controllers/ApiController.php';
require '../controllers/DeveloperController.php';
require '../controllers/TwoStepController.php';
require '../controllers/AccountController.php';
require '../controllers/CouponController.php';
require '../controllers/InvoiceController.php';
require '../controllers/TeamController.php';
require '../controllers/LimitController.php';
require '../controllers/BroadcastController.php';
require '../controllers/PasskeyController.php';

require '../services/BayarcashService.php';
require '../services/StripeService.php';
require '../services/SocialAuthService.php';
require '../services/Webhooks.php';
require '../services/QrCode.php';
require '../services/PaymentGateway.php';
require '../services/Coupons.php';
require '../services/Tax.php';
require '../services/Invoices.php';
require '../services/InvoicePdf.php';
require '../services/Teams.php';
require '../services/Limits.php';
require '../services/Passkeys.php';
require '../services/PlanChange.php';
require '../services/Backups.php';
require '../services/Offsite.php';
require '../services/Broadcasts.php';

// Safe defaults for every page: other sites can't show it in a frame (clickjacking), the browser
// doesn't guess file types, other sites see only this site's name as the referrer, no page asks for
// the camera, microphone or location, and a site served over HTTPS stays on HTTPS.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: base-uri 'self'; object-src 'none'; frame-ancestors 'self'");
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if ($isSecure) {
    header('Strict-Transport-Security: max-age=31536000');
}

checkRememberLogin();
auth_sync();
locale_boot($isSecure);

require '../routes.php';

dispatch();
