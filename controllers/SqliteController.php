<?php

/**
 * Native SQLite explorer for the admin file manager.
 * Browse tables, page through rows, add/edit/delete rows, and run raw SQL — for any .sqlite
 * file under the project root. Every path is jailed to ROOT_PATH (same pattern as the file
 * manager) and all routes are Admin-only.
 */
class SqliteController
{
    private const PER_PAGE = 50;
    private const DB_EXTS = ['sqlite', 'db', 'sqlite3'];
    private const LARGE_BYTES = 104857600;   // 100 MB — above this, skip COUNT scans + use keyset paging
    private const MAX_EXEC_ROWS = 1000;       // hard cap on SQL-console result rows (anti-OOM)
    private const MAX_CELL_BYTES = 65536;     // 64 KB — values larger than this are previewed, not sent whole

    // Absolute path of the DB opened by the current request (set by openOrFail()).
    private $dbFull = null;

    // ─── Pages ────────────────────────────────────────────────────────────────

    // GET admin/sqlite-explorer  (?file=relative/path.sqlite)
    public function index()
    {
        $rel = $_GET['file'] ?? '';
        $error = null;
        $tables = [];
        $full = null;

        if ($rel !== '') {
            $full = $this->safeDbPath($rel);
            if (!$full) {
                $error = 'That file could not be opened as a SQLite database (not found, outside the project, or not a SQLite file).';
            } else {
                try {
                    $tables = $this->tableList($this->pdo($full), filesize($full) < self::LARGE_BYTES);
                } catch (Throwable $e) {
                    $error = 'Could not read the database: ' . $e->getMessage();
                    $full = null;
                }
            }
        }

        // NB: avoid a 'file' data key — view() takes $file as the template name and extract()s
        // $data, so a 'file' key would clobber the template path.
        view('admin/sqlite-explorer', [
            'dbFile' => $full ? $rel : '',
            'size' => $full ? filesize($full) : 0,
            'large' => $full ? (filesize($full) >= self::LARGE_BYTES) : false,
            'tables' => $tables,
            'error' => $error,
            'databases' => $full ? [] : $this->discoverDbs(),
        ]);
    }

    // GET admin/sqlite-explorer/tables?file=
    public function tables()
    {
        $pdo = $this->openOrFail();
        $this->json(['tables' => $this->tableList($pdo, !$this->isLarge())]);
    }

    // GET admin/sqlite-explorer/rows?file=&table=&page=|&cursor=&cdir=  (&sort=&dir=)
    public function rows()
    {
        $pdo = $this->openOrFail();
        $table = $this->validTable($pdo, $_GET['table'] ?? '');
        if ($table === null) {
            $this->json(['error' => 'Unknown table.'], 400);
        }

        $cols = $this->columns($pdo, $table);
        $key = $this->rowKey($pdo, $table);
        $qTable = $this->quoteIdent($table);
        $colNames = array_column($cols, 'name');

        // Optional sort — validated against real columns (or rowid) before quoting.
        $sort = (string) ($_GET['sort'] ?? '');
        $dir = strtolower((string) ($_GET['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
        if ($sort !== '' && !(in_array($sort, $colNames, true) || ($sort === '__rowid' && $key['mode'] === 'rowid'))) {
            $sort = '';
        }

        $large = $this->isLarge();
        // Keyset (cursor) paging only helps the common case: a rowid table in default order.
        // Small DBs keep numbered/offset paging (cheap COUNT) so their UX is unchanged.
        $useKeyset = $large && $key['mode'] === 'rowid' && $sort === '';

        // CREATE statement (for the Structure tab).
        $cs = $pdo->prepare("SELECT sql FROM sqlite_master WHERE name = ? LIMIT 1");
        $cs->execute([$table]);
        $createSql = $cs->fetchColumn();

        $base = [
            'columns' => $cols,
            'editable' => $key['mode'] !== 'none',
            'keyMode' => $key['mode'],
            'keyCols' => $key['cols'] ?? [],
            'sort' => $sort,
            'dir' => strtolower($dir),
            'createSql' => $createSql ?: '',
            'perPage' => self::PER_PAGE,
            // Exact total: cheap on small DBs, on-demand (null → "Count rows") on large ones.
            'total' => $large ? null : (int) $pdo->query("SELECT COUNT(*) FROM $qTable")->fetchColumn(),
            'large' => $large,
        ];

        if ($useKeyset) {
            $cursor = (isset($_GET['cursor']) && $_GET['cursor'] !== '') ? (int) $_GET['cursor'] : null;
            $cdir = ($_GET['cdir'] ?? 'next') === 'prev' ? 'prev' : 'next';

            if ($cdir === 'prev' && $cursor !== null) {
                $stmt = $pdo->prepare("SELECT rowid AS __rowid, * FROM $qTable WHERE rowid < :c ORDER BY rowid DESC LIMIT :lim");
                $stmt->bindValue(':c', $cursor, PDO::PARAM_INT);
                $stmt->bindValue(':lim', self::PER_PAGE, PDO::PARAM_INT);
                $stmt->execute();
                $fetched = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));
            } else {
                $where = $cursor !== null ? 'WHERE rowid > :c' : '';
                $stmt = $pdo->prepare("SELECT rowid AS __rowid, * FROM $qTable $where ORDER BY rowid ASC LIMIT :lim");
                if ($cursor !== null) {
                    $stmt->bindValue(':c', $cursor, PDO::PARAM_INT);
                }
                $stmt->bindValue(':lim', self::PER_PAGE, PDO::PARAM_INT);
                $stmt->execute();
                $fetched = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }

            $rows = array_map(fn($r) => $this->safeRow($r), $fetched);
            $first = $fetched ? (int) $fetched[0]['__rowid'] : null;
            $last = $fetched ? (int) $fetched[count($fetched) - 1]['__rowid'] : null;

            // hasPrev/hasNext via tiny indexed existence checks — O(log n), no COUNT.
            $exists = function (string $op, $rid) use ($pdo, $qTable) {
                if ($rid === null) {
                    return false;
                }
                $s = $pdo->prepare("SELECT 1 FROM $qTable WHERE rowid $op ? LIMIT 1");
                $s->execute([$rid]);
                return (bool) $s->fetchColumn();
            };

            $this->json($base + [
                'mode' => 'cursor',
                'rows' => $rows,
                'firstCursor' => $first,
                'lastCursor' => $last,
                'hasPrev' => $exists('<', $first),
                'hasNext' => $exists('>', $last),
            ]);
        }

        // Offset (numbered) mode — small DBs, or sorted / pk / view tables.
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $offset = ($page - 1) * self::PER_PAGE;
        $orderBy = $sort !== '' ? ' ORDER BY ' . ($sort === '__rowid' ? 'rowid' : $this->quoteIdent($sort)) . ' ' . $dir : '';
        $select = $key['mode'] === 'rowid' ? "SELECT rowid AS __rowid, * FROM $qTable" : "SELECT * FROM $qTable";

        $stmt = $pdo->prepare("$select$orderBy LIMIT :lim OFFSET :off");
        $stmt->bindValue(':lim', self::PER_PAGE + 1, PDO::PARAM_INT); // +1 to know if there's a next page
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $fetched = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $hasNext = count($fetched) > self::PER_PAGE;
        if ($hasNext) {
            array_pop($fetched);
        }

        $this->json($base + [
            'mode' => 'page',
            'rows' => array_map(fn($r) => $this->safeRow($r), $fetched),
            'page' => $page,
            'hasPrev' => $page > 1,
            'hasNext' => $hasNext,
        ]);
    }

    // GET admin/sqlite-explorer/count?file=&table=  — exact row count, on demand (can be slow on huge tables)
    public function count()
    {
        $pdo = $this->openOrFail();
        $table = $this->validTable($pdo, $_GET['table'] ?? '');
        if ($table === null) {
            $this->json(['error' => 'Unknown table.'], 400);
        }
        $total = (int) $pdo->query("SELECT COUNT(*) FROM " . $this->quoteIdent($table))->fetchColumn();
        $this->json(['total' => $total]);
    }

    // POST admin/sqlite-explorer/row  (action=insert|update|delete)
    public function row()
    {
        $pdo = $this->openOrFail();
        $table = $this->validTable($pdo, $_POST['table'] ?? '');
        if ($table === null) {
            $this->json(['error' => 'Unknown table.'], 400);
        }

        $key = $this->rowKey($pdo, $table);
        if ($key['mode'] === 'none') {
            $this->json(['error' => 'This table has no rowid or primary key, so rows cannot be edited here. Use the SQL tab.'], 400);
        }

        $action = $_POST['action'] ?? '';
        $qTable = $this->quoteIdent($table);
        $colNames = array_column($this->columns($pdo, $table), 'name');

        try {
            if ($action === 'insert') {
                $values = $this->cleanValues($_POST['values'] ?? [], $colNames);
                if (empty($values)) {
                    $this->json(['error' => 'No values to insert.'], 400);
                }
                $set = array_map(fn($c) => $this->quoteIdent($c), array_keys($values));
                $ph = array_fill(0, count($values), '?');
                $sql = "INSERT INTO $qTable (" . implode(', ', $set) . ") VALUES (" . implode(', ', $ph) . ")";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(array_values($values));
                $this->logChange('sqlite.row_added', $table);
                $this->json(['ok' => true, 'affected' => $stmt->rowCount(), 'insertId' => $pdo->lastInsertId()]);
            }

            if ($action === 'update') {
                $values = $this->cleanValues($_POST['values'] ?? [], $colNames);
                if (empty($values)) {
                    $this->json(['error' => 'No columns to update.'], 400);
                }
                [$whereSql, $whereVals] = $this->buildWhere($key, $_POST['key'] ?? []);
                $sets = [];
                $params = [];
                foreach ($values as $col => $val) {
                    $sets[] = $this->quoteIdent($col) . ' = ?';
                    $params[] = $val;
                }
                $params = array_merge($params, $whereVals);
                $sql = "UPDATE $qTable SET " . implode(', ', $sets) . " WHERE $whereSql";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $this->logChange('sqlite.row_updated', $table, ['columns' => array_keys($values)]);
                $this->json(['ok' => true, 'affected' => $stmt->rowCount()]);
            }

            if ($action === 'delete') {
                [$whereSql, $whereVals] = $this->buildWhere($key, $_POST['key'] ?? []);
                $stmt = $pdo->prepare("DELETE FROM $qTable WHERE $whereSql");
                $stmt->execute($whereVals);
                $this->logChange('sqlite.row_deleted', $table);
                $this->json(['ok' => true, 'affected' => $stmt->rowCount()]);
            }
        } catch (Throwable $e) {
            $this->json(['error' => $e->getMessage()], 400);
        }

        $this->json(['error' => 'Unknown action.'], 400);
    }

    // POST admin/sqlite-explorer/exec  (sql=...)  — raw SQL console (admin power tool)
    public function exec()
    {
        $pdo = $this->openOrFail();
        $sql = trim((string) ($_POST['sql'] ?? ''));
        if ($sql === '') {
            $this->json(['error' => 'No SQL provided.'], 400);
        }

        try {
            $stmt = $pdo->query($sql);
            if ($stmt->columnCount() > 0) {
                $columns = [];
                for ($i = 0; $i < $stmt->columnCount(); $i++) {
                    $meta = $stmt->getColumnMeta($i);
                    $columns[] = $meta['name'] ?? ('col' . $i);
                }
                $rows = [];
                $truncated = false;
                while ($r = $stmt->fetch(PDO::FETCH_NUM)) {
                    if (count($rows) >= self::MAX_EXEC_ROWS) {
                        $truncated = true; // stop before buffering an unbounded result into memory
                        break;
                    }
                    $rows[] = array_map(fn($v) => $this->jsonSafe($v), $r);
                }
                $this->json(['type' => 'select', 'columns' => $columns, 'rows' => $rows, 'count' => count($rows), 'truncated' => $truncated, 'cap' => self::MAX_EXEC_ROWS]);
            }
            $this->logChange('sqlite.query', null, ['sql' => mb_substr($sql, 0, 500), 'affected' => $stmt->rowCount()]);
            $this->json(['type' => 'exec', 'affected' => $stmt->rowCount()]);
        } catch (Throwable $e) {
            $this->json(['error' => $e->getMessage()], 400);
        }
    }

    // A change to a database file, for the activity log (reads aren't logged)
    private function logChange(string $action, ?string $table, array $detail = []): void
    {
        $file = ltrim(str_replace('\\', '/', substr((string) $this->dbFull, strlen(realpath(ROOT_PATH)))), '/');
        admin_log($action, ['sqlite', $file, $file . ($table !== null ? ' · ' . $table : '')], $detail);
    }

    // ─── Security / DB helpers ─────────────────────────────────────────────────

    // Resolve a relative path to an absolute SQLite file, jailed to ROOT_PATH. null on reject.
    private function safeDbPath($rel)
    {
        $rel = ltrim((string) $rel, '/\\');
        $root = realpath(ROOT_PATH);
        $full = realpath(ROOT_PATH . '/' . $rel);

        if ($full === false || $root === false || !str_starts_with($full, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) || !is_file($full)) {
            return null;
        }

        $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
        // A zero-byte file with a SQLite extension is a fresh DB (valid once written).
        if (filesize($full) === 0 && in_array($ext, self::DB_EXTS, true)) {
            return $full;
        }
        // Otherwise require the real SQLite file header.
        $fh = @fopen($full, 'rb');
        if (!$fh) {
            return null;
        }
        $hdr = fread($fh, 16);
        fclose($fh);
        return ($hdr === "SQLite format 3\0") ? $full : null;
    }

    // Open the ?file= DB for an AJAX endpoint, or emit a JSON error + exit.
    private function openOrFail(): PDO
    {
        $full = $this->safeDbPath($_GET['file'] ?? ($_POST['file'] ?? ''));
        if (!$full) {
            $this->json(['error' => 'Invalid or missing SQLite file.'], 400);
        }
        $this->dbFull = $full;
        try {
            return $this->pdo($full);
        } catch (Throwable $e) {
            $this->json(['error' => 'Could not open database: ' . $e->getMessage()], 400);
        }
    }

    // True when the current DB is large enough that COUNT(*) scans should be avoided.
    private function isLarge(): bool
    {
        return $this->dbFull && @filesize($this->dbFull) >= self::LARGE_BYTES;
    }

    private function pdo($full): PDO
    {
        $pdo = new PDO('sqlite:' . $full);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // Wait up to 5s for a locked/being-written DB instead of failing/hanging immediately.
        $pdo->exec('PRAGMA busy_timeout = 5000');
        return $pdo;
    }

    // Double-quote an identifier (table/column), escaping embedded quotes. Caller must have
    // already validated the name exists in the schema.
    private function quoteIdent($name): string
    {
        return '"' . str_replace('"', '""', (string) $name) . '"';
    }

    // Tables + views. Row counts are included only when $withCounts (skipped for large DBs to
    // avoid a full-table COUNT(*) scan per table on every page load).
    private function tableList(PDO $pdo, bool $withCounts = true): array
    {
        $names = $pdo->query("SELECT name, type FROM sqlite_master WHERE type IN ('table','view') AND name NOT LIKE 'sqlite_%' ORDER BY type, name")->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($names as $n) {
            $count = null;
            if ($withCounts) {
                try {
                    $count = (int) $pdo->query("SELECT COUNT(*) FROM " . $this->quoteIdent($n['name']))->fetchColumn();
                } catch (Throwable $e) {
                    $count = null;
                }
            }
            $out[] = ['name' => $n['name'], 'type' => $n['type'], 'rows' => $count];
        }
        return $out;
    }

    // Validate a table/view name against the live schema; return the real name or null.
    private function validTable(PDO $pdo, $name)
    {
        $name = (string) $name;
        if ($name === '') {
            return null;
        }
        $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type IN ('table','view') AND name = ? LIMIT 1");
        $stmt->execute([$name]);
        $found = $stmt->fetchColumn();
        return $found !== false ? $found : null;
    }

    // Column metadata for a table.
    private function columns(PDO $pdo, $table): array
    {
        $info = $pdo->query("PRAGMA table_info(" . $this->quoteIdent($table) . ")")->fetchAll(PDO::FETCH_ASSOC);
        return array_map(fn($c) => [
            'name' => $c['name'],
            'type' => $c['type'],
            'notnull' => (int) $c['notnull'],
            'pk' => (int) $c['pk'],
            'dflt' => $c['dflt_value'],
        ], $info);
    }

    // How to address a row for update/delete: rowid, pk columns, or none (read-only).
    private function rowKey(PDO $pdo, $table): array
    {
        // Views are never writable here.
        $typeStmt = $pdo->prepare("SELECT type FROM sqlite_master WHERE name = ? LIMIT 1");
        $typeStmt->execute([$table]);
        if ($typeStmt->fetchColumn() === 'view') {
            return ['mode' => 'none'];
        }

        // Normal table → rowid works.
        try {
            $pdo->query("SELECT rowid FROM " . $this->quoteIdent($table) . " LIMIT 0");
            return ['mode' => 'rowid'];
        } catch (Throwable $e) {
            // WITHOUT ROWID table → fall back to primary-key columns.
        }

        $pkCols = [];
        foreach ($this->columns($pdo, $table) as $c) {
            if ($c['pk'] > 0) {
                $pkCols[] = $c['name'];
            }
        }
        return empty($pkCols) ? ['mode' => 'none'] : ['mode' => 'pk', 'cols' => $pkCols];
    }

    // Build a WHERE clause + bound values from the row key the client sent back.
    private function buildWhere(array $key, $clientKey): array
    {
        if ($key['mode'] === 'rowid') {
            $rowid = is_array($clientKey) ? ($clientKey['__rowid'] ?? null) : $clientKey;
            if ($rowid === null || $rowid === '') {
                throw new RuntimeException('Missing row id.');
            }
            return ['rowid = ?', [$rowid]];
        }
        // pk mode
        $clauses = [];
        $vals = [];
        foreach ($key['cols'] as $col) {
            if (!isset($clientKey[$col])) {
                throw new RuntimeException('Missing key column: ' . $col);
            }
            $clauses[] = $this->quoteIdent($col) . ' = ?';
            $vals[] = $clientKey[$col];
        }
        return [implode(' AND ', $clauses), $vals];
    }

    // Keep only real columns; map an explicit "__null__" sentinel to a real NULL.
    private function cleanValues($input, array $colNames): array
    {
        $out = [];
        if (!is_array($input)) {
            return $out;
        }
        foreach ($input as $col => $val) {
            if (!in_array($col, $colNames, true)) {
                continue;
            }
            $out[$col] = ($val === '__null__' || $val === null) ? null : $val;
        }
        return $out;
    }

    // Run a fetched row's values through jsonSafe().
    private function safeRow(array $r): array
    {
        $out = [];
        foreach ($r as $k => $v) {
            $out[$k] = $this->jsonSafe($v);
        }
        return $out;
    }

    // Make any DB value safe + bounded for json_encode. Scalars pass through; binary and very
    // large values become small marker objects so a single huge cell can never OOM the request.
    //   binary   → ['__t'=>'blob','n'=>bytes]
    //   oversized→ ['__t'=>'big','n'=>bytes,'v'=>first 2 KB preview]
    private function jsonSafe($v)
    {
        if ($v === null || is_int($v) || is_float($v)) {
            return $v;
        }
        $s = (string) $v;
        if (!mb_check_encoding($s, 'UTF-8')) {
            return ['__t' => 'blob', 'n' => strlen($s)];
        }
        if (strlen($s) > self::MAX_CELL_BYTES) {
            return ['__t' => 'big', 'n' => strlen($s), 'v' => mb_strcut($s, 0, 2000, 'UTF-8')];
        }
        return $s;
    }

    // Bounded scan of the project for SQLite files (for the standalone picker).
    private function discoverDbs(): array
    {
        $root = realpath(ROOT_PATH);
        if (!$root) {
            return [];
        }
        $skip = ['.trash', '.git', 'vendor', 'node_modules', 'backups'];
        $out = [];
        try {
            $it = new RecursiveIteratorIterator(
                new RecursiveCallbackFilterIterator(
                    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                    function ($cur) use ($skip) {
                        if ($cur->isDir() && in_array($cur->getFilename(), $skip, true)) {
                            return false;
                        }
                        return true;
                    }
                )
            );
            $it->setMaxDepth(4);
            foreach ($it as $f) {
                if (!$f->isFile()) {
                    continue;
                }
                if (in_array(strtolower($f->getExtension()), self::DB_EXTS, true)) {
                    $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
                    $out[] = ['path' => $rel, 'size' => $f->getSize()];
                    if (count($out) >= 100) {
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
            // best-effort discovery
        }
        usort($out, fn($a, $b) => strcmp($a['path'], $b['path']));
        return $out;
    }

    private function json($data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
}
