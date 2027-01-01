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
    /** #2380: the follow marker's opening words (its evidence is {"follow":N}; written by receive only, for linkWork). */
    public const FOLLOW_LINE = 'Follows Work #';

    private static ?array $map = null;
    /** #2380: a lock-release failure opens its ticket once, never from inside that ticket's own receive. */
    private static bool $lockAlarm = false;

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
            elseif ($op === 'allowed') { if ($v !== '') foreach (self::allowedValues($field) as $x) if (strcasecmp($v, (string) $x) === 0) { $out = $x; break; } }   // the source names the value itself (a session's --area, --category)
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

    /** The values 0184 §1 allows for a field (the 'allowed' rule's list). */
    public static function allowedValues(string $field): array
    {
        switch ($field) {
            case 'channel': return SupportQueue::CHANNELS;
            case 'category': return SupportQueue::CATEGORIES;
            case 'area': return SupportQueue::areas();
            case 'priority': return array_keys(SupportQueue::PRIORITIES);
            case 'tier': return array_keys(SupportQueue::TIERS);
        }
        return [];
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
     * $follow (#2380; decisions/0184 §5's note, Tier IV move 21006): only linkWork passes it, at the moment its Work ticket is made, never a
     * payload field, a session or a page (the marker is code's alone): when this call creates the ticket, its thread says "Follows Work #N's
     * run" before its tasks are added, so SupportRun::onTask lets them wait for that Work ticket's own run (SupportRun::followed).
     * A keyed record (every source but work_queue) is looked up and opened under GET_LOCK('si:' . md5(key), 5), so two receives of the same
     * record make one ticket; the lock is released (finally) before the tasks are added. A lock not had in 5 s (0 or NULL): byKey is read again
     * and the door goes on. Inside a caller's transaction the lock does not help (the first ticket is not visible until that commit).
     */
    public static function receive(string $source, array $payload, ?PDO $pdo = null, string $who = '', string $tz = '', bool $follow = false): array
    {
        $pdo = $pdo ?? Database::connection();
        SupportQueue::ensure($pdo);
        $map = self::map()['sources'][$source] ?? null; if (!is_array($map)) throw new RuntimeException('The intake door has no map for "' . $source . '".');
        $skey = self::s($payload[(string) ($map['id_field'] ?? 'id')] ?? ''); $key = ctype_digit($skey) ? (int) $skey : 0;
        $who = $who !== '' ? $who : 'Intake (' . $source . ')';
        if ($source === 'work_queue' && $key > 0) {
            $q = $pdo->prepare('SELECT id, ticket_no FROM support_tickets WHERE legacy_task_id = ? LIMIT 1'); $q->execute([$key]); $o = $q->fetch(PDO::FETCH_ASSOC);
            if ($o) { self::takeDoneWhen($pdo, (int) $o['id'], $payload, $who, $tz); return ['id' => (int) $o['id'], 'ticket_no' => (string) $o['ticket_no'], 'created' => false, 'flags' => [], 'rules' => []]; }
        }
        // every other source keys its record by its own id (a session's key, an alarm's stable id): while its ticket is open, the same record finds it
        // (an alarm seen again is one ticket, never a stream); once that ticket is Closed, the record seen again is a new ticket
        $ik = $source !== 'work_queue' && $skey !== '' ? mb_substr($source . ':' . $skey, 0, 191) : '';
        $lock = $ik !== '' ? 'si:' . md5($ik) : ''; $held = false;
        try {
        if ($lock !== '') { try { $g = $pdo->prepare('SELECT GET_LOCK(?, 5)'); $g->execute([$lock]); $held = (int) $g->fetchColumn() === 1; } catch (Throwable $x) { $held = false; } }
        if ($ik !== '' && ($o = ($source === 'staff' ? self::byStaffKey($pdo, $skey) : self::byKey($pdo, $ik)))) {   // #2530: a form's key finds its ticket whatever its status
            if ($source === 'system') { try { self::repeat($pdo, (int) $o['id'], $payload, $tz); } catch (Throwable $x) { error_log('support intake repeat: ' . $x->getMessage()); if ($skey !== 'support-intake-repeat' && !self::$lockAlarm) { self::$lockAlarm = true; try { SupportIntake::receive('system', ['id' => 'support-intake-repeat', 'what' => 'The intake door could not count a repeat on its open ticket', 'detail' => 'ticket ' . $o['ticket_no'] . ': ' . mb_substr($x->getMessage(), 0, 300) . '. Next: the Project Manager reads the error; the repeat itself found its ticket, only its count line is missing.', 'component' => 'support-queue'], $pdo); } catch (Throwable $y) { self::noGo($pdo, 'a repeat\'s count was not written and its ticket could not be opened: ' . mb_substr($y->getMessage(), 0, 120), 'read the error log (support intake repeat)'); } finally { self::$lockAlarm = false; } } } }   // sm-system-ticket-key (#516): the count and the latest call, under the record's lock
            self::takeDoneWhen($pdo, (int) $o['id'], $payload, $who, $tz);
            return ['id' => (int) $o['id'], 'ticket_no' => (string) $o['ticket_no'], 'created' => false, 'flags' => [], 'rules' => []];
        }
        // a session's request about a Work ticket (support_move.py new --work <id>) is that Work ticket's support ticket: one ticket, never two
        $work = $source === 'session' && ctype_digit(self::s($payload['work'] ?? '')) ? (int) self::s($payload['work']) : 0;
        if ($work > 0) {
            $q = $pdo->prepare('SELECT id, ticket_no, intake_key FROM support_tickets WHERE legacy_task_id = ? LIMIT 1'); $q->execute([$work]); $o = $q->fetch(PDO::FETCH_ASSOC);
            if ($o) {
                if ((string) $o['intake_key'] === '' && $ik !== '') $pdo->prepare('UPDATE support_tickets SET intake_key = ? WHERE id = ?')->execute([$ik, (int) $o['id']]);
                SupportQueue::line($pdo, (int) $o['id'], 'action', $who, 'Linked: the session record ' . $skey . ' is about Work-queue ticket #' . $work . ', which is this ticket; its records land here.', '', '', $tz);
                self::takeDoneWhen($pdo, (int) $o['id'], $payload, $who, $tz);
                return ['id' => (int) $o['id'], 'ticket_no' => (string) $o['ticket_no'], 'created' => false, 'flags' => [], 'rules' => []];
            }
        }
        $c = self::conform($source, $payload); $v = $c['values'];
        $label = $source === 'work_queue' ? 'Work-queue ticket #' . $key : 'the ' . $source . ' record' . ($skey !== '' ? ' ' . $skey : '');
        $old = $c['info'] ? implode('; ', array_map(fn ($k, $x) => $k . ' ' . $x, array_keys($c['info']), $c['info'])) : 'nothing more';
        $how = $c['rules'] ? implode('; ', array_map(fn ($k, $w) => $k . ' ' . $v[$k] . ' (' . $w . ')', array_keys($c['rules']), $c['rules'])) : 'no field was decided by a rule';
        $first = 'Imported from ' . $label . ' as received; its old record is kept below and is not replayed. Old state, for information only: ' . $old . '. Mapped by rule: ' . $how . '.'
            . ($c['flags'] ? ' needs mapping: ' . implode(', ', $c['flags']) . ' (stored provisionally: ' . implode(', ', array_map(fn ($f) => $f . ' ' . $v[$f], $c['flags'])) . ').' : '');
        $raw = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        // #2530: a staff form's first line holds only what is needed (who made it, what code set, what is still to confirm); its words are the
        // ticket's subject and request only, never copied into the thread or its evidence. Code's own fields (fromStaff, never the form) go to open().
        $code = $source === 'staff' && is_array($payload['_code'] ?? null) ? $payload['_code'] : [];
        if ($source === 'staff') { $c['flags'] = array_values(array_unique(array_merge($c['flags'], array_map('strval', (array) ($code['flags'] ?? []))))); [$first, $raw] = self::staffFirst($c, $code, $who); $v['sent_by'] = $who; }
        $v += array_intersect_key($code, ['made_by_uid' => 1, 'about_uid' => 1, 'about_member' => 1]) + ($code ? ['sensitive' => !empty($code['sensitive'])] : []);   // SupportQueue::visibilityFor reads them in open()'s INSERT (#2525)
        $id = SupportQueue::open($pdo, $v + ['legacy_task_id' => $source === 'work_queue' && $key > 0 ? $key : ($work > 0 ? $work : null), 'first' => ['kind' => 'import', 'body' => $first, 'evidence' => $raw]], $who, $tz);
        if ($ik !== '') $pdo->prepare('UPDATE support_tickets SET intake_key = ? WHERE id = ?')->execute([$ik, $id]);
        if ($code) $pdo->prepare('UPDATE support_tickets SET made_subject = ?, is_test = ? WHERE id = ?')->execute([mb_substr(SupportQueue::maskCards((string) ($code['made_subject'] ?? '')), 0, 255), !empty($code['is_test']) ? 1 : 0, $id]);   // #2530 (22893): before addTask, whose SupportRun::onTask runs at once and reads is_test
        } finally { if ($held) { try { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]); } catch (Throwable $x) { error_log('support intake lock: ' . $x->getMessage()); if (!self::$lockAlarm) { self::$lockAlarm = true; try { SupportIntake::receive('system', ['id' => 'support-intake-lock', 'what' => 'The intake door could not release its record lock', 'detail' => mb_substr($x->getMessage(), 0, 300) . '. Next: the Project Manager reads the error; MySQL frees the lock when the connection ends, so the next request is not held past it.', 'component' => 'support-queue'], $pdo); } catch (Throwable $y) { SupportIntake::noGo($pdo, 'the intake door\'s record lock was not released and its ticket could not be opened: ' . mb_substr($y->getMessage(), 0, 120), 'read the error log (support intake lock ticket) and fix its cause'); } finally { self::$lockAlarm = false; } } } } }
        if ($follow && $source === 'work_queue' && $key > 0)   // #2380: the follow marker, by code only, before the tasks (SupportRun::followed reads it)
            SupportQueue::line($pdo, $id, 'action', 'the system', self::FOLLOW_LINE . $key . '\'s run: its tasks wait for that Work ticket\'s own run on the Work queue while it is open and active (decisions/0184 §5\'s note, move 21006); once it closes, is withdrawn or sits idle past the watchdog\'s limit, they run by their normal route.', '', '', $tz, null, '', (string) json_encode(['follow' => $key]));
        self::takeDoneWhen($pdo, $id, $payload, $who, $tz);   // every source's Done-when, when its record carries one (a session names it; an alarm does not)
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
            $from = isset($payload['key']) ? 'the session\'s record ' . self::s($payload['key']) : 'Work-queue ticket #' . (int) ($payload['id'] ?? 0);
            SupportQueue::line($pdo, $id, 'action', $who, 'Done-when ' . ($cur === '' ? 'taken' : 'updated') . ' from ' . $from . ' (its current Done-when): ' . mb_substr($dw, 0, 600), '', '', $tz);
        } catch (Throwable $x) {
            error_log('support intake done_when: ' . $x->getMessage());
            try { if (isset((self::map()['sources'] ?? [])['system'])) SupportIntake::receive('system', ['id' => 'intake-done-when-' . $id, 'what' => 'Intake could not keep a Work ticket\'s current Done-when', 'detail' => mb_substr($x->getMessage(), 0, 300) . ' (support ticket #' . $id . '). Next: the Project Manager sets it with a cited set_field action; the next intake tries again.', 'component' => 'support-queue'], $pdo); } catch (Throwable $y) { self::noGo($pdo, 'Intake could not keep the Done-when of support ticket #' . $id, 'set it with a cited set_field action'); }
        }
    }

    /**
     * #2530: support_tickets.is_test (1 = made by a test login, move 22301 (1)) and made_subject (the subject as its maker sent it, so the maker's view
     * never shows a later edit: the privacy guard's item 9, move 22519). R34: add-only, each guarded by information_schema, safe twice; R11: needs no person.
     */
    public static function ensureStaff(PDO $pdo): void
    {
        foreach (['is_test' => 'TINYINT NOT NULL DEFAULT 0', 'made_subject' => 'VARCHAR(255) NULL'] as $col => $def) {
            $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = ?"); $q->execute([$col]);
            if ((int) $q->fetchColumn() > 0) continue;
            try { $pdo->exec('ALTER TABLE support_tickets ADD COLUMN ' . $col . ' ' . $def); }
            catch (PDOException $x) { if (!in_array((int) ($x->errorInfo[1] ?? 0), [1060], true)) throw $x; }   // another request added it first
        }
        self::$hasTest = true;
    }

    private static ?bool $hasTest = null;
    /** #2530: whether support_tickets has is_test yet (ensureStaff adds it with the first staff ticket); read once a request. */
    public static function hasTest(PDO $pdo): bool
    {
        if (self::$hasTest) return true;
        try { $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'is_test'"); $q->execute(); return self::$hasTest = (int) $q->fetchColumn() > 0; }
        catch (Throwable $x) { return false; }
    }

    /**
     * #2530 (the PM's condition 6, 14:55 UTC): its maker closes a test ticket. Only a ticket with is_test = 1 and made_by_uid = this login, not yet Closed;
     * its open tasks are withdrawn, it is Closed with its reason, and the thread says so. A test ticket is a test, so it has no Undo (its maker makes another).
     * Returns the words for the page; a refusal throws and changes nothing.
     */
    public static function closeTest(PDO $pdo, int $id, int $uid, string $who, string $tz = ''): string
    {
        $t = SupportQueue::ticket($pdo, $id);
        if (!$t || !self::hasTest($pdo) || (int) ($t['is_test'] ?? 0) !== 1) throw new RuntimeException('Only a test ticket closes this way.');
        if ($uid < 1 || (int) ($t['made_by_uid'] ?? 0) !== $uid) throw new RuntimeException('Only the login that made this test ticket can close it.');
        if ((string) $t['status'] === 'Closed') return 'It is already closed.';
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE support_tasks SET status = 'Withdrawn', next_step = 'Withdrawn: its test ticket was closed by its maker' WHERE ticket_id = ? AND status IN ('Queued', 'No-go')")->execute([$id]);
            $pdo->prepare("UPDATE support_tickets SET status = 'Closed', status_at = UTC_TIMESTAMP(), closed_reason = 'a test ticket, closed by its maker' WHERE id = ?")->execute([$id]);
            SupportQueue::line($pdo, $id, 'status', $who, 'Closed: a test ticket, closed by its maker (move 22301 (1); the Project Manager\'s condition 6).', (string) $t['status'], 'Closed', $tz);
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
        return 'Closed: ' . $t['ticket_no'] . ', a test ticket.';
    }

    /** #2530: a staff form's one-time key: 16 to 64 letters, digits, - or _, made by the form when it opens (move 22301, "Duplicates"). */
    public const STAFF_KEY = '/^[A-Za-z0-9_-]{16,64}$/';
    /** #2530: the form's "About a member" choices (README "Create ticket"): Not sure, No, a member picked from accounts, a member who can't be found. */
    public const STAFF_ABOUT = ['unsure', 'no', 'member', 'member_unknown'];

    /**
     * #2530 (the ADR manager's condition 3, move 22491): the ticket a staff form's key made, whatever its status: a Closed one is still the one, and a
     * merged one answers with the ticket it joined (up to five joins). Null when the key made none.
     */
    public static function byStaffKey(PDO $pdo, string $key): ?array
    {
        if (preg_match(self::STAFF_KEY, $key) !== 1) return null;
        $q = $pdo->prepare('SELECT * FROM support_tickets WHERE intake_key = ? ORDER BY id LIMIT 1'); $q->execute(['staff:' . $key]); $o = $q->fetch(PDO::FETCH_ASSOC);
        for ($i = 0; $o && $o['merged_into'] !== null && $i < 5; $i++) { $q = $pdo->prepare('SELECT * FROM support_tickets WHERE id = ?'); $q->execute([(int) $o['merged_into']]); if (!($n = $q->fetch(PDO::FETCH_ASSOC))) break; $o = $n; }
        return $o ?: null;
    }

    /**
     * #2530: the staff source's first thread line and its evidence (ticket 2530's fix (c)): who made it on the form, what code set, what the person
     * chose and what is still to confirm. Never the subject, the request, a member's name or id, or the words a privacy check found: only their kind.
     * Returns [body, evidence JSON].
     */
    public static function staffFirst(array $c, array $code, string $who): array
    {
        $v = $c['values'];
        $chosen = array_values(array_filter(['category', 'area', 'priority'], fn ($f) => isset($c['rules'][$f])));
        $words = ['category' => 'category ' . $v['category'], 'area' => 'area ' . $v['area'], 'priority' => 'priority ' . (SupportQueue::PRIORITIES[(int) $v['priority']] ?? ''), 'about_member' => 'whether it\'s about a member', 'sensitive' => 'what was held'];
        $private = !empty($code['about_uid']) || !empty($code['about_member']) || !empty($code['sensitive']);
        $body = 'Made on the support queue\'s form by ' . $who . '. Set by code: channel ' . $v['channel'] . ', tier ' . SupportQueue::TIERS[(int) $v['tier']] . ', status Incoming, '
            . ($private ? 'private to the people working on it' : 'open to staff') . (!empty($code['is_test']) ? ', a test ticket (made by a test login)' : '') . '.'
            . ' Chosen: ' . ($chosen ? implode(', ', array_map(fn ($f) => $words[$f], $chosen)) : 'nothing beyond the subject and the request') . '.'
            . ($c['flags'] ? ' Still to confirm: ' . implode(', ', array_map(fn ($f) => $words[$f] ?? $f, $c['flags'])) . '.' : '')
            . (($prov = array_values(array_filter(['category', 'area', 'priority'], fn ($f) => in_array($f, $c['flags'], true)))) ? ' Until then it holds ' . implode(', ', array_map(fn ($f) => $words[$f], $prov)) . '.' : '')
            . (!empty($code['sensitive']) ? ' Held before anything reads the request: it has ' . (string) $code['sensitive'] . '.' : '');
        $ev = ['source' => 'staff', 'flags' => $c['flags']] + (!empty($code['sensitive']) ? ['held' => (string) $code['sensitive']] : []);
        return [$body, (string) json_encode($ev, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }

    /**
     * #2530: what in a staff form's words is held before anything reads them (0184's submission step 2, move 22451): its kind ('' when nothing), from
     * SupportQueue::privacy(): another person's email address or phone number, a password, key or token, or a held place (0066). A staff ticket may
     * name admin pages, so that check is left out here.
     */
    public static function heldKind(PDO $pdo, string $text): string
    {
        $why = SupportQueue::privacy($pdo, (string) preg_replace('~/admin/\S*|/api/\S*|staff_accounts~i', ' ', $text));
        if ($why === '') return '';
        foreach (['email address' => 'an email address', 'phone number' => 'a phone number', 'password, key or token' => 'a password, key or token', 'place we hold back' => 'a place we hold back (0066)'] as $k => $w) if (stripos($why, $k) !== false) return $w;
        return 'details we hold back';
    }

    /**
     * #2530: a staff login's Create ticket form, into the door (receive('staff', …)). $form: key, subject, request, and optionally category, area,
     * priority (2-4), about (STAFF_ABOUT) and member (a users.id picked from accounts). $me: uid, name, founder (Access::isFounder() on the POST),
     * test (Workspaces::isTestLogin), members (may read members). Everything else is code's: the channel and tier by the map, made_by_uid, who can
     * see it (SupportQueue::visibilityFor, from about_uid, about_member and sensitive), is_test. Nothing is sent to the member. Returns receive()'s
     * answer plus 'link'; 'created' is false when the same key already made its ticket. A refusal throws and changes nothing.
     */
    public static function fromStaff(PDO $pdo, array $form, array $me, string $tz = ''): array
    {
        $key = self::s($form['key'] ?? '');
        if (preg_match(self::STAFF_KEY, $key) !== 1) throw new RuntimeException('This form has no key: close it and open Create ticket again.');
        $uid = (int) ($me['uid'] ?? 0); $name = self::s($me['name'] ?? ''); if ($uid < 1 || $name === '') throw new RuntimeException('Sign in with your staff login.');
        $subject = (string) preg_replace('/\s+/u', ' ', self::s($form['subject'] ?? '')); $request = trim((string) ($form['request'] ?? ''));
        if ($subject === '') throw new RuntimeException('Say what it is about.');
        if (mb_strlen($subject) > 255) throw new RuntimeException('What it is about is ' . mb_strlen($subject) . ' characters: 255 at most.');
        if ($request === '') throw new RuntimeException('Say what you need.');
        $cat = self::s($form['category'] ?? ''); if ($cat !== '' && !in_array($cat, SupportQueue::CATEGORIES, true)) throw new RuntimeException('Choose a category from the list, or leave it at Not sure.');
        $area = self::s($form['area'] ?? ''); if ($area !== '' && !in_array($area, SupportQueue::areas(), true)) throw new RuntimeException('Only a page from the list counts: choose one, or leave Area at Not sure.');
        $pri = self::s($form['priority'] ?? '');
        if ($pri === '1') throw new RuntimeException('Critical is set by the Project Manager, on evidence: choose Urgent, Due or Routine, or leave it at Not sure.');
        if ($pri !== '' && !in_array($pri, ['2', '3', '4'], true)) throw new RuntimeException('Choose Urgent, Due or Routine, or leave Priority at Not sure.');
        $about = self::s($form['about'] ?? 'unsure'); if (!in_array($about, self::STAFF_ABOUT, true)) throw new RuntimeException('Say whether it is about a member: Not sure, No, a member, or a member you can\'t find.');
        $member = 0;
        if ($about === 'member') {
            $m = self::s($form['member'] ?? '');
            if (!ctype_digit($m) || (int) $m < 1) throw new RuntimeException('Pick the member from the accounts list, or choose "A member, but I can\'t find them".');
            if (empty($me['members'])) throw new RuntimeException('Your login doesn\'t read member accounts: choose "A member, but I can\'t find them" and the team will find them.');
            $q = $pdo->prepare('SELECT id FROM users WHERE id = ?'); $q->execute([(int) $m]);
            if (!$q->fetchColumn()) throw new RuntimeException('That account isn\'t here any more: search again, or choose "A member, but I can\'t find them".');
            $member = (int) $m;
        }
        $held = self::heldKind($pdo, $subject . "\n" . $request);
        $flags = array_merge($about === 'unsure' ? ['about_member'] : [], $held !== '' ? ['sensitive'] : []);
        $payload = ['key' => $key, 'login' => $name, 'founder' => !empty($me['founder']) ? '1' : '', 'subject' => $subject, 'request' => $request, 'category' => $cat, 'area' => $area, 'priority' => $pri,
            '_code' => ['made_by_uid' => $uid, 'about_uid' => $member > 0 ? $member : null, 'about_member' => in_array($about, ['member', 'member_unknown'], true), 'sensitive' => $held, 'is_test' => !empty($me['test']) ? 1 : 0, 'made_subject' => $subject, 'flags' => $flags]];   // is_test only names it on the first line; the column is set below
        self::ensureStaff($pdo);
        $r = self::receive('staff', $payload, $pdo, $name, $tz);
        // the subject as sent (item 9) and a test login's test ticket (move 22301 (1)) are set inside receive(), before its first task (#2530 build gate 22893)
        require_once __DIR__ . '/SupportRun.php';
        return $r + ['link' => SupportRun::ticketLink((int) $r['id'])];
    }

    /** #2530 (Look now): the ticket this login's form key made, or null; answers only the login that made it (made_by_uid), whatever its status. */
    public static function madeBy(PDO $pdo, string $key, int $uid): ?array
    {
        $o = self::byStaffKey($pdo, $key);
        if (!$o || $uid < 1 || (int) ($o['made_by_uid'] ?? 0) !== $uid) return null;
        require_once __DIR__ . '/SupportRun.php';
        return ['id' => (int) $o['id'], 'ticket_no' => (string) $o['ticket_no'], 'status' => (string) $o['status'], 'link' => SupportRun::ticketLink((int) $o['id'])];
    }

    /**
     * #2530: accounts for the form's "About a member" (picked from accounts, never typed: move 22301 (4)). Only a login that already reads members
     * calls it (the endpoint checks). 2 characters at least, 8 accounts at most, each its id, name and a masked email; the words searched are never
     * written anywhere.
     */
    public static function members(PDO $pdo, string $q): array
    {
        $q = trim($q); if (mb_strlen($q) < 2) return [];
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($q, 0, 80)) . '%';
        $st = $pdo->prepare('SELECT id, display_name, email FROM users WHERE display_name LIKE ? OR email LIKE ? ORDER BY display_name, id LIMIT 8'); $st->execute([$like, $like]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $u) { [$l, $d] = array_pad(explode('@', (string) $u['email'], 2), 2, ''); $out[] = ['id' => (int) $u['id'], 'name' => (string) $u['display_name'], 'hint' => $l !== '' ? mb_substr($l, 0, 1) . '***@' . $d : '']; }
        return $out;
    }

    /** The open ticket a source's record key names ("session:<key>", "system:<id>"), newest first; null when none is open. */
    public static function byKey(PDO $pdo, string $ik): ?array
    {
        SupportQueue::ensure($pdo);
        $q = $pdo->prepare("SELECT id, ticket_no FROM support_tickets WHERE intake_key = ? AND status <> 'Closed' AND merged_into IS NULL ORDER BY id DESC LIMIT 1"); $q->execute([$ik]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Every new Work-queue ticket is also its support ticket (Jason, 2026-12-24; CLAUDE.md's banner: the support queue is the only lane): GaugeTasks::add
     * calls this the moment a Work ticket exists, and GaugeTasks::fromGit again after a session's queue.py new has set its Done when, so the two never
     * diverge. Through the one door (receive('work_queue'), keyed by legacy_task_id: the second call only takes the current Done-when). Never throws:
     * a failure is a recorded No-go with its next step. Returns the door's answer, or null. #2380: called only for a Work ticket made in that call
     * (an old one found by the open-title or duplicate check is linked by #2334's rolling migration, 10 at a time), so the ticket it opens follows
     * that Work ticket's run (receive's $follow).
     */
    public static function linkWork(PDO $pdo, int $taskId, string $who = ''): ?array
    {
        if ($pdo->inTransaction()) { self::noGo($pdo, 'Work ticket #' . $taskId . ' was made inside its caller\'s transaction, so its support ticket was not opened then (the door\'s tables would commit it)', 'it is linked with the old Work tickets by #2334\'s rolling migration (10 at a time), never by hand'); return null; }
        try {
            $p = self::fromWorkQueue($pdo, $taskId); if (!$p) return null;
            return self::receive('work_queue', $p, $pdo, $who !== '' ? $who : 'Intake (work_queue)', '', true);
        } catch (Throwable $x) {
            self::noGo($pdo, 'Work ticket #' . $taskId . ' has no support ticket: ' . mb_substr($x->getMessage(), 0, 200), 'fix the field the message names or its rule in app/data/support-intake-map.json; the Work ticket is then linked with the old ones by #2334\'s rolling migration (10 at a time), never by hand');
            return null;
        }
    }

    /** What a session's record on a ticket is (the TaskCall shape, QueueDispatch::RECORD_KINDS's own words where they are the same), and its line's opening. */
    public const RECORD_KINDS = ['start' => 'Started', 'decision' => 'Decided', 'question' => 'Asked', 'answer' => 'Answered', 'action' => 'Done', 'files' => 'Files', 'release' => 'Release', 'result' => 'Result', 'end' => 'Finished'];

    /**
     * A session's record on its support ticket (Jason, 2026-12-24: "see everything that has been done even though you are … working as sessions"; R0:
     * a session acting as a role records what that role's agent would, so the agents learn from it): start, decision, question, answer, action
     * (each done thing, with its links: PRs, commits, queue moves), files, release, result, end (with its context and cost). One thread line, by
     * "<role> (<session>)", its whole record as JSON evidence; the Control log names it. Refused: an unknown kind, no role, no session, no note.
     * $r: kind, role, session, note, links (list of URLs or refs), cost_usd, context_k. Returns the thread line's id.
     */
    public static function record(PDO $pdo, int $ticketId, array $r, string $tz = ''): int
    {
        SupportQueue::ensure($pdo);
        $t = SupportQueue::ticket($pdo, $ticketId); if (!$t) throw new RuntimeException('no support ticket #' . $ticketId);
        $kind = self::s($r['kind'] ?? ''); if (!isset(self::RECORD_KINDS[$kind])) throw new RuntimeException('a record is one of: ' . implode(', ', array_keys(self::RECORD_KINDS)));
        $role = mb_substr(self::s($r['role'] ?? ''), 0, 40); $ses = mb_substr(self::s($r['session'] ?? ''), 0, 60); $note = trim((string) ($r['note'] ?? ''));
        if ($role === '') throw new RuntimeException('a record names the role the session acts as');
        if ($ses === '') throw new RuntimeException('a record names its session');
        if ($note === '') throw new RuntimeException('a record says what happened (its note)');
        $links = array_values(array_filter(array_map(fn ($l) => mb_substr(self::s($l), 0, 300), (array) ($r['links'] ?? [])), fn ($l) => $l !== ''));
        $cost = isset($r['cost_usd']) && is_numeric($r['cost_usd']) ? round(max(0.0, min(100000.0, (float) $r['cost_usd'])), 2) : null;
        $ctx = isset($r['context_k']) && is_numeric($r['context_k']) ? max(0, min(100000, (int) $r['context_k'])) : null;
        $tail = ($links ? ' Links: ' . implode(' · ', array_slice($links, 0, 20)) . '.' : '')
            . ($cost !== null || $ctx !== null ? ' ' . trim(($ctx !== null ? $ctx . 'k context' : '') . ($cost !== null ? ($ctx !== null ? ', ' : '') . '$' . number_format($cost, 2) : '')) . '.' : '');
        $body = mb_substr(self::RECORD_KINDS[$kind] . ' (' . $role . ', session ' . $ses . '): ' . $note, 0, 8000 - mb_strlen($tail)) . $tail;
        $ev = (string) json_encode(['record' => $kind, 'role' => $role, 'session' => $ses, 'note' => mb_substr($note, 0, 8000), 'links' => $links, 'cost_usd' => $cost, 'context_k' => $ctx], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $lid = SupportQueue::line($pdo, $ticketId, 'action', mb_substr($role . ' (' . $ses . ')', 0, 80), $body, '', '', $tz, null, '', $ev);
        try { ControlLog::add($pdo, 'control', '', SupportQueue::logName($t, '· ' . $role . ' (' . $ses . ') ' . strtolower(self::RECORD_KINDS[$kind]), ': ' . mb_strimwidth($note, 0, 300, '…')), $role . ' (' . $ses . ')', '', $tz); } catch (Throwable $x) { error_log('support record log: ' . $x->getMessage()); try { SupportIntake::receive('system', ['id' => 'support-record-log', 'what' => 'A session\'s record on a support ticket was not written to the Control log', 'detail' => mb_substr($x->getMessage(), 0, 300) . ' (ticket ' . $t['ticket_no'] . '; the record itself is on its thread). Next: the Project Manager reads the Control log\'s error and fixes its cause; the next record tries again.', 'component' => 'support-queue'], $pdo); } catch (Throwable $y) { self::noGo($pdo, 'a session\'s record on ' . $t['ticket_no'] . ' was not logged', 'read the error log (support record log) and fix its cause'); } }
        return $lid;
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

    /**
     * sm-system-ticket-key (#516; the CTO's diagnosis, support move 2779 (3)): one ticket per finding, never a stream (the intake map's own rule). A System
     * record seen again while its ticket is open folds into that ticket: its count and its latest call (the payload's 'call', else none) on one thread
     * line, the way the run-failures watcher counts since #3131 (one record per window, the next one says how many since). Inside REPEAT_WINDOW_MIN of
     * the last count line, that line's words and count are brought up to date (a machine counter, nobody's words); past it, a new line carries the
     * running count. $add: how many repeats this is (the fold below adds a group at once). Returns the count.
     */
    public const REPEAT_LINE = 'Seen again: ';
    public const REPEAT_WINDOW_MIN = 60;
    public static function repeat(PDO $pdo, int $id, array $payload, string $tz = '', int $add = 1): int
    {
        $call = mb_substr(self::s($payload['call'] ?? ''), 0, 120); $detail = mb_substr(self::s($payload['detail'] ?? ''), 0, 300);
        $q = $pdo->prepare("SELECT id, at, evidence FROM support_thread WHERE ticket_id = ? AND kind = 'action' AND body LIKE ? ORDER BY id DESC LIMIT 1");
        $q->execute([$id, self::REPEAT_LINE . '%']); $last = $q->fetch(PDO::FETCH_ASSOC) ?: null;
        $prev = $last ? json_decode((string) $last['evidence'], true) : null;
        $n = (is_array($prev) ? (int) ($prev['repeat'] ?? 0) : 0) + max(1, $add);
        $now = gmdate('Y-m-d H:i:s');
        $body = self::REPEAT_LINE . $n . ' time' . ($n === 1 ? '' : 's') . ' after this ticket opened; the latest' . ($call !== '' ? ', call ' . $call . ',' : '') . ' at ' . substr($now, 0, 16) . ' UTC'
            . ($detail !== '' ? ': ' . $detail : '') . '. One ticket per finding (the intake map\'s rule): a repeat adds to this count, never a new ticket.';
        $ev = (string) json_encode(['repeat' => $n, 'call' => $call, 'at' => $now], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $since = $last ? strtotime((string) $last['at'] . ' UTC') : false;
        if ($last && $since !== false && $since >= time() - self::REPEAT_WINDOW_MIN * 60) $pdo->prepare('UPDATE support_thread SET body = ?, evidence = ? WHERE id = ?')->execute([$body, $ev, (int) $last['id']]);
        else SupportQueue::line($pdo, $id, 'action', 'the system', $body, '', '', $tz, null, '', $ev);
        return $n;
    }

    /**
     * The family key (#516) a System ticket's intake key names: what the finding is about, never the call that saw it. ReleaseJob's
     * release-job-<ticket>-<call> and release-job-cannot-<ticket>-<call> are release-job-<ticket> and release-job-cannot-<ticket>; BatchRun's
     * build-job-end-<call> is build-job-end-<ticket>, the ticket its own code wrote at the end of the subject ("(#<ticket>)"). '' for any other.
     */
    public static function familyKey(string $ik, string $subject = ''): string
    {
        if (!str_starts_with($ik, 'system:')) return '';
        $k = substr($ik, 7);
        if (preg_match('/^release-job-cannot-(\d+)(?:-.+)?$/', $k, $m)) return 'system:release-job-cannot-' . $m[1];
        if (preg_match('/^release-job-(\d+)(?:-.+)?$/', $k, $m)) return 'system:release-job-' . $m[1];
        if (preg_match('/^build-job-end-\d+$/', $k)) return $ik;
        if (str_starts_with($k, 'build-job-end-') && preg_match('/\(#(\d+)\)\s*$/', $subject, $m)) return 'system:build-job-end-' . $m[1];
        return '';
    }

    /**
     * The open System tickets of one finding folded into one (#516; decisions/0184 §5: duplicates close with a reason): today's per-call tickets, and any
     * a race opens later, merge into the oldest of their family through SupportQueue::merge (its Undo: SupportQueue::unmerge), and the oldest takes the
     * family key, so the next repeat finds it. A sweep run by the support clock, safe twice: a merged one is never read again, and a family of one whose
     * key is already the family's is left alone. Never folds a busy ticket (SupportSettle::BUSY_SQL: Running, or sent and not yet started): read before,
     * and again inside the merge's own transaction with its tasks locked (FOR UPDATE), so a task that starts meanwhile rolls the merge back. Never one
     * whose merge was undone (an Undo is final for it). Backed up with each merge, in its transaction: the kept ticket's line holds the member's id,
     * number, key and status, and the kept ticket's key before; a merge that does not happen writes nothing. A merge SupportQueue::merge refuses (for
     * one, a ticket others are merged into) backs off (sm-system-key-2, R&Q's 2893): the refused ticket gets one line saying why, in plain words, with
     * the pair's state as its evidence, and one No-go; the clock tries that pair again only once that state changes (refusalState), never each tick.
     * Only merge's own refusals back off: a database fault (a PDOException, a deadlock) or a throw from the callback is tried again on the next run.
     */
    public const FOLD_WHO = 'the system (one ticket per finding, #516)';
    public static ?Closure $foldHook = null;   // TV_TEST only: runs before each merge (a test starts a task there)
    public const FOLD_REFUSED = 'Not folded into ';   // sm-system-key-2: the refused ticket's one line; its evidence holds the pair's state

    /** What decides whether SupportQueue::merge refuses this member into this keeper: both tickets' status and merge, and who is merged into the member. */
    private static function refusalState(PDO $pdo, array $member, array $keep): string
    {
        $t = $pdo->prepare('SELECT id, status, merged_into FROM support_tickets WHERE id IN (?, ?) ORDER BY id'); $t->execute([(int) $member['id'], (int) $keep['id']]);
        $k = $pdo->prepare('SELECT id FROM support_tickets WHERE merged_into = ? ORDER BY id'); $k->execute([(int) $member['id']]);
        return sha1((string) json_encode(['into' => (int) $keep['id'], 'tickets' => $t->fetchAll(PDO::FETCH_ASSOC), 'merged_in' => array_map('intval', $k->fetchAll(PDO::FETCH_COLUMN))]));
    }
    public static function foldSystemDuplicates(PDO $pdo, string $tz = ''): array
    {
        SupportQueue::ensure($pdo); require_once __DIR__ . '/SupportSettle.php';
        $busySql = sprintf(SupportSettle::BUSY_SQL, 't', 't', 't');
        $rows = $pdo->query("SELECT id, ticket_no, intake_key, subject, status FROM support_tickets WHERE channel = 'System' AND merged_into IS NULL AND status NOT IN ('Resolved', 'Closed')"
            . " AND (intake_key LIKE 'system:release-job-%' OR intake_key LIKE 'system:build-job-end-%') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        $fam = [];
        foreach ($rows as $r) { $f = self::familyKey((string) $r['intake_key'], (string) $r['subject']); if ($f !== '') $fam[$f][] = $r; }
        $busy = $pdo->prepare('SELECT COUNT(*) FROM support_tasks t WHERE t.ticket_id = ? AND ' . $busySql);
        $undone = $pdo->prepare("SELECT COUNT(*) FROM support_thread WHERE ticket_id = ? AND kind = 'action' AND body LIKE 'Merge undone:%'");
        $refused = $pdo->prepare("SELECT evidence FROM support_thread WHERE ticket_id = ? AND kind = 'action' AND body LIKE ? ORDER BY id DESC LIMIT 1");
        $out = ['merged' => 0, 'kept' => [], 'skipped' => [], 'failed' => []];
        foreach ($fam as $f => $g) {
            $keep = $g[0]; $short = substr($f, 7); $n = 0; $latest = '';
            foreach (array_slice($g, 1) as $r) {
                $busy->execute([(int) $r['id']]); $b = (int) $busy->fetchColumn();
                $undone->execute([(int) $r['id']]); $u = (int) $undone->fetchColumn();
                if ($b > 0 || $u > 0) { $out['skipped'][(string) $r['ticket_no']] = $b > 0 ? 'busy' : 'merge undone'; continue; }
                $state = self::refusalState($pdo, $r, $keep);
                $refused->execute([(int) $r['id'], self::FOLD_REFUSED . '%']); $was = json_decode((string) $refused->fetchColumn(), true);
                if (is_array($was) && ($was['state'] ?? '') === $state) { $out['skipped'][(string) $r['ticket_no']] = 'refused before, nothing changed since'; continue; }   // backed off
                if (self::$foldHook !== null && PHP_SAPI === 'cli' && getenv('TV_TEST')) (self::$foldHook)($pdo, $r);
                $ran = false;   // set once merge's own checks passed: a throw after that is no refusal of merge's (R&Q's 3346)
                $within = function (PDO $pdo, array $o, array $k) use ($f, $short, $keep, $tz, $busySql, &$ran): bool {   // inside the merge's transaction: re-read, back up, re-key
                    $ran = true;
                    $q = $pdo->prepare('SELECT ' . $busySql . ' AS busy FROM support_tasks t WHERE t.ticket_id = ? FOR UPDATE'); $q->execute([(int) $o['id']]);   // every task row locked, each read by BUSY_SQL itself
                    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $isBusy) if ((int) $isBusy) return false;
                    $cur = $pdo->prepare('SELECT intake_key FROM support_tickets WHERE id = ?'); $cur->execute([(int) $k['id']]); $before = (string) $cur->fetchColumn();
                    $backup = ['family' => $f, 'kept' => ['id' => (int) $k['id'], 'ticket_no' => (string) $k['ticket_no'], 'intake_key' => $before, 'status' => (string) $k['status']],
                        'member' => ['id' => (int) $o['id'], 'ticket_no' => (string) $o['ticket_no'], 'intake_key' => (string) $o['intake_key'], 'status' => (string) $o['status']]];
                    $lid = SupportQueue::line($pdo, (int) $k['id'], 'action', self::FOLD_WHO, 'One ticket per finding: ' . $o['ticket_no'] . ' (the same finding, ' . $short . ', under another call) is folded into this one; it keeps its history, and Undo (Restore) on it brings it back.'
                        . ($before !== $f ? ' This ticket\'s key was ' . substr($before, 7) . '; it is now ' . $short . '.' : ''), '', '', $tz, null, '', (string) json_encode($backup, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                    if ($lid < 1) throw new RuntimeException('the backup line was not written');
                    if ($before !== $f) $pdo->prepare('UPDATE support_tickets SET intake_key = ? WHERE id = ?')->execute([$f, (int) $k['id']]);
                    return true;
                };
                try {
                    $w = SupportQueue::merge($pdo, (int) $r['id'], (int) $keep['id'], self::FOLD_WHO, $tz, 'the same finding (' . $short . ') seen under another call; one ticket per finding (the intake map\'s rule, #516). Undo restores it', $within);
                    if (str_starts_with($w, 'Merged')) { $n++; $latest = (string) preg_replace('/^system:(release-job-(cannot-)?\d+-|build-job-end-)/', '', (string) $r['intake_key']); }
                    elseif ($w === '') $out['skipped'][(string) $r['ticket_no']] = 'busy (a task started)';
                } catch (Throwable $x) {
                    $why = mb_substr($x->getMessage(), 0, 300);
                    $out['failed'][(string) $r['ticket_no']] = mb_substr($why, 0, 160);
                    $rule = !$ran && get_class($x) === RuntimeException::class;   // merge's own refusal (its rules, before the callback); a PDOException (a deadlock, a lost connection) or any other fault is tried again next run, with its No-go
                    if ($rule) try {   // said once, on the refused ticket; the pair waits until its state changes (sm-system-key-2)
                        SupportQueue::line($pdo, (int) $r['id'], 'action', self::FOLD_WHO, self::FOLD_REFUSED . $keep['ticket_no'] . ': ' . rtrim($why, '.') . '. This is the same finding (' . $short . ') as '
                            . $keep['ticket_no'] . ', so it should be one ticket, but the merge was refused. The clock won\'t try again until this ticket or ' . $keep['ticket_no'] . ' changes (its status, its merge, or the tickets merged into it); do what the reason says, and the next clock run folds it.',
                            '', '', $tz, null, '', (string) json_encode(['state' => $state, 'into' => (int) $keep['id'], 'family' => $f, 'why' => $why], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                    } catch (Throwable $y) { $out['failed'][(string) $r['ticket_no']] .= ' (its line: ' . mb_substr($y->getMessage(), 0, 80) . ')'; }   // no line: tried again next run, with its No-go
                }
            }
            if ($n === 0 && (string) $keep['intake_key'] !== $f && count($g) === 1) {   // a family of one: only its key is brought up to date, with its line
                SupportQueue::line($pdo, (int) $keep['id'], 'action', self::FOLD_WHO, 'One ticket per finding: this ticket\'s key was ' . substr((string) $keep['intake_key'], 7) . '; it is now ' . $short . ', so a repeat of the finding under any call finds it.', '', '', $tz, null, '', (string) json_encode(['family' => $f, 'kept' => ['id' => (int) $keep['id'], 'intake_key' => (string) $keep['intake_key']]], JSON_UNESCAPED_SLASHES));
                $pdo->prepare('UPDATE support_tickets SET intake_key = ? WHERE id = ? AND merged_into IS NULL')->execute([$f, (int) $keep['id']]);
            }
            if ($n > 0) { self::repeat($pdo, (int) $keep['id'], ['call' => $latest], $tz, $n); $out['merged'] += $n; $out['kept'][] = (string) $keep['ticket_no']; }
        }
        if ($out['failed']) self::noGo($pdo, 'folding System tickets of one finding: ' . count($out['failed']) . ' merge(s) refused (' . implode('; ', array_map(fn ($k, $v) => $k . ' ' . $v, array_keys($out['failed']), $out['failed'])) . ')', 'read the line on each refused ticket; the clock tries a refused pair again once either ticket changes, never before');
        return $out;
    }
}
