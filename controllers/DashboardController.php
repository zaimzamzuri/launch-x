<?php

class DashboardController
{
    public function index()
    {
        checkAndGeneratePayouts('/dashboard');
        BackupController::triggerIfDue('/dashboard');
        $me = User::find(auth()['id']);
        $planName = null;
        if (!empty($me['plan_id'])) {
            $p = db()->prepare("SELECT name FROM subscription_plans WHERE id = ?");
            $p->execute([$me['plan_id']]);
            $planName = $p->fetchColumn() ?: null;
        }
        $t = db()->prepare("SELECT COUNT(*) FROM support_tickets WHERE user_id = ? AND status <> 'closed'");
        $t->execute([$me['id']]);

        // The last few payments, and the latest notices (the inbox is part of the notifications module)
        $payments = [];
        if (setting('billing_enabled', '1') === '1') {
            $p = db()->prepare("SELECT plan_name, amount, currency_code, status, created_at FROM subscriptions WHERE user_id = ? ORDER BY id DESC LIMIT 3");
            $p->execute([$me['id']]);
            $payments = $p->fetchAll(PDO::FETCH_ASSOC);
        }
        $notices = [];
        $inbox = setting('fcm_enabled', '0') === '1';
        if ($inbox) {
            [$where, $params] = notifications_visible_to($me);
            $n = db()->prepare("SELECT n.title, n.body, n.created_at, nr.read_at FROM notifications n
                LEFT JOIN notification_reads nr ON n.id = nr.notification_id AND nr.user_id = ?
                WHERE $where ORDER BY n.created_at DESC, n.id DESC LIMIT 3");
            $n->execute(array_merge([$me['id']], $params));
            $notices = $n->fetchAll(PDO::FETCH_ASSOC);
        }
        view('dashboard/index', [
            'active' => user_has_active_access($me),
            'expires' => $me['expires_at'] ?? null,
            'planName' => $planName,
            'unread' => $inbox ? unread_notifications_count() : 0,
            'inbox' => $inbox,
            'payments' => $payments,
            'notices' => $notices,
            'openTickets' => (int) $t->fetchColumn(),
            'twofa' => twofa_enabled($me),
        ]);
    }
}
