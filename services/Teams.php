<?php

// Teams: several people on one subscription. A plan's seats (Admin > Plans) count the buyer, so a
// 5-seat plan lets its buyer, the owner, invite 4 people by email. Each one joins with an account
// under the email the invite went to, and while they hold a seat they have the owner's access: the
// same end date, worked out from the owner's account each time it's asked (never copied), so a
// renewal, a refund or a plan change reaches everyone at once.
//
// Seats go to the members who joined first. Pending invites hold a seat until they're used, cancelled
// or run out (INVITE_DAYS). If the owner moves to a plan with fewer seats, the members who joined last
// lose access until a seat frees up; nobody is removed. One team per person.
final class Teams
{
    public const INVITE_DAYS = 14;
    public const INVITES_PER_HOUR = 20;
    public const MAX_SEATS = 1000;

    private static array $access = [];

    public static function enabled(): bool
    {
        return setting('billing_enabled', '1') === '1';
    }

    // The seats on a user's current plan, 1 when they have none. Only counts while their access lasts.
    public static function seatsOf(array $user): int
    {
        if (empty($user['plan_id'])) {
            return 1;
        }
        $s = db()->prepare("SELECT seats FROM subscription_plans WHERE id = ?");
        $s->execute([(int) $user['plan_id']]);
        return max(1, min(self::MAX_SEATS, (int) ($s->fetchColumn() ?: 1)));
    }

    // Whether a user's own access (not a team's) is on.
    public static function ownAccess(array $user): bool
    {
        if ((int) ($user['extension'] ?? 0) === 1) {
            return true;
        }
        return !empty($user['expires_at']) && strtotime((string) $user['expires_at']) > time();
    }

    // Whether this user may run a team now: a plan with more than one seat, and access that's on.
    public static function canOwn(array $user): bool
    {
        return self::enabled() && self::ownAccess($user) && self::seatsOf($user) > 1;
    }

    public static function ofOwner(int $ownerId): ?array
    {
        $s = db()->prepare("SELECT * FROM teams WHERE owner_id = ?");
        $s->execute([$ownerId]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // The owner's team, made the first time it's needed ("Sam's team").
    public static function ensureFor(array $owner): array
    {
        $team = self::ofOwner((int) $owner['id']);
        if ($team) {
            return $team;
        }
        $first = trim((string) strtok(trim((string) ($owner['name'] ?? '')), ' ')) ?: 'My';
        $name = mb_substr($first . "'s team", 0, 100);
        db()->prepare("INSERT IGNORE INTO teams (owner_id, name) VALUES (?, ?)")->execute([(int) $owner['id'], $name]);
        return self::ofOwner((int) $owner['id']);
    }

    // The team a user joined, with its owner, or null.
    public static function membership(int $userId): ?array
    {
        $s = db()->prepare("SELECT m.id AS member_id, m.team_id, m.joined_at, t.name AS team_name, t.owner_id,
                o.name AS owner_name, o.email AS owner_email, o.expires_at AS owner_expires_at, o.extension AS owner_extension, o.plan_id AS owner_plan_id
            FROM team_members m JOIN teams t ON t.id = m.team_id JOIN users o ON o.id = t.owner_id
            WHERE m.user_id = ? AND m.joined_at IS NOT NULL");
        $s->execute([$userId]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // What a team gives this user: null when they're on no team, otherwise
    // ['active' => bool, 'until' => ?string (the owner's end date; null with lifetime access),
    //  'seat' => bool, 'team_id', 'team' => name, 'owner_id', 'owner' => name].
    public static function access(int $userId): ?array
    {
        if ($userId <= 0 || !self::enabled()) {
            return null;
        }
        if (array_key_exists($userId, self::$access)) {
            return self::$access[$userId];
        }
        $m = self::membership($userId);
        if (!$m) {
            return self::$access[$userId] = null;
        }
        $owner = ['plan_id' => $m['owner_plan_id'], 'expires_at' => $m['owner_expires_at'], 'extension' => $m['owner_extension']];
        $seats = self::seatsOf($owner);
        $ahead = db()->prepare("SELECT COUNT(*) FROM team_members WHERE team_id = ? AND joined_at IS NOT NULL
            AND (joined_at < ? OR (joined_at = ? AND id < ?))");
        $ahead->execute([$m['team_id'], $m['joined_at'], $m['joined_at'], $m['member_id']]);
        $seat = (int) $ahead->fetchColumn() < $seats - 1;
        $ownerOn = self::ownAccess($owner);
        return self::$access[$userId] = [
            'active' => $seat && $ownerOn,
            'until' => (int) $m['owner_extension'] === 1 ? null : $m['owner_expires_at'],
            'seat' => $seat,
            'owner_active' => $ownerOn,
            'team_id' => (int) $m['team_id'],
            'team' => $m['team_name'],
            'owner_id' => (int) $m['owner_id'],
            'owner' => $m['owner_name'],
            'joined_at' => $m['joined_at'],
        ];
    }

    public static function forget(?int $userId = null): void
    {
        if ($userId === null) {
            self::$access = [];
        } else {
            unset(self::$access[$userId]);
        }
    }

    // Everyone on a team, joined members first (in seat order), then pending invites. Joined rows get
    // 'seat' => bool; pending ones 'expired' => bool.
    public static function members(array $team, int $seats): array
    {
        $s = db()->prepare("SELECT m.*, u.name AS user_name, u.email AS user_email FROM team_members m
            LEFT JOIN users u ON u.id = m.user_id
            WHERE m.team_id = ? ORDER BY m.joined_at IS NULL, m.joined_at, m.id");
        $s->execute([(int) $team['id']]);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        $n = 0;
        foreach ($rows as &$r) {
            if ($r['joined_at'] !== null) {
                $r['seat'] = $n++ < $seats - 1;
            } else {
                $r['expired'] = empty($r['invite_expires_at']) || strtotime($r['invite_expires_at']) <= time();
            }
        }
        unset($r);
        return $rows;
    }

    // Seats in use, the owner's not counted: joined members and invites still open.
    public static function taken(int $teamId): int
    {
        $s = db()->prepare("SELECT COUNT(*) FROM team_members WHERE team_id = ? AND (joined_at IS NOT NULL OR invite_expires_at > NOW())");
        $s->execute([$teamId]);
        return (int) $s->fetchColumn();
    }

    private static function newToken(): array
    {
        $token = bin2hex(random_bytes(24));
        return [$token, hash('sha256', $token)];
    }

    public static function joinUrl(string $token): string
    {
        return url('team/join/' . $token);
    }

    // Invite $email to the owner's team. Returns [true, token] or [false, message].
    public static function invite(array $owner, string $email): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            return [false, t('Enter a valid email address.')];
        }
        if (!self::canOwn($owner)) {
            return [false, t("Your plan doesn't include a team.")];
        }
        if ($email === strtolower((string) $owner['email'])) {
            return [false, t("That's your own email. You already have access.")];
        }
        $team = self::ensureFor($owner);
        $seats = self::seatsOf($owner);
        $db = db();
        $have = $db->prepare("SELECT * FROM team_members WHERE team_id = ? AND email = ?");
        $have->execute([$team['id'], $email]);
        $row = $have->fetch(PDO::FETCH_ASSOC);
        if ($row && $row['joined_at'] !== null) {
            return [false, t('That person is already on your team.')];
        }
        $open = $row && !empty($row['invite_expires_at']) && strtotime($row['invite_expires_at']) > time();
        if (!$open && self::taken((int) $team['id']) >= $seats - 1) {
            return [false, t('Every seat is taken. Remove someone or cancel an invite first, or move to a plan with more seats.')];
        }
        if (!rate_limit_hit('team-invite:' . $team['id'], self::INVITES_PER_HOUR, 3600)) {
            return [false, t('Too many invites in the last hour. Please try again later.')];
        }
        [$token, $hash] = self::newToken();
        $until = date('Y-m-d H:i:s', time() + self::INVITE_DAYS * 86400);
        if ($row) {
            $db->prepare("UPDATE team_members SET token_hash = ?, invited_at = NOW(), invite_expires_at = ? WHERE id = ?")
                ->execute([$hash, $until, $row['id']]);
        } else {
            $db->prepare("INSERT INTO team_members (team_id, email, token_hash, invited_at, invite_expires_at) VALUES (?, ?, ?, NOW(), ?)")
                ->execute([$team['id'], $email, $hash, $until]);
        }
        $esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        send_template_mail_bg($email, 'team_invite', [
            'owner_name' => $esc($owner['name'] ?: $owner['email']),
            'team_name' => $esc($team['name']),
            'email' => $esc($email),
            'join_url' => $esc(self::joinUrl($token)),
            'days' => (string) self::INVITE_DAYS,
        ]);
        return [true, $token];
    }

    // A new link for an invite still waiting (the old one stops working).
    public static function resend(array $owner, int $memberId): array
    {
        $team = self::ofOwner((int) $owner['id']);
        $s = db()->prepare("SELECT email FROM team_members WHERE id = ? AND team_id = ? AND joined_at IS NULL");
        $s->execute([$memberId, $team['id'] ?? 0]);
        $email = $s->fetchColumn();
        if ($email === false) {
            return [false, t('That invite is gone.')];
        }
        return self::invite($owner, (string) $email);
    }

    // The invite behind a link, with its team and owner, or null when there's none.
    public static function findInvite(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        $s = db()->prepare("SELECT m.*, t.name AS team_name, t.owner_id, o.name AS owner_name, o.email AS owner_email
            FROM team_members m JOIN teams t ON t.id = m.team_id JOIN users o ON o.id = t.owner_id
            WHERE m.token_hash = ? AND m.joined_at IS NULL");
        $s->execute([hash('sha256', $token)]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row['expired'] = empty($row['invite_expires_at']) || strtotime($row['invite_expires_at']) <= time();
        return $row;
    }

    // Why $user can't take this invite, or null when they can.
    public static function joinProblem(array $invite, array $user): ?string
    {
        if ($invite['expired']) {
            return t('This invite has run out. Ask {name} to send a new one.', ['name' => $invite['owner_name'] ?: t('the owner')]);
        }
        if (strtolower((string) $user['email']) !== strtolower((string) $invite['email'])) {
            return t('This invite is for {email}. Sign in with that email address to join.', ['email' => $invite['email']]);
        }
        if ((int) $invite['owner_id'] === (int) $user['id']) {
            return t('This is your own team.');
        }
        if (self::membership((int) $user['id'])) {
            return t("You're already on a team. Leave it first, from the Team page.");
        }
        $own = self::ofOwner((int) $user['id']);
        if ($own && self::taken((int) $own['id']) > 0) {
            return t('You run a team of your own. Remove its members and invites first.');
        }
        return null;
    }

    // Join with the invite behind $token. Returns [true, team name] or [false, message].
    public static function join(array $user, string $token): array
    {
        $invite = self::findInvite($token);
        if (!$invite) {
            return [false, t('This invite link is not valid any more. It may have been used, cancelled or replaced by a newer one.')];
        }
        if ($problem = self::joinProblem($invite, $user)) {
            return [false, $problem];
        }
        $owner = User::find((int) $invite['owner_id']) ?: null;
        if (!$owner || !self::canOwn($owner)) {
            return [false, $invite['owner_name']
                ? t("{name}'s plan doesn't include a team right now.", ['name' => $invite['owner_name']])
                : t("The owner's plan doesn't include a team right now.")];
        }
        $db = db();
        $db->beginTransaction();
        try {
            // Re-count with the team locked, so two people can't take the last seat at once
            $db->prepare("SELECT id FROM teams WHERE id = ? FOR UPDATE")->execute([$invite['team_id']]);
            $joined = $db->prepare("SELECT COUNT(*) FROM team_members WHERE team_id = ? AND joined_at IS NOT NULL");
            $joined->execute([$invite['team_id']]);
            if ((int) $joined->fetchColumn() >= self::seatsOf($owner) - 1) {
                $db->rollBack();
                return [false, t('Every seat on this team is taken. Ask {name} to free one up.', ['name' => $invite['owner_name'] ?: t('the owner')])];
            }
            $up = $db->prepare("UPDATE team_members SET user_id = ?, joined_at = NOW(), token_hash = NULL, invite_expires_at = NULL
                WHERE id = ? AND joined_at IS NULL AND token_hash = ?");
            $up->execute([(int) $user['id'], $invite['id'], hash('sha256', $token)]);
            if ($up->rowCount() !== 1) {
                $db->rollBack();
                return [false, t('This invite link is not valid any more.')];
            }
            $db->commit();
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return [false, t("You're already on a team. Leave it first, from the Team page.")];
        }
        self::forget((int) $user['id']);
        Webhooks::event('team.member_joined', self::eventData($invite['team_id'], $invite['team_name'], $owner, $user));
        return [true, $invite['team_name']];
    }

    // Take someone off a team (or cancel their invite). $by: 'owner' or 'member' (they left).
    public static function remove(int $teamId, int $memberId, string $by): ?array
    {
        $s = db()->prepare("SELECT m.*, t.name AS team_name, t.owner_id FROM team_members m JOIN teams t ON t.id = m.team_id WHERE m.id = ? AND m.team_id = ?");
        $s->execute([$memberId, $teamId]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        db()->prepare("DELETE FROM team_members WHERE id = ?")->execute([$memberId]);
        if ($row['user_id'] !== null && $row['joined_at'] !== null) {
            self::forget((int) $row['user_id']);
            $owner = User::find((int) $row['owner_id']) ?: null;
            $member = User::find((int) $row['user_id']) ?: null;
            if ($owner && $member) {
                Webhooks::event('team.member_left', self::eventData($teamId, $row['team_name'], $owner, $member) + ['by' => $by]);
            }
        }
        return $row;
    }

    public static function rename(array $owner, string $name): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if ($name === '' || mb_strlen($name) > 100) {
            return [false, t('Give the team a name of up to 100 characters.')];
        }
        $team = self::ensureFor($owner);
        db()->prepare("UPDATE teams SET name = ? WHERE id = ?")->execute([$name, $team['id']]);
        return [true, $name];
    }

    private static function eventData($teamId, $teamName, array $owner, array $member): array
    {
        return [
            'team' => ['id' => (int) $teamId, 'name' => $teamName],
            'owner' => Webhooks::userData($owner),
            'member' => Webhooks::userData($member),
        ];
    }

    // For the data download: the team someone runs or joined.
    public static function export(int $userId): ?array
    {
        $team = self::ofOwner($userId);
        if ($team) {
            $s = db()->prepare("SELECT email, invited_at, joined_at FROM team_members WHERE team_id = ? ORDER BY id");
            $s->execute([$team['id']]);
            return ['role' => 'owner', 'name' => $team['name'], 'created_at' => $team['created_at'],
                'members' => array_map(fn($r) => ['email' => $r['email'], 'status' => $r['joined_at'] ? 'joined' : 'invited',
                    'invited_at' => $r['invited_at'], 'joined_at' => $r['joined_at']], $s->fetchAll(PDO::FETCH_ASSOC))];
        }
        $m = self::membership($userId);
        return $m ? ['role' => 'member', 'name' => $m['team_name'], 'owner' => $m['owner_name'], 'joined_at' => $m['joined_at']] : null;
    }
}
