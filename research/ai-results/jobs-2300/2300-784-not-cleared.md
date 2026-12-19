# Diagnosis: why #784 stayed paused after #811

## 1. Cause (cited to the sources)

The re-check never runs on #784, because `recheckPaused` refuses it on its first line.

**The gate (Releases-excerpt.php.txt, `recheckPaused`):**
```php
$last = self::lastWord($r);
if ($r['state'] !== 'live' || !$r['paused'] || !preg_match('/^A check (on live )?failed/', $last)) return '';
```

**What #784's last log entry says (release-784.json, final `log` item):**
> "A check on live failed: Pages answer: Server errors: 1 gave no answer. Paused: Turn off or Roll back is your call."

That text matches `/^A check (on live )?failed/` only if `lastWord()` returns the message as it is. `lastWord` is **not in the sources**, so I can't confirm it returns the last log message untouched. If it strips a prefix, takes the last sentence, or reads another field, the regex misses. This is the first thing to verify.

**Second cause, which the record proves.** #784's failing check reads "Server errors: 1 gave no answer". That string is the **old** `smokeItem` wording: a silent page counted as a "server error" with `false`. It was written at 15:20:29, before #811 existed. The #811 `smokeItem` now returns `null` ("couldn't check"), so a re-check would pass. That part is fine. The problem is the path to a re-check:

- `tick` reaches `recheckPaused` only inside the `scheduled`/`live` loop: `if ($paused && !self::resumesPipeline(...)) continue;` runs **before** the `recheckPaused` line (Releases-excerpt, the `foreach ... state IN ('scheduled','live')` loop). `$paused` is `self::held($pdo) !== ''`, the pipeline pause. It is true whenever any pause is held, e.g. a flow or Founder hold. If it's true and `resumesPipeline` is false for #784, the loop `continue`s and `recheckPaused` is never called. I can't see `held` or `resumesPipeline`, so this is **not in the sources**, but it fits "no `rechecks` key, 25+ minutes".

**Evidence it never ran:** #784's `checks` object has no `rechecks` field. `recheckPaused` sets `$c['rechecks'] = $n + 1` on every run it gets past the gate. Absence means it never got past the gate or the loop guard. It was not a failed re-check.

**Third, the write path.** If it had run and passed, it calls `self::save` then `self::record`. The delivery JSON on main is written by `record`. Not in the sources, so I can't rule out that `record` skips when only `paused`/`checks` change. Unverified.

## 2. Files and functions to change

- `Releases::tick` (the live-loop order of guards)
- `Releases::recheckPaused` (make the gate less brittle)
- Releases-excerpt `publishPart('checks')` is correct as is; it is not the tick's path.

## 3. Patch

Move the re-check ahead of the pipeline-pause `continue`, since a re-check changes no release state beyond the pause flag, and make the gate match on the pause rather than on log wording.

```diff
--- a/app/lib/Releases.php
+++ b/app/lib/Releases.php
@@ tick()
         foreach ($pdo->query("SELECT id FROM site_releases WHERE state IN ('scheduled', 'live') ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $id) {
             $r = self::get($pdo, (int) $id);
-            if ($paused && !self::resumesPipeline($pdo, (array) $r)) continue;   // no scheduled publish, no step on
             try {
+                // a paused live release is re-checked even while the pipeline is held: it moves no release a step
+                if ($r['state'] === 'live' && $r['paused']) { $l = (string) self::asSystem(fn () => self::recheckPaused($pdo, $r)); if ($l !== '') $out[] = $l; continue; }
+                if ($paused && !self::resumesPipeline($pdo, (array) $r)) continue;   // no scheduled publish, no step on
                 if ($r['state'] === 'scheduled' && strtotime((string) $r['schedule_at'] . ' UTC') <= time()) { $out[] = '#' . $id . ': ' . self::publish($pdo, $r, 0, ''); continue; }
-                if ($r['state'] === 'live' && $r['paused']) { $l = (string) self::asSystem(fn () => self::recheckPaused($pdo, $r)); if ($l !== '') $out[] = $l; continue; }
                 if ($r['state'] !== 'live' || $r['paused'] || $r['step'] >= 3 || $r['advance'] !== 'schedule' || $r['switch_key'] === '') continue;
```

```diff
@@ recheckPaused()
-        $last = self::lastWord($r);
-        if ($r['state'] !== 'live' || !$r['paused'] || !preg_match('/^A check (on live )?failed/', $last)) return '';
+        if ($r['state'] !== 'live' || !$r['paused']) return '';
+        // a pause from migrations is state vetted, not live; for a live pause, only a failed live check is ours to lift
+        if (empty($r['checks']) || !empty($r['checks']['ok'])) return '';
```

This keys on the stored result, not the log's last line: a live, paused release whose last check did not pass is re-checked. #784's stored `checks.ok` is `false`, so it qualifies.

Not in the sources: `lastWord`, `held`, `resumesPipeline`, `asSystem`, `record`. I did not change them.

## 4. Data changes

None. No migration. #784's record corrects itself on the next tick.

## 5. Tests

- Unit: a live, paused release with `checks.ok=false` and old "gave no answer" text, with the page check stubbed to return `null` for silent pages. After one `recheckPaused`: `paused=0`, `checks.rechecks=1`, a note "Checked again on live".
- Tick order: with `held()` non-empty and `resumesPipeline` false, a paused live release is still re-checked (this is the added line).
- Cap: `rechecks=12` returns `''` and leaves it paused.
- Not paused, or `state='vetted'`: returns `''`.
- Regression: `lastWord` wording no longer matters.

## 6. Done-when (code-checkable)

On live, after one scheduler tick: `site_releases` #784 has `paused=0`, its `checks.rechecks >= 1`, and the delivery JSON `deliveries/releases/2026-12-18-784-...json` on main shows `"paused": false` and a log line beginning "Checked again on live". The ticket move for #2258's press step can then be dropped.

## 7. Risks

- **Unverified diagnosis.** The `held()`/`lastWord` hypotheses can't be confirmed from these sources. Before shipping, live-read the `jobs` page and `Releases::tick` output for #784 to see which guard fired. If `held()` is empty and `lastWord` matches, the cause is elsewhere (e.g. the tick not scheduled, or `checks()` throwing inside the `try`, which only logs to `error_log`).
- Re-checking during a pipeline hold calls live pages while the Founder paused the pipeline. It is read-only, but it is a behaviour change. **Suggest a change to decisions/0184 §3** to say re-checks of a paused live release run even while the pipeline is held.
- If `checks()` itself times out on the same silent page, #784 stays paused up to 12 ticks (about two hours), then waits for a person, as designed.
