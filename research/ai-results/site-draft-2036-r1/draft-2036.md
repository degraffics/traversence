PLAN:
- Cause: a confirmation ticket whose verify waits on a named event is still counted as Moving Confirm time, so board() trips 'over=stage'. conditions() never emits 'delayed:event', although its CONDS row exists.
- TaskCall::waitingSince($pdo,$id): read-only. It finds the latest decision on the ticket starting with WAIT_BYTE or WAIT_RUN. If no verify start ("Called a task session (verify") exists after that line, it returns the line's record time (a UTC "Y-m-d H:i:s" string). Otherwise it returns null. The `at` column is already used in this file's queries on control_ticket_sessions.
- A sayOnce line is rewritten only when the wait's reason changes, so "latest wait line" can be older than the actual wait start. Since is the latest line's time, which is the same line the ticket shows.
- FlowMeasures::conditions(): after the existing capacity/escalated/paused reads, for each id still 'moving', if the ticket is at confirmation, ask waitingSince and emit delayed:event with why = the wait's words and since = the wait line's time.
- A stage lookup is one query for all ids. Escalated and capacity keep precedence because they are set first and the event rule only upgrades 'moving'.
- sync() then opens a ledger row for delayed:event from its since time. spans() and active() subtract it, and board() stops reporting 'stage'.
- condExpected returns null for delayed:event (no seed), so over stays ''.
- No change to when verify starts.
- Assumes: control_ticket_sessions has at, body, kind, task_id (used throughout TaskCall). TaskCall::WAIT_BYTE and WAIT_RUN are public constants. FlowMeasures does not currently require TaskCall, so conditions() requires it lazily inside try/catch.
- Tests (tools/ flow-measures test) are written by the apply session.

FILES:
app/lib/TaskCall.php @ b19efda7f85bda46
app/lib/FlowMeasures.php @ b13c58db0024f982

CHANGES:
=== app/lib/TaskCall.php ===
<<<<<<< OLD
    /** #1136 r13: a verify call that ran before what its Done when needs could be seen (onVerifyEarly): not a failure. */
=======
    /**
     * #1126 (#2033): when ticket $id's open verify wait was said (its latest WAIT_BYTE or WAIT_RUN line), as a UTC "Y-m-d H:i:s", or null
     * when none or a verify call was started after it. Read-only: it changes nothing about when a verify starts.
     */
    public static function waitingSince(PDO $pdo, int $id): ?string
    {
        try {
            $st = $pdo->prepare("SELECT id, at, body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND (body LIKE ? OR body LIKE ?) ORDER BY id DESC LIMIT 1");
            $st->execute([$id, self::WAIT_BYTE . '%', self::WAIT_RUN . '%']);
            $w = $st->fetch(PDO::FETCH_ASSOC); if (!$w) return null;
            $v = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'decision' AND body LIKE 'Called a task session (verify%'");
            $v->execute([$id, (int) $w['id']]);
            return (int) $v->fetchColumn() > 0 ? null : (string) $w['at'];
        } catch (Throwable $x) { return null; }
    }

    /** #1136 r13: a verify call that ran before what its Done when needs could be seen (onVerifyEarly): not a failure. */
>>>>>>> NEW

=== app/lib/FlowMeasures.php ===
<<<<<<< OLD
        } } catch (Throwable $x) {}
        return $out;
    }

    /**
     * The ledger follows the conditions
=======
        } } catch (Throwable $x) {}
        // a verify call waiting on a named event (its release's byte check, or the next run) is Delayed on that event, not Moving Confirm time (0183 note item 6; #2033)
        try {
            $mv = array_keys(array_filter($out, fn ($c) => $c['cond'] === 'moving'));
            if ($mv) {
                require_once __DIR__ . '/TaskCall.php';
                $in = implode(',', array_map('intval', $mv));
                foreach ($pdo->query("SELECT id FROM control_gauge_tasks WHERE stage = 'confirmation' AND id IN ($in)")->fetchAll(PDO::FETCH_COLUMN) as $i) {
                    $i = (int) $i; $since = TaskCall::waitingSince($pdo, $i);
                    if ($since !== null) $out[$i] = ['cond' => 'delayed:event', 'why' => 'its verify call waits for a named event (' . trim(TaskCall::WAIT_BYTE, ': ') . ' or the next run; its wait line on the ticket says which)', 'since' => $since];
                }
            }
        } catch (Throwable $x) {}
        return $out;
    }

    /**
     * The ledger follows the conditions
>>>>>>> NEW
