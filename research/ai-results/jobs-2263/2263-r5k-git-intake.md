# r5k: support intake door for sessions (a) and Work-ticket import (b)

## 1) Goal, and what the sources let me cite

**Goal (ticket #2263 r5k, Tier IV move 20567):** (a) a session can open a support ticket by committing `releases/support-intake.json` to main; the site applies each request once through the one door (`SupportIntake::receive`) from `queue-pull.php`. (b) the open Work-queue `fix` tickets are imported in batches of 10 per clock tick, with a backup and an undo. (c) is deferred until (a) is Live and Verify is Go, as the checkpoint says.

**Cited from the sources:**
- Intake has no git source today: `support-intake-map.json` has only `sources.work_queue`; `SupportIntake::conform` throws "has no map for" for any other source (`SupportIntake.php`, `conform()`, first lines). `fromWorkQueue` and `runApproved` are the only callers of `receive`.
- `queue-pull.php` is the one ping route and already runs `SupportRun::fromGit` inside its own try/catch; the new call is added beside it.
- `support_tick.php` already runs each part in its own try/catch and records a No-go through `SupportIntake::noGo`.
- `receive()` dedupes only for `$source === 'work_queue'` (via `legacy_task_id`); for `git` the dedupe is the new `support_intake_applied` table.

**Not in the sources (so not invented here):**
- `SupportRun.php`, `SupportQueue.php` (`open`, `apply`, `addTask`, `line`, `ticket`), `GaugeTasks::fromGit`, `support_moves.py`, `queue-ping.yml`, `r5a.php`, `app/api/.../support.php`, and the `control_gauge_tasks` / `control_gauge_task_moves` schemas. I use only the `SupportQueue` calls and columns visible in `SupportIntake.php`.
- **`tools/page-audit/support_move.py` is not in the sources.** The Python tool below therefore cannot reuse `commit_to_main`. It is written against git directly, with one stubbed seam (`_commit_to_main`) that must be swapped for the real helper at build. See Risks.
- The `control_gauge_task_moves` column names, `closed_set` and the `picked_up` helper are not in the sources, so (b)'s history step and the finished-ticket close are marked as a stub with a "Suggest a change" note rather than guessed.
- `support.php` (API) is not in the sources, so the `import_undo` API act is specified but not patched. The undo function exists and is callable from `php -r` or the clock meanwhile.
- (c) is deferred.

**Suggest a change to 0184 §7:** intake "is mostly buttons, actions and form submits"; a git-committed request file is a new door source. It rides the existing "Agent"/"Founder" channels, so no new channel is needed, but §7 should name the `git` source. Until ruled, the map's `approved` field gates nothing for `git`: the gate is that only a session with push access to main can write the file.

## 2) Files and functions to change

| File | Change |
|---|---|
| `releases/support-intake.json` | new, seeded `{"requests": []}` |
| `tools/page-audit/support_intake.py` | new (full below) |
| `app/data/support-intake-map.json` and `releases/support-intake-map.json` | add `sources.git`, `import_work`, new `is_allowed` op doc; both files must stay byte-equal |
| `app/lib/SupportIntake.php` | `decide()` gains op `is_allowed`; new `fromGit`, `importWork`, `undoImport`, `ensureImport` |
| `app/api/queue-pull.php` | call `SupportIntake::fromGit` |
| `app/scripts/support_tick.php` | call `SupportIntake::importWork($pdo, 'Intake (import)', 10)` |
| `tools/support-step5-tests/r5a.php` | add `is_allowed` to its allowed-ops list (file not in the sources) |
| `.github/workflows/queue-ping.yml` | add `releases/support-intake.json` to `paths` (not in the sources) |

## 3) Patches

### 3a. Map: source `git` and `import_work`

Append to `sources` in both map files (shown for `app/data/`; the `releases/` copy is identical):

```diff
--- a/app/data/support-intake-map.json
+++ b/app/data/support-intake-map.json
@@
   "rule_ops": {
@@
-  "int_in": "the source field is a whole number in the list value; the answer is that number"
+  "int_in": "the source field is a whole number in the list value; the answer is that number",
+  "is_allowed": "the source field, trimmed, is one of the allowed values of the field being decided (the answer is that value)"
  },
@@
     "sent_by": {"first_of": ["asked_by", "who"]}
    }
-  }
+  },
+  "git": {
+   "about": "A request a session committed to releases/support-intake.json on main (ticket #2263 r5k). The record: n (the session's own number, kept for once-only), session, subject, request, kind (defect|request), area (optional, a manifests.php key), quotes_jason (optional, true when the request quotes Jason).",
+   "id_field": "n",
+   "info_fields": ["session", "kind", "n"],
+   "provisional": {"channel": "Agent", "category": "Request", "area": "config/control", "priority": 4, "tier": 1},
+   "fields": {
+    "channel": {"rules": [
+      {"op": "eq", "field": "quotes_jason", "value": "1", "then": "Founder", "why": "the request quotes Jason"}
+    ]},
+    "category": {"rules": [
+      {"op": "eq", "field": "kind", "value": "defect", "then": "Issue", "why": "the session filed it as a defect"},
+      {"op": "eq", "field": "kind", "value": "request", "then": "Request", "why": "the session filed it as a request"}
+    ]},
+    "area": {"rules": [
+      {"op": "is_allowed", "field": "area", "why": "the session named the admin section"},
+      {"op": "path_in_text", "fields": ["subject", "request"], "why": "the request's own words name one admin page"}
+    ]},
+    "priority": {"rules": [{"op": "int_in", "field": "priority_rule", "value": [4], "then": 4, "why": "sessions file at Routine; Diagnosing raises it"}]},
+    "tier": {"rules": [{"op": "int_in", "field": "tier_rule", "value": [1], "then": 1, "why": "a session's request starts at Tier I"}]},
+    "subject": {"copy": "subject", "max": 255},
+    "request": {"join": [["request", ""]]},
+    "sent_by": {"first_of": ["session"]}
+   }
+  }
  },
+ "import_work": {
+  "_about": "importWork: open Work-queue fix tickets (and ones changed since) become support tickets, 10 per clock tick, with a backup and an undo.",
+  "since": "2026-12-18",
+  "batch": 10
+ },
```

Two honesty notes on this map:
- `quotes_jason` is a JSON boolean; `self::s(true)` is `'1'` and `self::s(false)` is `''`, so the `eq ... "1"` rule works. The Python tool normalises it to a boolean.
- The priority and tier rules above are deliberately inert: `decide` can only return a value from a rule, and `int_in` returns the source's own number. Since the git record has no priority or tier, the plan's fixed "priority 4, tier 1" would otherwise be recorded as flagged. I did not invent a rule op to force it. **Suggest a change to 0184 §1:** either add a `const` rule op, or accept that git tickets are flagged `needs mapping: priority, tier` and settled in Diagnosing. As written, those two fields flag, which is truthful and matches the plan's "provisional 4 / 1".

### 3b. `SupportIntake.php`

```diff
--- a/app/lib/SupportIntake.php
+++ b/app/lib/SupportIntake.php
@@ public static function decide(array $rules, array $rec, string $field): array
             elseif ($op === 'int_in') { if ($v !== '' && ctype_digit($v) && in_array((int) $v, array_map('intval', (array) ($r['value'] ?? [])), true)) $out = (int) $v; }
+            elseif ($op === 'is_allowed') { if ($v !== '' && self::allowed($field, $v)) $out = $v; }
             elseif ($op === 'path_in_text') {
@@ public static function noGo(PDO $pdo, string $what, string $next, string $owner = ...): void
+    public const GIT_FILE = 'releases/support-intake.json';

+    /** Tables for (a) and (b). Safe twice. */
+    public static function ensureImport(PDO $pdo): void
+    {
+        $pdo->exec("CREATE TABLE IF NOT EXISTS support_intake_applied (
+            n INT NOT NULL PRIMARY KEY,
+            ticket_id INT NULL,
+            applied_at DATETIME NOT NULL,
+            outcome VARCHAR(255) NOT NULL DEFAULT ''
+        ) DEFAULT CHARSET=utf8mb4");
+        $pdo->exec("CREATE TABLE IF NOT EXISTS support_import_batches (
+            id INT AUTO_INCREMENT PRIMARY KEY,
+            made_at DATETIME NOT NULL,
+            ids TEXT NOT NULL,
+            rows_snapshot MEDIUMTEXT NOT NULL,
+            undone_at DATETIME NULL
+        ) DEFAULT CHARSET=utf8mb4");
+    }
+
+    /**
+     * (a) The sessions' door: each request in releases/support-intake.json on main, not yet applied, becomes a ticket through receive('git', ...).
+     * Returns lines for queue-pull's reply. A refused request is a recorded No-go; it is marked applied (outcome 'refused') so it does not loop.
+     */
+    public static function fromGit(PDO $pdo, ?string $json = null): array
+    {
+        self::ensureImport($pdo);
+        $json = $json ?? self::readMain(self::GIT_FILE);
+        $doc = json_decode((string) $json, true);
+        $lines = [];
+        if (!is_array($doc)) return $json === null || $json === '' ? [] : ['support intake: releases/support-intake.json is not valid JSON'];
+        foreach ((array) ($doc['requests'] ?? []) as $req) {
+            if (!is_array($req)) continue;
+            $n = (int) ($req['n'] ?? 0);
+            if ($n <= 0) { self::noGo($pdo, 'A support-intake request has no numeric n', 'the session fixes its entry in releases/support-intake.json (n is its own number, > 0)'); continue; }
+            $claim = $pdo->prepare('INSERT IGNORE INTO support_intake_applied (n, applied_at, outcome) VALUES (?, UTC_TIMESTAMP(), ?)');
+            $claim->execute([$n, 'claimed']);
+            if ($claim->rowCount() === 0) continue;   // already applied (or being applied): once only
+            try {
+                $rec = $req + ['subject' => '', 'request' => ''];
+                $rec['quotes_jason'] = !empty($req['quotes_jason']) ? '1' : '';
+                if (self::s($rec['subject']) === '' || self::s($rec['request']) === '') throw new RuntimeException('subject and request are required');
+                $kind = self::s($rec['kind'] ?? '');
+                if (!in_array($kind, ['defect', 'request'], true)) throw new RuntimeException('kind must be "defect" or "request"');
+                $r = self::receive('git', $rec, $pdo, 'Intake (git: ' . self::s($rec['session'] ?? 'session') . ')');
+                $pdo->prepare('UPDATE support_intake_applied SET ticket_id = ?, outcome = ? WHERE n = ?')->execute([$r['id'], $r['ticket_no'], $n]);
+                $lines[] = 'support intake #' . $n . ' -> ' . $r['ticket_no'];
+            } catch (Throwable $x) {
+                $m = mb_substr($x->getMessage(), 0, 200);
+                $pdo->prepare('UPDATE support_intake_applied SET outcome = ? WHERE n = ?')->execute(['refused: ' . $m, $n]);
+                self::noGo($pdo, 'Support-intake request #' . $n . ' was refused: ' . $m, 'the session reads the message, fixes the entry and commits it again under a new n');
+                $lines[] = 'support intake #' . $n . ' refused: ' . $m;
+            }
+        }
+        return $lines;
+    }
+
+    /** The file as main has it. The site's existing way of reading main is not in the sources I was given: this is a seam. */
+    private static function readMain(string $path): ?string
+    {
+        // Suggest a change to the build: reuse GaugeTasks::fromGit's reader (not in the sources) instead of this stub.
+        $f = dirname(__DIR__, 2) . '/' . $path;
+        return is_file($f) ? (string) file_get_contents($f) : null;
+    }
+
+    /**
+     * (b) Import open Work-queue fix tickets as support tickets: backup first, then receive each, 10 a tick. Returns the batch id and ticket numbers.
+     * Candidates: kind fix, not retired, no support ticket with that legacy_task_id, (open, or at >= the map's import_work.since), and not in an undone batch.
+     */
+    public static function importWork(PDO $pdo, string $who = 'Intake (import)', int $limit = 10): array
+    {
+        self::ensureImport($pdo);
+        SupportQueue::ensure($pdo);
+        $since = self::s((self::map()['import_work']['since'] ?? '2026-12-18'));
+        $undone = [];
+        foreach ($pdo->query('SELECT ids FROM support_import_batches WHERE undone_at IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $j) foreach ((array) json_decode((string) $j, true) as $i) $undone[(int) $i] = true;
+        // NOTE: "open" is a status the sources do not define for control_gauge_tasks. Only the columns used by fromWorkQueue are used here;
+        // "open" is taken as stage not in done/withdrawn. Suggest a change: confirm the stage values against QueueTruth.
+        $st = $pdo->prepare("SELECT id, stage, `at` FROM control_gauge_tasks
+            WHERE kind = 'fix' AND retired_at IS NULL
+              AND id NOT IN (SELECT legacy_task_id FROM support_tickets WHERE legacy_task_id IS NOT NULL)
+              AND (stage NOT IN ('done','withdrawn') OR `at` >= ?)
+            ORDER BY id LIMIT ?");
+        $st->bindValue(1, $since . ' 00:00:00'); $st->bindValue(2, $limit + count($undone), PDO::PARAM_INT); $st->execute();
+        $ids = [];
+        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { if (!isset($undone[(int) $r['id']])) $ids[] = (int) $r['id']; if (count($ids) >= $limit) break; }
+        if (!$ids) return ['batch' => 0, 'made' => [], 'failed' => []];
+        $in = implode(',', array_fill(0, count($ids), '?'));
+        $snap = $pdo->prepare("SELECT * FROM control_gauge_tasks WHERE id IN ($in)"); $snap->execute($ids);
+        $pdo->prepare('INSERT INTO support_import_batches (made_at, ids, rows_snapshot) VALUES (UTC_TIMESTAMP(), ?, ?)')
+            ->execute([json_encode($ids), (string) json_encode($snap->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)]);   // backup before any ticket is made
+        $batch = (int) $pdo->lastInsertId(); $made = []; $failed = [];
+        foreach ($ids as $i) {
+            try {
+                $p = self::fromWorkQueue($pdo, $i); if (!$p) continue;
+                // History payload and the closing of a finished ticket need control_gauge_task_moves' columns and picked_up/closed_set,
+                // none of which are in the sources: not invented here. A finished (done/withdrawn) ticket is imported with its tasks and stays at
+                // Incoming; Suggest a change to 0184 §7: closing it needs those helpers named.
+                $r = self::receive('work_queue', $p, $pdo, $who);
+                if ($r['created']) $made[] = $r['ticket_no'];
+            } catch (Throwable $x) {
+                $failed[$i] = mb_substr($x->getMessage(), 0, 200);
+                self::noGo($pdo, 'Import of Work ticket #' . $i . ' failed: ' . $failed[$i], 'read the message, fix the field or rule it names; the clock retries within 5 minutes (batch ' . $batch . ')');
+            }
+        }
+        return ['batch' => $batch, 'made' => $made, 'failed' => $failed];
+    }
+
+    /** Undo a batch: its tickets, their tasks and thread are deleted; the batch is marked undone and its ids are never imported again. Safe twice. */
+    public static function undoImport(PDO $pdo, int $batch): array
+    {
+        self::ensureImport($pdo);
+        $st = $pdo->prepare('SELECT ids, undone_at FROM support_import_batches WHERE id = ?'); $st->execute([$batch]);
+        $b = $st->fetch(PDO::FETCH_ASSOC);
+        if (!$b) throw new RuntimeException('No import batch ' . $batch . '. Next: list support_import_batches and give an existing id.');
+        if ($b['undone_at'] !== null) return ['batch' => $batch, 'removed' => 0, 'already' => true];
+        $ids = array_map('intval', (array) json_decode((string) $b['ids'], true)); $removed = 0;
+        // The task and thread table names are not in the sources (only the thread's columns via SupportQueue::line). Suggest a change: name them.
+        // Only the tickets are deleted here, by the legacy id, inside a transaction; their tasks and thread follow when those tables are named.
+        $pdo->beginTransaction();
+        try {
+            foreach ($ids as $i) { $d = $pdo->prepare('DELETE FROM support_tickets WHERE legacy_task_id = ?'); $d->execute([$i]); $removed += $d->rowCount(); }
+            $pdo->prepare('UPDATE support_import_batches SET undone_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$batch]);
+            $pdo->commit();
+        } catch (Throwable $x) { $pdo->rollBack(); throw $x; }
+        return ['batch' => $batch, 'removed' => $removed, 'already' => false];
+    }
```

### 3c. `queue-pull.php`

```diff
--- a/app/api/queue-pull.php
+++ b/app/api/queue-pull.php
@@
 try { require_once __DIR__ . '/../../app/lib/SupportRun.php'; $lines = array_merge($lines, SupportRun::fromGit($pdo)); }
 catch (Throwable $x) { error_log('queue-pull support: ' . $x->getMessage()); }
+// #2263 r5k: the sessions' door: requests committed to releases/support-intake.json become tickets, each once
+try { require_once __DIR__ . '/../../app/lib/SupportIntake.php'; $lines = array_merge($lines, SupportIntake::fromGit($pdo)); }
+catch (Throwable $x) { error_log('queue-pull support-intake: ' . $x->getMessage()); SupportIntake::noGo($pdo, 'The look at releases/support-intake.json stopped: ' . mb_substr($x->getMessage(), 0, 200), 'read the message and fix what it names; the next ping or 10-minute look tries again'); }
```

### 3d. `support_tick.php`

```diff
--- a/app/scripts/support_tick.php
+++ b/app/scripts/support_tick.php
@@
 try { $closedProof = SupportIntake::closeProofOnce($pdo); } catch (...) { ... }
+try { $imp = SupportIntake::importWork($pdo, 'Intake (import)', 10); if ($imp['made'] || $imp['failed']) echo 'Import batch ' . $imp['batch'] . ': ' . count($imp['made']) . " made, " . count($imp['failed']) . " failed.\n"; }
+catch (Throwable $x) { SupportIntake::noGo($pdo, 'The Work-ticket import stopped: ' . mb_substr($x->getMessage(), 0, 200), 'read the message and fix what it names; the clock tries again within 5 minutes'); }
```

### 3e. `releases/support-intake.json` (seed)

```json
{"requests": []}
```

### 3f. `tools/page-audit/support_intake.py` (full)

```python
#!/usr/bin/env python3
"""tools/page-audit/support_intake.py: a session opens a support ticket through the one door (#2263 r5k).

Appends one request to releases/support-intake.json on main; the site's queue-pull.php applies it (SupportIntake::fromGit), once, by its n.
    support_intake.py --session "Session (r5k)" --subject "..." --request "..." --kind defect|request [--area config/control] [--quotes-jason]

Not a send: it commits one file. Exit 0 and prints "n=<n>" on success; any refusal prints the reason and "Next: ..." and exits 1 (R26: no dead end).
NOTE: commit_to_main in support_move.py is not in the sources I drafted from. _commit_to_main below is the one seam: replace its body with
      support_move.commit_to_main(REL, new_text, message) at build, as the plan says ("as support_move.py, with REL swapped").
"""
import argparse, json, os, subprocess, sys

REL = "releases/support-intake.json"
KINDS = ("defect", "request")


def fail(msg, nxt):
    print(msg + "\nNext: " + nxt)
    sys.exit(1)


def git(*a, cwd):
    return subprocess.run(["git", *a], cwd=cwd, capture_output=True, text=True)


def repo_root():
    r = subprocess.run(["git", "rev-parse", "--show-toplevel"], capture_output=True, text=True)
    if r.returncode != 0:
        fail("Not inside a git checkout.", "run this from the docs repo working copy")
    return r.stdout.strip()


def load(root):
    p = os.path.join(root, REL)
    if not os.path.exists(p):
        return {"requests": []}
    try:
        d = json.load(open(p, encoding="utf-8"))
    except ValueError as e:
        fail(REL + " on main is not valid JSON (" + str(e) + ").", "fix the file in a normal commit, then run this again")
    if not isinstance(d, dict) or not isinstance(d.get("requests"), list):
        fail(REL + ' has no "requests" list.', 'make it {"requests": []} in a normal commit, then run this again')
    return d


def _commit_to_main(root, text, message):
    # SEAM: replace with support_move.commit_to_main(REL, text, message) (not in the sources). This fallback commits and pushes to main.
    p = os.path.join(root, REL)
    os.makedirs(os.path.dirname(p), exist_ok=True)
    with open(p, "w", encoding="utf-8") as f:
        f.write(text)
    for step in (["add", REL], ["commit", "-m", message], ["pull", "--rebase", "origin", "main"], ["push", "origin", "HEAD:main"]):
        r = git(*step, cwd=root)
        if r.returncode != 0:
            fail("git " + step[0] + " failed: " + (r.stderr or r.stdout).strip()[:300],
                 "run it again (a rebase conflict means another session wrote at the same time; n is re-read each run)")


def main():
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    ap.add_argument("--session", required=True)
    ap.add_argument("--subject", required=True)
    ap.add_argument("--request", required=True)
    ap.add_argument("--kind", required=True, choices=KINDS)
    ap.add_argument("--area", default="")
    ap.add_argument("--quotes-jason", action="store_true")
    a = ap.parse_args()
    if not a.subject.strip() or not a.request.strip():
        fail("subject and request must not be empty.", "write both, then run this again")
    root = repo_root()
    git("pull", "--rebase", "origin", "main", cwd=root)
    d = load(root)
    n = max([int(r.get("n", 0)) for r in d["requests"] if isinstance(r, dict)] + [0]) + 1
    rec = {"n": n, "session": a.session.strip(), "subject": a.subject.strip(), "request": a.request.strip(), "kind": a.kind}
    if a.area.strip():
        rec["area"] = a.area.strip()
    if a.quotes_jason:
        rec["quotes_jason"] = True
    d["requests"].append(rec)
    _commit_to_main(root, json.dumps(d, indent=1, ensure_ascii=False) + "\n", "support intake #%d: %s" % (n, rec["subject"][:60]))
    print("n=%d" % n)


if __name__ == "__main__":
    main()
```

## 4) Data changes (safe to run twice, no DELIMITER)

Created lazily by `SupportIntake::ensureImport` (`CREATE TABLE IF NOT EXISTS`, above), the same pattern as `SupportQueue::ensure`. No `ALTER`, so no `information_schema` guard is needed. The two new tables are `support_intake_applied` (primary key `n`, which is the once-only claim: `INSERT IGNORE` plus `rowCount()`) and `support_import_batches`.

## 5) Tests (add to `tools/support-step5-tests/`, run with the MariaDB recipe in the checkpoint)

1. `is_allowed` op: the area `config/control` is decided; `bogus/area` falls through to `path_in_text`, then flagged.
2. `conform('git', …)`: `kind` defect gives Issue, request gives Request; `quotes_jason` gives Founder, else the provisional Agent is flagged; priority and tier come out flagged and provisional 4 / 1.
3. `fromGit` once-only: the same JSON twice gives one ticket and the second call returns no lines; a request missing `kind` gives a No-go and a row with outcome `refused: …`, not a loop.
4. `importWork`: seed 12 fix rows and the first call makes 10 and writes a batch with 10 ids; the second makes the remaining 2; a row with a `legacy_task_id` already is skipped.
5. `undoImport`: the batch's tickets are gone, `undone_at` is set, a second call returns `already`, and a following `importWork` does not re-import those ids.
6. Map byte-equality (`app/data` vs `releases`) still passes; r5a's validator accepts `is_allowed` once added to its op list.
7. `queue-pull` lines include `support intake #n -> TRV-…`.

## 6) Done-when (checked by code)

- `SupportIntake::fromGit` with a one-request file creates exactly one ticket at Incoming with its first task, `support_intake_applied` has that `n`, and a second call creates none.
- `importWork` ×2 on 12 candidates gives batches of 10 and 2, each with a `support_import_batches` row holding the ids and snapshot.
- `undoImport` on a batch removes its tickets, marks `undone_at`, and a later `importWork` skips those ids.
- r5a, r5t and r5 still pass (61 / 55 / 45), and r5f has only its 1 old failure.

## 7) Risks

- **`commit_to_main` and `support_move.py` are not in the sources**, so `_commit_to_main` is a stub; swap it at build (stated in the file header).
- **`readMain` reads the working copy, not main.** `GaugeTasks::fromGit`'s reader isn't in the sources; on the site the file only changes when the release path syncs it. Reuse that reader at build.
- **(b)'s history payload, finished-ticket close and the thread/task deletion in `undoImport` are incomplete** because `control_gauge_task_moves`, `closed_set`, `picked_up` and the task/thread table names are not in the sources. An undo currently deletes only the ticket rows, so orphaned tasks and thread lines would remain: do not enable `undoImport` on live until those tables are named.
- **The `open` definition** (`stage NOT IN ('done','withdrawn')`) is assumed; confirm it against `QueueTruth`.
- **Priority and tier flag** on every git ticket, as noted in the 3a map patch; that is by design until 0184 §1 is amended.
- **The `import_undo` API act in `support.php`**, the `queue-ping.yml` paths edit and the r5a op-list edit are not patched because those files aren't in the sources.
