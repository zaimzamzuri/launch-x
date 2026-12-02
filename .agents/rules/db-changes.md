---
trigger: always_on
description: rules for database changes
---

## Database Change Rules

Whenever making ANY database schema change (adding a table, adding a column, modifying a table structure, etc.), you MUST follow the versioned migration process:

1. **Create a Migration File**: Create a new `.php` file in `database/migrations/` (e.g., `002_add_status_to_users.php`). The file name must be sequential.
2. **Define Up and Down methods**: The file should return an anonymous class with `up($pdo)` and `down($pdo)` methods containing the SQL logic. Example:
   ```php
   <?php
   return new class {
       public function up($pdo) {
           $pdo->exec("ALTER TABLE users ADD COLUMN status VARCHAR(50) NULL");
       }
       public function down($pdo) {
           $pdo->exec("ALTER TABLE users DROP COLUMN status");
       }
   };
   ```
3. **Execute Migrations**: Run the migrations using the command at the root:
   ```
   php migrate.php
   ```
4. **Rollback Migrations (If Needed)**: If you need to undo the last migration batch, you can run:
   ```
   php migrate.php rollback
   ```
5. **Never mutate schema directly**: Do not run raw SQL via CLI without adding it to a migration file. Do not place migration files anywhere other than `database/migrations/`.
