PLAN:
- In `TaskCall::briefFrom`, in the design-review branch (the `else` of `if ($kind === 'mockup')`), add the re-review paragraph right after the "Review it as each role below…" line and the per-role lines. A re-review is read from what `designAsk` already gives; no new query, no signature change.
- A re-review is a newer mockup after earlier verdicts. `DesignGate::state` clears `reviews` when a new mockup is recorded and keeps no older ones, so `briefFrom` cannot see the prior verdict from the ask. So `designAsk` marks it: for a design-review call, if `DesignGate::records` holds a `review` record with verdict `changes` before the latest `mockup` record, it adds a line `rereview|<the roles' earlier changes>` after the role lines. `briefFrom` already skips ask lines that do not have three `|` parts, so the added line is not listed as a role. `designRoles` also needs 3+ parts, so the marker (2 parts) is ignored there.
- The paragraph tells each named role to check: (1) the changes it asked for earlier, (2) what the new mockup changed from the previous one, (3) a page standard broken (R17, R23, R24, R26) or the Done when unmet. Any other new point is a pass with the note 'for the build', not changes. Each role is still asked again (0180 §8's note holds). A first review has no marker, so its brief is unchanged.
- No change to DesignGate, Thresholds or queue.py.
- The apply session adds a tools/ test that builds a design-review brief for a ticket with a prior 'changes' verdict and asserts the paragraph and its three checks appear, and that the first-review brief is unchanged.
- Assumes: `DesignGate::records` rows carry `kind` ('mockup', 'review', …), `verdict`, `role`, `note`, `id` (as used in `DesignGate::state`).
- Assumes: `DesignGate::ROLES[$slug][0]` is the role's name (as `designAsk` already uses it).

FILES:
app/lib/TaskCall.php @ 4cef968eebc3d335

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        else foreach ($s['named'] as $slug => $why) if (!isset($s['reviews'][$slug])) $L[] = $slug . '|' . DesignGate::ROLES[$slug][0] . '|' . DesignGate::ROLES[$slug][1] . ' (named: ' . $why . ')';
        return implode("\n", $L);
=======
        else {
            foreach ($s['named'] as $slug => $why) if (!isset($s['reviews'][$slug])) $L[] = $slug . '|' . DesignGate::ROLES[$slug][0] . '|' . DesignGate::ROLES[$slug][1] . ' (named: ' . $why . ')';
            // a re-review: earlier "changes" verdicts exist before the latest mockup (help plan G34); a first review adds no marker
            $recs = DesignGate::records($pdo, (int) $t['id']); $mockId = 0; foreach ($recs as $x) if ($x['kind'] === 'mockup') $mockId = (int) $x['id'];
            $prior = []; foreach ($recs as $x) if ($x['kind'] === 'review' && (int) $x['id'] < $mockId && $x['verdict'] !== 'pass') $prior[] = (isset(DesignGate::ROLES[$x['role']]) ? DesignGate::ROLES[$x['role']][0] : (string) $x['role']) . ': ' . trim((string) $x['note']);
            if ($prior) $L[] = 'rereview|' . implode(' · ', $prior);
        }
        return implode("\n", $L);
>>>>>>> NEW
<<<<<<< OLD
                $L[] = '- Where a role\'s check needs what the mockup doesn\'t show (a state, the words), that role\'s verdict is "changes" naming it, never a guess.';
=======
                $L[] = '- Where a role\'s check needs what the mockup doesn\'t show (a state, the words), that role\'s verdict is "changes" naming it, never a guess.';
                foreach (array_slice($A, 2) as $l) if (str_starts_with($l, 'rereview|')) {
                    $L[] = '- This is a re-review (a newer mockup after earlier verdicts: ' . mb_strimwidth(substr($l, 9), 0, 1200, '…') . '). Each named role checks only (1) the changes it asked for earlier, (2) what the new mockup changed from the previous one, (3) a page standard broken (R17, R23, R24, R26) or the Done when unmet. Any other new point is a pass with the note "for the build", not changes. Each role is still asked again (decisions/0180 §8\'s note).';
                    break;
                }
>>>>>>> NEW
