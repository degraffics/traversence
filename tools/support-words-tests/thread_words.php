<?php
// sm-thread-words (#518, support move 2828; follow-ups 2310, 2939, 3177, 3516): the support thread's system lines in plain words, for the page only.
// Pure: SupportRun::threadWords / whoWords / taskKind on the stored lines' real shapes (block, said, SupportSettle's reasons); no database.
//   php tools/support-words-tests/thread_words.php <site root>/app
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file($app . '/lib/SupportRun.php')) { fwrite(STDERR, "usage: php thread_words.php <site root>/app\n"); exit(2); }
require_once $app . '/lib/SupportRun.php';
$pass = 0; $fail = 0;
$ok = function (string $what, bool $c, $got = null) use (&$pass, &$fail) { if ($c) { $pass++; echo "PASS $what\n"; } else { $fail++; echo "FAIL $what\n"; if ($got !== null) echo '  got: ' . (is_string($got) ? $got : json_encode($got)) . "\n"; } };
$W = fn (string $s, array $n = []) => SupportRun::threadWords($s, $n);
$clean = fn (string $s) => !preg_match('/(?:line|task) #\d+|\(st-[a-z0-9-]+\)|\(TRV-\d{4}\)/i', $s) && !preg_match('/\([^()]*\(/', $s);
$names = [2 => SupportRun::DECIDE_PREFIX . '1: choose one', 7 => 'ADR check for this ticket', 9 => 'Write the build: the map and its tests'];

// 1. the stop rule's retry (2828's own example): named by its kind, no number, no brackets in brackets; the reason stays on its No-go line
$r = $W('Retry 1 of 1: task #2 runs once more (No-go: the answer was refused (one action at most (it sent 2))).', $names);
$ok('1a. retry: the task by its kind', $r === 'The Project Manager\'s decision runs once more, try 1 of 1: its last run stopped, and the No-go line says why.', $r);
$ok('1b. retry: clean', $clean($r), $r);
$r = $W('Retry 1 of 1: task #44 runs once more (No-go: HTTP 500).', $names);
$ok('1c. retry of a task not on this ticket: "Its task"', strpos($r, 'Its task runs once more, try 1 of 1') === 0 && $clean($r), $r);
$r = $W('Retry 1 of 1: task #7 runs once more (No-go: x).', $names);
$ok('1d. the Diagnostic by name', strpos($r, 'The Diagnostic runs once more') === 0, $r);

// 2. the No-go line block() writes before it
$r = $W('No-go: one action at most (it sent 2) (task #2: ' . SupportRun::DECIDE_PREFIX . '1: choose one)');
$ok('2a. No-go: its kind and why, flat', $r === 'The Project Manager\'s decision stopped with a No-go: it sent 2 actions, and one at most is taken.', $r);
$r = $W('No-go: Project Manager could not do it: HTTP 500 (task #2: ' . SupportRun::DECIDE_PREFIX . '1: choose one)');
$ok('2c. No-go: "<Role> could not do it" is said once (move 4239, 2)', $r === 'The Project Manager\'s decision stopped with a No-go: HTTP 500.', $r);
$r = $W('No-go: Project Manager (st-pm) could not do it: HTTP 500 (task #2: ' . SupportRun::DECIDE_PREFIX . '1: choose one)');
$ok('2c2. No-go: the lead dropped with the agent\'s code in it (the shape the decide run writes)', $r === 'The Project Manager\'s decision stopped with a No-go: HTTP 500.', $r);
$r = $W('No-go: the Batch lane could not do it: no tools (task #9: Write the build: the map and its tests)');
$ok('2d. No-go: the Batch lane\'s lead dropped too', $r === 'The task "Write the build" stopped with a No-go: no tools.', $r);
$r = $W('No-go: build job 5 failed: HTTP 500 (task #9: Write the build: the map and its tests)');
$ok('2b. No-go of a named task', $r === 'The task "Write the build" stopped with a No-go: build job 5 failed: HTTP 500.' && $clean($r), $r);

// 3. an Undo (2310's nit, 2939's 'line #15', 3177's staff code)
$r = $W('Applied (page, Ann Lee (TRV-0012)): undo: line #15: the Editor pick is undone (was: Ann Lee (TRV-0012)) (why: wrong person)');
$ok('3a. undo: who and what, no line number or staff code', $r === 'Undo by Ann Lee: the Editor pick is undone (was: Ann Lee). Why: wrong person.' && $clean($r), $r);
$r = $W('Applied (page, Project Manager): undo: line #3: Done-when back to "Item one". Next: Run the Diagnostic again, or Escalate the ticket');
$ok('3b. undo with its next step', $r === 'Undo by Project Manager: Done-when back to "Item one". Next: Run the Diagnostic again, or Escalate the ticket.' && $clean($r), $r);
$r = $W('Refused (page, Project Manager): undo: line #15 was already undone (line #22)');
$ok('3c. a refused Undo says nothing changed', $r === 'Project Manager\'s Undo was refused, so nothing changed: that line was already undone.' && $clean($r), $r);
$r = $W('Reopened: Undo of line #31 on TRV-20270101-00012 (a merge by code)');
$ok('3d. SupportSettle\'s reason: what was undone, the ticket number kept', $r === 'Reopened: Undo of a merge by code on TRV-20270101-00012' && $clean($r), $r);
$r = $W('Applied (code, the system): settle_undone: Undo of line #8 (a close by code: Work #2330 done)');
$ok('3e. a close by code: Work ticket kept, the line number gone', strpos($r, 'Undo of a close by code: Work #2330 done') !== false && $clean($r), $r);

// 4. task #N elsewhere, and line #N
$r = $W('Verify queued: the Done-when changed (line #12); it is sent when the ticket is back in Resolving.');
$ok('4a. a line number in brackets is dropped', $r === 'Verify queued: the Done-when changed; it is sent when the ticket is back in Resolving.', $r);
$r = $W('Stood down: task #9 was not sent, because its ticket was closed just before.', $names);
$ok('4b. task #N in a sentence: its kind, lower case', $r === 'Stood down: the task "Write the build" was not sent, because its ticket was closed just before.', $r);
$r = $W('Task #7 is already Running.', $names);
$ok('4c. at the start: capitalised', $r === 'The Diagnostic is already Running.', $r);

// 4d. the run's start, in the shape run() stores it ('Queued: ' . task . ' sent to ' . agent . "'s session (call …); …"; move 4239, 1): no ". sent to"
$r = $W('Queued: Write the build: the map and its tests sent to Builder\'s session (call st-9-270101171954); it shows Running once the run confirms its start.');
$ok('4d. Queued: the session first, the task by its kind, no call id', $r === 'Queued for the Builder\'s session: the task "Write the build"; it shows Running once the run confirms its start.' && $clean($r), $r);
$r = $W('Queued: ' . SupportRun::DECIDE_PREFIX . '1: choose one sent to Project Manager (st-pm)\'s session (call st-2-270101171954); it shows Running once the run confirms its start.');
$ok('4d2. Queued: a decide task, the agent without its code', $r === 'Queued for the Project Manager\'s session: the Project Manager\'s decision; it shows Running once the run confirms its start.', $r);
$r = $W('Stood down: Write the build (Builder, call st-9-270101171954, run 53151152236): its ticket was closed.');
$ok('4e. a call id in a list is left out', strpos($r, '(Builder, run 53151152236)') !== false, $r);

// 5. who: no internal id or staff code; a ticket number is never touched
$ok('5a. (st-pm) dropped', SupportRun::whoWords('Project Manager (st-pm)') === 'Project Manager');
$ok('5b. a staff code dropped', SupportRun::whoWords('Ann Lee (TRV-0012)') === 'Ann Lee');
$ok('5c. a plain name unchanged', SupportRun::whoWords('the system') === 'the system');
$r = $W('Linked to TRV-20270101-00012 (same cause).');
$ok('5d. a line with no record numbers is returned as it came', $r === 'Linked to TRV-20270101-00012 (same cause).', $r);

// 7. a person's words stay as written (move 4239, 3): the pass runs on system lines only; a page action's words and an Undo's why are never rewritten
$ok('7a. a reply is not a system line', !SupportRun::systemLine(['kind' => 'reply', 'body' => 'See line #12 (TRV-0012).']));
$ok('7b. a note is not a system line', !SupportRun::systemLine(['kind' => 'note']));
$ok('7c. an action and a status change are', SupportRun::systemLine(['kind' => 'action']) && SupportRun::systemLine(['kind' => 'status']));
$r = $W('Applied (page, Ann Lee (TRV-0012)): undo: line #15: the Editor pick is undone (was: Ann Lee (TRV-0012)) (why: see line #12 (TRV-0012))');
$ok('7d. an Undo\'s why is the person\'s, as written', $r === 'Undo by Ann Lee: the Editor pick is undone (was: Ann Lee). Why: see line #12 (TRV-0012).', $r);
$r = $W('Applied (page, Ann Lee (TRV-0012)): set_field: Done when: "task #4 passes (see line #12)"');
$ok('7e. a page action\'s words stay; only the name loses its code', $r === 'Applied (page, Ann Lee): set_field: Done when: "task #4 passes (see line #12)"', $r);

// 6. staffWords' own output is unchanged by the helper (taskKind)
$q = 'Applied (code, the system): question: task #4 stops: Question to Project Manager: task #4 (ADR check for this ticket, Support agent) stopped: run it again with what it needs, change it, or withdraw it?';
$ok('6. staffWords still names the Diagnostic', SupportRun::staffWords($q) === 'The Diagnostic stopped: run it again, change it, or withdraw it? Asked of the Project Manager.', SupportRun::staffWords($q));

echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
