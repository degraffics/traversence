<?php
declare(strict_types=1);
// ReleaseJob (#2263; Jason, 2026-12-19: "Batch writes the release, the site ships it, sessions read only failures").
// A Batch answer to a release job (tools/batch/release_job.py: FILE blocks with whole files, RELEASE release.json, RISKS) is checked
// here the way send.py's door checks a session's zip (paths, scope, tests, evidence), then sent the way a session sends one: the zip
// to releases/inbox/ on main, its delivery record to deliveries/, its test to tools/<area>-tests/. From there the usual path runs:
// fromGit takes it onto staging, staging runs its named tests, it publishes, syncs and is byte-checked. A refusal is a ticket event.
// Drafted by Batch (research/ai-results/jobs/rel-apply-1.md), changed to reuse the inbox path instead of a second intake.

final class ReleaseJob
{
    /** [zip files path=>text, tests path=>text, release]. Throws RuntimeException with what to fix. */
    public static function parse(string $answer): array
    {
        if (!preg_match_all('/^(FILE|RELEASE)[ \t]+(\S+)[^\n]*\n```[A-Za-z0-9]*\n(.*?)\n```[ \t]*$/ms', $answer, $m, PREG_SET_ORDER))
            throw new RuntimeException('the answer has no FILE or RELEASE blocks');
        $files = []; $release = null;
        foreach ($m as $b) {
            // 'FILE release.json' is the release too (rel-2290-r3, 2026-12-19: the answer was right, its header wasn't)
            if ($b[1] === 'RELEASE' || $b[2] === 'release.json') { $release = json_decode($b[3], true); if (!is_array($release)) throw new RuntimeException('release.json is not valid JSON'); continue; }
            $p = $b[2];
            if (str_starts_with($p, 'tools/')) {
                if (!preg_match('#^tools/[a-z0-9-]{2,40}-tests/test_[A-Za-z0-9_]{1,80}\.(php|py)$#', $p)) throw new RuntimeException('a test goes at tools/<area>-tests/test_<name>.php, not ' . $p);
            } else {
                if (!class_exists('Releases')) require_once __DIR__ . '/Releases.php';
                [$ok, $why] = Releases::pathOk($p);
                if (!$ok) throw new RuntimeException($p . ': ' . $why);
                if (preg_match('#^\s*(//|\#)\s*(PATCH:|\.\.\.|…)#m', $b[3])) throw new RuntimeException($p . ' is a patch or elided, not the whole file');
            }
            $files[$p] = $b[3] . "\n";
        }
        if ($release === null) throw new RuntimeException('the answer has no release.json');
        foreach (['ticket', 'title', 'scope', 'tests', 'evidence'] as $k) if (empty($release[$k])) throw new RuntimeException('release.json has no "' . $k . '"');
        if (!is_array($release['scope']) || !is_array($release['tests'])) throw new RuntimeException('release.json scope and tests are lists');
        $zip = []; $tests = [];
        foreach ($files as $p => $t) {
            if (str_starts_with($p, 'tools/')) { $tests[$p] = $t; continue; }
            if (!in_array($p, $release['scope'], true)) throw new RuntimeException($p . ' is outside the release scope');
            $zip[$p] = $t;
        }
        if (!$zip) throw new RuntimeException('the answer carries no site files');
        foreach ($release['scope'] as $p) if (!str_starts_with((string) $p, 'tools/') && !isset($zip[$p]))   // a test named in scope is a test, kept apart
            throw new RuntimeException('scope lists ' . $p . ' but no FILE block carries it');
        foreach ($release['tests'] as $p) if (!isset($tests[$p])) throw new RuntimeException('tests lists ' . $p . ' but no FILE block carries it');
        return [$zip, $tests, $release];
    }

    /** A support build task's job (call rel-st<task>-…, SupportRun::toBuildJob): its task is told how it went (done, or handed off). Never throws. */
    private static function toSupport(PDO $pdo, string $cid, bool $sent, string $line): void
    {
        if (!str_starts_with($cid, 'rel-st') || !is_file(__DIR__ . '/SupportRun.php')) return;
        try { if (!class_exists('SupportRun')) require_once __DIR__ . '/SupportRun.php'; SupportRun::onBuildAnswer($pdo, $cid, $sent, $line); }
        catch (Throwable $x) { try { if (!class_exists('SupportIntake')) require_once __DIR__ . '/SupportIntake.php'; SupportIntake::noGo($pdo, 'support build ' . $cid . ' could not be told: ' . $x->getMessage(), 'the watchdog hands the task off'); } catch (Throwable $y) {} }
    }

    /** Checks and sends one answer; returns the line for the ticket. Never throws. $save: a test's writer (TV_TEST only). */
    public static ?Closure $save = null;
    public static function send(PDO $pdo, int $ticket, string $cid, string $answer): string
    {
        try {
            [$zip, $tests, $release] = self::parse($answer);
            if ((int) $release['ticket'] !== $ticket) throw new RuntimeException('release.json names ticket #' . (int) $release['ticket'] . ', the job is on #' . $ticket);
            if (!class_exists('ZipArchive')) throw new RuntimeException('the server\'s PHP has no zip extension');
            $stem = 'rel-' . $ticket . '-' . preg_replace('/[^A-Za-z0-9-]/', '-', substr($cid, 4)) . '-' . gmdate('ymdHi');
            $tmp = tempnam(sys_get_temp_dir(), 'tvrj');
            $z = new ZipArchive();
            if ($z->open($tmp, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('could not make the zip');
            $z->addFromString('release.json', json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
            foreach ($zip as $p => $t) $z->addFromString($p, $t);
            if (!$z->close()) throw new RuntimeException('could not finish the zip');
            $bytes = (string) file_get_contents($tmp); @unlink($tmp);
            $rec = ['zip' => $stem . '.zip', 'built_on' => 'Batch release job ' . $cid, 'recorded' => gmdate('Y-m-d H:i') . ' UTC',
                'note' => 'Sent by the site (ReleaseJob) through git (releases/inbox).', 'status' => 'sent', 'files' => []];
            foreach ($zip as $p => $t) $rec['files'][$p] = ['sha256' => hash('sha256', $t), 'live' => false];
            $out = [];   // the test first (staging runs it from main), the record, then the zip that starts it all
            foreach ($tests as $p => $t) $out[$p] = $t;
            $out['deliveries/' . $stem . '.json'] = json_encode($rec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
            $out['releases/inbox/' . $stem . '.zip'] = $bytes;
            if (self::$save === null && !class_exists('DocsRepo')) require_once __DIR__ . '/DocsRepo.php';
            foreach ($out as $p => $b) {
                $r = self::$save !== null && PHP_SAPI === 'cli' && getenv('TV_TEST') ? (self::$save)($p, $b) : DocsRepo::saveReleaseJob($p, $b, 'Release job ' . $cid . ': ticket #' . $ticket);
                if (empty($r['ok'])) throw new RuntimeException('could not save ' . $p . ' to main: ' . (string) ($r['error'] ?? 'no answer'));
            }
            $line = 'Release job ' . $cid . ' sent: ' . $stem . '.zip is in releases/inbox (' . count($zip) . ' files, tests ' . implode(', ', array_keys($tests)) . '); the site takes it onto staging.';
            self::toSupport($pdo, $cid, true, $line);
            return $line;
        } catch (Throwable $e) {
            $why = mb_substr($e->getMessage(), 0, 300);
            if (str_starts_with($cid, 'rel-st') && is_file(__DIR__ . '/SupportRun.php')) { self::toSupport($pdo, $cid, false, $why); return 'Release job ' . $cid . ' was not sent: ' . $why; }   // #2523: a support build job's refusal: the stop rule re-sends it once; the second failure opens one machinery ticket for its task (SupportRun::buildFailed), never one a call
            try {
                if (!class_exists('SupportIntake')) require_once __DIR__ . '/SupportIntake.php';
                SupportIntake::receive('system', ['id' => 'release-job-' . $ticket . '-' . $cid, 'what' => 'A Batch release job was not sent (ticket #' . $ticket . ')',
                    'detail' => $cid . ': ' . $why . '. Next: fix the job (tools/batch/release_job.py) and request it again, or build the release in a session.', 'component' => 'releases'], $pdo);
            } catch (Throwable $x) { $why .= ' (its ticket event failed too: ' . mb_substr($x->getMessage(), 0, 120) . ')'; }
            self::toSupport($pdo, $cid, false, $why);
            return 'Release job ' . $cid . ' was not sent: ' . $why;
        }
    }
}
