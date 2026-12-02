Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'seo'];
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
        // the SEO, Taxonomy & Funnel Analysts' seo step (role 30): a Work ticket about SEO, taxonomy or a funnel whose Done when nobody
        // has written yet, so its checks can never go over a person's words; once dismissed, never proposed again on that ticket
        if ($step === 'seo') return $tk === 'work' && in_array($sg, ['planning', 'building'], true) && trim((string) ($t['done_when'] ?? '')) === ''
            && !self::openProposal($pdo, (int) $t['id'], 'seo') && !self::dismissedBefore($pdo, (int) $t['id'], 'seo', 0) && self::seoFor($pdo, $t) !== null;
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
            if ($step === 'seo') {   // code only (STEP_AI lists no rung past code); proposes at every ceiling (STEP_AT), never acts
                $s = self::seoFor($pdo, $t); if (!$s) return '';
                $n = count($s['checks']); $f = (int) $s['counts']['findings'];
                return self::log($pdo, $role, $id, $step, 'its words and pages, and counts only: ' . $f . ' open Site health finding' . ($f === 1 ? '' : 's') . ' on its pages, ' . (int) $s['counts']['steps'] . ' step' . ((int) $s['counts']['steps'] === 1 ? '' : 's') . ' it has' . self::laneSeen($pdo, $t),
                    'Proposed ' . $n . ' ' . implode(', ', $s['kinds']) . ' check' . ($n === 1 ? '' : 's') . ' as its Done when', 'proposed', '', ['kinds' => $s['kinds'], 'checks' => $s['checks'], 'counts' => $s['counts']],
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### seoKinds (added, after sequenceFrom)
```php
    /** Which of the seo step's kinds a ticket's words are about: 'seo', 'taxonomy', 'funnel' (wording, not a rule: not in ruleData). */
    public static function seoKinds(string $text): array
    {
        $re = ['seo' => '/\b(SEO|meta (titles?|descriptions?)|canonical|sitemaps?|structured data|schema\.org|noindex|robots\.txt|search (results|ranking))\b/i',
            'taxonomy' => '/\b(taxonomy|taxonomies|categor(y|ies)|facets?)\b/i',
            'funnel' => '/\b(funnels?|conversions?|drop-?offs?|sign-?up flow|checkout flow)\b/i'];
        $out = []; foreach ($re as $k => $p) if (preg_match($p, $text)) $out[] = $k;
        return $out;
    }
```

### seoChecks (added, after seoKinds)
```php
    /**
     * seoFor's rule, without the database: the checks for these kinds, from the ticket's words and targets and one count (open
     * Site health findings on its pages). Counts only, never a person's record (the row: "from privacy-safe counts only").
     */
    public static function seoChecks(array $kinds, string $text, array $targets, int $onPages): array
    {
        $c = [];
        if (in_array('seo', $kinds, true)) {
            $c[] = 'Each page it changes has one title, one description and one canonical address; only a page a visitor may see is in the sitemap';
            $c[] = 'No held name (decisions/0066) in a title, description, sitemap or structured data';
        }
        if (in_array('taxonomy', $kinds, true)) {
            $c[] = 'Each category it adds or renames has one meaning and one public address; an old address redirects';
            $c[] = 'A category\'s numbers are counts from our own records, never a list of people or businesses\' private details';
        }
        if (in_array('funnel', $kinds, true)) {
            $c[] = 'The funnel is measured in counts only: how many reach each step, never who';
            $c[] = 'Each step of it keeps one clear next action at 390px';
        }
        $ter = self::touches($targets);
        if ($ter === 'address' || ($ter === '' && preg_match(self::TIER5_WORDS['address'], $text)) || in_array('taxonomy', $kinds, true))
            $c[] = 'If a public address changes, it goes to the address territory\'s review (decisions/0180 §4) before publish';
        if ($ter === 'privacy' || preg_match(self::TIER5_WORDS['privacy'], $text))
            $c[] = 'Privacy: no email, phone number or name in any report, export or page it adds; counts only';
        if ($ter === 'nations' || preg_match(self::TIER5_WORDS['nations'], $text))
            $c[] = 'It touches nations or landmarks: the 0066 check by the Privacy & Decision 0066 Guards first';
        if ($onPages > 0) $c[] = 'Clear the ' . $onPages . ' open Site health finding' . ($onPages === 1 ? '' : 's') . ' on its pages, or say why not';
        return $c;
    }
```

### seoFor (added, after seoChecks)
```php
    /**
     * The seo step's proposal for a ticket (role 30, SEO, Taxonomy & Funnel Analysts): ['kinds', 'checks', 'counts'], or null when
     * its words aren't about SEO, taxonomy or a funnel. It reads the ticket's own record, a count of our own Site health findings
     * on its pages (findings(), which already reads them) and a count of its steps: never a member's or business's row.
     */
    public static function seoFor(PDO $pdo, array $t): ?array
    {
        $text = implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? '')]);
        $kinds = self::seoKinds($text); if (!$kinds) return null;
        $tg = []; try { $tg = TeamRoster::ticketTargets($t); } catch (Throwable $x) {}
        $paths = []; foreach ($tg as $x) if (str_starts_with((string) $x, 'path:')) $paths[] = ltrim(substr((string) $x, 5), '/');
        $onPages = 0;
        if ($paths) foreach (self::findings($pdo) as $fd) {
            foreach ((array) ($fd[2] ?? []) as $x) {
                if (!str_starts_with((string) $x, 'path:')) continue; $fp = ltrim(substr((string) $x, 5), '/');
                foreach ($paths as $p) if ($fp !== '' && $p !== '' && (str_starts_with($fp, $p) || str_starts_with($p, $fp))) { $onPages++; continue 3; }
            }
        }
        $steps = 0; try { $steps = count(GaugeTasks::steps($pdo, (int) $t['id'])); } catch (Throwable $x) {}
        return ['kinds' => $kinds, 'checks' => self::seoChecks($kinds, $text, $tg, $onPages), 'counts' => ['findings' => $onPages, 'steps' => $steps]];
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
        if ($r['step'] === 'seo') {   // the checks become its Done when, as the accepting person's Edit, only where nobody wrote one
            $t = GaugeTasks::task($pdo, (int) $r['task_id']); if (!$t) throw new RuntimeException('That task isn\'t in the queue.');
            if ($t['cleared_at'] !== null || $t['undone_at'] !== null) throw new RuntimeException('That task is done or withdrawn: nothing to check.');
            $checks = array_values(array_filter(array_map('strval', (array) ($p['checks'] ?? [])), fn ($c) => trim($c) !== ''));
            if (trim((string) ($t['done_when'] ?? '')) !== '') { $settle(); return 'Accepted, and its Done when left as a person wrote it. The checks stay on run #' . $rid . '.'; }
            $words = mb_substr("Checks (SEO, Taxonomy & Funnel Analysts, run #" . $rid . "):\n- " . implode("\n- ", $checks), 0, 2000);
            // ASSUMPTION: GaugeTasks::edit accepts 'done_when' as it accepts 'priority' (the attached code only shows 'priority'; done_when is a
            // field buildBrief() reads and the gate asks for). If it doesn't, this throws and the proposal stays open, nothing changed.
            $msg = GaugeTasks::edit($pdo, (int) $r['task_id'], ['done_when' => $words], $who . ' (accepting ' . TeamRoster::actor(['name' => self::roleName($pdo, (string) $r['role'])]) . ')', $tz);
            $settle();
            return 'Accepted: ' . count($checks) . ' check' . (count($checks) === 1 ? '' : 's') . ' are its Done when, kept in its History. ' . $msg;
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
// tools/team-tests/team-seo-db.php — the SEO, Taxonomy & Funnel Analysts' seo step (agent 40) against a database, ON STAGING ONLY.
// It makes its own tickets on gauge area:seo-test, reads what the step would propose, and withdraws them at the end. It never
// switches the runner, never touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-seo-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule, unchanged: its row in team-agents-rules.md
$rd = TeamRunner::ruleData();
check('rule: seo is seo-analysts, team.seo, Staff, no department', $rd['steps']['seo'] === ['seo-analysts', 'team.seo', ['min' => 'staff', 'depts' => []]]);
check('rule: proposes at every ceiling', array_unique(array_values(TeamRunner::STEP_AT['seo'])) === ['propose']);
check('rule: costs $0', TeamRunner::STEP_COST_MICROS['seo'] === 0);
check('rule: code only (not in STEP_AI)', !isset(TeamRunner::STEP_AI['seo']) && TeamRunner::route('seo', false) === 'none');
check('built: seo is named in BUILT', TeamRunner::built('seo'));

// the rule without the database
check('kinds: SEO words', TeamRunner::seoKinds('Fix the sitemap and canonical tags') === ['seo']);
check('kinds: taxonomy and funnel', TeamRunner::seoKinds('Category taxonomy for the sign-up funnel') === ['taxonomy', 'funnel']);
check('kinds: none for a plain ticket', TeamRunner::seoKinds('Fix the footer colour') === []);
$c = TeamRunner::seoChecks(['funnel'], 'checkout funnel drop-off', [], 0);
check('funnel: counts only, never who', (bool) array_filter($c, fn ($x) => str_contains($x, 'counts only')));
$c = TeamRunner::seoChecks(['seo'], 'sitemap redirects', ['path:/place/x'], 2);
check('seo: held names check', (bool) array_filter($c, fn ($x) => str_contains($x, '0066')));
check('seo: address words add the territory review', (bool) array_filter($c, fn ($x) => str_contains($x, 'address territory')));
check('seo: the findings count becomes a check', (bool) array_filter($c, fn ($x) => str_contains($x, '2 open Site health findings')));
$c = TeamRunner::seoChecks(['seo'], 'meta titles with email addresses', [], 0);
check('seo: privacy words add counts-only privacy check', (bool) array_filter($c, fn ($x) => str_starts_with($x, 'Privacy:')));

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'seo-tests'; $made = [];

$a = GaugeTasks::add($pdo, 'area:seo-test', 'SEO test: sitemap and canonical for /place pages ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
$b = GaugeTasks::add($pdo, 'area:seo-test', 'Plain test: footer colour ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $b;
$ta = GaugeTasks::task($pdo, $a);
$s = TeamRunner::seoFor($pdo, $ta);
check('seoFor: an SEO ticket gets checks', ($s['kinds'] ?? []) === ['seo'] && count($s['checks'] ?? []) >= 2);
check('seoFor: counts are numbers only', isset($s['counts']['findings'], $s['counts']['steps']) && is_int($s['counts']['findings']));
check('seoFor: a plain ticket gets none', TeamRunner::seoFor($pdo, GaugeTasks::task($pdo, $b)) === null);
check('applies: the SEO ticket at Planning', ($ta['stage'] ?? '') !== 'planning' || TeamRunner::applies($pdo, 'seo', $ta));
check('applies: never the plain ticket', !TeamRunner::applies($pdo, 'seo', GaugeTasks::task($pdo, $b)));

// a person's ticket is never worked
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $a]);
check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $a)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$a]);

// a Done when a person wrote: no proposal over it
$c2 = GaugeTasks::add($pdo, 'area:seo-test', 'SEO test with words: sitemap ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $c2;
try { GaugeTasks::edit($pdo, $c2, ['done_when' => 'A person wrote this'], $who); } catch (Throwable $x) { echo 'NOTE: edit(done_when): ' . $x->getMessage() . "\n"; }
$tc = GaugeTasks::task($pdo, $c2);
check('applies: never over a Done when a person wrote', trim((string) ($tc['done_when'] ?? '')) === '' || !TeamRunner::applies($pdo, 'seo', $tc));

// run, accept, dismiss: only when the role is on the Team and Permissions lets it
$role = TeamRoster::bySlug($pdo, 'seo-analysts');
if (!$role || !TeamRoster::can($role, 'team.seo', ['min' => 'staff', 'depts' => []])[0]) {
    echo "SKIP: seo-analysts has no level yet: run and accept not checked\n";
} else {
    $line = TeamRunner::run($pdo, $ta, 'seo', $role);
    $r = TeamRunner::runs($pdo, $a, 1)[0] ?? [];
    check('run: proposed, not done', ($r['state'] ?? '') === 'proposed' && str_contains($line, 'Proposed'));
    check('run: nothing changed before Accept', trim((string) (GaugeTasks::task($pdo, $a)['done_when'] ?? '')) === '');
    check('run: an open proposal blocks a second', !TeamRunner::applies($pdo, 'seo', GaugeTasks::task($pdo, $a)));
    $undoRefused = false; try { TeamRunner::undo($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $undoRefused = true; }
    check('undo: a proposal is refused (Accept or Dismiss)', $undoRefused);
    $msg = ''; try { $msg = TeamRunner::accept($pdo, (int) $r['id'], $who); } catch (Throwable $x) { $msg = 'ERR ' . $x->getMessage(); }
    check('accept: checks become its Done when', str_contains((string) (GaugeTasks::task($pdo, $a)['done_when'] ?? ''), 'SEO, Taxonomy & Funnel Analysts'));
    $again = false; try { TeamRunner::accept($pdo, (int) $r['id'], $who); } catch (RuntimeException $x) { $again = true; }
    check('accept: a second Accept is refused', $again);
    $d = GaugeTasks::add($pdo, 'area:seo-test', 'Funnel test: sign-up flow ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $d;
    TeamRunner::run($pdo, GaugeTasks::task($pdo, $d), 'seo', $role);
    $rd2 = TeamRunner::runs($pdo, $d, 1)[0] ?? [];
    if ($rd2) TeamRunner::dismiss($pdo, (int) $rd2['id'], $who);
    check('dismiss: never proposed again on that ticket', !TeamRunner::applies($pdo, 'seo', GaugeTasks::task($pdo, $d)));
    check('dismiss: nothing changed', trim((string) (GaugeTasks::task($pdo, $d)['done_when'] ?? '')) === '');
}

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'seo-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the SEO, Taxonomy & Funnel Analysts' agent do with my ticket?
When a Work ticket at Planning or Building is about SEO (titles, sitemap, canonical addresses), a taxonomy (categories) or a funnel (sign-up or checkout steps), and nobody has written its Done when yet, the agent suggests a short list of checks. Examples are "no held name in a title or sitemap", "counts only, never who" and "an old address redirects". It reads only the ticket's own words and counts from our own records, such as how many open Site health findings sit on its pages. It never reads a member's or business's details, costs nothing and calls no outside service. The checks are only a suggestion. If you press Accept, they become the ticket's Done when under your name, with History. If you press Dismiss, nothing changes and it won't suggest again on that ticket. It never works a ticket a person has, and never writes over words a person wrote.

## release.json
```json
{
  "ticket": "Agent online 40 (wave 4): SEO, Taxonomy & Funnel Analysts (30), step seo",
  "title": "The SEO, Taxonomy & Funnel Analysts' seo step: proposes a ticket's checks from privacy-safe counts",
  "why": "Its row in team-agents-rules.md (approved in the Founder's one press) lists seo as proposing at every ceiling, at $0. This release adds the step's code and names it in BUILT. ruleData() is unchanged, so the decision tree's approval stands.",
  "changes": [
    {"what": "BUILT names seo", "where": "app/lib/TeamRunner.php: BUILT"},
    {"what": "applies() admits an SEO, taxonomy or funnel Work ticket at Planning or Building with no Done when, no open or dismissed seo proposal", "where": "app/lib/TeamRunner.php: applies()"},
    {"what": "run() proposes the checks (state proposed, no Undo needed, touches task:<id>)", "where": "app/lib/TeamRunner.php: run()"},
    {"what": "seoKinds(), seoChecks(), seoFor(): the checks from the ticket's words, its targets' territory and counts of our own findings and steps", "where": "app/lib/TeamRunner.php, after sequenceFrom()"},
    {"what": "accept() writes the checks as the accepting person's Edit of Done when, only when it is empty", "where": "app/lib/TeamRunner.php: accept()"},
    {"what": "Test of the rule, the checks, applies, run, accept, dismiss and refused undo", "where": "tools/team-tests/team-seo-db.php"},
    {"what": "FAQ entry for staff", "where": "app/ui/faq.md"}
  ],
  "notes": "No migration and no new SQL UPDATE or DELETE. undo() is unchanged: a proposal is refused there, as today. The role seo-analysts needs Staff (no department) on Permissions before the step runs, set by the session. GaugeTasks::edit accepting 'done_when' is an assumption, marked in accept()."
}
```

## Not verified
- None of this was run: no test, fingerprint or zip check.
- That GaugeTasks::edit accepts 'done_when' (marked as an assumption in accept()).
- The fingerprint should stay 6bb0fdf81313c33b… with this build. Not checked.
- Whether findings() (SiteHealth, Scheduler, alarms) is quick enough per pick() pass on staging.
- Whether seo-analysts exists on the roster with Staff given.