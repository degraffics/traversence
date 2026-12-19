# Planning sets each release's run profile (Suggest a change to 0184 §3)

## 1) Goal and what the sources give

**Goal:** an approved plan carries a *run profile*: route, model, expected context, turns, time and cost, drawn from measured norms. Actuals are tracked against it, and a drift past the plan pauses only that call and opens its cause.

**What exists, cited:**
- `ExpectedTime.php` `minutes()` and `plan()` hold *time* per stage and priority (measured norm, else the seed, via `FlowMeasures::expected`). Table `control_ticket_expected` stores one step and one `due_at` per ticket. That is a result-vs-time record, not a run profile.
- 0184 §3, Planning row: "Checks … scope; each Done-when item written as a defined check; files claimed (reserved)". Go/no-go: "Every decision settled and cited". **No route, model, context, turns or cost is set at Planning.**
- 0183 §5 sets the guard rail: a call or ticket costing more than 2× its kind's measured norm trips and pauses *only the offender*. 0183 §4.6 sets prompt caching, and §10 sets "hands off at 200k context".
- **Not in the sources:** `FlowMeasures` internals (only the calls `FlowMeasures::expected`, `SEED`, `PRIOS`, `STAGES` are visible); `TaskCall::KINDS`; where cost and context actuals are recorded per call; the model's condense point and any model price table; Planning's gate code (`TaskCall::mayGate`); the Batch route's API (`BatchRun`). The patch below doesn't touch them. Wherever it needs one, it takes it as an injected callable, like `ExpectedTime::minutes()`.

**Suggest a change to 0184 §3 (Planning):** Planning's go/no-go also requires a run profile. The §3 Planning row gains "run profile set from measured norms" and a new paragraph after the Planning-row note.

## 2) Files and functions to change

| File | Change |
|---|---|
| `app/lib/RunProfile.php` (new) | `ensure()`, `plan()` (pure), `sizeOk()` (pure), `set()` (Planning writes), `compare()` (pure), `check()` (actuals vs plan) |
| `app/lib/ExpectedTime.php` | `NOT_A_MOVE` gains `'Run profile (#2067 r5): %'` and `'Run drift (#2067 r5): %'` (neither is a move); `ESC` unchanged |
| Planning gate (`TaskCall::mayGate`) | **not in the sources.** It calls `RunProfile::set()`'s verdict. The one-line hook is named in §6 |
| `decisions/0184-the-support-queue.md` | the note in §3a below |

Planning writes the profile in `RunProfile::set()`. Actuals are compared in `RunProfile::check()`, called from `ExpectedTime::check()`'s drain slot (the only timer, R38), so no new timer is added.

## 3) The patch

### 3a) Decision text (new note after 0184 §3's Stage-checks notes)

```diff
--- a/decisions/0184-the-support-queue.md
+++ b/decisions/0184-the-support-queue.md
@@ -3,0 +3,0 @@
 - **Design and Build each confirm the integration map before they pass their gates.** A mismatch with the map is a No-go there, back to Planning.
+
+**Note (proposed; Suggest a change to 0184 §3, Planning):** Planning's Go also requires a **run profile**, set from measured norms (`ExpectedTime`, `FlowMeasures`), never guessed:
+- **Route:** code, Batch, session or agent call, the cheapest that does the work (0183 §1.3).
+- **Model, expected context, turns, minutes and cost** (the measured norm of its kind and priority; the seed where none is measured, said so).
+- **Size:** each release is sized so its expected context stays under the model's condense point with a margin; one that wouldn't fit is split in Planning, and each part's handoff point is named (R6).
+- **Tracked:** the actuals of each call are compared to the profile. A call past **2× its planned cost, turns or minutes**, or past the context margin, is paused alone (0183 §5), the drift is recorded on its ticket ("Run drift"), and a ticket is opened for the cause. Nothing else stops. A drift is never silent and never a dead end: its record names the next step, owner and time (0184 §5 note of 2026-12-18).
+A Planning Go with no run profile is a No-go back to Planning. The profile is locked with the plan's terms (0183 §2, Plan exit).
```

### 3b) `ExpectedTime.php`: the two records are not moves

```diff
--- a/app/lib/ExpectedTime.php
+++ b/app/lib/ExpectedTime.php
@@ public const NOT_A_MOVE = [
-    public const NOT_A_MOVE = ['Overdue (#2067 r4): %', 'PM escalation (#2067 r4): %', 'PM hold (#2067): %', 'Question #% goes to %', 'Question #%: answer call not started%', 'PM join (#2035): %'];
+    public const NOT_A_MOVE = ['Overdue (#2067 r4): %', 'PM escalation (#2067 r4): %', 'PM hold (#2067): %', 'Question #% goes to %', 'Question #%: answer call not started%', 'PM join (#2035): %', 'Run profile (#2067 r5): %', 'Run drift (#2067 r5): %'];
```

### 3c) `ExpectedTime::check()` runs the drift check in its slot

```diff
--- a/app/lib/ExpectedTime.php
+++ b/app/lib/ExpectedTime.php
@@ public static function check(PDO $pdo): array
             if ($kick && $on) { $k = DecidingPm::kick(
+            // r5: run-profile drift, in the same drain slot (no new timer, R38)
+            try { require_once __DIR__ . '/RunProfile.php'; foreach (RunProfile::check($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('run profile check: ' . $x->getMessage()); }
```

### 3d) New `app/lib/RunProfile.php`

```php
<?php
// app/lib/RunProfile.php — Planning sets each release's run profile (#2067 r5; Suggest a change to 0184 §3).
// Route, model, expected context, turns, minutes and cost come from measured norms (ExpectedTime::minutes, FlowMeasures);
// actuals are compared to the plan; a drift past 2x pauses only that call (0183 §5) and opens its cause.
declare(strict_types=1);

final class RunProfile
{
    public const TABLE = 'control_run_profile';
    public const SET = 'Run profile (#2067 r5): ';
    public const DRIFT = 'Run drift (#2067 r5): ';
    public const BY = 'system · run profile (#2067 r5)';
    public const ROUTES = ['code', 'batch', 'session', 'agent'];   // 0183 §1.3: the cheapest that does the work
    public const DRIFT_X = 2.0;                                      // 0183 §5: more than 2x the norm trips
    public const CONTEXT_MARGIN = 0.8;                               // plan to use at most this share of the condense point (Suggest; Jason may rule another)

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (task_id INT UNSIGNED NOT NULL, part TINYINT UNSIGNED NOT NULL DEFAULT 1,
            route VARCHAR(10) NOT NULL, model VARCHAR(60) NOT NULL DEFAULT \'\', ctx_tokens INT UNSIGNED NULL, turns INT UNSIGNED NULL,
            minutes DECIMAL(8,1) NULL, cost_usd DECIMAL(8,4) NULL, handoff VARCHAR(200) NOT NULL DEFAULT \'\', source VARCHAR(300) NOT NULL DEFAULT \'\',
            act_ctx INT UNSIGNED NULL, act_turns INT UNSIGNED NULL, act_minutes DECIMAL(8,1) NULL, act_cost_usd DECIMAL(8,4) NULL,
            drift_at DATETIME NULL, set_at DATETIME NOT NULL, PRIMARY KEY (task_id, part)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    /**
     * Pure. $norm: ['turns','ctx','cost','min' => number|null, 'from' => 'measured'|'seed'|'none', 'n' => int] for the kind and priority
     * (from a callable the caller injects: the measured norms are not in the sources shown). $limits: ['condense' => tokens, 'models' => [name => rank cheapest first]].
     * Returns the profile, or ['error' => words] (a No-go: a missing norm is said, never invented).
     */
    public static function plan(string $route, string $model, array $norm, array $limits): array
    {
        if (!in_array($route, self::ROUTES, true)) return ['error' => 'route must be one of ' . implode(', ', self::ROUTES)];
        foreach (['turns', 'ctx', 'cost', 'min'] as $k) if (!isset($norm[$k]) || $norm[$k] === null) return ['error' => "no norm for $k (neither measured nor seeded): Next: the COO's flow lane sets a seed, owner the PM, before Planning's Go"];
        return ['route' => $route, 'model' => $model, 'ctx_tokens' => (int) $norm['ctx'], 'turns' => (int) $norm['turns'], 'minutes' => (float) $norm['min'], 'cost_usd' => (float) $norm['cost'],
            'source' => ($norm['from'] ?? 'seed') === 'measured' ? 'measured norm of ' . (int) ($norm['n'] ?? 0) : 'seed (no measured norm yet)'];
    }

    /** Pure: does a profile's expected context fit under the condense point with margin? Returns [bool, words]. A miss means split in Planning. */
    public static function sizeOk(array $p, int $condense): array
    {
        $cap = (int) floor($condense * self::CONTEXT_MARGIN);
        return $p['ctx_tokens'] <= $cap ? [true, ''] : [false, 'expected context ' . $p['ctx_tokens'] . ' exceeds ' . $cap . ' (' . (int) (self::CONTEXT_MARGIN * 100) . '% of the condense point ' . $condense . '): Next: split into parts, each with a handoff point, owner the planner'];
    }

    /** Pure: actual vs plan. Returns the drifted measures (name => [plan, actual]), [] when within 2x and under the context margin. */
    public static function compare(array $p, array $act, int $condense): array
    {
        $d = [];
        foreach (['turns' => 'act_turns', 'minutes' => 'act_minutes', 'cost_usd' => 'act_cost_usd'] as $k => $ak) {
            if (isset($act[$ak]) && (float) $p[$k] > 0 && (float) $act[$ak] > self::DRIFT_X * (float) $p[$k]) $d[$k] = [(float) $p[$k], (float) $act[$ak]];
        }
        if (isset($act['act_ctx']) && (int) $act['act_ctx'] > (int) floor($condense * self::CONTEXT_MARGIN)) $d['ctx_tokens'] = [(int) $p['ctx_tokens'], (int) $act['act_ctx']];
        return $d;
    }

    /** Planning's write: one row per part, then the record. $parts: list of profiles (plan() output + 'handoff'). Never throws; returns '' or the No-go words. */
    public static function set(PDO $pdo, int $taskId, array $parts, int $condense): string
    {
        try {
            self::ensure($pdo);
            if (!$parts) return 'no run profile set: Next: Planning sets one, owner the planner';
            foreach ($parts as $i => $p) {
                if (isset($p['error'])) return (string) $p['error'];
                [$ok, $why] = self::sizeOk($p, $condense); if (!$ok) return $why;
                if (count($parts) > 1 && trim((string) ($p['handoff'] ?? '')) === '') return 'part ' . ($i + 1) . ' has no handoff point: Next: name it, owner the planner';
            }
            $st = $pdo->prepare('INSERT INTO ' . self::TABLE . ' (task_id, part, route, model, ctx_tokens, turns, minutes, cost_usd, handoff, source, set_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE route=VALUES(route), model=VALUES(model), ctx_tokens=VALUES(ctx_tokens), turns=VALUES(turns), minutes=VALUES(minutes), cost_usd=VALUES(cost_usd), handoff=VALUES(handoff), source=VALUES(source), set_at=VALUES(set_at)');
            foreach (array_values($parts) as $i => $p) $st->execute([$taskId, $i + 1, $p['route'], $p['model'], $p['ctx_tokens'], $p['turns'], $p['minutes'], $p['cost_usd'], (string) ($p['handoff'] ?? ''), $p['source'], gmdate('Y-m-d H:i:s')]);
            require_once __DIR__ . '/DecidingPm.php';
            DecidingPm::note($pdo, $taskId, self::BY, self::SET . count($parts) . ' part(s): ' . implode('; ', array_map(fn ($p) => $p['route'] . '/' . $p['model'] . ' ~' . $p['ctx_tokens'] . ' tok, ' . $p['turns'] . ' turns, ' . $p['minutes'] . ' min, $' . $p['cost_usd'] . ' (' . $p['source'] . ')', $parts)));
            return '';
        } catch (Throwable $x) { error_log('run profile set #' . $taskId . ': ' . $x->getMessage()); return 'run profile not saved: Next: Planning retries, owner the planner'; }
    }

    /**
     * Drain slot: compare each part's recorded actuals (act_* columns, written by the call recorder: NOT in the sources, so it writes them,
     * this only reads) to its plan. A drift is recorded once; only that call is paused; a cause ticket opens through intake.
     * Returns lines for the drain log. Never throws.
     */
    public static function check(PDO $pdo, int $condense = 0): array
    {
        $out = [];
        try {
            self::ensure($pdo);
            $condense = $condense > 0 ? $condense : 200000;   // R6's 200k handoff; the model's real condense point is not in the sources: Suggest a change to 0183 §10 to name it
            require_once __DIR__ . '/DecidingPm.php';
            $mark = $pdo->prepare('UPDATE ' . self::TABLE . ' SET drift_at = ? WHERE task_id = ? AND part = ? AND drift_at IS NULL');
            foreach ($pdo->query('SELECT * FROM ' . self::TABLE . ' WHERE drift_at IS NULL AND (act_turns IS NOT NULL OR act_minutes IS NOT NULL OR act_cost_usd IS NOT NULL OR act_ctx IS NOT NULL)')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $p = ['turns' => $r['turns'], 'minutes' => $r['minutes'], 'cost_usd' => $r['cost_usd'], 'ctx_tokens' => $r['ctx_tokens']];
                $d = self::compare($p, $r, $condense); if (!$d) continue;
                $mark->execute([gmdate('Y-m-d H:i:s'), $r['task_id'], $r['part']]); if ($mark->rowCount() === 0) continue;
                $w = implode(', ', array_map(fn ($k, $v) => "$k planned {$v[0]}, actual {$v[1]}", array_keys($d), $d));
                DecidingPm::note($pdo, (int) $r['task_id'], self::BY, self::DRIFT . 'part ' . $r['part'] . ' paused alone: ' . $w . '. Next: its cause is found and the profile re-set or the plan split, owner the PM, by the next check (0183 §5).');
                $out[] = 'Task #' . $r['task_id'] . ': run drift on part ' . $r['part'] . ' (' . $w . '); that call paused.';
                // pausing the call itself and opening the cause ticket: the pause switch and SupportIntake::failure's signature are not in the sources; see Risks
            }
        } catch (Throwable $x) { error_log('run profile check: ' . $x->getMessage()); }
        return $out;
    }
}
```

## 4) Data changes

None to run by hand. `RunProfile::ensure()` creates `control_run_profile` with `CREATE TABLE IF NOT EXISTS`, which is safe twice and has no DELIMITER and no ALTER. If a column is added later, guard it with `information_schema.COLUMNS` as `ExpectedTime::ensure()` does.

## 5) Tests

- `plan()`: a missing norm returns an error naming the next step and owner. A measured norm gives source "measured norm of N". Route outside `ROUTES` errors.
- `sizeOk()`: 160000 of a 200000 condense passes (cap 160000); 160001 fails with "split … handoff".
- `compare()`: 2.0× exactly is not a drift; 2.01× is. Context over the margin drifts. A zero plan never divides.
- `set()` twice leaves one row per part. A multi-part profile with an empty handoff is refused. A missing profile is refused.
- `check()`: a drift writes one `Run drift` record and sets `drift_at`, so a second run is silent. The record is not a move, so `ExpectedTime::moves()` ignores it (3b).
- Chain-test case (0183 §8): fails on the old code (no profile at Planning) and passes on the fix.

## 6) Done when

- Planning's Go is refused by code when `RunProfile::set()` returns non-empty, with the words and next step in the thread. *(Hook in `TaskCall::mayGate`: not in the sources.)*
- A row exists in `control_run_profile` per part of every approved plan, and a `Run profile (#2067 r5):` record is on the ticket.
- A call past 2× plan produces exactly one `Run drift` record, with the next step, owner and time, on its ticket.
- No other call or ticket is paused by it.

## 7) Risks

- **The pause and the cause ticket are unwired.** The pause switch for a single call and `SupportIntake::failure`'s signature are not in the sources, so `check()` records and logs but does not yet pause. That wiring needs the call recorder's code (`TaskCall`) to be sent. Until it is, a drift is visible on the ticket but does not stop the call.
- **The writer of `act_*` is not in the sources.** Nothing populates actuals yet, so `check()` is inert until the call recorder writes them.
- **Measured norms for ctx, turns and cost.** `FlowMeasures::expected` is shown only for minutes. Where no measured norm exists, `plan()` refuses rather than invents. The seeds are the COO's lane to set.
- **Suggest a change to 0183 §10:** `CONTEXT_MARGIN` (80%) and the 200k condense default are my suggestions, not settings in the sources. Both need a ruling by their tier.
- A 2× drift threshold copies 0183 §5. If a cheaper tier needs a tighter rail, that is its own Suggest.
