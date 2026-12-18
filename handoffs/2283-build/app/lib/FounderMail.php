<?php
// app/lib/FounderMail.php — the site emails the Founder itself (Jason, 2026-11-25: "If I have to allow emails in claude that's
// a problem. Can you use the system for emailing?"). Through the one dispatcher (Notify, decisions/0172 and 0176: Pulse first,
// the system's own email, free), to the Founder alone (CommsSetup::founders: the active staff logins at the founder level),
// three things, each once:
//   - the daily batch waiting for its OK (ControlGauges::latestBatch: today's, or the latest not yet approved; decisions/0179 rule 1; P2-5): its lines and the link;
//   - a Founder ruling (Tier 5, decisions/0180) reaching "Waiting for you" (GaugeTasks::sendBrief): the brief, on its task's thread;
//   - the session manager's messages, from releases/batch.json's "messages", each by its id: read straight from main
//     (DocsRepo, kept 10 minutes) and from gauges.json's copy (gauges.py), so a message reaches Jason within minutes of
//     its merge, not whenever a session next runs gauges.py (2026-12-09);
//   - a Critical ticket (#609): when it becomes Critical, and if it stalls past its hour (QueueTruth);
//   - a GitHub token near its expiry (Preflight's 'github' line, Preflight::TOKEN_WARN_DAYS; #200 move 162): once per token
//     and expiry date, with the page that makes a new one (R21).
// One action each (#199; Jason, 2026-12-03: notices only when he must act): every notice's title starts with its verb (Decide, Approve,
// Fix, Renew…), its body ends with one button line ("Button: <label>" and the link: Notify shows it as the email's button), and a
// status-only one ("…is live", "handoff done", or a message with no action) is never sent: it is held and written in tick()'s
// lines for the daily digest. Progress shows only in the digest.
// What was sent is kept in founder_mail_sent (key, when), so nothing goes twice. Never from staging: the job doesn't run
// there, and Notify's email there is held by StagingGate anyway. Run by founder_mail_tick every 10 minutes, and at once on the
// push that merges releases/batch.json (onPush; .github/workflows/founder-ping.yml calls /api/founder-pull.php; ticket #2283,
// Jason 2026-12-18 "Never got the push"; R38: events, not timers). A send that fails (Notify reached nobody, or threw) is a
// ticket event with its next step (failed → escalated), once per message and day, never only a log line.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class FounderMail
{
    public const DEV = 'https://traversence.com/admin/config/control?tab=development';
    /** Sends that failed in this run: key => why (reported as ticket events by report()). */
    public static array $failed = [];
    /** The Work ticket this path was built under: where a failure is recorded until SupportIntake::failure() (r5e) is live. */
    public const WORK_TICKET = 2283;

    public static function ensure(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS founder_mail_sent (k VARCHAR(120) NOT NULL PRIMARY KEY, at DATETIME NOT NULL, users VARCHAR(120) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public static function sent(PDO $pdo, string $k): bool
    {
        try { $st = $pdo->prepare('SELECT 1 FROM founder_mail_sent WHERE k = ?'); $st->execute([$k]); return (bool) $st->fetchColumn(); } catch (Throwable $x) { return false; }
    }

    /** The Founder's user ids, never anyone else (a test login is never the Founder, TestAccounts). */
    public static function founders(PDO $pdo): array
    {
        require_once __DIR__ . '/CommsSetup.php';
        return array_values(array_unique(array_filter(array_map('intval', CommsSetup::founders($pdo)), fn ($i) => $i > 0)));
    }


    /** The words of a status-only notice ("#412 is live", "handoff done", "FYI…"): progress, which belongs in the digest only. */
    public static function statusOnly(string $title): bool
    {
        $t = trim($title);
        if ($t === '') return true;
        if (preg_match('/^(fyi|update|status|done|logged|noted|handoff|hand-off)\b/i', $t)) return true;
        return (bool) preg_match('/\b(is|are|was|were|has been|have been|now)\s+(now\s+)?(live|done|built|merged|released|published|complete|completed|fixed|recorded|archived|synced|finished)\b/i', $t)
            || (bool) preg_match('/\b(handoff|hand-off)\s+(done|complete|written)\b/i', $t);
    }

    /** The body with its one button line: "Button: <label>" then the link (Notify::buttonOf reads it back). */
    public static function withButton(string $body, string $label, string $link): string
    {
        return rtrim($body) . "\n\nButton: " . trim($label) . "\n" . $link;
    }

    /** Sends one thing once: true when it went to the Founder now (false when it went before, or there's no Founder). */
    private static function once(PDO $pdo, string $k, string $kind, array $about, array $words): bool
    {
        self::ensure($pdo);
        if (self::sent($pdo, $k)) return false;
        require_once __DIR__ . '/Staging.php'; if (Staging::here()) return false;   // staging never mails the Founder
        $to = self::founders($pdo); if (!$to) return false;
        require_once __DIR__ . '/Notify.php';
        try { $n = Notify::send($pdo, $kind, ['staff' => $to], $about + ['thing' => $k], $words); }
        catch (Throwable $x) { self::$failed[$k] = 'Notify threw: ' . mb_substr($x->getMessage(), 0, 200); return false; }
        if ($n < 1) { self::$failed[$k] = 'Notify reached nobody (no recipient took ' . $kind . ')'; return false; }
        $pdo->prepare('INSERT IGNORE INTO founder_mail_sent (k, at, users) VALUES (?, UTC_TIMESTAMP(), ?)')->execute([mb_substr($k, 0, 120), implode(',', $to)]);
        return true;
    }

    /** The batch waiting (ControlGauges::latestBatch: today's, or the latest not yet approved), once per date. */
    public static function batch(PDO $pdo, array $cfg): string
    {
        require_once __DIR__ . '/ControlGauges.php';
        $b = ControlGauges::latestBatch($pdo, $cfg);   // today's, or the latest while it waits for its OK (the same rule as the strip)
        if (!$b || empty($b['lines'])) return '';
        $lines = (array) $b['lines'];
        $body = ($b['date'] === gmdate('Y-m-d') ? "Today's batch: " : 'The batch of ' . date('M j', (int) strtotime($b['date'])) . ': ') . count($lines) . ' release' . (count($lines) === 1 ? '' : 's') . " waiting for your OK.\n\n";
        foreach ($lines as $l) $body .= '- ' . $l['release'] . ': ' . $l['what'] . ($l['why'] !== '' ? "\n  Why: " . $l['why'] : '') . ($l['checks'] !== '' ? "\n  Checks on staging: " . $l['checks'] : '') . ($l['way_back'] !== '' ? "\n  Way back: " . $l['way_back'] : '') . "\n";
        $body = self::withButton($body, 'Approve the batch', self::DEV) . "\nOr reply to this email.";
        return self::once($pdo, 'batch:' . $b['date'], 'founder.batch', ['thread' => 'batch:' . $b['date'], 'url' => '/admin/config/control?tab=development'],
            ['title' => 'Approve ' . ($b['date'] === gmdate('Y-m-d') ? "today's batch" : 'the batch of ' . date('M j', (int) strtotime($b['date']))) . ': ' . count($lines) . ' release' . (count($lines) === 1 ? '' : 's'), 'body' => $body])
            ? 'Emailed the Founder the batch of ' . $b['date'] . '.' : '';
    }

    /** A Founder ruling (Tier 5) now waiting for the Founder (GaugeTasks::sendBrief), once per ticket, on its thread task:<id>. */
    public static function decision(PDO $pdo, int $id): string
    {
        require_once __DIR__ . '/GaugeTasks.php';
        $t = GaugeTasks::task($pdo, $id); $b = GaugeTasks::brief($pdo, $id);
        if (!$t || ($t['ticket'] ?? '') !== 'resolution' || ($t['stage'] ?? '') !== 'waiting' || !$b) return '';
        $f = fn ($k) => trim((string) ($b[$k] ?? ''));
        $body = 'A Founder ruling (Tier 5) waits for you: ' . $t['what'] . "\n\nWhy it needs you: " . $f('why_you')
            . "\n\nOption A: " . $f('a_text') . "\n  For: " . $f('a_pros') . "\n  Against: " . $f('a_cons')
            . "\n\nOption B: " . $f('b_text') . "\n  For: " . $f('b_pros') . "\n  Against: " . $f('b_cons')
            . ($f('recommend') !== '' ? "\n\nRecommended: Option " . strtoupper($f('recommend')) : '')
            . ($f('delay_impact') !== '' ? "\n\nIf it waits: " . $f('delay_impact') : '') . ($f('cost') !== '' ? "\nCost: " . $f('cost') : '')
            . "\n\nOr reply to this email with A, B or your own words.";
        $body = self::withButton($body, 'Choose A or B', self::DEV . '#wq-' . $id);
        return self::once($pdo, 'decision:' . $id, 'founder.decision', ['thread' => 'task:' . $id, 'url' => '/admin/config/control?tab=development#wq-' . $id],
            ['title' => 'Decide: ' . mb_substr((string) $t['what'], 0, 150), 'body' => $body]) ? 'Emailed the Founder task #' . $id . '\'s decision.' : '';
    }

    /**
     * A Critical ticket (#609; Jason's words for item 8: "Critical (live harm, money, site down: starts at once by event,
     * stalled after 1 h, Jason told)"): once when it becomes Critical, and once more if it stalls, each per time it was set.
     */
    public static function critical(PDO $pdo, int $id, bool $stalled, string $why = ''): string
    {
        require_once __DIR__ . '/GaugeTasks.php';
        $t = GaugeTasks::task($pdo, $id);
        if (!$t || ($t['level'] ?? '') !== 'critical' || $t['cleared_at'] !== null || $t['undone_at'] !== null) return '';
        $set = (string) ($t['level_at'] ?? '');
        $body = ($stalled ? 'A Critical ticket has stalled: ' . $why . ".

" : "A ticket is Critical (live harm, money or the site down). Its next step started at once.

")
            . 'Task #' . $id . ': ' . $t['what'] . "
Why: " . $t['why'];
        $body = self::withButton($body, 'Open the ticket', self::DEV . '#wq-' . $id) . "\nOr reply to this email.";
        return self::once($pdo, ($stalled ? 'critical-stall:' : 'critical:') . $id . ':' . $set, 'founder.critical', ['thread' => 'task:' . $id, 'url' => '/admin/config/control?tab=development#wq-' . $id],
            ['title' => ($stalled ? 'Unstick: ' : 'Fix: ') . mb_substr((string) $t['what'], 0, 150), 'body' => $body]) ? 'Emailed the Founder task #' . $id . ($stalled ? ' (stalled).' : '.') : '';
    }

    /** Messages from releases/batch.json as it is on main now, then gauges.json's (older) copy; the first of an id wins. */
    public static function allMessages(array $cfg, ?string $batchJson): array
    {
        $b = $batchJson !== null ? json_decode($batchJson, true) : null;
        $out = []; $seen = [];
        foreach (array_merge(is_array($b) ? (array) ($b['messages'] ?? []) : [], (array) ($cfg['messages'] ?? [])) as $m) {
            $id = is_array($m) ? (string) ($m['id'] ?? '') : '';
            if ($id === '' || isset($seen[$id])) continue;
            $seen[$id] = true; $out[] = $m;
        }
        return $out;
    }

    /** The session manager's messages (batch.json on main, and gauges.json's copy), each id once. */
    public static function messages(PDO $pdo, array $cfg, ?string $batchJson = null): array
    {
        $out = [];
        $cfg['messages'] = self::allMessages($cfg, $batchJson);
        foreach (array_slice((array) ($cfg['messages'] ?? []), 0, 20) as $m) {
            if (!is_array($m) || !preg_match('/^[A-Za-z0-9._:-]{1,80}$/', (string) ($m['id'] ?? '')) || trim((string) ($m['subject'] ?? '')) === '') continue;
            $subject = mb_substr(trim((string) $m['subject']), 0, 200); $action = mb_substr(trim((string) ($m['action'] ?? '')), 0, 60);
            if (self::sent($pdo, 'message:' . $m['id'])) continue;   // emailed before this rule: nothing again, and nothing held
            $url = trim((string) ($m['url'] ?? $m['link'] ?? '')); if (!preg_match('~^(https://[^\s]+|/[^\s]*)$~', $url)) $url = '';
            if ($action === '' || $url === '' || self::statusOnly($subject)) {   // no action to ask, or only progress: never sent; one line for the digest
                $k = 'held:message:' . $m['id'];
                self::ensure($pdo);
                if (!self::sent($pdo, $k)) {
                    $pdo->prepare('INSERT IGNORE INTO founder_mail_sent (k, at, users) VALUES (?, UTC_TIMESTAMP(), ?)')->execute([mb_substr($k, 0, 120), '']);
                    $out[] = 'Held from the Founder (no one action to ask; it goes to the digest): message ' . $m['id'] . ', "' . $subject . '".';
                }
                continue;
            }
            $link = str_starts_with($url, '/') ? 'https://traversence.com' . $url : $url;
            if (self::once($pdo, 'message:' . $m['id'], 'founder.message', ['thread' => 'message:' . $m['id'], 'url' => $url],
                ['title' => $subject, 'body' => self::withButton(mb_substr(trim((string) ($m['body'] ?? '')), 0, 1800), $action, $link)])) $out[] = 'Emailed the Founder message ' . $m['id'] . '.';
        }
        return $out;
    }

    /** A GitHub token within Preflight::TOKEN_WARN_DAYS of its expiry: once per token and expiry date (#200 move 162). */
    public static function tokenExpiry(PDO $pdo, string $name, string $repo, string $expires): string
    {
        $t = strtotime($expires); if ($t === false || !preg_match('/^[A-Z0-9_]{3,60}$/', $name)) return '';
        $day = gmdate('Y-m-d', $t); $left = (int) floor(($t - time()) / 86400);
        $body = $name . ' (it reads ' . $repo . ') expires on ' . gmdate('M j, Y', $t) . ($left >= 0 ? ', in ' . $left . ' day' . ($left === 1 ? '' : 's') : ': it has expired') . ".

"
            . "Make a new fine-grained token with the same repository and permissions, and put it in .env as " . $name . " (one line; the old line removed).

The site checks it again by itself within 15 minutes of the .env change; its line is on Pre-flight:
"
            . 'https://traversence.com/admin/config/preflight#pf-svc-github';
        $body = self::withButton($body, 'Open the token page', 'https://github.com/settings/personal-access-tokens');
        return self::once($pdo, 'token:' . $name . ':' . $day, 'founder.message', ['thread' => 'token:' . $name, 'url' => '/admin/config/preflight#pf-svc-github'],
            ['title' => 'Renew GitHub token ' . $name . ' before ' . gmdate('M j, Y', $t), 'body' => $body]) ? 'Emailed the Founder: ' . $name . ' expires ' . $day . '.' : '';
    }

    /** The job: today's batch and the session manager's messages (decisions are sent as they're reached, by sendBrief). $fresh: main's batch.json read now, not the copy kept 10 minutes. */
    public static function tick(PDO $pdo, bool $fresh = false): array
    {
        require_once __DIR__ . '/Staging.php'; if (Staging::here()) return [];
        require_once __DIR__ . '/ControlGauges.php';
        $cfg = ControlGauges::config($pdo, true);
        require_once __DIR__ . '/DocsRepo.php';
        self::$failed = [];
        $json = $fresh ? DocsRepo::now('releases/batch.json') : DocsRepo::raw('releases/batch.json');
        $lines = array_merge([self::batch($pdo, $cfg)], self::messages($pdo, $cfg, $json));
        return array_values(array_filter(array_merge($lines, self::report($pdo))));
    }

    /** The push of a merged releases/batch.json (/api/founder-pull.php): the same sending, from main as it is this moment. */
    public static function onPush(PDO $pdo): array
    {
        return self::tick($pdo, true);
    }

    /**
     * Each send that failed this run, as a ticket event with its next step (0184 §5's note, R26; Jason 2026-12-18: any failure is a ticket,
     * not a log line): a thread line and an escalation on this work's own ticket (until r5e's one failure call is live, then that), else
     * SupportIntake::noGo's line. Once per message and UTC day, so the 10-minute job does not escalate again and again.
     */
    public static function report(PDO $pdo): array
    {
        $out = [];
        foreach (self::$failed as $k => $why) {
            $day = 'failed:' . mb_substr($k, 0, 90) . ':' . gmdate('Y-m-d');
            if (self::sent($pdo, $day)) continue;
            $next = 'open Control > Comms > Sent and Notify settings for the Founder (founder.* kinds, email and push on), then merge the message again under a new id; the 10-minute job tries the same message again by itself';
            $what = 'FounderMail could not send "' . $k . '" to the Founder: ' . $why;
            $done = self::ticketEvent($pdo, $what, $next);
            self::ensure($pdo);
            try { $pdo->prepare('INSERT IGNORE INTO founder_mail_sent (k, at, users) VALUES (?, UTC_TIMESTAMP(), ?)')->execute([$day, '']); } catch (Throwable $x) { error_log('FounderMail report: ' . $x->getMessage()); }
            $out[] = 'Failed (' . $done . '): ' . $what . '. Next step: ' . $next . '.';
        }
        self::$failed = [];
        return $out;
    }

    /** Records one failure on a ticket; returns where ('ticket event', or 'control log only: no ticket found'). Never throws. */
    private static function ticketEvent(PDO $pdo, string $what, string $next): string
    {
        try {
            require_once __DIR__ . '/SupportIntake.php';
            require_once __DIR__ . '/SupportQueue.php'; SupportQueue::ensure($pdo);
            $st = $pdo->prepare('SELECT id FROM support_tickets WHERE legacy_task_id = ? LIMIT 1'); $st->execute([self::WORK_TICKET]); $id = (int) $st->fetchColumn();
            if ($id > 0) {
                SupportQueue::line($pdo, $id, 'action', 'FounderMail', $what . '. Next step: ' . $next . '.');
                try { SupportQueue::escalate($pdo, $id, mb_substr($what, 0, 300), 'FounderMail'); } catch (Throwable $x) { /* already escalated or closed: the line above is the event */ }
                return 'ticket event on ticket ' . $id;
            }
            SupportIntake::noGo($pdo, $what, $next, 'the Project Manager (session manager)');
            return 'control log only: no ticket found';
        } catch (Throwable $x) { error_log('FounderMail ticketEvent: ' . $x->getMessage()); return 'not recorded: ' . mb_substr($x->getMessage(), 0, 80); }
    }
}
