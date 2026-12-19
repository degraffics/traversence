# Diagnosis: why the seven Requests stay in Diagnosing

## 1. Verdict

**Partly confirmed; one step is mis-stated in the checkpoint.** In the playbook as given, the Request category's Diagnosing steps are all code-owned (`request.d1`, `request.d2`, `request.d3`, each `owner.kind: "code"`, `code_only: true`; see `support-queue-playbooks.json`, Request playbook). So "session-owned Diagnosing steps with no runner" is **not** true of this file. The stall comes from the runner side, in `SupportRun`, where code-owned steps with no code settler fall through to the "No runner" path. I cannot see the live `support_tasks` rows (live read of ticket 3 is not in the sources), so the exact live task that holds is **not in the sources**. What the sources do prove:

- **`request.d2` ("Understand what is asked") is the stuck task.** It is the only Request Diagnosing step that no code in `SupportRun::runCode` or `SupportRun::onTask` can settle.
  - `SupportIntake::tasksFor` (SupportIntake.php, `tasksFor`) turns it into a task: `part` "Understand what is asked", action `diagnose`, agent `Project Manager` (from `owner.accountable`, because `owner.role` is absent for a code step).
  - In `SupportRun::runCode`, the first guard returns `''` unless the task text starts with `confirm category` (`stripos(...) !== 0` → return `''`). So `request.d2` never yields code evidence.
  - In `SupportRun::onTask`, the ADR branch only matches `/^ADR (check|and duplicate check)/i` (that is `request.d1`, which `SupportQueue::diagnose` settles). The reply branch needs `action === 'reply'`. So for `request.d2`, `$evidence === ''`.
  - `$route = TeamRunner::route('', false, 'support-task')`, and the code comment in `onTask` says the batch rung has no support-task lane, so `$route !== 'code'`. `diagnose` is in `SESSION_ACTIONS`, so `toSession` is called. It sends the `support-task` call and sets the task Working with a `call_id`, then returns. The session call never returns evidence (the checkpoint's "run by a session that never returns"), so the task stays Working and the ticket stays Diagnosing.

- **Why the Issues passed but the Requests did not.** The Issue playbook's `issue.d2` is genuinely session-owned (`Data & Ingestion Quality Specialist`), but the checkpoint says the five Issues now reach Evaluating, so for them the stuck tasks were the two r5h fixed. The Request playbook differs because `request.d2` is code-owned and nothing implements its code. I can only say the Issues moved; why `issue.d2` did not block them is **not in the sources** (it depends on which tasks were pulled onto those tickets and on the Diagnostic move, which are not shown).

- **The checkpoint's own caveat holds.** Playbook steps are pulled onto a ticket only when it enters Diagnosing. `SupportIntake::tasksFor` seeds only the steps with `status === 'Diagnosing'`, from the first status. For the imported Requests this includes `request.d1`, `d2`, `d3`.

## 2. Exact cause (cited)

`SupportRun::onTask`, after the code branches:

```php
$route = TeamRunner::route('', $evidence !== '', 'support-task');
if ($route === 'code') { ... }
if ($route !== 'code' && in_array($action, self::SESSION_ACTIONS, true)) return self::toSession(...);
```

`request.d2` has `action = diagnose` (in `SESSION_ACTIONS`), `evidence = ''`, so it is handed to a session even though the playbook says code owns it (`request.d2.owner.kind = "code"`, `code: "SupportQueue Diagnostic (r4a)"`). `runCode` is the only code settler for `diagnose` tasks other than the ADR/duplicate branch, and it handles only `confirm category…`.

## 3. Files and functions to change

- `app/lib/SupportRun.php`: `runCode()` (add a settler for "Understand what is asked"), and `reclaim()` (so already-stuck Working tasks are re-run once by code).
- No playbook change needed: `request.d2` is already declared code-owned; the code just never matched it.

## 4. Patch

The evidence for "Understand what is asked" must be the values and the rule (the stated principle: code settles what it can, the evidence is the values). The three outputs the playbook requires are: what is asked in one line, the kind (direct upload, a setting, or code), and the decision it carries out or `new`. Code can state the first from the ticket's `subject`/request and the third from the ADR line the Diagnostic already wrote to the thread. The kind has no source in the sources I can see, so it is stated as **provisional** (same pattern as the existing "Provisional, kept as mapped by that rule" wording) rather than invented. "Not in the sources: any classifier of the kind."

```diff
--- a/app/lib/SupportRun.php
+++ b/app/lib/SupportRun.php
@@ public static function runCode(PDO $pdo, array $task, array $ticket): string
     {
-        if ((string) $task['action'] !== 'diagnose' || (stripos((string) $task['task'], 'needs mapping') !== false && (int) ($ticket['legacy_task_id'] ?? 0) < 1) || stripos((string) $task['task'], 'confirm category') !== 0) return '';   // r5h: ...
+        if ((string) $task['action'] === 'diagnose' && stripos((string) $task['task'], 'understand what is asked') === 0) return self::understood($pdo, $ticket);   // r5i: request.d2 is code-owned in the playbook
+        if ((string) $task['action'] !== 'diagnose' || (stripos((string) $task['task'], 'needs mapping') !== false && (int) ($ticket['legacy_task_id'] ?? 0) < 1) || stripos((string) $task['task'], 'confirm category') !== 0) return '';   // r5h: ...
         $cat = (string) $ticket['category']; $area = (string) $ticket['area'];
@@
+    /** r5i: request.d2 ("Understand what is asked"), settled by code from the ticket's own words and the ADR line the Diagnostic wrote. '' when there is nothing to quote. */
+    private static function understood(PDO $pdo, array $ticket): string
+    {
+        $ask = self::one((string) ($ticket['subject'] ?? ''));
+        if ($ask === '') return '';
+        $q = $pdo->prepare("SELECT body FROM support_thread WHERE ticket_id = ? AND kind = 'action' AND body LIKE 'Diagnostic run %: ADR check%' ORDER BY id DESC LIMIT 1");
+        $q->execute([(int) $ticket['id']]);
+        $adr = (string) $q->fetchColumn();
+        $dec = $adr !== '' ? mb_substr(self::one($adr), 0, 240) : 'no ADR line on the thread yet: the decision it carries out is "new" until the Diagnostic names one';
+        return 'Checked by code: what is asked: ' . mb_substr($ask, 0, 200) . '. Kind: provisional (code, a setting or a direct upload is set by the Project Manager in Evaluating, request.e1/e2; no classifier is in the sources). Decision it carries out: ' . $dec . '.';
+    }
```

`reclaim` currently re-runs a stuck `Working` task only when its text starts with `confirm category`. Extend that one branch so `request.d2` is re-run by code once too:

```diff
-            if (stripos((string) $r['task'], 'confirm category') === 0 && $r['status'] === 'Working') { if (self::runCode($pdo, $task, $ticket) === '') continue; }
+            if ((stripos((string) $r['task'], 'confirm category') === 0 || stripos((string) $r['task'], 'understand what is asked') === 0) && $r['status'] === 'Working') { if (self::runCode($pdo, $task, $ticket) === '') continue; }
```

`onTask` needs no change: with `runCode` now returning evidence for `request.d2`, `TeamRunner::route('', true, ...)` takes the `code` rung and `SupportQueue::taskDone` is called, exactly like `Confirm category and area`.

## 5. Data changes

None. `reclaim()` runs from `sweep()`, so the seven tickets' Working `request.d2` tasks are reset to Open and run once on the next sweep. No migration is needed.

## 6. Tests

On MariaDB (checkpoint's setup), extend `tools/support-step5-tests/r5h.php`:

1. Open a Request via `SupportIntake::receive`, add its `request.d2` task (`addTask`, action `diagnose`, agent `Project Manager`), run `onTask`; expect status Done with evidence starting `Checked by code: what is asked:`.
2. A ticket with empty subject: `understood` returns `''`, so the task still goes to `toSession` (no change in behaviour).
3. `reclaim`: set a `request.d2` task to Working with a `call_id`, run `reclaim`; expect Done, return value 1, and a second `reclaim` returns 0.
4. Regression: r5t (55), r5f (45) and the existing r5h (9) still pass.

## 7. Done-when (checked by code)

Live read of `support` for TRV-20261218-00002..00008: each ticket's `request.d2` task is Done with evidence beginning `Checked by code: what is asked:`, and each ticket's status is Evaluating, not Diagnosing.

## 8. Risks

- **Unverified live cause.** I could not see the live task rows. If another task also holds the ticket (a Diagnostic No-go, or `request.d3` sitting Working), this fix alone will not move it. Do the checkpoint's live read (`order_id` = 3, `to_log` true) first; the patch is then confirmed or the remaining holder named.
- **"Kind" is not classified.** The evidence honestly says provisional; it does not decide direct-upload vs. setting vs. code. That decision stays with `request.e1`/`e2` (sessions, Evaluating). If the intent is for Diagnosing to classify, that is Suggest a change to decisions/0184 §2 (Diagnosing steps), because no rule in the sources defines the classification.
- **Evidence is thin by design.** It quotes the subject and the ADR line; it does not interpret the request. That satisfies "settled by code with evidence" but is a lighter check than `request.d2`'s declared output; the checkpoint item 2 (the playbook-step brief and h2's roles) remains the real route for richer steps.
- **Scope of the stall.** Other categories' code-owned `d2` steps (`question.d2`, `report.d2`, …) are session-owned in their playbooks, so they are not affected by this patch. Whether they stall the same way is not in the sources.
