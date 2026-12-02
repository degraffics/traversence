Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'privacy'];
```

### PRIVACY_SOURCE (added, after PM_SOURCE)
```php
    /** The source line the Privacy Guards' check tickets carry (one per ticket; a person's Accept opens it). Not a rule: not in ruleData. */
    public const PRIVACY_SOURCE = 'the Privacy Guards (privacy check of task #';
```

### applies (changed)
```php
    /** Does this step have work on this ticket? */
    public static function applies(PDO $pdo, string $step, array $t): bool
    {
        if (!self::built($step)) return false;   // a rule entry without its code: nothing to do until its agent's release
        $tk = (string) ($t['ticket'] ?? 'work'); $sg = (string) ($t['stage'] ?? '');
        if ($step === 'gate') return $tk === 'work' && $sg === 'planning' && !self::openProposal($pdo, (int) $t['id'], 'gate')
            && (GaugeTasks::gate($pdo, $t) === [] || (self::mode($pdo, 'gate') === 'act' && self::takesItself($pdo, $t) && GaugeTasks::gate($pdo, $t) === ['someone to have it (Take it)']));
        if ($step === 'handoff') return $tk === 'work' && $sg === 'building' && trim((string) $t['goal']) !== '' && trim((string) ($t['build_brief'] ?? '')) === '' && (string) $t['rel'] === '';
        if ($step === 'audit') return false;   // the audit is its own daily job, not one ticket's step
        if ($step === 'brief') { if ($tk !== 'resolution' || $sg !== 'brief') return false; return self::briefDraft($pdo, $t) !== []; }
        if ($step === 'sequence') return $tk === 'work' && in_array($sg, ['planning', 'building'], true) && (int) ($t['priority'] ?? 0) === 0
            && !self::openProposal($pdo, (int) $t['id'], 'sequence') && !self::dismissedBefore($pdo, (int) $t['id'], 'sequence', 0) && self::sequenceFor($pdo, $t) !== null;
        if ($step === 'stall') return $tk === 'work' && !self::openProposal($pdo, (int) $t['id'], 'stall') && self::stallFor($pdo, $t) !== null;
        // the Privacy Guards (role 25): a Work ticket before it ships, one proposal per ticket ever (open, accepted or dismissed), never
        // a Resolution ticket (the Founder answers those), never one whose check ticket is already open
        if ($step === 'privacy') return $tk === 'work' && in_array($sg, ['planning', 'building'], true) && !self::openProposal($pdo, (int) $t['id'], 'privacy')
            && !self::settledBefore($pdo, (int) $t['id'], 'privacy') && self::privacyTicket($pdo, (int) $t['id']) === 0 && self::privacyFor($pdo, $t) !== null;
        return false;
    }
```

### run (changed)
```php
    /** Do the step, log it, and return the line. */
    public static function run(PDO $pdo, array $t, string $step, array $role): string
    {
        self::ensure($pdo);
        [, $name, $action, $def] = self::STEPS[$step];
        $who = TeamRoster::actor($role); $id = (int) $t['id'];
        [$ok, $no] = TeamRoster::can($role, $action, $def);
        if (!$ok) return self::log($pdo, $role, $id, $step, 'its permissions', '', 'refused', $no . ' (Permissions: ' . $action . ')');
        $cost = (int) (self::STEP_COST_MICROS[$step] ?? 0);   // the spending limit per agent (Piece 3, P3-4)
        if ($cost > 0 && self::spentThisMonth($pdo, (string) $role['slug']) + $cost > self::spendLimit($pdo, (string) $role['slug']))
            return self::log($pdo, $role, $id, $step, 'its spending limit', '', 'refused', 'It would spend $' . number_format($cost / 1e6, 2) . ', over this month\'s limit for ' . $role['name'] . ' ($' . number_format(self::spendLimit($pdo, (string) $role['slug']) / 1e6, 2) . ').');
        try {
            if ($step === 'gate' && self::mode($pdo, 'gate') === 'propose') {   // at Planning: a proposal a person accepts (Jason, 2026-11-25)
                return self::log($pdo, $role, $id, $step, 'its goal, Done when, decisions and owner' . self::laneSeen($pdo, $t), 'Proposed: ready for Building (its gate passes)', 'proposed', '', ['move' => 'building'], 'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
            if ($step === 'gate') {
                $took = trim((string) $t['owner']) === '' && self::takesItself($pdo, $t);   // an audit-raised ticket: it takes it first
                if ($took) $pdo->prepare('UPDATE control_gauge_tasks SET owner = ?, owner_at = UTC_TIMESTAMP() WHERE id = ? AND owner = \'\'')->execute([mb_substr($who, 0, 80), $id]);
                try { $msg = GaugeTasks::move($pdo, $id, 'building', $who, 'its gate passed: a goal, Done when, its decisions and someone who has it'); }
                catch (RuntimeException $x) { if ($took) $pdo->prepare('UPDATE control_gauge_tasks SET owner = \'\', owner_at = NULL WHERE id = ?')->execute([$id]); throw $x; }
                return self::log($pdo, $role, $id, $step, 'its goal, Done when, decisions and owner' . self::laneSeen($pdo, $t), ($took ? 'Took it (the audit raised it); ' . lcfirst($msg) : $msg), 'done', '', null,
                    $took ? 'Moves it back to Planning and gives it back to nobody' : 'Moves it back to Planning', $took ? ['to' => 'planning', 'owner' => ''] : ['to' => 'planning'], 'task:' . $id);
            }
            if ($step === 'handoff') {
                $brief = self::buildBrief($pdo, $t);
                $was = (string) $t['owner'];
                $pdo->prepare('UPDATE control_gauge_tasks SET build_brief = ?, owner = ?, owner_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$brief, mb_substr($who, 0, 80), $id]);
                $to = self::briefFor($pdo, ['build_brief' => $brief] + $t);   // Implementation on: straight to a build session (Jason, 2026-11-25), behind the fence (P3-6)
                $said = $to === 'build' ? 'straight to a build session' : ($to === 'founder' ? 'front end: waiting for you (it reaches a public page: ' . mb_substr(implode(', ', self::frontOf($pdo, ['build_brief' => $brief] + $t)), 0, 160) . ')' : 'with the session manager');
                ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' build brief written; ' . $said . ' (hourly report, build-requests.json)', $who);
                return self::log($pdo, $role, $id, $step, 'its scope, decisions and steps' . ($to !== 'session manager' ? ', and how far it reaches (the fence)' : ''), 'Wrote its build brief; ' . $said . ' at the next hourly report', 'done', '', null,
                    'Takes the brief back and gives the ticket back to ' . ($was !== '' ? $was : 'nobody'), ['owner' => $was], 'task:' . $id);
            }
            if ($step === 'brief') {
                $d = self::briefDraft($pdo, $t);
                return self::log($pdo, $role, $id, $step, 'its words, its decisions and the boundary', 'Proposed ' . count($d) . ' part' . (count($d) === 1 ? '' : 's') . ' of its brief: ' . implode(', ', array_map(fn ($k) => strtolower(GaugeTasks::BRIEF[$k][0]), array_keys($d))), 'proposed', '', $d,
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
            if ($step === 'sequence') {   // code settles it (STEP_AI: code only), or applies() gave it no work
                $s = self::sequenceFor($pdo, $t); if (!$s) return '';
                return self::log($pdo, $role, $id, $step, 'what it depends on' . self::laneSeen($pdo, $t), 'Proposed: Priority ' . $s[0] . ' (' . $s[1] . ')', 'proposed', '', ['priority' => $s[0], 'why' => $s[1]],
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
            if ($step === 'stall') {
                $s = self::stallFor($pdo, $t); if (!$s) return '';
                $seen = 'its stage, its age and its gate' . self::laneSeen($pdo, $t);
                if ($s['level'] === 'session') {   // code couldn't unstick it: the next rung of STEP_AI (the API only once its counter is live)
                    $via = self::route('stall', false);
                    $ask = self::prompt('stall', ['id' => $id, 'what' => (string) $t['what'], 'stage' => $s['stage_name'], 'days' => $s['days'], 'priority' => (int) ($t['priority'] ?? 0),
                        'lane' => $s['lane'], 'missing' => implode(', ', $s['missing']), 'child' => $s['child'], 'adrs' => implode(', ', array_map(fn ($a) => $a['adr'], GaugeTasks::adrs($pdo, $id)))]);
                    return self::log($pdo, $role, $id, $step, $seen, 'Asked a ' . ($via === 'api' ? 'focused API call' : 'session') . ': still stuck ' . $s['days'] . ' days at ' . $s['stage_name'] . ', and its Unstick ticket (task #' . $s['child'] . ') too', 'proposed', '',
                        ['route' => $via === 'api' ? 'api' : 'session', 'child' => (int) $s['child'], 'ask' => $ask], 'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
                }
                $u = self::unstickWords($t, $s);
                if (self::mode($pdo, 'stall') === 'propose')
                    return self::log($pdo, $role, $id, $step, $seen, 'Proposed: open "' . mb_substr($u['what'], 0, 120) . '" in its lane', 'proposed', '', ['unstick' => $u], 'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
                $cid = self::unstick($pdo, $t, $u, $who);
                return self::log($pdo, $role, $id, $step, $seen, 'Opened task #' . $cid . ' to unstick it (' . $s['days'] . ' days at ' . $s['stage_name'] . '), in ' . $s['lane'] . '\'s lane', 'done', '', null,
                    'Withdraws task #' . $cid, ['withdraw' => $cid], 'task:' . $cid);
            }
            if ($step === 'privacy') {   // proposes at every ceiling (STEP_AT), code only, $0: it reads the ticket's own record and changes nothing
                $c = self::privacyFor($pdo, $t); if (!$c) return '';
                $areas = implode(' and ', array_map(fn ($a) => GaugeTasks::BOUNDARIES[$a] ?? $a, $c['areas']));
                return self::log($pdo, $role, $id, $step, 'what it names: its files, pages, tables and words' . self::laneSeen($pdo, $t),
                    'Proposed: a privacy and 0066 check (' . $areas . ', by its ' . $c['by'] . '; ' . count($c['surfaces']) . ' surface' . (count($c['surfaces']) === 1 ? '' : 's') . ' to check)', 'proposed', '',
                    ['check' => $c], 'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### privacyFor (added, after sessionAsks)
```php
    /**
     * The Privacy Guards' check for a ticket (role 25, decisions/0066 and 0180 §4's nations and privacy territories), from its own
     * record: ['areas', 'by' (targets|words), 'surfaces', 'checks'], or null when it touches neither. No AI, no outside call.
     * ASSUMPTION: HeldNames' own functions are not in the attached files, so this never reads or prints a held name; it names
     * where one could show, and the person who works the check ticket compares against HeldNames there.
     */
    public static function privacyFor(PDO $pdo, array $t): ?array
    {
        try {
            $targets = TeamRoster::ticketTargets($t);
            $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? ''), (string) ($t['build_brief'] ?? '')]);
            if (self::privacyFrom($targets, $text, []) === null) return null;
            return self::privacyFrom($targets, $text, self::frontOf($pdo, $t));   // its public surfaces, only once it touches the area
        } catch (Throwable $x) { return null; }
    }
```

### privacyFrom (added, after privacyFor)
```php
    /** privacyFor's rule, without the database: the nations (0066) and privacy territories by targets first, then by words. */
    public static function privacyFrom(array $targets, string $text, array $front): ?array
    {
        $hit = []; $surf = [];
        foreach ($targets as $tg) { $b = self::touches([(string) $tg]); if ($b === 'nations' || $b === 'privacy') { $hit[$b] = true; $surf[] = (string) $tg; } }
        $words = []; foreach (['nations', 'privacy'] as $b) if (preg_match(self::TIER5_WORDS[$b], $text)) $words[$b] = true;
        if (!$hit && !$words) return null;
        $areas = array_keys($hit + $words);
        foreach ($front as $f) $surf[] = 'public: ' . (string) $f;
        $checks = [];
        if (in_array('nations', $areas, true)) $checks[] = 'No held name (decisions/0066; HeldNames, /api/held-hashes.php) is shown, sent, logged or cached on any surface listed';
        if (in_array('privacy', $areas, true)) $checks[] = 'No personal detail (email address, phone number, a test account) reaches a page a visitor, member or business sees, an API answer or a log';
        if ($front) $checks[] = 'Each public surface is checked in its page, its API answer and its page source, not only on screen';
        if (!$hit) $checks[] = 'Only its words suggest it (no file, page or table named): a person confirms whether it touches the area at all';
        return ['areas' => $areas, 'by' => $hit ? 'targets' : 'words', 'surfaces' => array_slice(array_values(array_unique($surf)), 0, 12), 'checks' => $checks];
    }
```

### privacyTicket (added, after privacyFrom)
```php
    /** The open check ticket a person's Accept opened for this ticket (PRIVACY_SOURCE), or 0. */
    public static function privacyTicket(PDO $pdo, int $task): int
    {
        try { $st = $pdo->prepare("SELECT id FROM control_gauge_tasks WHERE parent_id = ? AND source = ? AND kind = 'fix' AND undone_at IS NULL AND cleared_at IS NULL ORDER BY id LIMIT 1");
            $st->execute([$task, self::PRIVACY_SOURCE . $task . ')']); return (int) $st->fetchColumn(); } catch (Throwable $x) { return 0; }
    }
```

### settledBefore (added, after dismissedBefore)
```php
    /** Was this step's proposal on this ticket ever settled (accepted or dismissed)? One proposal per ticket. */
    private static function settledBefore(PDO $pdo, int $task, string $step): bool
    {
        try { $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = ? AND state = 'proposed' AND settled_at IS NOT NULL LIMIT 1"); $st->execute([$task, $step]); return (bool) $st->fetchColumn(); } catch (Throwable $x) { return false; }
    }
```

### accept (changed)
```php
    /** Accept a proposal: a move made as the person who accepts (through its gate), or a brief's parts applied as their Edit (History kept, only where still empty). */
    public static function accept(PDO $pdo, int $rid, string $who, string $tz = ''): string
    {
        $r = self::get($pdo, $rid); if (!$r || $r['state'] !== 'proposed') throw new RuntimeException('That isn\'t a proposal.');
        if ($r['settled_at'] !== null) throw new RuntimeException('It\'s already ' . ($r['undone_at'] !== null ? 'dismissed' : 'accepted') . '.');
        $p = json_decode((string) $r['proposal'], true) ?: [];
        $settle = function () use ($pdo, $rid, $who) { $pdo->prepare('UPDATE team_runs SET settled_at = UTC_TIMESTAMP(), settled_by = ? WHERE id = ?')->execute([mb_substr($who, 0, 80), $rid]); };
        if ($r['step'] === 'gate') {
            $msg = GaugeTasks::move($pdo, (int) $r['task_id'], (string) ($p['move'] ?? 'building'), $who, 'accepting the Project Manager\'s proposal (run #' . $rid . ')', $tz);
            $pdo->prepare('UPDATE team_runs SET settled_at = UTC_TIMESTAMP(), settled_by = ? WHERE id = ?')->execute([mb_substr($who, 0, 80), $rid]);
            return 'Accepted: ' . $msg;
        }
        if ($r['step'] === 'sequence') {   // a priority applied as the accepting person's Edit, only where nobody set one
            $t = GaugeTasks::task($pdo, (int) $r['task_id']); if (!$t) throw new RuntimeException('That task isn\'t in the queue.');
            if ((int) ($t['priority'] ?? 0) > 0) { $settle(); return 'Accepted, and left as a person set it: Priority ' . (int) $t['priority'] . '.'; }
            $msg = GaugeTasks::edit($pdo, (int) $r['task_id'], ['priority' => (string) (int) ($p['priority'] ?? 0)], $who . ' (accepting system · Project Manager)', $tz);
            $settle();
            return 'Accepted: Priority ' . (int) ($p['priority'] ?? 0) . '. ' . $msg;
        }
        if ($r['step'] === 'stall') {
            if (($p['route'] ?? '') !== '') {   // the person takes the question to a session (or the session manager answers it)
                $settle();
                ControlLog::add($pdo, 'control', '', 'Task #' . (int) $r['task_id'] . ' taken to a ' . ($p['route'] === 'api' ? 'focused API call' : 'session') . ' with the Project Manager\'s question (run #' . $rid . ')', $who, '', $tz);
                return 'Accepted: the Project Manager\'s question goes with it. Its answer is recorded on the ticket.';
            }
            $t = GaugeTasks::task($pdo, (int) $r['task_id']);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to unstick.');
            $cid = self::unstick($pdo, $t, (array) ($p['unstick'] ?? []), $who, $tz);
            $settle();
            return 'Accepted: task #' . $cid . ' opened to unstick it, in its lane.';
        }
        if ($r['step'] === 'privacy') {   // the person's own act: a new, unowned check ticket under it (its lane by parent); the ticket's words are never touched
            $tid = (int) $r['task_id']; $t = GaugeTasks::task($pdo, $tid);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to check.');
            if ($cid = self::privacyTicket($pdo, $tid)) { $settle(); return 'Accepted: its check is already task #' . $cid . '.'; }
            $c = (array) ($p['check'] ?? []);
            $why = 'Check before it ships: ' . implode('; ', array_map('strval', (array) ($c['checks'] ?? []))) . '. Surfaces: ' . (implode(', ', array_map('strval', (array) ($c['surfaces'] ?? []))) ?: 'none named') . '. Proposed by the Privacy & Decision 0066 Guards (role 25), run #' . $rid . '.';
            // ASSUMPTION: GaugeTasks::add's why takes this length; capped as applyRefusals caps its words
            $cid = GaugeTasks::add($pdo, (string) $t['gauge'], 'Privacy and 0066 check for task #' . $tid . ': ' . mb_substr((string) $t['what'], 0, 160), mb_substr($why, 0, 380), self::PRIVACY_SOURCE . $tid . ')', $who, 0, $tz, 'work', $tid);
            $settle();
            return 'Accepted: task #' . $cid . ' opened for the privacy and 0066 check, in its lane. Withdraw it on the queue to take it back.';
        }
        $b = GaugeTasks::brief($pdo, (int) $r['task_id']) ?? []; $n = 0; $kept = [];
        foreach ($p as $k => $v) { if (trim((string) ($b[$k] ?? '')) !== '') { $kept[] = strtolower(GaugeTasks::BRIEF[$k][0]); continue; } GaugeTasks::briefEdit($pdo, (int) $r['task_id'], $k, (string) $v, $who . ' (accepting ' . TeamRoster::actor(['name' => self::roleName($pdo, (string) $r['role'])]) . ')', $tz); $n++; }
        $pdo->prepare('UPDATE team_runs SET settled_at = UTC_TIMESTAMP(), settled_by = ? WHERE id = ?')->execute([mb_substr($who, 0, 80), $rid]);
        return 'Accepted: ' . $n . ' part' . ($n === 1 ? '' : 's') . ' of the brief filled, kept in its History.' . ($kept ? ' Left as a person wrote it: ' . implode(', ', $kept) . '.' : '');
    }
```

## Test
```php
<?php
// tools/team-tests/team-privacy-db.php — agent 08's privacy step (Privacy & Decision 0066 Guards, role 25). Its rules and pure rule
// anywhere; against a database ON STAGING ONLY: its own tickets on gauge area:privacy-test, withdrawn at the end. It never switches
// the runner, never touches the ceiling, the tree or the roster, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-privacy-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its row, as approved (nothing in ruleData changed)
$s = TeamRunner::STEPS['privacy'];
check('rule: role privacy-guards, team.privacy, Staff, no department', $s[0] === 'privacy-guards' && $s[2] === 'team.privacy' && $s[3] === ['min' => 'staff', 'depts' => []]);
check('rule: proposes at every ceiling', array_values(array_unique(TeamRunner::STEP_AT['privacy'])) === ['propose'] && count(TeamRunner::STEP_AT['privacy']) === 4);
check('rule: costs $0, code only', TeamRunner::STEP_COST_MICROS['privacy'] === 0 && !isset(TeamRunner::STEP_AI['privacy']) && TeamRunner::route('privacy', true) === 'code');
check('built: privacy is named in BUILT', TeamRunner::built('privacy'));

// the rule without a database
$a = TeamRunner::privacyFrom(['path:/admin/nations.php'], 'fix a label', []);
check('pure: a nations page → 0066 by targets', $a !== null && $a['areas'] === ['nations'] && $a['by'] === 'targets');
check('pure: names the held-names check', $a !== null && str_contains(implode(' ', $a['checks']), 'held name'));
$b = TeamRunner::privacyFrom([], 'a personal email address shows', []);
check('pure: words only → privacy, by words, a person confirms', $b !== null && $b['by'] === 'words' && str_contains(implode(' ', $b['checks']), 'Only its words'));
check('pure: neither area → nothing', TeamRunner::privacyFrom(['path:/faq.php'], 'fix a typo', []) === null);
$c = TeamRunner::privacyFrom(['table:users'], '', ['website/place/x.php']);
check('pure: public surfaces listed', $c !== null && in_array('public: website/place/x.php', $c['surfaces'], true) && in_array('table:users', $c['surfaces'], true));

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'privacy-tests'; $made = [];

$n = GaugeTasks::add($pdo, 'area:privacy-test', 'Privacy test: a name shows on /admin/nations.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $n;
$t = GaugeTasks::task($pdo, $n);
check('applies: a Work ticket naming a nations page', TeamRunner::applies($pdo, 'privacy', $t));
$plain = GaugeTasks::add($pdo, 'area:privacy-test', 'Privacy test: fix a typo on /faq.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $plain;
check('applies: not a ticket outside both areas', !TeamRunner::applies($pdo, 'privacy', GaugeTasks::task($pdo, $plain)));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $n]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $n)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$n]);
$t = GaugeTasks::task($pdo, $n);

// a run as the role would be (an array only: the roster is not touched)
$role = ['slug' => 'privacy-guards', 'name' => 'Privacy & Decision 0066 Guards', 'status' => 'active', 'kind' => 'keeper', 'acts_level' => 'staff', 'acts_dept' => '', 'reports_to' => ''];
TeamRunner::run($pdo, $t, 'privacy', $role);
$r = TeamRunner::runs($pdo, $n, 1)[0] ?? [];
check('run: a proposal, never an action', ($r['state'] ?? '') === 'proposed' && ($r['step'] ?? '') === 'privacy');
check('run: proposal carries checks and surfaces', isset(json_decode((string) ($r['proposal'] ?? ''), true)['check']['checks']));
$after = GaugeTasks::task($pdo, $n);
check('run: the ticket\'s words and owner unchanged', $after['what'] === $t['what'] && $after['why'] === $t['why'] && (string) $after['owner'] === '');
check('applies: not again while its proposal is open', !TeamRunner::applies($pdo, 'privacy', $after));
$undone = false; try { TeamRunner::undo($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $undone = true; }
check('undo: a proposal has none (Accept or Dismiss)', $undone);

// a person accepts: one check ticket under it, unowned
$msg = TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who);
$cid = TeamRunner::privacyTicket($pdo, $n); if ($cid) $made[] = $cid;
$ct = $cid ? GaugeTasks::task($pdo, $cid) : null;
check('accept: opens one check ticket', $cid > 0 && str_contains($msg, '#' . $cid));
check('accept: a child of the ticket, nobody has it', $ct && (int) $ct['parent_id'] === $n && trim((string) $ct['owner']) === '');
$twice = false; try { TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $twice = true; }
check('accept: a second Accept is refused', $twice);
check('applies: never again once settled', !TeamRunner::applies($pdo, 'privacy', GaugeTasks::task($pdo, $n)));

// dismissed elsewhere: nothing changes
$d = GaugeTasks::add($pdo, 'area:privacy-test', 'Privacy test: users table email address ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $d;
TeamRunner::run($pdo, GaugeTasks::task($pdo, $d), 'privacy', $role);
$dr = TeamRunner::runs($pdo, $d, 1)[0] ?? [];
TeamRunner::dismiss($pdo, (int) ($dr['id'] ?? 0), $who);
check('dismiss: no check ticket, no second proposal', TeamRunner::privacyTicket($pdo, $d) === 0 && !TeamRunner::applies($pdo, 'privacy', GaugeTasks::task($pdo, $d)));

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'privacy-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Privacy & Decision 0066 Guards' "privacy" suggestion on a Work ticket mean?
When a Work ticket at Planning or Building names a page, file, table or words in the nations (decisions/0066) or privacy areas, the Privacy & Decision 0066 Guards suggest a check. The suggestion lists the areas, every place a held name or a personal detail could show (including public pages the change reaches), and what to look for. It never shows a held name itself. It changes nothing until you press Accept. Accept opens one unowned check ticket under yours, in the same lane, and your ticket's words and owner stay as they are. Dismiss leaves everything unchanged. Each ticket gets this suggestion once. To take an accepted check back, withdraw the check ticket on the queue. The step costs nothing and calls no outside service or paid AI.

## release.json
```json
{
  "ticket": "Agent online 08 (wave 2): Privacy & Decision 0066 Guards (25)",
  "title": "The Privacy Guards' privacy step: proposes a privacy and 0066 check for a ticket",
  "why": "Its rule entry (STEPS, STEP_AT, STEP_COST_MICROS) is already approved in the decision tree; this release adds only the step's code and names it in BUILT, so the fingerprint stays. It proposes at every ceiling, costs $0 and uses our own records only.",
  "changes": [
    {"what": "BUILT names privacy; PRIVACY_SOURCE added (not in ruleData)", "where": "app/lib/TeamRunner.php"},
    {"what": "applies(): privacy branch for Work tickets at Planning or Building that touch nations or privacy, once per ticket", "where": "app/lib/TeamRunner.php"},
    {"what": "run(): privacy branch proposes the check through self::log (proposed, never done)", "where": "app/lib/TeamRunner.php"},
    {"what": "privacyFor, privacyFrom, privacyTicket, settledBefore added", "where": "app/lib/TeamRunner.php"},
    {"what": "accept(): privacy opens one unowned child check ticket as the accepting person", "where": "app/lib/TeamRunner.php"},
    {"what": "Test: rules, pure rule, and staging database checks", "where": "tools/team-tests/team-privacy-db.php"},
    {"what": "FAQ entry for staff", "where": "app/ui/faq.md"}
  ],
  "notes": "DRAFT: not run, not tested, not zip-checked. No migration, no new UPDATE or DELETE on records. The role's Permissions level (Staff, no department) and its Works words are set by the session. Undo is unchanged: the step never acts. An accepted check ticket is withdrawn on the queue."
}
```

## Not verified
- None of this was run: the fingerprint, the tests or the zip check.
- `GaugeTasks::add`'s `why` length limit and the default stage of a new ticket are assumed.
- `Access::canAs` may refuse the test's array role. The run would then log "refused", and the run checks would fail.
- `frontOf` without a reach map lists every non-admin file as a public surface.
- The test leaves its `team_runs` rows on staging. Only its tickets are withdrawn.