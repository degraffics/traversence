<?php
// app/lib/SupportIntake.php — the support queue's one door (decisions/0184 §1, §7; support step 5, r5a; Jason, 2026-12-18: "shouldnt you have an
// intake process that addresses the carry over and conforms data into our tickets correctly?"). Every ticket enters through
// SupportIntake::receive(source, payload); SupportQueue::open() is underneath it. Each source has a conformance map as data
// (app/data/support-intake-map.json, byte-equal to releases/support-intake-map.json; a test keeps them equal): a mapped value comes from a rule applied
// to the source's own data, and the rule that decided is written on the ticket. Where no rule decides, the field is flagged "needs mapping: <field>",
// its provisional value is stored (a ticket can't exist without one), and the first task (Diagnose's "confirm category and area") settles it:
// never a silent default. An imported ticket enters at Incoming; the old record is the first thread line and the old stage is information on it;
// no transition is replayed. The category picks the playbook (app/data/support-queue-playbooks.json) and the playbook's first-status steps become
// the ticket's tasks. PHP 8.0 (R37).
declare(strict_types=1);

require_once __DIR__ . '/SupportQueue.php';

final class SupportIntake
{
    public const MAP_FILE = __DIR__ . '/../data/support-intake-map.json';
    public const PLAYBOOK_FILE = __DIR__ . '/../data/support-queue-playbooks.json';
    /** The fields a rule can decide, in the order the thread names them. */
    public const FIELDS = ['channel', 'category', 'area', 'priority', 'tier'];

    private static ?array $map = null;

    /** The conformance maps (a file or, for tests, an array given to useMap). */
    public static function map(): array
    {
        if (self::$map === null) {
            $j = is_file(self::MAP_FILE) ? json_decode((string) file_get_contents(self::MAP_FILE), true) : null;
            if (!is_array($j) || !isset($j['sources'])) throw new RuntimeException('The intake map is missing or unreadable (app/data/support-intake-map.json).');
            self::$map = $j;
        }
        return self::$map;
    }

    /** Tests: use this map instead of the file (null: read the file again). */
    public static function useMap(?array $m): void { self::$map = $m; }

    private static function s($v): string { return is_scalar($v) ? trim((string) $v) : ''; }

    /**
     * One rule list against a record: [value, why] of the first rule that decides, or [null, '']. A rule that names something outside the allowed
     * values is skipped (the validator test refuses such a map before it ships).
     */
    public static function decide(array $rules, array $rec, string $field): array
    {
        foreach ($rules as $r) {
            $op = (string) ($r['op'] ?? ''); $f = (string) ($r['field'] ?? ''); $v = self::s($rec[$f] ?? '');
            $out = null;
            if ($op === 'eq') { if ($v !== '' && strcasecmp($v, self::s($r['value'] ?? '')) === 0) $out = $r['then'] ?? null; }
            elseif ($op === 'in') { foreach ((array) ($r['value'] ?? []) as $x) if ($v !== '' && strcasecmp($v, self::s($x)) === 0) { $out = $r['then'] ?? null; break; } }
            elseif ($op === 'prefix') { $p = self::s($r['value'] ?? ''); if ($p !== '' && strncasecmp($v, $p, strlen($p)) === 0) $out = $r['then'] ?? null; }
            elseif ($op === 'nonempty') { if ($v !== '') $out = $r['then'] ?? null; }
            elseif ($op === 'table') { $k = strtolower($v); foreach ((array) ($r['table'] ?? []) as $key => $val) if ($k !== '' && strtolower((string) $key) === $k) { $out = $val; break; } }
            elseif ($op === 'int_in') { if ($v !== '' && ctype_digit($v) && in_array((int) $v, array_map('intval', (array) ($r['value'] ?? [])), true)) $out = (int) $v; }
            elseif ($op === 'path_in_text') {
                $text = ''; foreach ((array) ($r['fields'] ?? []) as $ff) $text .= ' ' . self::s($rec[(string) $ff] ?? '');
                $found = [];
                if (preg_match_all('~/admin/([a-z0-9_]+)/([a-z0-9_]+)~', $text, $m, PREG_SET_ORDER)) foreach ($m as $x) $found[$x[1] . '/' . $x[2]] = true;
                $found = array_values(array_filter(array_keys($found), fn ($k) => in_array($k, SupportQueue::areas(), true)));
                if (count($found) === 1) $out = $found[0];
            }
            if ($out !== null && self::allowed($field, $out)) return [$out, (string) ($r['why'] ?? $op)];
        }
        return [null, ''];
    }

    /** Whether a mapped value is one 0184 §1 allows for the field. */
    public static function allowed(string $field, $v): bool
    {
        switch ($field) {
            case 'channel': return in_array($v, SupportQueue::CHANNELS, true);
            case 'category': return in_array($v, SupportQueue::CATEGORIES, true);
            case 'area': return in_array($v, SupportQueue::areas(), true);
            case 'priority': return is_int($v) && isset(SupportQueue::PRIORITIES[$v]);
            case 'tier': return is_int($v) && isset(SupportQueue::TIERS[$v]);
        }
        return false;
    }

    /**
     * Conform a source's record: ['values' => the ticket's fields, 'rules' => field => why, 'flags' => the fields no rule decided (their values are
     * the map's provisional ones), 'info' => the source's own words kept as information]. Pure: nothing is read or written.
     */
    public static function conform(string $source, array $rec): array
    {
        $src = self::map()['sources'][$source] ?? null;
        if (!is_array($src)) throw new RuntimeException('The intake door has no map for "' . $source . '".');
        $fields = (array) $src['fields']; $prov = (array) ($src['provisional'] ?? []);
        $values = []; $rules = []; $flags = [];
        foreach (self::FIELDS as $f) {
            [$v, $why] = self::decide((array) ($fields[$f]['rules'] ?? []), $rec, $f);
            if ($v === null) { $flags[] = $f; $values[$f] = $prov[$f] ?? null; } else { $values[$f] = $v; $rules[$f] = $why; }
            if ($values[$f] === null || !self::allowed($f, $values[$f])) throw new RuntimeException('The map for "' . $source . '" has no allowed provisional value for ' . $f . '.');
        }
        $sub = (array) ($fields['subject'] ?? []);
        $values['subject'] = mb_substr((string) preg_replace('/\s+/', ' ', self::s($rec[(string) ($sub['copy'] ?? 'what')] ?? '')), 0, (int) ($sub['max'] ?? 255));
        $parts = [];
        foreach ((array) ($fields['request']['join'] ?? []) as $j) { $t = self::s($rec[(string) $j[0]] ?? ''); if ($t !== '') $parts[] = (string) ($j[1] ?? '') . $t; }
        $values['request'] = implode("\n\n", $parts);
        $values['sent_by'] = '';
        foreach ((array) ($fields['sent_by']['first_of'] ?? []) as $k) if (($t = self::s($rec[(string) $k] ?? '')) !== '') { $values['sent_by'] = $t; break; }
        $info = [];
        foreach ((array) ($src['info_fields'] ?? []) as $k) if (($t = self::s($rec[(string) $k] ?? '')) !== '') $info[(string) $k] = $t;
        return ['values' => $values, 'rules' => $rules, 'flags' => $flags, 'info' => $info];
    }

    /**
     * r5t: every step of a category's playbook as the engine reads it: id, status, part (the task's words), action, agent (the owner's role, or the
     * accountable role of a code step), condition ('' when the step always applies), deps (step ids). Pure: the file only.
     */
    public static function stepsFor(string $category): array
    {
        $out = [];
        $j = is_file(self::PLAYBOOK_FILE) ? json_decode((string) file_get_contents(self::PLAYBOOK_FILE), true) : null;
        foreach ((array) ($j['playbooks'] ?? []) as $p) {
            if (strcasecmp((string) ($p['category'] ?? ''), $category) !== 0) continue;
            foreach ((array) ($p['steps'] ?? []) as $s) {
                $o = (array) ($s['owner'] ?? []);
                $out[] = ['id' => (string) ($s['id'] ?? ''), 'status' => (string) ($s['status'] ?? ''), 'part' => (string) ($s['part'] ?? ''), 'action' => (string) ($s['action'] ?? 'task'),
                          'agent' => (string) ($o['role'] ?? $o['accountable'] ?? 'Project Manager'), 'condition' => trim((string) ($s['condition'] ?? '')),
                          'deps' => array_values(array_map('strval', (array) ($s['depends_on'] ?? [])))];
            }
        }
        return $out;
    }

    /** The tasks the category's playbook makes for a new ticket: its steps in the first working status (Diagnosing), or the one standing task. */
    public static function tasksFor(string $category, array $flags): array
    {
        $out = [];
        $j = is_file(self::PLAYBOOK_FILE) ? json_decode((string) file_get_contents(self::PLAYBOOK_FILE), true) : null;
        foreach ((array) ($j['playbooks'] ?? []) as $p) {
            if (strcasecmp((string) ($p['category'] ?? ''), $category) !== 0) continue;
            foreach ((array) ($p['steps'] ?? []) as $s) {
                if ((string) ($s['status'] ?? '') !== 'Diagnosing') continue;
                $o = (array) ($s['owner'] ?? []);
                $out[] = [(string) $s['part'] . ($flags && stripos((string) $s['part'], 'confirm category') !== false ? ' (needs mapping: ' . implode(', ', $flags) . ')' : ''),
                          (string) ($s['action'] ?? 'diagnose'), (string) ($o['role'] ?? $o['accountable'] ?? 'Project Manager')];
            }
        }
        if (!$out) $out[] = ['Confirm category and area' . ($flags ? ' (needs mapping: ' . implode(', ', $flags) . ')' : ''), 'diagnose', 'Project Manager'];
        return $out;
    }

    /**
     * The one door. $payload is the source's own record; the ticket enters at Incoming through SupportQueue::open(). Returns ['id', 'ticket_no',
     * 'created' (false: this source's record is already a ticket, nothing was added), 'flags', 'rules']. $key: the source's own id for the record
     * (default: the map's id_field), kept as legacy_task_id for the Work queue so a second run adds nothing.
     */
    public static function receive(string $source, array $payload, ?PDO $pdo = null, string $who = '', string $tz = ''): array
    {
        $pdo = $pdo ?? Database::connection();
        SupportQueue::ensure($pdo);
        $map = self::map()['sources'][$source] ?? null; if (!is_array($map)) throw new RuntimeException('The intake door has no map for "' . $source . '".');
        $key = (int) self::s($payload[(string) ($map['id_field'] ?? 'id')] ?? 0);
        $who = $who !== '' ? $who : 'Intake (' . $source . ')';
        if ($source === 'work_queue' && $key > 0) {
            $q = $pdo->prepare('SELECT id, ticket_no FROM support_tickets WHERE legacy_task_id = ? LIMIT 1'); $q->execute([$key]); $o = $q->fetch(PDO::FETCH_ASSOC);
            if ($o) { self::takeDoneWhen($pdo, (int) $o['id'], $payload, $who, $tz); return ['id' => (int) $o['id'], 'ticket_no' => (string) $o['ticket_no'], 'created' => false, 'flags' => [], 'rules' => []]; }
        }
        $c = self::conform($source, $payload); $v = $c['values'];
        $label = $source === 'work_queue' ? 'Work-queue ticket #' . $key : 'the ' . $source . ' record';
        $old = $c['info'] ? implode('; ', array_map(fn ($k, $x) => $k . ' ' . $x, array_keys($c['info']), $c['info'])) : 'nothing more';
        $how = $c['rules'] ? implode('; ', array_map(fn ($k, $w) => $k . ' ' . $v[$k] . ' (' . $w . ')', array_keys($c['rules']), $c['rules'])) : 'no field was decided by a rule';
        $first = 'Imported from ' . $label . ' as received; its old record is kept below and is not replayed. Old state, for information only: ' . $old . '. Mapped by rule: ' . $how . '.'
            . ($c['flags'] ? ' needs mapping: ' . implode(', ', $c['flags']) . ' (stored provisionally: ' . implode(', ', array_map(fn ($f) => $f . ' ' . $v[$f], $c['flags'])) . ').' : '');
        $raw = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $id = SupportQueue::open($pdo, $v + ['legacy_task_id' => $source === 'work_queue' && $key > 0 ? $key : null, 'first' => ['kind' => 'import', 'body' => $first, 'evidence' => $raw]], $who, $tz);
        if ($source === 'work_queue') self::takeDoneWhen($pdo, $id, $payload, $who, $tz);
        $t = SupportQueue::ticket($pdo, $id);
        if ($c['flags']) SupportQueue::line($pdo, $id, 'action', $who, 'needs mapping: ' . implode(', ', $c['flags']) . '. Diagnosing confirms it (decisions/0184 §1); nothing was defaulted without saying so.', '', '', $tz);
        $pdo->prepare('UPDATE support_tickets SET capacity_wait = 1 WHERE id = ?')->execute([$id]);   // r5f: the clock waits for the first task's runner (SupportRun::onTask clears it)
        foreach (self::tasksFor((string) $v['category'], $c['flags']) as [$task, $action, $agent]) SupportQueue::addTask($pdo, $id, $task, $action, $agent, $who, $tz);
        return ['id' => $id, 'ticket_no' => (string) $t['ticket_no'], 'created' => true, 'flags' => $c['flags'], 'rules' => $c['rules']];
    }

    /**
     * #2263 Release A (item 7): the ticket keeps the Work ticket's current Done-when (its done_when field as the Work queue holds it now), never
     * the words of its original request: taken at intake and again whenever the door sees the Work ticket, one thread line when it changes.
     * A Done-when set on the ticket itself by a cited set_field action is the ticket's own and is never written over. Never throws.
     */
    public static function takeDoneWhen(PDO $pdo, int $id, array $payload, string $who, string $tz = ''): void
    {
        try {
            $dw = mb_substr(trim((string) ($payload['done_when'] ?? '')), 0, 2000); if ($dw === '') return;
            $q = $pdo->prepare('SELECT done_when FROM support_tickets WHERE id = ?'); $q->execute([$id]); $cur = trim((string) $q->fetchColumn());
            if ($cur === $dw) return;
            $own = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND body LIKE 'Applied (%set done_when%'"); $own->execute([$id]);
            if ($cur !== '' && (int) $own->fetchColumn() > 0) return;
            $pdo->prepare('UPDATE support_tickets SET done_when = ? WHERE id = ?')->execute([$dw, $id]);
            SupportQueue::line($pdo, $id, 'action', $who, 'Done-when ' . ($cur === '' ? 'taken' : 'updated') . ' from Work-queue ticket #' . (int) ($payload['id'] ?? 0) . ' (its current Done-when): ' . mb_substr($dw, 0, 600), '', '', $tz);
        } catch (Throwable $x) {
            error_log('support intake done_when: ' . $x->getMessage());
            try { if (isset((self::map()['sources'] ?? [])['system'])) SupportIntake::receive('system', ['id' => 'intake-done-when-' . $id, 'what' => 'Intake could not keep a Work ticket\'s current Done-when', 'detail' => mb_substr($x->getMessage(), 0, 300) . ' (support ticket #' . $id . '). Next: the Project Manager sets it with a cited set_field action; the next intake tries again.', 'component' => 'support-queue'], $pdo); } catch (Throwable $y) { self::noGo($pdo, 'Intake could not keep the Done-when of support ticket #' . $id, 'set it with a cited set_field action'); }
        }
    }

    /** A Work-queue ticket as the door's payload: its row, with its level and its asked_by as the queue reads them. Null: no such ticket. */
    public static function fromWorkQueue(PDO $pdo, int $id): ?array
    {
        $st = $pdo->prepare("SELECT * FROM control_gauge_tasks WHERE id = ? AND kind = 'fix'"); $st->execute([$id]); $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        $level = '';
        try { if (is_file(__DIR__ . '/QueueTruth.php')) { require_once __DIR__ . '/QueueTruth.php'; $level = (string) QueueTruth::level($r); } } catch (Throwable $x) { $level = ''; }
        return ['id' => (int) $r['id'], 'at_utc' => str_replace(' ', 'T', (string) $r['at']) . 'Z', 'gauge' => (string) $r['gauge'], 'what' => (string) $r['what'], 'why' => (string) $r['why'],
            'done_when' => (string) ($r['done_when'] ?? ''), 'goal' => (string) ($r['goal'] ?? ''), 'who' => (string) $r['who'], 'owner' => (string) $r['owner'], 'release' => (string) $r['rel'],
            'ticket' => (string) $r['ticket'], 'stage' => (string) ($r['stage'] ?? ''), 'hold' => (string) ($r['hold'] ?? ''), 'tier' => $r['tier'] === null ? '' : (string) $r['tier'],
            'priority' => $r['priority'] === null ? '' : (string) $r['priority'], 'level' => $level, 'asked_by' => (string) ($r['asked_by'] ?? '')];
    }

    /**
     * The first batch, once (the clock's script calls this): nothing happens until the map's first_batch.approved names who approved it; each listed
     * Work ticket is taken by its id once. Returns the ticket numbers made, 'skipped' (already tickets) and 'missing' (not on the Work queue).
     */
    public static function runApproved(PDO $pdo, string $who = 'Intake (work_queue)'): array
    {
        $b = (array) (self::map()['first_batch'] ?? []); $out = ['made' => [], 'skipped' => 0, 'missing' => [], 'failed' => [], 'flagged' => 0];
        if (self::s($b['approved'] ?? '') === '' || !$b['ids']) return $out;
        foreach ((array) $b['ids'] as $i) {
            try {   // one ticket that fails never stops the others (or the clock): it is recorded as a No-go with its next step
                $p = self::fromWorkQueue($pdo, (int) $i);
                if (!$p) { $out['missing'][] = (int) $i; continue; }
                $r = self::receive((string) $b['source'], $p, $pdo, $who);
                if ($r['created']) { $out['made'][] = $r['ticket_no']; if ($r['flags']) $out['flagged']++; } else $out['skipped']++;
            } catch (Throwable $x) {
                $out['failed'][(int) $i] = mb_substr($x->getMessage(), 0, 200);
                self::noGo($pdo, 'Intake of Work ticket #' . (int) $i . ' failed: ' . mb_substr($x->getMessage(), 0, 200), 'read that Work ticket, fix the field the message names or its rule in app/data/support-intake-map.json, and the clock tries again within 5 minutes');
            }
        }
        if ($out['missing']) self::noGo($pdo, 'Intake found no Work ticket #' . implode(', #', $out['missing']) . ' (kind fix) on the Work queue', 'check the id in the map\'s first_batch.ids against the Work queue; a wrong id is removed from the map in a release, and the rest are unaffected');
        return $out;
    }

    /**
     * A silent stop becomes a recorded No-go (0184 §5's note, R26): one Control log line (its time is the log's) naming what stopped, its owner and the
     * next step. The same line is not written twice. Never throws.
     */
    public static function noGo(PDO $pdo, string $what, string $next, string $owner = 'the Project Manager (session manager)'): void
    {
        try {
            require_once __DIR__ . '/ControlLog.php'; ControlLog::ensure($pdo);
            $m = mb_substr('No-go: ' . $what . '. Owner: ' . $owner . '. Next step: ' . $next . '.', 0, 400);
            $q = $pdo->prepare("SELECT COUNT(*) FROM control_log WHERE proc = 'support intake' AND what = ?"); $q->execute([$m]);
            if ((int) $q->fetchColumn() === 0) ControlLog::add($pdo, 'control', 'support intake', $m, 'the system');
        } catch (Throwable $x) { error_log('support intake no-go: ' . $x->getMessage()); }
    }

    /**
     * The one-time proof ticket ("Test ticket: new support queue", TRV-20261218-00013) closed once, so the Founder's open list shows only his 12
     * (the Senior CEO's Tier IV ruling on #2263): through SupportQueue::apply ('confirmed', Resolved → Closed), a thread line with the reason, nothing
     * deleted. Safe twice: only a Resolved one is touched. Returns the ticket number it closed, or ''.
     */
    /** r5g (the Senior CEO): the proof ticket's close was worded "The requester confirmed", which no requester did. The old line stays; one new line corrects it, once. */
    public static function correctProofLabelOnce(PDO $pdo, int $id): bool
    {
        $q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND kind = 'status' AND body LIKE 'The requester confirmed%'"); $q->execute([$id]);
        if ((int) $q->fetchColumn() === 0) return false;
        $q = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND body LIKE 'Correction:%'"); $q->execute([$id]);
        if ((int) $q->fetchColumn() > 0) return false;
        SupportQueue::line($pdo, $id, 'action', 'the system', 'Correction: the status line above says the requester confirmed; no requester did. This ticket was closed by ruling (the Senior CEO\'s Tier IV ruling, #2263: test ticket, proof done).');
        return true;
    }

    public static function closeProofOnce(PDO $pdo): string
    {
        $st = $pdo->prepare("SELECT id, status FROM support_tickets WHERE channel = 'Founder' AND subject = 'Test ticket: new support queue' ORDER BY id LIMIT 1"); $st->execute();
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return '';
        if ((string) $r['status'] === 'Closed') { self::correctProofLabelOnce($pdo, (int) $r['id']); return ''; }
        if ((string) $r['status'] !== 'Resolved') return '';
        SupportQueue::apply($pdo, (int) $r['id'], 'closed_by_ruling', ['reason' => 'test ticket, proof done (the Senior CEO\'s Tier IV ruling, #2263)'], 'the Senior CEO (Tier IV ruling, #2263)');
        $t = SupportQueue::ticket($pdo, (int) $r['id']);
        return (string) ($t['ticket_no'] ?? '');
    }
}
