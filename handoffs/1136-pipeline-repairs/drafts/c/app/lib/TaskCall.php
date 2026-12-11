<?php
// app/lib/TaskCall.php — the Project Manager calls a session for one task (decisions/0182 §2 and Settled 4; release 2, queue
// move 923). A Work ticket that is Ready to run and has a fetched batch answer on its record (batch.py fetch's "result": "Batch
// <id> ended …") gets a task call at once, on the event (R38): TeamRunner::route() picks code → batch → a session task, and a
// session task is apply, verify, collect, scope or approve (#628 R3, Jason's ruling 3 of 2026-12-10, move 1990: agents process any
// ticket under their role). The Task Brief is built here in code ($0), in §2.2's fixed format. The PM sends
// a repository_dispatch 'pm-task' with it (AuditClock::askGitHub, the same request as AuditClock::dispatch), and records the call
// on the ticket. The ticket's session column names the call while it runs ("PM task call (<call>)"), so the ticket is never
// called twice at once.
// .github/workflows/pm-task.yml runs claude-code-action on the Max token and posts its outcome back as a queue record ("outcome":
// "Task call <call>: done|timeout|refused|failed · …"). Outcomes are handled as follows:
//   - done: the call is cleared. ReleaseWatch and the before-and-after check judge the release, and the PM moves the ticket.
//   - timeout, refused or failed: an incident (rule 0182) plus the PM's help request. It is never retried in a loop: an answer
//     to the help request lets the PM make one fresh call.
//   - two failed calls on one ticket: the help request goes to the escalation flow (0180's note of 2026-12-02), and the PM calls
//     no more sessions on that ticket until a session resolves it.
//   - counted (CEO Tier 4 ruling G3, #628 move 2088): only the ticket's own apply and verify calls' failures since its last session
//     resolution (resolvedAt: a session's "Escalation done: …" result, or an answer to a failure's help request); a collect call's
//     stay apart (collectFailures), and a failure typed as the machinery's (MACHINERY) never counts. A resolution answers the help
//     requests, and the ticket's next call (verify at Implementation or Confirmation, else apply) starts at once (resume, R38).
// The Planning gate's steps (#628 R3, help plan G2): a 'scope' call is the Project Manager's: it fills the gate's goal, Done when and
// decisions from the ticket's words and the decisions they cite, after the ADR manager's check (R3, R20), or raises one precise question;
// the owner is the PM's single-owner lock (QueueDispatch::gateRun, Jason 2026-12-03). An 'approve' call is the tier's role (Tier 3 the
// lane manager, Tier 4 the executive over it; PmCommand::approverFor) and records "<role> Tier N review: pass|changes|tier 5 — …";
// a pass is the approval (PmCommand::approve), changes a help request, tier 5 the Founder's Decision Brief (PmCommand::ask, through the
// CEO). Both start on the ticket's hold (onHeld, from the drain and every dispatch) and on the stall step (forStall); their failures
// are counted per kind since the last resolution and go help request → escalation as the others'. Neither moves money (R29).
// A call that ends on its one precise question (scope, collect: help plan G17, #628) ends "asked": neither a failure nor a help request;
// the question is the next step, for the role it names, and the next call of its kind waits for its answer. An apply whose draft went
// stale at apply ends "stale" and is redrafted (DraftCheck::onStaleApply, #504; help plan G15); a verify whose live read couldn't reach
// the site is the machinery's ('site-unreachable'): called again, not counted, up to MAX_FAILS. A ticket the Team holds for the
// Founder (front:<id>) gets no build call (fenced(); help plan G20). Otherwise an apply may change any file (Jason's ruling, #1014
// move 6005, pipeline A7): what its release changes on visitor-facing pages is reviewed on staging (Releases::agentGate).
// The design gate's steps (#628 R4, help plan G4; DesignGate, decisions/0180 §8 and its note of 2026-12-03, R7): a 'mockup' call is the
// UI/UX designer's (27): it draws the change in the site's CSS and components from Done when, renders it at 1280 and 390
// (tools/pm-task/mockup_shot.mjs), commits the files under design/mockups/<id>/ and records them (queue.py design <id> mockup), or asks
// one precise question. A 'design-review' call reviews that mockup as each named specialist who hasn't yet (queue.py design <id> review
// --role <slug> --verdict pass|changes); the PM's approval then follows by rule (DesignGate::autoApprove). Both start on the ticket's hold
// (onHeld) once its scope is filled (the mockup is drawn from Done when), once per change of its design records a day; a "changes"
// verdict starts the next mockup, at most Thresholds design_rounds_max rounds before a help request. Failures count per kind as above.
// A tools-only ticket (#1136; decisions/0182 §2.1–2.2, note of 2026-12-11; pipeline map S14, order 4): its plan names repository tooling
// (tools/…, .github/…) and no site file. Its apply call changes those files in this repository on its own branch (pm-task-<call>) and sends
// no release; the job lands the branch on main (tools/pm-task/land.py) and its outcome says "landed on main with no site release
// (<commit>)". landed() then asks GitHub itself whether main holds that commit and, when it does, records "Landed on main: <commit>" on
// the ticket as the Project Manager's: the ticket's evidence (GaugeTasks::advance moves it to Confirmation and starts its verify call).
// A commit not in main doesn't count (a failure, the normal way); GitHub not answering is asked again at the 5-minute backstop.
// A task call never moves stages (R0; GaugeTasks::fromGit refuses it). No AI is called here; the call itself runs inside the
// Claude Max limits (0182 Settled 2).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ControlLog.php';
require_once __DIR__ . '/GaugeTasks.php';
require_once __DIR__ . '/QueueDispatch.php';
require_once __DIR__ . '/TeamRunner.php';

final class TaskCall
{
    public const EVENT = 'pm-task';
    /** A task call's name on its records and in the ticket's session column. */
    public const AS_PREFIX = 'PM task call (';
    /** Off only by the switch (System Configuration → Switches); it runs unless turned off or killed, as audit_clock does. */
    public const SWITCH = 'pm_task_calls';
    /** The rule a failed call's incident is filed under (QueueDispatch::incident takes a decision's number). */
    public const RULE = '0182';
    /** Two failed calls on one ticket send it to the escalation flow (0182 §2.4). */
    public const MAX_FAILS = 2;
    /** A session's result that clears an escalation: "Escalation done: <what it cleared>" (CEO Tier 4 ruling G3, #628 move 2088). */
    public const DONE = 'Escalation done';
    /** Corrections types that are the machinery's, not the ticket's (Corrections::ETYPES): a failure typed so is not counted. */
    public const MACHINERY = ['apply-send-blocked', 'mirror-unreadable', 'site-unreachable', 'live-read-empty'];
    /** outcome.py's words for an apply whose zip never reached main (truth(); land.py's check): the release move doesn't count (help plan G24). */
    public const NOT_ON_MAIN = '/(\S+\.zip) is not in releases\/inbox on main|named no zip on the ticket/';
    /** Who fixes a broken live-read reader (help plan G25): the Release & QA Engineering Lead's lane, as ReleaseWatch's tickets. */
    public const READER_OWNER = 'Release & QA Engineering Lead';
    /** The call kinds whose result may be one precise question (help plan G17): ending on it is "asked", never a failure. */
    public const ASK_KINDS = ['scope', 'collect', 'mockup'];   // #628 R4: a mockup call's question (what to draw, or that no page changes) too
    public const BRIEF_MAX = 12000;
    /**
     * The limits per task kind: [max turns, minutes, dollars, what it does]. 0182 §2.2 says "set per task kind" without
     * figures. The dollars follow R6's "about $10 an hour per session" over the minutes.
     */
    public const KINDS = [
        'apply' => [40, 45, 7.50, 'Apply the fetched batch answer onto the live mirror, run its tests, and send it with send.py'],
        'verify' => [15, 15, 2.50, 'Check the live result after Live and report what you saw; change nothing'],
        'collect' => [20, 20, 3.50, 'Name the site files the ticket touches and write its short build brief (queue.py plan), from the live mirror; draft no code'],
        'scope' => [25, 20, 3.50, 'Fill the ticket\'s Planning gate (its goal, Done when and the decisions it rests on) from its words and the decisions they cite, after the ADR manager\'s check; invent nothing: what is not set is one precise question'],
        'approve' => [20, 20, 3.50, 'Give the ticket\'s tier review as the role named below, within that role\'s authority, with the Prior Ruling Check, and record the verdict: pass, changes or tier 5'],
        'mockup' => [30, 25, 4.50, 'Draw the ticket\'s change as the UI/UX designer (27): a mockup in the site\'s CSS and components, from its Done when, rendered at 1280 and 390 and recorded on the ticket; or one precise question'],
        'design-review' => [20, 15, 3.00, 'Review the ticket\'s mockup as each named specialist below, within that role\'s check, and record each verdict: pass or changes (with the changes)'],
    ];
    /** The Planning gate's call kinds (#628 R3): their failures are counted per kind, apart from apply and verify (as collect's). */
    public const GATE_KINDS = ['scope', 'approve', 'mockup', 'design-review'];
    /** The design gate's call kinds (#628 R4): started once per change of the ticket's design records a day, not once a day. */
    public const DESIGN_KINDS = ['mockup', 'design-review'];
    /** Mockup rounds a ticket may take before its "changes" go to a help request: Thresholds design_rounds_max (its default here). */
    public const DESIGN_ROUNDS = 3;
    /** The gate calls' former running ceiling (gate_calls_running_max, removed by Jason's ruling of 2026-12-11, #1014 move 5014): no caller. */
    public const GATE_RUNNING = 3;
    /** An approve call's verdict record: "<role> Tier <3|4> review: pass|changes|tier 5 — <why>" (#628 R3). */
    public const VERDICT = '/^(.{2,160}?) Tier ([34]) review: (pass|changes|tier 5)\b\s*(?:[\x{2014}\x{2013}:-]+\s*)?(.*)$/isu';
    /**
     * The rules a brief carries, only these: [id, words, source, kinds ('*' all)]. Release 4 replaces this list with
     * rules.json, scoped (0182 §3).
     */
    public const RULES = [
        ['R0', 'You never move the ticket\'s stage, take it, give it back, set its lane, park it or withdraw it: the Project Manager moves it on evidence (tests, Live, byte-check). The site refuses such a move from a task call.', 'decisions/0182 §2.5; the 2026-12-03 ruling that machinery sessions never lane or route', ['*']],
        ['0182 §2.2', 'Touch only the paths in your scope.', 'decisions/0182 §2.2', ['*']],
        ['0182 §2.4', 'A timeout, refusal or failed check is recorded and ends the call, never a retry loop: the Project Manager raises the help request.', 'decisions/0182 §2.4', ['*']],
        ['0182 §2.1', 'Drafting is never a session task: apply the fetched answer as written. Where it is wrong or incomplete, record a question and end with RESULT: fail.', 'decisions/0182 §2.1', ['apply']],
        ['R11', 'Migration rule: a migration has no DELIMITER, guards each ALTER through information_schema, and is safe to run twice.', 'CLAUDE.md R11', ['apply']],
        ['R29', 'Real money is a person\'s check: nothing you do charges, refunds or pays out.', 'CLAUDE.md R29; decisions/0180 §4.1', ['*']],
        ['0164', 'Public data and repository files only: never a member\'s or owner\'s private data in a prompt.', 'decisions/0164', ['collect', 'scope', 'approve', 'mockup', 'design-review']],
        ['R3/R20', 'The ADR manager\'s check first: git grep this repository\'s decisions/, faq.md and the live mirror for what the ticket\'s words name, and cite what is set (file and section). Never invent a goal, a Done when, a decision or a verdict: what is not set is said as a question.', 'CLAUDE.md R3, R3a, R20', ['scope', 'approve']],
        ['0180 §8', 'Design before build: the mockup is drawn from the ticket\'s Done when in the brand\'s CSS and the site\'s components (design/css-theme-brand.md, the live mirror\'s css/), at 1280 and 390; it shows every state the change has (empty, failure, recovery), and only what the ticket changes.', 'decisions/0180 §8 and its note of 2026-12-03; DesignGate; CLAUDE.md R7, R17', ['mockup', 'design-review']],
        ['R17/R23/R24', 'The page standards a mockup keeps and a review checks: below 768px cards edge to edge, no sideways scroll at 390, brand SVG icons (never emoji), no breadcrumbs, filters as one dropdown; one button per task where it is shown; no browser dialogs.', 'CLAUDE.md R17, R23, R24; decisions/0058 §11', ['mockup', 'design-review']],
        ['0179/0180', 'Only within the role\'s authority: Tier 3 its lane manager, Tier 4 the executive over the lane (the CFO for money) with the Prior Ruling Check; a Founder ruling (Tier 5) is never given by a call: its verdict is "tier 5" and the CEO takes it to Jason as a Decision Brief.', 'decisions/0179; decisions/0180 §1, §4 and its note of 2026-12-02', ['approve']],
    ];
    /** Tests set this to stand in for GitHub: fn (string $event, array $payload): string ('' when asked). */
    public static $sender = null;
    /** Tests set this to stand in for releases/checkouts.json: fn (): ?array (the active claims, as Checkouts::now gives them). */
    public static $claims = null;

    public static function on(PDO $pdo): bool
    {
        try { require_once __DIR__ . '/Switches.php'; if (!Switches::ready($pdo)) return true; $s = Switches::all($pdo)[self::SWITCH] ?? null; return !$s || (!$s['killed'] && $s['state'] !== 'off'); }
        catch (Throwable $x) { return true; }
    }

    /** A Ready to run ticket: an apply call when its fetched answer allows. Returns '' when a call started, else why not. */
    public static function onReady(PDO $pdo, array $r): string
    {
        if (!QueueDispatch::ready($r)) return 'not Ready to run';
        if (!self::on($pdo)) return 'task calls are switched off';
        return self::start($pdo, (int) $r['id'], 'apply');
    }

    /** Every record on a ticket passes here (QueueDispatch::record): a call's outcome, a fetched answer, an answered help request. */
    public static function onRecord(PDO $pdo, int $id, string $session, string $kind, string $body): void
    {
        // A7 (#1014 move 6005): a review of an agent's held release decides it at once (R38): publish, back to the agent, or wait
        if ($kind === 'decision' && preg_match('/^(?:Design|Tier 4) review of release #(\d+):/', ltrim($body), $rm)) { try { require_once __DIR__ . '/Releases.php'; Releases::agentReviewed($pdo, (int) $rm[1]); } catch (Throwable $x) { error_log('agent review #' . $rm[1] . ': ' . $x->getMessage()); } }
        if (str_starts_with($session, self::AS_PREFIX)) { if ($kind === 'outcome') self::outcome($pdo, $id, $session, $body); elseif ($kind === 'decision') self::verdict($pdo, $id, $session, $body); return; }
        // a session's resolution (#628 R2): its "Escalation done" result answers the open help requests, and the ticket's next call starts now
        if ($kind === 'result' && str_starts_with(ltrim($body), self::DONE)) {
            if (!self::isSession($session)) return;
            $pdo->prepare("UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request%'")->execute([$id]);
            self::resume($pdo, $id); return;
        }
        if ($kind === 'answer') { $t = GaugeTasks::task($pdo, $id); if ($t && in_array((string) ($t['stage'] ?? ''), ['implementation', 'confirmation'], true)) { self::resume($pdo, $id); return; } }
        if ($kind === 'decision') { require_once __DIR__ . '/DraftCheck.php'; DraftCheck::reviewed($pdo, $id, $body); if (!DraftCheck::startsApply($kind, $body)) return; }   // a draft's pass, or the CEO role's approval (#604)
        elseif ($kind === 'result' && !preg_match('/^Batch \S+ ended/', ltrim($body))) return;
        elseif (!in_array($kind, ['result', 'answer'], true)) return;
        $t = GaugeTasks::task($pdo, $id); if (!$t) return;
        $w = self::onReady($pdo, $t);
        // an approval that didn't start the apply says why on the ticket, so the wait is never silent (R26; CEO, 2026-12-10: #367's approval sat unexplained)
        if ($w !== '' && $kind === 'decision' && preg_match('/^' . preg_quote(DraftCheck::REVIEW, '/') . 'approved\b/', ltrim($body)))
            QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Apply call not started: ' . mb_substr($w, 0, 400), 'project-manager');
    }

    /**
     * A ticket's release went Live (GaugeTasks::advance: Implementation → Confirmation): its verify call starts at once (#628 item 1, R38),
     * when it has steps to confirm and task calls are on. A ticket a session holds is that session's to check. '' when a call started,
     * else why not; a refusal is said on the ticket, once a day, so the wait is never silent.
     */
    public static function onLive(PDO $pdo, int $id): string
    {
        try {
            if (!self::on($pdo)) return 'task calls are switched off';
            $t = GaugeTasks::task($pdo, $id); if (!$t) return 'No ticket #' . $id . '.';
            if (trim((string) ($t['session'] ?? '')) !== '') return 'a session has it: the session checks its own';
            $open = count(array_filter(GaugeTasks::steps($pdo, $id), fn ($s) => $s['done_at'] === null));
            // a ticket with no steps is confirmed against its Done when (CEO, 2026-12-10: #367 reached Confirmation with Done when and no steps,
            // and no verify call came; its Done when is what the call checks, TaskCall::briefFrom's "Done when" line)
            if ($open === 0 && trim((string) ($t['done_when'] ?? '')) === '') return 'no step or Done when to confirm';
            $w = self::start($pdo, $id, 'verify');
            if ($w !== '') {
                $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND at >= ? AND body LIKE 'Verify call not started%'"); $st->execute([$id, gmdate('Y-m-d') . ' 00:00:00']);
                if ((int) $st->fetchColumn() === 0) QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Verify call not started: ' . mb_substr($w, 0, 400), 'project-manager');
            }
            return $w;
        } catch (Throwable $x) { error_log('verify on live #' . $id . ': ' . $x->getMessage()); return 'error: ' . $x->getMessage(); }
    }

    /**
     * The stall step's session ask (TeamRunner::askHelp; Help plan G1, #628): the call that fits the ticket's stage, never a verify by
     * default. Pure: [kind, why]; kind '' when no call fits. Implementation or Confirmation: verify. Building with a fetched batch
     * answer: apply. Planning whose gate misses its goal, Done when or decision ($gate 'scope'): scope (#628 R3, help plan G2). Planning
     * or Building with the plan step's open "Draft needs" ask: collect. Planning held for its tier's review ($gate 'approve'): approve.
     * A gate's owner is the PM's lock (the dispatch) and its design its own step (help plan G4): no call here.
     */
    public static function stallKind(string $stage, bool $hasAnswer, bool $needsPlan, string $gate = ''): array
    {
        if (in_array($stage, ['implementation', 'confirmation'], true)) return ['verify', ''];
        if ($stage === 'building' && $hasAnswer) return ['apply', ''];
        if ($stage === 'planning' && $gate === 'scope') return ['scope', ''];
        if ($needsPlan && in_array($stage, ['planning', 'building'], true)) return ['collect', ''];
        if ($stage === 'planning' && in_array($gate, ['mockup', 'design-review', 'approve'], true)) return [$gate, ''];
        return ['', 'no task call fits: it is ' . ($stage !== '' ? 'in ' . $stage : 'at no stage') . ($stage === 'building' ? ' with no fetched batch answer to apply' : '')
            . ' and has no open "Draft needs" plan ask' . ($stage === 'planning' ? ', its gate\'s goal, Done when and decision are written and no tier review holds it' : '')
            . ($stage === 'planning' ? ', and its design gate asks no mockup or review' : '') . '; a verify call is only for a Live ticket (#369)'];
    }

    /**
     * Pure: the gate call a Planning ticket's state asks for (#628 R3): 'scope' while its gate misses a goal, Done when or a decision
     * ($miss: GaugeTasks::gate's words); else 'approve' while a tier review holds it ($holds: QueueDispatch::scope's words: "Tier 3: …",
     * "Tier 4 review: …", "Its words suggest …"); else ''. A Founder ruling (Tier 5) and real money are never a call's (R29, 0180 §4.1).
     */
    public static function gateKindOf(array $miss, array $holds): string
    {
        foreach ($miss as $m) if (in_array($m, ['a goal', 'Done when'], true) || str_starts_with((string) $m, 'a decision attached')) return 'scope';
        // #628 R4: then its design (DesignGate::state's words): a mockup to draw or redraw, else the named specialists' reviews of it
        foreach ($miss as $m) if (str_starts_with((string) $m, 'a mockup at 1280 and 390') || str_starts_with((string) $m, 'a new mockup with the changes')) return 'mockup';
        foreach ($miss as $m) if (str_starts_with((string) $m, 'a design review from the ')) return 'design-review';
        foreach ($holds as $h) if (preg_match('/^(Tier 3:|Tier 4 review:|Its words suggest )/', (string) $h)) return 'approve';
        return '';
    }

    /** The gate call ticket $r asks for now ('scope', 'approve' or ''), from its gate and its holds; '' off Planning or for another ticket kind. */
    public static function gateKind(PDO $pdo, array $r, ?array $holds = null): string
    {
        if ((((string) ($r['ticket'] ?? 'work')) ?: 'work') !== 'work' || (string) ($r['stage'] ?? '') !== 'planning') return '';
        $miss = GaugeTasks::gate($pdo, $r);
        if ($holds === null) { $holds = []; if (self::gateKindOf($miss, []) === '') { try { $holds = QueueDispatch::scope($pdo, $r, trim((string) ($r['owner'] ?? '')) === '' ? QueueDispatch::pm($pdo) : ''); } catch (Throwable $x) { $holds = []; } } }
        return self::gateKindOf($miss, $holds);
    }

    /** The tier and role an approve call reviews as: [tier, role]. Money (its flag or its words) is the CFO's (0180 §4.1). */
    public static function reviewer(PDO $pdo, array $r): array
    {
        require_once __DIR__ . '/PmCommand.php';
        $tier = max(3, min(4, PmCommand::tierOf($pdo, $r))); if ((string) ($r['flag'] ?? '') !== '') $tier = 4;
        if ((string) ($r['flag'] ?? '') === 'money') return [4, 'the Chief Financial Officer (Tier 4 for money, decisions/0180 §4.1)'];
        return [$tier, PmCommand::approverFor($pdo, $r, $tier)];
    }

    /**
     * The ticket's hold was written (QueueDispatch::gateRun: the drain and every dispatch): its gate call starts on that event (R38) when
     * one fits, once a day per kind (no running ceiling: gate_calls_running_max was removed, Jason 2026-12-11, #1014 move 5014; the week's
     * usage stop is at start()). '' when a call started, else why not;
     * nothing is written on the ticket for a wait (the next event or drain tries again).
     */
    public static function onHeld(PDO $pdo, array $r, array $holds): string
    {
        try {
            if (!self::on($pdo)) return 'task calls are switched off';
            if (trim((string) ($r['session'] ?? '')) !== '') return 'a session or call has it';
            $kind = self::gateKind($pdo, $r, $holds); if ($kind === '') return 'no gate call fits';
            $id = (int) $r['id'];
            // a design call: once per change of its design records a day (a review's "changes" asks the next mockup at once, R38); else once a day
            $since = gmdate('Y-m-d') . ' 00:00:00'; $op = '>=';
            if (in_array($kind, self::DESIGN_KINDS, true)) { if (($w = self::roundsLeft($pdo, $r, $kind)) !== '') return $w; $d = self::designSince($pdo, $id); if ($d >= $since) { $since = $d; $op = '>'; } }
            $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND at $op ? AND body LIKE ?"); $st->execute([$id, $since, 'Called a task session (' . $kind . ',%']);
            if ((int) $st->fetchColumn() > 0) return 'its ' . $kind . ' call for today was made' . (in_array($kind, self::DESIGN_KINDS, true) ? ' since its design last changed' : '');
            return self::start($pdo, $id, $kind);
        } catch (Throwable $x) { error_log('gate call #' . (int) ($r['id'] ?? 0) . ': ' . $x->getMessage()); return 'error: ' . $x->getMessage(); }
    }

    /** Gate calls running now: started within their time limit with no "Task call <call>: …" outcome yet (as DraftCheck::askCollect counts collects). */
    public static function gateRunning(PDO $pdo): int
    {
        $n = 0;
        foreach (self::GATE_KINDS as $k) {
            $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions c WHERE c.kind = 'decision' AND c.at >= UTC_TIMESTAMP() - INTERVAL " . (int) self::KINDS[$k][1] . " MINUTE AND c.body LIKE ?
                AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions o WHERE o.task_id = c.task_id AND o.id > c.id AND o.body LIKE CONCAT('Task call ', SUBSTRING_INDEX(SUBSTRING_INDEX(c.body, ', call ', -1), ')', 1), ':%'))");
            $st->execute(['Called a task session (' . $k . ',%']); $n += (int) $st->fetchColumn();
        }
        return $n;
    }

    /** The gate calls' former running ceiling (removed, #1014 move 5014): nothing calls it now; kept, not dropped (R3). */
    public static function gateMax(PDO $pdo): int
    {
        try { require_once __DIR__ . '/Thresholds.php'; return (int) Thresholds::get($pdo, 'gate_calls_running_max'); } catch (Throwable $x) { return self::GATE_RUNNING; }
    }

    /** The moment ticket $id's design records last changed (a mockup, a review, a naming; not an "asked" row), '' when none. */
    public static function designSince(PDO $pdo, int $id): string
    {
        try { require_once __DIR__ . '/DesignGate.php'; DesignGate::ensure($pdo);
            $st = $pdo->prepare("SELECT MAX(at) FROM control_design_reviews WHERE task_id = ? AND kind <> 'asked'"); $st->execute([$id]); return (string) ($st->fetchColumn() ?: ''); }
        catch (Throwable $x) { return ''; }
    }

    /** Pure: '' while a mockup call may start, else why not: $rounds mockups already drawn, each sent back with changes, reach $max. */
    public static function roundsWord(string $kind, int $rounds, int $max): string
    {
        return $kind === 'mockup' && $rounds >= $max ? $rounds . ' mockups were sent back with changes (Thresholds design_rounds_max: ' . $max . '): a help request asks the Project Manager how to settle them' : '';
    }

    /**
     * '' while ticket $r's design call may start, else why not. A mockup call after $max rounds of changes raises one help request instead
     * (the escalation flow, decisions/0180's note of 2026-12-02): the rounds are a loop no further call settles.
     */
    public static function roundsLeft(PDO $pdo, array $r, string $kind): string
    {
        if ($kind !== 'mockup') return '';
        require_once __DIR__ . '/DesignGate.php'; $id = (int) $r['id'];
        $n = count(array_filter(DesignGate::records($pdo, $id), fn ($x) => $x['kind'] === 'mockup'));
        $max = self::DESIGN_ROUNDS; try { require_once __DIR__ . '/Thresholds.php'; $max = (int) Thresholds::get($pdo, 'design_rounds_max'); } catch (Throwable $x) {}
        $w = self::roundsWord($kind, $n, max(1, $max)); if ($w === '') return '';
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request: design rounds%'"); $st->execute([$id]);
        if ((int) $st->fetchColumn() === 0) QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'question', 'Help request: design rounds: ' . $w . ' (DesignGate; decisions/0180 §8). Answer here once settled (a mockup recorded, a reviewer unnamed with its reason, or the scope changed); the next mockup call starts then.', 'project-manager');
        return $w;
    }

    /** Start the call stallKind() picks for ticket $id. '' when one started, else why not. */
    public static function forStall(PDO $pdo, int $id): string
    {
        if (!self::on($pdo)) return 'task calls are switched off';
        $t = GaugeTasks::task($pdo, $id); if (!$t) return 'No ticket #' . $id . '.';
        require_once __DIR__ . '/DraftCheck.php';
        [$kind, $why] = self::stallKind((string) ($t['stage'] ?? ''), self::state($pdo, $id)['answer'] !== null, DraftCheck::openAsk($pdo, $id) !== '', self::gateKind($pdo, $t));
        if ($kind === '') return $why;
        if ($kind === 'collect') return DraftCheck::askCollect($pdo, $id);   // its day's cap and running ceiling (decisions/0182 Settled 2)
        return $kind === 'apply' ? self::onReady($pdo, $t) : self::start($pdo, $id, $kind);
    }

    /** Start one task call. '' when GitHub was asked and the call is recorded on the ticket, else why not. */
    public static function start(PDO $pdo, int $id, string $kind): string
    {
        if (!isset(self::KINDS[$kind])) return 'Not a task kind: ' . $kind . ' (' . implode(', ', array_keys(self::KINDS)) . ').';
        // the week's Claude usage stop (Jason, 2026-12-11, Tier 5, #1014 move 5014): at Thresholds claude_week_stop_pct no call starts until the
        // weekly reset; calls already running finish. Only a real signal stops (Jason, 2026-12-11): his own reading entered within 24 hours, or a
        // call's own weekly rate-limit status (UsageMeter::report); the estimate from recorded costs never does.
        try { require_once __DIR__ . '/UsageMeter.php'; if (($p = UsageMeter::pausedWhy($pdo)) !== '') return $p; } catch (Throwable $x) { error_log('usage stop: ' . $x->getMessage()); }
        QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo);
        $t = GaugeTasks::task($pdo, $id); if (!$t) return 'No ticket #' . $id . '.';
        $open = $t['cleared_at'] === null && $t['undone_at'] === null && trim((string) ($t['session'] ?? '')) === '';
        if ($kind === 'verify' && !in_array((string) ($t['stage'] ?? ''), ['implementation', 'confirmation'], true))
            return 'not built yet: it is in ' . ((string) ($t['stage'] ?? '') ?: 'no stage') . ', and a verify call is only for a Live ticket (Implementation or Confirmation), #369.';
        if (in_array($kind, self::GATE_KINDS, true) && ((string) ($t['stage'] ?? '') !== 'planning' || ((((string) ($t['ticket'] ?? 'work')) ?: 'work') !== 'work')))
            return 'a ' . $kind . ' call is only for a Work ticket at Planning: it is in ' . ((string) ($t['stage'] ?? '') ?: 'no stage') . '.';
        if (($f = self::fenced($pdo, $t, $kind)) !== '') return $f;   // help plan G20: the fence's ticket is the Founder's brief, not a call's
        if ($kind === 'apply') { require_once __DIR__ . '/DraftCheck.php'; if (($g = DraftCheck::applyGate($pdo, $id)) !== '') return $g; }   // a site draft: checked, then the CEO role's review (#604)
        $s = self::state($pdo, $id);
        $why = self::decide($s, $kind === 'apply' ? QueueDispatch::ready($t) : $open, TeamRunner::route('', false, $kind), $kind);
        if ($why !== '') return $why;
        // #628: an apply whose files another release holds would be refused at send (#22's call 22-261210081422: applied, tested, then send.py
        // refused, GaugeTasks.php held by queue-review-2). It starts once they're free: the drain offers a Ready ticket again (QueueDispatch::drain).
        if ($kind === 'apply' && ($held = self::held($id, self::scopeOf(self::planText($pdo, $t)), self::claims())) !== '') return $held;
        $call = $id . '-' . gmdate('ymdHis'); $as = self::AS_PREFIX . $call . ')';
        $u = $pdo->prepare("UPDATE control_gauge_tasks SET session = ?, session_at = UTC_TIMESTAMP() WHERE id = ? AND session = ''");
        $u->execute([$as, $id]); if ($u->rowCount() !== 1) return 'Taken meanwhile: another call or session has it.';
        $text = self::planText($pdo, $t);
        $ask = ''; if ($kind === 'collect') { require_once __DIR__ . '/DraftCheck.php'; $ask = DraftCheck::openAsk($pdo, $id); }   // the plan step (CEO move 1190)
        if ($kind === 'scope') $ask = implode(', ', array_values(array_filter(GaugeTasks::gate($pdo, $t), fn ($m) => self::gateKindOf([$m], []) === 'scope')))
            . "\n" . implode(', ', array_map(fn ($a) => (string) $a['adr'], GaugeTasks::adrs($pdo, $id)));   // what its gate misses; the decisions attached now
        if ($kind === 'approve') { [$tier, $role] = self::reviewer($pdo, $t); $ask = $tier . "\n" . $role . "\n" . (string) ($t['hold'] ?? ''); }
        if (in_array($kind, self::DESIGN_KINDS, true)) $ask = self::designAsk($pdo, $t, $kind);
        $brief = self::briefFrom($t, $kind, $s['answer'], self::scopeOf($text), $call, $as, $ask);
        $w = self::send($id, $kind, $call, $as, $brief);
        if ($w !== '') {
            $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?")->execute([$id, $as]);
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ': the Project Manager couldn\'t call a task session (' . $kind . '): ' . $w, QueueDispatch::pm($pdo));
            return $w;
        }
        [$turns, $mins, $usd] = self::KINDS[$kind];
        QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Called a task session (' . $kind . ', call ' . $call . '): repository_dispatch pm-task'
            . ($s['answer'] ? ' with batch ' . $s['answer']['batch'] . '\'s answer' : '') . ($kind === 'approve' ? ' as ' . explode("\n", $ask)[1] . ', Tier ' . explode("\n", $ask)[0] : '')
            . ($kind === 'mockup' ? ' as the UI/UX designer (27)' : '') . ($kind === 'design-review' ? ' as ' . self::designRoles($ask) : '') . '; limits ' . $turns . ' turns, ' . $mins . ' minutes, $' . number_format($usd, 2) . ' (decisions/0182 §2).', 'project-manager');
        return '';
    }

    /**
     * A design call's ask (#628 R4), lines: the pages its words name; the mockup to review (its ref) or the changes to draw; then one line
     * per role due: "<slug>|<name>|<what it checks>". From DesignGate::state and due(), so the call works from what the gate asks now.
     */
    public static function designAsk(PDO $pdo, array $t, string $kind): string
    {
        require_once __DIR__ . '/DesignGate.php';
        $s = DesignGate::state($pdo, $t); $pages = DesignGate::paths(DesignGate::words($t));
        $L = [$pages ? implode(' ', array_slice($pages, 0, 8)) : 'none named', (string) ($s['mockup']['ref'] ?? '')];
        if ($kind === 'mockup') { $ch = []; foreach ($s['reviews'] as $slug => $v) if ($v['verdict'] !== 'pass') $ch[] = DesignGate::ROLES[$slug][0] . ': ' . trim((string) $v['note']); $L[] = 'changes|' . implode(' · ', $ch); }
        else foreach ($s['named'] as $slug => $why) if (!isset($s['reviews'][$slug])) $L[] = $slug . '|' . DesignGate::ROLES[$slug][0] . '|' . DesignGate::ROLES[$slug][1] . ' (named: ' . $why . ')';
        return implode("\n", $L);
    }

    /** Pure: the role names a design-review ask lists, joined ("none" when it lists none). */
    public static function designRoles(string $ask): string
    {
        $n = []; foreach (array_slice(explode("\n", $ask), 2) as $l) { $p = explode('|', $l); if (count($p) >= 3) $n[] = $p[1]; }
        return $n ? implode(', ', $n) : 'none';
    }

    /** Whether $who is ticket $id's running design call of the kind that records design step $step (a mockup call: mockup; a review call: review). */
    public static function mayDesign(PDO $pdo, int $id, string $who, string $step): bool
    {
        if (!preg_match('/^PM task call \((\S+)\)$/', $who, $m)) return false;
        $want = ['mockup' => 'mockup', 'review' => 'design-review'][$step] ?? ''; if ($want === '') return false;
        $st = $pdo->prepare('SELECT session FROM control_gauge_tasks WHERE id = ?'); $st->execute([$id]);
        return (string) $st->fetchColumn() === $who && self::callKind($pdo, $id, $m[1]) === $want;
    }

    /**
     * Help plan G20: '' when ticket $t may get a $kind call, else why not, said on the ticket once a day. A ticket the Team holds for
     * the Founder (its front:<id> setting) gets no call but a verify of what is already live. Nothing else holds an apply here (Jason's
     * ruling, 2026-12-11, #1014 move 6005; pipeline A7): the "Backend only" fence refused every apply whose plan named a shared library
     * (#767, #1031, #1033 since #510), so it is replaced by effect-based review on staging (Releases::agentGate: a release that changes
     * a visitor-facing page holds for the Design reviewer's and its Tier 4 executive's reviews; Tier 5 territory still goes by tier).
     */
    public static function fenced(PDO $pdo, array $t, string $kind): string
    {
        $id = (int) $t['id']; $front = null;
        try { $st = $pdo->prepare('SELECT v FROM team_settings WHERE k = ?'); $st->execute(['front:' . $id]); $v = $st->fetchColumn(); $front = $v === false ? null : (string) $v; } catch (Throwable $x) { $front = null; }
        $why = self::fenceWhy($kind, $front);
        if ($why === '') return '';
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND at >= ? AND body LIKE 'Task call not started (the fence)%'"); $st->execute([$id, gmdate('Y-m-d') . ' 00:00:00']);
            if ((int) $st->fetchColumn() === 0) QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Task call not started (the fence): ' . mb_substr($why, 0, 600), 'project-manager');
        } catch (Throwable $x) { error_log('fence #' . $id . ': ' . $x->getMessage()); }
        return $why;
    }

    /**
     * Pure (help plan G20; A7): why a $kind call waits ($front: the Team's front:<id> reason or null), else ''. $brief is no longer
     * read (kept so older callers still run): "founder" from briefFor now means only that front:<id> hold.
     */
    public static function fenceWhy(string $kind, ?string $front, string $brief = ''): string
    {
        if ($front !== null && $kind !== 'verify') return 'fenced: the Team holds it for the Founder (' . mb_strimwidth(trim($front), 0, 300, '…') . '); its next step is the Founder\'s brief, not a ' . $kind . ' call (its front: setting, cleared on the Team page)';
        return '';
    }

    /** The words a ticket's plan is read from (its scope, its Brief, its steps), as its call's scope is made. */
    public static function planText(PDO $pdo, array $t): string
    {
        $text = implode("\n", [(string) ($t['in_scope'] ?? ''), (string) ($t['build_brief'] ?? '')]);
        try { foreach (GaugeTasks::steps($pdo, (int) $t['id']) as $st) $text .= "\n" . $st['see'] . ' ' . $st['do_what']; } catch (Throwable $x) {}
        return $text;
    }

    /** The active claims (Checkouts::now, releases/checkouts.json read fresh), or null when they couldn't be read (the seam tests replace). */
    public static function claims(): ?array
    {
        if (self::$claims !== null) return (self::$claims)();
        try { require_once __DIR__ . '/Checkouts.php'; $c = Checkouts::now(true); return $c['ok'] ? $c['claims'] : null; } catch (Throwable $x) { return null; }
    }

    /**
     * Pure: '' when no other work holds a path of the ticket's scope, else why the apply waits (Corrections 'apply-send-blocked'). A claim
     * for this ticket ("#<id> · …", its own earlier call's) doesn't hold it; claims that couldn't be read hold nothing (send.py still checks).
     */
    public static function held(int $id, array $paths, ?array $claims): string
    {
        if (!$paths || !$claims) return '';
        foreach ($claims as $c) {
            if (!in_array((string) ($c['path'] ?? ''), $paths, true) || str_starts_with((string) ($c['why'] ?? ''), '#' . $id . ' ')) continue;
            $by = trim((string) ($c['release'] ?? '')) !== '' ? 'release ' . $c['release'] : 'session ' . ($c['session'] ?? '?');
            return 'held: ' . $c['path'] . ' is claimed by ' . $by . (!empty($c['until']) ? ' until ' . gmdate('Y-m-d H:i', (int) $c['until']) . ' UTC' : '')
                . ' (releases/checkouts.json); the apply call starts once it is free, so send.py isn\'t refused (Corrections apply-send-blocked).';
        }
        return '';
    }

    /** Ask GitHub for the run (the seam tests replace). */
    public static function send(int $id, string $kind, string $call, string $as, string $brief): string
    {
        [$turns, $mins, $usd] = self::KINDS[$kind];
        // a verify call reads the live site in its job, read-only, as the test Executive (decisions/0182's note, Jason 2026-12-04): live-read.mjs
        // 'verify', the queue export with the Alarms, Scheduled tasks, Thresholds and Switches pages (#628: 'queue' alone showed #367's verify
        // no alarm or nightly run, and #744's no scheduler or Thresholds)
        $payload = ['ticket' => $id, 'kind' => $kind, 'read' => $kind === 'verify' ? 'verify' : (in_array($kind, self::DESIGN_KINDS, true) ? 'design' : ''), 'call' => $call, 'as' => $as, 'brief' => $brief, 'max_turns' => $turns, 'minutes' => $mins, 'max_usd' => $usd];
        if (self::$sender !== null) return (string) (self::$sender)(self::EVENT, $payload);
        require_once __DIR__ . '/AuditClock.php';
        return AuditClock::askGitHub(self::EVENT, $payload);
    }

    /** Whether to call, without the database: '' to call, else why not. */
    public static function decide(array $s, bool $ready, string $route, string $kind): string
    {
        if (!$ready) return 'not Ready to run (or a session is working it)';
        if ($route !== 'session') return 'routed to ' . $route . ', not a session task';
        // help plan G17: a call that ended on its question waits for its answer; the next call of the planning step starts once it is answered
        if ((in_array($kind, self::GATE_KINDS, true) || $kind === 'collect') && (int) ($s['asked'] ?? 0) > 0) return 'waiting on its open question: the role it names answers it, then the next call starts (help plan G17)';
        if (in_array($kind, self::GATE_KINDS, true)) {   // #628 R3: a gate call's failures are its own kind's, since the last resolution; a failure's help request holds it
            if ((int) ($s[$kind . '_fails'] ?? 0) >= self::MAX_FAILS) return 'escalated: ' . self::MAX_FAILS . ' ' . $kind . ' calls failed on it since its last resolution (decisions/0182 §2.4)';
            if ((int) $s['help'] > 0) return 'waiting on the Project Manager\'s help request';
            return '';
        }
        if ($kind === 'collect') {   // #628: a collect only reads and sets the plan; the PM's help requests and an apply's escalation are about other calls
            if ((int) ($s['collect_fails'] ?? 0) >= self::MAX_FAILS) return 'escalated: ' . self::MAX_FAILS . ' collect calls failed on it (decisions/0182 §2.4)';
            return '';
        }
        if ((int) $s['fails'] >= self::MAX_FAILS) return 'escalated: ' . self::MAX_FAILS . ' task calls failed on it (decisions/0182 §2.4)';
        if ((int) $s['help'] > 0) return 'waiting on the Project Manager\'s help request';
        if ($kind === 'apply') {
            if (!$s['answer']) return 'no fetched batch answer to apply';
            if ((int) $s['calls'] > (int) $s['fails_since']) return 'this batch answer already had its task call';
        }
        return '';
    }

    /** The ticket's call state: its latest fetched answer, calls and failures since it, all failures, open help requests. */
    public static function state(PDO $pdo, int $id): array
    {
        $q = function (string $sql, array $a) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($a); return $st; };
        $row = $q("SELECT id, body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'result' AND body LIKE 'Batch % ended%' ORDER BY id DESC LIMIT 1", [$id])->fetch(PDO::FETCH_ASSOC);
        $ans = $row ? self::parseAnswer((int) $row['id'], (string) $row['body']) : null; $since = $ans ? $ans['record'] : 0;
        return ['answer' => $ans,
            'calls' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'decision' AND body LIKE 'Called a task session%'", [$id, $since])->fetchColumn(),
            'fails_since' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'incident' AND rule = '" . self::RULE . "' AND who_ref LIKE 'PM task call (%'", [$id, $since])->fetchColumn(),
            'fails' => self::failures($pdo, $id),
            'collect_fails' => self::collectFailures($pdo, $id),
            'scope_fails' => self::kindFailures($pdo, $id, 'scope'),
            'approve_fails' => self::kindFailures($pdo, $id, 'approve'),
            'mockup_fails' => self::kindFailures($pdo, $id, 'mockup'),
            'design-review_fails' => self::kindFailures($pdo, $id, 'design-review'),
            // help plan G17: a scope, collect or mockup call's own question, still open (its "asked" result)
            'asked' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions a WHERE a.task_id = ? AND a.kind = 'question' AND a.answered_at IS NULL AND a.session LIKE 'PM task call (%' AND a.body NOT LIKE 'Help request%'
                AND EXISTS (SELECT 1 FROM control_ticket_sessions c WHERE c.task_id = a.task_id AND c.kind = 'decision' AND (c.body LIKE CONCAT('Called a task session (scope, call ', SUBSTRING(a.session, 15, CHAR_LENGTH(a.session) - 15), ')%')
                    OR c.body LIKE CONCAT('Called a task session (collect, call ', SUBSTRING(a.session, 15, CHAR_LENGTH(a.session) - 15), ')%')
                    OR c.body LIKE CONCAT('Called a task session (mockup, call ', SUBSTRING(a.session, 15, CHAR_LENGTH(a.session) - 15), ')%')))", [$id])->fetchColumn(),
            // only a failed call's help request (and its escalation) holds calls: the stall step's ask ("Help request (the Project Manager, from run
            // #…") never does (Help plan G1, #628: 70 tickets' own calls were held behind a refused verify that no role answers)
            'help' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request%' AND body NOT LIKE 'Help request (the Project Manager, from run%'", [$id])->fetchColumn()];
    }

    /** A session's name ("<role> (session_…)"), not a task call's, the system's or a person's (StepLedger's classes). */
    public static function isSession(string $who): bool
    {
        return !str_starts_with($who, self::AS_PREFIX) && str_contains($who, '(session_');
    }

    /** The record id of the ticket's last session resolution (0: none), from its help requests, answers and results. */
    public static function resolvedAt(PDO $pdo, int $id): int
    {
        $st = $pdo->prepare("SELECT id, kind, session, body FROM control_ticket_sessions WHERE task_id = ? AND ((kind = 'question' AND body LIKE 'Help request%') OR kind = 'answer' OR (kind = 'result' AND body LIKE ?)) ORDER BY id");
        $st->execute([$id, self::DONE . '%']);
        return self::resolution($st->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Pure: the last resolution among a ticket's records [id, kind, session, body] in order: a session's "Escalation done: …" result, or a
     * session's answer while a failure's help request ("Help request: task call …" or "Help request (escalation): …") was open.
     */
    public static function resolution(array $rows): int
    {
        $last = 0; $open = false;
        foreach ($rows as $r) {
            $body = ltrim((string) $r['body']);
            if ($r['kind'] === 'question') { if (preg_match('/^Help request(?:: task call | \(escalation\))/', $body)) $open = true; continue; }
            if (!self::isSession((string) $r['session'])) continue;
            if (($r['kind'] === 'result' && str_starts_with($body, self::DONE)) || ($r['kind'] === 'answer' && $open)) { $last = (int) $r['id']; $open = false; }
        }
        return $last;
    }

    /** After a resolution: the ticket's next call, verify at Implementation or Confirmation (onLive), else apply when Ready (onReady). */
    public static function resume(PDO $pdo, int $id): string
    {
        $t = GaugeTasks::task($pdo, $id); if (!$t) return 'No ticket #' . $id . '.';
        return in_array((string) ($t['stage'] ?? ''), ['implementation', 'confirmation'], true) ? self::onLive($pdo, $id) : self::onReady($pdo, $t);
    }

    public static function failures(PDO $pdo, int $id): int
    {
        // task calls' own incidents only (who_ref "PM task call (…"), as collectFailures(): rule 0182 is also the batch's (BatchRun, who_ref 'Batch
        // (site)'), and its outage incidents (#367: 2026-12-05 getaddrinfo, 2026-12-09 the answer-path bug) escalated a ticket no task call had failed.
        // CEO Tier 4 ruling G3 (#628 move 2088): only apply and verify calls, since the last session resolution, never a machinery-typed one.
        try { require_once __DIR__ . '/Corrections.php'; Corrections::ensure($pdo); } catch (Throwable $x) {}
        $call = "SUBSTRING(i.who_ref, 15, CHAR_LENGTH(i.who_ref) - 15)"; $mach = "'" . implode("', '", self::MACHINERY) . "'";
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions i WHERE i.task_id = ? AND i.id > ? AND i.kind = 'incident' AND i.rule = '" . self::RULE . "' AND i.who_ref LIKE 'PM task call (%'
            AND i.etype NOT IN ($mach)
            AND EXISTS (SELECT 1 FROM control_ticket_sessions c WHERE c.task_id = i.task_id AND c.kind = 'decision'
                AND (c.body LIKE CONCAT('Called a task session (apply, call ', $call, ')%') OR c.body LIKE CONCAT('Called a task session (verify, call ', $call, ')%')))
            AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions o WHERE o.task_id = i.task_id AND o.kind = 'outcome' AND o.etype IN ($mach) AND o.body LIKE CONCAT('Task call ', $call, ':%'))");
        $st->execute([$id, self::resolvedAt($pdo, $id)]);
        return (int) $st->fetchColumn();
    }

    /** Pure: the machinery's Corrections type a failed call's detail names (the live site unreachable, its files held by another release, the mirror unreadable), else ''. */
    public static function machinery(string $detail): string
    {
        if (preg_match('/\breader found no tickets\b|\blive-read-empty\b/i', $detail)) return 'live-read-empty';   // outcome.py MACHINERY_READER (help plan G25): the site answered, the reader broke
        if (preg_match('/\blive site could not be read\b|\blive site (?:couldn\'t|could not|can\'t|cannot) be (?:read|reached)\b/i', $detail)) return 'site-unreachable';   // outcome.py MACHINERY_SITE (PR #2180; help plan G15)
        if (preg_match('/\b(?:held|claimed) by (?:another )?(?:release|session)\b|send\.py refused[^.]{0,80}\b(?:claim|held)/i', $detail)) return 'apply-send-blocked';
        if (preg_match('/\b(?:live )?mirror\b[^.]{0,60}\b(?:unreadable|missing|not found|couldn\'t be read|could not be read|not checked out)/i', $detail)) return 'mirror-unreadable';
        return '';
    }

    /** Failed collect calls on a ticket: the 0182 incidents of the calls recorded as "Called a task session (collect, call <call>)". */
    public static function collectFailures(PDO $pdo, int $id): int
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions i WHERE i.task_id = ? AND i.kind = 'incident' AND i.rule = '" . self::RULE . "' AND i.who_ref LIKE 'PM task call (%'
            AND EXISTS (SELECT 1 FROM control_ticket_sessions c WHERE c.task_id = i.task_id AND c.kind = 'decision'
                AND c.body LIKE CONCAT('Called a task session (collect, call ', SUBSTRING(i.who_ref, 15, CHAR_LENGTH(i.who_ref) - 15), ')%'))
            AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions a WHERE a.task_id = i.task_id AND a.kind = 'question' AND a.session = i.who_ref AND a.body NOT LIKE 'Help request%')");   // help plan G17: a call that asked its question didn't fail
        $st->execute([$id]); return (int) $st->fetchColumn();
    }

    /** Failed calls of one gate kind on a ticket since its last session resolution, never a machinery-typed one (#628 R3, as failures()). */
    public static function kindFailures(PDO $pdo, int $id, string $kind): int
    {
        try { require_once __DIR__ . '/Corrections.php'; Corrections::ensure($pdo); } catch (Throwable $x) {}
        $call = "SUBSTRING(i.who_ref, 15, CHAR_LENGTH(i.who_ref) - 15)"; $mach = "'" . implode("', '", self::MACHINERY) . "'";
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions i WHERE i.task_id = ? AND i.id > ? AND i.kind = 'incident' AND i.rule = '" . self::RULE . "' AND i.who_ref LIKE 'PM task call (%'
            AND i.etype NOT IN ($mach)
            AND EXISTS (SELECT 1 FROM control_ticket_sessions c WHERE c.task_id = i.task_id AND c.kind = 'decision' AND c.body LIKE CONCAT('Called a task session (', ?, ', call ', $call, ')%'))
            AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions a WHERE a.task_id = i.task_id AND a.kind = 'question' AND a.session = i.who_ref AND a.body NOT LIKE 'Help request%')");   // help plan G17
        $st->execute([$id, self::resolvedAt($pdo, $id), $kind]); return (int) $st->fetchColumn();
    }

    /** The kind of call <call> on ticket $id, from its "Called a task session (<kind>, call <call>)" record ('' when none). */
    public static function callKind(PDO $pdo, int $id, string $call): string
    {
        $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ? ORDER BY id DESC LIMIT 1"); $st->execute([$id, 'Called a task session (%, call ' . $call . ')%']);
        return preg_match('/^Called a task session \(([\w-]+), call /', (string) $st->fetchColumn(), $m) ? $m[1] : '';
    }

    /** Whether $who is ticket $id's running scope call: only it may set the gate's goal, Done when and decisions (GaugeTasks::fromGit; R0). */
    public static function mayGate(PDO $pdo, int $id, string $who): bool
    {
        if (!preg_match('/^PM task call \((\S+)\)$/', $who, $m)) return false;
        $st = $pdo->prepare('SELECT session FROM control_gauge_tasks WHERE id = ?'); $st->execute([$id]);
        return (string) $st->fetchColumn() === $who && self::callKind($pdo, $id, $m[1]) === 'scope';
    }

    /** Pure: an approve call's verdict record: [role, tier, 'pass'|'changes'|'tier 5', why], or null. */
    public static function parseVerdict(string $body): ?array
    {
        return preg_match(self::VERDICT, trim($body), $m) ? [trim($m[1]), (int) $m[2], strtolower($m[3]), trim($m[4])] : null;
    }

    /**
     * A task call's decision record: when it is the running approve call's verdict, the PM acts on it at once (R38): pass → the approval
     * (PmCommand::approve; a words-only flag settled as not that territory); changes → a help request naming them; tier 5 → the Founder's
     * Decision Brief (PmCommand::ask, the ticket set Tier 5), which the CEO carries to Jason. Returns what it did ('' when not a verdict).
     */
    public static function verdict(PDO $pdo, int $id, string $session, string $body): string
    {
        $v = self::parseVerdict($body); if (!$v || !preg_match('/^PM task call \((\S+)\)$/', $session, $m) || self::callKind($pdo, $id, $m[1]) !== 'approve') return '';
        [$role, $tier, $says, $why] = $v; $pm = QueueDispatch::pm($pdo);
        $t = GaugeTasks::task($pdo, $id); if (!$t || (string) ($t['stage'] ?? '') !== 'planning') return 'not at Planning: nothing to approve';
        require_once __DIR__ . '/PmCommand.php';
        try {
            if ($says === 'pass') {
                if ((string) ($t['flag'] ?? '') !== '') GaugeTasks::settleFlag($pdo, $id, false, $session);
                $t = GaugeTasks::task($pdo, $id) ?? $t;
                return PmCommand::tierOf($pdo, $t) >= 3 ? PmCommand::approve($pdo, $id, $session, $role . ' Tier ' . $tier . ' review: pass' . ($why !== '' ? ' — ' . $why : '')) : 'pass: its flag checked; Tier 1–2, the Project Manager approves it itself';
            }
            if ($says === 'changes') {
                QueueDispatch::record($pdo, $id, $pm, 'question', 'Help request: ' . $role . '\'s Tier ' . $tier . ' review asks changes before Building: ' . mb_substr($why, 0, 1200) . ' Answer here once the plan is changed; the next approve call starts then (decisions/0182 §2.4).', 'project-manager');
                return 'changes asked';
            }
            $pdo->prepare('UPDATE control_gauge_tasks SET tier = 5 WHERE id = ?')->execute([$id]);
            return PmCommand::ask($pdo, GaugeTasks::task($pdo, $id) ?? $t, 5, 'its Tier ' . $tier . ' review (' . $role . ') found it needs a Founder ruling: ' . mb_substr($why, 0, 600) . ' The CEO brings it to Jason as a Decision Brief (CLAUDE.md R20).');
        } catch (Throwable $x) {
            QueueDispatch::record($pdo, $id, $pm, 'decision', 'Verdict not acted on (' . $role . ', Tier ' . $tier . ', ' . $says . '): ' . mb_substr($x->getMessage(), 0, 400), 'project-manager');
            return 'error: ' . $x->getMessage();
        }
    }

    /** batch.py fetch's result record: ['record', 'batch', 'files', 'summary'], or null. */
    public static function parseAnswer(int $rid, string $body): ?array
    {
        if (!preg_match('/^Batch (\S+) ended/', ltrim($body), $m)) return null;
        $files = [];
        if (preg_match('/^Output: (.*)$/m', $body, $o) && trim($o[1]) !== 'none.') foreach (explode(', ', rtrim(trim($o[1]), '.')) as $f) if (trim($f) !== '') $files[] = trim($f);
        return ['record' => $rid, 'batch' => $m[1], 'files' => $files, 'summary' => mb_substr(trim($body), 0, 600)];
    }

    /** The paths a ticket's plan names (its scope). */
    public static function scopeOf(string $text): array
    {
        preg_match_all('#(?<![\w/])((?:app|website|workers|trvgo|tools|releases|\.github)/[\w./-]+)#', $text, $m);
        return array_slice(array_values(array_unique(array_map(fn ($p) => rtrim($p, '.'), $m[1]))), 0, 40);
    }

    /**
     * The functions a plan names in its files (#628): checkout.py's notation `path::fn1,fn2` (commas, no spaces; a method by its name, or
     * Class::method), [path => [fn, …]] for the paths that name some, each name once. scopeOf() still gives the plain paths (the path
     * before "::"), so every caller of it is unchanged. DraftCheck carries a file too large to carry whole as these functions only.
     */
    public static function scopeFns(string $text): array
    {
        preg_match_all('#(?<![\w/])((?:app|website|workers|trvgo|tools|releases|\.github)/[\w./-]+)::((?:[A-Za-z_]\w*::)?[A-Za-z_]\w*(?:,(?:[A-Za-z_]\w*::)?[A-Za-z_]\w*)*)#', $text, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [, $p, $list]) {
            $p = rtrim($p, '.');
            foreach (explode(',', $list) as $fn) { $fn = substr((string) strrchr('::' . $fn, ':'), 1); if ($fn !== '' && !in_array($fn, $out[$p] ?? [], true)) $out[$p][] = $fn; }
        }
        return $out;
    }

    /** The Task Brief (0182 §2.2), in its fixed format. */
    public static function briefFrom(array $t, string $kind, ?array $answer, array $paths, string $call, string $as, string $ask = ''): string
    {
        [$turns, $mins, $usd, $does] = self::KINDS[$kind]; $id = (int) $t['id'];
        // #1136 (decisions/0182 §2.1–2.2, note of 2026-12-11): a plan that names repository tooling and no site file is applied in this
        // repository and landed on main by the job, with no site release
        require_once __DIR__ . '/DraftCheck.php'; $tools = $kind === 'apply' && DraftCheck::toolsOnly($paths);
        if ($tools) $does = 'Apply the fetched batch answer onto this repository\'s own tooling (tools/, .github/), run its tests, and commit it on the call\'s branch: the job lands it on main; a tools-only ticket has no site release and send.py is not used';
        $q = 'python3 tools/page-audit/queue.py record ' . $id; $by = ' --as "' . $as . '"';
        $or = fn ($v, $d) => trim((string) $v) !== '' ? trim((string) $v) : $d;
        $L = ['TASK BRIEF · decisions/0182 §2.2 · task #' . $id . ' · ' . $kind . ' · call ' . $call,
            'You are a task call, not a standing session: do this one task, record it on the ticket, and end. ' . $does . '.', '',
            '1. The ticket',
            '- Id: #' . $id . ' (' . trim((string) ($t['what'] ?? '')) . ')',
            '- Goal: ' . $or($t['goal'] ?? '', 'none written'),
            '- Done when: ' . $or($t['done_when'] ?? '', 'none written'), '',
            '2. Scope',
            '- Paths you may touch: ' . ($kind === 'mockup' ? 'design/mockups/' . $id . '/ in this repository only (the mockup\'s files); you read the live mirror (traverse-3way-sync/: sync-app/ = app/, sync-storage/ = website/, sync-trvgo/ = trvgo/) and change no site file' : '') . ($kind === 'mockup' ? '' : (in_array($kind, ['collect', 'scope', 'approve', 'design-review'], true) ? 'none: you read the live mirror (traverse-3way-sync/: sync-app/ = app/, sync-storage/ = website/, sync-trvgo/ = trvgo/) and this repository, and change no file' . ($paths ? '; its plan so far names ' . implode(', ', $paths) : '')
                : ($paths ? implode(', ', $paths) : 'none named in its plan: touch no file; record a question and end with RESULT: refused'))),
            '- The batch answer to apply: ' . ($answer ? 'batch ' . $answer['batch'] . ' (ticket record #' . $answer['record'] . '); its files: ' . ($answer['files'] ? implode(', ', $answer['files']) : 'none saved') : 'none (a ' . $kind . ' task)'), '',
            '3. The rules that apply (only these, each with its source)'];
        foreach (self::RULES as [$rid, $words, $src, $kinds]) if (in_array('*', $kinds, true) || in_array($kind, $kinds, true)) $L[] = '- ' . $rid . ': ' . $words . ' (source: ' . $src . ')';
        if ($kind === 'collect') {   // the plan step (CEO queue move 1190): the PM answers its own "Draft needs the Project Manager" ask
            $L[] = ''; $L[] = '3a. The plan step (what this collect call is for)';
            $L[] = '- The ask on the ticket: ' . ($ask !== '' ? mb_strimwidth(trim($ask), 0, 600, '…') : 'none open: record that and end with RESULT: refused');
            $L[] = '- Its words: ' . mb_strimwidth(trim((string) ($t['what'] ?? '')), 0, 1500, '…') . (trim((string) ($t['in_scope'] ?? '')) !== '' ? ' · Scope so far: ' . mb_strimwidth(trim((string) $t['in_scope']), 0, 800, '…') : '') . (trim((string) ($t['build_brief'] ?? '')) !== '' ? ' · Brief so far: ' . mb_strimwidth(trim((string) $t['build_brief']), 0, 800, '…') : '');
            $L[] = '- Read the live mirror (traverse-3way-sync/) for what the ticket\'s words name (git grep the classes, functions, tables and pages) and decide which files of the site the change touches: at most ' . (class_exists('DraftCheck') ? DraftCheck::lim('draft_max_files') : 12) . ' (Thresholds draft_max_files), each a file (not a folder), as app/…, website/… or trvgo/… paths (the site\'s paths, not the mirror\'s sync-… ones); a new file may be named; a ticket that fixes this repository\'s own tooling (the pipeline\'s runner, checks or workflows) and touches no site file names those files instead, as tools/… or .github/… paths only (decisions/0182 §2.1–2.2, note of 2026-12-11: its draft carries them from this repository and its apply lands on main with no site release; a .github/workflows/ file waits for a Tier 4 review of its draft); when the files together are too large for one draft (the ask says so), the large ones are named with the functions they change, as path::fn1,fn2.';
            $L[] = '- Write a short build brief (at most 12 lines): what changes in each file, by function, and how it is tested. Draft no code.';
            $L[] = '- The ticket\'s earlier drafts, when any, are in this repository at research/ai-results/site-draft-' . $id . '*/ (PLAN, FILES, CHANGES, QUESTIONS): read the newest one first.';
            $L[] = '- If the ask quotes a draft\'s questions, answer each one in the brief (decide it from the decisions and the live mirror; a question only Jason can answer goes in a question record instead). A draft for a ticket that touches the site changes only the site\'s files: tests under tools/ are written by the apply session, so never name a tools/ file beside a site file in the scope, and say in the brief which test the apply session adds (only a tools-only ticket\'s scope names tools/ or .github/ files). What the ticket can\'t settle in this release (another endpoint, a later part) is left out of the scope and said in the brief as a follow-up.';
            $L[] = '- If the ask says a file is too large to carry whole, name the functions it changes as path::fn1,fn2 (functions or methods, at most ~6 (the CEO\'s #628 brief, 2026-12-10), named as the file has them, commas without spaces; a new function goes beside a named one): the draft carries only those, with the file\'s first lines. When the change can\'t be said as named functions, record a question "Split the ticket: <how>" and end with RESULT: question — <it, in one line>.';
            $L[] = '- Record them on the ticket in one move: python3 tools/page-audit/queue.py plan ' . $id . $by . ' --scope "<path>, <path>" --brief "<the brief>". The site refuses a scope that names no file of the site and none of the repository\'s tooling; setting it answers the ask, and the Project Manager drafts it by batch on its next run.';
            $L[] = '- If the ticket\'s words are not enough to name the files, record one question (' . $q . ' question' . $by . ' --note "<exactly what is missing, and who decides it>"; when the ticket touches no site file and none of this repository\'s tooling, say so in it) instead and end with RESULT: question — <it, in one line>. The question is your result, not a failure: the role it names answers it, then the next call starts (help plan G17).';
        }
        if ($kind === 'scope') {   // the Planning gate's step (#628 R3, help plan G2): the PM fills it from what is set, or asks one precise question
            [$miss, $have] = array_pad(explode("\n", $ask, 2), 2, '');
            $L[] = ''; $L[] = '3a. The gate step (what this scope call is for)';
            $L[] = '- Its gate still needs: ' . (trim($miss) !== '' ? trim($miss) : 'nothing of the scope step: record that and end with RESULT: refused') . '. Decisions attached now: ' . (trim($have) !== '' ? trim($have) : 'none') . '.';
            $L[] = '- Its words: ' . mb_strimwidth(trim((string) ($t['what'] ?? '')), 0, 1500, '…') . (trim((string) ($t['why'] ?? '')) !== '' ? ' · Why: ' . mb_strimwidth(trim((string) $t['why']), 0, 800, '…') : '') . (trim((string) ($t['source'] ?? '')) !== '' ? ' · Source: ' . mb_strimwidth(trim((string) $t['source']), 0, 200, '…') : '') . (trim((string) ($t['in_scope'] ?? '')) !== '' ? ' · Scope so far: ' . mb_strimwidth(trim((string) $t['in_scope']), 0, 800, '…') : '');
            $L[] = '- First the ADR manager\'s check (R3, R20): git grep decisions/, faq.md, handoffs/ and the live mirror (traverse-3way-sync/) for what its words name; the ticket\'s own records are in releases/queue-moves.json (search "\"id\": ' . $id . '"). Cite what is set, by file and section.';
            $L[] = '- A goal: the Launch Checklist item, live harm, revenue goal or money it protects that it serves (R5; the goals are the tickets in the area:goals gauge, #750; decisions/0181 §2). Record it: python3 tools/page-audit/queue.py goal ' . $id . ' "<its goal, citing its source>"' . $by;
            $L[] = '- Done when: one or two lines a check can confirm on the live site or in its records, drawn from its words and its decisions. Record it: python3 tools/page-audit/queue.py done-when ' . $id . ' "<Done when>"' . $by;
            $L[] = '- The decisions it rests on, by number: python3 tools/page-audit/queue.py adr ' . $id . ' 0180,0182' . $by . ' (only decisions that exist in decisions/); when none applies, adr ' . $id . ' none, and say in your result record what you searched.';
            $L[] = '- Fill only what it is missing; never write over a goal or Done when already written. Where its words and the decisions can\'t settle a field, record one question naming exactly what is missing and who decides it (' . $q . ' question' . $by . ' --note "…"), fill the rest, and end with RESULT: question — <it, in one line>. The question is your result, not a failure: the role it names answers it, then the gate runs again (help plan G17). A proposal beyond what is set is said as "Suggest a change to <decision>: …", never applied.';
        }
        if ($kind === 'approve') {   // the tier's role call (#628 R3): its verdict on the ticket, within its authority
            [$tier, $role, $hold] = array_pad(explode("\n", $ask, 3), 3, '');
            $L[] = ''; $L[] = '3a. The review (what this approve call is for)';
            $L[] = '- You review as ' . ($role !== '' ? $role : 'its lane\'s approver') . ', Tier ' . ($tier !== '' ? $tier : '3') . '. What holds it: ' . (trim($hold) !== '' ? mb_strimwidth(trim($hold), 0, 600, '…') : 'its tier') . '.';
            $L[] = '- Its words: ' . mb_strimwidth(trim((string) ($t['what'] ?? '')), 0, 1200, '…') . ' · Done when: ' . $or($t['done_when'] ?? '', 'none') . (trim((string) ($t['in_scope'] ?? '')) !== '' ? ' · Scope: ' . mb_strimwidth(trim((string) $t['in_scope']), 0, 800, '…') : '') . (trim((string) ($t['build_brief'] ?? '')) !== '' ? ' · Brief: ' . mb_strimwidth(trim((string) $t['build_brief']), 0, 800, '…') : '');
            $L[] = '- The Prior Ruling Check: git grep decisions/ (and the decisions attached to it) for rulings on what it touches; its records are in releases/queue-moves.json (search "\"id\": ' . $id . '"). Cite each by file and section.';
            $L[] = '- Verdict, within the role\'s authority (decisions/0179, 0180 §1, §4): "pass" when its goal, Done when and plan fit what is set; "changes" when they don\'t (say exactly what); "tier 5" when it needs a Founder ruling (a new rule, a money policy, the mission), never decided here. Real money keeps its person\'s check whatever you say (R29).';
            $L[] = '- Record exactly one: ' . $q . ' decision' . $by . ' --note "' . ($role !== '' ? $role : '<role>') . ' Tier ' . ($tier !== '' ? $tier : '3') . ' review: pass|changes|tier 5 — <the Prior Ruling Check\'s citations and why>". The site acts on it at once: a pass is the approval, changes a help request, tier 5 the Decision Brief the CEO takes to Jason.';
        }
        if (in_array($kind, self::DESIGN_KINDS, true)) {   // the design gate's step (#628 R4, help plan G4): DesignGate's mockup and its reviews
            $A = explode("\n", $ask); $pages = $A[0] ?? 'none named'; $ref = trim($A[1] ?? ''); $dir = 'design/mockups/' . $id;
            $L[] = ''; $L[] = '3a. The design step (what this ' . $kind . ' call is for; DesignGate, decisions/0180 §8)';
            $L[] = '- Its words: ' . mb_strimwidth(trim((string) ($t['what'] ?? '')), 0, 1200, '…') . (trim((string) ($t['in_scope'] ?? '')) !== '' ? ' · Scope: ' . mb_strimwidth(trim((string) $t['in_scope']), 0, 600, '…') : '') . ' · The pages its words name: ' . $pages . '.';
            if ($kind === 'mockup') {
                $ch = trim((string) preg_replace('/^changes\|/', '', $A[2] ?? ''));
                $L[] = '- ' . ($ch !== '' ? 'A new mockup: the last one (' . ($ref !== '' ? $ref : 'on the ticket') . ') was sent back with these changes: ' . mb_strimwidth($ch, 0, 1500, '…') : 'The first mockup of this ticket.');
                $L[] = '- The browser for the images, once: npm install --no-save --no-audit --no-fund playwright@1.48.2 && npx playwright install --with-deps chromium (retry once if the runner\'s package mirror fails).';
                $L[] = '- First see what is there: the live page\'s file in the mirror (sync-storage/ for website/, its includes and css/), and the page signed out at both widths: node tools/pm-task/mockup_shot.mjs --live <path> --out ' . $dir . '/live (public pages only; an admin page is drawn from its code).';
                $L[] = '- Draw the change as one HTML file, ' . $dir . '/' . $call . '.html, from the ticket\'s Done when: the site\'s own CSS (link the mirror\'s css/ files by relative path or inline them) and its components, every state it has (empty, failure, recovery), the change marked with a dashed outline and a one-line label. No real member\'s or owner\'s data: sample data only.';
                $L[] = '- Render it: node tools/pm-task/mockup_shot.mjs --html ' . $dir . '/' . $call . '.html --out ' . $dir . '/' . $call . ' (writes ' . $call . '-1280.png and ' . $call . '-390.png; it fails on a sideways scroll at 390). Look at both images (Read them) and fix what is wrong before you record.';
                $L[] = '- Commit and push only ' . $dir . '/ to main: git add ' . $dir . ' && git commit -m "Mockup #' . $id . ' (call ' . $call . ')" && git pull --rebase && git push.';
                $L[] = '- Record it: python3 tools/page-audit/queue.py design ' . $id . ' mockup' . $by . ' --link "' . $dir . '/' . $call . '-1280.png ' . $dir . '/' . $call . '-390.png ' . $dir . '/' . $call . '.html" --note "<what it shows, one line>". The site asks each named specialist to review it at once.';
                $L[] = '- When the ticket changes no page a person sees, or its words and Done when can\'t settle what to draw, record one precise question instead (' . $q . ' question' . $by . ' --note "Design: <exactly what is missing, or why no page changes, citing its words>; the Project Manager decides (queue.py design ' . $id . ' notpage --note …)"), draw nothing, and end with RESULT: question.';
            } else {
                $L[] = '- To look again at a width (optional): npm install --no-save --no-audit --no-fund playwright@1.48.2 && npx playwright install --with-deps chromium, then node tools/pm-task/mockup_shot.mjs --html <the mockup\'s .html> --out /tmp/look.';
                $L[] = '- The mockup to review: ' . ($ref !== '' ? $ref : 'none recorded: record that and end with RESULT: refused') . ' (in this repository; Read the two PNGs and the HTML).';
                $L[] = '- Review it as each role below, each only for what that role checks, against the ticket\'s Done when and the rules above:';
                foreach (array_slice($A, 2) as $l) { $p = explode('|', $l, 3); if (count($p) === 3) $L[] = '  - ' . $p[1] . ' (--role ' . $p[0] . '): ' . $p[2]; }
                $L[] = '- Record one verdict per role: python3 tools/page-audit/queue.py design ' . $id . ' review --role <slug> --verdict pass|changes --note "<what you checked; for changes, exactly what to change>"' . $by . '. Changes go back to the designer by themselves; when every role has passed, the Project Manager\'s approval follows by rule.';
                $L[] = '- Where a role\'s check needs what the mockup doesn\'t show (a state, the words), that role\'s verdict is "changes" naming it, never a guess.';
            }
        }
        $L[] = ''; $L[] = '4. Limits';
        $L[] = '- Max turns: ' . $turns . ' · minutes: ' . $mins . ' · dollars: $' . number_format($usd, 2) . ' (decisions/0182 Settled 2; R6: about $10 an hour on Claude Max). Stop at whichever comes first.';
        $L[] = ''; $L[] = '5. What you leave behind';
        $L[] = '- Records, each' . $by . ': first ' . $q . ' start --note "…"; ' . $q . ' files --note "<paths>"; ' . $q . ' release --note "<zip>" if you sent one; '
            . $q . ' result --note "<what the tests or the check showed>"; last ' . $q . ' end --cost <usd> --note "…".' . ($tools ? ' (No release record: this ticket has no zip.)' : '');
        // an apply names its release on the ticket (the 'release' move, not only a record): that is what moves it to Implementation, and on Live to
        // Confirmation and its verify call (GaugeTasks::advance). CEO, 2026-12-10: #367's release #469 went live with the ticket still at Building.
        // the job has already checked out the live mirror (pm-task.yml); an apply session that didn't know where called it unreadable and
        // ended without a change (CEO, 2026-12-10: #42's call 42-261210091511, although the job's checkout of the mirror succeeded)
        if ($tools) {
            $br = 'pm-task-' . $call;
            $L[] = '- Tools-only: this ticket\'s plan names only this repository\'s own tooling (' . implode(', ', $paths) . ') and no site file. Its files are read and changed here, in this repository; the live mirror (traverse-3way-sync/) is for reading only. No zip, no send.py, no claims, no release named on the ticket (decisions/0182 §2.1–2.2, note of 2026-12-11).';
            $L[] = '- Apply the draft with code, never by hand: python3 tools/pm-task/apply_draft.py <the draft-<id>.md named above> --repo . --out . It checks each file\'s fingerprint against this repository and that each OLD block (exact text, which may end mid-line) occurs exactly once, and writes the changed files in place; it refuses a draft that names a site file. When it refuses, record its line as your result and end RESULT: fail.';
            $L[] = '- Tests are yours: run the tests beside each changed file (tools/**/test_*.py with python3 -m pytest or unittest, the *-tests/ scripts its Done when names) and update one that asserts what the draft replaces, in the same commit, named in your result record. End RESULT: fail only when the draft\'s own behaviour is wrong against the ticket\'s Done when, or it breaks a test of something it doesn\'t touch.';
            $L[] = '- Commit only the draft\'s files and their tests, on the branch ' . $br . ', and stop there: git checkout -b ' . $br . ' && git add <the paths> && git commit -m "#' . $id . ': <what changed> (task call ' . $call . ')". Never push to main and never merge: the job lands the branch after you (tools/pm-task/land.py: every changed file must be under tools/ or .github/, else it is refused) and its outcome says "landed on main" only once main holds your commit. The site then checks main itself, and the ticket goes to Confirmation and its verify call.';
        }
        if (!$tools && ($kind === 'apply' || $kind === 'verify')) $L[] = '- The live mirror is already checked out in this job at traverse-3way-sync/ (sync-app/ = app/, sync-storage/ = website/, sync-trvgo/ = trvgo/): read it there, start every changed file from it, and pass --mirror traverse-3way-sync to send.py; never clone it again.';
        // #628: code applies the draft, not the session by hand. #843's call 843-261210132838 read an OLD block as whole lines, found it 0 times and
        // stopped, although each of the draft's six OLD blocks occurs exactly once in the live file (an OLD block may end mid-line: DraftCheck::parse)
        if ($kind === 'apply' && !$tools) $L[] = '- Apply the draft with code, never by hand: python3 tools/pm-task/apply_draft.py <the draft-<id>.md named above> --mirror traverse-3way-sync --out build. It checks each file\'s fingerprint and that each OLD block (exact text, which may end mid-line) occurs exactly once, and writes the changed files under build/ at their site paths; zip from there. When it refuses, record its line as your result and end RESULT: fail.';
        // help plan G23 (#372): tests under tools/ are the apply session's (the collect brief above, DraftCheck's draft prompt), so no draft can
        // change one; call 372-261210180613 applied cleanly and ended fail because tools/staging-tests/collation.php still asserted the CONVERT form the
        // draft removes, asking for a redraft no draft could make (moves 2635-2647)
        if ($kind === 'apply' && !$tools) $L[] = '- Tests are yours: an existing test under tools/ that asserts what the draft replaces (the old behaviour, an old query, an old line) is updated by you to the draft\'s behaviour, in the same PR, and named in your result record; never ask for a redraft for it. End RESULT: fail only when the draft\'s own behaviour is wrong against the ticket\'s Done when, or it breaks a test of something it doesn\'t touch.';
        // A7 (#1014 move 6005): an agent's release is marked so the site reviews its effect on staging; send.py refuses only a ticket the Team holds
        if ($kind === 'apply' && !$tools) $L[] = '- Send it with --team-ticket ' . $id . ', and put "team_ticket": ' . $id . ' in its release.json: the site reviews an agent\'s release on staging (a change to a visitor-facing page holds for the Design reviewer and its Tier 4 executive). When send.py refuses it (the Team holds the ticket for the Founder), record its line as your result and end RESULT: refused — held: <its line>.';
        if ($kind === 'apply' && !$tools) $L[] = '- If nothing was sent, return the claims send.py took: python3 tools/page-audit/checkout.py release <the paths> --release <zip> (#22\'s call 22-261210085151 left them for 4 hours).';
        if ($kind === 'apply' && !$tools) $L[] = '- When you send a zip, name it on the ticket too: python3 tools/page-audit/queue.py release ' . $id . ' <zip>' . $by . ' (the record alone doesn\'t: without it the ticket stays at Building and no verify call follows its Live). It counts only once the zip is on main: the job lands your PR after you (land.py), and a zip that never reaches main sends the ticket back to Building with why (help plan G24); say in your RESULT line whether your PR merged.';
        if ($kind === 'verify') $L[] = '- The live site: this job already read it, read-only, as the test Executive (tools/page-audit/live-read.mjs, read \'verify\'): live-read/ holds queue.json (every open ticket\'s row and the release records with their Live times) and the text of the Control Board, Alarms, Scheduled tasks (each job\'s last run and next due), Thresholds and Switches pages (live-read/verify-<page>-1280.txt and .json, one per page: verify-control-, verify-alarms-, verify-scheduler-, verify-thresholds-, verify-switches-). Judge the ticket\'s Done when from them and the live mirror; if live-read/ is missing, end RESULT: fail, not refused.';
        if ($kind === 'verify') $L[] = '- In your result record, say for each part of the Done when what you saw and where (the file in live-read/ or the mirror\'s path); a part none of them shows is said as "not shown", with the event it needs and when that event is next due if the Scheduled tasks page says.';
        $L[] = '- Release: ' . ['apply' => $tools ? 'none: a tools-only ticket has no site release; your result is the commit on your branch, landed on main by the job' : 'send it with send.py as its plan says, and record its zip', 'verify' => 'none: you check, you send nothing', 'collect' => 'none: your result is the ticket\'s scope and build brief (queue.py plan), named in your result record',
            'scope' => 'none: your result is its gate\'s fields (queue.py goal, done-when, adr) or one precise question, named in your result record', 'approve' => 'none: your result is the verdict record',
            'mockup' => 'none: your result is the mockup\'s files on main and its design record, or one precise question', 'design-review' => 'none: your result is one review record per role'][$kind] . '.';
        $L[] = '- Result line: the very last line of your answer is exactly "RESULT: pass — <one line>", "RESULT: fail — <one line>"' . (in_array($kind, self::ASK_KINDS, true) ? ', "RESULT: question — <the question you recorded>"' : '') . ' or "RESULT: refused — <why>". A failed check is "fail": record it and end.';
        return mb_substr(implode("\n", $L), 0, self::BRIEF_MAX);
    }

    /** "Task call <call>: <status> · <detail>": [call, status, detail], or null. */
    public static function parseOutcome(string $body): ?array
    {
        return preg_match('/^Task call (\S+): (done|timeout|refused|failed|stale|asked)\b\s*(?:·\s*)?(.*)$/su', trim($body), $m) ? [$m[1], $m[2], trim($m[3])] : null;
    }

    /** The PM's help request after a failed call: the $n-th failure on the ticket. */
    public static function helpWords(int $n, string $call, string $status, string $kinds = 'apply or verify'): string
    {
        if ($n >= self::MAX_FAILS) return 'Help request (escalation): ' . $n . ' ' . $kinds . ' calls on this ticket failed since its last resolution, the latest ' . $call . ' (' . $status . '). By the escalation flow (decisions/0180, note of 2026-12-02) the COO approves by rule, then a session clears the obstacle and records "' . self::DONE . ': <what it cleared>" on this ticket (or answers this request): the count starts again and the next call (verify included) starts by itself. Until then the Project Manager calls no more sessions on it (decisions/0182 §2.4).';
        return 'Help request: task call ' . $call . ' ended (' . $status . ') and is not retried (decisions/0182 §2.4). An answer here lets the Project Manager start one fresh call; a second failure since the last resolution goes to the escalation flow.';
    }

    /** A call's outcome, posted back by pm-task.yml. Returns its status, or '' when the body isn't one. */
    public static function outcome(PDO $pdo, int $id, string $session, string $body): string
    {
        $o = self::parseOutcome($body); if (!$o) return '';
        [$call, $status, $detail] = $o;
        $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?")->execute([$id, $session]);
        $pm = QueueDispatch::pm($pdo); $kind = self::callKind($pdo, $id, $call);
        // help plan G15: an apply refused only because its draft went stale at apply is redrafted on the live copy (#504), no failure counted
        require_once __DIR__ . '/DraftCheck.php';
        if ($kind === 'apply' && ($status === 'stale' || ($status === 'failed' && DraftCheck::staleAtApply($detail)))) { DraftCheck::onStaleApply($pdo, $id, $call, $detail); return 'stale'; }
        if ($status === 'stale') $status = 'failed';
        // help plan G17: a scope or collect call that recorded its one question ended on its result (also an older brief's "fail" after it)
        if (in_array($status, ['asked', 'failed'], true) && in_array($kind, self::ASK_KINDS, true) && ($ask = self::askedBy($pdo, $id, $session)) !== '') return self::onAsked($pdo, $id, $call, $kind, $ask, $pm);
        if ($status === 'asked') { $status = 'failed'; $detail = trim('it ended on a question but recorded none on the ticket' . ($detail !== '' ? ' · ' . $detail : '')); }
        // #628 R3: a gate call is done only on its evidence: a scope call's gate filled or its question asked, an approve call's verdict recorded
        // help plan G24: an apply whose zip never reached main (outcome.py, land.py's check) leaves its release move uncounted: back to Building
        if ($kind === 'apply' && $status === 'failed' && preg_match(self::NOT_ON_MAIN, $detail, $nm)) self::notOnMain($pdo, $id, $call, (string) ($nm[1] ?? ''), $pm);
        // #1136: a tools-only apply's change landed on main with no site release (outcome.py's truth): the site checks main itself, then it is the ticket's evidence
        if ($kind === 'apply' && $status === 'done' && preg_match(DraftCheck::LANDED, $detail, $lm) && ($lw = self::landed($pdo, $id, $call, $lm[1], $pm)) !== '') { $status = 'failed'; $detail = trim($lw . ($detail !== '' ? ' · ' . $detail : '')); }
        if ($status === 'done' && in_array($kind, self::GATE_KINDS, true) && ($miss = self::gateUnmet($pdo, $id, $kind, $session)) !== '') { $status = 'failed'; $detail = trim($miss . ($detail !== '' ? ' · ' . $detail : '')); }
        if ($status === 'done' && in_array($kind, ['scope', 'mockup', 'design-review'], true)) { try { QueueDispatch::dispatch($pdo, $id, $pm, '', true); } catch (Throwable $x) { error_log('scope done #' . $id . ': ' . $x->getMessage()); } }   // its gate runs again now: the PM's lock takes an empty owner (Jason, 2026-12-03)
        if ($status === 'done') { ControlLog::add($pdo, 'control', '', 'Task #' . $id . ': task call ' . $call . ' done; its release and checks are judged by ReleaseWatch, and the Project Manager moves it (decisions/0182 §2.5)', $pm); return 'done'; }
        $url = preg_match('#https://github\.com/\S+#', $detail, $u) ? $u[0] : '';
        $what = ['timeout' => 'ran past its time limit', 'refused' => 'refused the task', 'failed' => 'its check failed or it gave no verdict'][$status] . ($detail !== '' ? ': ' . mb_substr($detail, 0, 300) : '');
        $type = self::machinery($detail);
        $rid = QueueDispatch::incident($pdo, $id, self::RULE, $session, $what, $url, $type === 'site-unreachable' ? 'the machinery\'s: the verify is called again, not counted (help plan G15)' : ($type === 'live-read-empty' ? 'the machinery\'s: the live read\'s reader broke; not retried, not counted, with the ' . self::READER_OWNER . ' (help plan G25)' : 'not retried; the Project Manager\'s help request raised'));
        // the machinery's failure (its files held, the mirror unreadable, the site unreachable) is typed so and not counted (CEO Tier 4 ruling G3, #628 move 2088)
        if ($type !== '') { try { require_once __DIR__ . '/Corrections.php'; Corrections::ensure($pdo); Corrections::tag($pdo, $rid, $type, 'TaskCall'); } catch (Throwable $x) { error_log('task call machinery #' . $id . ': ' . $x->getMessage()); } }
        // help plan G15: the live site unreachable (outcome.py MACHINERY_SITE) is the machinery's retry, not a help request, while under MAX_FAILS since the last resolution
        if ($type === 'site-unreachable' && ($n = self::siteMisses($pdo, $id)) < self::MAX_FAILS) {
            QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ': the live site couldn\'t be read by its job (' . $n . ' of ' . self::MAX_FAILS . ' since the last resolution): the machinery\'s, not counted and no help request; the ' . ($kind !== '' ? $kind : 'verify') . ' call starts again now (help plan G15).', 'project-manager');
            try { self::resume($pdo, $id); } catch (Throwable $x) { error_log('site retry #' . $id . ': ' . $x->getMessage()); }
            return $status;
        }
        if ($type === 'live-read-empty') return self::onReaderFault($pdo, $id, $call, $kind, $detail, $url, $pm, $status);
        $gk = in_array($kind, self::GATE_KINDS, true);
        QueueDispatch::record($pdo, $id, $pm, 'question', self::helpWords($gk ? self::kindFailures($pdo, $id, $kind) : self::failures($pdo, $id), $call, $status, $gk ? $kind : 'apply or verify'), 'project-manager');
        return $status;
    }

    /**
     * Help plan G24: an apply call named its zip (the release move put the ticket at Implementation) but the zip never reached main
     * (outcome.py's truth, land.py's check). The move doesn't count: the ticket's release is cleared when it is that zip, and the ticket
     * goes back to Building with the reason; the failure itself goes the normal way. Never throws.
     */
    public static function notOnMain(PDO $pdo, int $id, string $call, string $zip, string $pm): void
    {
        try {
            require_once __DIR__ . '/GaugeTasks.php';
            $t = GaugeTasks::task($pdo, $id); if (!$t) return;
            $rel = (string) ($t['rel'] ?? '');
            if ($zip !== '' && $rel === $zip) $pdo->prepare("UPDATE control_gauge_tasks SET rel = '' WHERE id = ? AND rel = ?")->execute([$id, $zip]);
            $why = 'release not in main: ' . ($zip !== '' ? $zip . ' never reached releases/inbox on main' : 'the call named no zip that reached main') . ' (task call ' . $call . '; help plan G24)';
            if ((string) ($t['stage'] ?? '') === 'implementation' && ($zip === '' ? $rel === '' : $rel === $zip)) GaugeTasks::move($pdo, $id, 'building', $pm, $why);
            QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ': ' . $why . '. Its release move doesn\'t count until the zip is on main; the ticket stays at Building.', 'project-manager');
        } catch (Throwable $x) { error_log('not on main #' . $id . ': ' . $x->getMessage()); }
    }

    /** The decision a landing waits under while GitHub doesn't answer (landed(), confirmLanding()). */
    public const LANDING_WAITS = 'Landing not confirmed yet: ';

    /**
     * #1136: an apply call's outcome says its tools-only change landed on main as commit $sha. '' when it counts or still waits, else why
     * it doesn't (the caller fails the call with it). It counts only for a ticket whose plan names repository tooling and no site file
     * (DraftCheck::toolsOnly: a site file reaches the site only through a release), and only once GitHub itself says main holds the
     * commit (DraftCheck::onMain; decisions/0182 Settled 7: a stage moves only on evidence). Then the Project Manager's "Landed on
     * main: <commit>" record is written and the ticket's own moves are read at once (R38). Never throws.
     */
    public static function landed(PDO $pdo, int $id, string $call, string $sha, string $pm): string
    {
        try {
            require_once __DIR__ . '/DraftCheck.php';
            $t = GaugeTasks::task($pdo, $id); if (!$t) return 'no ticket #' . $id;
            if (!DraftCheck::toolsOnly(DraftCheck::scopeFor($pdo, $t))) return 'the job says its change landed on main with no site release (' . $sha . '), but the ticket\'s plan names site files: they reach the site only through a release (send.py), and it named no zip on the ticket';
            $on = DraftCheck::onMain($sha);
            if ($on === false) return 'the job says its change landed on main (' . $sha . '), but GitHub says main doesn\'t hold that commit: the landing doesn\'t count';
            if ($on === null) {
                QueueDispatch::record($pdo, $id, $pm, 'decision', self::LANDING_WAITS . 'GitHub didn\'t answer for commit ' . $sha . ' (task call ' . $call . '). The site asks again by itself (the 5-minute backstop); the ticket stays at Building until main is seen to hold it.', 'project-manager');
                return '';
            }
            QueueDispatch::record($pdo, $id, $pm, 'release', DraftCheck::ON_MAIN . $sha . ' — repository tooling only, no site release: the site saw the commit in main (task call ' . $call . '). Its evidence for Confirmation (decisions/0182 Settled 7; §2.1–2.2, note of 2026-12-11).', 'project-manager');
            GaugeTasks::advanceOne($pdo, $id);
            return '';
        } catch (Throwable $x) { error_log('landed #' . $id . ': ' . $x->getMessage()); return ''; }
    }

    /**
     * The backstop for a landing GitHub didn't confirm (GaugeTasks::advance asks it for a tools-only ticket at Building with no evidence
     * yet): the newest "Landing not confirmed yet" decision with no "Landed on main" record after it is asked again, at most once per
     * PmCommand::BACKSTOP_MINUTES (its time is moved on each try, so GitHub is never hammered: R38). true when the evidence was recorded.
     */
    public static function confirmLanding(PDO $pdo, int $id): bool
    {
        try {
            require_once __DIR__ . '/DraftCheck.php'; if (!class_exists('PmCommand')) require_once __DIR__ . '/PmCommand.php';
            $st = $pdo->prepare("SELECT id, body, at FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ? ORDER BY id DESC LIMIT 1"); $st->execute([$id, self::LANDING_WAITS . '%']);
            $w = $st->fetch(PDO::FETCH_ASSOC); if (!$w || !preg_match('/for commit ([0-9a-f]{7,40}) \(task call ([0-9-]+)\)/', (string) $w['body'], $m)) return false;
            $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND ((kind = 'release' AND body LIKE ?) OR (kind = 'decision' AND body LIKE 'Landing not counted:%'))"); $st->execute([$id, (int) $w['id'], DraftCheck::ON_MAIN . '%']);
            if ((int) $st->fetchColumn() > 0) return false;
            if (strtotime((string) $w['at'] . ' UTC') > time() - PmCommand::BACKSTOP_MINUTES * 60) return false;
            $pdo->prepare('UPDATE control_ticket_sessions SET at = UTC_TIMESTAMP() WHERE id = ?')->execute([(int) $w['id']]);   // this try's time: the next is a backstop later
            $on = DraftCheck::onMain($m[1]); $pm = QueueDispatch::pm($pdo);
            if ($on === null) return false;
            if ($on === false) { QueueDispatch::record($pdo, $id, $pm, 'decision', 'Landing not counted: GitHub says main doesn\'t hold commit ' . $m[1] . ' (task call ' . $m[2] . '). The ticket stays at Building; its apply is called again when its draft allows.', 'project-manager'); return false; }
            QueueDispatch::record($pdo, $id, $pm, 'release', DraftCheck::ON_MAIN . $m[1] . ' — repository tooling only, no site release: the site saw the commit in main (task call ' . $m[2] . ', confirmed at the backstop). Its evidence for Confirmation (decisions/0182 Settled 7; §2.1–2.2, note of 2026-12-11).', 'project-manager');
            return true;
        } catch (Throwable $x) { error_log('confirm landing #' . $id . ': ' . $x->getMessage()); return false; }
    }

    /**
     * Help plan G25: the job's live read reached the site but its reader found no tickets (live-read.mjs exit 2, outcome.py
     * MACHINERY_READER). Not the site's outage and not the ticket's failure: no retry (a broken reader fails again) and no help request;
     * one ticket for the Release & QA Engineering Lead (the same words: the one ticket stands), and the ticket says it waits on it.
     */
    public static function onReaderFault(PDO $pdo, int $id, string $call, string $kind, string $detail, string $url, string $pm, string $status): string
    {
        $t = 0;
        try {
            require_once __DIR__ . '/GaugeTasks.php';
            $t = GaugeTasks::add($pdo, 'area:releases', 'The task calls\' live read reaches the site but its reader finds no tickets (live-read.mjs exit 2)',
                'A ' . ($kind !== '' ? $kind : 'verify') . ' call\'s live read (call ' . $call . ' on #' . $id . ($url !== '' ? ', ' . $url : '') . ') signed in and read the board, but tools/page-audit/live-read.mjs found no tickets: its reader no longer matches the page (as after #506 renamed the queue\'s sections). Fix the reader, then the waiting calls start again (TaskCall::resume).',
                'help plan G25', 'TaskCall', 0);
            try { $pdo->prepare("UPDATE control_gauge_tasks SET owner = ?, owner_at = UTC_TIMESTAMP() WHERE id = ? AND (owner IS NULL OR owner = '' OR owner LIKE 'system%')")->execute([self::READER_OWNER, $t]); } catch (Throwable $x) {}
            try { QueueDispatch::setLane($pdo, $t, 'it-manager', 'TaskCall'); } catch (Throwable $x) {}
        } catch (Throwable $x) { error_log('reader fault #' . $id . ': ' . $x->getMessage()); }
        QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ': the live read reached the site but its reader found no tickets: the machinery\'s (live-read-empty), not counted, no help request and no retry; with the ' . self::READER_OWNER . ($t ? ' (task #' . $t . ')' : '') . ', and the ' . ($kind !== '' ? $kind : 'verify') . ' call starts again once the reader is fixed (help plan G25).', 'project-manager');
        return $status;
    }

    /** The question call $session recorded on ticket $id (its newest, not a help request), or ''. */
    public static function askedBy(PDO $pdo, int $id, string $session): string
    {
        $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND session = ? AND kind = 'question' AND body NOT LIKE 'Help request%' ORDER BY id DESC LIMIT 1"); $st->execute([$id, $session]);
        return trim((string) $st->fetchColumn());
    }

    /**
     * Help plan G17: a scope or collect call ended on its one question. That is its result: no incident, no help request, not counted.
     * Said on the ticket; the question stays open for the role it names (the PM routes it by tier), and the next call of the planning
     * step waits for its answer (decide). A scope call's filled fields run the gate again now, as a done one's do.
     */
    public static function onAsked(PDO $pdo, int $id, string $call, string $kind, string $question, string $pm): string
    {
        QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ' (' . $kind . ') ended on its question, its result: neither a failure nor a help request. The next step is its answer, by the role it names: "' . mb_strimwidth($question, 0, 400, '…') . '" (help plan G17).', 'project-manager');
        if ($kind === 'scope') { try { QueueDispatch::dispatch($pdo, $id, $pm, '', true); } catch (Throwable $x) { error_log('scope asked #' . $id . ': ' . $x->getMessage()); } }
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ': task call ' . $call . ' (' . $kind . ') asked its question; the role it names answers it (help plan G17)', $pm);
        return 'asked';
    }

    /** The ticket's verify calls that couldn't reach the live site since its last resolution (help plan G15): incidents typed 'site-unreachable'. */
    public static function siteMisses(PDO $pdo, int $id): int
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'incident' AND rule = '" . self::RULE . "' AND etype = 'site-unreachable'"); $st->execute([$id, self::resolvedAt($pdo, $id)]);
        return (int) $st->fetchColumn();
    }

    /** What a done gate call left unmet ('' when nothing): a scope call's gate fields with no question from it; an approve call with no verdict. */
    public static function gateUnmet(PDO $pdo, int $id, string $kind, string $session): string
    {
        $st = $pdo->prepare("SELECT kind, body FROM control_ticket_sessions WHERE task_id = ? AND session = ? AND kind IN ('question', 'decision')"); $st->execute([$id, $session]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        if ($kind === 'approve') { foreach ($rows as $r) if ($r['kind'] === 'decision' && self::parseVerdict((string) $r['body'])) return ''; return 'no verdict recorded ("<role> Tier N review: pass|changes|tier 5 — …")'; }
        if (in_array($kind, self::DESIGN_KINDS, true)) {   // #628 R4: a mockup recorded by this call, or every due review, or its question
            foreach ($rows as $r) if ($r['kind'] === 'question') return '';
            require_once __DIR__ . '/DesignGate.php'; $mine = array_filter(DesignGate::records($pdo, $id), fn ($x) => (string) $x['who'] === $session);
            if ($kind === 'mockup') { foreach ($mine as $x) if ($x['kind'] === 'mockup') return ''; return 'no mockup recorded (queue.py design ' . $id . ' mockup --link "…-1280.png …-390.png") and no question'; }
            $t = GaugeTasks::task($pdo, $id); if (!$t) return '';
            $left = array_values(array_filter(DesignGate::state($pdo, $t)['missing'], fn ($m) => str_starts_with($m, 'a design review from the ')));
            return $left ? 'it still needs ' . implode(', ', $left) . ' and the call asked no question' : '';
        }
        $t = GaugeTasks::task($pdo, $id); if (!$t || (string) ($t['stage'] ?? '') !== 'planning') return '';
        $left = array_values(array_filter(GaugeTasks::gate($pdo, $t), fn ($m) => self::gateKindOf([$m], []) === 'scope'));
        if (!$left) return '';
        foreach ($rows as $r) if ($r['kind'] === 'question') return '';
        return 'its gate still needs ' . implode(', ', $left) . ' and the call asked no question';
    }
}
