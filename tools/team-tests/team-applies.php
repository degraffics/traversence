<?php
// tools/team-tests/team-applies.php — queue move 1174 (decisions/0182 Settled 3): the Team's steps apply their own result within
// their tier. Pure parts run (who a proposal waits on, the unchanged check, the applied words); the wiring is checked in source,
// as pm-acts.php does. No database, no outside call, no money. Run: php team-applies.php <the release's app folder>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $f = 0;
function ok(bool $b, string $w): void { global $f; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; }
$src = fn (string $n) => (string) @file_get_contents("$app/lib/$n.php");
$code = '<?php namespace TA; use PDO; ' . preg_replace('/^<\?php/', '', preg_replace('/^(declare\(strict_types=1\);|require_once [^\n]*)$/m', '', $src('TeamRunner')));
$tmp = tempnam(sys_get_temp_dir(), 'ta') . '.php'; file_put_contents($tmp, $code); require $tmp; unlink($tmp);
$R = '\TA\TeamRunner'; $tr = $src('TeamRunner'); $pm = $src('PmCommand');

// 1. Tier 1-2: the role applies its own result, and the run records it as applied
ok($R::waitFor('sequence', '', 'work', '', 1, false, '') === '' && $R::waitFor('support', '', 'work', '', 2, false, '') === '' && $R::waitFor('billing-check', '', 'work', 'system · Project Manager', 2, false, '') === '', 'Tier 1-2: nothing to wait on, the role applies it (a Team role holding it counts as the Team)');
ok(str_contains($tr, "UPDATE team_runs SET state = 'applied', did = ?, why = ?, undo_how = ? WHERE id = ? AND state = 'proposed'") && strpos($tr, "state = 'applied', did = ?") > strpos($tr, '$msg = self::accept($pdo, $rid, $who);'), 'actOn records the run as applied, with what accept() did, right after the accept');
ok($R::appliedWords('Proposed: Priority 1 (a ruling\'s precedent)') === 'Applied: Priority 1 (a ruling\'s precedent)' && $R::appliedWords('Proposed 3 checks: proof') === 'Applied: 3 checks: proof' && $R::appliedWords('Took it') === 'Applied: Took it', 'the applied words say what was applied');
ok(!str_contains($tr, 'for you to send or post') && !str_contains($tr, 'for a person to work') && !str_contains($tr, 'for a person to run'), 'no applied result says it waits for "you" or "a person"');
ok(str_contains($tr, "if (\$r['state'] === 'applied') throw new RuntimeException('Its role applied it as an Edit: '"), 'an applied run names its way back (✎ Edit, Withdraw), not "Accept or Dismiss"');
// an applied run still counts as proposed once, so no step proposes it again
foreach (["step = 'brand' AND state IN ('proposed', 'applied')", "step = 'triage-marketing' AND state IN ('proposed', 'applied')", "step = 'billing-check' AND state IN ('proposed', 'applied')", "step = 'tier4-ops' AND state IN ('proposed', 'applied')", "step = ? AND state IN ('proposed', 'applied') AND settled_at IS NOT NULL"] as $q) ok(str_contains($tr, $q), 'once per ticket still holds when applied: ' . $q);
ok(str_contains($src('TeamContent'), "state IN ('proposed', 'applied')") && str_contains($src('ItManager'), "state IN ('proposed', 'applied', 'done')"), 'TeamContent and ItManager count an applied run too');
ok(str_contains($src('TeamVet'), "['done', 'proposed', 'applied']"), 'the agent test passes an applied run');
$mig = (string) @file_get_contents("$app/migrations/2026-12-09_team_runs_applied.sql");
ok(str_contains($mig, "SET state = 'applied'") && str_contains($mig, "settled_by LIKE 'system · %'") && str_contains($mig, 'undone_at IS NULL') && !preg_match('/DELIMITER|PROCEDURE/i', $mig), 'the earlier self-accepted runs are put right: only a Team role\'s, never a person\'s or a dismissed one; safe twice (R34)');

// 2. Tier 3-4: their approver; Tier 5: the Founder by a Decision Brief; never "a person" nobody is
ok($R::waitFor('sequence', '', 'work', '', 3, false, 'the IT Manager (its lane manager)') === 'the IT Manager (its lane manager)', 'Tier 3: its lane manager, until the approval is recorded');
ok($R::waitFor('policy', '', 'work', '', 4, false, '') === 'the executive over its lane', 'Tier 4: the executive over its lane');
ok($R::waitFor('policy', '', 'work', '', 4, true, 'x') === '', 'Tier 3-4 once approved: the role applies it');
ok($R::waitFor('privacy', '', 'work', '', 5, false, 'x') === 'the Founder (a Decision Brief)' && $R::waitFor('tier4-money', '', 'work', '', 5, false, 'x') === '', 'Tier 5: the Founder by a Decision Brief; a Tier 4 review is the role\'s own verdict');
ok($R::waitFor('brief', '', 'resolution', '', 5, false, '') === 'the Founder (its Decision Brief)' && $R::waitFor('release-watch', '', 'work', '', 1, false, '') !== '' && $R::waitFor('stall', 'session', 'work', '', 1, false, '') === 'the Project Manager (a help request)', 'the brief, release-watch and help requests name who takes them');
ok($R::waitFor('support', '', 'work', 'Dana Example', 1, false, '') === 'its owner, Dana Example', 'a ticket a person holds waits on that person by name');
$all = []; foreach (['gate', 'sequence', 'support', 'brief', 'privacy', 'release-watch'] as $s) foreach ([1, 3, 4, 5] as $tier) $all[] = $R::waitFor($s, '', 'work', '', $tier, false, '');
ok(!array_filter($all, fn ($w) => stripos($w, 'a person') !== false), 'no step ever waits on "a person"');
ok(str_contains($tr, 'self::markWaiting($pdo, $rid, $task, $step, $proposal)') && str_contains($tr, "'Waiting on ' . \$who . ' (Tier ' . \$tier . ')'"), 'an open proposal records whom it waits on, on its own run');
ok(str_contains($tr, "if (\$tier < 3 || PmCommand::approved(\$pdo, \$task)) return '';") && !str_contains($tr, '$tier > 4 || PmCommand::approved'), 'askApproval covers Tier 5 too (its Decision Brief)');
ok(str_contains($tr, 'PmCommand::ask($pdo, $t, $tier,') && str_contains($tr, '!PmCommand::approval($pdo, $task)'), 'past Planning the approval is asked once all the same');
ok(str_contains($pm, 'public static function ask(PDO $pdo, array $r, int $tier, string $question') && str_contains($pm, "case 'ask':\n                return [self::ask(\$pdo, \$r, \$tier)];") && str_contains($pm, "'resolution', \$id);"), 'PmCommand::ask is steer\'s own ask (Tier 5 opens its Decision Brief), asked once (the row first)');

// 3. never the same proposal twice on a ticket (the translator loop on #135)
$brief = ['why_you' => 'Because only the Founder rules on it.', 'options' => 'A or B'];
ok($R::unchanged(json_encode($brief), $brief), 'the same brief words: unchanged');
ok($R::unchanged(json_encode(['options' => 'A or B', 'why_you' => 'Because only the Founder rules on it.']), $brief), 'key order doesn\'t count');
ok($R::unchanged('{"priority":"1","why":"x"}', ['priority' => 1, 'why' => 'x']), 'a number stored as a string doesn\'t count');
ok(!$R::unchanged(json_encode($brief), ['why_you' => 'New words.'] + $brief) && !$R::unchanged('', $brief) && !$R::unchanged('not json', $brief) && !$R::unchanged(json_encode($brief), null), 'new words, or nothing stored: a new proposal');
ok(str_contains($tr, "if (\$state === 'proposed' && \$proposal !== null && (\$last = self::lastProposal(\$pdo, \$task, \$step)) && self::unchanged((string) \$last['proposal'], \$proposal))") && str_contains($tr, ": not proposed again'"), 'log() writes no run for an unchanged proposal, any step');
ok(str_contains($tr, "|| self::openProposal(\$pdo, (int) \$t['id'], 'brief')) return false;") && str_contains($tr, "return \$d !== [] && !(\$last && self::unchanged((string) \$last['proposal'], \$d));"), 'the brief step applies once while open, never with the same words again');
ok(strpos($tr, 'self::markWaiting(') !== false && substr_count($tr, 'self::markWaiting(') === 1, 'waiting is recorded once, when the proposal is made (an unchanged one isn\'t made again)');
exit($f ? 1 : 0);
