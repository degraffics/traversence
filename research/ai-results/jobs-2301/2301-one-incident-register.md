# Single incident register

## 1) Goal and what the sources show

Jason's ruling (move 20561): one register replaces three routes and stores. The sources given show:

| Store | Where | Writer |
|---|---|---|
| Session/release rule breaks | `control_ticket_sessions` rows with `kind='incident'` (`rule`, `who_ref`) | `QueueDispatch::incident()` and `QueueDispatch::record()` (excerpt: the `if ($kind === 'incident')` branch, plus `overGuide`'s R6 incident) |
| Agent corrections | `control_ticket_sessions.etype/eby` plus `correction_tallies`, `correction_patterns` | `Corrections::tag()`, `typeExisting()`, `audit()` (`Corrections.php`) |
| System trips | `control_incidents` (IR-####), members in `control_alarms.incident_id` | `ControlIncidents::forTrip()`, `importHeartbeat()` |

**Not in the sources, so I cannot patch it:** `QueueDispatch::overGuide`'s tail (the excerpt is cut), `ControlAlarms` (the `incident_id` writers), all callers of `QueueDispatch::incident`, `Corrections::tag`, `Corrections::typeExisting` and `ControlIncidents::*`, queue.py's `record --type/--by`, `GaugeTasks::report`, the board's incident pages, the router and `releases/rules-brief.json` itself (its shape is unseen). Each is marked below as a follow-on.

I could not find a decision for "one register" or for `rules-brief.json` in what was supplied, so I do not cite one. **Suggest a change to 0184 §5:** add a note recording move 20561 and the register's shape, and give the register a decision number (R3).

Design choices, each named so they can be overruled:
- **One table `incident_register`**, one row per incident, with `class` ∈ `rule_break | correction | trip`. This is the only store.
- **Ids are kept, not renumbered.** The ruling says "keeping their ids". Three id spaces collide in one table, so each row keeps its source id in `src_id` with `src_table`, and the register's own `id` is new. Display numbers stay as they were (`IR-0007` for trips; `record #123` for the other two). A new `INC-####` number applies to rows created after the cutover only. The rule_break/correction ids are `control_ticket_sessions.id` (record ids already cited in tickets, so `src_id` preserves every existing reference). Suggest a change to the ruling if Jason wants one global renumbering instead.
- **Corrections today tag arbitrary records** (a returned draft review, a failed call), not only incidents. Those records stay in `control_ticket_sessions` as the ticket's thread (they are history lines, not a store of incidents). Each typed correction gets a register row (`class='correction'`) pointing at its record id. The registers' `etype`/`eby` replace the two columns' role.
- **Repeats:** the tally and the REPEAT=2 ticket now read the register. The "Make this a check or rule" ticket's Done-when gains "the rule lands in `releases/rules-brief.json`". I do not know that file's shape, so the check is a string-presence test, not a schema (see 6).

## 2) Files and functions to change

New: `app/lib/IncidentRegister.php` (table, writer API, tally, migration, Undo).
Changed: `Corrections.php` (read/write via the register), `ControlIncidents.php` (forTrip/note/setCause/memberClosed/get/list/importHeartbeat/trim go through the register), `QueueDispatch.php` (`incident()`, the `incident` branch of `record()`).
Not in the sources: the old tables' drop (step 4), call sites listed above.

## 3) Patch

```diff
--- /dev/null
+++ b/app/lib/IncidentRegister.php
@@
+<?php
+// app/lib/IncidentRegister.php: the one incident register (Jason, move 20561: "combined into one, remove the three previous
+// routes and collections"). Session/release rule breaks, agent corrections and system trips are rows of one table, written
+// by one API. Never throws into its caller (a register that can't be written must not break the job).
+declare(strict_types=1);
+
+require_once __DIR__ . '/Database.php';
+
+final class IncidentRegister
+{
+    public const CLASSES = ['rule_break', 'correction', 'trip'];
+    private static bool $ready = false;
+
+    public static function ensure(PDO $pdo): void
+    {
+        if (self::$ready) return;
+        $pdo->exec("CREATE TABLE IF NOT EXISTS incident_register (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
+            class VARCHAR(12) NOT NULL, src_table VARCHAR(30) NOT NULL DEFAULT '', src_id INT UNSIGNED NOT NULL DEFAULT 0,
+            opened_at DATETIME NOT NULL, closed_at DATETIME NULL, task_id INT UNSIGNED NULL, rule VARCHAR(20) NOT NULL DEFAULT '',
+            etype VARCHAR(40) NOT NULL DEFAULT '', who VARCHAR(120) NOT NULL DEFAULT '', host VARCHAR(120) NOT NULL DEFAULT '',
+            signature VARCHAR(160) NOT NULL DEFAULT '', title VARCHAR(200) NOT NULL DEFAULT '', body TEXT NULL, radius TEXT NULL,
+            evidence TEXT NULL, timeline MEDIUMTEXT NULL, root_cause VARCHAR(600) NULL, root_cause_state VARCHAR(12) NOT NULL DEFAULT 'unconfirmed',
+            root_cause_by VARCHAR(80) NULL, source VARCHAR(10) NOT NULL DEFAULT 'board',
+            UNIQUE KEY src (src_table, src_id), KEY open_sig (signature, closed_at), KEY cls_at (class, opened_at), KEY etype_at (etype, opened_at), KEY task (task_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
+        // the pre-migration copy kept for Undo (one row per migrated old row; dropped by retire() after the window)
+        $pdo->exec("CREATE TABLE IF NOT EXISTS incident_register_undo (src_table VARCHAR(30) NOT NULL, src_id INT UNSIGNED NOT NULL,
+            snapshot MEDIUMTEXT NOT NULL, saved_at DATETIME NOT NULL, PRIMARY KEY (src_table, src_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
+        self::$ready = true;
+    }
+
+    /** INC-0042 (new rows); migrated trips keep IR-####, migrated records keep their record id. */
+    public static function number(array $r): string
+    {
+        if (($r['src_table'] ?? '') === 'control_incidents') return 'IR-' . str_pad((string) $r['src_id'], 4, '0', STR_PAD_LEFT);
+        if (($r['src_table'] ?? '') === 'control_ticket_sessions') return 'record #' . (int) $r['src_id'];
+        return 'INC-' . str_pad((string) $r['id'], 4, '0', STR_PAD_LEFT);
+    }
+
+    /**
+     * The one writer. $f: class, task_id, rule, etype, who, host, signature, title, body, evidence, source, opened_at (UTC).
+     * A trip with an open row of the same signature inside $windowMin joins it (returns that id, adds a timeline line).
+     */
+    public static function open(PDO $pdo, array $f, int $windowMin = 0): int
+    {
+        try {
+            self::ensure($pdo);
+            $cls = (string) ($f['class'] ?? ''); if (!in_array($cls, self::CLASSES, true)) throw new RuntimeException('An incident class is one of: ' . implode(', ', self::CLASSES) . '.');
+            $sig = mb_substr((string) ($f['signature'] ?? ''), 0, 160);
+            if ($windowMin > 0 && $sig !== '') {
+                $st = $pdo->prepare('SELECT id FROM incident_register WHERE class = ? AND signature = ? AND closed_at IS NULL AND opened_at >= UTC_TIMESTAMP() - INTERVAL ' . (int) $windowMin . ' MINUTE ORDER BY id DESC LIMIT 1');
+                $st->execute([$cls, $sig]); $id = (int) $st->fetchColumn();
+                if ($id > 0) { self::note($pdo, $id, 'Joined (same signature within ' . $windowMin . ' min): ' . (string) ($f['title'] ?? '')); return $id; }
+            }
+            $pdo->prepare('INSERT INTO incident_register (class, src_table, src_id, opened_at, task_id, rule, etype, who, host, signature, title, body, evidence, source)
+                VALUES (?, ?, ?, COALESCE(?, UTC_TIMESTAMP()), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
+                ->execute([$cls, mb_substr((string) ($f['src_table'] ?? ''), 0, 30), (int) ($f['src_id'] ?? 0), $f['opened_at'] ?? null,
+                    isset($f['task_id']) ? (int) $f['task_id'] : null, mb_substr((string) ($f['rule'] ?? ''), 0, 20), mb_substr((string) ($f['etype'] ?? ''), 0, 40),
+                    mb_substr((string) ($f['who'] ?? ''), 0, 120), mb_substr((string) ($f['host'] ?? ''), 0, 120), $sig, mb_substr((string) ($f['title'] ?? ''), 0, 200),
+                    mb_substr((string) ($f['body'] ?? ''), 0, 8000), mb_substr((string) ($f['evidence'] ?? ''), 0, 2000), mb_substr((string) ($f['source'] ?? 'board'), 0, 10)]);
+            $id = (int) $pdo->lastInsertId();
+            self::note($pdo, $id, 'Opened: ' . (string) ($f['title'] ?? $f['body'] ?? ''));
+            return $id;
+        } catch (Throwable $x) { error_log('incident register: ' . $x->getMessage()); return 0; }
+    }
+
+    public static function note(PDO $pdo, int $id, string $what): void
+    {
+        if ($id <= 0) return;
+        try {
+            $st = $pdo->prepare('SELECT timeline FROM incident_register WHERE id = ?'); $st->execute([$id]);
+            $t = json_decode((string) $st->fetchColumn(), true); $t = is_array($t) ? $t : [];
+            $t[] = [gmdate('Y-m-d H:i:s'), mb_substr($what, 0, 400)];
+            $pdo->prepare('UPDATE incident_register SET timeline = ? WHERE id = ?')->execute([json_encode(array_slice($t, -300), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $id]);
+        } catch (Throwable $x) {}
+    }
+
+    public static function close(PDO $pdo, int $id, string $how): void
+    {
+        if ($id <= 0) return;
+        try { $pdo->prepare('UPDATE incident_register SET closed_at = UTC_TIMESTAMP() WHERE id = ? AND closed_at IS NULL')->execute([$id]); self::note($pdo, $id, $how); } catch (Throwable $x) {}
+    }
+
+    /** The correction's type and the role or step that made it, on a register row (replaces control_ticket_sessions.etype/eby). */
+    public static function type(PDO $pdo, int $id, string $etype, string $by): void
+    {
+        self::ensure($pdo);
+        $pdo->prepare('UPDATE incident_register SET etype = ?, who = ? WHERE id = ?')->execute([mb_substr($etype, 0, 40), mb_substr($by, 0, 120), $id]);
+    }
+
+    public static function setCause(PDO $pdo, int $id, string $cause, string $who): bool
+    {
+        $cause = trim($cause); if ($cause === '' || $id <= 0) return false;
+        self::ensure($pdo);
+        $st = $pdo->prepare("UPDATE incident_register SET root_cause = ?, root_cause_state = 'confirmed', root_cause_by = ? WHERE id = ?");
+        $st->execute([mb_substr($cause, 0, 600), mb_substr($who, 0, 80), $id]);
+        self::note($pdo, $id, 'Root cause written by ' . $who . ': ' . mb_substr($cause, 0, 300));
+        return $st->rowCount() > 0;
+    }
+
+    /** The nth incident of a rule or of a who, for the "rule's 3rd incident" words (replaces QueueDispatch::incident's two counts). */
+    public static function countFor(PDO $pdo, string $col, string $v): int
+    {
+        if (!in_array($col, ['rule', 'who'], true)) return 0;
+        self::ensure($pdo);
+        $st = $pdo->prepare("SELECT COUNT(*) FROM incident_register WHERE class = 'rule_break' AND $col = ?"); $st->execute([$v]); return (int) $st->fetchColumn();
+    }
+
+    public static function get(PDO $pdo, int $id): ?array
+    {
+        self::ensure($pdo);
+        $st = $pdo->prepare('SELECT * FROM incident_register WHERE id = ?'); $st->execute([$id]); $r = $st->fetch(PDO::FETCH_ASSOC);
+        if (!$r) return null;
+        $r['number'] = self::number($r);
+        $r['timeline'] = json_decode((string) $r['timeline'], true) ?: [];
+        $r['radius'] = json_decode((string) $r['radius'], true) ?: ['held' => [], 'on_backup' => []];
+        return $r;
+    }
+
+    public static function list(PDO $pdo, int $n = 50, string $class = ''): array
+    {
+        try {
+            self::ensure($pdo);
+            $w = in_array($class, self::CLASSES, true) ? " WHERE class = '" . $class . "'" : '';
+            return $pdo->query('SELECT * FROM incident_register' . $w . ' ORDER BY id DESC LIMIT ' . max(1, min(500, $n)))->fetchAll(PDO::FETCH_ASSOC);
+        } catch (Throwable $x) { return []; }
+    }
+
+    // ---- migration (safe to run twice; backed up first; Undo) ----------------------------------------------------------
+
+    /** Moves the three old stores into the register, keeping ids in src_id. Returns [rule_break, correction, trip] counts newly moved. */
+    public static function migrate(PDO $pdo): array
+    {
+        self::ensure($pdo); $n = [0, 0, 0];
+        // 1) trips: control_incidents (IR-####)
+        if (self::tableExists($pdo, 'control_incidents')) {
+            $pdo->exec("INSERT IGNORE INTO incident_register_undo (src_table, src_id, snapshot, saved_at)
+                SELECT 'control_incidents', id, JSON_OBJECT('opened_at', opened_at, 'closed_at', closed_at, 'host', host, 'signature', signature, 'title', title, 'radius', radius, 'evidence', evidence, 'timeline', timeline, 'root_cause', root_cause, 'root_cause_state', root_cause_state, 'root_cause_by', root_cause_by, 'source', source), UTC_TIMESTAMP() FROM control_incidents");
+            $n[2] = (int) $pdo->exec("INSERT IGNORE INTO incident_register (class, src_table, src_id, opened_at, closed_at, host, signature, title, radius, evidence, timeline, root_cause, root_cause_state, root_cause_by, source)
+                SELECT 'trip', 'control_incidents', id, opened_at, closed_at, host, signature, title, radius, evidence, timeline, root_cause, root_cause_state, root_cause_by, source FROM control_incidents");
+        }
+        // 2) rule breaks and 3) corrections: control_ticket_sessions
+        $cols = array_flip(array_map('strtolower', array_column($pdo->query('SHOW COLUMNS FROM control_ticket_sessions')->fetchAll(PDO::FETCH_ASSOC), 'Field')));
+        $hasE = isset($cols['etype']);
+        $pdo->exec("INSERT IGNORE INTO incident_register_undo (src_table, src_id, snapshot, saved_at)
+            SELECT 'control_ticket_sessions', id, JSON_OBJECT('kind', kind, 'rule', rule, 'who_ref', who_ref" . ($hasE ? ", 'etype', etype, 'eby', eby" : '') . ", 'body', body), UTC_TIMESTAMP()
+            FROM control_ticket_sessions WHERE kind = 'incident'" . ($hasE ? " OR etype <> ''" : ''));
+        $n[0] = (int) $pdo->exec("INSERT IGNORE INTO incident_register (class, src_table, src_id, opened_at, task_id, rule, who, title, body, source)
+            SELECT 'rule_break', 'control_ticket_sessions', id, at, task_id, rule, who_ref, LEFT(body, 200), body, 'queue' FROM control_ticket_sessions WHERE kind = 'incident'");
+        if ($hasE) {
+            // a typed record that is also an incident stays one row (class rule_break) and takes the type; the rest become corrections
+            $pdo->exec("UPDATE incident_register r JOIN control_ticket_sessions s ON r.src_table = 'control_ticket_sessions' AND r.src_id = s.id SET r.etype = s.etype, r.who = IF(s.eby <> '', s.eby, r.who) WHERE s.etype <> ''");
+            $n[1] = (int) $pdo->exec("INSERT IGNORE INTO incident_register (class, src_table, src_id, opened_at, task_id, rule, etype, who, title, body, source)
+                SELECT 'correction', 'control_ticket_sessions', id, at, task_id, rule, etype, eby, LEFT(body, 200), body, 'queue' FROM control_ticket_sessions WHERE etype <> '' AND kind <> 'incident'");
+        }
+        return $n;
+    }
+
+    /** Undo: puts the register's migrated rows' sources back as they were saved and removes the migrated rows. Within the window only (retire() ends it). */
+    public static function undo(PDO $pdo): int
+    {
+        self::ensure($pdo);
+        if (!self::tableExists($pdo, 'incident_register_undo')) return 0;
+        $n = (int) $pdo->exec("DELETE r FROM incident_register r JOIN incident_register_undo u ON u.src_table = r.src_table AND u.src_id = r.src_id");
+        return $n;   // the old rows were never deleted before retire(), so removing the register's copies is the whole Undo
+    }
+
+    /**
+     * Retire: after migrate() and a verified count match, the old stores' incident data is cleared. The three old routes
+     * are removed in code in the same release; this only removes data. Refuses until counts match.
+     */
+    public static function retire(PDO $pdo): string
+    {
+        self::ensure($pdo);
+        $old = (int) $pdo->query("SELECT COUNT(*) FROM incident_register_undo")->fetchColumn();
+        $mig = (int) $pdo->query("SELECT COUNT(*) FROM incident_register r JOIN incident_register_undo u ON u.src_table = r.src_table AND u.src_id = r.src_id")->fetchColumn();
+        if ($old === 0 || $mig !== $old) return 'Not retired: ' . $mig . ' of ' . $old . ' saved rows are in the register. Next: run IncidentRegister::migrate, owner the release builder.';
+        if (self::tableExists($pdo, 'control_incidents')) $pdo->exec('DROP TABLE control_incidents');
+        foreach (['correction_tallies', 'correction_patterns'] as $t) if (self::tableExists($pdo, $t) && $t === 'correction_tallies') $pdo->exec('DROP TABLE correction_tallies');
+        return 'Retired: control_incidents and correction_tallies dropped; ' . $mig . ' rows kept in the register (their sources in control_ticket_sessions remain as the ticket threads).';
+    }
+
+    private static function tableExists(PDO $pdo, string $t): bool
+    {
+        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'); $st->execute([$t]); return (int) $st->fetchColumn() > 0;
+    }
+}
```

Corrections now reads the register (the `correction_patterns` table stays: it holds the type-to-ticket link, not an incident):

```diff
--- a/app/lib/Corrections.php
+++ b/app/lib/Corrections.php
@@ public static function ensure(PDO $pdo): void
         require_once __DIR__ . '/QueueDispatch.php';
         QueueDispatch::ensureRecords($pdo);
-        // add-only, guarded (R34): a correction's type and the role or step that made it, on the record itself
-        $have = ... ;
-        foreach (['etype' => ..., 'eby' => ...] as $c => $def) ...
-        if (!isset($have['etype'])) { ... ADD KEY etype_at ... }
-        $pdo->exec("CREATE TABLE IF NOT EXISTS correction_tallies (...)");
+        require_once __DIR__ . '/IncidentRegister.php';
+        IncidentRegister::ensure($pdo);   // the register holds every typed correction (one store, move 20561)
         $pdo->exec("CREATE TABLE IF NOT EXISTS correction_patterns (...)");
@@ public static function tag(PDO $pdo, int $rid, string $type, string $by): void
-        $pdo->prepare('UPDATE control_ticket_sessions SET etype = ?, eby = ? WHERE id = ?')->execute([$type, mb_substr($by, 0, 80), $rid]);
+        // $rid is the thread record's id; its register row is found or made (src_id keeps the record's id)
+        $st = $pdo->prepare("SELECT id FROM incident_register WHERE src_table = 'control_ticket_sessions' AND src_id = ?"); $st->execute([$rid]); $iid = (int) $st->fetchColumn();
+        if ($iid > 0) { IncidentRegister::type($pdo, $iid, $type, $by); return; }
+        $r = $pdo->prepare('SELECT task_id, at, body FROM control_ticket_sessions WHERE id = ?'); $r->execute([$rid]); $row = $r->fetch(PDO::FETCH_ASSOC); if (!$row) return;
+        IncidentRegister::open($pdo, ['class' => 'correction', 'src_table' => 'control_ticket_sessions', 'src_id' => $rid, 'opened_at' => $row['at'], 'task_id' => (int) $row['task_id'],
+            'etype' => $type, 'who' => $by, 'title' => mb_substr((string) $row['body'], 0, 200), 'body' => (string) $row['body'], 'source' => 'queue']);
@@ public static function tally(PDO $pdo): array
-        foreach ($pdo->query("SELECT etype, eby, COUNT(*) n, MIN(at) f, MAX(at) l, GROUP_CONCAT(DISTINCT task_id ORDER BY task_id) t FROM control_ticket_sessions WHERE etype <> '' GROUP BY etype, eby")->fetchAll(PDO::FETCH_ASSOC) as $r)
+        foreach ($pdo->query("SELECT etype, who AS eby, COUNT(*) n, MIN(opened_at) f, MAX(opened_at) l, GROUP_CONCAT(DISTINCT task_id ORDER BY task_id) t FROM incident_register WHERE etype <> '' GROUP BY etype, who")->fetchAll(PDO::FETCH_ASSOC) as $r)
```

`audit()`'s `correction_tallies` insert, `$today` count, `reopenIfReturned`'s `etype` query, `untypedCount`, `report()`'s tallies/`LOOKS` queries and `typeExisting`'s `etype`/`eby` reads must follow the same column swap (`control_ticket_sessions.etype` to `incident_register.etype`, `eby` to `who`, `at` to `opened_at`). The daily per-day tally table is dropped by `retire()`; `report()`'s trend instead compares counts as of each of the last two days from `incident_register.opened_at`. That edit touches many lines of `audit()`/`report()`; I give the shape rather than a full diff because the two functions are long and one wrong column silently zeroes the PM's gauge. **Follow-on ticket, patch from the sources above before release.**

Repeats and the rule's landing, in `Corrections::open`:

```diff
@@ private static function open(PDO $pdo, string $type, array $bys): int
-            'done_when' => 'A check or rule in code or rules.json stops this error, named on this ticket with its test; a correction of this type after it is done reopens this ticket.'], self::BY); }
+            'done_when' => 'A check or rule in code or releases/rules-brief.json stops this error, named on this ticket with its test (the rule\'s key for ' . $type . ' appears in releases/rules-brief.json); a register row of this type after it is done reopens this ticket.'], self::BY); }
```

Trips (`ControlIncidents` becomes thin delegates, keeping its signatures so `ControlAlarms` callers need no edit):

```diff
--- a/app/lib/ControlIncidents.php
+++ b/app/lib/ControlIncidents.php
@@ forTrip
-            $st = $pdo->prepare('SELECT id FROM control_incidents WHERE signature = ? ... LIMIT 1');
-            ... INSERT INTO control_incidents ...
+            require_once __DIR__ . '/IncidentRegister.php';
+            $id = IncidentRegister::open($pdo, ['class' => 'trip', 'host' => $host, 'signature' => $sig, 'title' => (string) $a['title'],
+                'evidence' => (string) $a['reading'], 'who' => self::tripId($alarmId) . ' (' . self::warningId($alarmId) . ')'], self::WINDOW_MIN);
             $pdo->prepare('UPDATE control_alarms SET incident_id = ? WHERE id = ?')->execute([$id, $alarmId]);
@@ note / radius / setCause / get / list / trim
-    (bodies reading and writing control_incidents)
+    (bodies call IncidentRegister::note / setCause / get / list; radius() and trim() update and delete on incident_register WHERE class='trip')
@@ memberClosed
-            if (... === 0) { UPDATE control_incidents SET closed_at ... }
+            if (... === 0) IncidentRegister::close($pdo, $id, 'Closed: its last trip closed.');
@@ importHeartbeat
-                $pdo->prepare("INSERT INTO control_incidents (...) VALUES (...,'heartbeat')")
+                $iid = IncidentRegister::open($pdo, ['class' => 'trip', 'opened_at' => $o, 'host' => 'our site', 'signature' => mb_substr('our site|down|' . $hid, 0, 160), 'title' => $title, 'evidence' => (string) ($r['what'] ?? ''), 'source' => 'heartbeat']);
+                $pdo->prepare('UPDATE incident_register SET closed_at = ?, timeline = ? WHERE id = ?')->execute([$c, json_encode($tl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $iid]);
-                $pdo->prepare('UPDATE control_alarms SET incident_id = ? WHERE id = ?')->execute([(int) $pdo->lastInsertId(), $aid]);
+                $pdo->prepare('UPDATE control_alarms SET incident_id = ? WHERE id = ?')->execute([$iid, $aid]);
```

Caveat: `control_alarms.incident_id` currently holds an `control_incidents.id`. Migrated trips get a new register id, so `migrate()` must also remap that column. Add to step 4 below.

Rule breaks (`QueueDispatch`):

```diff
--- a/app/lib/QueueDispatch.php
+++ b/app/lib/QueueDispatch.php
@@ public static function incident(...)
-        $n = function (string $col, string $v) use ($pdo): int { ... FROM control_ticket_sessions WHERE kind = 'incident' AND $col = ? ... };
+        require_once __DIR__ . '/IncidentRegister.php';
+        $n = fn (string $col, string $v): int => IncidentRegister::countFor($pdo, $col === 'rule' ? 'rule' : 'who', $v) + 1;
@@ (end of incident())
-        return self::record($pdo, $id, $by, 'incident', $body, $role, ['rule' => $code, 'who' => $who]);
+        $rid = self::record($pdo, $id, $by, 'incident', $body, $role, ['rule' => $code, 'who' => $who]);   // the thread line stays on the ticket
+        IncidentRegister::open($pdo, ['class' => 'rule_break', 'src_table' => 'control_ticket_sessions', 'src_id' => $rid, 'task_id' => $id, 'rule' => $code, 'who' => $who,
+            'title' => $rule . ': ' . mb_substr($what, 0, 160), 'body' => $body, 'evidence' => $evidence, 'source' => 'queue']);
+        return $rid;
```

`record()`'s own `kind='incident'` branch computes `$rule/$ref` and writes `rule`, `who_ref` on the thread row only. It no longer decides the incident. Direct `record(..., 'incident', ...)` calls (queue.py) bypass the register, so make that branch open it too:

```diff
@@ in record(), after $rid = self::insertRecord(...)
+        if ($kind === 'incident' && $session !== self::BY) { require_once __DIR__ . '/IncidentRegister.php';
+            IncidentRegister::open($pdo, ['class' => 'rule_break', 'src_table' => 'control_ticket_sessions', 'src_id' => $rid, 'task_id' => $id, 'rule' => $rule, 'who' => $ref, 'title' => mb_substr($body, 0, 200), 'body' => $body, 'source' => 'queue']); }
```

`incident()` calls `record()`, so it would double-insert. The `UNIQUE KEY src (src_table, src_id)` plus `INSERT` (not `INSERT IGNORE`) makes the second a caught error returning 0. Keep the register write in `record()` only and delete the `IncidentRegister::open` lines I added to `incident()` above. Final shape: `incident()` writes the body and calls `record()`; `record()` opens the register row.

## 4) Data changes

Order, all safe twice (`CREATE TABLE IF NOT EXISTS`, `INSERT IGNORE` on the unique key, `information_schema` checks in `tableExists`):
1. Release deploys `IncidentRegister` and the call-site diffs. `ensure()` runs on first use.
2. `IncidentRegister::migrate()` backs up (undo table) then copies; run once from the release's migration step. Add: remap `UPDATE control_alarms a JOIN incident_register r ON r.src_table='control_incidents' AND r.src_id=a.incident_id SET a.incident_id = r.id WHERE a.incident_id IS NOT NULL AND a.incident_id < 1000000` guarded by a flag row so it runs once. I cannot see `control_alarms`' schema or a place for the flag, so name that as "not in the sources".
3. After a verified count match, `IncidentRegister::retire()` drops `control_incidents` and `correction_tallies`. `control_ticket_sessions.etype/eby` columns are left (dropping a column is not undoable). Their writers stop.
4. Undo within the window: `IncidentRegister::undo()` removes the migrated copies. Before `retire()` this is complete, because the old rows are untouched. After `retire()` the undo table's snapshots are the only copy of `control_incidents`; keep them (do not drop `incident_register_undo` in this release). Suggest a change to Q19: retention of `incident_register_undo`.

## 5) Tests

- `migrate()` twice: second run returns `[0,0,0]`; counts equal the old stores.
- Every old `control_incidents.id` appears as `src_id` with the same `IR-` number via `number()`.
- Open a trip twice within 15 min with one signature: one row, two timeline lines.
- `QueueDispatch::incident()` once: exactly one register row (no double insert); the thread record exists.
- `Corrections::tag` on a record with no row creates a `correction` row; on one with a row changes its type.
- Two corrections of a type: `audit()` opens one ticket; its Done-when mentions `rules-brief.json`.
- `undo()` before `retire()` leaves the old tables identical; `retire()` refuses with a mismatched count and names its next step.

## 6) Done-when (code
