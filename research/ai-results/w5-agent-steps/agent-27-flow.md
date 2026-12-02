Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'flow'];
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
        if ($step === 'flow') return $tk === 'work' && in_array($sg, ['planning', 'building'], true)   // the UI/UX Designers (27): a wireframe or flow, proposed once; a dismissal is final
            && !self::openProposal($pdo, (int) $t['id'], 'flow') && !self::dismissedBefore($pdo, (int) $t['id'], 'flow', 0) && self::flowFor($pdo, $t) !== null;
        return false;
    }
```

### flowFor (added, after sequenceFrom)
```php
    /**
     * The wireframe or flow a Work ticket needs (the Public UI/UX Designers' flow step, role 27), from its own record: the public
     * screens it names and its words. null when it names no screen, or already has a step asking for a wireframe or flow (a
     * person's or an accepted one). Code only, $0 (flow is not in STEP_AI: code only).
     */
    public static function flowFor(PDO $pdo, array $t): ?array
    {
        if ((string) ($t['ticket'] ?? 'work') !== 'work' || ($t['cleared_at'] ?? null) !== null || ($t['undone_at'] ?? null) !== null) return null;
        if (!in_array((string) ($t['stage'] ?? ''), ['planning', 'building'], true)) return null;
        $have = '';
        try { foreach (GaugeTasks::steps($pdo, (int) $t['id']) as $s) $have .= ' ' . $s['do_what'] . ' ' . $s['see']; } catch (Throwable $x) { return null; }
        $paths = []; foreach (TeamRoster::ticketTargets($t) as $tg) if (str_starts_with((string) $tg, 'path:')) $paths[] = substr((string) $tg, 5);
        $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? '')]);
        return self::flowFrom($paths, $text, $have);
    }
```

### flowFrom (added, after flowFor)
```php
    /**
     * flowFor's rule, without the database: the public screens (not /admin, not /api), a flow when it spans screens or its words
     * say so, else a wireframe; the step a person does, in the brand's tokens, at 390px, one clear next action. A screen in a
     * high-risk territory says its Tier 4 review sees the sketch (it moves nothing: a sketch only).
     * ASSUMPTION: the brand's tokens are named by the site's design files (TeamRoster's route 'design/'); no token file is attached
     * here, so the step names them in words and reads none.
     */
    public static function flowFrom(array $paths, string $text, string $haveSteps = ''): ?array
    {
        if (preg_match('/\b(wireframes?|flows?)\b/i', $haveSteps)) return null;
        $pub = [];
        foreach ($paths as $p) {
            $p = (string) preg_replace('#^(website|sync-storage)/#', '/', trim((string) $p)); $p = (string) (parse_url($p, PHP_URL_PATH) ?? $p);
            if ($p === '' || $p[0] !== '/' || str_starts_with($p, '/admin') || str_starts_with($p, '/api')) continue;
            $pub[$p] = true;
        }
        $pub = array_slice(array_keys($pub), 0, 5);
        if (!$pub && !preg_match('/\b(screens?|pages?|forms?|wireframes?|flows?|sign[- ]?up|checkout|onboarding|layout)\b/i', $text)) return null;
        $kind = count($pub) > 1 || preg_match('/\b(flows?|steps|sign[- ]?up|checkout|onboarding|journey)\b/i', $text) ? 'flow' : 'wireframe';
        $b = $pub ? self::touches(array_map(fn ($p) => 'path:' . $p, $pub)) : '';
        $do = $kind === 'flow'
            ? 'Draw the flow screen by screen' . ($pub ? ' (' . implode(' → ', $pub) . ')' : '') . ', in the brand\'s tokens, before it\'s built'
            : 'Sketch the wireframe of ' . ($pub ? implode(', ', $pub) : 'the screen it names') . ', in the brand\'s tokens, before it\'s built';
        $confirm = 'A person has the sketch: it fits 390px, uses only the brand\'s tokens, and each screen has one clear next action'
            . ($b !== '' ? '; it touches ' . lcfirst((string) (GaugeTasks::BOUNDARIES[$b] ?? $b)) . ', so its Tier 4 review sees the sketch' : '');
        return ['kind' => $kind, 'screens' => $pub, 'territory' => $b,
            'step' => ['do_what' => mb_substr($do, 0, 300), 'confirm' => mb_substr($confirm, 0, 300), 'see' => $pub ? mb_substr(implode(', ', $pub), 0, 200) : 'its words']];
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
                return self::log($pdo, $role, $id, $step, $seen, 'Opened task #' . $cid . ' to unstick it, in ' . $s['lane'] . '\'s lane', 'done', '', null,
                    'Withdraws task #' . $cid, ['withdraw' => $cid], 'task:' . $cid);
            }
            if ($step === 'flow') {   // proposes at every ceiling (STEP_AT); code only, $0; a person accepts it as a step on the ticket
                if (self::mode($pdo, 'flow') !== 'propose') return '';
                $f = self::flowFor($pdo, $t); if (!$f) return '';
                return self::log($pdo, $role, $id, $step, 'the screens it names and its words' . self::laneSeen($pdo, $t), 'Proposed a ' . $f['kind'] . ' step: ' . mb_substr($f['step']['do_what'], 0, 200), 'proposed', '', $f,
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

*Note for the session: in the stall branch's "Opened task #" line, copy the live file's exact text `'Opened task #' . $cid . ' to unstick it (' . $s['days'] . ' days at ' . $s['stage_name'] . '), in '` unchanged. Only the `flow` block is new.*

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
        if ($r['step'] === 'flow') {   // the wireframe or flow added as a new step, the accepting person's Edit; never over a step a person wrote
            $tid = (int) $r['task_id']; $t = GaugeTasks::task($pdo, $tid);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to add.');
            foreach (GaugeTasks::steps($pdo, $tid) as $x) if (preg_match('/\b(wireframes?|flows?)\b/i', $x['do_what'] . ' ' . $x['see'])) { $settle(); return 'Accepted, and left as a person wrote it: step ' . $x['pos'] . ' already asks for it.'; }
            $s = (array) ($p['step'] ?? []);
            // ASSUMPTION (not in the attached files): GaugeTasks::addStep(PDO $pdo, int $task, string $doWhat, string $confirm, string $see,
            // string $who, string $tz = ''): string appends one step at the end, logged in the ticket's History, and returns a line.
            // The session confirms its real name and signature; until then Accept refuses and changes nothing.
            if (!method_exists('GaugeTasks', 'addStep')) throw new RuntimeException('Adding a step isn\'t wired yet: add "' . mb_substr((string) ($s['do_what'] ?? ''), 0, 160) . '" by hand; the proposal stays open.');
            $msg = GaugeTasks::addStep($pdo, $tid, (string) ($s['do_what'] ?? ''), (string) ($s['confirm'] ?? ''), (string) ($s['see'] ?? ''), $who . ' (accepting system · ' . self::roleName($pdo, (string) $r['role']) . ')', $tz);
            $settle();
            return 'Accepted: the ' . (($p['kind'] ?? '') === 'flow' ? 'flow' : 'wireframe') . ' is a step on the ticket now. ' . $msg;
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
// tools/team-tests/team-flow-db.php — the Public UI/UX Designers' flow step (agent 27) against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:flow-test, reads what the step would propose, dismisses its own proposal, and
// withdraws the tickets at the end. It never switches the runner, never touches the ceiling or the tree, and makes no
// outside call or payment.
// Run on staging: php tools/team-tests/team-flow-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, as approved: proposes at every ceiling, $0, code only
check('flow is built', TeamRunner::built('flow'));
check('flow proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['flow'])) === ['propose']);
check('flow costs $0', (TeamRunner::STEP_COST_MICROS['flow'] ?? -1) === 0);
check('flow is code only (no API, no session)', TeamRunner::route('flow', true) === 'code' && TeamRunner::route('flow', false) === 'none');
check('flow\'s row is unchanged', TeamRunner::STEPS['flow'] === ['ux-prototyper', 'Proposes the wireframe or flow a ticket needs, in the brand\'s tokens, as a step for a person', 'team.flow', ['min' => 'staff', 'depts' => []]]);

// the rule without the database
$w = TeamRunner::flowFrom(['/place/landmark.php'], 'Fix the landmark card');
check('one public screen: a wireframe', ($w['kind'] ?? '') === 'wireframe' && ($w['screens'] ?? []) === ['/place/landmark.php']);
check('its step says the brand\'s tokens and 390px', str_contains($w['step']['do_what'] ?? '', 'brand\'s tokens') && str_contains($w['step']['confirm'] ?? '', '390px'));
$f = TeamRunner::flowFrom(['/market/cart.php', '/market/order.php'], 'Cart to order');
check('two screens: a flow', ($f['kind'] ?? '') === 'flow');
check('a money screen names its territory', ($f['territory'] ?? '') === 'money');
check('admin and api only, no screen words: nothing', TeamRunner::flowFrom(['/admin/config/team', '/api/domains.php'], 'Tidy a helper') === null);
check('words alone: the screen it names', (TeamRunner::flowFrom([], 'The sign-up form is confusing')['kind'] ?? '') === 'flow');
check('a step already asks for a wireframe: nothing', TeamRunner::flowFrom(['/place/landmark.php'], 'x', ' Sketch the wireframe ') === null);
check('website/ paths read as public pages', (TeamRunner::flowFrom(['website/faq.php'], 'x')['screens'] ?? []) === ['/faq.php']);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'flow-tests'; $made = [];

$a = GaugeTasks::add($pdo, 'area:flow-test', 'Flow test: the account page /user/accounts.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
$t = GaugeTasks::task($pdo, $a);
$p = TeamRunner::flowFor($pdo, $t);
check('a ticket naming a public page gets a proposal', $p !== null && in_array('/user/accounts.php', $p['screens'], true));
check('its privacy page is named for the Tier 4 review', ($p['territory'] ?? '') === 'privacy');
check('applies: flow has work on it', TeamRunner::applies($pdo, 'flow', $t));

$b = GaugeTasks::add($pdo, 'area:flow-test', 'Flow test: rotate a log ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
check('a ticket naming no screen: no work', !TeamRunner::applies($pdo, 'flow', GaugeTasks::task($pdo, $b)));

// a person's ticket is never worked (test data only, on staging)
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

// a run, when the role is on the Team and allowed: a proposal only, then dismissed by a person
$role = TeamRoster::bySlug($pdo, 'ux-prototyper');
if ($role && TeamRoster::can($role, 'team.flow', ['min' => 'staff', 'depts' => []])[0]) {
    $line = TeamRunner::run($pdo, GaugeTasks::task($pdo, $a), 'flow', $role);
    $r = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
    check('run: proposed, never done', ($r['state'] ?? '') === 'proposed' && $line !== '');
    check('run: the proposal carries a step', (json_decode((string) ($r['proposal'] ?? ''), true)['step']['do_what'] ?? '') !== '');
    check('run: one open proposal holds the next', !TeamRunner::applies($pdo, 'flow', GaugeTasks::task($pdo, $a)));
    TeamRunner::dismiss($pdo, (int) $r['id'], $who);
    check('dismissed: never proposed again', !TeamRunner::applies($pdo, 'flow', GaugeTasks::task($pdo, $a)));
    $undo = false; try { TeamRunner::undo($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $undo = true; }
    check('a proposal has nothing to undo', $undo);
} else echo "SKIP: ux-prototyper has no level yet (set on Permissions), run checks skipped\n";

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'flow-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the UI/UX Designers' "flow" suggestion on a ticket mean?
When a Work ticket at Planning or Building names a page that visitors, members or businesses see, or talks about a screen, form or sign-up, the Public UI/UX Designers suggest one step for a person. For one screen, the step is to sketch its wireframe. For several screens, it is to draw the flow screen by screen. Either way the sketch uses the brand's tokens, fits a 390px phone, and gives each screen one clear next action. If a screen touches a high-risk area such as orders or privacy, the suggestion says that its Tier 4 review will see the sketch. The suggestion changes nothing until you press Accept, which adds the step to the ticket as your edit, kept in its History. Dismiss leaves the ticket as it is, and the suggestion is not made again on that ticket. It never takes a ticket someone has, never changes a step a person wrote, never touches money, and costs nothing because it reads only our own records.

## release.json
```json
{
  "ticket": "Agent online 27 (wave 3): Public UI/UX Designers (27), step flow",
  "title": "The UI/UX Designers propose a ticket's wireframe or flow",
  "why": "Agent 27's approved row in team-agents-rules.md: proposes the wireframe or flow a ticket needs, in the brand's tokens, as a step for a person; proposes at every ceiling; $0. Its rule entries are already live (release #346), so the Founder's approval and the fingerprint stay.",
  "changes": [
    {"what": "Names flow in BUILT, so the Team pages list it as working", "where": "app/lib/TeamRunner.php: BUILT"},
    {"what": "flow has work on an open Work ticket at Planning or Building that names a public screen and has no wireframe or flow step yet, no open proposal, and no earlier dismissal", "where": "app/lib/TeamRunner.php: applies()"},
    {"what": "The rule in code (flowFor, flowFrom): public screens, wireframe or flow, a step in the brand's tokens at 390px with one clear next action, and the Tier 4 note when a screen touches a territory", "where": "app/lib/TeamRunner.php: flowFor(), flowFrom() (added)"},
    {"what": "The run logs a proposal only, through self::log, at every ceiling", "where": "app/lib/TeamRunner.php: run()"},
    {"what": "Accept adds the step as the accepting person's Edit, never over a person's step; it refuses and changes nothing until GaugeTasks::addStep is confirmed", "where": "app/lib/TeamRunner.php: accept()"},
    {"what": "Database test on staging", "where": "tools/team-tests/team-flow-db.php (added)"},
    {"what": "Staff FAQ entry", "where": "app/ui/faq.md"}
  ],
  "notes": "Nothing in ruleData() changes, so the fingerprint stays. There is no migration and no new SQL UPDATE or DELETE. The step calls no outside service and no paid AI. undo() is unchanged: a proposal has nothing to undo, and an accepted step is the person's own Edit. The session gives ux-prototyper the level Staff (no department) under the Founder's 2026-11-28 ruling and sets its Works words."
}
```

## Not verified
- GaugeTasks::addStep is an assumption. Until the session confirms it, Accept refuses.
- Nothing was run: not the test, not php -l, not the zip check.
- The fingerprint was not recomputed after the edit.
- I did not check whether GaugeTasks::add defaults to stage 'planning' and ticket 'work'.
- No token file is attached, so "the brand's tokens" is named in words only.