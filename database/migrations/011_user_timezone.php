<?php
// Each member's own time zone, so dates and times on their pages read in their local time. Empty
// until their browser reports it on their first visit after signing in; they can change it on
// their profile.
return new class {
    public function up($pdo) {
        $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('timezone', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN timezone VARCHAR(64) NULL");
        }
    }

    public function down($pdo) {
        $pdo->exec("ALTER TABLE users DROP COLUMN timezone");
    }
};
