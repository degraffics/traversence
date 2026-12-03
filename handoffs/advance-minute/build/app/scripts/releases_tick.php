<?php
// app/scripts/releases_tick.php — releases on their schedule (decisions/0145 Phase 5): publishes a release when its time
// comes, takes Claude's builds from git onto staging (decisions/0159 §5, Phase 6), and moves live releases on a step once their hours have passed clean, inside the release window. A failed check
// pauses the release and emails whoever approved it. While the release pipeline is paused (System Configuration → Releases)
// it takes nothing and moves nothing but the release that resumes it, and says so each run. Every minute while a release is in
// flight, every 10 minutes when none is (BeforeAfter::tickPace); sets itself up in cPanel through the API
// (Scheduler::AUTO). Does nothing on staging, nor when no release is scheduled or live.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Staging.php';
if (Staging::here()) exit;
require_once __DIR__ . '/../lib/Releases.php';
$pdo = Database::connection();
// every run is logged, so Scheduled tasks' "last ran" is when it last ran, with what it said (2026-11-27: it logged only when a
// release was scheduled, so it read "last ran 44 minutes ago" while it looked in git every run, its lines going nowhere)
require_once __DIR__ . '/../lib/Scheduler.php';
Scheduler::run('releases_tick');
// Claude's builds waiting in git (decisions/0159 §5, Phase 6): onto staging, every run (one GitHub request when none wait)
$git = [];
try { $git = Releases::fromGit($pdo, 0); } catch (Throwable $e) { error_log('releases_tick from git: ' . $e->getMessage()); }
foreach ($git as $l) echo $l, "\n";
// the before-and-after check (Piece 3, P3-2): each release waiting for the advocates moves on when its look is back
try { require_once __DIR__ . '/../lib/BeforeAfter.php'; foreach (BeforeAfter::advance($pdo) as $l) echo $l, "\n"; } catch (Throwable $e) { error_log('releases_tick before-and-after: ' . $e->getMessage()); }
// its own cron line: every minute while a release is in flight, every 10 minutes when none is (BeforeAfter::tickPace;
// Jason, 2026-12-03: "10 minutes is to long for things already approved")
try { $l = BeforeAfter::tickPace($pdo); if ($l !== '') echo $l, "\n"; } catch (Throwable $e) { error_log('releases_tick pace: ' . $e->getMessage()); }
try {
    Releases::ensure($pdo);
    // the release pipeline paused (Releases::held): said every run, so Scheduled tasks shows why nothing moved
    if (($held = Releases::held($pdo)) !== '') echo $held, "\n";
    $n = (int) $pdo->query("SELECT COUNT(*) FROM site_releases WHERE state = 'scheduled' OR (state = 'live' AND step < 3 AND paused = 0)")->fetchColumn()
       + (int) $pdo->query("SELECT COUNT(*) FROM site_release_settings WHERE k LIKE 'autopub:%'")->fetchColumn();   // passed on staging while paused: published once resumed
    if (!$n) { echo "Nothing scheduled or stepping on.\n"; exit; }
} catch (Throwable $e) { exit; }
$lines = Releases::tick($pdo);
echo $lines ? implode("\n", $lines) . "\n" : "Nothing due.\n";
