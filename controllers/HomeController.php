<?php

class HomeController
{
    public function index()
    {
        if (setting('home_enabled', '1') !== '1') {
            redirect(url('login'));
        }

        $db = db();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        $path = '/home/index';

        // Detect Bots
        $isBot = preg_match('/bot|crawl|slurp|spider|facebookexternalhit|facebookcatalog/i', $ua);

        // Log the visit for the Traffic dashboard, with the visitor's country (see visitor_country()).
        try {
            $language = trim(explode(',', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''))[0]);
            $language = $language === '' ? 'Unknown' : substr($language, 0, 35);
            $country = $isBot ? 'Bot' : visitor_country($ip);
            $stmt = $db->prepare("INSERT INTO traffic_logs (path, ip, user_agent, referrer, country, language) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$path, $ip, $ua, $ref, $country, $language]);
        } catch (Throwable $e) {
            error_log("Traffic Logging Error: " . $e->getMessage());
        }

        // The prices on the page are the real ones: the plans (Admin > Plans), or the daily price
        $plans = [];
        if (setting('billing_enabled', '1') === '1' && setting('pricing_model', 'flexible') === 'fixed') {
            try {
                $plans = $db->query("SELECT * FROM subscription_plans WHERE is_active = 1 ORDER BY amount ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                $plans = [];
            }
        }

        view('home/index', ['plans' => $plans]);
    }
    // The visitor's answer to "may we use ads and analytics cookies?" (the banner, the footer's Cookie
    // settings, the profile page): yes, no, or ask = forget it and ask again. Back to the page it came from.
    public function consent()
    {
        $answer = (string) ($_POST['answer'] ?? '');
        $keep = $answer === 'yes' ? 'yes' : ($answer === 'no' ? 'no' : null);
        consent_remember($keep);
        if ($user = auth()) {
            db()->prepare("UPDATE users SET tracking_ok = ? WHERE id = ?")->execute([$keep === 'yes' ? 1 : 0, $user['id']]);
        }
        $back = (string) ($_POST['back'] ?? '');
        // Only a page of this site: a path, not //other.example or a backslash trick
        if (!preg_match('#^/(?![/\\\\])[^\s\\\\]*$#', $back)) {
            $back = url('');
        }
        redirect($back);
    }

    public function privacy()
    {
        view('home/privacy');
    }

    public function terms()
    {
        view('home/terms');
    }

    public function docs()
    {
        // Hidden via Admin > Settings. Admins can still view it to preview/read the docs.
        if (setting('docs_enabled', '1') !== '1' && !hasRole('Admin')) {
            redirect(url('/'));
        }
        require ROOT_PATH . '/docs.php';
    }

    public function runCron()
    {
        // With CRON_SECRET set in config.php, only a caller that knows it runs the jobs
        $secret = defined('CRON_SECRET') ? (string) CRON_SECRET : '';
        if ($secret !== '' && !hash_equals($secret, (string) ($_GET['key'] ?? ''))) {
            http_response_code(404);
            header('Content-Type: application/json');
            echo json_encode(['status' => 'failed', 'message' => 'Not found']);
            exit;
        }
        ob_start();
        $start_time = microtime(true);
        
        try {
            // 1. Trigger payouts logic
            checkAndGeneratePayouts('/run-cron');
            // 2. Trigger auto-backup logic
            BackupController::triggerIfDue('/run-cron');
            // 3. Trigger subscription expiration checks
            SubscriptionController::checkExpirations();
            // 4. Send again webhooks that failed and are due
            Webhooks::retryDue();
            // 5. Forget activity log entries older than the admin chose to keep
            admin_log_prune();
            // 6. Forget monthly usage counts older than 13 months
            Limits::prune();
            // 7. Broadcast emails still waiting: start the background sender, or send for 40
            //    seconds here where the host can't start one
            if (Broadcasts::queued() > 0 && !Broadcasts::kick()) {
                Broadcasts::work(40);
            }
            
            $status = 'success';
            $message = 'Cron tasks triggered successfully';
        } catch (Throwable $e) {
            $status = 'failed';
            $message = $e->getMessage();
        }

        $execution_time = round(microtime(true) - $start_time, 4);
        $output = ob_get_clean();
        
        $response = [
            'status' => $status,
            'message' => $message,
            'timestamp' => date('Y-m-d H:i:s'),
            'execution_time' => $execution_time . 's'
        ];

        // The jobs themselves now log individually if they run.
        // We also log the overall endpoint hit for history.
        logCronActivity($status, $response, $execution_time, '/run-cron', 'All Jobs');

        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }
    public function manifest()
    {
        http_response_code(200);
        header('Content-Type: application/manifest+json');
        
        $icon192 = setting('pwa_icon_192', 'assets/icon_192.png');
        $icon512 = setting('pwa_icon_512', 'assets/icon_512.png');

        $manifest = [
            'id' => '/dashboard',
            'name' => setting('pwa_name', 'LaunchX'),
            'short_name' => setting('pwa_short_name', 'LaunchX'),
            'description' => setting('pwa_description', 'App description here'),
            'start_url' => './dashboard',
            'scope' => './',
            'display' => 'standalone',
            'background_color' => setting('pwa_bg_color', '#ffffff'),
            'theme_color' => setting('pwa_theme_color', '#2563eb'),
            'icons' => [
                [
                    'src' => url($icon192),
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any'
                ],
                [
                    'src' => url($icon512),
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any'
                ]
            ],
            'screenshots' => [
                [
                    'src' => url(setting('pwa_screenshot_desktop', 'assets/ss_desktop.webp')),
                    'sizes' => '1280x720',
                    'type' => 'image/webp',
                    'form_factor' => 'wide'
                ],
                [
                    'src' => url(setting('pwa_screenshot_mobile', 'assets/ss_mobile.webp')),
                    'sizes' => '720x1280',
                    'type' => 'image/webp'
                ]
            ]
        ];

        echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }

    public function serviceWorker()
    {
        http_response_code(200);
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: no-cache');

        $appName = (string) setting('pwa_name', setting('app_name', 'LaunchX'));
        $icon = url(setting('pwa_icon_192', 'assets/icon_192.png'));
        $name = htmlspecialchars($appName, ENT_QUOTES);
        $offline = '<!doctype html><html lang="' . htmlspecialchars(current_locale(), ENT_QUOTES) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . th('Offline · {name}', ['name' => $name]) . '</title><style>:root{color-scheme:light dark}body{margin:0;min-height:100vh;display:grid;place-items:center;'
            . 'padding:24px;box-sizing:border-box;text-align:center;font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:Canvas;color:CanvasText}'
            . 'h1{font-size:22px;margin:0 0 8px}p{margin:0 0 20px}button{font:inherit;font-weight:600;min-height:44px;padding:10px 20px;border-radius:10px;'
            . 'border:1px solid currentColor;background:transparent;color:inherit;cursor:pointer}</style></head><body><main><h1>' . te("You're offline") . '</h1>'
            . '<p>' . th('{name} needs the internet. Check your connection, then try again.', ['name' => $name]) . '</p>'
            . '<button type="button" onclick="location.reload()">' . te('Try again') . '</button></main></body></html>';
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

        echo strtr(<<<'JS'
// Service worker: push notifications, and a short page when there's no internet.
// Pages are never stored here: they can hold private details (a profile, an admin page) that
// whoever uses the browser next must not see. Only the icons and the manifest are kept. Forms
// (POST) and everything else that isn't a page or one of those files go straight to the network.
const CACHE = __CACHE__;
const FILES = __FILES__;
const OFFLINE = __OFFLINE__;

self.addEventListener('install', event => {
  self.skipWaiting();
  event.waitUntil(caches.open(CACHE).then(cache => Promise.allSettled(FILES.map(f => cache.add(f)))));
});

self.addEventListener('activate', event => {
  // Older versions of this worker stored whole pages: those copies are deleted here
  event.waitUntil(caches.keys()
    .then(names => Promise.all(names.filter(n => n !== CACHE).map(n => caches.delete(n))))
    .then(() => self.clients.claim()));
});

self.addEventListener('fetch', event => {
  const req = event.request;
  if (req.method !== 'GET' || !req.url.startsWith(self.location.origin)) return;
  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(() => new Response(OFFLINE, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } })));
    return;
  }
  if (FILES.includes(req.url)) {
    event.respondWith(caches.match(req).then(hit => hit || fetch(req)));
  }
});

self.addEventListener('push', event => {
  if (!(self.Notification && self.Notification.permission === 'granted')) return;
  const data = { title: __NEW_TITLE__, body: __NEW_BODY__, url: __INBOX__ };
  try {
    if (event.data) {
      const payload = event.data.json();
      if (payload.notification) {
        data.title = payload.notification.title || data.title;
        data.body = payload.notification.body || data.body;
      }
      // FCM v1 puts the link in "data"
      if (payload.data) {
        data.url = payload.data.link || payload.data.url || data.url;
      }
    }
  } catch (e) {
    console.error('Push data parse error:', e);
  }
  event.waitUntil(self.registration.showNotification(data.title, {
    body: data.body,
    icon: __ICON__,
    badge: __ICON__,
    data: { url: data.url },
    vibrate: [100, 50, 100],
  }));
});

self.addEventListener('notificationclick', event => {
  event.notification.close();
  const target = (event.notification.data && event.notification.data.url) || __INBOX__;
  event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then(open => {
    for (const c of open) {
      if (c.url === target && 'focus' in c) return c.focus();
    }
    if (clients.openWindow) return clients.openWindow(target);
  }));
});
JS, [
            '__CACHE__' => json_encode('lx-v2-' . trim(strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $appName)), '-')),
            '__FILES__' => json_encode([url('manifest.json'), $icon, str_replace('icon_192', 'icon_512', $icon)], $flags),
            '__OFFLINE__' => json_encode($offline, $flags),
            '__ICON__' => json_encode($icon, $flags),
            '__INBOX__' => json_encode(url('notifications'), $flags),
            '__NEW_TITLE__' => json_encode(t('New notification'), $flags),
            '__NEW_BODY__' => json_encode(t('You have a new update.'), $flags),
        ]);
        exit;
    }

    public function notifications()
    {
        $db = db();
        $user = auth();
        
        // The notifications for this user since they joined, newest first, 30 a page, with whether each was read
        [$where, $params] = notifications_visible_to($user);
        $perPage = 30;
        $count = $db->prepare("SELECT COUNT(*) FROM notifications n WHERE $where");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($totalPages, max(1, (int) ($_GET['page'] ?? 1)));
        $stmt = $db->prepare("
            SELECT n.*, nr.read_at as is_read
            FROM notifications n
            LEFT JOIN notification_reads nr ON n.id = nr.notification_id AND nr.user_id = ?
            WHERE $where
            ORDER BY n.created_at DESC, n.id DESC
            LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
        $stmt->execute(array_merge([$user['id']], $params));
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Mark all as read now that they are viewing the page
        if (!empty($notifications)) {
            $insertStmt = $db->prepare("INSERT IGNORE INTO notification_reads (user_id, notification_id) VALUES (?, ?)");
            foreach ($notifications as $n) {
                if (!$n['is_read']) {
                    $insertStmt->execute([$user['id'], $n['id']]);
                }
            }
        }

        view('dashboard/notifications', [
            'notifications' => $notifications,
            'page' => $page,
            'totalPages' => $totalPages,
            'title' => 'Notifications'
        ]);
    }
}
