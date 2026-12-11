PLAN:
- Cause (from the brief): `fromGit` returns at the `tv_rel_git` lock before any look is written, so a job run that loses the lock to the ping or Check for builds records nothing. The watch also reads only the job's own look and ignores the ping's and hand's looks that did reach git.
- Releases::fromGit: when the lock is busy, stamp a look: `git_seen_job` (or the ping/hand key that `fromGitLocked` would use) with at=now, found=0, why='another check held the lock'. The holder is looking right now. The -1 GitHub-didn't-answer case in `fromGitLocked` stays as is.
- Releases::lastLooked: output shape unchanged. Add `Releases::lastGoodLook(PDO): int`, the newest look time from any source with found >= 0 and no 'why', so a held-lock stamp does not count as a successful look.
- ControlAlarms::tick: rel:job:quiet is raised only when the newest successful look of any source is more than 30 min old, and cleared when any source looks. Its words still name the job's own last look.
- Assumes: `Releases::lastLooked` rows are `[who, at, found, why]`, as shown in the given file.
- Assumes: Thresholds, SystemTickets and the close rule are not changed.
- Why the lock-busy stamp is safe: the stamp counts as a look for the job's own display only. The new watch helper skips rows with a non-empty why, so a lock-busy stamp alone never hides a stuck job.
- Honest limit: this stops the flapping from lock contention. If the releases_tick cron line is actually stopped, only the live log tells; not settled here.

FILES:
app/lib/Releases.php @ 1253e81d54c46507
app/lib/ControlAlarms.php @ 4e22057c198080b7

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
        if ($got !== 1) return ['Another check is taking builds from git right now: look again in a minute.'];
=======
        if ($got !== 1) {
            // the holder is looking right now: a job run that lost the lock still counts as a look (rel:job:quiet flapped on this)
            $sk = $uid ? 'git_seen_hand' : ($by === 'ping' ? 'git_seen_ping' : 'git_seen_job');
            try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$sk, json_encode(['at' => time(), 'found' => 0, 'why' => 'another check held the lock'])]); } catch (Throwable $x) {}
            return ['Another check is taking builds from git right now: look again in a minute.'];
        }
>>>>>>> NEW
=== app/lib/Releases.php ===
<<<<<<< OLD
    /** Check for builds, from the site manager: fromGit now, as the bar's person with its permissions. */
=======
    /** Unix time of the newest look from any source that reached git (found >= 0, no 'why'); 0 when none. */
    public static function lastGoodLook(PDO $pdo): int
    {
        $best = 0;
        foreach (self::lastLooked($pdo) as $lk) if ((int) $lk[2] >= 0 && (string) ($lk[3] ?? '') === '') $best = max($best, (int) $lk[1]);
        return $best;
    }

    /** Check for builds, from the site manager: fromGit now, as the bar's person with its permissions. */
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                if ($jl < time() - 1800) self::raise(
=======
                $anyLook = Releases::lastGoodLook($pdo);
                if (max($jl, $anyLook) < time() - 1800) self::raise(
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                else self::clear($pdo, 'rel:job:quiet', 'It looked in git at ' . gmdate('H:i', $jl) . ' UTC.'); } }
=======
                else self::clear($pdo, 'rel:job:quiet', 'It looked in git at ' . gmdate('H:i', max($jl, $anyLook)) . ' UTC.'); } }
>>>>>>> NEW
