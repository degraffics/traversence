<?php
// Run: php test_release_job_cannot.php <root>/app
declare(strict_types=1);
$root = $argv[1] ?? '';
$fail = 0;
function chk(string $n, bool $c): void { global $fail; echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; if (!$c) $fail++; }

final class SupportIntake {
    public static array $got = [];
    public static function receive(string $k, array $d, $pdo = null) { self::$got[] = $d; return 1; }
    public static function noGo($pdo, $a, $b) {}
}
final class SupportRun {
    public static array $told = [];
    public static function onBuildAnswer($pdo, string $cid, bool $sent, string $line): void { self::$told[] = [$cid, $sent, $line]; }
}
require_once $root . '/lib/ReleaseJob.php';

$pdo = new PDO('sqlite::memory:');
$ans = "CANNOT: the change sits in app/lib/TaskCall.php, which was not given\nmore text";

chk('cannot() reads the hand-off', ReleaseJob::cannot($ans) === 'the change sits in app/lib/TaskCall.php, which was not given');
chk('cannot() is null for a normal answer', ReleaseJob::cannot("FILE app/lib/X.php\n```php\n<?php\n```") === null);

$line = ReleaseJob::send($pdo, 2263, 'rel-st1637-x', $ans);
chk('line says handed off', str_contains($line, 'handed off') && str_contains($line, 'TaskCall.php'));
chk('line is not the parse failure', !str_contains($line, 'no FILE or RELEASE blocks') && !str_contains($line, 'was not sent'));
chk('support task told as not sent with the need', count(SupportRun::$told) === 1 && SupportRun::$told[0][1] === false && str_starts_with(SupportRun::$told[0][2], 'CANNOT: '));
chk('one ticket event opened naming the need', count(SupportIntake::$got) === 1 && str_contains(SupportIntake::$got[0]['detail'], 'TaskCall.php'));

exit($fail ? 1 : 0);
