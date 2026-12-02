Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'brand'];
```

### BRAND_WORDS (added, after PM_SOURCE)
```php
    /**
     * Words that make a Work ticket a brand or campaign ticket (the Brand & Campaign Strategists' brand step). Wording, not a
     * rule: not in ruleData, so the decision tree's approval stands.
     */
    public const BRAND_WORDS = '/\b(brand(ing|ed)?|campaigns?|tagline|slogan|logo|promo(tion)?s?|newsletter)\b/i';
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
        if ($step === 'brand') return $tk === 'work' && in_array($sg, ['planning', 'building'], true) && self::brandFor($pdo, $t) !== null;   // once per ticket: open, accepted or dismissed, never again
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
            if ($step === 'brand') {   // proposes at every ceiling (STEP_AT), code only and $0: it never writes the ticket, takes it, or moves money
                $c = self::brandFor($pdo, $t); if (!$c) return '';
                return self::log($pdo, $role, $id, $step, 'its words, within the zero-commission commitment' . self::laneSeen($pdo, $t), 'Proposed ' . count($c) . ' brand and campaign check' . (count($c) === 1 ? '' : 's') . ' for a person to run', 'proposed', '', ['checks' => $c],
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### brandChecksFrom (added, after sequenceFrom)
```php
    /**
     * The Brand & Campaign Strategists' checks for a ticket's words, in code ($0, no AI): [] when its words aren't a brand or
     * campaign ticket's (BRAND_WORDS). Zero commission always first; a high-risk word only adds a check for a person (words
     * never decide a tier, TIER5_WORDS). Reading only: it never moves money and never writes a person's words.
     */
    public static function brandChecksFrom(string $text): array
    {
        if (!preg_match(self::BRAND_WORDS, $text)) return [];
        $c = ['Zero commission: nothing in it takes a cut of a business\'s sale or names a commission, fee or revenue share on one (the mission: a person checks; changing the commitment itself is the Founder\'s)',
            'Its claims are true from our own records: no number, price or promise we can\'t show',
            'In the brand\'s tokens (colours, type, voice), readable at 390px, with one clear next action'];
        if (preg_match(self::TIER5_WORDS['mission'], $text)) $c[] = 'Its words name commission or the mission: a person reads them word for word against the zero-commission commitment before it goes out';
        if (preg_match(self::TIER5_WORDS['money'], $text)) $c[] = 'It names prices, payments or plans (the money territory): a person checks them. This step reads only and never moves money';
        if (preg_match(self::TIER5_WORDS['privacy'], $text)) $c[] = 'It reaches people (an audience, a list, an email): only people who agreed, and no personal details in the campaign or its counts';
        if (preg_match(self::TIER5_WORDS['nations'], $text)) $c[] = 'It names places or nations: held names stay held (decisions/0066)';
        if (preg_match(self::TIER5_WORDS['address'], $text)) $c[] = 'It prints or changes an address (a URL, a redirect): the address territory, a person checks it resolves';
        return $c;
    }

    /**
     * The brand step's checks for a ticket, or null: an open Work ticket whose words are a brand or campaign ticket's, with no
     * brand proposal ever made on it (open, accepted or dismissed), and whose own steps don't already name zero commission.
     */
    public static function brandFor(PDO $pdo, array $t): ?array
    {
        if ((string) ($t['ticket'] ?? 'work') !== 'work' || ($t['cleared_at'] ?? null) !== null || ($t['undone_at'] ?? null) !== null) return null;
        $c = self::brandChecksFrom(implode("\n", [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? '')]));
        if (!$c) return null;
        try { $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = 'brand' AND state = 'proposed' LIMIT 1"); $st->execute([(int) $t['id']]); if ($st->fetchColumn()) return null; } catch (Throwable $x) { return null; }
        $have = ''; foreach (GaugeTasks::steps($pdo, (int) $t['id']) as $s) $have .= "\n" . $s['see'] . ' ' . $s['do_what'];
        return preg_match('/zero.?commission/i', $have) ? null : $c;   // a person already wrote the check as a step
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
        if ($r['step'] === 'brand') {   // the checks go to the logbook as the accepting person's; nothing on the ticket is written over, so there's nothing to undo
            $t = GaugeTasks::task($pdo, (int) $r['task_id']);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to check.');
            $c = array_values(array_filter(array_map('strval', (array) ($p['checks'] ?? [])), fn ($x) => trim($x) !== ''));
            $settle();
            // ASSUMPTION: control_log's "what" holds at least 1000 characters; if it is shorter, ControlLog::add or the column trims it.
            ControlLog::add($pdo, 'control', '', mb_substr('Task #' . (int) $r['task_id'] . ' brand checks accepted (run #' . $rid . ', system · Brand & Campaign Strategists): ' . implode('; ', $c), 0, 1000), $who, '', $tz);
            return 'Accepted: ' . count($c) . ' check' . (count($c) === 1 ? '' : 's') . ' recorded in the logbook for a person to run. Nothing on the ticket changed.';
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
// tools/team-tests/team-brand-db.php — the Brand & Campaign Strategists' brand step (agent 39) against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:brand-test, runs the step as the role would, accepts once, and withdraws its tickets at
// the end. It never switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Its team_runs rows stay, on withdrawn test tickets. Run on staging: php tools/team-tests/team-brand-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, unchanged (its row in team-agents-rules.md), and the code, without a database
$s = TeamRunner::STEPS['brand'];
check('rule: role, action and default as its row', $s[0] === 'brand-strategists' && $s[2] === 'team.brand' && $s[3] === ['min' => 'staff', 'depts' => []]);
check('rule: proposes at every ceiling', array_values(array_unique(TeamRunner::STEP_AT['brand'])) === ['propose'] && count(TeamRunner::STEP_AT['brand']) === count(TeamRunner::CEILINGS));
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['brand'] === 0);
check('rule: code only (not in STEP_AI)', !isset(TeamRunner::STEP_AI['brand']) && TeamRunner::route('brand', true) === 'code');
check('built: brand is in BUILT', TeamRunner::built('brand'));
$c = TeamRunner::brandChecksFrom('Spring campaign for local makers');
check('a campaign gets 3 checks, zero commission first', count($c) === 3 && str_starts_with($c[0], 'Zero commission'));
check('not a brand ticket: no checks', TeamRunner::brandChecksFrom('Fix the crawler timeout') === []);
check('mission words add the word-for-word check', count(TeamRunner::brandChecksFrom('Brand page says zero-commission')) === 4);
$m = TeamRunner::brandChecksFrom('Campaign banner with prices');
check('money words: a person checks, it never moves money', count($m) === 4 && str_contains($m[3], 'never moves money'));

if (!Staging::here()) { echo "SKIP: database part, staging only (this is not staging)\n" . ($fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"); exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'brand-tests'; $made = [];

$b = GaugeTasks::add($pdo, 'area:brand-test', 'Brand test: spring campaign ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
$plain = GaugeTasks::add($pdo, 'area:brand-test', 'Plain test: crawler timeout ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $plain;
$row = GaugeTasks::task($pdo, $b);
check('a campaign ticket at Planning has brand work', TeamRunner::applies($pdo, 'brand', $row));
check('a plain ticket has none', !TeamRunner::applies($pdo, 'brand', GaugeTasks::task($pdo, $plain)));
check('a Resolution ticket has none', TeamRunner::brandFor($pdo, ['ticket' => 'resolution'] + $row) === null);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(['owner' => 'A Person'] + $row));

// run as the role would (its level as the session sets it: Staff, no department)
$role = ['slug' => 'brand-strategists', 'name' => 'Brand & Campaign Strategists', 'status' => 'active', 'kind' => 'operator', 'acts_level' => 'staff', 'acts_dept' => ''];
$line = TeamRunner::run($pdo, $row, 'brand', $role);
$r = TeamRunner::runs($pdo, $b, 1)[0] ?? [];
check('run: proposed, not done (' . mb_substr($line, 0, 80) . ')', ($r['step'] ?? '') === 'brand' && ($r['state'] ?? '') === 'proposed');
$p = json_decode((string) ($r['proposal'] ?? ''), true) ?: [];
check('run: its proposal holds the checks', count($p['checks'] ?? []) === 3);
$after = GaugeTasks::task($pdo, $b);
check('run: the ticket is unchanged (owner, words, stage)', (string) $after['owner'] === (string) $row['owner'] && $after['what'] === $row['what'] && $after['stage'] === $row['stage']);
check('run: no second proposal on the same ticket', !TeamRunner::applies($pdo, 'brand', $after));

$undoRefused = false; try { TeamRunner::undo($pdo, (int) ($r['id'] ?? 0), $who); } catch (RuntimeException $x) { $undoRefused = true; }
check('undo: a proposal has nothing to undo (Accept or Dismiss)', $undoRefused);

$msg = ''; try { $msg = TeamRunner::accept($pdo, (int) ($r['id'] ?? 0), $who); } catch (Throwable $x) { $msg = 'threw: ' . $x->getMessage(); }
check('accept: recorded, nothing on the ticket changed', str_starts_with($msg, 'Accepted: 3 checks'));
$acc = GaugeTasks::task($pdo, $b);
check('accept: the ticket\'s words and owner stay as they were', $acc['what'] === $row['what'] && (string) $acc['owner'] === (string) $row['owner']);
check('accept: settled', (TeamRunner::get($pdo, (int) $r['id'])['settled_at'] ?? null) !== null);
$again = false; try { TeamRunner::accept($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $again = true; }
check('accept: a second Accept is refused', $again);
check('accept: still no new proposal after it was accepted', !TeamRunner::applies($pdo, 'brand', GaugeTasks::task($pdo, $b)));

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'brand-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Brand & Campaign Strategists' "brand" suggestion on my ticket mean?
When a Work ticket at Planning or Building talks about a brand, a campaign, a tagline, a logo, a promotion or a newsletter, the Brand & Campaign Strategists' agent (role 29) may suggest the checks it needs once, on staging. It always starts with zero commission: nothing in the ticket may take a cut of a business's sale or name a commission or fee on one. It then lists true claims, the brand's look at 390px with one clear next action, and a check for each sensitive area its words mention, such as prices, people's details, held names or addresses. It is only a suggestion. It never changes your ticket's words, never takes your ticket, never moves money and costs nothing. Accept records the checks in the logbook under your name for a person to run, and the ticket itself stays as it was. Dismiss keeps the suggestion, marks it dismissed, and the agent won't suggest it again on that ticket.

## release.json
```json
{
  "ticket": "Agent online 39 (wave 4): Brand & Campaign Strategists (29)",
  "title": "The brand step: proposes a brand or campaign ticket's checks, within the zero-commission commitment",
  "why": "Agent 39's row in handoffs/team-agents-rules.md (approved under Jason's ruling B, decisions/0180 §2) lists the step 'brand': it proposes at every ceiling, costs $0 and asks Permissions for team.brand at Staff. Its rule entries are already live, and this release adds only its code. ruleData() is unchanged, so the fingerprint and the Founder's approval stay.",
  "changes": [
    {"what": "BUILT names 'brand'", "where": "app/lib/TeamRunner.php"},
    {"what": "BRAND_WORDS (wording, not a rule), brandChecksFrom() and brandFor(): the checks in code, from the ticket's own words, once per ticket", "where": "app/lib/TeamRunner.php"},
    {"what": "applies(): a brand or campaign Work ticket at Planning or Building with no brand proposal yet", "where": "app/lib/TeamRunner.php"},
    {"what": "run(): logs a proposal through self::log() only. It does not write to the ticket, take an owner or move money", "where": "app/lib/TeamRunner.php"},
    {"what": "accept(): settles it and records the checks in the logbook as the accepting person's. Nothing on the ticket is written over. undo() is unchanged because a proposal has nothing to undo", "where": "app/lib/TeamRunner.php"},
    {"what": "Test: rule unchanged, the checks, run, accept and refusals", "where": "tools/team-tests/team-brand-db.php"},
    {"what": "FAQ entry for staff", "where": "app/ui/faq.md"}
  ],
  "notes": "No migration and no new SQL write: the only queries added are a SELECT on team_runs. The session sets the role brand-strategists to Staff (no department) and its Works words. Until then TeamRoster::can refuses it and the step does nothing. Accepting records the checks in the logbook only; adding them as ticket steps would need a GaugeTasks function not seen here."
}
```

## Not verified
- None of this has been run: the session runs php -l, the test on staging, and the zip check.
- The fingerprint is unchanged only by reading the diff. The session compares TeamRunner::fingerprint() before and after.
- It assumes GaugeTasks::add's default ticket is 'work' at stage 'planning', and that control_log's "what" holds 1000 characters.
- The checks reach the logbook, not the ticket's steps. No GaugeTasks function that adds steps was visible.
- Access::canAs('team.brand', 'staff', '') is assumed to allow the role once its level is set.