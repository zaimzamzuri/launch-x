---
trigger: always_on
description: rules for using vanilla PHP without frameworks
---

## Development Constraints

When developing for this project, you MUST adhere to the following strict rules:

1. **Vanilla PHP Only**: You must strictly use pure, vanilla PHP. 
2. **No Frameworks**: Do not use or introduce any full-stack or micro-frameworks (e.g., Laravel, Symfony, Slim, CodeIgniter), unless explicitly instructed by the user.
3. **No Third-Party Packages**: Do not rely on Composer or third-party dependencies, unless the user explicitly tells you to do so. Write simple, custom implementations for features like routing, database connections, and templating whenever it's necessary.
4. **Lightweight and Fast**: The goal is to keep the application as light as possible. Code should be clean, efficient, and free of unnecessary bloat.
5. **Clean Up**: Always clean up any debug/plan files & folders, temporary files, scratches, or testing scripts you created after you finish the task.
6. **Database Migrations**: All database schema changes MUST be done via the `php migrate.php` system in `database/migrations/` as per `.agents/rules/db-changes.md`. Never mutate the schema directly via SQL CLI or scratch scripts.
7. **Controller Registration**: This project has no autoloader. Whenever you create a new controller file in `controllers/`, you MUST immediately add a `require '../controllers/YourController.php';` line in `public/index.php` (grouped with the other controller requires, before `require '../routes.php';`). Failing to do so will cause a `Class "ControllerName" not found` routing error at runtime.
8. **View Layout Rendering**: This project does not have a `layout()` helper function. When rendering page views, you MUST start output buffering with `ob_start()` at the beginning, capture the buffer with `$content = ob_get_clean();` at the end of the file, and then require the master layout file via `require ROOT_PATH . '/views/layout.php';`. Calling an undefined `layout()` function will trigger a critical routing error.