Matches its row.

## TeamRunner.php

### BUILT (changed)
```php
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'sequence', 'stall', 'schema'];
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
        if ($step === 'schema') {   // a Work ticket naming a migration on this site, once per reading of those files (open, accepted or dismissed)
            if ($tk !== 'work') return false;
            $s = self::schemaFor($pdo, $t);
            return $s !== null && !self::schemaSeen($pdo, (int) $t['id'], (string) $s['sig']);
        }
        return false;
    }
```

### schemaFor (added, after applies)
```php
    /**
     * The Schema & Migration Guards' schema step (agent 07; team-agents-rules.md row 07): the migrations a Work ticket names
     * (app/migrations/*.sql in its words or steps), read from this site's own files, never run. [tier, territory, does, why,
     * files, sig], or null when code doesn't settle it: no migration named, none here to read, or ReleaseKind::writes() reads
     * a write the verbs below don't name (no guesswork, jason-spec §4.5: nothing is proposed).
     */
    public static function schemaFor(PDO $pdo, array $t): ?array
    {
        $words = implode("\n", [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['in_scope'] ?? ''), (string) ($t['build_brief'] ?? '')]);
        try { foreach (GaugeTasks::steps($pdo, (int) $t['id']) as $st) $words .= "\n" . $st['see'] . ' ' . $st['do_what']; } catch (Throwable $x) {}
        if (!preg_match_all('#\bapp/migrations/[\w.-]+\.sql\b#', $words, $m)) return null;
        // ASSUMPTION: a migration named app/migrations/X.sql lives at <repo root>/app/migrations/X.sql (this file is app/lib/, as
        // backendFile()'s 'app/migrations/' prefix reads). The class [\w.-] holds no '/', so a name can't leave that folder.
        $root = dirname(__DIR__, 2); $files = [];
        foreach (array_unique($m[0]) as $p) {
            $f = $root . '/' . $p; if (!is_file($f) || !is_readable($f)) continue;
            $text = file_get_contents($f); if (is_string($text)) $files[$p] = $text;
        }
        if (!$files) return null;
        $s = self::schemaFrom($files); if ($s === null) return null;
        if ($s['tier'] === 2) {   // a second reading: the release line's own (ReleaseKind::writes, as backendFile calls it); if they disagree, propose nothing
            try { require_once __DIR__ . '/ReleaseKind.php'; foreach ($files as $text) if (ReleaseKind::writes($text)) return null; } catch (Throwable $x) { return null; }
        }
        return $s;
    }

    /**
     * schemaFor's rule, without the database: path => SQL text. A migration that updates, deletes, drops, renames, truncates or
     * alters a column (MODIFY, CHANGE) touches the data territory (TERRITORIES['data']['sql'], through tier()); one that only
     * creates, adds or inserts is Tier 2. Comments, quoted strings and `names` are read past; ON UPDATE / ON DELETE in a column
     * or key definition isn't a write. null when no statement is there to read.
     */
    public static function schemaFrom(array $files): ?array
    {
        $res = ['UPDATE' => '/(?<!\bON )\bUPDATE\b/i', 'DELETE' => '/(?<!\bON )\bDELETE\b/i', 'DROP' => '/\bDROP\b/i', 'RENAME' => '/\bRENAME\b/i',
            'TRUNCATE' => '/\bTRUNCATE\b/i', 'MODIFY' => '/\bALTER TABLE\b[^;]*\bMODIFY\b/i', 'CHANGE' => '/\bALTER TABLE\b[^;]*\bCHANGE\b/i'];
        $words = ['UPDATE' => 'updates rows', 'DELETE' => 'deletes rows', 'DROP' => 'drops', 'RENAME' => 'renames', 'TRUNCATE' => 'truncates', 'MODIFY' => 'alters a column', 'CHANGE' => 'alters a column'];
        ksort($files); $verbs = []; $any = false;
        foreach ($files as $sql) {
            $s = (string) preg_replace(['#/\*.*?\*/#s', '/(^|\s)(--\s|#)[^\n]*/', "/'(?:[^'\\\\]|\\\\.)*'/s", '/"(?:[^"\\\\]|\\\\.)*"/s', '/`[^`]*`/'], [' ', '$1', "''", '""', '`x`'], (string) $sql);
            $s = (string) preg_replace('/\s+/', ' ', $s);
            if (preg_match('/\b(CREATE|ALTER|INSERT|UPDATE|DELETE|DROP|RENAME|TRUNCATE)\b/i', $s)) $any = true;
            foreach ($res as $v => $re) if (preg_match($re, $s)) $verbs[$v] = true;
        }
        $base = ['files' => array_keys($files), 'sig' => substr(sha1((string) json_encode($files)), 0, 16)];
        if ($verbs) {
            [$tier, $b] = self::tier('', array_map(fn ($v) => 'sql:' . $v, array_keys($verbs)));
            $does = array_values(array_unique(array_map(fn ($v) => $words[$v], array_keys($verbs))));
            return ['tier' => $tier, 'territory' => $b, 'does' => $does, 'why' => 'it ' . implode(', ', $does) . ': a high-risk territory, ' . lcfirst((string) (GaugeTasks::BOUNDARIES[$b] ?? $b))] + $base;
        }
        if (!$any) return null;
        return ['tier' => 2, 'territory' => '', 'does' => ['only adds'], 'why' => 'it only adds'] + $base;
    }

    /** Was this reading of a ticket's migrations proposed before (open, accepted or dismissed)? On a read error, yes: nothing is proposed. */
    private static function schemaSeen(PDO $pdo, int $task, string $sig): bool
    {
        try { $st = $pdo->prepare("SELECT 1 FROM team_runs WHERE task_id = ? AND step = 'schema' AND proposal LIKE ? LIMIT 1"); $st->execute([$task, '%"sig":"' . $sig . '"%']); return (bool) $st->fetchColumn(); } catch (Throwable $x) { return true; }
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
            if ($step === 'schema') {   // proposes at every ceiling (STEP_AT); code only (no STEP_AI entry), or applies() gave it no work
                $s = self::schemaFor($pdo, $t); if (!$s) return '';
                return self::log($pdo, $role, $id, $step, 'its migration' . (count($s['files']) === 1 ? '' : 's') . ' ' . implode(', ', $s['files']) . ' (read, never run)' . self::laneSeen($pdo, $t),
                    'Proposed: Tier ' . $s['tier'] . ' (' . $s['why'] . ')', 'proposed', '',
                    ['tier' => (int) $s['tier'], 'territory' => (string) $s['territory'], 'does' => $s['does'], 'files' => $s['files'], 'sig' => (string) $s['sig']],
                    'A proposal changes nothing until a person accepts it', null, 'task:' . $id);
            }
        } catch (RuntimeException $x) { return self::log($pdo, $role, $id, $step, $name, '', 'failed', $x->getMessage()); }
        return '';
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
        if ($r['step'] === 'schema') {   // the tier applied as the accepting person's Edit (History kept); a tier already as high or higher stays as it is
            $t = GaugeTasks::task($pdo, (int) $r['task_id']); if (!$t) throw new RuntimeException('That task isn\'t in the queue.');
            $to = (int) ($p['tier'] ?? 0); if ($to < 1 || $to > 5) throw new RuntimeException('That proposal names no tier.');
            if ((int) ($t['tier'] ?? 0) >= $to) { $settle(); return 'Accepted, and left as it stands: Tier ' . (int) $t['tier'] . ' (a tier is never lowered here).'; }
            // ASSUMPTION: GaugeTasks::edit takes 'tier' as it takes 'priority' (an Edit with History). If it doesn't, it throws here
            // and the proposal stays open, nothing changed. The column is control_gauge_tasks.tier (audit() reads $t['tier']).
            $msg = GaugeTasks::edit($pdo, (int) $r['task_id'], ['tier' => (string) $to], $who . ' (accepting ' . TeamRoster::actor(['name' => self::roleName($pdo, (string) $r['role'])]) . ')', $tz);
            $settle();
            return 'Accepted: Tier ' . $to . '. ' . $msg;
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
// tools/team-tests/team-schema-db.php — the Schema & Migration Guards' schema step (agent 07). Its reading first (no database),
// then, ON STAGING ONLY, its own tickets on gauge area:schema-test naming a migration already on this site (read, never run).
// Any proposal is dismissed and every ticket withdrawn at the end. It writes no migration, never switches the runner, never
// touches the ceiling or the tree, and makes no outside call or payment.
// Run on staging: php tools/team-tests/team-schema-db.php [repo root]
declare(strict_types=1);

$root = $argv[1] ?? (getenv('TRAV_ROOT') ?: dirname(__DIR__, 2));
require_once rtrim($root, '/') . '/app/lib/TeamRunner.php';
require_once rtrim($root, '/') . '/app/lib/Staging.php';

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'PASS' : 'FAIL') . ': ' . $name . "\n"; if (!$ok) $fail++; }

// its rule entry, as row 07 of team-agents-rules.md has it
check('rule: schema-guards, team.schema, Staff, no department', TeamRunner::STEPS['schema'][0] === 'schema-guards' && TeamRunner::STEPS['schema'][2] === 'team.schema' && TeamRunner::STEPS['schema'][3] === ['min' => 'staff', 'depts' => []]);
check('rule: proposes at every ceiling', array_values(array_unique(TeamRunner::STEP_AT['schema'])) === ['propose'] && count(TeamRunner::STEP_AT['schema']) === count(TeamRunner::CEILINGS));
check('rule: costs $0, code only', TeamRunner::STEP_COST_MICROS['schema'] === 0 && !isset(TeamRunner::STEP_AI['schema']));
check('built', TeamRunner::built('schema'));

$r = fn (string $sql) => TeamRunner::schemaFrom(['app/migrations/t.sql' => $sql]);
check('only adds: CREATE with ON UPDATE and ON DELETE is Tier 2', ($r("CREATE TABLE IF NOT EXISTS t (id INT, at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, p INT, FOREIGN KEY (p) REFERENCES q(id) ON DELETE CASCADE);")['tier'] ?? 0) === 2);
check('only adds: ALTER ADD COLUMN is Tier 2', ($r('ALTER TABLE t ADD COLUMN IF NOT EXISTS b INT;')['tier'] ?? 0) === 2);
check('only adds: a word in a string is not a verb', ($r("INSERT INTO t (a) VALUES ('drop it, then update');")['tier'] ?? 0) === 2);
check('only adds: a verb in a comment is not read', ($r("-- DROP TABLE t later\n/* DELETE too */\nCREATE TABLE IF NOT EXISTS t (id INT);")['tier'] ?? 0) === 2);
check('only adds: a `name` is not a verb', ($r('ALTER TABLE t ADD COLUMN `drop` INT;')['tier'] ?? 0) === 2);
foreach (['UPDATE t SET a = 1;' => 'updates rows', 'DELETE FROM t WHERE id = 1;' => 'deletes rows', 'DROP TABLE t;' => 'drops', 'ALTER TABLE t DROP COLUMN a;' => 'drops',
    'RENAME TABLE t TO u;' => 'renames', 'TRUNCATE TABLE t;' => 'truncates', 'ALTER TABLE t MODIFY a BIGINT;' => 'alters a column', 'ALTER TABLE t CHANGE a b INT;' => 'alters a column',
    'INSERT INTO t (a) VALUES (1) ON DUPLICATE KEY UPDATE a = 2;' => 'updates rows'] as $sql => $w) {
    $x = $r($sql);
    check('high-risk (data): ' . $sql, ($x['tier'] ?? 0) === 5 && ($x['territory'] ?? '') === 'data' && in_array($w, $x['does'] ?? [], true));
}
check('no statement: nothing proposed', $r('-- nothing here') === null && $r('') === null);
check('the same migration reads the same sig', ($r('DROP TABLE t;')['sig'] ?? 'a') === ($r('DROP TABLE t;')['sig'] ?? 'b') && ($r('DROP TABLE t;')['sig'] ?? '') !== ($r('DROP TABLE u;')['sig'] ?? ''));

if (!Staging::here()) { echo "SKIP: the database checks are staging only (this is not staging)\n"; echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n"; exit($fail === 0 ? 0 : 1); }
$pdo = Database::connection();
TeamRunner::ensure($pdo); GaugeTasks::ensure($pdo);
$who = 'schema-tests'; $made = []; $props = [];

$a = GaugeTasks::add($pdo, 'area:schema-test', 'Schema test plain ' . uniqid(), 'test', 'tests', $who, 0); $made[] = $a;
check('no migration named: no work', !TeamRunner::applies($pdo, 'schema', GaugeTasks::task($pdo, $a)));
$b = GaugeTasks::add($pdo, 'area:schema-test', 'Schema test app/migrations/no-such-' . uniqid() . '.sql', 'test', 'tests', $who, 0); $made[] = $b;
check('a migration not on this site: no work', !TeamRunner::applies($pdo, 'schema', GaugeTasks::task($pdo, $b)));

$mig = glob(rtrim($root, '/') . '/app/migrations/*.sql') ?: [];
if (!$mig) echo "SKIP: no .sql migration on this site to read\n";
else {
    $name = 'app/migrations/' . basename($mig[0]);
    $c = GaugeTasks::add($pdo, 'area:schema-test', 'Schema test ' . $name, 'test', 'tests', $who, 0); $made[] = $c;
    $s = TeamRunner::schemaFor($pdo, GaugeTasks::task($pdo, $c));
    check('reads it: Tier 2 or 5, or nothing when ReleaseKind disagrees', $s === null || (in_array($s['tier'], [2, 5], true) && $s['files'] === [$name]));
    $pdo->prepare('UPDATE control_gauge_tasks SET owner = ? WHERE id = ?')->execute(['A Person', $c]);
    check('mayWork refuses a person\'s ticket', !TeamRunner::mayWork(GaugeTasks::task($pdo, $c)));
    $pdo->prepare("UPDATE control_gauge_tasks SET owner = '' WHERE id = ?")->execute([$c]);
    if ($s !== null) {
        $tierBefore = (string) (GaugeTasks::task($pdo, $c)['tier'] ?? '');
        $role = ['slug' => 'schema-guards', 'name' => 'Schema & Migration Guards', 'status' => 'active', 'kind' => 'keeper', 'acts_level' => 'staff', 'acts_dept' => ''];
        TeamRunner::run($pdo, GaugeTasks::task($pdo, $c), 'schema', $role);
        $run = TeamRunner::runs($pdo, $c, 1)[0] ?? null;
        if (!$run || $run['state'] === 'refused') echo "SKIP: the run was refused by Permissions (team.schema): " . (string) ($run['why'] ?? '') . "\n";
        else {
            $props[] = (int) $run['id'];
            check('run proposes, never acts', $run['state'] === 'proposed' && $run['undo_data'] === null && $run['step'] === 'schema');
            check('a proposal changes nothing', (string) (GaugeTasks::task($pdo, $c)['tier'] ?? '') === $tierBefore);
            check('the open proposal holds a second one', !TeamRunner::applies($pdo, 'schema', GaugeTasks::task($pdo, $c)));
            $u = false; try { TeamRunner::undo($pdo, (int) $run['id'], $who); } catch (RuntimeException $x) { $u = true; }
            check('Undo refuses a proposal (Accept or Dismiss)', $u);
            TeamRunner::dismiss($pdo, (int) $run['id'], $who);
            check('dismissed: not proposed again for the same migration', !TeamRunner::applies($pdo, 'schema', GaugeTasks::task($pdo, $c)));
        }
    }
}

foreach ($props as $p) { try { TeamRunner::dismiss($pdo, $p, $who); } catch (Throwable $x) {} }
foreach (array_reverse($made) as $id) { try { GaugeTasks::withdraw($pdo, $id, 'schema-tests cleanup', $who); } catch (Throwable $x) {} }
echo $fail === 0 ? "ALL PASS\n" : "$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
```

## FAQ
### I'm on the Traversence team. What does the Schema & Migration Guards' suggestion on my ticket mean?
When a Work ticket names a migration (a file in app/migrations/ ending .sql), the Schema & Migration Guards read that file on the site and suggest the ticket's tier from what it does. If it only adds (new tables, new columns or indexes, new rows), they suggest Tier 2. If it updates, deletes, drops, renames, truncates or alters a column, they suggest the tier for the data territory, which is high-risk, and name what it does. They never run the migration, never take a ticket a person has, never move money and cost nothing. A suggestion changes nothing until you press Accept: then the tier is set as your own Edit, kept in its History, and a tier already as high or higher is left as it is. Dismiss it and nothing changes; it won't be suggested again for the same file unless the file changes.

## release.json
```json
{
  "ticket": "Agent online 07 (wave 2): Schema & Migration Guards (24), step schema",
  "title": "Schema & Migration Guards: propose a migration's tier from what it does",
  "why": "Row 07 of team-agents-rules.md, approved with the decision tree (Jason's ruling B, decisions/0180 §2). The rule entry is already live in release #346; this adds only its code, outside ruleData(), so the fingerprint and the Founder's approval stay.",
  "changes": [
    {"what": "Names schema in BUILT, so the step shows as working instead of 'coming with its release'", "where": "app/lib/TeamRunner.php (BUILT)"},
    {"what": "applies(): a Work ticket naming an app/migrations/*.sql on this site, once per reading of those files", "where": "app/lib/TeamRunner.php (applies)"},
    {"what": "schemaFor(), schemaFrom(), schemaSeen(): reads the migration (never runs it) and returns Tier 2 for only adds, or the data territory's tier for UPDATE, DELETE, DROP, RENAME, TRUNCATE, MODIFY, CHANGE; nothing when ReleaseKind::writes() disagrees", "where": "app/lib/TeamRunner.php (added after applies)"},
    {"what": "run(): the schema branch logs a proposal only, through self::log()", "where": "app/lib/TeamRunner.php (run)"},
    {"what": "accept(): applies the tier as the accepting person's Edit; never lowers a tier already on the ticket", "where": "app/lib/TeamRunner.php (accept)"},
    {"what": "Tests: the reading, the rule entry, and a proposal on staging, dismissed and cleaned up", "where": "tools/team-tests/team-schema-db.php"},
    {"what": "FAQ entry for staff", "where": "app/ui/faq.md"}
  ],
  "notes": "Costs $0: our own files and records only, no outside service, no paid AI. No migration, no new SQL UPDATE or DELETE. ruleData() is unchanged byte for byte. The step runs only once role schema-guards holds its level (Staff, no department), set by the session. Undo is unchanged: a proposal is Accepted or Dismissed; an accepted tier is an Edit with History."
}
```

## Not verified
- Nothing was run: the tests, the zip check and the fingerprint comparison are for the session.
- An assumption: GaugeTasks::edit accepts 'tier'. If it doesn't, Accept throws and nothing changes.
- An assumption: ReleaseKind::writes(string) returns true for a migration that writes.
- Only .sql migrations are read, because .php ones hold their SQL in strings. A ticket naming a .php migration gets no proposal.
- How a Work ticket's tier of 5 then routes (to a Resolution or the Founder) follows the existing flow and was not checked here.