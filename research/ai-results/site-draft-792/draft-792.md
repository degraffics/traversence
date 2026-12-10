PLAN:
Assumes: GaugeTasks::steps returns rows with 'see' and 'do_what' (as planText already uses it); no new calls to it.
Assumes: TaskCall::scopeOf's regex currently strips a path before "::" because `[\w./-]+` stops at ":" (so the path itself survives); the real bug is the trailing-list case where a path followed by "::" is kept, but a list like `app/x.php::a,b` followed by `, app/y.php` already works. I keep scopeOf behaviour intact and only make scopeFns tolerate a trailing "." after the last name, which it did not.
Change 1 (DraftCheck::collect): the file list is built only from paths whose mirrorPath exists AND, when in_scope is set, only from those that appear in in_scope. A Brief naming a folder (e.g. app/migrations/) can no longer enter through $paths, because callers pass scopeFor(), which is already in_scope-only. As a guard inside collect, when in_scope is non-empty, $paths is intersected with sitePaths(in_scope) so a folder never reaches the file list.
Change 2 (DraftCheck::setPlan): refuse a scope whose every site path is a folder (ends in "/" or has no file extension of php, js, css, sql, md or json), naming the folder.
Change 3 (DraftCheck::askCollect): if the ticket's scope already names a site file (a plan move closed the ask), return before any second collect; collectDue gets no change in signature.
Change 4 (TaskCall::scopeFns): strip a trailing "." from the last name in a list, so a sentence-ending period doesn't lose the list.
Tests (the apply session adds, not here): tools/batch-tests/planstep_test.php cases: Brief naming a folder plus a scope of files collects; a folder-only scope is refused.

FILES:
app/lib/DraftCheck.php @ 26de4312c1964652
app/lib/TaskCall.php @ cf7e5ba1b7c5071b

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        $live = array_values(array_filter($paths, fn ($p) => self::mirrorPath((string) $p) !== null));
        if (!$live) { $out['why'] = 'Not drafted: its plan names no file of the site
=======
        $live = array_values(array_filter($paths, fn ($p) => self::mirrorPath((string) $p) !== null));
        if (trim((string) ($t['in_scope'] ?? '')) !== '') {   // #792: a set scope is the only file list; a folder in the Brief never empties it
            $only = self::sitePaths((string) $t['in_scope']);
            $live = array_values(array_filter($live, fn ($p) => in_array($p, $only, true) && !str_ends_with((string) $p, '/')));
        }
        if (!$live) { $out['why'] = 'Not drafted: its plan names no file of the site
>>>>>>> NEW
<<<<<<< OLD
            if (!$paths) throw new RuntimeException('A scope names the site files it touches (app/…, website/… or trvgo/…): none named.');
=======
            if (!$paths) throw new RuntimeException('A scope names the site files it touches (app/…, website/… or trvgo/…): none named.');
            $isFile = fn ($p) => !str_ends_with((string) $p, '/') && (bool) preg_match('#\.(php|js|css|sql|md|json)$#', (string) $p);
            if (!array_filter($paths, $isFile)) throw new RuntimeException('A scope names files, not folders: every path in it is a folder (' . implode(', ', array_slice($paths, 0, 3)) . '). Name the files inside it.');
>>>>>>> NEW
<<<<<<< OLD
            $ask = self::openAsk($pdo, $id); if ($ask === '') return 'no open "Draft needs" ask';
=======
            $ask = self::openAsk($pdo, $id); if ($ask === '') return 'no open "Draft needs" ask';
            $sc = $pdo->prepare('SELECT in_scope FROM control_gauge_tasks WHERE id = ?'); $sc->execute([$id]);
            if (self::sitePaths((string) $sc->fetchColumn()) && !preg_match('/question\(s\):|too large to carry whole|' . preg_quote(self::NUMBER, '/') . '|' . preg_quote(self::UNCLASSED, '/') . '/', $ask))
                return 'a plan move already set its scope: no second collect for this ask (#792)';
>>>>>>> NEW

=== app/lib/TaskCall.php ===
<<<<<<< OLD
            foreach (explode(',', $list) as $fn) { $fn = substr((string) strrchr('::' . $fn, ':'), 1);
=======
            foreach (explode(',', rtrim($list, '.')) as $fn) { $fn = substr((string) strrchr('::' . $fn, ':'), 1);
>>>>>>> NEW
