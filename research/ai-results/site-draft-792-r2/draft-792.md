PLAN:
The stall is that a ticket's Brief names a folder (e.g. app/migrations) and the scope names files. The draft goes back with "names no file" or "not a file" even though a plan step set a scope.
Assumes: GaugeTasks::steps returns rows with 'see' and 'do_what' (as DraftCheck::planText already uses). No change to it.
1. DraftCheck::collect: when in_scope is non-empty, the files come only from that scope, as planText already does. A Brief's folder or stray path never enters the list. Since `$paths` is passed by callers who may have built it elsewhere, collect re-derives the list from the ticket's own in_scope when it is set, through DraftCheck::planPaths (same rules as scopeOf/draftPaths).
2. DraftCheck::setPlan: refuse a scope whose every path is a folder (no file extension), naming the folder. A scope with at least one file still passes.
3. DraftCheck::askCollect/collectDue: no second collect for an ask a plan move already closed. In askCollect, after reading the open ask, a collect call is also skipped when the ticket's newest "Plan set:" record is newer than the ask it would answer. openAsk only returns unanswered asks and setPlan closes them, so the added guard covers a race where the ask reopened by a redraft check right after a plan move: it waits for the draft the plan move already requested.
4. TaskCall::scopeOf/scopeFns: scopeOf's regex stops at `::` since `:` is not in `[\w./-]`, so the path is already kept intact. The trailing `path::fn` list is also kept by scopeFns. The one gap is a trailing "." or "," after the function list being absorbed by scopeFns' path capture. I add a trailing-punctuation trim on scopeOf paths (already rtrim '.'), and make scopeFns also strip a trailing ',' from the name list. This is a small guard.
Tests (tools/batch-tests/planstep_test.php: Brief naming a folder plus a scope of files collects; a folder-only scope is refused) are the apply session's.

FILES:
app/lib/DraftCheck.php @ 0bea8842f3fb071b
app/lib/TaskCall.php @ 9e95a168f9a3c2b2

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        $live = self::draftPaths($paths);
        if (!$live) { $out['why'] = 'Not drafted: its plan names no file of the site
=======
        // a scope set by the plan step is the draft's file list: a Brief's folder never empties it (#792)
        if (trim((string) ($t['in_scope'] ?? '')) !== '') { $own = self::planPaths((string) $t['in_scope']); if ($own) $paths = $own; }
        $live = self::draftPaths($paths);
        if (!$live) { $out['why'] = 'Not drafted: its plan names no file of the site
>>>>>>> NEW
<<<<<<< OLD
            if (!$paths) throw new RuntimeException('A scope names the site files it touches (app/…, website/… or trvgo/…), or, for a fix to the repository\'s own tooling, its tools/… or .github/… files: none named.');
=======
            if (!$paths) throw new RuntimeException('A scope names the site files it touches (app/…, website/… or trvgo/…), or, for a fix to the repository\'s own tooling, its tools/… or .github/… files: none named.');
            $isFile = fn ($p) => (bool) preg_match(self::repoPath((string) $p) ? '#\.(py|php|js|mjs|cjs|sh|yml|yaml|json|md|sql|txt)$#' : '#\.(php|js|css|sql|md|json)$#', (string) $p);
            if (!array_filter($paths, $isFile)) throw new RuntimeException('A scope names files, not folders: ' . implode(', ', array_slice($paths, 0, 4)) . ' is a folder. Name the files inside it (#792).');
>>>>>>> NEW
<<<<<<< OLD
            $ask = self::openAsk($pdo, $id); if ($ask === '') return 'no open "Draft needs" ask';
=======
            $ask = self::openAsk($pdo, $id); if ($ask === '') return 'no open "Draft needs" ask';
            $pl = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ? AND id > COALESCE((SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND body LIKE 'Draft needs%' AND answered_at IS NOT NULL), 0)"); $pl->execute([$id, self::PLAN . '%', $id]);
            if ((int) $pl->fetchColumn() > 0 && self::mayDraft($pdo, $id)) return 'a plan move already answered an ask: its draft is asked, no second collect';
>>>>>>> NEW

=== app/lib/TaskCall.php ===
<<<<<<< OLD
            foreach (explode(',', $list) as $fn) { $fn = substr((string) strrchr('::' . $fn, ':'), 1);
=======
            foreach (explode(',', rtrim($list, ',.')) as $fn) { $fn = substr((string) strrchr('::' . $fn, ':'), 1);
>>>>>>> NEW

QUESTIONS:
- none
