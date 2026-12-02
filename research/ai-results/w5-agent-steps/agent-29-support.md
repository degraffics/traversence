Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'support'];
```

### SUPPORT_FRICTION (added, after PM_SOURCE)
```php
    /**
     * The Customer Support Specialists' step (role 18, decisions/0180 appendix; handoffs/team-agents-rules.md row 29): the frictions
     * code reads in a member's or business's report, in order, key => [pattern, its name, the answer's words]. Wording, not rules:
     * not in ruleData. An answer never promises money or moves it: a payment friction goes to a person.
     */
    public const SUPPORT_FRICTION = [
        'payment' => ['/\b(payments?|paid|charged?|charges|refunds?|invoices?|billing|card declined)\b/i', 'paying',
            'Thank you for telling us. A person on our team looks at your payment with you; this answer charges, refunds or changes nothing.'],
        'sign-in' => ['/\b(sign(ed)?[ -]?in|log(ged)?[ -]?in|password|locked out|verification code|two[- ]step)\b/i', 'signing in',
            'Thank you for telling us. Signing in got in your way. Try "Forgot password" on the sign-in page; if the code still doesn\'t come, reply here and a person helps you in.'],
        'order' => ['/\b(orders?|proofs?|delivery|shipped|shipping|fulfil+ment|work orders?)\b/i', 'orders',
            'Thank you for telling us. A person on our team checks your order\'s proof and progress and writes back with where it stands.'],
        'listing' => ['/\b(listings?|claim(ed|ing)?|storefront|business page|opening hours)\b/i', 'business listings',
            'Thank you for telling us. A person on our team checks the listing with you; nothing on it changes until you say so.'],
        'broken' => ['/\b(errors?|broken|blank page|404|(doesn\'t|won\'t|didn\'t) load|crash(es|ed)?|stuck)\b/i', 'pages that don\'t load',
            'Thank you for telling us. That page didn\'t work as it should. We\'re looking at it, and a person writes back when it\'s fixed.'],
        'finding' => ['/\b(can\'t find|cannot find|where (is|do i)|confus(ing|ed)|unclear|hard to)\b/i', 'finding your way',
            'Thank you for telling us. It was harder to find than it should be. A person writes back with the way there, and we note where it lost you.'],
    ];
    /** This many open reports with the same friction make the proposal a standing notice instead of one answer (wording, not a rule). */
    public const SUPPORT_NOTICE_AT = 3;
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
        if ($step === 'support') return $tk === 'work' && in_array($sg, ['planning', 'building'], true)
            && !self::openProposal($pdo, (int) $t['id'], 'support') && !self::dismissedBefore($pdo, (int) $t['id'], 'support', 0) && self::supportFor($pdo, $t) !== null;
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
            if ($step === 'support') {   // code settles it (STEP_AI: code only); proposes at every ceiling, sends and posts nothing
                $s = self::supportFor($pdo, $t); if (!$s) return '';
                return self::log($pdo, $role, $id, $step, 'its words and the open reports like it' . self::laneSeen($pdo, $t),
                    'Proposed: ' . ($s['kind'] === 'notice' ? 'a standing notice (' . $s['reports'] . ' open reports)' : 'an answer to the ' . $s['who']) . '; the friction: ' . $s['name'], 'proposed', '', $s,
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### supportFor (added, after sequenceFrom)
```php
    /**
     * The Customer Support Specialists' proposal for a report (the support step): an open Work ticket in the Customer Service lane
     * (TeamRoster::lane), not a Project Manager's Unstick ticket, whose words show a friction code knows. A standing notice once
     * SUPPORT_NOTICE_AT open reports in that lane share the friction, else one answer. null when code doesn't settle it.
     */
    public static function supportFor(PDO $pdo, array $t): ?array
    {
        if ((string) ($t['ticket'] ?? 'work') !== 'work' || ($t['cleared_at'] ?? null) !== null || ($t['undone_at'] ?? null) !== null) return null;
        if (str_starts_with((string) ($t['source'] ?? ''), self::PM_SOURCE)) return null;
        try { if (TeamRoster::lane($pdo, $t) !== 'customer-service-manager') return null; } catch (Throwable $x) { return null; }
        $text = self::supportText($t); $k = self::supportFriction($text); if ($k === '') return null;
        $same = 0;
        try { foreach (GaugeTasks::queue($pdo) as $o) {
                if ((int) $o['id'] === (int) $t['id'] || in_array($o['state'], ['done', 'withdrawn'], true) || (string) ($o['ticket'] ?? 'work') !== 'work') continue;
                if (self::supportFriction(self::supportText($o)) === $k && TeamRoster::lane($pdo, $o) === 'customer-service-manager') $same++;
            } } catch (Throwable $x) {}
        return self::supportFrom($text, $same);
    }

    /** supportFor's rule, without the database: the friction its words show, and an answer, or a standing notice when $same others share it. */
    public static function supportFrom(string $text, int $same): ?array
    {
        $k = self::supportFriction($text); if ($k === '') return null;
        [, $name, $answer] = self::SUPPORT_FRICTION[$k];
        $who = preg_match('/\b(my business|our business|business owner|listings?|storefront|claim(ed)?)\b/i', $text) ? 'business' : 'member';
        if ($same + 1 >= self::SUPPORT_NOTICE_AT)
            return ['kind' => 'notice', 'friction' => $k, 'name' => $name, 'who' => $who, 'reports' => $same + 1,
                'words' => 'We know about a problem with ' . $name . ' right now. We\'re working on it, and this notice comes down once it\'s fixed.'];
        return ['kind' => 'answer', 'friction' => $k, 'name' => $name, 'who' => $who, 'reports' => $same + 1, 'words' => $answer];
    }

    /** The first friction (SUPPORT_FRICTION's order) a report's words show, or ''. */
    private static function supportFriction(string $text): string
    {
        foreach (self::SUPPORT_FRICTION as $k => [$re]) if (preg_match($re, $text)) return $k;
        return '';
    }

    /** A report's own words: what and why (read only, never written). */
    private static function supportText(array $t): string { return trim((string) ($t['what'] ?? '') . ' ' . (string) ($t['why'] ?? '')); }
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
        if ($r['step'] === 'support') {   // the words go to the logbook for the person who accepts; nothing is sent, posted or written over
            $t = GaugeTasks::task($pdo, (int) $r['task_id']);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to answer.');
            $kind = ($p['kind'] ?? '') === 'notice' ? 'standing notice' : 'answer';
            $settle();
            ControlLog::add($pdo, 'control', '', 'Task #' . (int) $r['task_id'] . ' ' . $kind . ' accepted from the Customer Support Specialists (run #' . $rid . '; the friction: ' . (string) ($p['name'] ?? '') . '): "' . mb_substr((string) ($p['words'] ?? ''), 0, 300) . '"', $who, '', $tz);
            return 'Accepted: the ' . $kind . ' is in the logbook for you to send or post. Nothing was sent, and the report\'s words are as they were.';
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
// tools/team-tests/team-support-db.php — the Customer Support Specialists' support step against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:support-test, reads what the step would propose, and withdraws them at the end. It
// never switches the runner, never touches the ceiling or the tree, and makes no outside call, email or payment.
// Run on staging: php tools/team-tests/team-support-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule as its row says it (no database needed)
$s = TeamRunner::STEPS['support'];
check('rule: member-support, team.support, Staff, no department', $s[0] === 'member-support' && $s[2] === 'team.support' && $s[3] === ['min' => 'staff', 'depts' => []]);
check('rule: proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['support'])) === ['propose'] && count(TeamRunner::STEP_AT['support']) === count(TeamRunner::CEILINGS));
check('rule: costs $0, code only', TeamRunner::STEP_COST_MICROS['support'] === 0 && !isset(TeamRunner::STEP_AI['support']) && TeamRunner::route('support', false) === 'none');
check('built: support is named in BUILT', TeamRunner::built('support'));

// the rule without the database
$a = TeamRunner::supportFrom('I can\'t sign in, the verification code never came', 0);
check('answer: sign-in friction to a member', ($a['kind'] ?? '') === 'answer' && $a['friction'] === 'sign-in' && $a['who'] === 'member');
$b = TeamRunner::supportFrom('My business listing shows the wrong opening hours', 0);
check('answer: a business report reads as a business', ($b['who'] ?? '') === 'business' && $b['friction'] === 'listing');
$c = TeamRunner::supportFrom('I was charged twice for my order', 0);
check('payment comes first, and promises no money', ($c['friction'] ?? '') === 'payment' && str_contains($c['words'], 'charges, refunds or changes nothing'));
$n = TeamRunner::supportFrom('The page won\'t load', TeamRunner::SUPPORT_NOTICE_AT - 1);
check('notice: enough reports with one friction make a standing notice', ($n['kind'] ?? '') === 'notice' && $n['reports'] === TeamRunner::SUPPORT_NOTICE_AT);
check('no friction: code settles nothing, nothing proposed', TeamRunner::supportFrom('Lovely site, thanks', 5) === null);

if (!Staging::here()) { echo "SKIP: the database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'support-tests'; $made = [];

// a member's report from the contact page (the Customer Service lane, by its path)
$r1 = GaugeTasks::add($pdo, 'area:support-test', 'Report from /contact.php ' . uniqid() . ': I can\'t sign in', 'The verification code never came', 'tests', $who, 0); $made[] = $r1;
$t1 = GaugeTasks::task($pdo, $r1);
check('lane: a /contact.php report is Customer Service\'s', TeamRoster::lane($pdo, $t1) === 'customer-service-manager');
$f = TeamRunner::supportFor($pdo, $t1);
check('supportFor: sign-in friction, an answer or a notice', ($f['friction'] ?? '') === 'sign-in' && in_array($f['kind'] ?? '', ['answer', 'notice'], true));
check('applies: the step has work on it', TeamRunner::applies($pdo, 'support', $t1));

// another lane's ticket: no work
$o = GaugeTasks::add($pdo, 'area:support-test', 'Tidy app/admin/Releases.php ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $o;
check('another lane: nothing proposed', TeamRunner::supportFor($pdo, GaugeTasks::task($pdo, $o)) === null);

// a Project Manager's Unstick ticket is never answered
$u = GaugeTasks::add($pdo, 'area:support-test', 'Unstick /contact.php sign in ' . uniqid(), 'test', TeamRunner::PM_SOURCE . $r1 . ')', $who, 0); $made[] = $u;
check('never an Unstick ticket', TeamRunner::supportFor($pdo, GaugeTasks::task($pdo, $u)) === null);

// three reports with one friction: a standing notice
$r2 = GaugeTasks::add($pdo, 'area:support-test', 'Report from /contact.php ' . uniqid() . ': password', 'Locked out', 'tests', $who, 0); $made[] = $r2;
$r3 = GaugeTasks::add($pdo, 'area:support-test', 'Report from /contact.php ' . uniqid() . ': login', 'Can\'t log in', 'tests', $who, 0); $made[] = $r3;
$f = TeamRunner::supportFor($pdo, GaugeTasks::task($pdo, $r1));
check('notice: three open sign-in reports make a standing notice', ($f['kind'] ?? '') === 'notice' && ($f['reports'] ?? 0) >= 3);

// a person's ticket is never worked (pick goes through mayWork)
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $r3]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $r3)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$r3]);

// a run, when the role is on the Team with its level: a proposal; Accept changes no words; Undo is refused
$role = TeamRoster::bySlug($pdo, 'member-support');
if ($role && TeamRoster::can($role, 'team.support', TeamRunner::STEPS['support'][3])[0]) {
    $before = GaugeTasks::task($pdo, $r1);
    TeamRunner::run($pdo, $before, 'support', $role);
    $run = TeamRunner::runs($pdo, $r1, 1)[0] ?? null;
    check('run: logged as a proposal with no Undo data', $run && $run['step'] === 'support' && $run['state'] === 'proposed' && $run['undo_data'] === null);
    check('run: an open proposal holds the next one', !TeamRunner::applies($pdo, 'support', GaugeTasks::task($pdo, $r1)));
    $undoRefused = false; try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $undoRefused = true; }
    check('undo: a proposal changes nothing, so Undo is refused', $undoRefused);
    TeamRunner::accept($pdo, (int) $run['id'], $who);
    $after = GaugeTasks::task($pdo, $r1);
    check('accept: settled, the report\'s words and owner untouched', TeamRunner::get($pdo, (int) $run['id'])['settled_at'] !== null && $after['what'] === $before['what'] && $after['why'] === $before['why'] && $after['owner'] === $before['owner']);
} else echo "SKIP: member-support has no level here yet (the session sets it)\n";

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'support-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Customer Support Specialists' agent do with a member's or business's report?
When a report lands in the Customer Service lane (for example one that came through the contact page) and nobody on the team has taken it, the Customer Support Specialists' agent reads its words and suggests a reply. It names the friction it sees: signing in, paying, an order, a business listing, a page that won't load, or not finding the way. If three or more open reports share the same friction, it suggests a standing notice instead of one answer. It only suggests. Nothing is sent or posted, and the report's words stay exactly as the person wrote them. You choose Accept and the words go into the logbook for you to send or post yourself, or Dismiss and nothing changes. It never touches a ticket a person has, never moves money (a payment report always goes to a person), and costs nothing: it reads only our own records.

## release.json
```json
{
  "ticket": "Agent online 29 (wave 3): Customer Support Specialists (18), its step support",
  "title": "Customer Support Specialists: the support step (proposes an answer or standing notice, names the friction)",
  "why": "Row 29 of handoffs/team-agents-rules.md, under the Founder's one approval (decisions/0180 §2, ruling B): the step's rule entries are already live in TeamRunner.php (release #346). This release adds only its code and names it in BUILT, so ruleData() and the fingerprint stay as approved.",
  "changes": [
    {"what": "BUILT names 'support'", "where": "app/lib/TeamRunner.php (const BUILT)"},
    {"what": "SUPPORT_FRICTION and SUPPORT_NOTICE_AT: the frictions' patterns, names and answer words (wording, not in ruleData)", "where": "app/lib/TeamRunner.php"},
    {"what": "applies(): support has work on an open Planning or Building Work ticket in the Customer Service lane, with no open or dismissed support proposal", "where": "app/lib/TeamRunner.php (applies)"},
    {"what": "run(): logs a proposal (an answer, or a standing notice at 3 shared reports) with the friction it shows; it never acts", "where": "app/lib/TeamRunner.php (run)"},
    {"what": "supportFor, supportFrom, supportFriction, supportText: code-only reading of the report's own words", "where": "app/lib/TeamRunner.php"},
    {"what": "accept(): settles the proposal and writes its words to the logbook for the person to send or post; nothing is sent or overwritten", "where": "app/lib/TeamRunner.php (accept)"},
    {"what": "Database test for the step", "where": "tools/team-tests/team-support-db.php"},
    {"what": "FAQ entry", "where": "app/ui/faq.md"}
  ],
  "notes": "ruleData() is unchanged byte for byte (STEPS, STEP_AT, STEP_COST_MICROS, STEP_AI, AGENTS_API_LIVE, STALL_DAYS, TERRITORIES, TIER1, TIER5_WORDS, CEILINGS, REACH). Cost $0: no outside service, no paid AI, no email. No migration, no new UPDATE or DELETE. The role's Works words and its Permissions level (Staff, no department) are set by the session. undo() is unchanged: support only proposes, so Undo is refused as for every proposal. DRAFT: not run, not tested, not zip-checked."
}
```

## Not verified
- Nothing here was run: the fingerprint is unchanged, PHP 8.0 lint and the test on staging are all still to check.
- Whether member and business reports reach the Customer Service lane (by /contact.php or /user/support, or by hand-off) is assumed from TeamRoster::LANE_ROUTES.
- That GaugeTasks::queue() rows carry 'what', 'why', 'source', 'ticket' and 'state' is assumed from pick() and the test fixtures.
- That a logbook line starting "Task #id" shows in the ticket's History on the Work queue is assumed.
- The friction patterns and answer words are a first reading of the mandate, for the Customer Service Manager to edit.