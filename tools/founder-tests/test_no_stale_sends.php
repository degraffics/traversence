<?php
// CLI test, no framework: php tools/founder-tests/test_no_stale_sends.php <root>/app
// Ticket 2290 r3: a message older than 24 h that never went is marked expired and never sent; a fresh one still goes.
// Neighbours are stubbed in a temp dir beside a copy of the file under test (FounderMail's require_once calls resolve there).
$root = $argv[1] ?? '';
$src = rtrim($root, '/') . '/lib/FounderMail.php';
if (!is_file($src)) { fwrite(STDERR, "FounderMail.php not found at $src\n"); exit(2); }

$dir = sys_get_temp_dir() . '/fm_stale_' . getmypid();
@mkdir($dir . '/lib', 0777, true);
copy($src, $dir . '/lib/FounderMail.php');
foreach (['Database', 'CommsSetup', 'Staging', 'Notify', 'ControlGauges', 'DocsRepo', 'GaugeTasks', 'SupportIntake', 'SupportQueue'] as $n) file_put_contents($dir . "/lib/$n.php", "<?php\n");

class Staging { public static function here(): bool { return false; } }
class CommsSetup { public static function founders($pdo): array { return [1]; } }
class Notify {
    public static array $sent = [];
    public static function send($pdo, $kind, $to, $about, $words) { self::$sent[] = $about['thing'] ?? ''; return 1; }
    public static function deviceFor($pdo, $u) { return true; }
}

/** A tiny in-memory stand-in for the PDO calls FounderMail makes on founder_mail_sent. */
class FakeStmt extends PDOStatement {
    public function __construct(private FakePdo $p, private string $sql) {}
    private array $args = [];
    public function execute(?array $a = null): bool { $a = $a ?? []; $this->args = $a; if (stripos($this->sql, 'INSERT') === 0) { $k = $a[0] ?? null; if ($k !== null && !isset($this->p->rows[$k])) $this->p->rows[$k] = ['at' => gmdate('Y-m-d H:i:s'), 'users' => stripos($this->sql, "'expired'") !== false ? 'expired' : (string) ($a[1] ?? '')]; } return true; }
    public function fetchColumn(int $column = 0): mixed { return isset($this->p->rows[$this->args[0] ?? '']) ? 1 : false; }
}
class FakePdo extends PDO {
    public array $rows = [];
    public function __construct() {}
    public function exec($s): int|false { return 0; }
    public function prepare($s, $o = []): PDOStatement|false { return new FakeStmt($this, $s); }
}

require_once $dir . '/lib/FounderMail.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$ok) $fail++; }

$pdo = new FakePdo();
$old = gmdate('c', time() - 3 * 86400);
$fresh = gmdate('c', time() - 1800);
$cfg = ['messages' => [
    ['id' => 'old1', 'subject' => 'PM triage: deciding PM #605 live', 'body' => 'x', 'at' => $old],
    ['id' => 'new1', 'subject' => 'Decide something', 'body' => 'y', 'at' => $fresh],
]];
$out = FounderMail::messages($pdo, $cfg);

check('the old message was not sent', !in_array('message:old1', Notify::$sent, true));
check('the fresh message was sent', in_array('message:new1', Notify::$sent, true));
check('the old message is kept as expired', isset($pdo->rows['message:old1']) && $pdo->rows['message:old1']['users'] === 'expired');

$before = count(Notify::$sent); $rows = count($pdo->rows);
FounderMail::messages($pdo, $cfg);
check('a second run sends nothing more', count(Notify::$sent) === $before);
check('a second run adds no rows', count($pdo->rows) === $rows);

// a message with no date cannot be aged: it still goes
$cfg2 = ['messages' => [['id' => 'nodate', 'subject' => 'Fix a thing', 'body' => 'z']]];
FounderMail::messages($pdo, $cfg2);
check('a message with no date is not treated as stale', in_array('message:nodate', Notify::$sent, true));

array_map('unlink', glob($dir . '/lib/*.php')); @rmdir($dir . '/lib'); @rmdir($dir);
exit($fail ? 1 : 0);
