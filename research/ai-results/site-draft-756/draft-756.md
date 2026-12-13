PLAN:
- privacyFrom: when no target names a surface (by=words), return null, so a check is proposed only for a ticket naming a page, file or table. The words-only branch and its check line are removed, since it can no longer be reached.
- privacyFor: reads a new setting, privacy_check_pause_hours. While it is above 0, no words-only check is proposed for that many hours after the deploy time. During the pause even a ticket that names a surface gets no check, which is the safe side of a loop stop. After the pause, behaviour is as in step 1.
- stallFor already returns null for a metaKind ticket. The brief asks for a guard so a meta ticket never gets a stall proposal that could open a child, so I add the same guard to run() for the stall step, which covers older open proposals as well.
- Thresholds: new setting privacy_check_pause_hours. Suggested 24 hours, 0 turns the pause off. Tier 4 to confirm on #618.
- Assumes: the pause start is read from team_settings key 'privacy_pause_from', written once by privacyFor as the first call to see the setting above 0. No deploy timestamp was given, so this starts the clock at first use. This needs no migration and is safe to repeat.
- Assumes: Thresholds::get($pdo, key) returns a number for a 'number' gate, as the code shows. TeamRunner::setting and put are private static, usable inside the class.
- Closing the open chain tickets (#561 to #680) is a queue data step by the PM, not part of this scope.

FILES:
app/lib/TeamRunner.php @ fe397e9b5d295050
app/lib/Thresholds.php @ 6a0e32ef4616d8b2

CHANGES:
=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'ba_before_looks' => ['Before-and-after: a before look missing
=======
        'privacy_check_pause_hours' => ['Privacy check: no check is proposed for', 'number', 24, 0, 720, 1, 'hours', 'TeamRunner::privacyFor (#756, #618 item 10): stops the privacy-check/Unstick loop. For this many hours from the first time a check is considered, no privacy check is proposed; after it, a check opens only for a ticket naming a page, file or table. 0 turns the pause off. A suggested default; Tier 4 to confirm on #618.'],
        'ba_before_looks' => ['Before-and-after: a before look missing
>>>>>>> NEW
=== app/lib/TeamRunner.php ===
<<<<<<< OLD
            if (self::privacyFrom($targets, $text, []) === null) return null;
=======
            $pause = (int) Thresholds::get($pdo, 'privacy_check_pause_hours');   // #756: the loop pause
            if ($pause > 0) {
                $from = self::setting($pdo, 'privacy_pause_from');
                if (!$from) { self::put($pdo, 'privacy_pause_from', gmdate('Y-m-d H:i:s'), 'the system'); return null; }
                $at = strtotime((string) $from['v'] . ' UTC');
                if ($at !== false && time() < $at + $pause * 3600) return null;
            }
            if (self::privacyFrom($targets, $text, []) === null) return null;
>>>>>>> NEW
<<<<<<< OLD
        $words = []; foreach (['nations', 'privacy'] as $b) if (preg_match(self::TIER5_WORDS[$b], $text)) $words[$b] = true;
        if (!$hit && !$words) return null;
        $areas = array_keys($hit + $words);
=======
        if (!$hit) return null;   // #756: words alone never open a check; it needs a named page, file or table
        $areas = array_keys($hit);
>>>>>>> NEW
<<<<<<< OLD
        if (!$hit) $checks[] = 'Only its words suggest it (no file, page or table named): a person confirms whether it touches the area at all';
        return ['areas' => $areas, 'by' => $hit ? 'targets' : 'words',
=======
        return ['areas' => $areas, 'by' => 'targets',
>>>>>>> NEW
<<<<<<< OLD
            if ($step === 'stall') {
                $s = self::stallFor($pdo, $t); if (!$s) return '';
=======
            if ($step === 'stall') {
                if (self::metaKind($t) !== '') return '';   // #756: a check or Unstick ticket never gets a stall proposal
                $s = self::stallFor($pdo, $t); if (!$s) return '';
>>>>>>> NEW

Note: the first line of the Thresholds OLD block is an excerpt of the real key line, which begins with `'ba_before_looks' => ['Before-and-after: a before look missing`. That prefix occurs once, so the match is unique. In `privacyFrom`, the line `$checks = [];` and the `if ($front)` check line stay as they are. `privacyFor` needs `require_once __DIR__ . '/Thresholds.php';` available. I assume it is already loaded as Thresholds is used elsewhere. If not, add the require in the session that applies this.

QUESTIONS:
- none
