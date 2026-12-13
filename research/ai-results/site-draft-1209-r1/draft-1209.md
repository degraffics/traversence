PLAN:
- Add a 'stage-evidence' mismatch to PmCommand::mismatches, pure on the ticket row and its records.
- Mismatch A: stage implementation or confirmation, no release named (`$r['rel']` empty), and no record whose body begins with or contains "Landed on main" (a tools-only ticket's evidence). The ticket then has nothing showing what shipped.
- Mismatch B: stage building, a release named, and the byte-check evidence already recorded. The release is live and checked, so the ticket should have moved on.
- Add the kind to FLAG_WORDS and to reconcile's $act map, so the existing raise and clear logic handles it with no other change.
- GaugeTasks::move is left as is, per the brief.
- Assumes: the ticket row's `rel` key holds the named release (it is already read as `$r['rel']` in this file's live-no-bytecheck check).
- Assumes: QueueDispatch::records returns rows with 'kind', 'body', 'session' and 'at' keys, as the existing loop in mismatches reads them. I read this from the given reference and the existing code.
- Assumes: the "Landed on main" record has a body containing that phrase; it is matched case-insensitively on any record kind.
- Assumes: the incident call in reconcile builds its subject as 'release …' only for live-no-bytecheck; 'stage-evidence' falls to the 'ticket #id' branch, which is right.
- The stall idle-time logic is untouched.
- Tests (added by the apply session): a case in tools/corrections-tests/test_queue_corrections.py for each mismatch and for the clear.

FILES:
app/lib/PmCommand.php @ ae8a1051da898625

CHANGES:
=== app/lib/PmCommand.php ===
<<<<<<< OLD
    public const FLAG_WORDS = ['stall' => 'a stage with no activity', 'live-no-bytecheck' => 'Live without a byte-check', 'answer-not-applied' => 'a batch answer not applied'];
=======
    /** A tools-only ticket's evidence that its work landed (no release is named for it). */
    public const LANDED = '/Landed on main/i';
    public const FLAG_WORDS = ['stall' => 'a stage with no activity', 'live-no-bytecheck' => 'Live without a byte-check', 'answer-not-applied' => 'a batch answer not applied', 'stage-evidence' => 'a stage that disagrees with its evidence'];
>>>>>>> NEW
=== app/lib/PmCommand.php ===
<<<<<<< OLD
        $batch = 0; $applied = 0; $byte = false;
=======
        $batch = 0; $applied = 0; $byte = false; $landed = false;
>>>>>>> NEW
=== app/lib/PmCommand.php ===
<<<<<<< OLD
        foreach ($recs as $x) {
            if (in_array((string) ($x['session'] ?? ''), self::OWN, true)) continue;
=======
        foreach ($recs as $x) {
            if (preg_match(self::LANDED, (string) ($x['body'] ?? ''))) $landed = true;
            if (in_array((string) ($x['session'] ?? ''), self::OWN, true)) continue;
>>>>>>> NEW
=== app/lib/PmCommand.php ===
<<<<<<< OLD
        if ($batch > 0 && $applied < $batch && $now - $batch >= $grace)
=======
        $rel = trim((string) ($r['rel'] ?? ''));
        if (in_array($sg, ['implementation', 'confirmation'], true) && $rel === '' && !$landed)
            $out['stage-evidence'] = ucfirst($sg) . ' with no release named and no "Landed on main" record: its stage has no evidence';
        elseif ($sg === 'building' && $rel !== '' && $byte)
            $out['stage-evidence'] = 'Building, but release ' . $rel . ' is already live and byte-checked: its stage is behind its evidence';
        if ($batch > 0 && $applied < $batch && $now - $batch >= $grace)
>>>>>>> NEW
=== app/lib/PmCommand.php ===
<<<<<<< OLD
            'answer-not-applied' => 'raised: the answer waits for its apply task call (decisions/0182 §2)'];
=======
            'answer-not-applied' => 'raised: the answer waits for its apply task call (decisions/0182 §2)',
            'stage-evidence' => 'raised: its stage disagrees with its own evidence; it clears itself once the stage and evidence agree'];
>>>>>>> NEW
