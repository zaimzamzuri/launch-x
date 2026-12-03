<?php

class DashboardController
{
    public function index()
    {
        // Back to a team invite the member opened before signing in (TeamController::join)
        if (!empty($_SESSION['team_invite'])) {
            $token = (string) $_SESSION['team_invite'];
            unset($_SESSION['team_invite']);
            if (preg_match('/^[a-f0-9]{48}$/', $token)) {
                redirect(url('team/join/' . $token));
            }
        }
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
        $inbox = true; // the inbox works with or without push
        if ($inbox) {
            [$where, $params] = notifications_visible_to($me);
            $n = db()->prepare("SELECT n.title, n.body, n.created_at, nr.read_at FROM notifications n
                LEFT JOIN notification_reads nr ON n.id = nr.notification_id AND nr.user_id = ?
                WHERE $where ORDER BY n.created_at DESC, n.id DESC LIMIT 3");
            $n->execute(array_merge([$me['id']], $params));
            $notices = $n->fetchAll(PDO::FETCH_ASSOC);
        }
        // On a team, with no plan of their own running: the team stands for the plan
        $team = team_access_for($me);
        $ownOn = (int) ($me['extension'] ?? 0) === 1 || (!empty($me['expires_at']) && strtotime($me['expires_at']) > time());
        $lifetime = (int) ($me['extension'] ?? 0) === 1;
        if ($team && $team['active'] && (!$ownOn || (!$lifetime && ($team['until'] === null || strtotime($team['until']) > strtotime((string) $me['expires_at']))))) {
            $planName = $team['team'];
        }
        // The limit closest to full, for the Usage tile (Admin > Plans > Limits)
        $usageTop = null;
        if (Limits::any()) {
            $usageTop = ['percent' => null];
            foreach (Limits::overview($me) as $it) {
                if ($it['percent'] !== null && $it['percent'] > ($usageTop['percent'] ?? -1)) {
                    $usageTop = $it;
                }
            }
        }
        view('dashboard/index', [
            'usageTop' => $usageTop,
            'active' => user_has_active_access($me),
            'expires' => access_until($me),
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
