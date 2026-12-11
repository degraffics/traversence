<?php
// app/lib/TicketIntake.php — Create new ticket: the Founder's intake on Development → Work queue (Jason's direction of
// 2026-12-02 ~20:15 UTC, through the CEO; handoffs/create-new-ticket-brief.md). It extends "Add a task" (Jason's four fields
// of 2026-11-24) in place: the same where, what, why and source, plus one of four intents and reference files, and it makes
// a draft first. The Project Manager's rules (code, $0, no AI: decisions/0180 §6's note) draft its plan: the tier it infers
// (TeamRunner::tier, 0180 §1, §4), its scope and boundaries, what it needs, its checks and Done when, with every conflict
// shown: a rule (CLAUDE.md), a decision (its number replaced or missing, or one already setting the same thing) and an
// active check-out claim (Checkouts::now, 0161 §10). On the page nothing is queued or claimed until a person presses Approve
// (the session way, below, queues by tier): then it
// is one Work ticket at Planning (GaugeTasks::add, with its goal, scope, Done when, tier and decisions), and its references
// are linked to it. Every step has its Undo and its way back (CLAUDE.md R23, R24, R26): an edit, a reference removed, the
// draft discarded, and the approval itself (the ticket withdrawn within a day, the draft back as it was).
// References come in through the one uploader only (decisions/0127: target 'ticket_ref' in upload-targets.php): .md and
// .txt are read for conflicts; .pdf and .docx are kept with the draft (a .docx's words are read too, a .pdf's aren't).
// Nothing here spends money or calls an outside service (R36). Tables: control_ticket_drafts, control_ticket_refs
// (2026-12-02_ticket_intake.sql; ensure() makes them where the migration hasn't run yet).
//
// The A-fix (decisions/0180's note of 2026-12-02 ~22:20 UTC: "the Work queue's intake is a conversation, not a form"; #385's
// form was rejected as clerk-style): the Founder gives a Title, a Type (one of the four request models) and talks it through
// in a Conversation thread, with .md files, other files and screenshots through the one uploader (R31). The Project Manager
// answers in the thread: it infers the tier, the area (no raw gauge list: the area follows the Type, any choice grouped and
// said in plain words), the scope and boundaries, needs, checks and Done when, flags conflicts with decisions, rules and
// active claims, and asks for what is missing. Its rules run at $0 every time; where the site's own AI may run (AiClient::allow
// for 'ticket_pm': connected, inside the month's cap, switched on), Claude words the reply and the plan, every call counted
// (R36; ai_jobs). It learns from outcomes: when approved tickets of a Type keep ending at another tier than it inferred, it
// infers that tier next time and says so (learnedTier). On the page only the Founder approves, and nothing is queued or claimed
// before: his own drafts (0180's note of 2026-12-03 (7)).
// Table control_ticket_msgs (2026-12-03_ticket_thread.sql; ensure() too); drafts gain pm_tier and kept.
//
// The session way (fromSession; #1136, pipeline repairs): only Tier 5 goes to the Founder. Jason, 2026-12-11 (queue move 7899 on
// #1136): "Tier 5 holds are the only reason something should come to me and all agents and sessions should already be authorized
// to do their work and process should [not] have to recheck authorization based on some arbitrary reason, especially since I've
// approved work from a session, otherwise it would have never commenced." With decisions/0180's note of 2026-12-03 (7) ("nothing
// is queued until Jason approves" covers only his own drafts and true Tier 5; other tickets follow their tier): a session's ticket
// at Tier 1–4 is queued and dispatched at once, whatever its conflicts or territory; those stay on the ticket (AdrCheck::record,
// its flag) and are checked where the decisions put them: the Pre-Build Scope Gate holds a Tier 3–4 ticket at Planning for its
// lane manager's or executive's approve call (0180 §1, §4; CLAUDE.md R20), never for the Founder. A Tier 5 draft still waits
// for him under New tickets, and a true duplicate still makes no second ticket (#618).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ControlLog.php';
require_once __DIR__ . '/GaugeTasks.php';

final class TicketIntake
{
    /** The four intents (Jason's words, 2026-12-02): key => [name, what it means, its starting area, its starting tier (null: inferred)]. */
    public const INTENTS = [
        'rules' => ['ADR / Vision / Rules', 'a decision, the vision or a rule: the ADR manager checks what is already set, then it is recorded as a dated note in its decision', 'area:decisions', 5],
        'idea' => ['New Ideas', 'something new to build: it names the launch gate it serves, or it is logged, not built (decisions/0181 §2)', 'area:ideas', null],
        'issue' => ['Fixing or Finding Issues', 'something broken or suspected: found, fixed where it is seen and checked again', 'area:issues', null],
        'report' => ['Asking for a Report', 'a report read from our own records: nothing on the site changes', 'area:reports', 1],
    ];
    /** The five tiers (decisions/0180 §1), as the queue says them. */
    public const TIERS = [1 => 'Tier 1: low-risk, autonomous', 2 => 'Tier 2: standard operations', 3 => 'Tier 3: middle-management triage',
        4 => 'Tier 4: executive review (a high-risk territory)', 5 => 'Tier 5: Founder ruling'];
    /** A reference file: its kinds and size (read for conflicts: md, txt, docx). */
    public const REF_TYPES = ['md' => ['text/markdown', 'text/plain', 'text/x-markdown', 'application/octet-stream'], 'txt' => ['text/plain'],
        'pdf' => ['application/pdf'], 'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'png' => ['image/png'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'webp' => ['image/webp'], 'gif' => ['image/gif']];   // screenshots: kept, not read
    /** Where a request goes, said in plain words (no raw gauge list in the Founder's view: decisions/0180's note of 2026-12-02 ~22:20). */
    public const AREAS = ['area:decisions' => ['Decisions and rules', 'the decisions, the vision and the rules every session follows'],
        'area:ideas' => ['New ideas', 'new things to build, each naming the launch gate it serves'], 'area:issues' => ['Issues', 'things broken or suspected, found and fixed'],
        'area:reports' => ['Reports', 'reports read from our own records']];
    /** The AI feature the Project Manager's replies run under (AiClient::allow: the cap, the switch, every call counted). */
    public const AI_FEATURE = 'ticket_pm';
    /** At most this many of the PM's AI answers a day (the rules answer after that, $0). */
    public const AI_PER_DAY = 40;
    /** How many approved tickets of a Type must end at the same other tier before the PM infers it (learning from outcomes). */
    public const LEARN_MIN = 2;
    public const REF_MAX = 5 * 1024 * 1024;
    /** Words a ticket's text and references are checked against: a rule it would break, said with the rule (CLAUDE.md). */
    public const RULE_WORDS = [
        '/\b(alert|confirm|prompt)\s*\(/i' => ['R24', 'No browser dialogs: confirmations through data-confirm / TvAsk.gate'],
        '/\bemoji/i' => ['R17', 'Brand flat SVG icons, never emoji'],
        '/\b(spend|paid (plan|tier|service|api)|buy|purchase|subscri(be|ption) to)\b/i' => ['R36', 'No income, no expense: nothing spends Traversence money unless revenue covers it'],
        '/\b(charge|refund|invoice|payment|payout)s?\b/i' => ['R29', 'No test moves real money (QuickBooksPay::guardReal); a money change has its Tier 4 review (0180 §4)'],
        '/\b(new (admin )?page|new sidebar|sidebar item|orphan page)\b/i' => ['R14', 'No admin page outside the manifests; another module\'s tools open in a drawer'],
        '/\b(delete|drop|truncate|purge)\b/i' => ['R11', 'A data change needs its "data_reason", backed up first, with Undo'],
        '/\b(nations?|tribal|sacred|burials?)\b/i' => ['R33', 'Nations\' land (0066): story only, held names never shown'],
        '/\b(uploads?|uploader|file inputs?)\b/i' => ['R31', 'Every upload goes through the one uploader (tv-upload.js → upload.php → Uploads.php)'],
        '/\b(cron|crontab|cpanel)\b/i' => ['R35', 'Cron jobs go in Scheduler::JOBS; cPanel through its API'],
    ];
    /** An approval's Undo is offered for a day (GaugeTasks::UNDO_HOURS). */
    public const UNDO_HOURS = 24;
    private const EDIT = ['tier', 'goal', 'in_scope', 'out_scope', 'needs', 'checks', 'done_when', 'adrs', 'gauge'];
    private static bool $ready = false;

    public static function ensure(PDO $pdo): void
    {
        if (self::$ready) return;
        GaugeTasks::ensure($pdo);
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_ticket_drafts (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '',
            who VARCHAR(80) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, intent VARCHAR(10) NOT NULL DEFAULT 'issue', ticket VARCHAR(12) NOT NULL DEFAULT 'work', gauge VARCHAR(80) NOT NULL DEFAULT '',
            what VARCHAR(400) NOT NULL DEFAULT '', why VARCHAR(400) NOT NULL DEFAULT '', source VARCHAR(255) NOT NULL DEFAULT '', tier TINYINT NULL, territory VARCHAR(20) NOT NULL DEFAULT '',
            goal TEXT NULL, in_scope TEXT NULL, out_scope TEXT NULL, needs TEXT NULL, checks TEXT NULL, done_when TEXT NULL, adrs VARCHAR(255) NOT NULL DEFAULT '',
            conflicts MEDIUMTEXT NULL, state VARCHAR(10) NOT NULL DEFAULT 'draft', task_id INT UNSIGNED NULL, prev MEDIUMTEXT NULL, last_act VARCHAR(255) NOT NULL DEFAULT '',
            updated_at DATETIME NOT NULL, KEY state_at (state, updated_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_ticket_refs (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, draft_id INT UNSIGNED NOT NULL, task_id INT UNSIGNED NULL,
            at DATETIME NOT NULL, who VARCHAR(80) NOT NULL DEFAULT '', name VARCHAR(255) NOT NULL DEFAULT '', ext VARCHAR(8) NOT NULL DEFAULT '', size INT UNSIGNED NOT NULL DEFAULT 0,
            path VARCHAR(255) NOT NULL DEFAULT '', words MEDIUMTEXT NULL, read_ok TINYINT NOT NULL DEFAULT 0, removed_at DATETIME NULL,
            KEY draft (draft_id), KEY task (task_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS control_ticket_msgs (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, draft_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL,
            tz VARCHAR(64) NOT NULL DEFAULT '', who VARCHAR(80) NOT NULL DEFAULT '', role VARCHAR(8) NOT NULL DEFAULT 'person', body MEDIUMTEXT NULL, ref_id INT UNSIGNED NULL,
            ai TINYINT NOT NULL DEFAULT 0, cost_micros INT UNSIGNED NOT NULL DEFAULT 0, KEY draft (draft_id, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        foreach (['pm_tier' => 'TINYINT NULL', 'kept' => "VARCHAR(255) NOT NULL DEFAULT ''"] as $c => $def) {   // R34: guarded, no IF NOT EXISTS in ALTER
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'); $st->execute(['control_ticket_drafts', $c]);
            if (!(int) $st->fetchColumn()) $pdo->exec('ALTER TABLE control_ticket_drafts ADD COLUMN ' . $c . ' ' . $def);
        }
        self::$ready = true;
    }

    private static function tz(string $tz): string { return preg_match('~^[A-Za-z_]+(?:/[A-Za-z0-9_+\-]+){0,2}$~', $tz) ? $tz : ''; }
    private static function one(string $s): string { return trim((string) preg_replace('/\s+/', ' ', $s)); }

    /** One draft, or null. */
    public static function get(PDO $pdo, int $id): ?array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM control_ticket_drafts WHERE id = ?'); $st->execute([$id]);
        $d = $st->fetch(PDO::FETCH_ASSOC); if (!$d) return null;
        $d['conflicts'] = json_decode((string) $d['conflicts'], true) ?: [];
        return $d;
    }

    /** The drafts a person can come back to: open ones, and those queued or discarded in the last day (their Undo). */
    public static function recent(PDO $pdo): array
    {
        self::ensure($pdo);
        return $pdo->query("SELECT id, at, who, intent, what, state, task_id, updated_at FROM control_ticket_drafts WHERE state = 'draft' OR updated_at > UTC_TIMESTAMP() - INTERVAL " . self::UNDO_HOURS . " HOUR ORDER BY state = 'draft' DESC, updated_at DESC LIMIT 12")->fetchAll(PDO::FETCH_ASSOC);
    }

    /** A draft's references (removed ones left out unless $all). */
    public static function refs(PDO $pdo, int $draft, bool $all = false): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT id, draft_id, task_id, at, who, name, ext, size, read_ok, removed_at FROM control_ticket_refs WHERE draft_id = ?' . ($all ? '' : ' AND removed_at IS NULL') . ' ORDER BY id');
        $st->execute([$draft]); return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** A ticket's references, linked when it was approved. */
    public static function refsOfTask(PDO $pdo, int $task): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT id, name, ext, size FROM control_ticket_refs WHERE task_id = ? AND removed_at IS NULL ORDER BY id'); $st->execute([$task]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Make a draft from the form (or rework one from its words: $id), and draft its plan. Nothing is queued. Returns the draft's id.
     * $in: intent, gauge ('' = the intent's area), what, why, source.
     */
    public static function draft(PDO $pdo, array $in, string $who, int $uid, string $tz = '', int $id = 0): int
    {
        self::ensure($pdo);
        if ($who === '') throw new RuntimeException('Only a staff member can create a ticket.');
        $intent = (string) ($in['intent'] ?? ''); if (!isset(self::INTENTS[$intent])) throw new RuntimeException('Choose what it is: ' . implode(', ', array_column(self::INTENTS, 0)) . '.');
        $gauge = trim((string) ($in['gauge'] ?? '')); if ($gauge === '') $gauge = self::INTENTS[$intent][2];
        if (!preg_match('/^(dev|rt|area):[A-Za-z0-9_-]{1,60}$/', $gauge)) throw new RuntimeException('Which gauge or area is it for?');
        $what = self::one((string) ($in['what'] ?? '')); if ($what === '') throw new RuntimeException('Say what needs to be done.');
        $why = trim((string) ($in['why'] ?? '')); if ($why === '') throw new RuntimeException('Say why: what it fixes or who asked.');
        $src = self::one((string) ($in['source'] ?? ''));
        $ticket = (string) ($in['ticket'] ?? 'work') ?: 'work'; if (!isset(GaugeTasks::TICKETS[$ticket])) throw new RuntimeException('Choose Work, Audit or Resolution.');
        $vals = [$intent, $ticket, $gauge, mb_substr($what, 0, 400), mb_substr($why, 0, 400), mb_substr($src, 0, 255)];
        if ($id) {
            $d = self::draftOpen($pdo, $id);
            self::remember($pdo, $d, 'Words changed');
            $pdo->prepare('UPDATE control_ticket_drafts SET intent = ?, ticket = ?, gauge = ?, what = ?, why = ?, source = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?')->execute(array_merge($vals, [$id]));
        } else {
            $pdo->prepare("INSERT INTO control_ticket_drafts (at, tz, who, uid, intent, ticket, gauge, what, why, source, updated_at) VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())")
                ->execute(array_merge([self::tz($tz), mb_substr($who, 0, 80), $uid], $vals));
            $id = (int) $pdo->lastInsertId();
            ControlLog::add($pdo, 'control', '', 'Ticket draft #' . $id . ' made (' . self::INTENTS[$intent][0] . '): ' . $what . '. Nothing is queued until it is approved.', $who, '', $tz);
        }
        self::plan($pdo, $id, true);
        return $id;
    }

    /**
     * Start a conversation (the A-fix): a Title, a Type and the first words. The area follows the Type (no gauge list); the
     * Project Manager answers in the thread. Nothing is queued here. $session: fromSession's draft, so its logbook line says
     * how a session's ticket is queued (by its tier), not "until the Founder approves". Returns the draft's id.
     */
    public static function start(PDO $pdo, string $title, string $intent, string $words, string $who, int $uid, string $tz = '', bool $session = false): int
    {
        self::ensure($pdo);
        if ($who === '') throw new RuntimeException('Only a staff member can create a ticket.');
        if (!isset(self::INTENTS[$intent])) throw new RuntimeException('Choose its Type: ' . implode(', ', array_column(self::INTENTS, 0)) . '.');
        $title = self::one($title); if ($title === '') throw new RuntimeException('Give it a title: a few words for what it is.');
        $words = trim(str_replace("\r", '', $words)); if ($words === '') throw new RuntimeException('Tell the Project Manager about it: what you see or want, and why.');
        $pdo->prepare("INSERT INTO control_ticket_drafts (at, tz, who, uid, intent, ticket, gauge, what, why, source, updated_at) VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?, 'work', ?, ?, ?, ?, UTC_TIMESTAMP())")
            ->execute([self::tz($tz), mb_substr($who, 0, 80), $uid, $intent, self::INTENTS[$intent][2], mb_substr($title, 0, 400), mb_substr(self::one($words), 0, 400), mb_substr($who . ', in Create new ticket, ' . gmdate('Y-m-d H:i') . ' UTC', 0, 255)]);
        $id = (int) $pdo->lastInsertId();
        ControlLog::add($pdo, 'control', '', 'Ticket draft #' . $id . ' started (' . self::INTENTS[$intent][0] . '): ' . $title . ($session ? '. The session way: queued by its tier once its plan is drafted; only Tier 5 waits for the Founder (#1136).' : '. Nothing is queued until the Founder approves.'), $who, '', $tz);
        self::say($pdo, $id, $words, $who, $uid, $tz);
        return $id;
    }

    /** A message in the conversation: kept, the plan drafted again from everything said (what a person set stays), and the PM's answer. */
    public static function say(PDO $pdo, int $id, string $words, string $who, int $uid, string $tz = ''): string
    {
        $d = self::draftOpen($pdo, $id);
        $words = trim(str_replace("\r", '', $words)); if ($words === '') throw new RuntimeException('Write something first.');
        $pdo->prepare("INSERT INTO control_ticket_msgs (draft_id, at, tz, who, role, body) VALUES (?, UTC_TIMESTAMP(), ?, ?, 'person', ?)")->execute([$id, self::tz($tz), mb_substr($who, 0, 80), mb_substr($words, 0, 20000)]);
        $pdo->prepare('UPDATE control_ticket_drafts SET updated_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$id]);
        self::plan($pdo, $id, true);
        return self::answer($pdo, $id, $uid);
    }

    /** The conversation, oldest first. */
    public static function thread(PDO $pdo, int $id): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT id, at, tz, who, role, body, ref_id, ai, cost_micros FROM control_ticket_msgs WHERE draft_id = ? ORDER BY id'); $st->execute([$id]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * What approved tickets of this Type taught it: when at least LEARN_MIN of the last 20 approved drafts of the Type, inferred at
     * $tier, ended at one other tier, that tier and how many. Outcomes only (the Founder's own approvals), never guessed.
     */
    public static function learnedTier(PDO $pdo, string $intent, int $tier): ?array
    {
        try {
            $st = $pdo->prepare("SELECT tier FROM control_ticket_drafts WHERE intent = ? AND state = 'queued' AND pm_tier = ? AND tier IS NOT NULL ORDER BY updated_at DESC LIMIT 20");
            $st->execute([$intent, $tier]); $c = array_count_values(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
        } catch (Throwable $x) { return null; }
        arsort($c); $top = (int) array_key_first($c ?: [0 => 0]);
        return $top && $top !== $tier && $c[$top] >= self::LEARN_MIN && $c[$top] > ($c[$tier] ?? 0) ? [$top, $c[$top]] : null;
    }

    /** What is still missing for its Type, as the PM's questions (code, $0). */
    private static function gaps(array $d, string $text): array
    {
        $q = [];
        switch ((string) $d['intent']) {
            case 'issue': if (!preg_match('~(/[a-z0-9_-]+|https?://|\bpage\b|\bscreen\b|\brecord\b|#\d+)~i', $text)) $q[] = 'Where do you see it: which page or record?';
                if (!preg_match('/\b(should|expected?|instead|supposed)\b/i', $text)) $q[] = 'What should happen instead of what you see now?'; break;
            case 'idea': if (!preg_match('/\b(gate|launch|revenue|harm|money|customers?|sales?|bookings?)\b/i', $text)) $q[] = 'Which launch gate does it serve, or what harm or money does it protect? Until it names one it is logged, not built (decisions/0181 §2).'; break;
            case 'rules': if (!preg_match('/\b0\d{3}\b/', $text)) $q[] = 'Which decision does it change or add to? If none, it becomes a new one.'; break;
            case 'report': if (!preg_match('/\b(for|to)\s+(me|the|our|jason|ceo|cfo|team|board)\b/i', $text)) $q[] = 'Who is it for?';
                if (strpos($text, '?') === false && !preg_match('/\b(how many|how much|which|whether|compare|totals?|trend)\b/i', $text)) $q[] = 'What question should it answer?'; break;
        }
        return $q;
    }

    /**
     * What the conversation of the ticket that a draft became still misses for its Type (the PM's questions, gaps()): [] when
     * nothing ("Still missing: nothing"), or when the ticket didn't come from a conversation. The Pre-Build Scope Gate reads it
     * (QueueDispatch::scope; Jason, 2026-12-03).
     */
    public static function stillMissing(PDO $pdo, int $taskId): array
    {
        try { self::ensure($pdo); $st = $pdo->prepare("SELECT id FROM control_ticket_drafts WHERE task_id = ? AND state = 'queued' ORDER BY id DESC LIMIT 1"); $st->execute([$taskId]); $id = (int) $st->fetchColumn(); }
        catch (Throwable $x) { return []; }
        if (!$id || !($d = self::get($pdo, $id))) return [];
        $q = self::gaps($d, self::text($pdo, $d));
        // the ADR manager's check, while its question on the ticket is unanswered (#187): it holds the ticket at Planning
        try { require_once __DIR__ . '/AdrCheck.php'; $c = AdrCheck::of((array) $d['conflicts']); if (($c['answer'] ?? '') === 'ask' && AdrCheck::waiting($pdo, $taskId) !== '') $q[] = 'The ADR manager\'s check (asked on ticket #' . $taskId . '): ' . $c['why'] . '.'; } catch (Throwable $x) {}
        return $q;
    }

    /** The PM's answer in the thread: Claude's words where the site's AI may run (counted), else its rules' words ($0). */
    private static function answer(PDO $pdo, int $id, int $uid): string
    {
        $d = self::get($pdo, $id); $text = self::text($pdo, $d); $gaps = self::gaps($d, $text);
        $tier = (int) ($d['tier'] ?: 2); $cf = (array) $d['conflicts']; $area = self::AREAS[(string) $d['gauge']][0] ?? (string) $d['gauge'];
        $l = self::INTENTS[(string) $d['intent']][3] === 5 ? null : ((string) $d['territory'] === '' && !in_array('tier', array_filter(explode(',', (string) ($d['kept'] ?? ''))), true) ? self::learnedTier($pdo, (string) $d['intent'], (int) ($d['pm_tier'] ?? 0) ?: $tier) : null);
        $lines = ['I read this as ' . self::TIERS[$tier] . ', in ' . $area . '.' . ((string) $d['territory'] !== '' ? ' It touches a high-risk territory (' . (GaugeTasks::BOUNDARIES[(string) $d['territory']] ?? $d['territory']) . '), so an executive reviews it before it goes live (0180 §4).' : '')];
        $lines[] = 'Done when: ' . (string) $d['done_when'];
        $lines[] = $cf ? count($cf) . ' thing' . (count($cf) === 1 ? '' : 's') . ' to check first: see Conflicts and what is already set.' : 'No conflicts with the decisions, rules or active claims so far.';
        $lines[] = $gaps ? implode(' ', $gaps) : 'I have what I need. Approve it when it reads right, or keep talking and I\'ll draft it again.';
        $body = implode("\n", $lines); $ai = 0; $cost = 0;
        try {
            require_once __DIR__ . '/AiClient.php';
            [$ok] = AiClient::allow($pdo, self::AI_FEATURE);
            if ($ok && AiClient::used($pdo, self::AI_FEATURE)['today'] >= self::AI_PER_DAY) $ok = false;   // its own day's limit, under the month's cap
            if ($ok) {
                $talk = '';
                foreach (self::thread($pdo, $id) as $m) $talk .= ($m['role'] === 'pm' ? 'Project Manager' : ($m['role'] === 'file' ? 'File added' : 'Founder')) . ': ' . mb_substr((string) $m['body'], 0, 4000) . "\n";
                $ask = "You are the Project Manager on Traversence's Work queue. The Founder is describing a request; nothing is queued until he approves it. "
                    . "Type: " . self::INTENTS[(string) $d['intent']][0] . ' (' . self::INTENTS[(string) $d['intent']][1] . ").\nTitle: " . $d['what'] . "\nConversation:\n" . $talk
                    . "\nThe rules already set: " . self::TIERS[$tier] . "; area " . $area . "; conflicts: " . ($cf ? implode(' | ', array_map(fn ($c) => (string) $c['what'], $cf)) : 'none')
                    . "; still missing: " . ($gaps ? implode(' ', $gaps) : 'nothing') . ".\nReply in plain words, at most 120, as one colleague to another: say what you understood, the tier and why, and ask only for what is missing. "
                    . "Then give the plan's fields from his words only (no invented facts): goal (one sentence), in_scope, done_when (a check someone can run). Never promise dates or spending.";
                $schema = ['type' => 'object', 'properties' => ['reply' => ['type' => 'string'], 'goal' => ['type' => 'string'], 'in_scope' => ['type' => 'string'], 'done_when' => ['type' => 'string']], 'required' => ['reply', 'goal', 'in_scope', 'done_when'], 'additionalProperties' => false];
                $f = AiClient::feature($pdo, self::AI_FEATURE);
                $r = AiClient::claudeAsk($ask, $schema, (string) $f['model'], 0, 900, 'low');
                AiClient::record($pdo, self::AI_FEATURE, $id, 'done', $r, $uid, 'staff');
                $a = (array) $r['data']; $cost = (int) $r['micros'];
                if (trim((string) ($a['reply'] ?? '')) !== '') { $body = trim((string) $a['reply']); $ai = 1; }
                $kept = array_filter(explode(',', (string) ($d['kept'] ?? ''))); $set = []; $vals = [];
                foreach (['goal' => 2000, 'in_scope' => 4000, 'done_when' => 4000] as $k => $max) if (!in_array($k, $kept, true) && trim((string) ($a[$k] ?? '')) !== '') { $set[] = $k . ' = ?'; $vals[] = mb_substr(trim((string) $a[$k]), 0, $max); }
                if ($set) { $vals[] = $id; $pdo->prepare('UPDATE control_ticket_drafts SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($vals); }
            }
        } catch (Throwable $x) { error_log('ticket_pm: ' . $x->getMessage()); }   // its rules' answer stands; a paid failure is counted (AiClient::paidFailure)
        if ($l !== null) $body .= "\n" . 'Learned: the last ' . $l[1] . ' ' . self::INTENTS[(string) $d['intent']][0] . ' tickets you approved at ' . self::TIERS[$l[0]] . ', so I start there.';
        $pdo->prepare("INSERT INTO control_ticket_msgs (draft_id, at, who, role, body, ai, cost_micros) VALUES (?, UTC_TIMESTAMP(), 'Project Manager', 'pm', ?, ?, ?)")->execute([$id, $body, $ai, $cost]);
        return $body;
    }

    /** A draft that can still change, or why not. */
    private static function draftOpen(PDO $pdo, int $id): array
    {
        $d = self::get($pdo, $id);
        if (!$d) throw new RuntimeException('That draft isn\'t here any more.');
        if ($d['state'] === 'queued') throw new RuntimeException('Draft #' . $id . ' is queued as task #' . (int) $d['task_id'] . ': change it on its ticket, or Undo the approval first.');
        if ($d['state'] === 'discarded') throw new RuntimeException('Draft #' . $id . ' was discarded: Undo that first.');
        return $d;
    }

    /** Keep what the draft was before this step, for its Undo (one step back). */
    private static function remember(PDO $pdo, array $d, string $act): void
    {
        $keep = array_intersect_key($d, array_flip(array_merge(self::EDIT, ['intent', 'ticket', 'gauge', 'what', 'why', 'source', 'state', 'task_id', 'territory', 'kept'])));
        $pdo->prepare('UPDATE control_ticket_drafts SET prev = ?, last_act = ? WHERE id = ?')->execute([json_encode(['fields' => $keep, 'ref' => null]), mb_substr($act, 0, 255), (int) $d['id']]);
    }

    /** All the words the plan is read from: the draft's own and its references' (removed ones left out). */
    private static function text(PDO $pdo, array $d): string
    {
        $t = $d['what'] . "\n" . $d['why'] . "\n" . $d['source'];
        $st = $pdo->prepare("SELECT body FROM control_ticket_msgs WHERE draft_id = ? AND role = 'person' ORDER BY id"); $st->execute([(int) $d['id']]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $w) $t .= "\n" . mb_substr((string) $w, 0, 20000);
        $st = $pdo->prepare('SELECT words FROM control_ticket_refs WHERE draft_id = ? AND removed_at IS NULL AND read_ok = 1'); $st->execute([(int) $d['id']]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $w) $t .= "\n" . mb_substr((string) $w, 0, 200000);
        return $t;
    }

    /**
     * Draft the plan (the Project Manager's rules, code only): the tier, its scope and boundaries, its needs, checks and Done
     * when, the decisions it rests on, and every conflict. $all: every field drafted again (new words); otherwise only the
     * conflicts and what a person hasn't set (a reference added or removed).
     */
    public static function plan(PDO $pdo, int $id, bool $all = false): array
    {
        $d = self::get($pdo, $id); if (!$d) throw new RuntimeException('That draft isn\'t here any more.');
        $text = self::text($pdo, $d); $intent = (string) $d['intent'];
        // its tier (0180 §1, §4): what it touches first, words only flag; an intent sets its own (rules: a Founder ruling; a report: Tier 1).
        // A territory is Tier 4, its executive's review (#1136; 0180 §4: "Tier 4 review, Tier 5 on the triggers in §3", which that review's
        // Prior Ruling Check decides), as QueueDispatch::scope and PmCommand::tierOf read it: TeamRunner::tier still answers 5 for one, from
        // before the Tier 4 review, and that made every territory ticket a Founder hold here and its ADR check say "a Founder ruling (Tier 5)"
        $tier = 2; $terr = ''; $flag = '';
        try { require_once __DIR__ . '/TeamRunner.php'; [$tier, $terr, $flag] = TeamRunner::tier($text, TeamRunner::targetsOf('', [], $text)); } catch (Throwable $x) {}
        $fixed = self::INTENTS[$intent][3];
        if ($fixed === 5) $tier = 5; elseif ($terr !== '') $tier = 4; elseif ($fixed === 1 && $flag === '') $tier = 1;
        $raw = $tier;   // the rules' own tier, kept as pm_tier: what the Founder's approvals are compared with
        if ($fixed !== 5 && $terr === '' && ($l = self::learnedTier($pdo, $intent, $tier)) !== null) $tier = $l[0];   // learned from outcomes; never below a territory's review
        $area = $terr !== '' ? $terr : $flag;
        // the decisions: those its words name, then those whose titles share its words (the ADR manager's first look, R3)
        $all_d = GaugeTasks::decisions(); $named = []; $near = [];
        if (preg_match_all('/\b(?:decisions\/|ADR\s*|decision\s+)?(0\d{3})\b/i', $text, $m)) foreach (array_unique($m[1]) as $n) $named[] = $n;
        $words = self::keywords($d['what'] . ' ' . $d['why']);
        foreach ($all_d as $n => $x) { if (in_array((string) $n, $named, true)) continue;
            $hit = array_intersect($words, self::keywords((string) $x['title'])); if (count($hit) >= 2) $near[(string) $n] = count($hit); }
        arsort($near); $near = array_slice(array_keys($near), 0, 5, false);
        $conf = [];
        foreach ($named as $n) {
            if (!isset($all_d[$n])) { $conf[] = ['kind' => 'adr', 'what' => 'Decision ' . $n . ' isn\'t in the register.', 'src' => 'decisions/index.md']; continue; }
            $x = $all_d[$n]; $rb = trim((string) ($x['replaced_by'] ?? '')); $stt = (string) ($x['status'] ?? '');
            if ($rb !== '' || stripos($stt, 'replaced') !== false || stripos($stt, 'superseded') !== false)
                $conf[] = ['kind' => 'adr', 'what' => $n . ' (' . $x['title'] . ') is ' . ($rb !== '' ? 'replaced by ' . $rb : strtolower($stt)) . ': cite the decision that stands.', 'src' => (string) ($x['file'] ?? '')];
        }
        foreach ($near as $n) $conf[] = ['kind' => 'set', 'what' => 'Already set? ' . $n . ', ' . $all_d[$n]['title'] . ': read it before building (R3).', 'src' => (string) ($all_d[$n]['file'] ?? '')];
        try { require_once __DIR__ . '/QueueReview.php'; foreach (QueueReview::duplicates($pdo, (string) $d['what'], (int) ($d['task_id'] ?? 0)) as [$did, $dw]) $conf[] = ['kind' => 'dup', 'what' => 'Already a ticket: #' . $did . ' (' . $dw . ') has the same title. Add to it instead of a second one (R3, R20; the duplicate check, #618).', 'src' => 'the Work queue #' . $did]; } catch (Throwable $x) {}   // item 10 (5)
        foreach (self::RULE_WORDS as $re => [$r, $line]) if (preg_match($re, $text)) $conf[] = ['kind' => 'rule', 'what' => $r . ': ' . $line . '.', 'src' => 'CLAUDE.md ' . $r];
        foreach (self::claims($text) as $c) $conf[] = ['kind' => 'claim', 'what' => $c['file'] . ' is checked out for ' . $c['kind'] . ' by ' . $c['session'] . ' (' . $c['why'] . ') until ' . gmdate('M j, H:i', $c['until']) . ' UTC: build beside it or wait for its release.', 'src' => 'releases/checkouts.json'];
        if ($area !== '') $conf[] = ['kind' => 'rule', 'what' => ($terr !== '' ? 'It touches' : 'Its words suggest') . ' a high-risk territory: ' . (GaugeTasks::BOUNDARIES[$area] ?? $area) . ($terr !== '' ? ' (a Tier 4 review before live, 0180 §4).' : ': a person checks (0180 §4, words alone only flag).'), 'src' => 'decisions/0180 §4'];
        // the ADR check by the system (#187): "already set: <source>" or "open: <what>", from the code index, the AI only for a
        // real conflict within its cap, the ADR manager for what the site can't decide and for Tier 4–5 (R3, R3a, R20)
        $chk = [];
        try { require_once __DIR__ . '/AdrCheck.php'; $chk = AdrCheck::run($pdo, $d, $text, $conf, $tier, $area, AdrCheck::of((array) ($d['conflicts'] ?? []))); array_unshift($conf, AdrCheck::conflict($chk)); }
        catch (Throwable $x) { error_log('adr check: ' . $x->getMessage()); }
        $set = ['conflicts' => json_encode($conf), 'territory' => $area, 'pm_tier' => $raw];
        $draft = self::drafted($d, $tier, $area, array_merge($named, $near), $chk);
        if ($chk && !in_array('needs', array_filter(explode(',', (string) ($d['kept'] ?? ''))), true)) $set['needs'] = $draft['needs'];   // the check's line follows its answer, unless a person set the needs
        $kept = array_filter(explode(',', (string) ($d['kept'] ?? '')));   // what a person set stays theirs as the conversation goes on
        foreach ($draft as $k => $v) if (($all && !in_array($k, $kept, true)) || trim((string) ($d[$k] ?? '')) === '') $set[$k] = $v;
        $cols = implode(', ', array_map(fn ($k) => $k . ' = ?', array_keys($set)));
        $pdo->prepare('UPDATE control_ticket_drafts SET ' . $cols . ' WHERE id = ?')->execute(array_merge(array_values($set), [$id]));
        return self::get($pdo, $id);
    }

    /** The plan's words, by intent (the defaults a person edits). */
    private static function drafted(array $d, int $tier, string $area, array $adrs, array $chk = []): array
    {
        $what = (string) $d['what']; $i = (string) $d['intent'];
        $out = ['Nothing outside the admin\'s manifests: no new sidebar item or page (R14).', 'No money moves and nothing is spent (R29, R36).'];
        if ($area !== '') $out[] = 'Anything in ' . (GaugeTasks::BOUNDARIES[$area] ?? $area) . ' beyond what this names: its own ticket, with its review (0180 §4).';
        $needs = [$chk ? AdrCheck::needs($chk) : 'The ADR manager\'s check: "already set" with its source, or "open" (R3, R20).', 'Someone to have it (Take it) once it is queued.'];
        $checks = ['Its tests and zipcheck.py, then the release\'s own checks on staging (R10).'];
        $done = $what . ': live, synced and byte-checked, its steps confirmed.';
        if ($i === 'rules') { $needs[] = 'The decision it changes or records, cited (a "Suggest a change to <decision>" if it changes one, R3).';
            $checks = ['The decision\'s dated note quotes the Founder\'s words (R20).', 'The code and FAQ that describe the old rule are changed in the same release (words stay true).'];
            $done = 'The decision carries it as a dated note, and what depends on it follows it: ' . $what . '.'; }
        if ($i === 'idea') { $needs[] = 'The launch gate it serves, a live harm, the revenue goal or the money it protects (0181 §2, R5): otherwise it is logged, not built.';
            $checks[] = 'Every page it changes checked at 1280 and 390 with no sideways scroll (R7, R17).'; $checks[] = 'Its FAQ entry, from a visitor\'s view (R16).'; }
        if ($i === 'issue') { $needs[] = 'Where it is seen: the page or record, and what a person sees now.';
            $checks[] = 'The issue\'s own check passes again, and the before-and-after check finds nothing made worse (R7).';
            $done = $what . ': its check passes on live and stays passing.'; }
        if ($i === 'report') { $out[] = 'Read only: nothing on the site changes; totals only where it is about people (0145 §1).';
            $needs[] = 'Who it is for and what it answers.';
            $checks = ['Its numbers come from our own records, each with its source.'];
            $done = 'The report is delivered, with its sources: ' . $what . '.'; }
        return ['tier' => $tier, 'goal' => $what, 'in_scope' => $what, 'out_scope' => implode("\n", $out), 'needs' => implode("\n", $needs), 'checks' => implode("\n", $checks),
            'done_when' => $done, 'adrs' => implode(',', array_slice(array_values(array_unique($adrs)), 0, 8))];
    }

    /** Significant words, for matching a title. */
    private static function keywords(string $s): array
    {
        static $stop = ['the', 'and', 'for', 'with', 'from', 'that', 'this', 'into', 'its', 'are', 'was', 'not', 'one', 'all', 'any', 'how', 'what', 'when', 'who', 'why', 'new', 'our', 'out', 'can', 'each', 'every', 'only', 'more', 'than', 'they', 'them', 'his', 'her', 'has', 'have', 'been', 'will', 'should', 'would', 'about', 'page', 'site', 'make', 'need', 'needs'];
        preg_match_all('/[a-z][a-z0-9-]{2,}/', mb_strtolower($s), $m);
        return array_values(array_unique(array_diff($m[0], $stop)));
    }

    /** Active check-out claims its words name (a file's path or name, or a claimed function). */
    private static function claims(string $text): array
    {
        $out = [];
        try { require_once __DIR__ . '/Checkouts.php'; $now = Checkouts::now(); } catch (Throwable $x) { return []; }
        foreach ((array) ($now['claims'] ?? []) as $c) {
            $p = (string) $c['path']; $base = basename($p); $hit = stripos($text, $p) !== false || preg_match('/\b' . preg_quote($base, '/') . '\b/i', $text);
            foreach ((array) $c['functions'] as $f) if (!$hit && $f !== '' && $f[0] !== '(' && preg_match('/\b' . preg_quote((string) $f, '/') . '\b/', $text)) $hit = true;
            if ($hit) $out[] = ['file' => $p . ($c['functions'] ? '::' . implode(',', $c['functions']) : ''), 'kind' => $c['kind'], 'session' => $c['session'], 'why' => $c['why'], 'until' => (int) $c['until']];
        }
        return $out;
    }

    /** Edit the plan (Edit for entered values, R23): tier, goal, scope, boundaries, needs, checks, Done when, decisions. Undo puts the last edit back. */
    public static function edit(PDO $pdo, int $id, array $in, string $who, string $tz = ''): string
    {
        $d = self::draftOpen($pdo, $id); $set = []; $vals = []; $log = [];
        foreach (self::EDIT as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = trim(str_replace("\r", '', (string) $in[$k]));
            if ($k === 'tier') { if (!isset(self::TIERS[(int) $v])) throw new RuntimeException('Its tier is 1 to 5.'); $v = (string) (int) $v; }
            if ($k === 'adrs') { $all = GaugeTasks::decisions(); $ns = [];
                foreach (preg_split('/[\s,]+/', $v) ?: [] as $n) { $n = preg_replace('/\D/', '', $n); if ($n === '') continue; $n = str_pad($n, 4, '0', STR_PAD_LEFT);
                    if (!isset($all[$n])) throw new RuntimeException('There\'s no decision ' . $n . ' in the register.'); $ns[] = $n; }
                $v = implode(',', array_unique($ns)); }
            if ($k === 'gauge' && !preg_match('/^(dev|rt|area):[A-Za-z0-9_-]{1,60}$/', $v)) throw new RuntimeException('Where does it go? Choose one of the places listed.');
            if (in_array($k, ['goal', 'done_when'], true) && $v === '') throw new RuntimeException(($k === 'goal' ? 'Its goal' : 'Done when') . ' can\'t be empty: the ticket\'s Planning gate needs it.');
            if ($v === (string) ($d[$k] ?? '')) continue;
            $set[] = $k . ' = ?'; $vals[] = mb_substr($v, 0, $k === 'adrs' ? 255 : 4000); $log[] = str_replace('_', ' ', $k);
        }
        if (!$set) return 'Nothing changed.';
        self::remember($pdo, $d, 'Edited: ' . implode(', ', $log));
        $kk = array_values(array_unique(array_merge(array_filter(explode(',', (string) ($d['kept'] ?? ''))), array_map(fn ($x) => str_replace(' ', '_', $x), $log))));
        $set[] = 'kept = ?'; $vals[] = mb_substr(implode(',', $kk), 0, 255);
        $vals[] = $id; $pdo->prepare('UPDATE control_ticket_drafts SET ' . implode(', ', $set) . ', updated_at = UTC_TIMESTAMP() WHERE id = ?')->execute($vals);
        ControlLog::add($pdo, 'control', '', 'Ticket draft #' . $id . ' edited: ' . implode(', ', $log), $who, '', $tz);
        return 'Saved: ' . implode(', ', $log) . '. Undo puts it back.';
    }

    /** A reference file, from the one uploader (upload-targets.php 'ticket_ref'): kept privately, its words read where they can be. */
    public static function refFromUpload(PDO $pdo, int $draft, object $u, string $who): array
    {
        $d = self::draftOpen($pdo, $draft);
        $ext = strtolower((string) $u->ext); if (!isset(self::REF_TYPES[$ext])) throw new InvalidArgumentException('A file here can be .md, .txt, .pdf, .docx or a screenshot (.png, .jpg, .webp, .gif).');
        $words = ''; $ok = 0; $local = $u->local();
        if (in_array($ext, ['md', 'txt'], true)) { $words = (string) file_get_contents($local, false, null, 0, 1048576); $ok = 1;
            if (!mb_check_encoding($words, 'UTF-8')) $words = mb_convert_encoding($words, 'UTF-8', 'Windows-1252'); }
        elseif ($ext === 'docx' && class_exists('ZipArchive')) { $z = new ZipArchive();
            if ($z->open($local) === true) { $x = (string) $z->getFromName('word/document.xml'); $z->close();
                if ($x !== '') { $words = html_entity_decode(trim((string) preg_replace('/\s+/', ' ', strip_tags(str_replace(['</w:p>', '<w:tab/>'], ["\n", ' '], $x)))), ENT_QUOTES | ENT_XML1, 'UTF-8'); $ok = 1; } } }
        require_once __DIR__ . '/Store.php';
        $path = Store::internal('ticket-refs', bin2hex(random_bytes(12)) . '.' . $ext);
        $u->moveTo($path);
        self::remember($pdo, $d, 'File added: ' . $u->name);
        $pdo->prepare('INSERT INTO control_ticket_refs (draft_id, at, who, name, ext, size, path, words, read_ok) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$draft, mb_substr($who, 0, 80), mb_substr((string) $u->name, 0, 255), $ext, (int) $u->size, mb_substr(basename($path), 0, 255), $words, $ok]);
        $rid = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE control_ticket_drafts SET prev = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?')->execute([json_encode(['fields' => null, 'ref' => ['add' => $rid]]), $draft]);
        ControlLog::add($pdo, 'control', '', 'Ticket draft #' . $draft . ' reference added: ' . $u->name, $who);
        $pdo->prepare("INSERT INTO control_ticket_msgs (draft_id, at, who, role, body, ref_id) VALUES (?, UTC_TIMESTAMP(), ?, 'file', ?, ?)")->execute([$draft, mb_substr($who, 0, 80), mb_substr((string) $u->name, 0, 255), $rid]);
        self::plan($pdo, $draft, true);
        return ['ref' => $rid, 'message' => $u->name . ' added to the conversation' . ($ok ? ': its words are read for the plan and for conflicts.' : ': kept with it (a PDF\'s or a screenshot\'s words aren\'t read).')];
    }

    /** Remove a reference from a draft (kept for the record; Undo brings it back). */
    public static function refRemove(PDO $pdo, int $draft, int $ref, string $who, string $tz = ''): string
    {
        $d = self::draftOpen($pdo, $draft);
        $st = $pdo->prepare('SELECT name FROM control_ticket_refs WHERE id = ? AND draft_id = ? AND removed_at IS NULL'); $st->execute([$ref, $draft]);
        $nm = $st->fetchColumn(); if ($nm === false) return 'It was already removed.';
        $pdo->prepare('UPDATE control_ticket_refs SET removed_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$ref]);
        $pdo->prepare('UPDATE control_ticket_drafts SET prev = ?, last_act = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?')->execute([json_encode(['fields' => null, 'ref' => ['remove' => $ref]]), mb_substr('File removed: ' . $nm, 0, 255), $draft]);
        ControlLog::add($pdo, 'control', '', 'Ticket draft #' . $draft . ' reference removed: ' . $nm, $who, '', $tz);
        self::plan($pdo, $draft);
        return 'Removed ' . $nm . '. Undo brings it back.';
    }

    /** Undo the draft's last step: an edit, new words, a reference added or removed, or Discard. */
    public static function undo(PDO $pdo, int $id, string $who, string $tz = ''): string
    {
        $d = self::get($pdo, $id); if (!$d) throw new RuntimeException('That draft isn\'t here any more.');
        if ($d['state'] === 'queued') return self::unqueue($pdo, $id, $who, $tz);
        $p = json_decode((string) $d['prev'], true);
        if (!is_array($p)) return 'Nothing to undo: this is the draft as it was made.';
        if (!empty($p['ref']['add'])) $pdo->prepare('UPDATE control_ticket_refs SET removed_at = UTC_TIMESTAMP() WHERE id = ? AND draft_id = ?')->execute([(int) $p['ref']['add'], $id]);
        if (!empty($p['ref']['remove'])) $pdo->prepare('UPDATE control_ticket_refs SET removed_at = NULL WHERE id = ? AND draft_id = ?')->execute([(int) $p['ref']['remove'], $id]);
        if (is_array($p['fields'] ?? null)) { $f = array_intersect_key($p['fields'], array_flip(array_merge(self::EDIT, ['intent', 'ticket', 'gauge', 'what', 'why', 'source', 'state', 'territory', 'kept'])));
            if ($f) $pdo->prepare('UPDATE control_ticket_drafts SET ' . implode(', ', array_map(fn ($k) => $k . ' = ?', array_keys($f))) . ' WHERE id = ?')->execute(array_merge(array_values($f), [$id])); }
        $what = (string) $d['last_act'];
        $pdo->prepare("UPDATE control_ticket_drafts SET prev = NULL, last_act = '', updated_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$id]);
        self::plan($pdo, $id);
        ControlLog::add($pdo, 'control', '', 'Ticket draft #' . $id . ' undone: ' . ($what ?: 'its last step'), $who, '', $tz);
        return 'Undone: ' . ($what !== '' ? lcfirst($what) : 'its last step') . '.';
    }

    /** Discard a draft (nothing was queued); Undo brings it back for a day. $why: its reason, kept as the step's words (#1136: a duplicate, the catch-up). */
    public static function discard(PDO $pdo, int $id, string $who, string $tz = '', string $why = ''): string
    {
        $d = self::draftOpen($pdo, $id);
        self::remember($pdo, $d, 'Discarded' . ($why !== '' ? ': ' . $why : ''));
        $pdo->prepare("UPDATE control_ticket_drafts SET state = 'discarded', updated_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$id]);
        ControlLog::add($pdo, 'control', '', 'Ticket draft #' . $id . ' discarded (nothing was queued): ' . $d['what'], $who, $why, $tz);
        return 'Draft #' . $id . ' discarded: nothing was queued. Undo brings it back for a day.';
    }

    /**
     * Approve: the one press that queues it. One ticket of its type at its first stage (a Work ticket at Planning), its goal, scope, Done when and tier set, its
     * decisions attached, its references linked; the draft says which ticket it became. Nothing is claimed (check-out stays
     * with whoever builds it). Returns [task id, message].
     */
    public static function approve(PDO $pdo, int $id, string $who, int $uid, string $tz = '', bool $founder = false): array
    {
        if (!$founder) throw new RuntimeException('Only the Founder approves a new ticket into the queue, signed in with the Founder\'s own login (decisions/0180\'s note of 2026-12-02). It stays here, talked through, until then.');
        $d = self::draftOpen($pdo, $id);
        if (trim((string) $d['goal']) === '' || trim((string) $d['done_when']) === '') throw new RuntimeException('Give it a goal and Done when first: its Planning gate needs both.');
        $src = trim((string) $d['source']); $refs = self::refs($pdo, $id);
        $src = mb_substr(trim($src . ($src !== '' ? ' · ' : '') . 'Create new ticket, draft #' . $id . ($refs ? ' (' . count($refs) . ' reference' . (count($refs) === 1 ? '' : 's') . ')' : '')), 0, 255);
        $open = GaugeTasks::openFor($pdo, (string) $d['gauge'], (string) $d['what']);   // the same words on the same place: the one task stands (GaugeTasks::add)
        if ($open) throw new RuntimeException('It\'s already in the queue as task #' . (int) $open['id'] . ': the one task stands. Discard this draft, or change its words.');
        $tid = GaugeTasks::add($pdo, (string) $d['gauge'], (string) $d['what'], (string) $d['why'], $src, $who, $uid, $tz, (string) ($d['ticket'] ?: 'work'));
        $scope = "In scope:\n" . trim((string) $d['in_scope']) . "\n\nNeeds:\n" . trim((string) $d['needs']) . "\n\nChecks:\n" . trim((string) $d['checks']);
        GaugeTasks::edit($pdo, $tid, ['goal' => (string) $d['goal'], 'in_scope' => $scope, 'out_scope' => (string) $d['out_scope'], 'done_when' => (string) $d['done_when']], $who, $tz);
        $pdo->prepare('UPDATE control_gauge_tasks SET tier = ? WHERE id = ?')->execute([(int) ($d['tier'] ?: 2), $tid]);
        if ((string) $d['territory'] !== '') GaugeTasks::flag($pdo, $tid, (string) $d['territory']);
        foreach (array_filter(explode(',', (string) $d['adrs'])) as $n) { try { GaugeTasks::adrAttach($pdo, $tid, $n, $who, $tz); } catch (Throwable $x) {} }
        try { require_once __DIR__ . '/AdrCheck.php'; AdrCheck::record($pdo, $tid, AdrCheck::of((array) $d['conflicts'])); } catch (Throwable $x) { error_log('adr check record: ' . $x->getMessage()); }   // the ADR check, on the ticket (#187)
        $pdo->prepare('UPDATE control_ticket_refs SET task_id = ? WHERE draft_id = ? AND removed_at IS NULL')->execute([$tid, $id]);
        self::remember($pdo, $d, 'Approved as task #' . $tid);
        $pdo->prepare("UPDATE control_ticket_drafts SET state = 'queued', task_id = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$tid, $id]);
        ControlLog::add($pdo, 'control', '', 'Ticket draft #' . $id . ' approved: task #' . $tid . ', ' . self::TIERS[(int) ($d['tier'] ?: 2)] . ($refs ? ', references: ' . implode(', ', array_column($refs, 'name')) : ''), $who, '', $tz);
        // dispatched at once to the Project Manager, which runs its Pre-Build Scope Gate (Jason, 2026-12-03 §1: push-based dispatch)
        $sent = ''; try { require_once __DIR__ . '/QueueDispatch.php'; $sent = (string) (QueueDispatch::dispatch($pdo, $tid, $who, $tz)['message'] ?? ''); } catch (Throwable $x) { error_log('approve dispatch: ' . $x->getMessage()); }
        return [$tid, 'Approved: task #' . $tid . ' is in the queue' . ($sent !== '' ? '. ' . $sent : ' at ' . (GaugeTasks::stagesOf((string) ($d['ticket'] ?: 'work'))[(string) (GaugeTasks::task($pdo, $tid)['stage'] ?? '')][0] ?? 'its first stage') . '.') . ' Undo takes it back out for a day.'];
    }

    /**
     * The session way in (Jason, 2026-12-03, through the CEO: "a two setup, system way, and session way but they reach the same
     * conclusion, a ticket getting worked on accurately"): a session's queue.py new with the intake's fields (what = the title,
     * type = one of the four, words = the conversation, refs = [{name, text}] for its references' words) goes through the same
     * path as Create new ticket: start() (the plan, the tier, the conflicts, the PM's answer), then its tier decides (#1136;
     * Jason, 2026-12-11, queue move 7899: "Tier 5 holds are the only reason something should come to me"; decisions/0180's note
     * of 2026-12-03 (7): other tickets follow their tier):
     *   - Tier 5 (a Founder ruling: 0180 §2, §3) stays here under New tickets for the Founder (Needs Founder), never skipping him;
     *   - Tier 1–4 is queued as the Founder's Approve queues it, and dispatched. Its conflicts (a rule, a decision, a claim) and
     *     its territory aren't a reason to wait for him: they are recorded on the ticket (AdrCheck::record, its flag) and its
     *     tier's own check holds it at Planning (QueueDispatch::scope: Tier 3 its lane manager, Tier 4 or a territory its
     *     executive, by their approve call; 0180 §1, §4; CLAUDE.md R20). The work a session was approved to do isn't approved again;
     *   - a true duplicate (the same title open in the queue: the one task stands, #618) makes no second ticket: the draft is
     *     discarded (its Undo stays for a day) and the move goes on with the ticket that stands.
     * A change that touches a high-risk territory is Tier 4 (plan(); 0180 §4), so it is queued for its executive's review too.
     * Returns [task id, or 0 while it waits for the Founder; the line for the move's result].
     */
    public static function fromSession(PDO $pdo, array $x, string $who): array
    {
        $type = trim((string) ($x['type'] ?? '')); $byName = array_flip(array_map('strtolower', array_column(self::INTENTS, 0)));
        $intent = isset(self::INTENTS[$type]) ? $type : (array_keys(self::INTENTS)[$byName[strtolower($type)] ?? -1] ?? '');
        $words = trim((string) ($x['words'] ?? '')) ?: trim((string) ($x['why'] ?? ''));
        foreach ((array) ($x['refs'] ?? []) as $rf) if (is_array($rf) && trim((string) ($rf['text'] ?? '')) !== '') $words .= "\n\nReference " . mb_substr((string) ($rf['name'] ?? 'file'), 0, 120) . ":\n" . mb_substr((string) $rf['text'], 0, 20000);
        $did = self::start($pdo, (string) ($x['what'] ?? ''), $intent, $words, $who, 0, '', true);
        $set = []; foreach (['goal' => 'goal_words', 'done_when' => 'done_when', 'adrs' => 'adrs'] as $k => $src) if (trim((string) ($x[$src] ?? '')) !== '') $set[$k] = (string) $x[$src];
        if ($set) self::edit($pdo, $did, $set, $who);
        return self::settle($pdo, $did, $who);
    }

    /**
     * What a session's drafted ticket becomes, by its tier (fromSession, and the catch-up for drafts held under the old rule):
     * a duplicate is discarded for the ticket that stands, Tier 5 waits for the Founder, Tier 1–4 is queued and dispatched.
     * $who: who it is logged by; the ticket keeps its opener. Returns [task id, or 0 while it waits; the line].
     */
    private static function settle(PDO $pdo, int $did, string $who, string $via = 'the session way'): array
    {
        $d = self::get($pdo, $did); $tier = (int) ($d['tier'] ?: 2); $terr = (string) $d['territory']; $by = (string) $d['who'] !== '' ? (string) $d['who'] : $who;
        // the one task stands (#618; GaugeTasks::add): the same title already open makes no second ticket, and isn't a Founder hold
        $dupId = 0;
        foreach ((array) $d['conflicts'] as $c) if ((string) ($c['kind'] ?? '') === 'dup' && preg_match('/#(\d+)/', (string) ($c['what'] ?? ''), $mm)) { $dupId = (int) $mm[1]; break; }
        if (!$dupId && ($open = GaugeTasks::openFor($pdo, (string) $d['gauge'], (string) $d['what']))) $dupId = (int) $open['id'];
        if ($dupId) {
            self::discard($pdo, $did, $who, '', 'already task #' . $dupId . ' (the same title: the duplicate check, #618)');
            ControlLog::add($pdo, 'control', '', 'Ticket draft #' . $did . ' (opened by ' . $by . ') not queued: already task #' . $dupId . ' (the same title: the duplicate check, #618). The draft is discarded; Undo brings it back for a day.', $who);
            return [$dupId, 'already task #' . $dupId . ' (the same title: the duplicate check, not made twice; draft #' . $did . ' discarded, Undo for a day)'];
        }
        if ($tier >= 5) {   // the only reason a session's ticket comes to the Founder (Jason, 2026-12-11, #1136 move 7899)
            ControlLog::add($pdo, 'control', '', 'Ticket draft #' . $did . ' (opened by ' . $by . ') waits for the Founder: ' . self::TIERS[5], $who);
            return [0, 'draft #' . $did . ' waits for the Founder under New tickets (Needs Founder): ' . self::TIERS[5] . '.'];
        }
        // what its tier's own check reads on the ticket (recorded by approve(): AdrCheck::record and its flag), said on the move and in the logbook
        $stop = array_values(array_filter((array) $d['conflicts'], fn ($c) => in_array((string) ($c['kind'] ?? ''), ['rule', 'adr', 'claim'], true)));
        $note = array_values(array_filter([$terr !== '' ? 'it touches ' . (GaugeTasks::BOUNDARIES[$terr] ?? $terr) : '',
            $stop ? count($stop) . ' conflict' . (count($stop) === 1 ? '' : 's') . ' recorded on it (' . mb_strimwidth((string) $stop[0]['what'], 0, 100, '…') . ')' : '']));
        $with = $note ? implode('; ', $note) . ': checked in its lane, not by the Founder' : 'nothing to check';
        [$tid, $msg] = self::approve($pdo, $did, $by, 0, '', true);   // the same queueing the Founder's press does; its tier (1–4) stands in for the press (#1136; 0180's note of 2026-12-03 (7))
        ControlLog::add($pdo, 'control', '', 'Ticket draft #' . $did . ' queued ' . $via . ' (Tier ' . $tier . ', ' . $with . '): task #' . $tid, $who);
        return [$tid, 'made task #' . $tid . ' ' . $via . ' (draft #' . $did . ', ' . self::TIERS[$tier] . ($note ? '; ' . $with : '') . '). ' . $msg];
    }

    /** A draft is left alone by the catch-up while it is this fresh (a move's own fromSession may still be settling it). */
    public const CATCHUP_QUIET_MIN = 5;
    /** Draft titles a queued ticket replaced => that ticket (catchUp discards them with the reason; #1136). */
    public const REPLACED = [
        'Agents carry tickets start to finish: questions answered, \'changes no page\' decided, lost calls retried, tools-only tickets, withdrawn releases, the copy loop stopped, an expedite lane' => 1136,
        'The flow release: agents carry a ticket from intake to Done with no person in the loop' => 1136,
        'Agent pipeline flow fixes: answers, no-page, lost calls, tools path, withdrawn releases, copy loop, expedite, publish hold' => 1136,
    ];

    /**
     * The catch-up (#1136; the CEO, 2026-12-11, under the Founder's ruling of queue move 7899): the drafts sessions opened that
     * still sit under New tickets only because of the old rule (Tier 3–4, a territory, a conflict) are settled as fromSession
     * settles a new one: planned again (so a territory reads Tier 4), then a duplicate of an open ticket is discarded with its
     * reason (Undo for a day), a Tier 1–4 one is queued by its tier and dispatched, a Tier 5 one stays for the Founder. Only a
     * session's drafts (uid 0: start()'s session way): a person's own conversation on the page, the Founder's included, is never
     * touched. It rides the queue's drain (QueueDispatch::drain), at most $max a run, and is safe to run any number of times:
     * once settled a draft is queued or discarded; a rule's draft (its Type is a Founder ruling) and a tier a person set to 5
     * are never read. A draft whose queueing fails is left as it is, the reason on the draft (last_act), in the error log and
     * in the run's line, and isn't tried again by itself.
     * Returns the lines for the drain's run.
     */
    public static function catchUp(PDO $pdo, int $max = 20): array
    {
        self::ensure($pdo); $out = [];
        // the drafts a queued ticket replaced (the CEO's scope for #1136, 2026-12-11: the three flow-release drafts of moves 7093, 7193 and
        // 7496, which #1136 replaces): a session's draft by one of these titles is discarded with that reason; Undo brings it back for a
        // day, as any discard. Done in code, not by a migration: discard() keeps its Undo. A person's draft (uid > 0) is never read.
        try {
            $rp = $pdo->prepare("SELECT id FROM control_ticket_drafts WHERE state = 'draft' AND uid = 0 AND task_id IS NULL AND what = ?");
            foreach (self::REPLACED as $title => $by) {
                $rp->execute([$title]);
                foreach ($rp->fetchAll(PDO::FETCH_COLUMN) as $rid) {
                    // once per draft: one somebody brought back with Undo is left alone (its discard for this reason is in the logbook)
                    $was = $pdo->prepare("SELECT COUNT(*) FROM control_log WHERE what LIKE ? AND why LIKE 'replaced by task #%'"); $was->execute(['Ticket draft #' . (int) $rid . ' discarded (nothing was queued):%']);
                    if ((int) $was->fetchColumn() > 0) continue;
                    require_once __DIR__ . '/QueueDispatch.php';
                    self::discard($pdo, (int) $rid, QueueDispatch::pm($pdo), '', 'replaced by task #' . $by . ', which carries its work');
                    $out[] = 'Ticket draft #' . (int) $rid . ': discarded, replaced by task #' . $by . ' (Undo for a day)';
                }
            }
        } catch (Throwable $x) { error_log('intake catch-up (replaced drafts): ' . $x->getMessage()); }
        $st = $pdo->query("SELECT id FROM control_ticket_drafts WHERE state = 'draft' AND uid = 0 AND task_id IS NULL AND intent <> 'rules' AND NOT (COALESCE(tier, 2) >= 5 AND FIND_IN_SET('tier', kept) > 0) AND last_act NOT LIKE 'Catch-up couldn''t queue it%' AND updated_at < UTC_TIMESTAMP() - INTERVAL " . self::CATCHUP_QUIET_MIN . " MINUTE ORDER BY id LIMIT " . max(1, min(100, $max)));
        if ($ids = $st->fetchAll(PDO::FETCH_COLUMN)) { require_once __DIR__ . '/QueueDispatch.php'; $pm = QueueDispatch::pm($pdo); }
        foreach ($ids as $id) {
            $id = (int) $id;
            try {
                $d = self::plan($pdo, $id, true);   // planned again: the tier as the rules read it now (what a person set stays)
                if ((int) ($d['tier'] ?: 2) >= 5) continue;   // a Founder ruling: it stays for him (a rule's Type, or a tier a person set, is never read here)
                [$tid, $line] = self::settle($pdo, $id, $pm, 'by the catch-up for drafts held under the old rule (#1136)');
                $out[] = 'Ticket draft #' . $id . ': ' . $line;
            } catch (Throwable $x) {
                error_log('intake catch-up #' . $id . ': ' . $x->getMessage());
                $pdo->prepare('UPDATE control_ticket_drafts SET last_act = ? WHERE id = ?')->execute([mb_substr('Catch-up couldn\'t queue it: ' . $x->getMessage(), 0, 255), $id]);   // said on the draft, and not tried again every run
                $out[] = 'Ticket draft #' . $id . ' not queued by the catch-up: ' . mb_substr($x->getMessage(), 0, 200);
            }
        }
        return $out;
    }

    /** Undo an approval: the ticket withdrawn (its History says why) and the draft back as it was, while nobody has started it. */
    private static function unqueue(PDO $pdo, int $id, string $who, string $tz): string
    {
        $d = self::get($pdo, $id); $tid = (int) $d['task_id']; $t = GaugeTasks::task($pdo, $tid);
        if (time() - (int) strtotime((string) $d['updated_at'] . ' UTC') > self::UNDO_HOURS * 3600) throw new RuntimeException('Its Undo was for a day: withdraw task #' . $tid . ' on its row instead, with a reason.');
        if ($t && $t['undone_at'] === null && $t['cleared_at'] === null) {
            // the Project Manager's own dispatch (its lock, and its move to Ready to Run) isn't a start: nobody has built anything yet
            $pm = ''; try { require_once __DIR__ . '/QueueDispatch.php'; $pm = QueueDispatch::pm($pdo); } catch (Throwable $x) {}
            $first = (string) array_key_first(GaugeTasks::stagesOf((string) ($t['ticket'] ?? 'work')));
            $byPm = $pm !== '' && (string) $t['owner'] === $pm && in_array((string) ($t['stage'] ?? ''), [$first, 'building'], true);
            if (!$byPm && ((string) $t['owner'] !== '' || (string) ($t['stage'] ?? '') !== $first) || (string) $t['rel'] !== '') throw new RuntimeException('Task #' . $tid . ' has been started (taken, moved on or its release named): withdraw it on its row, with a reason.');
            GaugeTasks::withdraw($pdo, $tid, 'Undone at Create new ticket: back to draft #' . $id, $who, $tz);
        }
        $pdo->prepare('UPDATE control_ticket_refs SET task_id = NULL WHERE draft_id = ?')->execute([$id]);
        $pdo->prepare("UPDATE control_ticket_drafts SET state = 'draft', task_id = NULL, prev = NULL, last_act = '', updated_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$id]);
        ControlLog::add($pdo, 'control', '', 'Ticket draft #' . $id . ': its approval undone, task #' . $tid . ' withdrawn', $who, '', $tz);
        return 'Undone: task #' . $tid . ' is withdrawn and draft #' . $id . ' is back, as it was.';
    }
}
