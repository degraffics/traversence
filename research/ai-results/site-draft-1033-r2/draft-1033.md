PLAN:
- In `TaskCall::briefFrom`'s design-review branch, add one paragraph after the 'Review it as each role' loop that covers re-reviews only.
- The ask for a design-review call is built by `designAsk`, which is the only input here. It gives no signal for "prior verdicts exist", so I add one: `designAsk` appends a line `rereview|<n>` for a design-review call when `DesignGate::state` shows the current mockup follows an earlier mockup. That fact comes from `DesignGate::records`.
- `briefFrom` stays pure and reads that marker. Role lines have the shape `slug|name|check`, so the marker (`rereview|1`) has only two parts and is skipped by the existing `count($p) === 3` filter.
- The paragraph is emitted only when the marker is present, so the first-review brief is unchanged.
- The paragraph has three checks: (1) the changes the role asked for earlier; (2) what the new mockup changed from the previous one; (3) a page standard broken (R17, R23, R24, R26) or the Done when unmet. Any other new point is a pass with the note 'for the build', not changes. Each role is still asked again (0180 §8's note holds). The paragraph also says "pass otherwise".
- Assumes: `DesignGate::records` rows carry `kind` ('mockup', 'review', …), as used in `TaskCall::roundsLeft`.
- Assumes: `DesignGate::state($pdo, $t)['reviews']` is empty after a new mockup. Prior "changes" verdicts are therefore read from `records`, not from state: a re-review means at least two 'mockup' records.
- The apply session adds the tools/ test: a design-review brief for a ticket with two mockup records contains the paragraph and its three checks, and the first-review brief does not.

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
            // a re-review: an earlier mockup was drawn before this one (#1033, help plan G34); briefFrom reads this marker
            $mockups = count(array_filter(DesignGate::records($pdo, (int) $t['id']), fn ($x) => $x['kind'] === 'mockup'));
            if ($mockups >= 2) $L[] = 'rereview|' . ($mockups - 1);
        }
        return implode("\n", $L);
>>>>>>> NEW
<<<<<<< OLD
                $L[] = '- Where a role\'s check needs what the mockup doesn\'t show (a state, the words), that role\'s verdict is "changes" naming it, never a guess.';
=======
                $L[] = '- Where a role\'s check needs what the mockup doesn\'t show (a state, the words), that role\'s verdict is "changes" naming it, never a guess.';
                if (preg_grep('/^rereview\|/', array_slice($A, 2))) {   // #1033 (help plan G34): a re-review checks what was asked and what changed, then passes
                    $L[] = '- This is a re-review (a newer mockup after earlier verdicts). Each named role checks only: (1) the changes it asked for earlier; (2) what the new mockup changed from the previous one; (3) a page standard broken (R17, R23, R24, R26) or the Done when unmet. Any other new point is a pass with the note "for the build", not changes. Each role is still asked again (decisions/0180 §8\'s note). Otherwise the verdict is pass.';
                }
>>>>>>> NEW
