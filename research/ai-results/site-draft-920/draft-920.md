PLAN:
- Cause 1 (Releases::fromGit): when the `tv_rel_git` lock is held by another taker, the run returns before any look is written. Fix: on a busy lock, stamp the same `git_seen_*` setting for that source with `at=now`, `found=0` and `why='another check held the lock'`, so the job's look counts. The -1 "GitHub didn't answer" path in fromGitLocked stays as is.
- Cause 2 (ControlAlarms::tick): the watch reads only the 'the 10-minute job' look. Fix: take the newest successful look (`found >= 0`) from any source (job, ping, hand), via a new helper `Releases::lastLookedAny`.
- `lastLooked`: its output shape is unchanged; the new helper only reads it.
- The alarm raises only when the newest successful look from any source is more than 30 minutes old, and clears when any source looks. The words still name the job's own last look.
- Assumes: Releases::lastLooked entries are [source name, unix time, found, why]; a "why" entry with found = -1 is an unsuccessful look. This matches the code given.
- Assumes: the "found" value is 0 or greater when a look succeeded (as `$seen(count($list), '')` writes it). Staging is excluded by the existing `Staging::here()` check and is untouched.
- Not changed: thresholds (the 1800 s figure is already in the existing code), the SystemTickets close rule, and the alarm's keys and buttons.
- Tests (tools/release-watch-tests/test_job_quiet_flap.py) are written by the applying session.

FILES:
app/lib/Releases.php @ 6ec4da66068da58e
app/lib/ControlAlarms.php @ c93c924816554fb1

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
        if ($got !== 1) return ['Another check is taking builds from git right now: look again in a minute.'];
=======
        if ($got !== 1) {
            // the holder is looking in git right now: that counts as this source's look (it must not read as "never looked")
            try {
                $sk = $uid ? 'git_seen_hand' : ($by === 'ping' ? 'git_seen_ping' : 'git_seen_job');
                $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$sk, json_encode(['at' => time(), 'found' => 0, 'why' => 'another check held the lock'])]);
            } catch (Throwable $x) {}
            return ['Another check is taking builds from git right now: look again in a minute.'];
        }
>>>>>>> NEW
<<<<<<< OLD
    /** Check for builds, from the site manager: fromGit now, as the bar's person with its permissions. */
=======
    /** The newest successful look (found >= 0) from any source (job, ping, hand), as a unix time; 0 when none. */
    public static function lastLookedAny(PDO $pdo): int
    {
        $t = 0;
        foreach (self::lastLooked($pdo) as $lk) if ((int) $lk[2] >= 0 && (int) $lk[1] > $t) $t = (int) $lk[1];
        return $t;
    }

    /** Check for builds, from the site manager: fromGit now, as the bar's person with its permissions. */
>>>>>>> NEW

=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
$jl = 0; foreach (Releases::lastLooked($pdo) as $lk) if ($lk[0] === 'the 10-minute job') $jl = (int) $lk[1];
                if ($jl < time() - 1800) self::raise(
=======
$jl = 0; foreach (Releases::lastLooked($pdo) as $lk) if ($lk[0] === 'the 10-minute job') $jl = (int) $lk[1];
                $any = Releases::lastLookedAny($pdo);   // the newest successful look from any source: the job, the ping or Check for builds
                if ($any < time() - 1800) self::raise(
>>>>>>> NEW
<<<<<<< OLD
                else self::clear($pdo, 'rel:job:quiet', 'It looked in git at ' . gmdate('H:i', $jl) . ' UTC.'); } }
=======
                else self::clear($pdo, 'rel:job:quiet', 'Git was looked at ' . gmdate('H:i', $any) . ' UTC.'); } }
>>>>>>> NEW
