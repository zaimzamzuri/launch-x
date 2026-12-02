<?php

// "Explore More" — admin-managed cards promoting the owner's other SaaS products, shown on /explore.
// One row per product: name, description, outbound link, an icon (FontAwesome class/emoji OR uploaded
// icon_image) and an optional 1200x630 OG image. Additive + reversible.

return new class {
    public function up($pdo)
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS explore_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            description TEXT NULL,
            url VARCHAR(500) NOT NULL,
            icon VARCHAR(100) NULL,
            icon_image VARCHAR(500) NULL,
            og_image VARCHAR(500) NULL,
            sort INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_explore_active_sort (is_active, sort)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    }

    public function down($pdo)
    {
        $pdo->exec("DROP TABLE IF EXISTS explore_items;");
    }
};
