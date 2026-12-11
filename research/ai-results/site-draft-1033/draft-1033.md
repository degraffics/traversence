PLAN:
- In TaskCall::briefFrom, design-review branch (the else of `if ($kind === 'mockup')`), add one paragraph line right after the "Review it as each role below…" line and the role lines, only when the ask marks a re-review.
- A re-review is a design-review whose mockup has earlier verdicts of "changes". The ask already carries what is needed only for mockup calls, so TaskCall::designAsk gets one more line for a design-review: "rereview|<n>", the third header line, placed after the mockup ref, before the role lines. Role lines are read from index 2 on (designRoles, briefFrom). To avoid shifting those offsets, the marker is instead appended to the ref line (line 2) as a suffix, " |re", which designAsk adds and briefFrom strips.
- Assumes: DesignGate::state returns 'reviews' as [slug => ['verdict' => ..., 'note' => ...]] for the current mockup's reviews (as designAsk already reads it for the mockup kind). "Earlier verdicts" are therefore read from DesignGate::records: Assumes: DesignGate::records($pdo, $id) rows have 'kind' ('mockup', 'review', 'asked') and, for a review, 'verdict'. A re-review = a records row with kind 'review' and verdict 'changes' exists.
- Assumes: DesignGate::state's mockup 'ref' is the newest mockup's ref, so the earlier "changes" reviews belong to an earlier mockup. The first-review brief is unchanged (no marker, no paragraph).
- Each role is still asked again: the role lines are unchanged. No change to DesignGate, Thresholds or queue.py. The test (tools/) is written by the apply session.

FILES:
app/lib/TaskCall.php @ 4cef968eebc3d335

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
        $L = [$pages ? implode(' ', array_slice($pages, 0, 8)) : 'none named', (string) ($s['mockup']['ref'] ?? '')];
=======
        $re = false;   // #1033 (help plan G34): a design-review after an earlier "changes" verdict is a re-review
        if ($kind === 'design-review') foreach (DesignGate::records($pdo, (int) $t['id']) as $x) if (($x['kind'] ?? '') === 'review' && ($x['verdict'] ?? '') === 'changes') { $re = true; break; }
        $L = [$pages ? implode(' ', array_slice($pages, 0, 8)) : 'none named', (string) ($s['mockup']['ref'] ?? '') . ($re ? ' |re' : '')];
>>>>>>> NEW
<<<<<<< OLD
            $A = explode("\n", $ask); $pages = $A[0] ?? 'none named'; $ref = trim($A[1] ?? ''); $dir = 'design/mockups/' . $id;
=======
            $A = explode("\n", $ask); $pages = $A[0] ?? 'none named'; $ref = trim($A[1] ?? ''); $dir = 'design/mockups/' . $id;
            $reReview = str_ends_with($ref, ' |re'); if ($reReview) $ref = trim(substr($ref, 0, -4));   // #1033: designAsk's re-review marker
>>>>>>> NEW
<<<<<<< OLD
                foreach (array_slice($A, 2) as $l) { $p = explode('|', $l, 3); if (count($p) === 3) $L[] = '  - ' . $p[1] . ' (--role ' . $p[0] . '): ' . $p[2]; }
=======
                foreach (array_slice($A, 2) as $l) { $p = explode('|', $l, 3); if (count($p) === 3) $L[] = '  - ' . $p[1] . ' (--role ' . $p[0] . '): ' . $p[2]; }
                if ($reReview) $L[] = '- This is a re-review (a newer mockup after earlier verdicts). Each role above is asked again and checks only: (1) the changes it asked for earlier, (2) what the new mockup changed from the previous one, (3) a page standard broken (R17, R23, R24, R26) or the Done when unmet. Any other new point is a pass with the note "for the build", not changes. A first review checks the whole mockup; this one does not (help plan G34).';
>>>>>>> NEW
