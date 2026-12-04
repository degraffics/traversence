<?php
// An agent's own release keeps the decision tree's approval (handoffs/team-agents-rules.md: one press for the 42): against the
// live TeamRunner.php, the release's file has the same rules fingerprint, the same STEPS, STEP_AT and STEP_COST_MICROS, and
// BUILT is the live list plus the steps named. No database.
// Run: php built-keeps.php <the release's TeamRunner.php> <the live TeamRunner.php> <step> [<step>…]
declare(strict_types=1);
[$new, $live] = [$argv[1] ?? '', $argv[2] ?? '']; $steps = array_slice($argv, 3);
if (!is_file($new) || !is_file($live) || !$steps) { fwrite(STDERR, "usage: php built-keeps.php <release's TeamRunner.php> <live TeamRunner.php> <step>…\n"); exit(2); }
$load = function (string $file, string $ns): string {
    $code = '<?php namespace ' . $ns . '; use PDO; ' . preg_replace('/^<\?php/', '', preg_replace('/^(declare\(strict_types=1\);|require_once [^\n]*)$/m', '', (string) file_get_contents($file)));
    $tmp = tempnam(sys_get_temp_dir(), 'bk') . '.php'; file_put_contents($tmp, $code); require $tmp; unlink($tmp); return '\\' . $ns . '\\TeamRunner';
};
$N = $load($new, 'BKNew'); $L = $load($live, 'BKLive');
$ok = 0; $bad = 0; $t = function (string $w, bool $p, $got = null) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? '  ok  ' : 'FAIL  ') . $w . (!$p && $got !== null ? ' — ' . json_encode($got) : '') . "\n"; };
$t('the rules fingerprint is the live one: the Founder\'s approval stays', strlen($N::fingerprint()) === 64 && $N::fingerprint() === $L::fingerprint(), [$N::fingerprint(), $L::fingerprint()]);
$t('STEPS, STEP_AT and STEP_COST_MICROS are the live ones, word for word', $N::STEPS === $L::STEPS && $N::STEP_AT === $L::STEP_AT && $N::STEP_COST_MICROS === $L::STEP_COST_MICROS);
$t('STEP_AI, AGENTS_API_LIVE (off) and STALL_HOURS are the live ones', $N::STEP_AI === $L::STEP_AI && $N::AGENTS_API_LIVE === false && $L::AGENTS_API_LIVE === false && $N::STALL_HOURS === $L::STALL_HOURS);
$t('BUILT is the live list plus ' . implode(', ', $steps), $N::BUILT === array_merge($L::BUILT, $steps), $N::BUILT);
$t('each new built step is a listed rule already', !array_filter($steps, fn ($s) => !isset($L::STEPS[$s]) || in_array($s, $L::BUILT, true)));
$t('every other listed step is still unbuilt', !array_filter(array_keys($N::STEPS), fn ($s) => $N::built($s) !== in_array($s, array_merge($L::BUILT, $steps), true)));
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
