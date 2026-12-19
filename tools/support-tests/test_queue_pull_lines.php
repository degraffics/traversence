<?php
// Usage: php test_queue_pull_lines.php <root>/app   (the endpoint needs the whole app, so this checks the source text)
$app = $argv[1] ?? '';
$file = dirname(rtrim($app, '/\\')) . '/website/api/queue-pull.php';
$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'ok' : 'FAIL') . ' ' . $name . "\n"; if (!$ok) $fail = 1; }
$src = is_file($file) ? (string) file_get_contents($file) : '';
check('file found', $src !== '');
check('stopped line', strpos($src, "'Support moves: stopped: '") !== false);
check('none new line', strpos($src, "'Support moves: none new ('") !== false);
check('count/max select', strpos($src, 'SELECT COUNT(*), MAX(n) FROM support_moves_applied') !== false);
check('receive call', strpos($src, "SupportIntake::receive('system'") !== false);
check('ticket id', strpos($src, "'queue-pull-support-' . date('Ymd')") !== false);
check('component', strpos($src, "'component' => 'support-queue'") !== false);
$out = []; $code = 1;
exec('php -l ' . escapeshellarg($file) . ' 2>&1', $out, $code);
check('php -l passes', $code === 0);
exit($fail);
