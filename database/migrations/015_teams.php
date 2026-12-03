<?php
// 1.4.0: teams, several people on one subscription.
// - subscription_plans.seats: how many people a plan covers, the buyer included (1 = just them).
// - teams: one per member whose plan has more than one seat, made the first time they open Team.
// - team_members: the people invited (user_id NULL until they join) and the ones who joined. A member
//   holds a seat while the owner's access lasts; access is worked out from the owner's each time
//   (Teams::access), never copied, so a renewal, a refund or a plan change reaches everyone at once.
//   One team per person (user_id is unique). The invite token is kept only as a SHA-256 hash.
return new class {
    public function up($pdo) {
        $have = $pdo->query("SHOW COLUMNS FROM subscription_plans")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('seats', $have, true)) {
            $pdo->exec("ALTER TABLE subscription_plans ADD COLUMN seats INT NOT NULL DEFAULT 1 AFTER duration_days");
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS teams (
            id INT AUTO_INCREMENT PRIMARY KEY,
            owner_id INT NOT NULL,
            name VARCHAR(100) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY teams_owner (owner_id),
            CONSTRAINT fk_teams_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $pdo->exec("CREATE TABLE IF NOT EXISTS team_members (
            id INT AUTO_INCREMENT PRIMARY KEY,
            team_id INT NOT NULL,
            user_id INT NULL,
            email VARCHAR(190) NOT NULL,
            token_hash CHAR(64) NULL,
            invited_at DATETIME NOT NULL,
            invite_expires_at DATETIME NULL,
            joined_at DATETIME NULL,
            UNIQUE KEY team_members_user (user_id),
            UNIQUE KEY team_members_email (team_id, email),
            UNIQUE KEY team_members_token (token_hash),
            INDEX team_members_seat (team_id, joined_at, id),
            CONSTRAINT fk_team_members_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
            CONSTRAINT fk_team_members_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $start = "<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; line-height: 1.6; color: #374151; margin: 0; padding: 0; }
        .wrapper { background-color: #f3f4f6; padding: 40px 20px; }
        .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); }
        .header { background: #2563eb; padding: 30px; text-align: center; color: #ffffff; }
        .content { padding: 40px; }
        .footer { padding: 20px; text-align: center; color: #6b7280; font-size: 12px; }
        .btn { display: inline-block; padding: 12px 24px; background: #2563eb; color: #ffffff !important; text-decoration: none; border-radius: 6px; font-weight: 700; margin-top: 20px; }
    </style>
</head>
<body>
    <div class='wrapper'>
        <div class='container'>
            <div class='header'>
                <h1 style='margin:0; font-size: 24px; color:#ffffff;'>{{app_name}}</h1>
            </div>
            <div class='content'>";
        $end = "</div>
            <div class='footer'>{{app_name}}</div>
        </div>
    </div>
</body>
</html>";
        $exists = $pdo->prepare("SELECT COUNT(*) FROM email_templates WHERE slug = ?");
        $exists->execute(['team_invite']);
        if ((int) $exists->fetchColumn() === 0) {
            $pdo->prepare("INSERT INTO email_templates (slug, subject, body, description, placeholders) VALUES (?, ?, ?, ?, ?)")->execute([
                'team_invite',
                '{{owner_name}} invited you to {{team_name}}',
                $start . "<h2>You're invited to {{team_name}}</h2>
                <p>{{owner_name}} added you to their <strong>{{app_name}}</strong> plan. Join the team to get the same access, at no cost to you.</p>
                <div style='text-align: center;'>
                    <a href='{{join_url}}' class='btn'>Join the team</a>
                </div>
                <p style='margin-top: 30px; font-size: 13px; color: #6b7280;'>Sign in or create an account with this email address ({{email}}). The invite works for {{days}} days. If you weren't expecting it, you can ignore this email.</p>" . $end,
                'Sent when a team owner invites someone to share their plan (Team page).',
                'owner_name, team_name, email, join_url, days, app_name',
            ]);
        }
    }

    public function down($pdo) {
        $pdo->exec("DROP TABLE IF EXISTS team_members");
        $pdo->exec("DROP TABLE IF EXISTS teams");
        $pdo->exec("ALTER TABLE subscription_plans DROP COLUMN seats");
        $pdo->exec("DELETE FROM email_templates WHERE slug = 'team_invite'");
    }
};
