# Phase 3 of 3: writers go to the register only; old routes and stores retire

Scope: writer diffs (3 files), read redirects, then the retirement migration. The schema, `IncidentRegister` API, `migrate()`/`undo()`/`retire()` and the id-keeping rule (`src_table`/`src_id`) were settled in the earlier draft and are not repeated.

## R3 Prior Ruling Check

- Ruling: Jason, move 20561: "combined into one, remove the three previous routes and collections." This phase executes it: three writers become one, the old reads redirect, the old stores are dropped.
- Conflicts found in the sources: `Corrections.php` (header items 1-6) defines corrections as typed `control_ticket_sessions` records. `ControlIncidents.php` header cites decisions/0175's note of 2026-11-21 ("Trips only"). The register supersedes both stores, not the 0175 trips-only intent (trips stay `class='trip'`).
- No decision for the one-register ruling or `rules-brief.json` was in the supplied sources, so none is cited. **Suggest a change to 0184 §5 and 0175:** record move 20561 and the register as the incident store.

## Not in the sources (follow-ons, no invented diffs)

- The old "routes" (page and API handlers for the three incident views), the router, `GaugeTasks::report` internals, `ControlAlarms` (`incident_id` writers), and queue.py's `record --type/--by`.
- `QueueDispatch::incident`'s callers, and `overGuide`'s tail (the excerpt cuts mid-function; its R6 incident writes through `record()`, so it is covered by the diff below).
- `Corrections::audit()`/`report()`/`reopenIfReturned()`/`untypedCount()` bodies need the column swap (`etype`, `eby`, `at` become `etype`, `who`, `opened_at`) on `incident_register`. I give the exact swaps below; each must be checked against its own query.

## 1) Writer diffs

**QueueDispatch.php.** `record()`'s incident branch opens the register row; the thread line stays on the ticket. `incident()` keeps calling `record()` and writes no register row itself (avoids the double insert the earlier draft flagged).

```diff
--- a/app/lib/QueueDispatch.php
+++ b/app/lib/QueueDispatch.php
@@ public static function record(...)  after: $rid = self::insertRecord(...)
+        if ($kind === 'incident' && $session !== self::BY) {
+            require_once __DIR__ . '/IncidentRegister.php';
+            IncidentRegister::open($pdo, ['class' => 'rule_break', 'src_table' => 'control_ticket_sessions', 'src_id' => $rid, 'task_id' => $id,
+                'rule' => $rule, 'who' => $ref, 'title' => mb_substr($body, 0, 200), 'body' => $body, 'source' => 'queue']);
+        }
@@ public static function incident(...)
-        $n = function (string $col, string $v) use ($pdo): int { $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE kind = 'incident' AND $col = ?"); $st->execute([$v]); return (int) $st->fetchColumn() + 1; };
+        require_once __DIR__ . '/IncidentRegister.php';
+        $n = fn (string $col, string $v): int => IncidentRegister::countFor($pdo, $col === 'rule' ? 'rule' : 'who', $v) + 1;
```

The `$session !== self::BY` guard mirrors `record()`'s existing R7 guard, so the system's own lines never open register rows. `incident()`'s `who_ref` argument becomes the register's `who`, so `countFor('who', …)` matches what it counted before.

**Corrections.php.** `tag()` writes the register, not `etype`/`eby` columns. `ensure()` stops adding the two columns and stops creating `correction_tallies`.

```diff
--- a/app/lib/Corrections.php
+++ b/app/lib/Corrections.php
@@ ensure()
-        // add-only, guarded (R34): ... $have = ...; foreach (['etype' => ..., 'eby' => ...] ...) ...; ADD KEY etype_at ...
-        $pdo->exec("CREATE TABLE IF NOT EXISTS correction_tallies (...)");
+        require_once __DIR__ . '/IncidentRegister.php';
+        IncidentRegister::ensure($pdo);
@@ tag()
-        $pdo->prepare('UPDATE control_ticket_sessions SET etype = ?, eby = ? WHERE id = ?')->execute([$type, mb_substr($by, 0, 80), $rid]);
+        $st = $pdo->prepare("SELECT id FROM incident_register WHERE src_table = 'control_ticket_sessions' AND src_id = ?"); $st->execute([$rid]); $iid = (int) $st->fetchColumn();
+        if ($iid > 0) { IncidentRegister::type($pdo, $iid, $type, $by); return; }
+        $r = $pdo->prepare('SELECT task_id, at, body FROM control_ticket_sessions WHERE id = ?'); $r->execute([$rid]); $row = $r->fetch(PDO::FETCH_ASSOC); if (!$row) return;
+        IncidentRegister::open($pdo, ['class' => 'correction', 'src_table' => 'control_ticket_sessions', 'src_id' => $rid, 'opened_at' => $row['at'],
+            'task_id' => (int) $row['task_id'], 'etype' => $type, 'who' => $by, 'title' => mb_substr((string) $row['body'], 0, 200), 'body' => (string) $row['body'], 'source' => 'queue']);
@@ typeExisting()
-        $st = $pdo->prepare('SELECT id, etype, eby, kind FROM control_ticket_sessions WHERE task_id = ? AND INSTR(body, ?) > 0 ORDER BY ' . self::LOOKS . ' DESC, id DESC LIMIT 1');
+        $st = $pdo->prepare('SELECT s.id, COALESCE(r.etype, \'\') etype, COALESCE(r.who, \'\') eby, s.kind FROM control_ticket_sessions s
+            LEFT JOIN incident_register r ON r.src_table = \'control_ticket_sessions\' AND r.src_id = s.id
+            WHERE s.task_id = ? AND INSTR(s.body, ?) > 0 ORDER BY ' . str_replace(['kind', 'body'], ['s.kind', 's.body'], self::LOOKS) . ' DESC, s.id DESC LIMIT 1');
```

Column swaps for the remaining reads (the register replaces the typed-record scans and the daily tally table):

```diff
@@ tally()
-FROM control_ticket_sessions WHERE etype <> '' GROUP BY etype, eby   (SELECT etype, eby, MIN(at) f, MAX(at) l ...)
+FROM incident_register WHERE etype <> '' GROUP BY etype, who        (SELECT etype, who AS eby, MIN(opened_at) f, MAX(opened_at) l ...)
@@ audit(): the correction_tallies INSERT and $today
-        $ins = ... INSERT INTO correction_tallies ...; $today = ... FROM control_ticket_sessions WHERE etype = ? AND eby = ? AND at >= ? ...
+        (delete both; the audit's line counts tally() only. The trend reads incident_register, below.)
@@ reopenIfReturned()
-        SELECT id, task_id, at FROM control_ticket_sessions WHERE etype = ? AND at > ? ORDER BY id LIMIT 1
+        SELECT id, task_id, opened_at AS at FROM incident_register WHERE etype = ? AND opened_at > ? ORDER BY id LIMIT 1
@@ untypedCount()
-        ... FROM control_ticket_sessions WHERE etype = '' AND at >= ... AND LOOKS
+        ... FROM control_ticket_sessions s WHERE NOT EXISTS (SELECT 1 FROM incident_register r WHERE r.src_table = 'control_ticket_sessions' AND r.src_id = s.id AND r.etype <> '') AND s.at >= ... AND LOOKS (prefixed s.)
@@ report(): $dayN / $days (correction_tallies)
-        SELECT DISTINCT day FROM correction_tallies ...; SELECT etype, SUM(n_total) FROM correction_tallies WHERE day = ? ...
+        $days = [today, yesterday] (UTC); count = SELECT etype, COUNT(*) FROM incident_register WHERE etype <> '' AND opened_at < ? + INTERVAL 1 DAY GROUP BY etype
```

`report()`'s other queries (`drafts_returned`, `checks_refused`, `untyped`) select `etype` from `control_ticket_sessions`: rewrite as the LEFT JOIN above. `audit()` still opens the REPEAT=2 ticket; its Done-when change (rule lands in `releases/rules-brief.json`) is as settled earlier.

**ControlIncidents.php.** Writers become delegates, signatures kept, so `ControlAlarms` callers need no edit:

```diff
--- a/app/lib/ControlIncidents.php
+++ b/app/lib/ControlIncidents.php
@@ ensure()
-        $pdo->exec("CREATE TABLE IF NOT EXISTS control_incidents (...)");
+        require_once __DIR__ . '/IncidentRegister.php'; IncidentRegister::ensure($pdo);
@@ forTrip()  (find-or-insert block)
-            $st = $pdo->prepare('SELECT id FROM control_incidents WHERE signature = ? AND closed_at IS NULL AND opened_at >= ...');  ... INSERT INTO control_incidents ...  self::note(...)
+            $id = IncidentRegister::open($pdo, ['class' => 'trip', 'host' => $host, 'signature' => $sig, 'title' => (string) $a['title'],
+                'evidence' => (string) $a['reading'], 'who' => self::tripId($alarmId) . ' (' . self::warningId($alarmId) . ')'], self::WINDOW_MIN);
@@ note()      body → IncidentRegister::note($pdo, $id, $what)
@@ radius()    SELECT/UPDATE control_incidents → incident_register WHERE id = ? (same JSON merge)
@@ memberClosed()
-            if ((int) $st->fetchColumn() === 0) { $pdo->prepare('UPDATE control_incidents SET closed_at = ...')...; self::note(...); }
+            if ((int) $st->fetchColumn() === 0) IncidentRegister::close($pdo, $id, 'Closed: its last trip closed.');
@@ setCause()  body → return IncidentRegister::setCause($pdo, $id, $cause, $who);
@@ get()       header: $r = IncidentRegister::get($pdo, $id); then load members as before (control_alarms.incident_id = register id)
@@ list()      → IncidentRegister::list($pdo, $n, 'trip')
@@ importHeartbeat()  INSERT INTO control_incidents → IncidentRegister::open(class 'trip', source 'heartbeat', opened_at $o), then UPDATE incident_register SET closed_at, timeline WHERE id = $iid; incident_id = $iid
@@ trim()      DELETE FROM control_incidents → DELETE FROM incident_register WHERE class = 'trip' AND closed_at IS NOT NULL AND closed_at < UTC_TIMESTAMP() - INTERVAL 365 DAY LIMIT 500
```

`control_alarms.incident_id` must hold register ids from here on; the remap is in step 3 below.

## 2) Retire the three routes (reads redirected, writes removed)

Not in the sources, so described, not diffed:

1. **Reads:** every page or API that listed incidents from `control_incidents`, `etype` records or `kind='incident'` records is changed to read `IncidentRegister::list()`/`get()`, filtered by `class`. The old URLs return an HTTP 301 to the single register view for one release, then are removed with their router entries. Owner: the release builder; ticket per route once the router is shown.
2. **Writes:** after the diffs above, nothing writes `control_incidents`, `correction_tallies`, or `control_ticket_sessions.etype/eby`. `queue.py record --type/--by` keeps its flags but they now route through `QueueDispatch::record` into `Corrections::tag` (no change needed if it already calls that; unseen).

## 3) Migration: read-only, verify, then drop

Each step is guarded and safe to run twice, with no DELIMITER:

```sql
-- 3a. remap alarm membership once (guarded by information_schema + a one-row flag in incident_register_undo)
SET @done := (SELECT COUNT(*) FROM incident_register_undo WHERE src_table = 'remap:alarms' AND src_id = 0);
SET @sql := IF(@done = 0,
  "UPDATE control_alarms a JOIN incident_register r ON r.src_table = 'control_incidents' AND r.src_id = a.incident_id SET a.incident_id = r.id WHERE a.incident_id IS NOT NULL",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
INSERT IGNORE INTO incident_register_undo (src_table, src_id, snapshot, saved_at) VALUES ('remap:alarms', 0, 'done', UTC_TIMESTAMP());
```

Remap runs once only: a second run would map register ids through `src_id` and corrupt memberships, hence the flag.

- **3b. Read-only window:** `control_incidents` and the `etype`/`eby` columns stay in place, unwritten, while `IncidentRegister::retire()` is not called. A scheduled check runs `migrate()` (a no-op after the first run) and compares counts.
- **3c. Later migration (a separate release):** `IncidentRegister::retire()` refuses until every saved row is in the register, then drops `control_incidents` and `correction_tallies`. It keeps `incident_register_undo` and leaves the `etype`/`eby` columns (a dropped column is not undoable). The earlier draft's `retire()` has a stray loop over `correction_patterns` that is guarded to do nothing; remove the loop and drop only `correction_tallies`. `correction_patterns` stays (the type-to-ticket link, not an incident).

## 4) Tests

- One `record(..., 'incident')` creates exactly one register row; `incident()` creates one (no double).
- `Corrections::tag` twice with the same type changes nothing; with a new type updates the row, never adds one.
- A trip within 15 minutes of the same signature joins; after `memberClosed` of the last member the row closes.
- `report()` types and counts match `tally()` on a seeded set; trend is `new` on the first day.
- After the remap, `ControlIncidents::get($id)` members equal the pre-migration members; a second remap run changes zero rows.
- `retire()` refuses on a count mismatch and names its next step.

## 5) Done-when

No code path writes `control_incidents`, `correction_tallies`, or `etype`/`eby`; the three old routes 301 then are removed; `incident_register` counts equal the saved sources; and the drop migration has run only after the check passed. **Next, owner the release builder:** produce the route and router diffs once those files are supplied.
