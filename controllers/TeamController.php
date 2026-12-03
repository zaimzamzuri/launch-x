<?php

// The Team page: an owner (a plan with more than one seat) invites people by email and manages them;
// a member sees whose plan they're on and can leave. Invite links open team/join/{token}. See Teams.
class TeamController
{
    private function guard(): void
    {
        if (!Teams::enabled()) {
            abort(404);
        }
    }

    private function me(): array
    {
        $me = User::find(auth()['id']);
        if (!$me) {
            redirect(url('login'));
        }
        return $me;
    }

    public function index()
    {
        $this->guard();
        $me = $this->me();
        $access = Teams::access((int) $me['id']);
        $team = Teams::ofOwner((int) $me['id']);
        $canOwn = Teams::canOwn($me);
        if (!$team && $canOwn) {
            $team = Teams::ensureFor($me);
        }
        $seats = Teams::seatsOf($me);
        $members = $team ? Teams::members($team, $canOwn ? $seats : 1) : [];
        $link = $_SESSION['team_link'] ?? null;
        unset($_SESSION['team_link']);
        $plans = db()->query("SELECT name, seats FROM subscription_plans WHERE is_active = 1 AND seats > 1 ORDER BY seats ASC, amount ASC")->fetchAll(PDO::FETCH_ASSOC);

        view('team/index', [
            'me' => $me,
            'access' => $access,
            'team' => $team,
            'canOwn' => $canOwn,
            'seats' => $seats,
            'members' => $members,
            'taken' => $team ? Teams::taken((int) $team['id']) : 0,
            'link' => $link,
            'teamPlans' => $plans,
        ]);
    }

    public function invite()
    {
        $this->guard();
        $me = $this->me();
        [$ok, $result] = Teams::invite($me, (string) ($_POST['email'] ?? ''));
        if (!$ok) {
            redirect_with(url('team'), 'error', $result);
        }
        $_SESSION['team_link'] = ['email' => strtolower(trim((string) $_POST['email'])), 'url' => Teams::joinUrl($result)];
        redirect_with(url('team'), 'success', t('Invite sent to {email}.', ['email' => strtolower(trim((string) $_POST['email']))]));
    }

    public function resend()
    {
        $this->guard();
        $me = $this->me();
        [$ok, $result] = Teams::resend($me, (int) ($_POST['member'] ?? 0));
        if (!$ok) {
            redirect_with(url('team'), 'error', $result);
        }
        $s = db()->prepare("SELECT email FROM team_members WHERE id = ?");
        $s->execute([(int) $_POST['member']]);
        $email = (string) $s->fetchColumn();
        $_SESSION['team_link'] = ['email' => $email, 'url' => Teams::joinUrl($result)];
        redirect_with(url('team'), 'success', t('A new invite is on its way to {email}. The old link no longer works.', ['email' => $email]));
    }

    public function remove()
    {
        $this->guard();
        $me = $this->me();
        $team = Teams::ofOwner((int) $me['id']);
        $row = $team ? Teams::remove((int) $team['id'], (int) ($_POST['member'] ?? 0), 'owner') : null;
        if (!$row) {
            redirect_with(url('team'), 'error', t('That person is not on your team.'));
        }
        $who = $row['email'];
        redirect_with(url('team'), 'success', $row['joined_at'] ? t('{email} is no longer on your team.', ['email' => $who]) : t('The invite to {email} is cancelled.', ['email' => $who]));
    }

    public function rename()
    {
        $this->guard();
        $me = $this->me();
        if (!Teams::ofOwner((int) $me['id']) && !Teams::canOwn($me)) {
            redirect_with(url('team'), 'error', t("Your plan doesn't include a team."));
        }
        [$ok, $result] = Teams::rename($me, (string) ($_POST['name'] ?? ''));
        redirect_with(url('team'), $ok ? 'success' : 'error', $ok ? t('Team name saved.') : $result);
    }

    public function leave()
    {
        $this->guard();
        $me = $this->me();
        $m = Teams::membership((int) $me['id']);
        if (!$m) {
            redirect_with(url('team'), 'error', t("You're not on a team."));
        }
        Teams::remove((int) $m['team_id'], (int) $m['member_id'], 'member');
        redirect_with(url('team'), 'success', t('You left {team}.', ['team' => $m['team_name']]));
    }

    // The page an invite link opens. Guests are asked to sign in or create an account first; the
    // invite is kept in their session and the dashboard brings them back here once they're in.
    public function join($token)
    {
        $this->guard();
        $token = (string) $token;
        $invite = Teams::findInvite($token);
        $user = auth() ? User::find(auth()['id']) : null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$user) {
                redirect(url('login'));
            }
            [$ok, $result] = Teams::join($user, $token);
            if (!$ok) {
                redirect_with(url('team/join/' . $token), 'error', $result);
            }
            unset($_SESSION['team_invite']);
            redirect_with(url('team'), 'success', t('Welcome to {team}. You now have access through the team.', ['team' => $result]));
        }

        if ($invite && !$user && !$invite['expired']) {
            $_SESSION['team_invite'] = $token;
        }
        if ($user) {
            unset($_SESSION['team_invite']);
        }
        header('Referrer-Policy: no-referrer');
        view('team/join', [
            'invite' => $invite,
            'user' => $user,
            'token' => $token,
            'problem' => ($invite && $user) ? Teams::joinProblem($invite, $user) : null,
        ]);
    }
}
