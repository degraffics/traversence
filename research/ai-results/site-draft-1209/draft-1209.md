PLAN:
- PmCommand::mismatches: add a 'stage-evidence' mismatch, pure on its inputs. It flags (a) stage implementation or confirmation with no release named in $r['rel'] and no 'Landed on main' record, and (b) stage building with a named release already live and byte-checked.
- 'Landed on main' evidence: a record body that begins with or contains "Landed on main" (case-insensitive), by any session, scanned in the same loop as the other record checks.
- Case (b) uses the same $byte detection as 'live-no-bytecheck', so a ticket at Building with a named release and a byte-check on record is flagged.
- PmCommand::reconcile: add 'stage-evidence' to $act and to FLAG_WORDS. The existing flag logic raises one incident and clears it once the stage and evidence agree.
- Incident subject: a 'ticket #id' subject is used for the new kind (only live-no-bytecheck uses 'release …').
- GaugeTasks::move is left as is.
- Assumes: the ticket row's 'rel' key holds the named release (the same key 'live-no-bytecheck' reads), empty when none.
- Assumes: QueueDispatch::records rows carry 'body' text, and a tools-only ticket's evidence is a record whose body contains "Landed on main".
- Tests are added by the apply session.

FILES:
app/lib/PmCommand.php @ ae8a1051da898625

CHANGES:
=== app/lib/PmCommand.php ===
<<<<<<< OLD
    public const FLAG_WORDS = ['stall' => 'a stage with no activity', 'live-no-bytecheck' => 'Live without a byte-check', 'answer-not-applied' => 'a batch answer not applied'];
=======
    public const FLAG_WORDS = ['stall' => 'a stage with no activity', 'live-no-bytecheck' => 'Live without a byte-check', 'answer-not-applied' => 'a batch answer not applied', 'stage-evidence' => 'a stage that disagrees with its evidence'];
    /** A tools-only ticket's evidence that its change reached main. */
    public const LANDED = '/Landed on main/i';
>>>>>>> NEW
<<<<<<< OLD
        $batch = 0; $applied = 0; $byte = false;
=======
        $batch = 0; $applied = 0; $byte = false; $landed = false;
>>>>>>> NEW
<<<<<<< OLD
            if (in_array($k, ['result', 'release', 'outcome'], true) && preg_match(self::BYTE_CHECK, $b)) $byte = true;
        }
=======
            if (in_array($k, ['result', 'release', 'outcome'], true) && preg_match(self::BYTE_CHECK, $b)) $byte = true;
            if (preg_match(self::LANDED, $b)) $landed = true;
        }
>>>>>>> NEW
<<<<<<< OLD
        if ($batch > 0 && $applied < $batch && $now - $batch >= $grace)
=======
        $relNamed = trim((string) ($r['rel'] ?? '')) !== '';
        if (in_array($sg, ['implementation', 'confirmation'], true) && !$relNamed && !$landed)
            $out['stage-evidence'] = ucfirst($sg) . ' with no release named and no "Landed on main" record: its stage disagrees with its evidence';
        elseif ($sg === 'building' && $relNamed && $byte)
            $out['stage-evidence'] = 'Building, but its release (' . trim((string) $r['rel']) . ') is already live and byte-checked: its stage disagrees with its evidence';
        if ($batch > 0 && $applied < $batch && $now - $batch >= $grace)
>>>>>>> NEW
<<<<<<< OLD
            'answer-not-applied' => 'raised: the answer waits for its apply task call (decisions/0182 §2)'];
=======
            'answer-not-applied' => 'raised: the answer waits for its apply task call (decisions/0182 §2)',
            'stage-evidence' => 'raised on the ticket: its stage is corrected by a person, or clears itself once the stage and its evidence agree'];
>>>>>>> NEW
