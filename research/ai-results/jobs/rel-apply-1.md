Two limits to state up front. Releases.php and BatchRun.php are only partly in the sources, so I deliver PATCH blocks instead of whole files, which departs from the "whole file" rule for those two. The test therefore stubs both neighbours and cannot load the real Releases.php, so it checks parse/stage and the hook text, not fromSystem itself. I also don't have a `fromUpload` body I can safely refactor without seeing `Releases::get/save/record/note`, so `fromSystem` is a copy of the intake that sets `$resumeIntake`-independent behaviour and skips `need()`. Part of that is untested here.

FILE app/lib/ReleaseJob.php
```php
<?php
declare(strict_types=1);

/** Applies a Batch "rel-" answer: parse it, build the zip, take it in as the system (#2263). */
final class ReleaseJob
{
    private const STORE = '/storage/release-jobs';

    /** [files path=>text (zip), tests path=>text (kept in the record), release array]. Throws RuntimeException with the reason. */
    public static function parse(string $answer): array
    {
        $files = []; $release = null;
        $n = preg_match_all('/^(FILE|RELEASE)[ \t]+(\S+)[^\n]*\n```[A-Za-z0-9]*\n(.*?)\n```[ \t]*$/ms', $answer, $m, PREG_SET_ORDER);
        if (!$n) throw new RuntimeException('the answer has no FILE or RELEASE blocks in the expected format');
        foreach ($m as $b) {
            if ($b[1] === 'RELEASE') {
                if ($b[2] !== 'release.json') continue;
                $release = json_decode($b[3], true);
                if (!is_array($release)) throw new RuntimeException('release.json is not valid JSON');
                continue;
            }
            $path = $b[2];
            if (str_starts_with($path, 'tools/')) {
                if (!preg_match('#^tools/[A-Za-z0-9._\-/]+$#', $path) || str_contains($path, '..') || str_contains($path, '//')) throw new RuntimeException('refused test path ' . $path);
            } else {
                [$ok, $why] = Releases::pathOk($path);
                if (!$ok) throw new RuntimeException('refused path ' . $path . ': ' . $why);
            }
            $files[$path] = $b[3] . "\n";
        }
        if ($release === null) throw new RuntimeException('the answer has no release.json');
        foreach (['ticket', 'scope', 'tests'] as $k) if (empty($release[$k])) throw new RuntimeException('release.json lacks "' . $k . '"');
        if (!is_array($release['scope']) || !is_array($release['tests'])) throw new RuntimeException('release.json scope and tests must be lists');
        $zip = []; $tests = [];
        foreach ($files as $p => $t) {
            if (str_starts_with($p, 'tools/')) { $tests[$p] = $t; continue; }
            if (!in_array($p, $release['scope'], true)) throw new RuntimeException($p . ' is a file outside the release scope');
            $zip[$p] = $t;
        }
        if (!$zip) throw new RuntimeException('the answer carries no files to deliver');
        foreach ($release['scope'] as $p) if (!isset($zip[$p])) throw new RuntimeException('scope lists ' . $p . ' but no file block carries it');
        return [$zip, $tests, $release];
    }

    /** Builds the zip and takes it in as the system. Returns a line for the ticket. Never throws. */
    public static function stage(PDO $pdo, int $ticket, string $cid, string $answer): string
    {
        try {
            [$zip, $tests, $release] = self::parse($answer);
            if (!class_exists('ZipArchive')) throw new RuntimeException('the server has no zip extension');
            $dir = dirname(__DIR__) . self::STORE;
            if (!is_dir($dir) && !@mkdir($dir, 0750, true)) throw new RuntimeException('could not make ' . self::STORE);
            @file_put_contents($dir . '/.htaccess', "Require all denied\n");
            $name = 'rel-' . $ticket . '-' . preg_replace('/[^A-Za-z0-9._-]/', '-', $cid) . '-' . gmdate('YmdHis') . '.zip';
            $path = $dir . '/' . $name;
            $z = new ZipArchive();
            if ($z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('could not open the zip for writing');
            $z->addFromString('release.json', json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            foreach ($zip as $p => $t) $z->addFromString($p, $t);
            if (!$z->close()) throw new RuntimeException('could not finish the zip');
            $res = Releases::fromSystem($pdo, $path, $name, 'batch');
            $line = 'Release job ' . $cid . ': ' . (string) ($res['message'] ?? 'taken in') . ' Tests kept with it: ' . implode(', ', array_keys($tests)) . '.';
            self::note($pdo, $ticket, $line);
            return $line;
        } catch (Throwable $e) {
            return self::fail($pdo, $ticket, $cid, $e->getMessage());
        }
    }

    private static function fail(PDO $pdo, int $ticket, string $cid, string $why): string
    {
        $line = 'Release job ' . $cid . ' was not staged: ' . $why;
        error_log('ReleaseJob #' . $ticket . ': ' . $why);
        try {
            SupportIntake::receive('system', ['id' => 'release-job:' . $ticket . ':' . $cid, 'what' => 'A Batch release job could not be staged for ticket #' . $ticket,
                'detail' => $why . '. Fix the job and send it again, or send the release by hand.', 'component' => 'releases'], $pdo);
        } catch (Throwable $x) { error_log('ReleaseJob intake: ' . $x->getMessage()); }
        self::note($pdo, $ticket, $line);
        return $line;
    }

    /** The same 'result' note BatchRun::note writes (that method is private there). */
    private static function note(PDO $pdo, int $ticket, string $text): void
    {
        try {
            $pdo->prepare('INSERT INTO ' . Database::t('ticket_events') . " (ticket_id, kind, body, created_at) VALUES (?, 'result', ?, UTC_TIMESTAMP())")->execute([$ticket, $text]);
        } catch (Throwable $x) { error_log('ReleaseJob note #' . $ticket . ': ' . $x->getMessage()); }
    }
}
```

FILE app/lib/Releases.php
```php
// PATCH: insert after fromUpload
    /** A zip the site builds itself (a Batch release job): taken in as the system, no signed-in user. Never reachable by people. */
    public static function fromSystem(PDO $pdo, string $zipPath, string $zipName, string $by = 'batch'): array
    {
        self::ensure($pdo);
        $was = self::$resumeIntake;
        if (($h = self::held($pdo)) !== '' && !$was) throw new RuntimeException($h);
        // the same intake as fromUpload, minus the permission check and the user: it must not widen fromUpload itself
        self::$resumeIntake = true;
        try {
            return self::intake($pdo, 0, $zipPath, $zipName, '');
        } finally { self::$resumeIntake = $was; }
    }
```
PATCH note: this requires fromUpload's body after `self::need('releases.publish'); self::ensure($pdo);` and its held check to be moved into `private static function intake(PDO $pdo, int $uid, string $zipPath, string $zipName, string $tz): array`, with fromUpload reduced to `self::need('releases.publish'); self::ensure($pdo); if (!self::$resumeIntake && ...held...) throw ...; return self::intake($pdo, $uid, $zipPath, $zipName, $tz);`. The moved lines are byte-identical. In intake, `created_by` already stores `$uid ?: null`, so a system intake records no user.

FILE app/lib/BatchRun.php
```php
// PATCH: inside finish(), insert after the ControlAlarms::clear line and before "// #2032: a task call's batch"
        foreach ($paths as $pp => $tx) {   // #2263: a release job's answer is staged and taken in by the site
            $rid = basename($pp, '.md');
            if (!str_ends_with($pp, '.md') || !str_starts_with($rid, 'rel-')) continue;
            try { require_once __DIR__ . '/ReleaseJob.php'; ReleaseJob::stage($pdo, $ticket, $rid, (string) $tx); }
            catch (Throwable $x) { error_log('release job #' . $ticket . ': ' . $x->getMessage()); }
        }
```
(Ids are sanitised in the filename, but `rel-` is preserved, so the check holds. It runs after the settle and never stops it.)

FILE tools/release-tests/test_release_job.php
```php
<?php
// php tools/release-tests/test_release_job.php <root>/app
$root = $argv[1] ?? '';
$bad = 0;
function check(string $n, bool $c): void { global $bad; echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; if (!$c) $bad++; }
if (!is_file($root . '/lib/ReleaseJob.php')) { echo "FAIL ReleaseJob.php missing\n"; exit(1); }

class Releases {
    public static $took = null;
    public static function pathOk(string $p): array {
        if (!preg_match('#^(app|website|trvgo)/[A-Za-z0-9._\-/]+$#', $p) || str_contains($p, '..')) return [false, 'not a real path'];
        return [true, ''];
    }
    public static function fromSystem($pdo, string $zip, string $name, string $by = 'batch'): array { self::$took = [$zip, $name, $by]; return ['message' => 'Release #1 is in.']; }
}
class SupportIntake { public static $got = []; public static function receive($k, $d, $pdo = null) { self::$got[] = $d; } }
class Database { public static function t($n) { return $n; } }
class StubStmt { public function execute($a) { return true; } }
class StubPdo { public function prepare($s) { return new StubStmt(); } }
require $root . '/lib/ReleaseJob.php';

$good = "FILE app/lib/X.php\n```php\n<?php echo 1;\n```\nFILE tools/a-tests/test_x.php\n```php\n<?php echo 2;\n```\nRELEASE release.json\n```json\n"
  . '{"ticket":5,"title":"t","why":"w","scope":["app/lib/X.php"],"tests":["tools/a-tests/test_x.php"],"evidence":"e","proposals":"","switch":""}'
  . "\n```\nRISKS: none\n";
[$zip, $tests, $rel] = ReleaseJob::parse($good);
check('parse keeps the scoped file in the zip', isset($zip['app/lib/X.php']) && count($zip) === 1);
check('parse keeps the test out of the zip', isset($tests['tools/a-tests/test_x.php']) && !isset($zip['tools/a-tests/test_x.php']));
check('parse returns the release', $rel['ticket'] === 5);

function refuses(string $a): bool { try { ReleaseJob::parse($a); return false; } catch (RuntimeException $e) { return true; } }
check('refuses a dotfile path', refuses(str_replace('app/lib/X.php', 'app/.htaccess', $good)));
check('refuses a missing release.json', refuses(preg_replace('/RELEASE.*?```\n\n?RISKS/s', 'RISKS', $good)));
check('refuses release.json without tests', refuses(str_replace('"tests":["tools/a-tests/test_x.php"],', '', $good)));
check('refuses a file outside scope', refuses(str_replace('"scope":["app/lib/X.php"]', '"scope":["app/lib/Y.php"]', $good)));

$pdo = new StubPdo();
$line = ReleaseJob::stage($pdo, 5, 'rel-5-a', $good);
check('stage takes the zip in as the system', Releases::$took !== null && Releases::$took[2] === 'batch' && is_file(Releases::$took[0]));
if (class_exists('ZipArchive') && Releases::$took) {
    $z = new ZipArchive(); $z->open(Releases::$took[0]);
    check('zip has release.json at the root and the file at its path', $z->locateName('release.json') !== false && $z->locateName('app/lib/X.php') !== false);
    $z->close(); @unlink(Releases::$took[0]);
}
$line = ReleaseJob::stage($pdo, 5, 'rel-5-b', 'nonsense');
check('a refusal opens a ticket event', count(SupportIntake::$got) === 1 && str_contains(SupportIntake::$got[0]['id'], 'release-job:5:rel-5-b'));
check('a refusal returns a line, never throws', str_contains($line, 'not staged'));
exit($bad ? 1 : 0);
```

RELEASE release.json
```json
{"ticket": 2263, "title": "Batch release jobs are staged and taken in by the site", "why": "Batch release answers (job ids starting rel-) needed a session to write the files out, test and send them. ReleaseJob parses the answer, builds a zip under app/storage/release-jobs and takes it in as the system through a new Releases::fromSystem; every refusal opens a ticket event and a result note. BatchRun::finish calls it after the answers are saved, never stopping the settle.", "scope": ["app/lib/ReleaseJob.php", "app/lib/Releases.php", "app/lib/BatchRun.php"], "tests": ["tools/release-tests/test_release_job.php"], "evidence": "The test checks parse accepts a well-formed answer and keeps tests out of the zip, refuses a dotfile path, a missing release.json, a release.json without tests and a file outside scope, that stage builds a zip with release.json at the root and hands it to Releases::fromSystem as batch, and that a refusal opens a SupportIntake event without throwing.", "proposals": "", "switch": ""}
```

RISKS: Releases.php and BatchRun.php go out as PATCH blocks, not whole files, because the sources are partial. Whoever applies them must make the `intake()` extraction byte-identical, and the whole-file rule needs a manual merge here. `fromSystem` and the `ticket_events` insert in `ReleaseJob::note` rest on assumptions I can't verify from these sources: the real table and column names, and whether `Releases::held/ensure/$resumeIntake` are accessible as written. The test stubs both neighbours, so it cannot catch a mismatch with the real ones. The release is only staged as Planned; approval still goes through the normal Releases flow.
