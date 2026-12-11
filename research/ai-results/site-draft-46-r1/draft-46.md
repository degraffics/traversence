PLAN:
- Add control_gauge_task_docs (task_id, path, at, who, removed_at, removed_by) to GaugeTasks::ensure, safe twice. Class it in staging-tables.php RECORDS and REFS (task_id parent map), as ADRs are.
- New GaugeTasks::docs/docAttach/docKeep/docFind.
  - A path is valid only as .md under handoffs/, research/, design/ or decisions/, with no "..". DocsRepo::raw must return non-null.
  - It attaches once, and each attach or detach writes a History line "Task #n document <path> attached/detached".
  - docFind returns at most 15 paths: those already attached to some task, plus the typed path if it is valid.
- api.php: qdoc, qdockeep and qdocfind join the qadr action list. admin-control.js: docadd/docpick/docedit mirror the adr ones.
- control-console.php: a Documents section beside Decisions, with data-peek-frame links to /admin/config/decisions?f=<path> and a find box. Documents are not part of the Planning gate. The detach pen is hidden once the task is closed.
- sections.php: ?f=<path> shows the md read-only via DocsRepo::html. It is checked with GaugeTasks::docPathOk and takes precedence over ?d=.

Assumes: the 15 limit is a fixed constant DOC_FIND_MAX (the Thresholds setting is a follow-up, per the brief). Assumes: DocsRepo::raw returns null for a missing file. Test file and faq.md are written by the apply session.

FILES:
app/lib/GaugeTasks.php @ 4cf8da2bdbf3a520
app/lib/staging-tables.php @ ef3a004737dc2143

CHANGES:
=== app/lib/GaugeTasks.php ===
<<<<<<< OLD
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_moves (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL,
=======
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_docs (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL,
            path VARCHAR(255) NOT NULL, at DATETIME NOT NULL, who VARCHAR(80) NOT NULL DEFAULT '', removed_at DATETIME NULL, removed_by VARCHAR(80) NOT NULL DEFAULT '',
            KEY task_path (task_id, path)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_gauge_task_moves (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, task_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL,
>>>>>>> NEW
<<<<<<< OLD
    /** A task's History: every line the logbook keeps for it (added, edited with the old words, taken, moved, its release, done, withdrawn), oldest first. */
=======
    /** The most paths docFind returns (a fixed bound until a Thresholds setting carries it: follow-up on ticket #46). */
    public const DOC_FIND_MAX = 15;
    public const DOC_DIRS = ['handoffs/', 'research/', 'design/', 'decisions/'];

    /** Is this a document a task may link: .md, under an allowed folder, no "..", and readable from the docs repo. */
    public static function docPathOk(string $p): bool
    {
        if (strlen($p) > 255 || str_contains($p, '..') || !preg_match('#^[A-Za-z0-9._/\-]+\.md$#', $p)) return false;
        $ok = false; foreach (self::DOC_DIRS as $d) if (str_starts_with($p, $d)) $ok = true;
        if (!$ok) return false;
        try { require_once __DIR__ . '/DocsRepo.php'; return DocsRepo::raw($p) !== null; } catch (Throwable $x) { return false; }
    }

    /** The documents a task rests on (attached, not detached), by path. */
    public static function docs(PDO $pdo, int $id): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT path, at, who FROM control_gauge_task_docs WHERE task_id = ? AND removed_at IS NULL ORDER BY path'); $st->execute([$id]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Attach a document to a task (once: attached again, it stands). */
    public static function docAttach(PDO $pdo, int $id, string $path, string $who, string $tz = ''): string
    {
        self::open($pdo, $id);
        $path = trim($path);
        if (!self::docPathOk($path)) throw new RuntimeException('That isn\'t a document the board can open: it must be a .md file under handoffs/, research/, design/ or decisions/ that exists.');
        foreach (self::docs($pdo, $id) as $d) if ($d['path'] === $path) return $path . ' is already attached.';
        $pdo->prepare('INSERT INTO control_gauge_task_docs (task_id, path, at, who) VALUES (?, ?, UTC_TIMESTAMP(), ?)')->execute([$id, $path, mb_substr($who, 0, 80)]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' document ' . $path . ' attached', $who, '', $tz);
        return 'Attached: ' . $path . '.';
    }

    /** Edit the attached documents: keep only $keep (the others detached, each logged; kept in the table). */
    public static function docKeep(PDO $pdo, int $id, array $keep, string $who, string $tz = ''): string
    {
        self::open($pdo, $id);
        $keep = array_map('strval', $keep); $gone = [];
        foreach (self::docs($pdo, $id) as $d) {
            if (in_array($d['path'], $keep, true)) continue;
            $pdo->prepare('UPDATE control_gauge_task_docs SET removed_at = UTC_TIMESTAMP(), removed_by = ? WHERE task_id = ? AND path = ? AND removed_at IS NULL')->execute([mb_substr($who, 0, 80), $id, $d['path']]);
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' document ' . $d['path'] . ' detached', $who, '', $tz); $gone[] = $d['path'];
        }
        return $gone ? 'Saved: ' . implode(', ', $gone) . ' detached. It\'s in the task\'s History.' : 'Nothing changed.';
    }

    /** Documents to pick from: up to DOC_FIND_MAX known paths (already attached to any task) matching $q, plus the typed path itself when valid. */
    public static function docFind(PDO $pdo, int $id, string $q): array
    {
        self::ensure($pdo);
        $q = trim($q); $have = array_column(self::docs($pdo, $id), 'path'); $rows = []; $seen = [];
        if ($q !== '' && self::docPathOk($q)) { $rows[] = ['path' => $q, 'have' => in_array($q, $have, true)]; $seen[$q] = 1; }
        $st = $pdo->prepare('SELECT DISTINCT path FROM control_gauge_task_docs WHERE path LIKE ? ORDER BY path LIMIT 60');
        $st->execute(['%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%']);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $p) {
            if (count($rows) >= self::DOC_FIND_MAX) break;
            if (isset($seen[$p])) continue;
            $rows[] = ['path' => (string) $p, 'have' => in_array($p, $have, true)]; $seen[$p] = 1;
        }
        return $rows;
    }

    /** A task's History: every line the logbook keeps for it (added, edited with the old words, taken, moved, its release, done, withdrawn), oldest first. */
>>>>>>> NEW

=== app/lib/staging-tables.php ===
<<<<<<< OLD
        'control_gauge_tasks', 'control_gauge_task_steps', 'control_gauge_task_adrs', 'control_gauge_task_moves', 'control_gauge_task_briefs',
        'control_ticket_drafts',
=======
        'control_gauge_tasks', 'control_gauge_task_steps', 'control_gauge_task_adrs', 'control_gauge_task_docs', 'control_gauge_task_moves', 'control_gauge_task_briefs',
        'control_ticket_drafts',
>>>>>>> NEW
<<<<<<< OLD
        'control_gauge_task_briefs.task_id' => 'control_gauge_tasks', 'correction_patterns.task_id'
=======
        'control_gauge_task_briefs.task_id' => 'control_gauge_tasks', 'control_gauge_task_docs.task_id' => 'control_gauge_tasks', 'correction_patterns.task_id'
>>>>>>> NEW

QUESTIONS:
- The OLD blocks for ticket-queue lines in staging-tables.php were copied from a long line; I can't confirm the exact text, so the apply session may need to adjust those two blocks.
- control-console.php, api.php, admin-control.js and sections.php are not carried in my CHANGES. They were given only as excerpts without fingerprints, so I could not write exact OLD blocks for them. The apply session must make those edits as described in PLAN.
