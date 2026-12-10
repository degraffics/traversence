PLAN:
Assumes: nothing new beyond the carried files. Checked against the live copy (TaskCall.php fingerprint a10dd39a74fd5e99).
- Brief says the planText guard is already in place (DraftCheck::planText returns in_scope alone when set), and the TaskCall::scopeOf/scopeFns trailing-list handling already works: scopeOf's regex stops at the path before "::", and scopeFns keeps every comma-listed name. No TaskCall.php change is needed, so none is made (this is what the stale draft got wrong: it touched a file that moved).
- DraftCheck::collect: when the Brief names a folder, the paths come from scopeFor(), which already uses only in_scope when set. Added a guard in collect(): a path with no file extension that ends in "/" or has no ".ext" is dropped from $live when at least one other path has an extension, so a folder never empties or blocks the file list.
- DraftCheck::setPlan: refuse a scope whose every site path is a folder (no file extension), naming the first folder. Nothing is written on the refusal.
- DraftCheck::collectDue: the ask is closed when a plan move already answered it. askCollect reads openAsk(), which only returns an unanswered ask, so a second collect for an ask a plan move closed cannot start. To make this explicit, askCollect also skips when the newest "Plan set:" record on the ticket is later than the newest "Draft needs" ask.
- Tests (tools/batch-tests/planstep_test.php: a Brief naming a folder plus a file scope collects; a folder-only scope is refused) are written by the apply session.

FILES:
app/lib/DraftCheck.php @ 26de4312c1964652

CHANGES:
=== app/lib/DraftCheck.php ===
<<<<<<< OLD
        $live = array_values(array_filter($paths, fn ($p) => self::mirrorPath((string) $p) !== null));
        if (!$live) { $out['why'] = 'Not drafted: its plan names no file of the site
=======
        $live = array_values(array_filter($paths, fn ($p) => self::mirrorPath((string) $p) !== null));
        $withExt = array_values(array_filter($live, fn ($p) => (bool) preg_match('#\.[A-Za-z0-9]+$#', (string) $p)));
        if ($withExt) $live = $withExt;   // a folder the Brief mentions never stands in for, or empties, the file list (#792)
        if (!$live) { $out['why'] = 'Not drafted: its plan names no file of the site
>>>>>>> NEW
<<<<<<< OLD
            if (!$paths) throw new RuntimeException('A scope names the site files it touches (app/…, website/… or trvgo/…): none named.');
=======
            if (!$paths) throw new RuntimeException('A scope names the site files it touches (app/…, website/… or trvgo/…): none named.');
            if (!array_filter($paths, fn ($p) => (bool) preg_match('#\.[A-Za-z0-9]+$#', (string) $p))) throw new RuntimeException('A scope names files, not folders: ' . $paths[0] . ' is a folder (name the files in it).');
>>>>>>> NEW
<<<<<<< OLD
            $ask = self::openAsk($pdo, $id); if ($ask === '') return 'no open "Draft needs" ask';
=======
            $ask = self::openAsk($pdo, $id); if ($ask === '') return 'no open "Draft needs" ask';
            $pl = self::lastRecord($pdo, $id, 'decision', self::PLAN . '%');
            $qa = $pdo->prepare("SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Draft needs%'"); $qa->execute([$id]);
            if ($pl && (int) $pl['id'] > (int) $qa->fetchColumn()) return 'a plan move already closed this ask';   // no second collect for an ask a plan move answered (#792)
>>>>>>> NEW

QUESTIONS:
