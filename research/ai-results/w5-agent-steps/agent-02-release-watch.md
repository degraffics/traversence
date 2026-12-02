Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'release-watch'];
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
        if ($step === 'release-watch') return $tk === 'work' && trim((string) ($t['rel'] ?? '')) !== ''
            && !self::openProposal($pdo, (int) $t['id'], 'release-watch') && self::releaseFor($pdo, $t) !== null;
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
            if ($step === 'release-watch') {   // proposes at every ceiling (STEP_AT), code only, $0: it never sends, withdraws or rolls back itself
                $w = self::releaseFor($pdo, $t); if (!$w) return '';
                return self::log($pdo, $role, $id, $step, 'its release ' . $w['zip'] . ' (#' . $w['release'] . '): its state and its checks' . self::laneSeen($pdo, $t), 'Proposed: ' . $w['say'] . ' ' . $w['zip'] . ' (' . $w['why'] . ')', 'proposed', '',
                    ['release' => $w['release'], 'seen_at' => $w['seen_at'], 'next' => $w['next'], 'zip' => $w['zip'], 'why' => $w['why']], 'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
    }
```

### releaseFor (added, after laneSeen)
```php
    /**
     * The Staging & Release Workers' release-watch step (role 22): the release a Work ticket names, when it stopped on staging,
     * and the next step to propose, or null. One proposal per release state: once a run proposed on this release as it stands
     * (open, accepted or dismissed), nothing more until the release itself changes (its updated_at).
     */
    public static function releaseFor(PDO $pdo, array $t): ?array
    {
        $rel = trim((string) ($t['rel'] ?? '')); if ($rel === '') return null;
        try {
            // ASSUMPTION (not visible in the attached files): control_gauge_tasks.rel holds the release's site_releases id or its
            // zip_name. The live code only clears it (applyRefusals) or tests it for '' (handoff). Check before shipping.
            $num = ctype_digit($rel);
            $st = $pdo->prepare('SELECT id, zip_name, state, checks, live_at, updated_at FROM site_releases WHERE ' . ($num ? 'id = ?' : 'zip_name = ?') . ' ORDER BY id DESC LIMIT 1');
            $st->execute([$num ? (int) $rel : $rel]); $r = $st->fetch(PDO::FETCH_ASSOC);
            if (!$r) return null;
            $w = self::releaseFrom($r, time()); if (!$w) return null;
            $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = 'release-watch' AND proposal LIKE ? LIMIT 1");
            $st->execute([(int) $t['id'], '%"release":' . (int) $r['id'] . ',"seen_at":"' . (string) $r['updated_at'] . '"%']);
            return $st->fetchColumn() ? null : $w;
        } catch (Throwable $x) { return null; }
    }

    /**
     * releaseFor's rule, without the database (a site_releases row: id, zip_name, state, checks, live_at, updated_at, as
     * evidence() reads them). A check that failed after it reached live: Roll back; a check that failed on staging: Withdraw
     * (its fix comes as a new zip); a look that didn't finish within GAP_MINUTES: Send again. Else null (still going, or settled).
     */
    public static function releaseFrom(array $r, int $now): ?array
    {
        // ASSUMPTION: 'withdrawn' is a site_releases state; only 'rolled_back' is seen in the attached code
        if (in_array((string) ($r['state'] ?? ''), ['rolled_back', 'withdrawn'], true)) return null;
        $failed = []; $open = [];
        foreach ((array) (json_decode((string) ($r['checks'] ?? ''), true)['items'] ?? []) as $i) {
            $n = (string) ($i[0] ?? ''); if ($n === '') continue;
            $v = $i[1] ?? null;
            if ($v === false) $failed[] = $n; elseif ($v === null) $open[] = $n;
        }
        $base = ['release' => (int) ($r['id'] ?? 0), 'zip' => (string) ($r['zip_name'] ?? ''), 'seen_at' => (string) ($r['updated_at'] ?? '')];
        $live = trim((string) ($r['live_at'] ?? '')) !== '';
        if ($failed && $live) return $base + ['next' => 'rollback', 'say' => 'Roll back', 'why' => 'it reached live, then its check "' . implode('", "', $failed) . '" failed: a person rolls it back on the Releases page, its Undo (decisions/0179)'];
        if ($failed) return $base + ['next' => 'withdraw', 'say' => 'Withdraw', 'why' => 'its check "' . implode('", "', $failed) . '" failed on staging: withdraw it, and its fix comes as a new zip'];
        $at = strtotime((string) ($r['updated_at'] ?? '') . ' UTC');
        if ($open && !$live && $at !== false && $now - $at > self::GAP_MINUTES * 60)
            return $base + ['next' => 'resend', 'say' => 'Send again', 'why' => 'its look "' . implode('", "', $open) . '" didn\'t finish in ' . round(($now - $at) / 3600, 1) . ' hours: send it again'];
        return null;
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
        if ($r['step'] === 'release-watch') {   // records the person's choice only: the person sends, withdraws or rolls back on the Releases page
            $say = ['resend' => 'send again', 'withdraw' => 'withdraw', 'rollback' => 'roll back'][(string) ($p['next'] ?? '')] ?? 'look at';
            $zip = (string) ($p['zip'] ?? '');
            $settle();
            ControlLog::add($pdo, 'control', '', 'Task #' . (int) $r['task_id'] . ': the Staging & Release Workers\' proposal to ' . $say . ' release ' . $zip . ' accepted (run #' . $rid . '); a person does it on the Releases page', $who, '', $tz);
            return 'Accepted: ' . ucfirst($say) . ' ' . $zip . ' on the Releases page (/admin/releases). The step never does it itself.';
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
// tools/team-tests/team-release-watch-db.php — the Staging & Release Workers' release-watch step (agent 02), ON STAGING ONLY.
// Its rule entry as approved, its rule on release rows held in memory, and its reading against the database with its own
// tickets on gauge area:rw-test, withdrawn at the end. It writes no release row, never switches the runner, never touches the
// ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-release-watch-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// the rule entry stays as the Founder approved it (a difference is a new press)
$rd = TeamRunner::ruleData();
check('rule: release-watch entry as approved', ($rd['steps']['release-watch'] ?? null) === ['staging-release', 'team.release-watch', ['min' => 'staff', 'depts' => []]]);
check('rule: proposes at every ceiling', array_values(array_unique(array_values(TeamRunner::STEP_AT['release-watch']))) === ['propose']
    && array_keys(TeamRunner::STEP_AT['release-watch']) === array_keys(TeamRunner::CEILINGS));
check('rule: costs $0', (TeamRunner::STEP_COST_MICROS['release-watch'] ?? -1) === 0);
check('rule: code only, no paid AI', !isset(TeamRunner::STEP_AI['release-watch']) && TeamRunner::route('release-watch', true) === 'code');
check('rule: the agents\' API stays off', TeamRunner::AGENTS_API_LIVE === false);
check('built: named in BUILT', TeamRunner::built('release-watch'));

// its rule, without the database
$now = time(); $old = gmdate('Y-m-d H:i:s', $now - 3 * 3600); $fresh = gmdate('Y-m-d H:i:s', $now - 60);
$ck = fn (array $items): string => json_encode(['items' => $items]);
$base = ['id' => 7, 'zip_name' => 'rw-test.zip', 'state' => 'checking', 'live_at' => null, 'updated_at' => $old];
$bad = $ck([['Zip check', true], ['Before and after (advocates)', false]]);
$w = TeamRunner::releaseFrom(['checks' => $bad] + $base, $now);
check('a failed check on staging → Withdraw', ($w['next'] ?? '') === 'withdraw' && str_contains((string) ($w['why'] ?? ''), 'Before and after'));
check('it carries the release and its state', ($w['release'] ?? 0) === 7 && ($w['seen_at'] ?? '') === $old && ($w['zip'] ?? '') === 'rw-test.zip');
$w = TeamRunner::releaseFrom(['checks' => $bad, 'live_at' => $old] + $base, $now);
check('failed after reaching live → Roll back', ($w['next'] ?? '') === 'rollback');
$w = TeamRunner::releaseFrom(['checks' => $ck([['Zip check', true], ['Before and after (advocates)', null]])] + $base, $now);
check('a look unfinished for hours → Send again', ($w['next'] ?? '') === 'resend');
check('a look still going → nothing', TeamRunner::releaseFrom(['checks' => $ck([['Before and after (advocates)', null]]), 'updated_at' => $fresh] + $base, $now) === null);
check('every check passed → nothing', TeamRunner::releaseFrom(['checks' => $ck([['Zip check', true], ['Before and after (advocates)', true]])] + $base, $now) === null);
check('rolled back already → nothing', TeamRunner::releaseFrom(['checks' => $bad, 'state' => 'rolled_back'] + $base, $now) === null);
check('no checks recorded → nothing', TeamRunner::releaseFrom(['checks' => ''] + $base, $now) === null);
check('unreadable checks → nothing', TeamRunner::releaseFrom(['checks' => '{not json'] + $base, $now) === null);

if (!Staging::here()) { echo "SKIP: database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'rw-tests'; $made = [];

$tk = GaugeTasks::add($pdo, 'area:rw-test', 'RW test ticket ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $tk;
$t = GaugeTasks::task($pdo, $tk);
check('db: a ticket naming no release has no work', !TeamRunner::applies($pdo, 'release-watch', ['rel' => ''] + $t));
check('db: a release that isn\'t there has no work (by name)', TeamRunner::releaseFor($pdo, ['rel' => 'no-such-release-' . uniqid() . '.zip'] + $t) === null);
check('db: a release that isn\'t there has no work (by id)', !TeamRunner::applies($pdo, 'release-watch', ['rel' => '999999999'] + $t));
check('db: a resolution ticket is never its work', !TeamRunner::applies($pdo, 'release-watch', ['rel' => '999999999', 'ticket' => 'resolution'] + $t));

// a person's ticket is never worked, whatever its release
$pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $tk]);
check('db: mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $tk)));
$pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$tk]);

// its role takes the step only through Permissions
$role = TeamRoster::bySlug($pdo, 'staging-release');
if ($role) {
    [$ok] = TeamRoster::can($role, 'team.release-watch', ['min' => 'staff', 'depts' => []]);
    check('db: its role is asked through Access (' . TeamRoster::actsAs($role) . ')', is_bool($ok));
    check('db: it\'s listed as a built step of its role', in_array('release-watch', TeamRoster::steps('staging-release'), true));
} else echo "SKIP: no staging-release role on this roster\n";

// accepting something that isn't a proposal is refused
$threw = false; try { TeamRunner::accept($pdo, 0, $who); } catch (RuntimeException $x) { $threw = true; }
check('db: accept refuses a run that isn\'t a proposal', $threw);

foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'rw-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Staging & Release Workers' "release watch" do with a release that stopped on staging?
When a Work ticket's release stops on staging because a check failed or a look (like the advocates' before-and-after check) didn't finish within an hour, the Staging & Release Workers agent reads that release's own record and suggests one next step on the ticket. It suggests "Send again" if a look didn't finish, "Withdraw" if a check failed on staging (the fix comes as a new zip), or "Roll back" if the release reached live and a check then failed. It only suggests. Nothing changes until you press Accept, and even then it doesn't send, withdraw or roll back anything itself: you do that on the Releases page, and your choice is noted in the logbook. Dismiss it if you disagree. It won't suggest again for that release until the release itself changes. It never works a ticket a person has, never touches money, costs nothing and calls no outside service.

## release.json
```json
{
  "ticket": "Agent online 02 (wave 1): Staging & Release Workers (22)",
  "title": "Agent 02: the release-watch step (proposes the next step for a release stopped on staging)",
  "why": "Its rule entry is already in TeamRunner.php and covered by the Founder's one approval (team-agents-rules.md row 02: proposes at every ceiling, $0). This adds only its code and names it in BUILT, so ruleData() and the fingerprint stay as they are.",
  "changes": [
    {"what": "BUILT names release-watch", "where": "app/lib/TeamRunner.php (BUILT)"},
    {"what": "applies(): a Work ticket whose release stopped on staging, with no open proposal", "where": "app/lib/TeamRunner.php (applies)"},
    {"what": "run(): logs one proposal (Send again, Withdraw or Roll back) through self::log", "where": "app/lib/TeamRunner.php (run)"},
    {"what": "releaseFor() and releaseFrom(): read the release's state and checks from site_releases, once per release state", "where": "app/lib/TeamRunner.php (added after laneSeen)"},
    {"what": "accept(): records the person's choice in the logbook; the person acts on the Releases page", "where": "app/lib/TeamRunner.php (accept)"},
    {"what": "Tests for its rule entry, its rule and its database reading", "where": "tools/team-tests/team-release-watch-db.php"},
    {"what": "Staff FAQ entry", "where": "app/ui/faq.md"}
  ],
  "notes": "Nothing in ruleData() changes. No migration, no new UPDATE or DELETE (accept only settles its own run, as the other steps do). Undo is unchanged: a proposal is dismissed, never undone. The step runs only once role 22 is active with a Permissions level (Staff · Engineering, per the wave 1 levels release). Assumption to check: control_gauge_tasks.rel holds a site_releases id or zip_name."
}
```

## Not verified
- What `control_gauge_tasks.rel` holds (a site_releases id or zip_name) is assumed.
- The site_releases states are assumed: only `rolled_back` is seen in the code, and `withdrawn` is a guess.
- The check items' `null` meaning "didn't finish" is inferred from evidence().
- Nothing here was run: not php -l, not the test, not the fingerprint check, not the zip check.
- The ticket number for agent 02's release is not in the attached files.