PLAN:
- Cause 1 (Releases::fromGit): when the tv_rel_git lock is busy, stamp the look (git_seen_*, at=now, found=0, why='another check held the lock') before returning, so a job run that loses the lock to the ping or Check for builds still records a look, and report the lock-busy case as a look rather than a non-look.
- Cause 2 (Releases::lastLooked): keep the output shape; add Releases::newestLook(), which returns the newest successful look (found >= 0) across all sources (job, ping, hand), or 0.
- ControlAlarms::tick: raise rel:job:quiet only when the newest successful look of ANY source is more than 30 min old; clear it when any source has looked. The wording still names the job's own last look.
- The lock-busy look needs the same seen-key logic as fromGitLocked, so the key is computed once in a small private helper, Releases::seenKey(), used by both fromGit and fromGitLocked.
- Assumes: Staging::here() (app/lib/Staging.php) returns bool and is already used in tick as written. Assumes: Releases::lastLooked rows are [who, at, found, why] as shown. Nothing else is assumed.
- Tests under tools/ are written by the applying session.

FILES:
app/lib/Releases.php @ 6ec4da66068da58e
app/lib/ControlAlarms.php @ c93c924816554fb1

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
        if ($got !== 1) return ['Another check is taking builds from git right now: look again in a minute.'];
=======
        if ($got !== 1) {
            // the holder is looking right now: count it as a look, so a job run that loses the lock records one (#920)
            try { $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([self::seenKey($uid, $by), json_encode(['at' => time(), 'found' => 0, 'why' => 'another check held the lock'])]); } catch (Throwable $e) {}
            return ['Another check is taking builds from git right now: look again in a minute.'];
        }
>>>>>>> NEW
=== app/lib/Releases.php ===
<<<<<<< OLD
    private static function fromGitLocked(PDO $pdo, int $uid, string $by): array
    {
        require_once __DIR__ . '/DocsRepo.php';
        $list = DocsRepo::inbox();
        // when the site last looked, and who (the 10-minute job or Check for builds): shown on the site manager, so a job
        // that isn't running shows (2026-11-13: two builds waited for Check for builds)
        $seenKey = $uid ? 'git_seen_hand' : ($by === 'ping' ? 'git_seen_ping' : 'git_seen_job');
=======
    /** The settings key a look is stamped under: Check for builds, the ping, or the 10-minute job. */
    private static function seenKey(int $uid, string $by): string
    {
        return $uid ? 'git_seen_hand' : ($by === 'ping' ? 'git_seen_ping' : 'git_seen_job');
    }

    /** The newest successful look (found >= 0) from any source, as a unix time; 0 when none. */
    public static function newestLook(PDO $pdo): int
    {
        $t = 0;
        foreach (self::lastLooked($pdo) as $lk) if ((int) $lk[2] >= 0 && (int) $lk[1] > $t) $t = (int) $lk[1];
        return $t;
    }

    private static function fromGitLocked(PDO $pdo, int $uid, string $by): array
    {
        require_once __DIR__ . '/DocsRepo.php';
        $list = DocsRepo::inbox();
        // when the site last looked, and who (the 10-minute job or Check for builds): shown on the site manager, so a job
        // that isn't running shows (2026-11-13: two builds waited for Check for builds)
        $seenKey = self::seenKey($uid, $by);
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                if ($jl < time() - 1800) self::raise(
=======
                $any = Releases::newestLook($pdo);   // the newest successful look of any source (job, ping, hand)
                if ($any < time() - 1800) self::raise(
>>>>>>> NEW
=== app/lib/ControlAlarms.php ===
<<<<<<< OLD
                else self::clear($pdo, 'rel:job:quiet', 'It looked in git at ' . gmdate('H:i', $jl) . ' UTC.'); } }
=======
                else self::clear($pdo, 'rel:job:quiet', 'Git was looked at ' . gmdate('H:i', $any) . ' UTC.'); } }
>>>>>>> NEW
