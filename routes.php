<?php

get('', [HomeController::class, 'index']);
get('privacy-policy', [HomeController::class, 'privacy']);
post('consent', [HomeController::class, 'consent']);
get('terms-and-conditions', [HomeController::class, 'terms']);
// The short addresses people type
get('privacy', function () { header('Location: ' . url('privacy-policy'), true, 301); exit; });
get('terms', function () { header('Location: ' . url('terms-and-conditions'), true, 301); exit; });
get('run-cron', [HomeController::class, 'runCron']);
get('docs', [HomeController::class, 'docs']);

get('login', [AuthController::class, 'login']);
post('login', [AuthController::class, 'login']);
// Two-step sign-in: the code after the password (TwoStepController)
get('login/two-step', [TwoStepController::class, 'challenge']);
post('login/two-step', [TwoStepController::class, 'challenge']);
post('login/two-step/cancel', [TwoStepController::class, 'cancel']);
// Signing in with a passkey (PasskeyController; the page's script is public/assets/passkeys.js)
post('login/passkey/options', [PasskeyController::class, 'loginOptions']);
post('login/passkey', [PasskeyController::class, 'login']);
get('login/{secret}', [AuthController::class, 'login']);
post('login/{secret}', [AuthController::class, 'login']);

get('register', [AuthController::class, 'register']);
post('register', [AuthController::class, 'register']);
// Region-tagged registration: /register/en ties the new account to that region's currency.
get('register/{region}', [AuthController::class, 'register']);
post('register/{region}', [AuthController::class, 'register']);

get('verify/{token}', [AuthController::class, 'verify']);
get('verify-notice', [AuthController::class, 'verifyNotice']);
post('verify-otp', [AuthController::class, 'verifyOtp']);
post('resend-verification', [AuthController::class, 'resendVerification']);

get('forgot-password', [AuthController::class, 'forgotPassword']);
post('forgot-password', [AuthController::class, 'forgotPassword']);

get('reset-password/{token}', [AuthController::class, 'resetPassword']);
post('reset-password/{token}', [AuthController::class, 'resetPassword']);

post('logout', [AuthController::class, 'logout']);

// Sign-in with an outside account (Google, GitHub, Microsoft, Apple, Facebook, OpenID Connect).
get('auth/{provider}', [SocialAuthController::class, 'redirect']);
get('auth/{provider}/callback', [SocialAuthController::class, 'callback']);
post('auth/{provider}/link', [SocialAuthController::class, 'link'], ['authMiddleware']);
post('auth/{provider}/unlink', [SocialAuthController::class, 'unlink'], ['authMiddleware']);

get(
    'dashboard',
    [DashboardController::class, 'index'],
    ['authMiddleware']
);

// ─── Browser extension: token API (no middleware — CORS + bearer auth handled in-controller) ───
post('api/extension/login', [ExtAuthController::class, 'login']);
get('api/extension/session', [ExtAuthController::class, 'session']);
post('api/extension/logout', [ExtAuthController::class, 'logout']);

// ─── Browser extension: web dashboard + ZIP build/download ───
get('extension', [ExtensionController::class, 'index'], ['authMiddleware']);
get('extension/download', [ExtensionController::class, 'downloadExtension'], ['authMiddleware']);

// --- Explore More (promote the owner's other SaaS; view = any signed-in user, CRUD = Admin) ---
get('explore', [ExploreController::class, 'index'], ['authMiddleware']);
post('explore/save', [ExploreController::class, 'save'], ['authMiddleware', function () { roleMiddleware('Admin'); }]);
post('explore/delete/{id}', [ExploreController::class, 'delete'], ['authMiddleware', function () { roleMiddleware('Admin'); }]);

// Two-step sign-in on the profile page, and an admin's reset for someone who lost their phone
post('user/two-step/start', [TwoStepController::class, 'start'], ['authMiddleware']);
post('user/two-step/cancel-setup', [TwoStepController::class, 'cancelSetup'], ['authMiddleware']);
post('user/two-step/confirm', [TwoStepController::class, 'confirm'], ['authMiddleware']);
post('user/two-step/disable', [TwoStepController::class, 'disable'], ['authMiddleware']);
post('user/two-step/recovery-codes', [TwoStepController::class, 'recoveryCodes'], ['authMiddleware']);
post('user/data/download', [AccountController::class, 'export'], ['authMiddleware']);
post('user/delete', [AccountController::class, 'delete'], ['authMiddleware']);
post('admin/users/two-step-reset/{id}', [TwoStepController::class, 'adminReset'], ['authMiddleware', function () { roleMiddleware('Admin'); }]);

// Passkeys on the profile page, and an admin's "Remove passkeys" for someone who lost their device
post('user/passkeys/options', [PasskeyController::class, 'options'], ['authMiddleware']);
post('user/passkeys', [PasskeyController::class, 'add'], ['authMiddleware']);
post('user/passkeys/{id:[0-9]+}/rename', [PasskeyController::class, 'rename'], ['authMiddleware']);
post('user/passkeys/{id:[0-9]+}/delete', [PasskeyController::class, 'delete'], ['authMiddleware']);
post('admin/users/passkeys-reset/{id:[0-9]+}', [PasskeyController::class, 'adminReset'], ['authMiddleware', function () { roleMiddleware('Admin'); }]);

// The developer API's pages (the API itself, /api/v1, is answered by ApiController before routing)
post('user/api-keys', [DeveloperController::class, 'createKey'], ['authMiddleware']);
post('user/timezone', [UserController::class, 'reportTimezone'], ['authMiddleware']);
post('user/email-news', [BroadcastController::class, 'news'], ['authMiddleware']); // the profile's "News by email" switch
post('locale', [UserController::class, 'setLocale']);
post('subscription/coupon', [SubscriptionController::class, 'applyCoupon'], ['authMiddleware']);
post('subscription/trial', [SubscriptionController::class, 'startTrial'], ['authMiddleware']);
post('user/api-keys/{id}/revoke', [DeveloperController::class, 'revokeKey'], ['authMiddleware']);
get('admin/developer', [DeveloperController::class, 'admin'], ['authMiddleware', function () { roleMiddleware('Admin'); }]);
post('admin/developer', [DeveloperController::class, 'save'], ['authMiddleware', function () { roleMiddleware('Admin'); }]);
post('admin/developer/test', [DeveloperController::class, 'test'], ['authMiddleware', function () { roleMiddleware('Admin'); }]);
post('admin/developer/deliveries/{id}/retry', [DeveloperController::class, 'retry'], ['authMiddleware', function () { roleMiddleware('Admin'); }]);
post('admin/developer/keys/{id}/revoke', [DeveloperController::class, 'adminRevokeKey'], ['authMiddleware', function () { roleMiddleware('Admin'); }]);

get(
    'notifications',
    [HomeController::class, 'notifications'],
    ['authMiddleware']
);

get(
    'user/{id:[a-zA-Z0-9_\-]+}',
    [UserController::class, 'show'],
    ['authMiddleware']
);

post(
    'user/{id:[a-zA-Z0-9_\-]+}',
    [UserController::class, 'update'],
    ['authMiddleware']
);

post(
    'admin/settings/test-email',
    [AdminController::class, 'testEmail'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/settings',
    [AdminController::class, 'settings'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/settings',
    [AdminController::class, 'settings'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/users',
    [AdminController::class, 'users'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/users/export',
    [AdminController::class, 'exportUsers'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/impersonate/{id}',
    [AdminController::class, 'impersonate'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/stop-impersonating',
    [AdminController::class, 'stopImpersonating'],
    ['authMiddleware']
);

get(
    'admin/payouts',
    [AdminController::class, 'payouts'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/payouts/{id}',
    [AdminController::class, 'updatePayout'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/transactions',
    [AdminController::class, 'transactions'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/preview-page/{slug}',
    [AdminController::class, 'previewPage'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/payouts/manual/{id}',
    [AdminController::class, 'manualPayout'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/plans',
    [AdminController::class, 'plans'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/plans/create',
    [AdminController::class, 'createPlan'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/plans/create',
    [AdminController::class, 'createPlan'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/plans/edit/{id}',
    [AdminController::class, 'editPlan'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/plans/edit/{id}',
    [AdminController::class, 'editPlan'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/plans/delete/{id}',
    [AdminController::class, 'deletePlan'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'subscription',
    [SubscriptionController::class, 'index'],
    ['authMiddleware']
);

post(
    'subscription/checkout',
    [SubscriptionController::class, 'checkout'],
    ['authMiddleware']
);

// Moving to another plan when Stripe renews this one by itself: the price first, then the switch
get('subscription/change/preview', [SubscriptionController::class, 'stripeChangePreview'], ['authMiddleware']);
post('subscription/change', [SubscriptionController::class, 'stripeChange'], ['authMiddleware']);

post('subscription/billing', [SubscriptionController::class, 'billingPortal'], ['authMiddleware']);

post(
    'subscription/recheck',
    [SubscriptionController::class, 'stripeRecheck'],
    ['authMiddleware']
);

get(
    'subscription/stripe-success',
    [SubscriptionController::class, 'stripeSuccess'],
    ['authMiddleware']
);

get(
    'subscription/callback',
    [SubscriptionController::class, 'callback']
);

post(
    'subscription/callback',
    [SubscriptionController::class, 'callback']
);

get(
    'admin/statistics',
    [AdminController::class, 'statistics'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/traffic',
    [AdminController::class, 'traffic'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/users/create',
    [AdminController::class, 'createUser'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/users/create',
    [AdminController::class, 'createUser'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/users/edit/{id}',
    [AdminController::class, 'editUser'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/users/edit/{id}',
    [AdminController::class, 'editUser'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/users/add-pro-days/{id}',
    [AdminController::class, 'addProDays'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/users/remove-plan/{id}',
    [AdminController::class, 'removePlan'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/users/verify/{id}',
    [AdminController::class, 'verifyUser'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/users/delete/{id}',
    [AdminController::class, 'deleteUser'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'subscription/webhook',
    [SubscriptionController::class, 'webhook']
);

post(
    'subscription/stripe-webhook',
    [SubscriptionController::class, 'stripeWebhook']
);

// Payment methods added in payments/ (see services/PaymentGateway.php): the buyer comes back to
// /pay/{id}/return, the gateway reports payments to /pay/{id}/notify.
get('pay/{id}/return', [PaymentController::class, 'back']);
get('pay/{id}/notify', [PaymentController::class, 'notify']);
post('pay/{id}/notify', [PaymentController::class, 'notify']);

get(
    'subscription/sync/{id}',
    [SubscriptionController::class, 'sync'],
    ['authMiddleware']
);

post(
    'subscription/redeem',
    [SubscriptionController::class, 'redeem'],
    ['authMiddleware']
);

get(
    'affiliate',
    [AffiliateController::class, 'index'],
    ['authMiddleware']
);

get(
    'affiliate/referrals',
    [AffiliateController::class, 'referrals'],
    ['authMiddleware']
);

get(
    'affiliate/earnings',
    [AffiliateController::class, 'earnings'],
    ['authMiddleware']
);

get(
    'affiliate/payouts',
    [AffiliateController::class, 'payouts'],
    ['authMiddleware']
);

get(
    'affiliate/rankings',
    [AffiliateController::class, 'rankings'],
    ['authMiddleware']
);

post(
    'affiliate',
    [AffiliateController::class, 'index'],
    ['authMiddleware']
);

// Teams: several people on one plan (TeamController, services/Teams.php)
get('team', [TeamController::class, 'index'], ['authMiddleware']);
post('team/invite', [TeamController::class, 'invite'], ['authMiddleware']);
post('team/resend', [TeamController::class, 'resend'], ['authMiddleware']);
post('team/remove', [TeamController::class, 'remove'], ['authMiddleware']);
post('team/rename', [TeamController::class, 'rename'], ['authMiddleware']);
post('team/leave', [TeamController::class, 'leave'], ['authMiddleware']);
get('team/join/{token}', [TeamController::class, 'join']);
post('team/join/{token}', [TeamController::class, 'join'], ['authMiddleware']);

get(
    'support',
    [SupportController::class, 'userTickets'],
    ['authMiddleware']
);

get(
    'support/create',
    [SupportController::class, 'index'],
    ['authMiddleware']
);

post(
    'support/create',
    [SupportController::class, 'index'],
    ['authMiddleware']
);

get(
    'admin/tickets',
    [SupportController::class, 'adminTickets'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/tickets/{id}',
    [SupportController::class, 'adminViewTicket'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/tickets/{id}/reply',
    [SupportController::class, 'adminReplyTicket'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/tickets/{id}/status',
    [SupportController::class, 'adminChangeStatus'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

// Removed support/tickets in favor of support/

get(
    'support/{hash}',
    [SupportController::class, 'userViewTicket'],
    ['authMiddleware']
);

post(
    'support/{hash}/reply',
    [SupportController::class, 'userReplyTicket'],
    ['authMiddleware']
);

get(
    'admin/backups',
    [BackupController::class, 'index'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/backups/run',
    [BackupController::class, 'run'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/backups/download',
    [BackupController::class, 'download'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/backups/delete',
    [BackupController::class, 'delete'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/backups/settings',
    [BackupController::class, 'saveSettings'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/backups/offsite',
    [BackupController::class, 'saveOffsite'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/backups/fetch',
    [BackupController::class, 'fetch'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/backups/upload',
    [BackupController::class, 'upload'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/backups/restore',
    [BackupController::class, 'restoreForm'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

post(
    'admin/backups/restore',
    [BackupController::class, 'restore'],
    [
        'authMiddleware',
        function () {
            roleMiddleware('Admin');
        }
    ]
);

get(
    'admin/file-manager',
    [FileManagerController::class, 'index'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

get(
    'admin/file-manager/edit',
    [FileManagerController::class, 'view'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

post(
    'admin/file-manager/edit',
    [FileManagerController::class, 'save'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

get(
    'admin/file-manager/download',
    [FileManagerController::class, 'download'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

get(
    'admin/file-manager/folder-size',
    [FileManagerController::class, 'folderSize'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

post(
    'admin/file-manager/delete',
    [FileManagerController::class, 'delete'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

post(
    'admin/file-manager/rename',
    [FileManagerController::class, 'rename'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

post(
    'admin/file-manager/empty-trash',
    [FileManagerController::class, 'emptyTrash'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

post(
    'admin/file-manager/bulk-delete',
    [FileManagerController::class, 'bulkDelete'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

post(
    'admin/file-manager/bulk-zip',
    [FileManagerController::class, 'bulkZip'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

post(
    'admin/file-manager/bulk-move',
    [FileManagerController::class, 'bulkMove'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

post(
    'admin/file-manager/bulk-copy',
    [FileManagerController::class, 'bulkCopy'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

post(
    'admin/file-manager/unzip',
    [FileManagerController::class, 'unzip'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

post(
    'admin/file-manager/upload',
    [FileManagerController::class, 'upload'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

post(
    'admin/file-manager/create',
    [FileManagerController::class, 'create'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);

post(
    'admin/file-manager/check-conflicts',
    [FileManagerController::class, 'checkConflicts'],
    [
        'authMiddleware',
        'adminFileToolsMiddleware',
    ]
);
// Typing the password again before the File Manager or SQLite Explorer
get('admin/confirm-password', [AdminController::class, 'confirmPassword'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/confirm-password', [AdminController::class, 'confirmPassword'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);

// SQLite Explorer (admin-only) — browse/edit any .sqlite under the project root.
get('admin/sqlite-explorer', [SqliteController::class, 'index'], ['authMiddleware', 'adminFileToolsMiddleware']);
get('admin/sqlite-explorer/tables', [SqliteController::class, 'tables'], ['authMiddleware', 'adminFileToolsMiddleware']);
get('admin/sqlite-explorer/rows', [SqliteController::class, 'rows'], ['authMiddleware', 'adminFileToolsMiddleware']);
get('admin/sqlite-explorer/count', [SqliteController::class, 'count'], ['authMiddleware', 'adminFileToolsMiddleware']);
post('admin/sqlite-explorer/row', [SqliteController::class, 'row'], ['authMiddleware', 'adminFileToolsMiddleware']);
post('admin/sqlite-explorer/exec', [SqliteController::class, 'exec'], ['authMiddleware', 'adminFileToolsMiddleware']);

get('admin/errors', [AdminController::class, 'errors'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/errors/clear', [AdminController::class, 'clearErrors'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/errors/toggle-debug', [AdminController::class, 'toggleDebugMode'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('admin/cron-logs', [AdminController::class, 'cronLogs'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/cron-logs/clear', [AdminController::class, 'clearCronLogs'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);

// Email Templates
get('admin/emails', [EmailTemplateController::class, 'index'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('admin/emails/edit/{id}', [EmailTemplateController::class, 'edit'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/emails/update/{id}', [EmailTemplateController::class, 'update'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/emails/test/{id}', [EmailTemplateController::class, 'test'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('manifest.json', [HomeController::class, 'manifest']);

get('service-worker.js', [HomeController::class, 'serviceWorker']);

post('fcm/save-token', [UserController::class, 'saveFcmToken'], ['authMiddleware']);
post('fcm/delete-token', [UserController::class, 'deleteFcmToken'], ['authMiddleware']);

// Admin > Broadcast (services/Broadcasts.php)
get('admin/notifications', [BroadcastController::class, 'index'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/notifications/send', [BroadcastController::class, 'send'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/notifications/reach', [BroadcastController::class, 'reach'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/notifications/test', [BroadcastController::class, 'test'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/notifications/progress', [BroadcastController::class, 'progress'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/notifications/settings', [BroadcastController::class, 'settings'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/notifications/delete-all', [BroadcastController::class, 'deleteAll'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/notifications/delete/{id}', [BroadcastController::class, 'delete'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
// The unsubscribe link in every broadcast email (no sign-in: the token is the key), and the
// member's own switch on their profile
get('unsubscribe/{token}', [BroadcastController::class, 'unsubscribe']);
post('unsubscribe/{token}', [BroadcastController::class, 'unsubscribe']);
get('admin/activity', [AdminController::class, 'activity'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('admin/coupons', [CouponController::class, 'index'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('admin/coupons/new', [CouponController::class, 'create'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/coupons/new', [CouponController::class, 'create'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('admin/coupons/{id}', [CouponController::class, 'edit'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/coupons/{id}', [CouponController::class, 'edit'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/coupons/{id}/delete', [CouponController::class, 'delete'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);

// Plan limits (Admin > Plans > Limits), each member's Usage page, and an admin's reset of a count
get('admin/limits', [LimitController::class, 'index'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/limits', [LimitController::class, 'save'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/limits/new', [LimitController::class, 'create'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/limits/{id}/delete', [LimitController::class, 'delete'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/users/{id}/usage/reset', [LimitController::class, 'resetUsage'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('usage', [LimitController::class, 'usage'], ['authMiddleware']);

// Invoices (Admin > Invoices), each invoice's own page and PDF, and members' billing details
get('admin/invoices', [InvoiceController::class, 'index'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('admin/invoices/export', [InvoiceController::class, 'export'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('admin/invoices/settings', [InvoiceController::class, 'settings'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/invoices/settings', [InvoiceController::class, 'settings'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('admin/invoices/{id}', [InvoiceController::class, 'edit'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/invoices/{id}', [InvoiceController::class, 'edit'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('invoice/{token}', [InvoiceController::class, 'show']);
get('invoice/{token}/pdf', [InvoiceController::class, 'pdf']);
post('subscription/billing-details', [InvoiceController::class, 'saveBilling'], ['authMiddleware']);
get('admin/activity/export', [AdminController::class, 'exportActivity'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('admin/transactions/export', [AdminController::class, 'exportPayments'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
get('admin/payouts/export', [AdminController::class, 'exportPayouts'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);
post('admin/activity/retention', [AdminController::class, 'activityRetention'], ['authMiddleware', function() { roleMiddleware('Admin'); }]);

// ─── Store (admin) ───
$storeAdmin = ['authMiddleware', function () { roleMiddleware('Admin'); }];
// Products are defined inline on each page ("Set items on form") — no separate product CRUD.
get('admin/store/products', [StoreAdminController::class, 'products'], $storeAdmin);
get('admin/store/products/create', [StoreAdminController::class, 'createProduct'], $storeAdmin);
post('admin/store/products/create', [StoreAdminController::class, 'createProduct'], $storeAdmin);
get('admin/store/products/edit/{id}', [StoreAdminController::class, 'editProduct'], $storeAdmin);
post('admin/store/products/edit/{id}', [StoreAdminController::class, 'editProduct'], $storeAdmin);
post('admin/store/products/delete/{id}', [StoreAdminController::class, 'deleteProduct'], $storeAdmin);
get('admin/store/pages', [StoreAdminController::class, 'pages'], $storeAdmin);
get('admin/store/pages/create', [StoreAdminController::class, 'createPage'], $storeAdmin);
post('admin/store/pages/create', [StoreAdminController::class, 'createPage'], $storeAdmin);
get('admin/store/pages/edit/{id}', [StoreAdminController::class, 'editPage'], $storeAdmin);
post('admin/store/pages/edit/{id}', [StoreAdminController::class, 'editPage'], $storeAdmin);
post('admin/store/pages/delete/{id}', [StoreAdminController::class, 'deletePage'], $storeAdmin);
post('admin/store/pages/preview', [StoreAdminController::class, 'previewPage'], $storeAdmin);
get('admin/store/orders', [StoreAdminController::class, 'orders'], $storeAdmin);
get('admin/store/orders/export', [StoreAdminController::class, 'exportOrders'], $storeAdmin);
get('admin/store/orders/{id}', [StoreAdminController::class, 'orderView'], $storeAdmin);
get('admin/store/settings', [StoreAdminController::class, 'settings'], $storeAdmin);
post('admin/store/settings', [StoreAdminController::class, 'settings'], $storeAdmin);

// ─── Store (public, guest) ─── specific routes before store/{slug}
get('store', [StoreController::class, 'catalog']);
post('store/set-currency', [StoreController::class, 'setCurrency']);
post('store/checkout', [StoreController::class, 'checkout']);
post('store/coupon', [StoreController::class, 'couponPreview']);
post('store/quote', [StoreController::class, 'quote']);
get('store/return', [StoreController::class, 'stripeReturn']);
get('store/callback', [StoreController::class, 'bayarcashReturn']);
post('store/callback', [StoreController::class, 'bayarcashReturn']);
post('store/webhook', [StoreController::class, 'bayarcashWebhook']);
get('store/thank-you', [StoreController::class, 'thankYou']);
get('store/{slug}', [StoreController::class, 'product']);

// ─── Custom CMS pages — MUST be registered LAST (prefix is admin-configurable) ───
$pagePrefix = trim((string) setting('store_page_prefix', 'p'), '/');
if ($pagePrefix !== '') {
    get($pagePrefix . '/{slug}', [StoreController::class, 'page']);
} else {
    get('{slug}', [StoreController::class, 'page']);
}
