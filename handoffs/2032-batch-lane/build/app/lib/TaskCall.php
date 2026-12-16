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
//   - no outcome at all (the dispatch was accepted but the run never started, was cancelled, or its report job failed): past the
//     kind's minutes plus QueueDispatch::CADENCE_MIN the call is "call-lost" (QueueDispatch::lostCalls on the sweep → onLost;
//     #1136, pipeline map 2026-12-11 S4, order 11): the machinery's (MACHINERY), not counted against the ticket, its claim returned,
//     and that call kind is started once more. A second lost call in a row goes to the escalation flow's help request (never a
//     loop, decisions/0182 §2.4). A lost call doesn't count as the batch answer's task call (state: fails_since) nor as the
//     Confirmation's verify call (verifyCalledSince), and an outcome that comes back late stands (the lost mark stops counting).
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
// the question is the next step, and the next call of its kind waits for its answer. Questions are answered (#1136; pipeline map
// 2026-12-11 S6, orders 8 and 9; CLAUDE.md R20; Jason, 2026-12-11, #1136 move 7899: "Tier 5 holds are the only reason something
// should come to me"): at once on the "asked" outcome, and on the sweep for any still open (answerOpen, answerSweep), never by a
// timer of their own. (1) By code where the answer is set: a mockup call's "changes no page" when the ticket's words name no page
// path is the Project Manager's notpage (DesignGate::noPageByRule; Undo: the "page" record); the R5 link question is "already set"
// (R5_SET: Jason's ruling, #628 move 1990 (3); help plan G18). (2) Else by the role with authority at the ticket's tier, as an
// approve call in answer mode (start()'s $qid): Tiers 1-2 the Project Manager, Tier 3 the lane manager, Tier 4 the executive over
// it (the CFO for money); its record "<role> Tier N answer: …" closes the question and the asking kind's next call starts, once
// more that day. (3) A Tier 5 ticket's question, or an answer of "tier 5", is the Founder's Decision Brief (PmCommand::ask), the
// only question that reaches him. An apply whose draft went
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
// Sessions mirror the agents (Jason, 2026-12-11, #1136 move 7967; CLAUDE.md R0): a session's records whose role names a call kind
// (actsAs: "apply", "Project Manager · scope" …) are read as that kind's call's: its question is answered by the same answerer and
// holds the same next call (openAsked); its outcome record ("done|failed|refused|timeout|asked · …") is handled as a call's
// (sessionOutcome): done runs the gate, asked routes its question, a failure is an 0182 incident with its help request, counted
// with that kind's failures. A real task call's records mean what they did; a session's cost is not read here.
// A tools-only ticket (#1136; decisions/0182 §2.1–2.2, note of 2026-12-11; pipeline map S14, order 4): its plan names repository tooling
// (tools/…, .github/…) and no site file. Its apply call changes those files in this repository on its own branch (pm-task-<call>) and sends
// no release; the job lands the branch on main (tools/pm-task/land.py) and its outcome says "landed on main with no site release
// (<commit>)". landed() then asks GitHub itself whether main holds that commit and, when it does, records "Landed on main: <commit>" on
// the ticket as the Project Manager's: the ticket's evidence (GaugeTasks::advance moves it to Confirmation and starts its verify call).
// A commit not in main doesn't count (a failure, the normal way); GitHub not answering is asked again at the 5-minute backstop.
// A task call never moves stages (R0; GaugeTasks::fromGit refuses it). No AI is called here; the call itself runs inside the
// Claude Max limits (0182 Settled 2). While those limits hold sessions, the steps that need none (UsageMeter::BATCH_KINDS) go as one
// batch on the API credit and the site applies the answer (the Batch lane, #2032; decisions/0183 note 8).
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
    /** The most client_payload properties GitHub's repository_dispatch takes (#1126: #1200's call was refused at 12). */
    public const PAYLOAD_MAX = 10;
    /** Off only by the switch (System Configuration → Switches); it runs unless turned off or killed, as audit_clock does. */
    public const SWITCH = 'pm_task_calls';
    /** The rule a failed call's incident is filed under (QueueDispatch::incident takes a decision's number). */
    public const RULE = '0182';
    /** Two failed calls on one ticket send it to the escalation flow (0182 §2.4). */
    public const MAX_FAILS = 2;
    /** A session's result that clears an escalation: "Escalation done: <what it cleared>" (CEO Tier 4 ruling G3, #628 move 2088). */
    public const DONE = 'Escalation done';
    /** Corrections types that are the machinery's, not the ticket's (Corrections::ETYPES): a failure typed so is not counted. */
    public const MACHINERY = ['apply-send-blocked', 'mirror-unreadable', 'site-unreachable', 'live-read-empty', 'call-lost', 'draft-stale-at-apply', 'usage-stopped'];   // r15: a stale draft at apply is never counted
    public const STALE_TYPE = 'draft-stale-at-apply';
    /** A call with no outcome (#1136; pipeline map 2026-12-11 S4, order 11): its Corrections type, the machinery's, never the ticket's failure. */
    public const LOST = 'call-lost';
    /** An answer call's record (#1136, order 9): "<role> Tier <1-4> answer: <the answer>" or "… answer: tier 5 — <why>". */
    public const REPLY = '/^(.{2,160}?) Tier ([1-4]) answer: (.+)$/isu';
    /** The R5 link question's words (help plan G18: "which Launch Checklist item does this tick?"). */
    public const R5_ASK = '/\bLaunch Checklist\b|\bR5\b/i';
    /** Its answer, set (help plan G18; CLAUDE.md R20: his stated direction is the ruling). The quote is move 1990's point 3, verbatim. */
    public const R5_SET = 'already set: Jason\'s ruling of 2026-12-10, #628 move 1990 (3): "Agents process any ticket under their role and responsibility; no queue filter (launch-only or otherwise) limits what they take." The ticket is processed under its role; its goal states its link, direct or indirect, which R5 allows (help plan G18)';
    /** A mockup call's "no page" question (its brief's words: "why no page changes"; pipeline map order 8). */
    public const NOPAGE_ASK = '/\b(?:chang(?:es?|ing)|adds?|names?|touch(?:es)?) no (?:page|screen|UI)\b|\bno page (?:changes?|a person sees|is changed)\b|\bnothing to draw\b|\bno (?:visible|visual) (?:UI |design )?change\b/i';
    /** outcome.py's words for an apply whose zip never reached main (truth(); land.py's check): the release move doesn't count (help plan G24). */
    public const NOT_ON_MAIN = '/(\S+\.zip) is not in releases\/inbox on main|named no zip on the ticket/';
    /** Who fixes a broken live-read reader (help plan G25): the Release & QA Engineering Lead's lane, as ReleaseWatch's tickets. */
    public const READER_OWNER = 'Release & QA Engineering Lead';
    /** The call kinds whose result may be one precise question (help plan G17): ending on it is "asked", never a failure. */
    public const ASK_KINDS = ['scope', 'collect', 'mockup'];   // #628 R4: a mockup call's question (what to draw, or that no page changes) too
    public const BRIEF_MAX = 12000;
    /** #1136 r4: an apply built from the ticket's own plan (no fetched batch answer): what the session does in place of apply_draft.py. */
    public const BRIEF_BUILD = '- No draft: build the change from the ticket\'s build brief (below), within the paths above only, starting every changed file from its newest copy (the live mirror for a site file; this repository for its own tooling). Keep each change to what the brief says; where the brief and the live code disagree, the live code is what you build on, and a choice only a person can make is a question record and RESULT: refused. Run the tests the brief names, and add the test it asks for.';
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
        // #1136 r7 (CEO at Jason's direction, 2026-12-12: agents handle the release reviews themselves): Releases::agentGate's held release
        'release-review' => [20, 20, 3.50, 'Review the agent\'s release held on staging as each role named below, within that role\'s authority (the Design reviewer against decisions/0058 and R17 at 1280 and 390, from its before-and-after looks; the Tier 4 executive with the Prior Ruling Check), and record each verdict exactly as the release waits for it: pass, changes or tier 5'],
    ];
    /** #1136 r7: the review lines a release-review call records, exactly as Releases::agentGate reads them. */
    public const REVIEW_LINE = '/^(Design|Tier 4) review of release #(\d+):\s*(pass|changes|tier 5)\b/iu';
    /** The Planning gate's call kinds (#628 R3): their failures are counted per kind, apart from apply and verify (as collect's). */
    public const GATE_KINDS = ['scope', 'approve', 'mockup', 'design-review'];
    /** The design gate's call kinds (#628 R4): started once per change of the ticket's design records a day, not once a day. */
    public const DESIGN_KINDS = ['mockup', 'design-review'];
    /** A mirrored session's incident carries this and its call kind in its role column ("session · apply"), so it counts with that kind's (#1136 move 7967). */
    public const SESSION_ROLE = 'session · ';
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
        ['0164', 'Public data and repository files only: never a member\'s or owner\'s private data in a prompt.', 'decisions/0164', ['collect', 'scope', 'approve', 'mockup', 'design-review', 'release-review']],
        ['R3/R20', 'The ADR manager\'s check first: git grep this repository\'s decisions/, faq.md and the live mirror for what the ticket\'s words name, and cite what is set (file and section). Never invent a goal, a Done when, a decision or a verdict: what is not set is said as a question.', 'CLAUDE.md R3, R3a, R20', ['scope', 'approve', 'release-review']],
        ['0180 §8', 'Design before build: the mockup is drawn from the ticket\'s Done when in the brand\'s CSS and the site\'s components (design/css-theme-brand.md, the live mirror\'s css/), at 1280 and 390; it shows every state the change has (empty, failure, recovery), and only what the ticket changes.', 'decisions/0180 §8 and its note of 2026-12-03; DesignGate; CLAUDE.md R7, R17', ['mockup', 'design-review']],
        ['R17/R23/R24', 'The page standards a mockup keeps and a review checks: below 768px cards edge to edge, no sideways scroll at 390, brand SVG icons (never emoji), no breadcrumbs, filters as one dropdown; one button per task where it is shown; no browser dialogs.', 'CLAUDE.md R17, R23, R24; decisions/0058 §11', ['mockup', 'design-review', 'release-review']],
        ['0179/0180', 'Only within the role\'s authority: Tier 3 its lane manager, Tier 4 the executive over the lane (the CFO for money) with the Prior Ruling Check; a Founder ruling (Tier 5) is never given by a call: its verdict is "tier 5" and the CEO takes it to Jason as a Decision Brief.', 'decisions/0179; decisions/0180 §1, §4 and its note of 2026-12-02', ['approve', 'release-review']],
        ['A7', 'A release on staging is reviewed for its effect: what its after look shows against its before look, never only its files. Each review is one record on the ticket, in the exact words the release waits for; a role reviews only what it checks.', 'Jason\'s ruling of 2026-12-11, #1014 move 6005; Releases::agentGate', ['release-review']],
    ];
    /** Tests set this to stand in for GitHub: fn (string $event, array $payload): string ('' when asked). */
    public static $sender = null;
    /** Tests set this to stand in for main's files in a Batch-lane job (#2032): fn (string $path): ?string. */
    public static $docs = null;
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
        $w = self::start($pdo, (int) $r['id'], 'apply');
        // #1136 r4: a Ready ticket whose apply doesn't start says why on the ticket, once a day (R26: the drain's hourly offer was silent, and
        // #51, #222, #224, #237 sat Ready to run with no call and no reason from 18:56 UTC on 2026-12-11)
        if ($w !== '' && !str_starts_with($w, 'Taken meanwhile')) self::sayOnce($pdo, (int) $r['id'], 'Apply call not started: ', $w);
        return $w;
    }

    /**
     * A wait said on the ticket ($prefix . $why), as the Project Manager's decision record: once a day while it stays the same, and again
     * whenever the reason changes (#1136 r14, R26: #222, #370 and #698 were said "escalated" at 04:50 UTC; from 05:26 each waited on a
     * held file instead and the ticket still showed the old reason, so nobody could see why no call started). Never throws.
     */
    public static function sayOnce(PDO $pdo, int $id, string $prefix, string $why): void
    {
        try {
            $body = $prefix . mb_substr($why, 0, 400);
            $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND at >= ? AND body LIKE ? ORDER BY id DESC LIMIT 1"); $st->execute([$id, gmdate('Y-m-d') . ' 00:00:00', $prefix . '%']);
            $last = $st->fetchColumn();
            if ($last === false || (string) $last !== $body) QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', $body, 'project-manager');
        } catch (Throwable $x) { error_log('say once #' . $id . ': ' . $x->getMessage()); }
    }

    /**
     * #1136 r4 (CEO, 2026-12-11: "apply for a site-file ticket"): a Building ticket with no fetched batch answer is built from its own plan,
     * when its scope names its files and it carries a build brief, and no draft of it is out (its answer is applied when it comes). '' when
     * the apply may start from the brief, else why not. Before this, decide() refused every such ticket ("no fetched batch answer to apply")
     * and the stall step found no call to fit (stallKind), so a planned ticket waited for a draft nothing asked for.
     */
    public static function briefApply(PDO $pdo, array $t): string
    {
        if (trim((string) ($t['build_brief'] ?? '')) === '') return 'no fetched batch answer to apply, and no build brief to build from';
        if (!self::scopeOf(self::planText($pdo, $t))) return 'no fetched batch answer to apply, and its plan names no file to build';
        try {
            $tb = class_exists('Database') && method_exists('Database', 't') ? Database::t('ai_batches') : 'ai_batches';
            $st = $pdo->prepare("SELECT COUNT(*) FROM $tb WHERE ticket = ? AND status IN ('sending', 'sent')"); $st->execute([(int) $t['id']]);
            if ((int) $st->fetchColumn() > 0) return 'a draft of it is out: its batch answer is applied when it comes';
        } catch (Throwable $x) {}
        return '';
    }

    /** Pure (#1136 r11): DraftCheck::applyGate's refusal is its draft's check refusing the draft (questions, redraft, stale), not an unchecked or high-risk one. */
    public static function draftAside(string $gate): bool
    {
        return (bool) preg_match('/^the draft\'s check was (questions|redraft|stale)\b/', $gate);
    }

    /** Every record on a ticket passes here (QueueDispatch::record): a call's outcome, a fetched answer, an answered help request. */
    public static function onRecord(PDO $pdo, int $id, string $session, string $kind, string $body): void
    {
        // A7 (#1014 move 6005): a review of an agent's held release decides it at once (R38): publish, back to the agent, or wait
        if ($kind === 'decision' && preg_match('/^(?:Design|Tier 4) review of release #(\d+):/', ltrim($body), $rm)) { try { require_once __DIR__ . '/Releases.php'; Releases::agentReviewed($pdo, (int) $rm[1]); } catch (Throwable $x) { error_log('agent review #' . $rm[1] . ': ' . $x->getMessage()); } }
        // #1136 r13 (#698): its release withdrew itself on its staging checks (Releases::selfWithdraw → GaugeTasks::relGone's record): the
        // agent's rework starts now (R38), what the checks found as its brief (reworkOf); a review's withdrawal starts its own (agentBack)
        if ($kind === 'decision' && str_starts_with(ltrim($body), 'Release withdrawn: its release ') && str_contains($body, 'was withdrawn: Withdrawn by itself: ' . self::CHECKS_FAILED) && str_contains($body, 'Back at Building')) {
            try { self::afterReview($pdo, $id); } catch (Throwable $x) { error_log('rework #' . $id . ': ' . $x->getMessage()); }
            return;
        }
        // #1136 r13: a release's byte check recorded on a ticket at Confirmation is the event its verify waits for (verifyWait)
        if ($kind === 'outcome' && !str_starts_with($session, self::AS_PREFIX) && !self::isSession($session)) {
            if (!class_exists('PmCommand')) require_once __DIR__ . '/PmCommand.php';
            if (preg_match(PmCommand::BYTE_CHECK, $body) && ($t = GaugeTasks::task($pdo, $id)) && (string) ($t['stage'] ?? '') === 'confirmation' && $t['cleared_at'] === null
                && !self::verifyCalledSince($pdo, $id, (string) ($t['stage_at'] ?? '1970-01-01 00:00:00'))) self::onLive($pdo, $id);
        }
        if (str_starts_with($session, self::AS_PREFIX)) {
            if ($kind === 'outcome') { self::outcome($pdo, $id, $session, $body);
                // #1126 r3: the call's cost against its kind's norm, the ticket's total, its kind's repeated failure (FlowGuard, 0183 §5); a guard whose cause closed lifts
                try { require_once __DIR__ . '/FlowGuard.php'; FlowGuard::onOutcome($pdo, $id, $session, $body); FlowGuard::sweep($pdo); } catch (Throwable $x) { error_log('flow guard: ' . $x->getMessage()); }
                // #1126: a call that ended frees capacity: the Delayed tickets start now, the highest priority first (R38: the event, never a timer)
                try { self::resumeDelayed($pdo); } catch (Throwable $x) { error_log('resume delayed: ' . $x->getMessage()); } }
            elseif ($kind === 'decision') self::verdict($pdo, $id, $session, $body);
            return;
        }
        // sessions mirror the agents (#1136 move 7967): a session's outcome record under a call kind's role is handled as that call's
        if ($kind === 'outcome' && self::isSession($session)) { self::sessionOutcome($pdo, $id, $session, $body); return; }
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

    // ---- the release reviews (#1136 r7; CEO at Jason's direction, 2026-12-12: "agents must handle the release reviews themselves") ----------
    // Releases::agentGate holds an agent's release on staging for the Design reviewer's and its Tier 4 executive's reviews (Jason's ruling,
    // #1014 move 6005). The hold is the event (R38): onReviewHold starts one release-review call that acts as each role still due and records
    // exactly the line agentGate reads. "changes" withdraws the release (Releases::agentBack) and onReviewChanges starts the agent's rework (an
    // apply call with the changes as its brief); the resend carries the passed reviews and is reviewed only for what was asked (#534's fast
    // path). "tier 5" is never decided by a call: agentGate keeps it held and the Decision Brief goes to the CEO (Releases::briefFor).

    /** A site_release_settings value, or null when none (or the table can't be read). */
    public static function setting(PDO $pdo, string $k): ?string
    {
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute([$k]); $v = $st->fetchColumn(); return $v === false ? null : (string) $v; }
        catch (Throwable $x) { return null; }
    }

    private static function putSetting(PDO $pdo, string $k, string $v): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS site_release_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute([$k, $v]);
    }

    /** Pure: the reviews due, as the call's record names them ("design, CIO"). */
    public static function dueSig(array $d): string
    {
        $o = []; if (isset($d['due']['design'])) $o[] = 'design'; if (isset($d['due']['exec'])) $o[] = (string) $d['due']['exec'];
        return implode(', ', $o);
    }

    /** The reviews ticket $id's held release waits for, as its hold last stored them (Releases::reviewsDue's shape), or null. */
    public static function reviewDue(PDO $pdo, int $id): ?array
    {
        $d = json_decode((string) self::setting($pdo, 'reviewdue:' . $id), true);
        return is_array($d) && (int) ($d['rid'] ?? 0) > 0 ? $d : null;
    }

    /**
     * A held release's reviews ($d: Releases::reviewsDue): its release-review call starts at once, once per release and reviews due; a call of
     * the same set that ended without its records (failed, lost) may start again within decide()'s limits ($retry: the lost call's retry). ''
     * when a call started, else why not.
     */
    public static function onReviewHold(PDO $pdo, array $d, bool $retry = false): string
    {
        $tk = (int) ($d['ticket'] ?? 0); $rid = (int) ($d['rid'] ?? 0);
        if ($tk < 1 || $rid < 1) return 'not an agent\'s release';
        if (empty($d['due'])) return 'no review is due (passed, or a Founder ruling waits)';
        if (!self::on($pdo)) return 'task calls are switched off';
        self::putSetting($pdo, 'reviewdue:' . $tk, (string) json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ? ORDER BY id DESC LIMIT 1");
        $st->execute([$tk, 'Called a task session (release-review, call % for release #' . $rid . ' (' . self::dueSig($d) . ')%']);
        if (!$retry && preg_match('/^Called a task session \(release-review, call (\S+)\)/', (string) $st->fetchColumn(), $m)) {
            $call = $m[1]; $o = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'outcome' AND body LIKE ? ORDER BY id DESC LIMIT 1"); $o->execute([$tk, 'Task call ' . $call . ':%']);
            $out = self::parseOutcome((string) $o->fetchColumn());
            if (!$out) return 'its review call ' . $call . ' is running';
            if ($out[1] === 'done') return 'its review call ' . $call . ' was made for these reviews';
        }
        return self::start($pdo, $tk, 'release-review');
    }

    /** Pure: a release-review call's ask, lines: "rid|zip|area", "resend|rid|zip|asked" (or "resend|"), "visitor|…", then "design|Design reviewer" and/or "exec|<executive>". */
    public static function reviewAskText(array $d): string
    {
        $L = [(int) $d['rid'] . '|' . (string) ($d['zip'] ?? '') . '|' . (string) ($d['area'] ?? '')];
        $rs = $d['resend'] ?? null; $L[] = $rs ? 'resend|' . (int) $rs['rid'] . '|' . (string) ($rs['zip'] ?? '') . '|' . str_replace("\n", ' ', (string) ($rs['asked'] ?? '')) : 'resend|';
        $v = $d['visitor'] ?? null; $L[] = 'visitor|' . ($v === null ? 'its after look didn\'t say which views changed: treated as changing pages for visitors' : str_replace("\n", ' ', implode('; ', (array) $v)));
        foreach (['design', 'exec'] as $k) if (isset($d['due'][$k])) $L[] = $k . '|' . str_replace("\n", ' ', (string) $d['due'][$k]);
        return implode("\n", $L);
    }

    /** Pure: the release-review call's section of its brief (briefFrom's 3a), from its ask. */
    public static function reviewBrief(int $id, string $ask, string $q, string $by): array
    {
        $A = explode("\n", $ask); [$rid, $zip, $area] = array_pad(explode('|', $A[0] ?? '', 3), 3, '');
        $rs = array_pad(explode('|', $A[1] ?? 'resend|', 4), 4, ''); $vis = preg_replace('/^visitor\|/', '', $A[2] ?? '');
        $due = []; foreach (array_slice($A, 3) as $l) { $p = explode('|', $l, 2); if (count($p) === 2) $due[$p[0]] = $p[1]; }
        $ba = 'site-audit/results/beforeafter/' . $rid; $L = ['', '3a. The review (what this release-review call is for; Releases::agentGate, Jason\'s ruling of 2026-12-11, #1014 move 6005)'];
        $L[] = '- Release #' . $rid . ' (' . ($zip !== '' ? $zip : 'its zip') . ') waits on staging for: ' . implode(' and ', array_map(fn ($k, $w) => $k === 'design' ? 'the Design reviewer\'s review' : 'the ' . $w . '\'s Tier 4 review', array_keys($due), $due)) . '. It is ticket #' . $id . '\'s agent build' . ($area !== '' ? ', and it touches a high-risk territory (' . $area . ')' : '') . '. What its after look changed for visitors: ' . ($vis !== '' ? $vis : 'none said') . '.';
        $L[] = '- Its files and words: releases/inbox/' . $zip . ' and deliveries/' . preg_replace('/\.zip$/', '', $zip) . '.json on main (release.json: what it changes and why), the newest live copy of each file in the mirror (traverse-3way-sync/). Its looks: ' . $ba . '.json (the before-and-after verdict) and ' . $ba . '/ (or site-audit/results/beforeafter/screens/' . $rid . '/: <page>-1280-before.jpg, -1280-after.jpg, -390-before.jpg, -390-after.jpg); Read the images.';
        if ($rs[1] !== '') $L[] = '- A resend: it replaces release #' . $rs[1] . ' (' . $rs[2] . '), withdrawn when its review asked: ' . mb_strimwidth(trim($rs[3]), 0, 1200, '…') . ' Review only that (#534\'s resend fast path): compare its files with releases/inbox/' . $rs[2] . ' and judge whether what was asked is done and nothing else changed; the reviews of #' . $rs[1] . ' that passed carry over and are not given again.';
        if (isset($due['design'])) {
            $L[] = '- As the Design reviewer: check what visitors see, at 1280 and at 390, before against after, against decisions/0058 (§11 card anatomy and the phone layout, §20-21 content pages), CLAUDE.md R17 (no sideways scroll at 390, brand SVG icons, cards edge to edge below 768px) and R23-R24, and that its words are true (a FAQ entry or a label promises only what the site does, R16). Only what your role checks.';
            $L[] = '  Record exactly: ' . $q . ' decision' . $by . ' --role design-reviewer --note "Design review of release #' . $rid . ': pass|changes — <what you checked at 1280 and 390; for changes, exactly what to change>"';
        }
        if (isset($due['exec'])) {
            $L[] = '- As the ' . $due['exec'] . ', Tier 4: the Prior Ruling Check: git grep decisions/ (and faq.md) for rulings on what its files touch' . ($area !== '' ? ' (' . $area . ')' : '') . ', cite each by file and section, and check the change keeps them; within your authority (decisions/0179, 0180 §1, §4). "changes" says exactly what to change; "tier 5" when it needs a Founder ruling (a new rule, a money policy, the mission): never decided here, the CEO takes it to Jason as a Decision Brief. Real money keeps its person\'s check (R29).';
            $L[] = '  Record exactly: ' . $q . ' decision' . $by . ' --role "' . $due['exec'] . '" --note "Tier 4 review of release #' . $rid . ': pass|changes|tier 5 — Prior Ruling Check: <ADR §>; <why>"';
        }
        $L[] = '- The site acts on each record at once: both passed, it publishes by itself; "changes" withdraws it and the agent\'s rework starts with your words as its brief; "tier 5" keeps it held for the Founder. Never record a review for a role not named here.';
        return $L;
    }

    /** Whether review call $session recorded a review of a release on ticket $id (its evidence). */
    public static function reviewed(PDO $pdo, int $id, string $session): bool
    {
        $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND session = ? AND kind = 'decision'"); $st->execute([$id, $session]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $b) if (preg_match(self::REVIEW_LINE, ltrim((string) $b))) return true;
        return false;
    }

    /**
     * A review sent release $rid back (Releases::agentBack, after it withdrew it): the reviews that passed are kept for its resend
     * (Releases::carried), and the agent's rework starts now when the ticket is free, else when the review call that asked ends (outcome).
     */
    public static function onReviewChanges(PDO $pdo, int $tk, int $rid, string $zip, string $what, array $pass, array $paths): string
    {
        self::putSetting($pdo, 'reviewcarry:' . $tk, (string) json_encode(['rid' => $rid, 'zip' => $zip, 'what' => mb_substr($what, 0, 1200), 'pass' => $pass, 'files' => array_values($paths)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        try { $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute(['reviewdue:' . $tk]); } catch (Throwable $x) {}
        $t = GaugeTasks::task($pdo, $tk);
        if ($t && trim((string) ($t['session'] ?? '')) !== '') return 'the rework starts when ' . $t['session'] . ' ends';
        return self::afterReview($pdo, $tk);
    }

    /** The rework due on ticket $id: its newest "Release #N withdrawn: … Back to the agent" with no apply call since, ['rid', 'zip', 'what'], or null. */
    /**
     * #1136 r12: the failed verify a ticket at Building is being reworked for (onVerifyFailed's decision, made when it came back to
     * Building), for every apply call while it stays there, not only the first (reworkOf is the once-only start): #370's and #372's
     * next calls would otherwise get a plain brief apply with no word of what the verify found. ['call', 'zip', 'what'] or null.
     */
    public static function verifyRework(PDO $pdo, int $id): ?array
    {
        $t = GaugeTasks::task($pdo, $id); if (!$t || (string) ($t['stage'] ?? '') !== 'building') return null;
        $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ? AND at >= ? ORDER BY id DESC LIMIT 1");
        $st->execute([$id, self::VERIFY_BACK . '%Back to the agent%', (string) ($t['stage_at'] ?? '1970-01-01 00:00:00')]);
        if (!preg_match('/^' . preg_quote(self::VERIFY_BACK, '/') . '(\S+) on (\S*) found: (.*?)\.? Back to the agent/su', (string) $st->fetchColumn(), $m)) return null;
        return ['call' => $m[1], 'zip' => $m[2] === '-' ? '' : $m[2], 'what' => trim($m[3])];
    }

    /** #1136 r12: the commit a failed verify's rework landed on main as evidence for the live release (landed()), when the ticket is back at Confirmation on it; else ''. */
    public static function evidenceOf(PDO $pdo, int $id): string
    {
        require_once __DIR__ . '/DraftCheck.php';
        $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'release' AND body LIKE ? AND id > COALESCE((SELECT MAX(id) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ?), 0) ORDER BY id DESC LIMIT 1");
        $st->execute([$id, DraftCheck::ON_MAIN . '%' . self::EVIDENCE . '%', $id, self::VERIFY_BACK . '%Back to the agent%']);
        return preg_match('/^' . preg_quote(DraftCheck::ON_MAIN, '/') . '([0-9a-f]{7,40})/', (string) $st->fetchColumn(), $m) ? $m[1] : '';
    }

    /** The words of a rework's evidence record (landed(), evidenceOf()). */
    public const EVIDENCE = ' — evidence for its live release ';

    public static function reworkOf(PDO $pdo, int $id): ?array
    {
        $q = function (string $like) use ($pdo, $id) { $st = $pdo->prepare("SELECT id, body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ? ORDER BY id DESC LIMIT 1"); $st->execute([$id, $like]); return $st->fetch(PDO::FETCH_ASSOC) ?: null; };
        $b = $q('Release #% withdrawn: %Back to the agent%');
        // #1136 r13 (#698): a release its checks on staging withdrew by themselves (Releases::selfWithdraw) left only GaugeTasks::relGone's
        // record ("Release withdrawn: its release <zip> (release #N) was withdrawn: Withdrawn by itself…Back at Building"), which no rework
        // read: #559 was withdrawn at 05:38 UTC and #698 sat at Building with no rework. It is that release's rework, as a review's is.
        $g = $q('Release withdrawn: its release % was withdrawn: Withdrawn by itself: ' . self::CHECKS_FAILED . '%Back at Building%');
        if ($g && preg_match('/^Release withdrawn: its release (\S+) \(release #(\d+)\) was withdrawn: (.*?)\.? Back at Building/su', (string) $g['body'], $gm) && (!$b || (int) $g['id'] > (int) $b['id']))
            $b = ['id' => $g['id'], 'body' => 'Release #' . $gm[2] . ' withdrawn: ' . preg_replace('/^Withdrawn by itself: /', '', trim($gm[3])) . '. Back to the agent', 'zip' => $gm[1]];
        $v = $q(self::VERIFY_BACK . '%Back to the agent%');   // #1136 r11: a failed verify's rework (onVerifyFailed)
        if ($v && (!$b || (int) $v['id'] > (int) $b['id'])) {
            $a = $q('Called a task session (apply,%'); if ($a && (int) $a['id'] > (int) $v['id']) return null;
            if (!preg_match('/^' . preg_quote(self::VERIFY_BACK, '/') . '\S+ on (\S*) found: (.*?)\.? Back to the agent/su', (string) $v['body'], $m)) return null;
            return ['rid' => 0, 'zip' => $m[1] === '-' ? '' : $m[1], 'what' => trim($m[2])];
        }
        if (!$b) return null;
        $a = $q('Called a task session (apply,%'); if ($a && (int) $a['id'] > (int) $b['id']) return null;
        if (!preg_match('/^Release #(\d+) withdrawn: (.*?)\.? Back to the agent/su', (string) $b['body'], $m)) return null;
        $c = json_decode((string) self::setting($pdo, 'reviewcarry:' . $id), true);
        $zip = is_array($c) && (int) ($c['rid'] ?? 0) === (int) $m[1] ? (string) ($c['zip'] ?? '') : (string) ($b['zip'] ?? '');
        if ($zip === '') { try { $z = $pdo->prepare('SELECT zip_name FROM site_releases WHERE id = ?'); $z->execute([(int) $m[1]]); $zip = (string) $z->fetchColumn(); } catch (Throwable $x) {} }   // #1136 r13: a check's withdrawal carries no review
        return ['rid' => (int) $m[1], 'what' => trim($m[2]), 'zip' => $zip];
    }

    /** The rework, when one is due and the ticket is free: back to Building (its release withdrawn) and its apply call. '' when it started. */
    public static function afterReview(PDO $pdo, int $id): string
    {
        if (!self::reworkOf($pdo, $id)) return 'no rework due';
        GaugeTasks::advanceOne($pdo, $id);
        $t = GaugeTasks::task($pdo, $id); if (!$t) return 'No ticket #' . $id . '.';
        return self::onReady($pdo, $t);
    }

    /** #1136 r11: a failed verify's record, the rework's brief: "Verify call <call> on <zip> found: <what>. Back to the agent: …". */
    public const VERIFY_BACK = 'Verify call ';

    /**
     * #1136 r11 (the CEO, 2026-12-12: "a failed verify should start the rework: an apply call with the failure as its brief"). Verify call
     * $call found the ticket's live release short of its Done when: the ticket goes back to Building (its release stays live; the rework is
     * a new build on top of it) and an apply call starts whose brief is what the verify found. Before this a failed verify raised a help
     * request that only a session's answer moved (#367, #370 and #372 at 03:27-03:30 UTC: no call followed). Checked first, so a ticket
     * that can't take an apply now (outside the proving set, under review, escalated, a session on it) never moves. '' when the apply
     * started, else why not. Never throws.
     */
    public static function onVerifyFailed(PDO $pdo, int $id, string $call, string $detail, string $pm): string
    {
        try {
            $t = GaugeTasks::task($pdo, $id); if (!$t) return 'No ticket #' . $id . '.';
            if (!in_array((string) ($t['stage'] ?? ''), ['implementation', 'confirmation'], true)) return 'not at Implementation or Confirmation';
            if (trim((string) ($t['session'] ?? '')) !== '') return 'a session has it';
            if (!self::on($pdo)) return 'task calls are switched off';
            require_once __DIR__ . '/QueueReview.php';
            if (($w = QueueReview::outsideSet($id)) !== '' || ($w = self::underReview($pdo, $t)) !== '') return $w;
            if (self::failures($pdo, $id) >= self::MAX_FAILS) return 'escalated: ' . self::MAX_FAILS . ' apply or verify calls failed on it since its last resolution (decisions/0182 §2.4)';
            if (!self::isRole(trim((string) ($t['owner'] ?? '')))) return 'its owner is not a role (a person has it)';
            $zip = trim((string) ($t['rel'] ?? ''));
            $what = trim((string) preg_replace('/\s*·?\s*\(cost \$.*$/su', '', $detail)); if ($what === '') $what = 'its Done when was not shown on live';
            // #1136 r14: the release is cleared before the move. The move's own event reads the ticket's moves (advanceOne): with its live,
            // byte-checked release still named it went straight back to Confirmation and closed as Done in the same second (#13 at 05:43:40
            // UTC, verify 13-261212053858 failed), and Done's guard read verifies only from that new Confirmation
            $pdo->prepare("UPDATE control_gauge_tasks SET rel = '' WHERE id = ? AND rel = ?")->execute([$id, $zip]);
            GaugeTasks::move($pdo, $id, 'building', $pm, 'verify call ' . $call . ' failed: the rework is built on top of its live release (#1136 r11)');
            QueueDispatch::record($pdo, $id, $pm, 'decision', mb_substr(self::VERIFY_BACK . $call . ' on ' . ($zip !== '' ? $zip : '-') . ' found: ' . $what, 0, 1400) . '. Back to the agent: a fixed build on top of the live release answers it (#1136 r11).', 'project-manager');
            $t = GaugeTasks::task($pdo, $id); if (!$t) return 'No ticket #' . $id . '.';
            return self::onReady($pdo, $t);
        } catch (Throwable $x) { error_log('verify rework #' . $id . ': ' . $x->getMessage()); return 'error: ' . $x->getMessage(); }
    }

    /** Pure: an owner that is a role ("system · …"), as QueueDispatch::isRole. */
    private static function isRole(string $owner): bool { return str_starts_with($owner, 'system · '); }

    /**
     * #1136 r11: the drain's step: a failed verify's open help request ("Help request: task call <call> ended (failed)") on a ticket still
     * at Implementation or Confirmation becomes its rework (onVerifyFailed): the request is answered by it. Lines for the drain's run.
     */
    public static function reworkSweep(PDO $pdo, int $limit = 10): array
    {
        $out = array_merge(self::reopenSweep($pdo), self::waitSweep($pdo));   // #1136 r13: a Done its failed verify should have held reopens; a verify waiting for its recurring run starts once it is due
        $st = $pdo->query("SELECT q.id, q.task_id, q.body FROM control_ticket_sessions q JOIN control_gauge_tasks g ON g.id = q.task_id WHERE q.kind = 'question' AND q.answered_at IS NULL
            AND q.body LIKE 'Help request: task call % ended (failed)%' AND g.stage IN ('implementation', 'confirmation') AND g.session = '' AND g.cleared_at IS NULL AND g.undone_at IS NULL ORDER BY q.id DESC LIMIT " . (int) $limit);
        $seen = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $q) {
            $id = (int) $q['task_id']; if (isset($seen[$id])) continue; $seen[$id] = 1;
            if (!preg_match('/^Help request: task call (\S+) ended/', (string) $q['body'], $m) || self::callKind($pdo, $id, $m[1]) !== 'verify') continue;
            $o = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'outcome' AND body LIKE ? ORDER BY id DESC LIMIT 1"); $o->execute([$id, 'Task call ' . $m[1] . ':%']);
            $oc = self::parseOutcome((string) $o->fetchColumn()); if (!$oc || $oc[1] !== 'failed' || self::machinery($oc[2]) !== '') continue;
            $pdo->prepare('UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE id = ? AND answered_at IS NULL')->execute([(int) $q['id']]);
            $w = self::onVerifyFailed($pdo, $id, $m[1], $oc[2], QueueDispatch::pm($pdo));
            if ($w !== '' && !str_starts_with($w, 'Taken meanwhile') && (string) (GaugeTasks::task($pdo, $id)['stage'] ?? '') !== 'building') { $pdo->prepare('UPDATE control_ticket_sessions SET answered_at = NULL WHERE id = ?')->execute([(int) $q['id']]); }   // it didn't move: the request stays open
            $out[] = 'Task #' . $id . ': verify call ' . $m[1] . ' failed: ' . ($w === '' ? 'its rework apply started' : 'rework not started: ' . mb_substr($w, 0, 160)) . '.';
        }
        return $out;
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
            // #1136 r13: a verify starts on the event that makes its Done when visible, never before (R20: "live" only when synced and
            // byte-checked; R38: an event, not a timer): its release's byte check (#708's verify read the mirror before its sync), and the
            // next run of a recurring job its Done when names (#13's "every hourly job runs each hour", read 5 minutes after Live)
            if (($wt = self::verifyWait($pdo, $t)) !== null) { self::sayOnce($pdo, $id, $wt[0], $wt[1]); return $wt[0] . $wt[1]; }
            $w = self::start($pdo, $id, 'verify');
            if ($w !== '') {
                $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND at >= ? AND body LIKE 'Verify call not started%'"); $st->execute([$id, gmdate('Y-m-d') . ' 00:00:00']);
                if ((int) $st->fetchColumn() === 0) QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Verify call not started: ' . mb_substr($w, 0, 400), 'project-manager');
            }
            return $w;
        } catch (Throwable $x) { error_log('verify on live #' . $id . ': ' . $x->getMessage()); return 'error: ' . $x->getMessage(); }
    }

    /** #1136 r13: the waits a verify call keeps (verifyWait), as said on the ticket (sayOnce, once a day each). */
    public const WAIT_BYTE = 'Verify call waits for its release\'s byte check: ';
    public const WAIT_RUN = 'Verify call waits for the next run: ';
    /** #1136 r13: a verify call that ran before what its Done when needs could be seen (onVerifyEarly): not a failure. */
    public const VERIFY_EARLY = 'Verify call ran too early: ';
    /** #1136 r13: the words of a release its checks on staging withdrew (Releases::selfWithdraw's note), as its rework reads them (reworkOf, onRecord). */
    public const CHECKS_FAILED = 'its checks on staging failed';

    /**
     * Pure (#1136 r13, #13): how long after Live a Done when that names a recurring run can first be seen, in seconds (the run's period
     * plus 10 minutes for the run itself and its record), or 0 when it names none. "Every hourly job runs each hour" → 70 minutes.
     */
    public static function recurringWait(string $doneWhen): int
    {
        $d = mb_strtolower($doneWhen);
        if (preg_match('/\b(hourly|each hour|every hour|once an hour|per hour)\b/u', $d)) return 3600 + 600;
        if (preg_match('/\b(daily|nightly|each day|every day|once a day|each night|every night)\b/u', $d)) return 86400 + 600;
        if (preg_match('/\b(weekly|each week|every week|once a week)\b/u', $d)) return 7 * 86400 + 600;
        return 0;
    }

    /** #1136 r13: when ticket $t's release went live (its site_releases row), else when it reached its stage; a Unix time. */
    public static function liveAt(PDO $pdo, array $t): int
    {
        $rel = trim((string) ($t['rel'] ?? '')); $at = '';
        if ($rel !== '') foreach (['live_at', 'at'] as $col) {   // the site's own table has live_at (Releases::ensure); a bare one, at
            try { $st = $pdo->prepare("SELECT $col FROM site_releases WHERE zip_name = ? AND state = 'live' ORDER BY id DESC LIMIT 1"); $st->execute([$rel]); $at = (string) $st->fetchColumn(); break; } catch (Throwable $x) {}
        }
        if ($at === '') $at = (string) ($t['stage_at'] ?? '');
        $ts = $at !== '' ? strtotime($at . ' UTC') : false;
        return $ts ?: time();
    }

    /**
     * #1136 r13: when ticket $id's byte check was first recorded on it at or after $since (PmCommand::BYTE_CHECK, ReleaseWatch's outcome),
     * a Unix time; 0 when none. $since: its release's Live (liveAt), so a rework's release never counts its earlier release's byte check.
     */
    public static function byteCheckedAt(PDO $pdo, int $id, int $since = 0): int
    {
        if (!class_exists('PmCommand')) require_once __DIR__ . '/PmCommand.php';
        $st = $pdo->prepare("SELECT body, at FROM control_ticket_sessions WHERE task_id = ? AND kind IN ('result', 'release', 'outcome') AND at >= ? ORDER BY id"); $st->execute([$id, gmdate('Y-m-d H:i:s', max(0, $since))]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $x) if (preg_match(PmCommand::BYTE_CHECK, (string) $x['body'])) return (int) strtotime((string) $x['at'] . ' UTC');
        return 0;
    }

    /**
     * #1126 (#372, the CEO 2026-12-12): from when a verify's run wait counts (jobWait, the recurring wait): its release's Live (liveAt), or,
     * when a verify on this ticket failed since that Live and the ticket came back to Confirmation (a rework: a fixed build or an
     * evidence-only landing, TaskCall::landed), its latest Confirmation. A run before it is the one the failed verify already judged:
     * #372's verify 372-261212153002 failed on the Dec 12 nightly, its evidence-only rework came back at 15:41 UTC, and a verify then
     * would read that same nightly again. A Unix time.
     */
    public static function waitSince(PDO $pdo, array $t): int
    {
        $live = self::liveAt($pdo, $t); $conf = (string) ($t['stage_at'] ?? '');
        $c = $conf !== '' ? (int) strtotime($conf . ' UTC') : 0; if ($c <= $live) return $live;
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ? AND body LIKE ? AND at >= ?");
            $st->execute([(int) $t['id'], self::VERIFY_BACK . '%', '%Back to the agent%', gmdate('Y-m-d H:i:s', $live)]);
            return (int) $st->fetchColumn() > 0 ? $c : $live;
        } catch (Throwable $x) { return $live; }
    }

    /** #1126 r5: the scheduled jobs (Scheduler::JOBS keys) a Done when names, in order. Pure. */
    public static function jobsNamed(string $doneWhen): array
    {
        if (!class_exists('Scheduler')) require_once __DIR__ . '/Scheduler.php';
        $out = [];
        foreach (array_keys(Scheduler::JOBS) as $k) if (preg_match('/(?<![a-z0-9_])' . preg_quote($k, '/') . '(?![a-z0-9_])/i', $doneWhen)) $out[] = $k;
        return $out;
    }

    /**
     * #1126 (#372): the scheduled jobs a verify's Done when means: those it names by key (jobsNamed), else those whose title it names
     * (three words or more, past its "Area: " prefix and a leading "the") where it names a recurring run (recurringWait): #372's "The nightly full pass runs clean" means
     * staging_night_tick, "Staging: the nightly full pass", and was waited on a whole day instead of that run's event. The plan gate
     * still asks a new Done when for the key (GaugeTasks::doneWhenJob). Pure.
     */
    public static function jobsMeant(string $doneWhen): array
    {
        $k = self::jobsNamed($doneWhen); if ($k !== [] || self::recurringWait($doneWhen) === 0) return $k;   // by title only where it names a recurring run
        $d = ' ' . preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($doneWhen)) . ' '; $out = [];
        foreach (Scheduler::JOBS as $key => $j) {
            $title = mb_strtolower((string) ($j[0] ?? '')); if (str_contains($title, '(stopped)')) continue;
            $title = preg_replace('/^[^:]{1,40}:\s*/', '', $title); $title = trim((string) preg_replace('/[^a-z0-9]+/', ' ', (string) preg_replace('/^the\s+/', '', $title)));
            if (count(explode(' ', $title)) >= 3 && str_contains($d, ' ' . $title . ' ')) $out[] = $key;
        }
        return $out;
    }

    /**
     * #1126 r5 (0183's note item 6): the wait of a verify whose Done when names scheduled jobs, or null when it names none or each has run
     * (and finished) since Live. The first time, each job that can run on demand is woken (Dispatcher::wake: the next Fast run starts it);
     * a heavy one waits for its own run, said as Delayed on a named event. Kept as verifyjob:<id> for the drain's waitSweep.
     */
    public static function jobWait(PDO $pdo, array $t): ?array
    {
        $id = (int) $t['id']; $jobs = self::jobsMeant((string) ($t['done_when'] ?? '')); if ($jobs === []) return null;
        // #1200 (move 17580 on live): job_runs.started_at is written with NOW(), the database's own clock (Arizona on the host), never UTC; Live
        // is a Unix time. Compared in the database's clock (UNIX_TIMESTAMP, as Dispatcher::measure reads it), or no run counted until ~7 hours after Live
        $since = self::waitSince($pdo, $t) - 120; $left = [];   // #1126 (#372): a rework's verify counts only runs after its latest Confirmation
        foreach ($jobs as $j) {
            try { $st = $pdo->prepare('SELECT COUNT(*) FROM ' . Database::t('job_runs') . ' WHERE job = ? AND finished_at IS NOT NULL AND UNIX_TIMESTAMP(started_at) >= ?'); $st->execute([$j, $since]); if ((int) $st->fetchColumn() === 0) $left[] = $j; }
            catch (Throwable $x) { $left[] = $j; }
        }
        if (!class_exists('Dispatcher')) require_once __DIR__ . '/Dispatcher.php';
        // a scheduler's own job runs only while the one call is on (Dispatcher::mode 'run'): off, no run is coming, so the verify isn't held for it
        // and judges its Done when as it is (R26: never a wait with no end)
        if (array_intersect($left, Dispatcher::SELF) && Dispatcher::mode($pdo) !== 'run') $left = array_values(array_diff($left, Dispatcher::SELF));
        // #372 (0183 §6, move 10369: Confirm runs the job at once): a heavy job with a scoped stand-in (Dispatcher::STAND_IN, the same code
        // path over a few tables) is run at once through it and counts by the stand-in's finished pass; the heavy run stays the audit after Done
        $stood = [];
        foreach ($left as $j) {
            $si = Dispatcher::STAND_IN[$j] ?? ''; if ($si === '') continue;
            try { $st = $pdo->prepare('SELECT COUNT(*) FROM ' . Database::t('job_runs') . " WHERE job = ? AND finished_at IS NOT NULL AND note NOT LIKE '%tries again%' AND UNIX_TIMESTAMP(started_at) >= ?"); $st->execute([$si, $since]); $ran = (int) $st->fetchColumn() > 0; }
            catch (Throwable $x) { $ran = false; }
            if ($ran) { $left = array_values(array_diff($left, [$j])); continue; }
            Dispatcher::askScoped($pdo); $stood[$j] = $si;
        }
        if ($left === []) { try { $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute(['verifyjob:' . $id]); } catch (Throwable $x) {} return null; }
        // the scheduler's own jobs (Dispatcher::SELF: scheduler_call, every minute once switched on) are in no class: they run by themselves, never heavy (#1200)
        $self = array_values(array_intersect($left, Dispatcher::SELF));
        $heavy = array_values(array_filter(array_diff($left, $self, array_keys($stood)), fn ($j) => (Dispatcher::CLASS_OF[$j] ?? 'heavy') === 'heavy'));
        $woke = '';
        try { $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['verifyjob:' . $id]); $woke = (string) $st->fetchColumn(); } catch (Throwable $x) {}
        if ($woke === '') {
            foreach (array_diff($left, $heavy, $self) as $j) Dispatcher::wake($pdo, $j);
            try { self::putSetting($pdo, 'verifyjob:' . $id, gmdate('Y-m-d H:i:s')); } catch (Throwable $x) { error_log('verify job wait #' . $id . ': ' . $x->getMessage()); }
        }
        $run = array_values(array_diff($left, $heavy, $self, array_keys($stood))); $mode = Dispatcher::mode($pdo);
        $why = 'its Done when names ' . implode(', ', $left) . ' (0183\'s note item 6)' . ($run ? ': ' . implode(', ', $run) . ' woken to run at once' . ($mode === 'run' ? ' (the dispatcher\'s next Fast run)' : ' (the dispatcher is in measure mode until #1200\'s switch, so at its next scheduled run)') : '')
            . ($self ? '; ' . implode(', ', $self) . ' runs by itself every minute once the one scheduler call is on' : '')
            . ($stood ? '; ' . implode(', ', array_map(fn ($j) => $j . ' is heavy: its scoped stand-in ' . $stood[$j] . ' (the same pass over a few tables) runs at once' . ($mode === 'run' ? ' (the dispatcher\'s next Fast run)' : ' (its own line, within 5 minutes)') . ', and the night\'s full run stays the audit after Done', array_keys($stood))) : '')
            . ($heavy ? '; Delayed on a named event: ' . implode(', ', $heavy) . ' is heavy and runs only at its own time' : '') . '. The verify call starts when each run after Live is recorded.';
        return [self::WAIT_RUN, $why];
    }

    /**
     * #372 r2 (0183 §6, move 10369): for a verify whose Done when names a heavy job with a scoped stand-in (Dispatcher::STAND_IN), the
     * stand-in's latest finished run since this Confirmation (job_runs), said for the brief: that run stands for the heavy job's in this
     * Confirmation, and a run or alarm of the heavy job from before it isn't this Confirmation's (verify 372-261212194807 failed #372 on
     * the Dec 12 night's alarm, #367's, from before #592 and its scoped run). '' when there is none.
     */
    public static function standInRuns(PDO $pdo, array $t): string
    {
        if (!class_exists('Dispatcher')) require_once __DIR__ . '/Dispatcher.php';
        $since = self::waitSince($pdo, $t) - 120; $out = [];
        foreach (self::jobsMeant((string) ($t['done_when'] ?? '')) as $j) {
            $si = Dispatcher::STAND_IN[$j] ?? ''; if ($si === '') continue;
            $r = false;
            try { $st = $pdo->prepare('SELECT started_at, finished_at, ok, note FROM ' . Database::t('job_runs') . " WHERE job = ? AND finished_at IS NOT NULL AND note NOT LIKE '%tries again%' AND UNIX_TIMESTAMP(started_at) >= ? ORDER BY id DESC LIMIT 1"); $st->execute([$si, $since]); $r = $st->fetch(PDO::FETCH_ASSOC); } catch (Throwable $x) {}
            if (!$r) continue;
            $out[] = 'Scoped run (#372, decisions/0183 §6): ' . $j . ' is heavy (1–5 am Arizona only); its scoped stand-in ' . $si . ' (the same code, StagingSync::passTable, over a few tables) ran after this Confirmation: job_runs ' . $r['started_at'] . ' to ' . $r['finished_at'] . ' (the database\'s clock), ' . ((int) $r['ok'] === 1 ? 'finished ok' : 'stopped') . ', note: "' . mb_substr((string) $r['note'], 0, 255) . '". That run stands for ' . $j . '\'s run in this Done when: judge its "runs clean" and "uses its index" by that run and its note. A run or alarm of ' . $j . ' from before ' . gmdate('Y-m-d H:i', $since + 120) . ' UTC (this Confirmation) is not this Confirmation\'s and never fails it; ' . $j . '\'s full run tonight stays the audit after Done.';
        }
        return implode(' ', $out);
    }

    /**
     * #1136 r13: what a verify call on ticket $t still waits for, [prefix, why], or null when it may start now. A named release waits for
     * its byte check (the event: ReleaseWatch's record, onRecord); a Done when that names a recurring run waits until that run is due
     * after Live (the event: the run's due time, kept as verifyat:<id> and taken by the drain, waitSweep).
     */
    public static function verifyWait(PDO $pdo, array $t): ?array
    {
        $id = (int) $t['id']; $rel = trim((string) ($t['rel'] ?? ''));
        if ($rel !== '' && self::byteCheckedAt($pdo, $id, self::liveAt($pdo, $t) - 120) === 0)
            return [self::WAIT_BYTE, $rel . ' is live, not yet synced and byte-checked; the verify call starts when the byte check is recorded here (R20; #708\'s verify read the mirror before its sync).'];
        // #1126 r5 (0183's note item 6, move 10369: "Confirm never waits on a schedule"): a Done when that names a scheduled job by its key
        // (Scheduler::JOBS) has that job run at once (Dispatcher::wake, its own safe run path) and the verify starts on the event of its run
        // recorded after Live (job_runs, read by the drain's waitSweep). A heavy job isn't run on demand: Delayed on that named event
        if (self::jobsMeant((string) ($t['done_when'] ?? '')) !== []) return self::jobWait($pdo, $t);   // its named runs, not the period, are the event
        $sec = self::recurringWait((string) ($t['done_when'] ?? ''));
        if ($sec > 0 && ($due = self::waitSince($pdo, $t) + $sec) > time()) {
            try { self::putSetting($pdo, 'verifyat:' . $id, (string) $due); } catch (Throwable $x) { error_log('verify wait #' . $id . ': ' . $x->getMessage()); }
            return [self::WAIT_RUN, 'its Done when names a recurring run, seen only once it has run after Live: the verify call starts at ' . gmdate('Y-m-d H:i', $due) . ' UTC (#13).'];
        }
        return null;
    }

    /**
     * #1136 r13: why verify call $call on ticket $id ran too early to judge its Done when ('' when it didn't): it started before its
     * release's byte check was recorded (#708: 708-261212054110 read the mirror before the sync that carried release #558), or before
     * the recurring run its Done when names was due after Live (#13: 13-261212053858, 5 minutes after Live, on "runs each hour").
     */
    public static function verifyEarly(PDO $pdo, int $id, string $call): string
    {
        if (!preg_match('/-(\d{12})$/', $call, $m) || !($d = DateTime::createFromFormat('ymdHis', $m[1], new DateTimeZone('UTC')))) return '';
        $t = GaugeTasks::task($pdo, $id); if (!$t) return '';
        $at = $d->getTimestamp(); $rel = trim((string) ($t['rel'] ?? ''));
        if ($rel !== '') { $b = self::byteCheckedAt($pdo, $id, self::liveAt($pdo, $t) - 120); if ($b === 0 || $at < $b - 60) return 'it started ' . gmdate('H:i', $at) . ' UTC, before ' . $rel . '\'s sync was byte-checked' . ($b ? ' (' . gmdate('H:i', $b) . ' UTC)' : ''); }
        $sec = self::recurringWait((string) ($t['done_when'] ?? ''));
        if ($sec > 0 && $at < ($due = self::liveAt($pdo, $t) + $sec)) return 'it started ' . gmdate('H:i', $at) . ' UTC, before the recurring run its Done when names was due after Live (' . gmdate('H:i', $due) . ' UTC)';
        return '';
    }

    /** #1136 r13: a verify call that ran too early ($why: verifyEarly) is no failure: no rework, nothing counted; its verify starts on the event. */
    public static function onVerifyEarly(PDO $pdo, int $id, string $call, string $why, string $pm): string
    {
        QueueDispatch::record($pdo, $id, $pm, 'decision', self::VERIFY_EARLY . $call . ': ' . $why . '. Not a failure: no rework and not counted; a new verify call starts when it can see its Done when (#1136 r13).', 'project-manager');
        return self::onLive($pdo, $id);
    }

    /** #1136 r13: the verify calls on ticket $id that ran too early (onVerifyEarly), as call => true: they don't stand for this Confirmation's. */
    public static function earlySet(PDO $pdo, int $id): array
    {
        $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ?"); $st->execute([$id, self::VERIFY_EARLY . '%']);
        $out = []; foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $b) if (preg_match('/^' . preg_quote(self::VERIFY_EARLY, '/') . '(\S+?):/', (string) $b, $m)) $out[$m[1]] = true;
        return $out;
    }

    /**
     * #1136 r13 (the CEO, 2026-12-12): the newest verify call on ticket $id since $since (its Confirmation) that has an outcome, when that
     * outcome is not a pass: its call id, else '' (none, or it passed). A call that ran too early (earlySet) is passed over. Done waits on it.
     */
    public static function lastVerifyFailed(PDO $pdo, int $id, string $since): string
    {
        $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Called a task session (verify, call %' AND at >= ? ORDER BY id DESC");
        $st->execute([$id, $since !== '' ? $since : '1970-01-01 00:00:00']); $early = self::earlySet($pdo, $id);
        $o = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'outcome' AND body LIKE ? ORDER BY id DESC LIMIT 1");
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $b) {
            if (!preg_match('/^Called a task session \(verify, call ([^\s)]+)\)/', (string) $b, $m) || isset($early[$m[1]])) continue;
            $o->execute([$id, 'Task call ' . $m[1] . ':%']); $oc = self::parseOutcome((string) $o->fetchColumn());
            if (!$oc) continue;   // still running, or lost: the one before it decides
            return $oc[1] === 'done' ? '' : $m[1];
        }
        return '';
    }

    /** #1136 r13: a reopened ticket's record (reopenSweep), and the setting its Done is kept in for its Undo (undoReopen). */
    public const REOPENED = 'Reopened at Confirmation: ';

    /**
     * #1136 r13 (the CEO, 2026-12-12: "Reopen #13 at Confirmation with a reason and Undo"): a proving ticket the system closed in the last
     * day while its latest verify call had failed goes back to Confirmation, open; its Done is kept (reopen:<id>) for undoReopen, and its
     * verify starts on its event (onLive: the byte check, the recurring run's due time). Lines for the drain's run.
     */
    public static function reopenSweep(PDO $pdo): array
    {
        $out = [];
        require_once __DIR__ . '/QueueReview.php';
        $st = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NOT NULL AND cleared_at > UTC_TIMESTAMP() - INTERVAL 1 DAY AND undone_at IS NULL AND COALESCE(ticket, 'work') = 'work' AND stage = 'confirmation' ORDER BY id LIMIT 40");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $id = (int) $t['id'];
            if (QueueReview::outsideSet($id) !== '' || self::setting($pdo, 'reopen:' . $id) !== null) continue;   // the proving set's tickets; once each
            // #1136 r14: its latest verify whenever it ran: #13 closed in the same second its failed verify moved it, so its Confirmation began after that verify
            if (($c = self::lastVerifyFailed($pdo, $id, '')) === '') continue;
            self::putSetting($pdo, 'reopen:' . $id, (string) json_encode(['cleared_at' => $t['cleared_at'], 'done_how' => $t['done_how'], 'call' => $c], JSON_UNESCAPED_UNICODE));
            $u = $pdo->prepare("UPDATE control_gauge_tasks SET cleared_at = NULL, done_how = '' WHERE id = ? AND cleared_at IS NOT NULL AND undone_at IS NULL"); $u->execute([$id]);
            if ($u->rowCount() < 1) continue;
            // #1136 r14: the live release that verify judged is named again when its rework's move cleared it (#13: spread-hourly-13.zip), so
            // Done waits for its byte check and a verify that passes (advance), never for steps alone as a ticket with no release
            if (trim((string) ($t['rel'] ?? '')) === '') {
                $vb = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ? ORDER BY id DESC LIMIT 1"); $vb->execute([$id, self::VERIFY_BACK . $c . ' on %']);
                if (preg_match('/^' . preg_quote(self::VERIFY_BACK . $c, '/') . ' on (\S+\.zip) found:/', (string) $vb->fetchColumn(), $vm)) $pdo->prepare("UPDATE control_gauge_tasks SET rel = ? WHERE id = ? AND rel = ''")->execute([$vm[1], $id]);
            }
            QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', mb_substr(self::REOPENED . 'it was closed at ' . $t['cleared_at'] . ' UTC ("' . $t['done_how'] . '") while its latest verify call ' . $c . ' had failed; Done waits for a verify that passes (#1136 r13). Undo: TaskCall::undoReopen(' . $id . ') puts that Done back.', 0, 1400), 'project-manager');
            // #1136 r14: that verify ran before its Done when could be seen (#13's, 5 minutes after Live on "runs each hour"): not a failure. Its
            // help request is answered (no rework from it) and the verify starts on its event, as onVerifyEarly does for a fresh outcome
            if (($early = self::verifyEarly($pdo, $id, $c)) !== '') {
                QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', self::VERIFY_EARLY . $c . ': ' . $early . '. Not a failure: no rework and not counted; a new verify call starts when it can see its Done when (#1136 r14).', 'project-manager');
                $pdo->prepare("UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body LIKE ?")->execute([$id, 'Help request: task call ' . $c . ' ended%']);
            }
            $w = self::onLive($pdo, $id);
            $out[] = 'Task #' . $id . ': reopened at Confirmation (closed while verify ' . $c . ' had failed); ' . ($w === '' ? 'its verify call started' : mb_substr($w, 0, 160)) . '.';
        }
        return $out;
    }

    /** #1136 r13: the Undo of reopenSweep: ticket $id's Done as it was (kept in reopen:<id>). '' when put back, else why not. */
    public static function undoReopen(PDO $pdo, int $id): string
    {
        $k = json_decode((string) self::setting($pdo, 'reopen:' . $id), true); if (!is_array($k) || empty($k['cleared_at'])) return 'it was not reopened by the sweep';
        $u = $pdo->prepare('UPDATE control_gauge_tasks SET cleared_at = ?, done_how = ? WHERE id = ? AND cleared_at IS NULL AND undone_at IS NULL'); $u->execute([(string) $k['cleared_at'], (string) $k['done_how'], $id]);
        if ($u->rowCount() < 1) return 'it is closed or withdrawn already';
        QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Reopen undone: its Done of ' . $k['cleared_at'] . ' UTC is back ("' . mb_substr((string) $k['done_how'], 0, 300) . '").', 'project-manager');
        return '';
    }

    /** #1136 r13: the drain's step: a verify that waits for a recurring run (verifyat:<id>) starts once that run is due. Lines for its run. */
    public static function waitSweep(PDO $pdo): array
    {
        $out = [];
        // #1126 r5: a verify waiting on a named job's run (jobWait) starts on that run's record
        try { $jr = $pdo->query("SELECT k FROM site_release_settings WHERE k LIKE 'verifyjob:%'")->fetchAll(PDO::FETCH_COLUMN); } catch (Throwable $x) { $jr = []; }
        foreach ($jr as $k) {
            $id = (int) substr((string) $k, 10); $t = GaugeTasks::task($pdo, $id);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null || (string) ($t['stage'] ?? '') !== 'confirmation') { $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute([$k]); continue; }
            if (self::jobWait($pdo, $t) !== null) continue;
            $w = self::onLive($pdo, $id);
            $out[] = 'Task #' . $id . ': the job its Done when names has run since Live; ' . ($w === '' ? 'its verify call started' : 'verify not started: ' . mb_substr($w, 0, 160)) . '.';
        }
        try { $rows = $pdo->query("SELECT k, v FROM site_release_settings WHERE k LIKE 'verifyat:%'")->fetchAll(PDO::FETCH_KEY_PAIR); } catch (Throwable $x) { return []; }
        foreach ($rows as $k => $v) {
            $id = (int) substr((string) $k, 9); $t = GaugeTasks::task($pdo, $id);
            $del = function () use ($pdo, $k) { $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute([$k]); };
            // #1126 (#372): a time wait whose Done when now names its job by its key waits on that job's run instead (jobWait), on the event (R38)
            if ($t && $t['cleared_at'] === null && $t['undone_at'] === null && (string) ($t['stage'] ?? '') === 'confirmation' && self::jobsMeant((string) ($t['done_when'] ?? '')) !== []) {
                $del(); $w = self::onLive($pdo, $id);
                $out[] = 'Task #' . $id . ': its Done when names its job, so its verify waits on that job\'s run, not a time; ' . ($w === '' ? 'its verify call started' : mb_substr($w, 0, 160)) . '.';
                continue;
            }
            if ((int) $v > time()) continue;
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null || (string) ($t['stage'] ?? '') !== 'confirmation') { $del(); continue; }
            if (self::verifyCalledSince($pdo, $id, max((string) ($t['stage_at'] ?? ''), gmdate('Y-m-d H:i:s', (int) $v)))) { $del(); continue; }
            $w = self::onLive($pdo, $id);
            if ($w === '') $del();
            $out[] = 'Task #' . $id . ': its recurring run was due; ' . ($w === '' ? 'its verify call started' : 'verify not started: ' . mb_substr($w, 0, 160)) . '.';
        }
        return $out;
    }

    /**
     * The stall step's session ask (TeamRunner::askHelp; Help plan G1, #628): the call that fits the ticket's stage, never a verify by
     * default. Pure: [kind, why]; kind '' when no call fits. Implementation or Confirmation: verify. Building with a fetched batch
     * answer: apply. Planning whose gate misses its goal, Done when or decision ($gate 'scope'): scope (#628 R3, help plan G2). Planning
     * or Building with the plan step's open "Draft needs" ask: collect. Planning held for its tier's review ($gate 'approve'): approve.
     * A gate's owner is the PM's lock (the dispatch) and its design its own step (help plan G4): no call here.
     */
    public static function stallKind(string $stage, bool $hasAnswer, bool $needsPlan, string $gate = '', bool $hasBrief = false): array
    {
        if (in_array($stage, ['implementation', 'confirmation'], true)) return ['verify', ''];
        if ($stage === 'building' && ($hasAnswer || $hasBrief)) return ['apply', ''];   // #1136 r4: or its plan's brief (briefApply)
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
            $made = (int) $st->fetchColumn();
            // help plan G17, #1136: the answerer's answer to the call's question starts the next call of its kind the same day, once (one more call, never a loop)
            if ($made > 1 || ($made === 1 && !self::answeredSince($pdo, $id, $kind))) return 'its ' . $kind . ' call for today was made' . (in_array($kind, self::DESIGN_KINDS, true) ? ' since its design last changed' : '');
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
        [$kind, $why] = self::stallKind((string) ($t['stage'] ?? ''), self::state($pdo, $id)['answer'] !== null, DraftCheck::openAsk($pdo, $id) !== '', self::gateKind($pdo, $t), (string) ($t['stage'] ?? '') === 'building' && self::briefApply($pdo, $t) === '');
        if ($kind === '') return $why;
        if ($kind === 'collect') return DraftCheck::askCollect($pdo, $id);   // its day's cap and running ceiling (decisions/0182 Settled 2)
        return $kind === 'apply' ? self::onReady($pdo, $t) : self::start($pdo, $id, $kind);
    }

    /**
     * '' unless ticket $t is held for the queue review, else the wait in words (#618): paused (QueueReview::paused: marked, not exempt, not
     * merged), or a review that waited on its exemption and takes effect now it has ended (QueueReview::held; #1136 release 2). A check
     * that can't be read refuses: no call starts unchecked (#1136 release 2: calls ran on paused tickets).
     */
    public static function underReview(PDO $pdo, array $t): string
    {
        try { require_once __DIR__ . '/QueueReview.php'; $w = QueueReview::held($pdo, $t);
            return $w !== '' ? 'under review (' . $w . '): no task call starts on it until the review ends (#618)' : ''; }
        catch (Throwable $x) { error_log('review check #' . (int) ($t['id'] ?? 0) . ': ' . $x->getMessage()); return 'the review check couldn\'t be read (' . mb_substr($x->getMessage(), 0, 120) . '): no task call starts unchecked (#1136)'; }
    }

    /**
     * Start one task call. '' when GitHub was asked and the call is recorded on the ticket, else why not. $qid (#1136, order 9): the
     * open question an approve call answers (answer mode): the role with authority at the ticket's tier (answerer), at Planning or
     * Building; the question itself doesn't hold its own answer call.
     */
    public static function start(PDO $pdo, int $id, string $kind, int $qid = 0): string
    {
        if ($qid > 0 && $kind !== 'approve') return 'a question is answered by an approve call in answer mode';
        if (!isset(self::KINDS[$kind])) return 'Not a task kind: ' . $kind . ' (' . implode(', ', array_keys(self::KINDS)) . ').';
        // the week's Claude usage stop (Jason, 2026-12-11, Tier 5, #1014 move 5014): at Thresholds claude_week_stop_pct no call starts until the
        // weekly reset; calls already running finish. Only a real signal stops (Jason, 2026-12-11): his own reading entered within 24 hours, or a
        // call's own weekly rate-limit status (UsageMeter::report); the estimate from recorded costs never does.
        // #1126: it is now one of the flow's checks (UsageMeter::capacityWhy), asked just before the call is taken below, so a call it holds is Delayed.
        QueueDispatch::ensure($pdo); QueueDispatch::ensureRecords($pdo);
        $t = GaugeTasks::task($pdo, $id); if (!$t) return 'No ticket #' . $id . '.';
        // Under review (#618; the CEO, 2026-12-11): no task call of any kind starts on a ticket the queue review has paused. Every call
        // start comes through here (onReady, onLive, onHeld, forStall, resume, DraftCheck::askCollect, the lost call's retry, an answer call)
        if (($rv = self::underReview($pdo, $t)) !== '') return $rv;
        // #1136 r6: the proving set's file is pm-task.yml's gate (PR #2255); a call it would skip is never sent (a skipped job came back as a failed call)
        // #1126: a Critical ticket is never outside it (the Founder's ruling, move 10376); pm-task.yml's gate lets its call through (client_payload.critical)
        // #1126 r9 (Jason, move 10599): a guard rail's cause ticket on a proving ticket is escalation work the set never holds: its call
        // passes the same way (client_payload.critical is pm-task.yml's only pass for a ticket its file doesn't list)
        $crit = (string) ($t['level'] ?? '') === 'critical' || QueueReview::escalation($pdo, $t);
        if (!$crit && ($os = QueueReview::outsideSet($id)) !== '') return $os;
        // #1126 r3 (decisions/0183 §5): a guard rail that tripped on harm (a runaway loop, a repeated failure of its kind, a cost past its kind's
        // norm) pauses only the offender: refused here, never Delayed or counted; the pause lifts when its cause's ticket closes (FlowGuard)
        try { require_once __DIR__ . '/FlowGuard.php'; if (($gw = FlowGuard::pausedWhy($pdo, $id, $kind)) !== '') return $gw; }   // the trip said it on the ticket once
        catch (Throwable $x) { error_log('flow guard #' . $id . ': ' . $x->getMessage()); }
        $open = $t['cleared_at'] === null && $t['undone_at'] === null && trim((string) ($t['session'] ?? '')) === '';
        if ($kind === 'verify' && !in_array((string) ($t['stage'] ?? ''), ['implementation', 'confirmation'], true))
            return 'not built yet: it is in ' . ((string) ($t['stage'] ?? '') ?: 'no stage') . ', and a verify call is only for a Live ticket (Implementation or Confirmation), #369.';
        if ($qid > 0 && !in_array((string) ($t['stage'] ?? ''), ['planning', 'building'], true)) return 'an answer call is for a question asked at Planning or Building: it is in ' . ((string) ($t['stage'] ?? '') ?: 'no stage') . '.';
        if (in_array($kind, self::GATE_KINDS, true) && (((string) ($t['stage'] ?? '') !== 'planning' && $qid === 0) || ((((string) ($t['ticket'] ?? 'work')) ?: 'work') !== 'work')))
            return 'a ' . $kind . ' call is only for a Work ticket at Planning: it is in ' . ((string) ($t['stage'] ?? '') ?: 'no stage') . '.';
        if (($f = self::fenced($pdo, $t, $kind)) !== '') return $f;   // help plan G20: the fence's ticket is the Founder's brief, not a call's
        $aside = false;
        // #1136 r14: a rework is due (a review's changes, a self-withdrawal, or a failed verify's while the ticket stays at Building on it:
        // verifyRework). It is built over the live copy from what was asked, so an old draft's gate and its batch answer never hold it. #367,
        // #370 and #372 sat at Building from 05:26 UTC: reworkOf is once only, their first rework call had failed, and the next apply was
        // refused on the old batch answer ("this batch answer already had its task call") although the rework's words were still due.
        $rework = $kind === 'apply' && (self::reworkOf($pdo, $id) !== null || self::verifyRework($pdo, $id) !== null);
        if ($kind === 'apply' && !$rework) { require_once __DIR__ . '/DraftCheck.php'; if (($g = DraftCheck::applyGate($pdo, $id)) !== '') {   // a site draft: checked, then the CEO role's review (#604)
            // #1136 r11: a draft its check refused (questions, redraft, stale) is set aside when the ticket's plan carries a build brief that
            // names its files: the apply is built from the brief (briefApply). #10, #13, #698 and #708 sat at Building with a brief and were
            // refused "the draft's check was questions, not a pass" every drain (moves 16314-16375 on live), and no redraft came.
            if (!self::draftAside($g) || self::briefApply($pdo, $t) !== '') return $g;
            $aside = true; } }
        $s = self::state($pdo, $id);
        if ($aside) { $s['answer'] = null; $s['help'] = max(0, (int) $s['help'] - (int) ($s['draft_help'] ?? 0)); }   // the draft's own escalation is about the draft
        if ($kind === 'apply') $s['rework'] = $rework;   // #1136 r7: a review's "changes" are the apply's brief; r14: a failed verify's too, while at Building
        if (!empty($s['rework'])) $s['answer'] = null;   // #1136 r11: a rework is built from what was asked over the live copy, never an old draft
        if ($kind === 'apply' && !$s['answer']) $s = self::briefState($pdo, $t) + $s;
        $rd = null;
        if ($kind === 'release-review') {   // #1136 r7: the reviews its held release still waits for (onReviewHold stored them)
            $rd = self::reviewDue($pdo, $id);
            if (!$rd || empty($rd['due'])) return 'no release of it is held for a review (Releases::agentGate)';
        }
        $q = null;
        if ($qid > 0) {   // the question to answer: still open, and never the reason its own answer waits
            foreach (self::openAsked($pdo, $id) as $o) if ((int) $o['id'] === $qid) $q = $o;
            if (!$q) return 'question #' . $qid . ' is not open on it';
            $s['asked'] = 0;
        }
        $why = self::decide($s, $kind === 'apply' ? QueueDispatch::ready($t) : $open, TeamRunner::route('', false, $kind), $kind);
        if ($why !== '') return $why;
        // #628: an apply whose files another release holds would be refused at send (#22's call 22-261210081422: applied, tested, then send.py
        // refused, GaugeTasks.php held by queue-review-2). It starts once they're free: the drain offers a Ready ticket again (QueueDispatch::drain).
        if ($kind === 'apply' && ($cl = self::claims()) && ($held = self::held($id, self::scopeOf(self::planText($pdo, $t)), $cl, self::claimsGone($pdo, $cl))) !== '') return $held;
        // #1126 (Jason, 2026-12-12: "a call with no usage available halts that ticket's request and delays it until work can resume, never breaking
        // the system"): real capacity only (Jason's ruling of 2026-12-12 ~10:35 UTC: no fixed numbers): the week's stop and Claude's own refusal of a call (UsageMeter::capacityWhy). A call
        // they hold is Delayed at the ticket's stage and state, never failed or counted, and starts by itself when capacity returns, highest priority first.
        // #2032 (Jason, 2026-12-16; 0183 note 8: separate pools): a kind that needs no session (UsageMeter::BATCH_KINDS) goes by the Batch API
        // while the plan's pool is short, unless the Batch API's own pool is short too (batchWhy: its hold, no key, the host held): then it waits as the rest
        $cap = ''; $lane = 'session';
        try { require_once __DIR__ . '/UsageMeter.php'; if (($cap = UsageMeter::capacityWhy($pdo, $kind)) !== '') {
            if (UsageMeter::batchLane($pdo, $kind) && ($bw = self::batchWhy($pdo)) === '') $lane = 'batch';
            else { $cap .= isset($bw) && $bw !== '' ? self::BATCH_SAID . $bw : ''; self::delay($pdo, $id, $kind, $qid, $cap); return $cap; } } }
        catch (Throwable $x) { error_log('flow #' . $id . ': ' . $x->getMessage()); }
        self::undelay($pdo, $id);
        $call = $id . '-' . gmdate('ymdHis'); $as = self::AS_PREFIX . $call . ')';
        $u = $pdo->prepare("UPDATE control_gauge_tasks SET session = ?, session_at = UTC_TIMESTAMP() WHERE id = ? AND session = ''");
        $u->execute([$as, $id]); if ($u->rowCount() !== 1) return 'Taken meanwhile: another call or session has it.';
        $text = self::planText($pdo, $t);
        $ask = ''; if ($kind === 'collect') { require_once __DIR__ . '/DraftCheck.php'; $ask = DraftCheck::openAsk($pdo, $id); }   // the plan step (CEO move 1190)
        if ($kind === 'scope') $ask = implode(', ', array_values(array_filter(GaugeTasks::gate($pdo, $t), fn ($m) => self::gateKindOf([$m], []) === 'scope')))
            . "\n" . implode(', ', array_map(fn ($a) => (string) $a['adr'], GaugeTasks::adrs($pdo, $id)));   // what its gate misses; the decisions attached now
        if ($kind === 'approve') { [$tier, $role] = $q ? self::answerer($pdo, $t) : self::reviewer($pdo, $t); $ask = $tier . "\n" . $role . "\n" . str_replace("\n", ' ', (string) ($t['hold'] ?? ''));
            if ($q) $ask .= "\n" . 'answer|' . $qid . '|' . $q['ask_kind'] . '|' . trim((string) preg_replace('/\s+/u', ' ', (string) $q['body'])); }
        if (in_array($kind, self::DESIGN_KINDS, true)) $ask = self::designAsk($pdo, $t, $kind);
        if ($kind === 'apply' && ($rw = self::reworkOf($pdo, $id))) $ask = 'rework|' . $rw['rid'] . '|' . $rw['zip'] . '|' . str_replace("\n", ' ', $rw['what']);   // #1136 r7
        elseif ($kind === 'apply' && ($vr = self::verifyRework($pdo, $id))) $ask = 'rework|0|' . $vr['zip'] . '|' . str_replace("\n", ' ', $vr['what']);   // #1136 r12: every apply of a failed verify's rework
        if ($kind === 'verify' && ($ev = self::evidenceOf($pdo, $id)) !== '') $ask = 'evidence|' . $ev;   // #1136 r12: the rework's test on main
        if ($kind === 'release-review') $ask = self::reviewAskText($rd);
        if ($kind === 'verify') $t['stand_in_runs'] = self::standInRuns($pdo, $t);   // #372 r2: the scoped run that stands for a heavy job's
        $brief = self::briefFrom($t, $kind, $s['answer'], self::scopeOf($text), $call, $as, $ask, in_array($kind, self::ASK_KINDS, true) ? self::answersText($pdo, $id) : '');
        $mx = []; try { $mx = UsageMeter::modelFor($pdo, $kind); } catch (Throwable $x) {}
        $w = $lane === 'batch' ? self::viaBatch($pdo, $id, $kind, $call, $brief, $mx) : self::send($id, $kind, $call, $as, $brief, $mx, $crit);
        if ($w !== '') {
            $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?")->execute([$id, $as]);
            // #2032: the Batch API refused it too (its month's limit, its own usage hold, the balance floor): Delayed with that one line, as a session call's wait
            if ($lane === 'batch') { $cap .= self::BATCH_SAID . $w; self::delay($pdo, $id, $kind, $qid, $cap); return $cap; }
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ': the Project Manager couldn\'t call a task session (' . $kind . '): ' . $w, QueueDispatch::pm($pdo));
            return $w;
        }
        [$turns, $mins, $usd] = self::KINDS[$kind];
        if ($lane === 'batch') {   // #2032: its record keeps "Called a task session (<kind>, call <call>)" so the call's kind, counts and outcome read as any call's
            QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Called a task session (' . $kind . ', call ' . $call . ')' . self::BATCH_LANE . ' (' . self::delayKind($cap) . ' holds sessions; this step needs none, so it went on the API credit, decisions/0183 note 8, #2032): batch '
                . BatchRun::TASK . $call . ($mx ? ', model ' . $mx[0] . ', effort ' . $mx[1] : '') . ', limit $' . number_format($usd, 2) . '; the site applies its answer when it comes back' . ($kind === 'approve' ? ' (as ' . explode("\n", $ask)[1] . ', Tier ' . explode("\n", $ask)[0] . ($q ? ', to answer question #' . $qid . ' (asked by its ' . $q['ask_kind'] . ' step)' : '') . ')' : '') . '.', 'project-manager');   // answerOf() reads "question #N " 
            return ''; }
        QueueDispatch::record($pdo, $id, QueueDispatch::pm($pdo), 'decision', 'Called a task session (' . $kind . ', call ' . $call . '): repository_dispatch pm-task'
            . ($s['answer'] ? ' with batch ' . $s['answer']['batch'] . '\'s answer' : '') . ($kind === 'approve' ? ' as ' . explode("\n", $ask)[1] . ', Tier ' . explode("\n", $ask)[0] . ($q ? ', to answer question #' . $qid . ' (asked by its ' . $q['ask_kind'] . ' ' . ($q['by_session'] ? 'session' : 'call') . ')' : '') : '')
            . ($kind === 'mockup' ? ' as the UI/UX designer (27)' : '') . ($kind === 'design-review' ? ' as ' . self::designRoles($ask) : '')
            . ($kind === 'release-review' ? ' for release #' . (int) $rd['rid'] . ' (' . self::dueSig($rd) . ')' . (!empty($rd['resend']) ? ', the resend of release #' . (int) $rd['resend']['rid'] . ': only what was asked' : '') : '')
            . ($kind === 'apply' && str_starts_with($ask, 'rework|0|') ? ' to rework ' . (explode('|', $ask)[2] ?: 'its live release') . ' with what its failed verify found' : ($kind === 'apply' && str_starts_with($ask, 'rework|') ? ' to rework release #' . explode('|', $ask)[1] . ' with the changes its review asked' : '')) . '; limits ' . $turns . ' turns, ' . $mins . ' minutes, $' . number_format($usd, 2) . ' (decisions/0182 §2)' . ($mx ? '; model ' . $mx[0] . ', effort ' . $mx[1] . ' (Thresholds task_tier_' . $kind . ' ' . $mx[2] . ', #1126)' : '') . '.', 'project-manager');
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
        else {
            foreach ($s['named'] as $slug => $why) if (!isset($s['reviews'][$slug])) $L[] = $slug . '|' . DesignGate::ROLES[$slug][0] . '|' . DesignGate::ROLES[$slug][1] . ' (named: ' . $why . ')';
            // #1033 (help plan G34): a re-review: the changes asked of earlier mockups, so each role checks only those and what changed
            $ch = []; $mid = (int) ($s['mockup']['id'] ?? 0);
            foreach (DesignGate::records($pdo, (int) $t['id']) as $x) if ($x['kind'] === 'review' && $x['verdict'] === 'changes' && (int) $x['id'] < $mid)
                $ch[] = (DesignGate::ROLES[$x['role']][0] ?? $x['role']) . ': ' . mb_strimwidth(trim((string) $x['note']), 0, 300, '…');
            if ($ch) $L[] = 'earlier|' . str_replace(['|', "\n", "\r"], ['/', ' ', ' '], implode(' · ', array_slice($ch, -8)));
        }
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
     * #1136 r14: a claim its own earlier call took at send ("PM task call (<id>-…)" or "<id>-…", why "release <zip>") is this ticket's too,
     * and a claim whose release is withdrawn or live ($gone: zip => true, claimsGone) holds nothing. From 05:26 UTC #698 waited on its own
     * withdrawn release's claim, #222 on its own failed call's, and #370 on #698's withdrawn one, each until the claim lapsed hours later.
     */
    public static function held(int $id, array $paths, ?array $claims, array $gone = []): string
    {
        if (!$paths || !$claims) return '';
        foreach ($claims as $c) {
            if (!in_array((string) ($c['path'] ?? ''), $paths, true) || str_starts_with((string) ($c['why'] ?? ''), '#' . $id . ' ')) continue;
            if (preg_match('/^(?:' . preg_quote(self::AS_PREFIX, '/') . ')?' . $id . '-\d{12}\)?$/', trim((string) ($c['session'] ?? '')))) continue;
            if (($z = trim((string) ($c['release'] ?? ''))) !== '' && isset($gone[$z])) continue;
            $by = trim((string) ($c['release'] ?? '')) !== '' ? 'release ' . $c['release'] : 'session ' . ($c['session'] ?? '?');
            return 'held: ' . $c['path'] . ' is claimed by ' . $by . (!empty($c['until']) ? ' until ' . gmdate('Y-m-d H:i', (int) $c['until']) . ' UTC' : '')
                . ' (releases/checkouts.json); the apply call starts once it is free, so send.py isn\'t refused (Corrections apply-send-blocked).';
        }
        return '';
    }

    /** #1136 r14: the claims' releases that are withdrawn or live on the site (zip => true): such a claim holds nothing (held()). Never throws. */
    public static function claimsGone(PDO $pdo, array $claims): array
    {
        $out = [];
        try {
            $st = $pdo->prepare('SELECT state FROM site_releases WHERE zip_name = ? ORDER BY id DESC LIMIT 1');
            foreach ($claims as $c) {
                $z = trim((string) ($c['release'] ?? '')); if ($z === '' || isset($out[$z])) continue;
                $st->execute([$z]); if (in_array((string) $st->fetchColumn(), ['withdrawn', 'live'], true)) $out[$z] = true;
            }
        } catch (Throwable $x) { error_log('claims gone: ' . $x->getMessage()); }
        return $out;
    }

    /** Ask GitHub for the run (the seam tests replace). */
    public static function send(int $id, string $kind, string $call, string $as, string $brief, array $mx = [], bool $critical = false): string
    {
        [$turns, $mins, $usd] = self::KINDS[$kind];
        // a verify call reads the live site in its job, read-only, as the test Executive (decisions/0182's note, Jason 2026-12-04): live-read.mjs
        // 'verify', the queue export with the Alarms, Scheduled tasks, Thresholds and Switches pages (#628: 'queue' alone showed #367's verify
        // no alarm or nightly run, and #744's no scheduler or Thresholds)
        $payload = ['ticket' => $id, 'kind' => $kind, 'read' => $kind === 'verify' ? 'verify' : (in_array($kind, self::DESIGN_KINDS, true) ? 'design' : ''), 'call' => $call, 'as' => $as, 'brief' => $brief, 'max_turns' => $turns, 'minutes' => $mins];
        if ($critical) $payload['critical'] = true;   // #1126: pm-task.yml's proving-set gate runs a Critical ticket's call
        if ($mx) { $payload['model'] = (string) $mx[0]; $payload['effort'] = (string) $mx[1]; }   // #1126: the kind's model and effort (UsageMeter::modelFor); pm-task.yml passes them on
        // #1126: GitHub takes at most 10 client_payload properties (it refused #1200's Critical call, "12 were supplied"; with model and effort
        // every call carried 11). max_usd is read by nothing in pm-task.yml (the limit stays on the call's record), so it isn't sent; an empty
        // 'read' isn't either, and when still over, 'read' goes: pm-task.yml reads it only in a verify, where 'verify' is its default.
        if (($payload['read'] ?? '') === '') unset($payload['read']);
        if (count($payload) > self::PAYLOAD_MAX) unset($payload['read']);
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
        // #1136 (pipeline map order 11): two calls of this kind lost in a row go to the escalation flow's help request; no more until it is resolved
        if ((int) (($s['lost'] ?? [])[$kind] ?? 0) >= self::MAX_FAILS) return 'escalated: ' . self::MAX_FAILS . ' ' . $kind . ' calls in a row came back with no outcome (call-lost, the machinery\'s); its help request is with the escalation flow (decisions/0182 §2.4)';
        // #1136 r7: a release-review call: only its own kind's failures hold it (2 since the last resolution: the escalation flow's help request)
        if ($kind === 'release-review') return (int) ($s['release-review_fails'] ?? 0) >= self::MAX_FAILS ? 'escalated: ' . self::MAX_FAILS . ' release-review calls failed on it since its last resolution (decisions/0182 §2.4)' : '';
        if ((in_array($kind, self::GATE_KINDS, true) || $kind === 'collect') && (int) ($s['asked'] ?? 0) > 0) return 'waiting on its open question: code answers it where the answer is set, else the role with authority at its tier (an answer call; only Tier 5 goes to the Founder), then the next call starts (help plan G17; CLAUDE.md R20)';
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
            if (!empty($s['rework'])) return '';   // #1136 r7: a review sent its release back; the changes asked are this apply's brief
            if (!$s['answer']) {   // #1136 r4: built from its plan's brief (briefApply's '' in 'brief'), one call per plan unless it failed or was lost
                if (!isset($s['brief']) || $s['brief'] !== '') return (string) ($s['brief'] ?? 'no fetched batch answer to apply');
                if ((int) ($s['brief_calls'] ?? 0) > (int) ($s['brief_fails'] ?? 0)) return 'its build brief already had its apply call';
                return '';
            }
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
        try { require_once __DIR__ . '/Corrections.php'; Corrections::ensure($pdo); } catch (Throwable $x) {}
        return ['answer' => $ans,
            'calls' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'decision' AND body LIKE 'Called a task session%'", [$id, $since])->fetchColumn(),
            // a lost call's incident counts here (the answer may be applied again), unless its outcome came back late (then the outcome's own does)
            'fails_since' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions i WHERE i.task_id = ? AND i.id > ? AND i.kind = 'incident' AND i.rule = '" . self::RULE . "' AND i.who_ref LIKE 'PM task call (%'
                AND NOT (i.etype = '" . self::LOST . "' AND EXISTS (SELECT 1 FROM control_ticket_sessions o WHERE o.task_id = i.task_id AND o.kind = 'outcome' AND o.session = i.who_ref))", [$id, $since])->fetchColumn(),
            'lost' => self::lostRuns($pdo, $id),
            'fails' => self::failures($pdo, $id),
            'collect_fails' => self::collectFailures($pdo, $id),
            'scope_fails' => self::kindFailures($pdo, $id, 'scope'),
            'approve_fails' => self::kindFailures($pdo, $id, 'approve'),
            'mockup_fails' => self::kindFailures($pdo, $id, 'mockup'),
            'design-review_fails' => self::kindFailures($pdo, $id, 'design-review'),
            'release-review_fails' => self::kindFailures($pdo, $id, 'release-review'),
            // help plan G17: a scope, collect or mockup call's own question, still open (its "asked" result); a session's under such a role too (#1136 move 7967)
            'asked' => count(self::openAsked($pdo, $id)),
            // only a failed call's help request (and its escalation) holds calls: the stall step's ask ("Help request (the Project Manager, from run
            // #…") never does (Help plan G1, #628: 70 tickets' own calls were held behind a refused verify that no role answers)
            'help' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request%' AND body NOT LIKE 'Help request (the Project Manager, from run%'", [$id])->fetchColumn(),
            // #1136 r11: the draft checks' own escalation (DraftCheck::ESCALATION … "draft checks"): it holds no apply built from the brief
            'draft_help' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request (escalation): % draft checks %'", [$id])->fetchColumn()];
    }

    /**
     * #1136 r4: an apply from the brief's state: 'brief' (briefApply), and since its plan was last set (its "Plan set: " record), the apply
     * calls made with no batch answer and the PM task call failures (a lost call's among them, so it gets its one retry).
     */
    public static function briefState(PDO $pdo, array $t): array
    {
        $id = (int) $t['id'];
        $q = function (string $sql, array $a) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($a); return $st; };
        $since = (int) $q("SELECT COALESCE(MAX(id), 0) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Plan set: %'", [$id])->fetchColumn();
        // #1136 r11: only the calls since it last came to Building count. #51's apply (call 51-261212005325, done) sent release #548, which was
        // withdrawn at 01:11 UTC and the ticket went back to Building; its brief "already had its apply call", so none started again
        $back = (string) ($t['stage'] ?? '') === 'building' && (string) ($t['stage_at'] ?? '') !== '' ? (string) $t['stage_at'] : '1970-01-01 00:00:00';
        return ['brief' => self::briefApply($pdo, $t),
            'brief_calls' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND at >= ? AND kind = 'decision' AND body LIKE 'Called a task session (apply,%' AND body NOT LIKE '% with batch %'", [$id, $since, $back])->fetchColumn(),
            'brief_fails' => (int) $q("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'incident' AND rule = '" . self::RULE . "' AND who_ref LIKE 'PM task call (%'", [$id, $since])->fetchColumn()];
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
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions i WHERE i.task_id = ? AND i.id > ? AND i.kind = 'incident' AND i.rule = '" . self::RULE . "' AND (i.who_ref LIKE 'PM task call (%' OR i.role LIKE '" . self::SESSION_ROLE . "%')
            AND i.etype NOT IN ($mach)
            AND (i.role IN ('" . self::SESSION_ROLE . "apply', '" . self::SESSION_ROLE . "verify') OR EXISTS (SELECT 1 FROM control_ticket_sessions c WHERE c.task_id = i.task_id AND c.kind = 'decision'
                AND (c.body LIKE CONCAT('Called a task session (apply, call ', $call, ')%') OR c.body LIKE CONCAT('Called a task session (verify, call ', $call, ')%'))))
            AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions o WHERE o.task_id = i.task_id AND o.kind = 'outcome' AND o.etype IN ($mach) AND o.body LIKE CONCAT('Task call ', $call, ':%'))");
        $st->execute([$id, self::resolvedAt($pdo, $id)]);
        return (int) $st->fetchColumn();
    }

    /** Pure: the machinery's Corrections type a failed call's detail names (the live site unreachable, its files held by another release, the mirror unreadable), else ''. */
    public static function machinery(string $detail): string
    {
        if (preg_match(self::USAGE_WORDS, $detail)) return self::USAGE_STOP;   // #1126: Claude's usage or rate limit stopped the call (outcome.py's words, or its limit tail)
        if (preg_match('/\breader found no tickets\b|\blive-read-empty\b/i', $detail)) return 'live-read-empty';   // outcome.py MACHINERY_READER (help plan G25): the site answered, the reader broke
        if (preg_match('/\blive site could not be read\b|\blive site (?:couldn\'t|could not|can\'t|cannot) be (?:read|reached)\b/i', $detail)) return 'site-unreachable';   // outcome.py MACHINERY_SITE (PR #2180; help plan G15)
        if (preg_match('/\b(?:held|claimed) by (?:another )?(?:release|session)\b|send\.py refused[^.]{0,80}\b(?:claim|held)/i', $detail)) return 'apply-send-blocked';
        // #1136 r15: send.py's own words for a held file (zipcheck's in-flight BLOCK, checkout's clash). #222's call 222-261212071849 ("send.py blocked the
        // send. … is checked out by an earlier call on this ticket") and #51's 51-261212070725 ("send.py BLOCK \"another session's zip, not live yet, has the
        // same files\"") were read as the ticket's failures, so each waited on a help request nobody answers
        if (preg_match('/\bis checked out by (?:an earlier call|another session|PM task call|session)\b|another session\'s zip, not live yet\b|\bcheck-out refused because call \d+-\d{12} still holds the claim\b|\bBLOCK checked out by another session\b/i', $detail)) return 'apply-send-blocked';
        if (preg_match('/\b(?:live )?mirror\b[^.]{0,60}\b(?:unreadable|missing|not found|couldn\'t be read|could not be read|not checked out)/i', $detail)) return 'mirror-unreadable';
        return '';
    }

    // ---- Delayed (#1126; Jason, 2026-12-12: "a call with no usage available halts that ticket's request and delays it until work can resume, never
    // breaking the system; a delayed ticket never causes other failed tickets, tasks or states"). A call real capacity holds at start (UsageMeter::capacityWhy:
    // the week's stop, a usage hold) or one Claude's usage limit stopped mid-call leaves its ticket Delayed: its stage, state,
    // release and records are kept; nothing is counted, no help request, no rework, no Unstick ticket (TeamRunner::stallFor). The call starts again by
    // itself when capacity returns (resumeDelayed: on every call's outcome, and the drain's backstop), the highest priority first, as the drain orders.

    public const DELAYED = 'delayed:';
    public const DELAY_SAID = 'Delayed: ';
    public const USAGE_STOP = 'usage-stopped';
    /** Usage stops on one ticket since its last resolution before one is read as a failure (a guard against a misread, never a limit on work). */
    public const USAGE_MAX = 5;
    /** The words of a call Claude's usage or rate limit stopped: outcome.py's (USAGE), its limit tail's "rejected", Claude Code's own. */
    public const USAGE_WORDS = '/\bthe machinery: usage-stopped\b|\(limit (?:seven_day\w*|five_hour\w*) rejected\b|\bClaude (?:AI )?usage limit (?:reached|hit)\b|\byou(?:\'ve| have) hit your (?:usage |weekly |session )?limit\b/i';

    /** Pure: whether a start's refusal is a capacity wait (the week's stop, a usage hold). */
    public static function isCapacity(string $why): bool
    {
        require_once __DIR__ . '/UsageMeter.php';
        return (bool) preg_match(UsageMeter::CAPACITY, $why);
    }

    /** A Delayed ticket's wait: ['kind', 'qid', 'why', 'at'] or null. */
    public static function delayed(PDO $pdo, int $id): ?array
    {
        $v = self::setting($pdo, self::DELAYED . $id); $d = $v !== null ? json_decode($v, true) : null;
        return is_array($d) && isset($d['kind']) ? $d : null;
    }

    /** Its wait is over (its call started, or it is closed). Never throws. */
    public static function undelay(PDO $pdo, int $id): void
    {
        try { $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute([self::DELAYED . $id]); } catch (Throwable $x) {}
    }

    /** Pure: the wait's short name, from a capacity refusal's words. */
    public static function delayKind(string $why): string
    {
        $k = str_starts_with($why, 'paused: Claude usage limit stopped') ? 'Claude\'s usage limit, which stopped a call' : 'the week\'s usage stop (Thresholds claude_week_stop_pct)';
        // #2032: a step the Batch lane would take, but the Batch API's own pool is short too: its one line, said once (its hold, its month's limit)
        if (($b = strpos($why, self::BATCH_SAID)) !== false) $k .= ', and the Batch API too: ' . mb_strimwidth(trim(substr($why, $b + strlen(self::BATCH_SAID))), 0, 260, '…');
        return $k;
    }

    /** Pure (#2032): the moment a capacity wait names ("… until 2026-12-16 18:00 UTC", "the weekly reset (… UTC)"), as its words, or ''. */
    public static function delayUntil(string $why): string
    {
        return preg_match('/(?:until|reset \()\s*(\d{4}-\d{2}-\d{2} \d{2}:\d{2}) UTC/', $why, $m) ? $m[1] . ' UTC' : '';
    }

    /** Mark the ticket Delayed for a $kind call (keeping when it first waited), and say so on it once while the wait's kind is the same. Never throws. */
    public static function delay(PDO $pdo, int $id, string $kind, int $qid, string $why): void
    {
        try {
            $was = self::delayed($pdo, $id);
            self::putSetting($pdo, self::DELAYED . $id, json_encode(['kind' => $kind, 'qid' => $qid, 'why' => mb_substr($why, 0, 300), 'at' => $was['at'] ?? gmdate('Y-m-d H:i:s')]));
            $u = self::delayUntil($why);   // #2032: the reset it waits for, on the ticket (an apply or verify call shows when it starts)
            self::sayOnce($pdo, $id, self::DELAY_SAID, 'its ' . $kind . ' call waits for capacity' . ($u !== '' ? ' until ' . $u : '') . ': ' . self::delayKind($why) . '. It keeps its stage and state, nothing is counted against it, and the call starts by itself when capacity returns, the highest priority first (#1126).');
        } catch (Throwable $x) { error_log('delay #' . $id . ': ' . $x->getMessage()); }
    }

    /** The Delayed tickets in the drain's order (expedited, priority, due, oldest): [[ticket row, wait], …]. */
    public static function delayedAll(PDO $pdo): array
    {
        try { $ks = $pdo->query("SELECT k, v FROM site_release_settings WHERE k LIKE 'delayed:%'")->fetchAll(PDO::FETCH_KEY_PAIR); } catch (Throwable $x) { return []; }
        $w = []; foreach ($ks as $k => $v) { $d = json_decode((string) $v, true); if (is_array($d) && isset($d['kind'])) $w[(int) substr((string) $k, strlen(self::DELAYED))] = $d; }
        if (!$w) return [];
        $order = 'COALESCE(priority, 4), id';
        try { $c = array_map('strtolower', array_column($pdo->query('SHOW COLUMNS FROM control_gauge_tasks')->fetchAll(PDO::FETCH_ASSOC), 'Field'));
            $order = (in_array('expedited_at', $c, true) ? 'expedited_at IS NULL, expedited_at, ' : '') . 'COALESCE(priority, 4), ' . (in_array('due_on', $c, true) ? 'COALESCE(due_on, DATE(at)), ' : '') . 'id'; } catch (Throwable $x) {}
        $out = [];
        foreach ($pdo->query('SELECT * FROM control_gauge_tasks WHERE id IN (' . implode(',', array_map('intval', array_keys($w))) . ') ORDER BY ' . $order)->fetchAll(PDO::FETCH_ASSOC) as $r) $out[] = [$r, $w[(int) $r['id']]];
        foreach (array_diff(array_keys($w), array_map(fn ($p) => (int) $p[0]['id'], $out)) as $gone) self::undelay($pdo, (int) $gone);
        return $out;
    }

    /**
     * The Delayed tickets' calls start, highest priority first, while capacity allows: the first that capacity still holds stops the run (nobody
     * passes it). A ticket closed meanwhile, or whose call can't start for another reason, is no longer Delayed (that reason is its own, said as
     * before). Lines. Called on every call's outcome (capacity freed) and by the drain.
     */
    public static function resumeDelayed(PDO $pdo, int $limit = 20): array
    {
        require_once __DIR__ . '/UsageMeter.php';
        $out = []; $n = 0; $said = false; $batchShort = false;
        try { $out = array_merge($out, self::batchLost($pdo)); } catch (Throwable $x) { error_log('batch lost: ' . $x->getMessage()); }   // #2032: a batch that ended with no answer frees its ticket
        foreach (self::delayedAll($pdo) as [$t, $d]) {
            $id = (int) $t['id']; $kind = (string) $d['kind'];
            if ($t['cleared_at'] !== null || $t['undone_at'] !== null) { self::undelay($pdo, $id); continue; }
            if (trim((string) ($t['session'] ?? '')) !== '') continue;   // a call or session has it now
            // #2032 (0183 note 8): while the plan's pool is short, only the steps that need no session go on (by the Batch API's pool), in the same order;
            // a session step waits, and passes nobody. Once the Batch API's pool is short too, those wait as well.
            if (($cap = UsageMeter::capacityWhy($pdo, $kind)) !== '' && ($batchShort || !UsageMeter::batchLane($pdo, $kind))) {
                if (!$said) $out[] = 'Delayed tickets wait: ' . self::delayKind($cap) . '.'; $said = true;
                if ($batchShort) break;   // both pools short: nothing can go
                continue;
            }
            if (++$n > $limit) break;
            self::undelay($pdo, $id);
            $w = in_array($kind, ['apply', 'verify'], true) ? self::resume($pdo, $id) : self::start($pdo, $id, $kind, (int) ($d['qid'] ?? 0));
            $out[] = '#' . $id . ' (' . $kind . '): ' . ($w === '' ? 'its call started' . ($cap !== '' ? ' by the Batch lane' : '') : mb_substr($w, 0, 160));
            if ($w !== '' && self::isCapacity($w)) { if ($cap === '') break; $batchShort = true; }
        }
        return $out;
    }

    /** Usage stops on a ticket since its last resolution. */
    public static function usageStops(PDO $pdo, int $id): int
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'incident' AND rule = '" . self::RULE . "' AND etype = ?"); $st->execute([$id, self::resolvedAt($pdo, $id), self::USAGE_STOP]);
        return (int) $st->fetchColumn();
    }

    /** #1126: a call Claude's usage limit stopped: the hold it names (UsageMeter::hold), the ticket Delayed for the same kind, said on it. Returns $status. */
    public static function onUsageStopped(PDO $pdo, int $id, string $call, string $kind, string $detail, string $pm, string $status): string
    {
        require_once __DIR__ . '/UsageMeter.php';
        $l = UsageMeter::limitOf($detail);
        $until = UsageMeter::hold($pdo, $l && $l[3] ? (int) $l[3] : 0, 'call ' . $call . ($l ? ' (' . $l[0] . ' ' . $l[1] . ')' : ''));
        $k = $kind !== '' ? $kind : 'apply';
        QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ': Claude\'s usage or rate limit stopped it mid-call (' . $status . '): the machinery\'s, not counted, no help request and no rework. The ticket keeps its stage, state and release; new calls wait until ' . gmdate('Y-m-d H:i', $until) . ' UTC, then its ' . $k . ' call starts by itself, the highest priority first (#1126).', 'project-manager');
        self::delay($pdo, $id, $k, 0, 'paused: Claude usage limit stopped call ' . $call);
        return $status;
    }

    // ---- the Batch lane (#2032; Jason, 2026-12-16 (CEO session, move 13470): "If sessions are required, but not available how do we keep working on
    // non-session required work?"; decisions/0183 note 8: the plan's usage and the API balance are separate pools). While Claude's subscription is
    // held (UsageMeter::capacityWhy), a step that needs no session (UsageMeter::BATCH_KINDS: the scope step with the ADR manager's check, the tier's
    // approve step) goes as one Batch request on the API credit (BatchRun::submitTask). Its call is a call as any other: the ticket's session column
    // names it, its record "Called a task session (<kind>, call <call>) by the Batch lane", its answer applied by the site (onBatchAnswer) as the
    // records the session would have written, under the call's name, then its outcome, read by outcome() as any call's. Apply, verify and the other
    // session steps stay Delayed with the reset they wait for. When the Batch API is short too (its hold, #2033), the step is Delayed with that one line.

    /** Its record's mark after "Called a task session (<kind>, call <call>)": QueueDispatch::lostCalls leaves it to batchLost. */
    public const BATCH_LANE = ' by the Batch lane';
    /** The joint in a Delayed wait's words between the plan's wait and the Batch API's own (delayKind says it once). */
    public const BATCH_SAID = ' · the Batch API: ';
    /** The answer's output tokens at most: its lines are short; thinking is capped by the effort (BatchRun::build). */
    public const BATCH_MAX_TOKENS = 4000;
    /** The decisions carried whole beside decisions/index.md (the attached ones first, then the numbers its words name). */
    public const BATCH_DECISIONS = 3;
    /** Its fixed instructions: the system prompt, cached for every batch-lane call (0183 §4.6). */
    public const BATCH_SYSTEM = "You are one step of Traversence's Work queue (decisions/0182), sent by the Batch API because Claude's subscription is held (#2032). You cannot run commands, read the repository, git grep or record anything yourself: the files attached are what you have, and the site applies your answer as the records the step would write. Write only the answer lines the brief's section 6 asks for, each on one line, nothing else. Never invent a decision number, a ruling or a fact: cite only what the attached files say (file and section); what they cannot settle is one QUESTION line. Write plainly, with no markdown.";

    /** '' when the Batch API's pool may take a call now, else its one line (its usage hold, no key). Never throws. */
    public static function batchWhy(PDO $pdo): string
    {
        try {
            require_once __DIR__ . '/BatchRun.php'; if (($h = BatchRun::holdLine($pdo)) !== '') return $h;
            require_once __DIR__ . '/AiClient.php'; if (AiClient::claudeKey() === '') return 'Not sent: Claude isn\'t connected (ANTHROPIC_API_KEY in .env).';
        } catch (Throwable $x) { return 'Not sent: ' . mb_substr($x->getMessage(), 0, 120); }
        return '';
    }

    /** The job's files (on main): decisions/index.md and up to BATCH_DECISIONS decisions, the attached ones first, then the numbers its words name. */
    public static function batchFiles(PDO $pdo, array $t, ?callable $read = null): array
    {
        require_once __DIR__ . '/DocsRepo.php'; $read = $read ?? self::$docs ?? fn (string $p) => DocsRepo::now($p);
        $idx = $read('decisions/index.md'); if ($idx === null) return [];
        $want = array_map(fn ($a) => (string) $a['adr'], GaugeTasks::adrs($pdo, (int) $t['id']));
        preg_match_all('/\b(0\d{3})\b/', (string) ($t['what'] ?? '') . ' ' . (string) ($t['why'] ?? '') . ' ' . (string) ($t['done_when'] ?? '') . ' ' . (string) ($t['hold'] ?? ''), $m);
        $files = ['decisions/index.md'];
        foreach (array_unique(array_merge($want, $m[1])) as $n) {
            if (count($files) > self::BATCH_DECISIONS) break;
            if (preg_match('/^\| ' . preg_quote($n, '/') . ' \| \[[^\]]*\]\(([\w.-]+\.md)\)/m', $idx, $f) && $read('decisions/' . $f[1]) !== null) $files[] = 'decisions/' . $f[1];
        }
        return $files;
    }

    /** The brief's Batch-lane section: what to answer, as lines the site reads (parseBatchAnswer). */
    public static function batchAsk(string $kind, array $files): array
    {
        $L = ['', '6. The Batch lane (#2032): this step was sent by the Batch API, not a session',
            '- Claude\'s subscription is held, so this step went as one Batch request on the API credit (decisions/0183 note 8). Ignore every instruction above to run a command, git grep, read a file or write queue.py records: you can\'t, and the site records your answer itself under this call\'s name.',
            '- What you have for the ADR manager\'s check: ' . ($files ? implode(', ', $files) . ' (attached below; the index names every decision, its status and what replaced it)' : 'nothing attached: what is not settled by the ticket\'s own words is a QUESTION') . '. Cite only these.',
            '- Answer with these lines only, each on one line, in this order:'];
        if ($kind === 'scope') array_push($L,
            'GOAL: <its goal, citing its source> (only when its gate still needs a goal)',
            'DONE WHEN: <one or two lines a check can confirm on the live site or in its records> (only when its gate still needs it; a job it waits for is named, e.g. "sales_tick runs every hour")',
            'DECISIONS: <the numbers it rests on, e.g. 0182,0183; only decisions in the index> or none',
            'QUESTION: <one precise question: exactly what is missing and who decides it> (only when a field can\'t be settled; fill the rest)',
            'RESULT: done — <one line> (or RESULT: question — <the question, in one line>)');
        else array_push($L,
            'DECISION: <exactly the one record section 3a asks for: "<role> Tier N review: pass|changes|tier 5 — <the Prior Ruling Check\'s citations and why>" or, for a question, "<role> Tier N answer: <the answer, with its citations>">',
            'RESULT: done — <one line>');
        return $L;
    }

    /** Sends the call's brief as one batch (BatchRun::submitTask). '' when sent, else the Batch API's line (the caller Delays the ticket with it). */
    public static function viaBatch(PDO $pdo, int $id, string $kind, string $call, string $brief, array $mx = []): string
    {
        require_once __DIR__ . '/BatchRun.php';
        $t = GaugeTasks::task($pdo, $id); if (!$t) return 'No ticket #' . $id . '.';
        $files = self::batchFiles($pdo, $t);
        $model = 'claude-' . ((string) ($mx[0] ?? '') ?: 'sonnet') . '-5-5'; if (!isset(BatchRun::PRICE[$model])) $model = 'claude-sonnet-5-5';
        $job = ['id' => 'task-' . $call, 'ticket' => $id, 'model' => $model, 'effort' => (string) ($mx[1] ?? '') ?: 'medium', 'max_tokens' => self::BATCH_MAX_TOKENS,
            'system' => self::BATCH_SYSTEM, 'prompt' => $brief . "\n" . implode("\n", self::batchAsk($kind, $files)), 'files' => $files];
        return BatchRun::submitTask($pdo, $id, $call, $job, (float) self::KINDS[$kind][2], 'Project Manager (the Batch lane, #2032)');
    }

    /** Pure: the answer's lines: ['goal', 'done_when', 'adrs' (list, or ['none']), 'question', 'decision', 'result' => [status, line]]. Missing ones are ''. */
    public static function parseBatchAnswer(string $text): array
    {
        $a = ['goal' => '', 'done_when' => '', 'adrs' => [], 'question' => '', 'decision' => '', 'result' => ['', '']];
        foreach (preg_split('/\R/', $text) as $l) {
            $l = trim((string) preg_replace('/^[\s>#*-]+/u', '', str_replace(['**', '`'], '', $l)));   // a key dressed up (bullets, bold, code) reads the same
            if (!preg_match('/^(GOAL|DONE WHEN|DECISIONS?|QUESTION|RESULT)\s*:\s*(.*)$/u', $l, $m)) continue;
            $v = trim($m[2]); $k = $m[1];
            if ($k === 'GOAL' && $a['goal'] === '') $a['goal'] = $v;
            elseif ($k === 'DONE WHEN' && $a['done_when'] === '') $a['done_when'] = $v;
            elseif ($k === 'DECISIONS' && !$a['adrs']) $a['adrs'] = preg_match('/^none\b/i', $v) ? ['none'] : (preg_match_all('/\b(0\d{3})\b/', $v, $n) ? array_values(array_unique($n[1])) : []);
            elseif ($k === 'DECISION' && $a['decision'] === '') $a['decision'] = $v;
            elseif ($k === 'QUESTION' && $a['question'] === '') $a['question'] = $v;
            elseif ($k === 'RESULT' && $a['result'][0] === '') $a['result'] = preg_match('/^(done|question|asked|refused|failed)\b\s*(?:[\x{2014}\x{2013}:-]+\s*)?(.*)$/iu', $v, $r) ? [strtolower($r[1]), trim($r[2])] : ['', $v];
        }
        return $a;
    }

    /**
     * A batch-lane call's answer came back (BatchRun::finish): applied as the records its session would have written, under the call's name
     * (the gate's goal, Done when and decisions while it is the ticket's running scope call, mayGate; the one question; the approve call's verdict
     * or answer), then its outcome, which outcome() reads as any call's: done on its evidence, asked on its question, else failed. Returns its status.
     */
    public static function onBatchAnswer(PDO $pdo, int $id, string $call, string $text): string
    {
        $as = self::AS_PREFIX . $call . ')'; $kind = self::callKind($pdo, $id, $call); $t = GaugeTasks::task($pdo, $id);
        if (!$t || (string) ($t['session'] ?? '') !== $as || $kind === '') return '';   // ended meanwhile (its ticket closed, or given back): nothing to apply
        $a = self::parseBatchAnswer($text); $res = [];
        if ($kind === 'scope' && self::mayGate($pdo, $id, $as)) {
            $miss = implode(' ', GaugeTasks::gate($pdo, $t));
            if ($a['goal'] !== '' && trim((string) ($t['goal'] ?? '')) === '') $res[] = GaugeTasks::edit($pdo, $id, ['goal' => mb_substr($a['goal'], 0, 400)], $as);
            if ($a['done_when'] !== '' && trim((string) ($t['done_when'] ?? '')) === '') {
                if (($dj = GaugeTasks::doneWhenJob($a['done_when'])) !== '') { if ($a['question'] === '') $a['question'] = 'Done when: the plan gate refused "' . mb_strimwidth($a['done_when'], 0, 200, '…') . '": ' . $dj . '. Who names the job it waits for (the Project Manager)?'; }
                else $res[] = GaugeTasks::edit($pdo, $id, ['done_when' => mb_substr($a['done_when'], 0, 2000)], $as);
            }
            if ($a['adrs'] && !GaugeTasks::adrs($pdo, $id) || ($a['adrs'] && stripos($miss, 'decision') !== false))
                foreach ($a['adrs'] as $n) { try { $res[] = $n === 'none' ? GaugeTasks::noDecision($pdo, $id, $as) : GaugeTasks::adrAttach($pdo, $id, $n, $as); } catch (Throwable $x) { $res[] = 'decision ' . $n . ' not attached: ' . $x->getMessage(); } }
        }
        if ($a['question'] !== '' && in_array($kind, self::ASK_KINDS, true)) QueueDispatch::record($pdo, $id, $as, 'question', mb_substr($a['question'], 0, 2000), 'PM task call');
        if ($kind === 'approve' && $a['decision'] !== '') QueueDispatch::record($pdo, $id, $as, 'decision', mb_substr($a['decision'], 0, 4000), 'PM task call');   // its verdict or answer: acted on at once (verdict())
        $r0 = $a['result'][0];
        $status = $a['question'] !== '' && in_array($kind, self::ASK_KINDS, true) ? 'asked' : (trim($text) === '' || $r0 === '' ? 'failed' : (['question' => 'asked', 'asked' => 'asked'][$r0] ?? $r0));
        $line = $a['result'][1] !== '' ? $a['result'][1] : (trim($text) === '' ? 'its batch came back with no text (BLANK)' : ($a['result'][0] === '' ? 'its answer had no RESULT line' : ''));
        $body = 'Task call ' . $call . ': ' . $status . ' · the Batch lane (#2032): ' . mb_substr($line, 0, 400) . ($res ? ' · applied: ' . mb_substr(implode('; ', $res), 0, 400) : '');
        QueueDispatch::record($pdo, $id, $as, 'outcome', $body, 'PM task call');   // outcome() frees the ticket, judges it on its evidence and starts what follows
        return $status;
    }

    /**
     * A batch-lane call whose batch ended without an answer (BatchRun: a refusal after it was taken, left sending, gave up): the call ends failed
     * with the batch's own line, as a session call that failed (counted with its kind's, its help request), so its ticket is never held by it. Lines.
     */
    public static function batchLost(PDO $pdo, int $limit = 20): array
    {
        $calls = [];
        foreach ($pdo->query("SELECT id, session FROM control_gauge_tasks WHERE session LIKE 'PM task call (%' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r)
            if (preg_match('/^PM task call \((\S+)\)$/', (string) $r['session'], $m)) $calls['site:task-' . $m[1]] = [(int) $r['id'], $m[1], (string) $r['session']];
        if (!$calls) return [];
        require_once __DIR__ . '/BatchRun.php';
        $st = $pdo->prepare('SELECT name, error FROM ' . Database::t('ai_batches') . " WHERE status = 'failed' AND name IN (" . implode(',', array_fill(0, count($calls), '?')) . ')');
        try { $st->execute(array_keys($calls)); } catch (Throwable $x) { return []; }
        $out = [];
        foreach (array_slice($st->fetchAll(PDO::FETCH_ASSOC), 0, $limit) as $b) {
            [$id, $call, $as] = $calls[(string) $b['name']];
            QueueDispatch::record($pdo, $id, $as, 'outcome', 'Task call ' . $call . ': failed · the Batch lane (#2032): its batch ended with no answer: ' . mb_substr((string) $b['error'], 0, 300), 'PM task call');
            $out[] = '#' . $id . ' (' . $call . '): its batch ended with no answer; the call ended failed.';
        }
        return $out;
    }

    /** Failed collect calls on a ticket: the 0182 incidents of the calls recorded as "Called a task session (collect, call <call>)". */
    public static function collectFailures(PDO $pdo, int $id): int
    {
        try { require_once __DIR__ . '/Corrections.php'; Corrections::ensure($pdo); } catch (Throwable $x) {}
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions i WHERE i.task_id = ? AND i.kind = 'incident' AND i.rule = '" . self::RULE . "' AND (i.who_ref LIKE 'PM task call (%' OR i.role = '" . self::SESSION_ROLE . "collect')
            AND i.etype <> '" . self::LOST . "'
            AND (i.role = '" . self::SESSION_ROLE . "collect' OR EXISTS (SELECT 1 FROM control_ticket_sessions c WHERE c.task_id = i.task_id AND c.kind = 'decision'
                AND c.body LIKE CONCAT('Called a task session (collect, call ', SUBSTRING(i.who_ref, 15, CHAR_LENGTH(i.who_ref) - 15), ')%')))
            AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions a WHERE a.task_id = i.task_id AND a.kind = 'question' AND a.session = i.who_ref AND a.body NOT LIKE 'Help request%')");   // help plan G17: a call that asked its question didn't fail
        $st->execute([$id]); return (int) $st->fetchColumn();
    }

    /** Failed calls of one gate kind on a ticket since its last session resolution, never a machinery-typed one (#628 R3, as failures()). */
    public static function kindFailures(PDO $pdo, int $id, string $kind): int
    {
        try { require_once __DIR__ . '/Corrections.php'; Corrections::ensure($pdo); } catch (Throwable $x) {}
        $call = "SUBSTRING(i.who_ref, 15, CHAR_LENGTH(i.who_ref) - 15)"; $mach = "'" . implode("', '", self::MACHINERY) . "'";
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions i WHERE i.task_id = ? AND i.id > ? AND i.kind = 'incident' AND i.rule = '" . self::RULE . "' AND (i.who_ref LIKE 'PM task call (%' OR i.role LIKE '" . self::SESSION_ROLE . "%')
            AND i.etype NOT IN ($mach)
            AND (i.role = CONCAT('" . self::SESSION_ROLE . "', ?) OR EXISTS (SELECT 1 FROM control_ticket_sessions c WHERE c.task_id = i.task_id AND c.kind = 'decision' AND c.body LIKE CONCAT('Called a task session (', ?, ', call ', $call, ')%')))
            AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions a WHERE a.task_id = i.task_id AND a.kind = 'question' AND a.session = i.who_ref AND a.body NOT LIKE 'Help request%')");   // help plan G17
        $st->execute([$id, self::resolvedAt($pdo, $id), $kind, $kind]); return (int) $st->fetchColumn();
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
     * An approve call in answer mode (#1136, order 9) records "<role> Tier N answer: …" instead: onReply closes its question.
     */
    public static function verdict(PDO $pdo, int $id, string $session, string $body): string
    {
        if (!preg_match('/^PM task call \((\S+)\)$/', $session, $m) || self::callKind($pdo, $id, $m[1]) !== 'approve') return '';
        if (($qid = self::answerOf($pdo, $id, $m[1])) > 0) { $a = self::parseReply($body); return $a ? self::onReply($pdo, $id, $session, $qid, $a) : ''; }   // an answer call records its answer, never a review
        $v = self::parseVerdict($body); if (!$v) return '';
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
    public static function briefFrom(array $t, string $kind, ?array $answer, array $paths, string $call, string $as, string $ask = '', string $answered = ''): string
    {
        [$turns, $mins, $usd, $does] = self::KINDS[$kind]; $id = (int) $t['id'];
        // #1136 (order 9): an approve call in answer mode: its ask's fourth line is "answer|<question id>|<the asking kind>|<the question>"
        $am = $kind === 'approve' && preg_match('/^answer\|(\d+)\|([\w-]*)\|(.*)$/su', (string) (explode("\n", $ask, 4)[3] ?? ''), $amm) ? [(int) $amm[1], $amm[2], trim($amm[3])] : null;
        if ($am) $does = 'Answer the one open question below as the role named below, within that role\'s authority, after the ADR manager\'s check: the answer where a decision or ruling sets it or the role may decide it, or "tier 5" where only a Founder ruling can';
        // #1136 (decisions/0182 §2.1–2.2, note of 2026-12-11): a plan that names repository tooling and no site file is applied in this
        // repository and landed on main by the job, with no site release
        require_once __DIR__ . '/DraftCheck.php'; $tools = $kind === 'apply' && DraftCheck::toolsOnly($paths);
        if ($tools) $does = ($answer ? 'Apply the fetched batch answer' : 'Build the change its build brief describes') . ' onto this repository\'s own tooling (' . implode(', ', DraftCheck::TOOLING) . '), run its tests, and commit it on the call\'s branch: the job lands it on main; a tools-only ticket has no site release and send.py is not used';
        // #1136 r4: an apply with no fetched batch answer builds from the ticket's own plan (briefApply): its build brief is the draft
        $fromBrief = $kind === 'apply' && !$answer;
        if ($fromBrief && !$tools) $does = 'Build the change its build brief describes onto the live mirror, run its tests, and send it with send.py';
        $q = 'python3 tools/page-audit/queue.py record ' . $id; $by = ' --as "' . $as . '"';
        $or = fn ($v, $d) => trim((string) $v) !== '' ? trim((string) $v) : $d;
        $L = ['TASK BRIEF · decisions/0182 §2.2 · task #' . $id . ' · ' . $kind . ' · call ' . $call,
            'You are a task call, not a standing session: do this one task, record it on the ticket, and end. ' . $does . '.', '',
            '1. The ticket',
            '- Id: #' . $id . ' (' . trim((string) ($t['what'] ?? '')) . ')',
            '- Goal: ' . $or($t['goal'] ?? '', 'none written'),
            '- Done when: ' . $or($t['done_when'] ?? '', 'none written'), '',
            '2. Scope',
            '- Paths you may touch: ' . ($kind === 'mockup' ? 'design/mockups/' . $id . '/ in this repository only (the mockup\'s files); you read the live mirror (traverse-3way-sync/: sync-app/ = app/, sync-storage/ = website/, sync-trvgo/ = trvgo/) and change no site file' : '') . ($kind === 'mockup' ? '' : (in_array($kind, ['collect', 'scope', 'approve', 'design-review', 'release-review'], true) ? 'none: you read the live mirror (traverse-3way-sync/: sync-app/ = app/, sync-storage/ = website/, sync-trvgo/ = trvgo/) and this repository, and change no file' . ($paths ? '; its plan so far names ' . implode(', ', $paths) : '')
                : ($paths ? implode(', ', $paths) : 'none named in its plan: touch no file; record a question and end with RESULT: refused'))),
            ...($kind === 'apply' && !$answer && trim((string) ($t['build_brief'] ?? '')) !== '' ? ['- Its build brief (what to build): ' . mb_strimwidth(trim((string) $t['build_brief']), 0, 4000, '…')] : []),
            '- The batch answer to apply: ' . ($answer ? 'batch ' . $answer['batch'] . ' (ticket record #' . $answer['record'] . '); its files: ' . ($answer['files'] ? implode(', ', $answer['files']) : 'none saved') : 'none (a ' . $kind . ' task)'), '',
            '3. The rules that apply (only these, each with its source)'];
        foreach (self::RULES as [$rid, $words, $src, $kinds]) if (in_array('*', $kinds, true) || in_array($kind, $kinds, true)) $L[] = '- ' . $rid . ': ' . $words . ' (source: ' . $src . ')';
        // #1136 (order 9): what was answered on this ticket travels with the next call of the asking kind, so it builds on it and never asks it again
        if (trim($answered) !== '' && in_array($kind, self::ASK_KINDS, true)) $L[] = '- Answered on this ticket already (build on it; never ask it again): ' . mb_strimwidth(trim($answered), 0, 1600, '…');
        if ($kind === 'collect') {   // the plan step (CEO queue move 1190): the PM answers its own "Draft needs the Project Manager" ask
            $L[] = ''; $L[] = '3a. The plan step (what this collect call is for)';
            $L[] = '- The ask on the ticket: ' . ($ask !== '' ? mb_strimwidth(trim($ask), 0, 600, '…') : 'none open: record that and end with RESULT: refused');
            $L[] = '- Its words: ' . mb_strimwidth(trim((string) ($t['what'] ?? '')), 0, 1500, '…') . (trim((string) ($t['in_scope'] ?? '')) !== '' ? ' · Scope so far: ' . mb_strimwidth(trim((string) $t['in_scope']), 0, 800, '…') : '') . (trim((string) ($t['build_brief'] ?? '')) !== '' ? ' · Brief so far: ' . mb_strimwidth(trim((string) $t['build_brief']), 0, 800, '…') : '');
            $L[] = '- Read the live mirror (traverse-3way-sync/) for what the ticket\'s words name (git grep the classes, functions, tables and pages) and decide which files of the site the change touches: at most ' . (class_exists('DraftCheck') ? DraftCheck::lim('draft_max_files') : 12) . ' (Thresholds draft_max_files), each a file (not a folder), as app/…, website/… or trvgo/… paths (the site\'s paths, not the mirror\'s sync-… ones); a new file may be named; a ticket that fixes this repository\'s own tooling (the pipeline\'s runner, checks or workflows) and touches no site file names those files instead, as tools/…, .github/… or workers/… paths only (decisions/0182 §2.1–2.2, note of 2026-12-11: its draft carries them from this repository and its apply lands on main with no site release; a .github/workflows/ file waits for a Tier 4 review of its draft); when the files together are too large for one draft (the ask says so), the large ones are named with the functions they change, as path::fn1,fn2.';
            $L[] = '- Write a short build brief (at most 12 lines): what changes in each file, by function, and how it is tested. Draft no code.';
            $L[] = '- The ticket\'s earlier drafts, when any, are in this repository at research/ai-results/site-draft-' . $id . '*/ (PLAN, FILES, CHANGES, QUESTIONS): read the newest one first.';
            $L[] = '- If the ask quotes a draft\'s questions, answer each one in the brief (decide it from the decisions and the live mirror; a question only Jason can answer goes in a question record instead). A draft for a ticket that touches the site changes only the site\'s files: tests under tools/ are written by the apply session, so never name a tools/ file beside a site file in the scope, and say in the brief which test the apply session adds (only a tools-only ticket\'s scope names tools/, .github/ or workers/ files). What the ticket can\'t settle in this release (another endpoint, a later part) is left out of the scope and said in the brief as a follow-up.';
            $L[] = '- If the ask says a file is too large to carry whole, name the functions it changes as path::fn1,fn2 (functions or methods, at most ~6 (the CEO\'s #628 brief, 2026-12-10), named as the file has them, commas without spaces; a new function goes beside a named one): the draft carries only those, with the file\'s first lines. When the change can\'t be said as named functions, record a question "Split the ticket: <how>" and end with RESULT: question — <it, in one line>.';
            $L[] = '- Record them on the ticket in one move: python3 tools/page-audit/queue.py plan ' . $id . $by . ' --scope "<path>, <path>" --brief "<the brief>". The site refuses a scope that names no file of the site and none of the repository\'s tooling; setting it answers the ask, and the Project Manager drafts it by batch on its next run.';
            $L[] = '- If the ticket\'s words are not enough to name the files, record one question (' . $q . ' question' . $by . ' --note "<exactly what is missing, and who decides it>"; when the ticket touches no site file and none of this repository\'s tooling, say so in it) instead and end with RESULT: question — <it, in one line>. The question is your result, not a failure: it is answered by code where the answer is set, else by the role with authority at its tier, then the next call starts (help plan G17; CLAUDE.md R20).';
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
            $L[] = '- Fill only what it is missing; never write over a goal or Done when already written. Where its words and the decisions can\'t settle a field, record one question naming exactly what is missing and who decides it (' . $q . ' question' . $by . ' --note "…"), fill the rest, and end with RESULT: question — <it, in one line>. The question is your result, not a failure: it is answered by code where the answer is set, else by the role with authority at its tier, then the gate runs again (help plan G17; CLAUDE.md R20). A proposal beyond what is set is said as "Suggest a change to <decision>: …", never applied.';
        }
        if ($am) {   // the answer call (#1136; pipeline map 2026-12-11 order 9; CLAUDE.md R20): the role with authority answers the question
            [$tier, $role, $hold] = array_pad(explode("\n", $ask, 4), 3, '');
            $L[] = ''; $L[] = '3a. The question (what this answer call is for)';
            $L[] = '- You answer as ' . ($role !== '' ? $role : 'the Project Manager (8)') . ', Tier ' . ($tier !== '' ? $tier : '2') . '. The question (#' . $am[0] . ', asked by its ' . ($am[1] !== '' ? $am[1] : 'planning') . ' step): "' . mb_strimwidth($am[2], 0, 1500, '…') . '"';
            $L[] = '- Its words: ' . mb_strimwidth(trim((string) ($t['what'] ?? '')), 0, 1200, '…') . ' · Done when: ' . $or($t['done_when'] ?? '', 'none') . (trim((string) ($t['in_scope'] ?? '')) !== '' ? ' · Scope: ' . mb_strimwidth(trim((string) $t['in_scope']), 0, 800, '…') : '') . (trim($hold) !== '' ? ' · What holds it: ' . mb_strimwidth(trim($hold), 0, 400, '…') : '');
            $L[] = '- First the ADR manager\'s check (R3, R20): git grep decisions/, faq.md, handoffs/ and the live mirror (traverse-3way-sync/) for what the question names; its records are in releases/queue-moves.json (search "\"id\": ' . $id . '"). Cite what is set, by file and section. Set already, never asked again: the R5 link question, ' . self::R5_SET . '.';
            $L[] = '- Answer within the role\'s authority (decisions/0179, 0180 §1, §4; CLAUDE.md R20: Tiers 1-2 are the Project Manager\'s, Tier 3 its lane manager\'s, Tier 4 the executive\'s over the lane, the CFO\'s for money): "already set: <source>" where a decision or a recorded ruling states it; else decide it when it is this role\'s to decide, naming the rule you rest on. A proposal beyond what is set is said as "Suggest a change to <decision>: …", never applied. Real money keeps its person\'s check whatever you say (R29).';
            $L[] = '- Only what needs a Founder ruling (a new rule, a money policy, the mission) is "tier 5", never decided here: nothing below Tier 5 goes to him (Jason, 2026-12-11, #1136 move 7899).';
            $L[] = '- Record exactly one: ' . $q . ' decision' . $by . ' --note "' . ($role !== '' ? $role : '<role>') . ' Tier ' . ($tier !== '' ? $tier : '2') . ' answer: <the answer, with its citations>" (or "… answer: tier 5 — <what the Founder must rule, and that no decision sets it>"). The site acts on it at once: an answer closes the question and its ' . ($am[1] !== '' ? $am[1] : 'planning') . ' step\'s next call starts when you end; tier 5 becomes the Decision Brief the CEO takes to Jason.';
        }
        if ($kind === 'approve' && !$am) {   // the tier's role call (#628 R3): its verdict on the ticket, within its authority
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
                $L[] = '- When the ticket changes no page a person sees, or its words and Done when can\'t settle what to draw, record one precise question instead (' . $q . ' question' . $by . ' --note "Design: <exactly what is missing, or why no page changes, citing its words>; the Project Manager decides (queue.py design ' . $id . ' notpage --note …)"), draw nothing, and end with RESULT: question. When no page changes and the ticket\'s words name no page path, the site records the Project Manager\'s notpage itself (DesignGate::noPageByRule).';
            } else {
                $L[] = '- To look again at a width (optional): npm install --no-save --no-audit --no-fund playwright@1.48.2 && npx playwright install --with-deps chromium, then node tools/pm-task/mockup_shot.mjs --html <the mockup\'s .html> --out /tmp/look.';
                $L[] = '- The mockup to review: ' . ($ref !== '' ? $ref : 'none recorded: record that and end with RESULT: refused') . ' (in this repository; Read the two PNGs and the HTML).';
                $L[] = '- Review it as each role below, each only for what that role checks, against the ticket\'s Done when and the rules above:';
                foreach (array_slice($A, 2) as $l) { $p = explode('|', $l, 3); if (count($p) === 3) $L[] = '  - ' . $p[1] . ' (--role ' . $p[0] . '): ' . $p[2]; }
                // #1033 (help plan G34; Jason's ruling 3 of 2026-12-10): a re-review checks what it asked for and what changed, not the whole mockup again
                $er = ''; foreach (array_slice($A, 2) as $l) if (str_starts_with($l, 'earlier|')) $er = trim(substr($l, 8));
                if ($er !== '') $L[] = '- This is a re-review (a newer mockup after earlier verdicts; the changes asked then: ' . mb_strimwidth($er, 0, 1500, '…') . '). Each role above checks only: (1) the changes it asked for earlier, (2) what the new mockup changed from the previous one, (3) a page standard broken (R17, R23, R24, R26) or the Done when unmet. Any other new point is a pass with the note "for the build", not changes (as the Editorial Director already does). Each role is still asked again (0180 §8\'s note holds).';
                $L[] = '- Record one verdict per role: python3 tools/page-audit/queue.py design ' . $id . ' review --role <slug> --verdict pass|changes --note "<what you checked; for changes, exactly what to change>"' . $by . '. Changes go back to the designer by themselves; when every role has passed, the Project Manager\'s approval follows by rule.';
                $L[] = '- Where a role\'s check needs what the mockup doesn\'t show (a state, the words), that role\'s verdict is "changes" naming it, never a guess.';
            }
        }
        if ($kind === 'release-review') foreach (self::reviewBrief($id, $ask, $q, $by) as $l) $L[] = $l;   // #1136 r7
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
            $L[] = $fromBrief ? self::BRIEF_BUILD : '- Apply the draft with code, never by hand: python3 tools/pm-task/apply_draft.py <the draft-<id>.md named above> --repo . --out . It checks each file\'s fingerprint against this repository and that each OLD block (exact text, which may end mid-line) occurs exactly once, and writes the changed files in place; it refuses a draft that names a site file. When it refuses, record its line as your result and end RESULT: fail.';
            $L[] = '- Tests are yours: run the tests beside each changed file (tools/**/test_*.py with python3 -m pytest or unittest, the *-tests/ scripts its Done when names) and update one that asserts what the draft replaces, in the same commit, named in your result record. End RESULT: fail only when the draft\'s own behaviour is wrong against the ticket\'s Done when, or it breaks a test of something it doesn\'t touch.';
            $L[] = '- Commit only the draft\'s files and their tests, on the branch ' . $br . ', and stop there: git checkout -b ' . $br . ' && git add <the paths> && git commit -m "#' . $id . ': <what changed> (task call ' . $call . ')". Never push to main and never merge: the job lands the branch after you (tools/pm-task/land.py: every changed file must be under tools/, .github/ or workers/, else it is refused) and its outcome says "landed on main" only once main holds your commit. The site then checks main itself, and the ticket goes to Confirmation and its verify call.';
        }
        if (!$tools && ($kind === 'apply' || $kind === 'verify')) $L[] = '- The live mirror is already checked out in this job at traverse-3way-sync/ (sync-app/ = app/, sync-storage/ = website/, sync-trvgo/ = trvgo/): read it there, start every changed file from it, and pass --mirror traverse-3way-sync to send.py; never clone it again. Never edit a file in traverse-3way-sync/ itself: copy it to build/<its site path> (app/…, website/…, trvgo/…) and change the copy (#13\'s call 13-261212045502 edited the mirror in place and send.py saw no change).';
        // #628: code applies the draft, not the session by hand. #843's call 843-261210132838 read an OLD block as whole lines, found it 0 times and
        // stopped, although each of the draft's six OLD blocks occurs exactly once in the live file (an OLD block may end mid-line: DraftCheck::parse)
        if ($fromBrief && !$tools) $L[] = self::BRIEF_BUILD;
        // #1136 r7: the rework of a release its review sent back: the changes asked are the brief, and its resend is reviewed only for them
        if ($kind === 'apply' && preg_match('/^rework\|0\|([^|]*)\|(.*)$/su', $ask, $rv)) {   // #1136 r11: the rework of a failed verify
            $L[] = '- Rework after a failed verify (#1136 r11): the ticket\'s release ' . ($rv[1] !== '' ? $rv[1] . ' ' : '') . 'is live, and its verify call found: ' . mb_strimwidth(trim($rv[2]), 0, 1500, '…') . ' Build what makes the ticket\'s Done when true on live, over the newest live mirror (the live release is the base: change only what the verify found short, and add a test or check that shows it where the verify could not see it). Send it as a new release with "ticket"; nothing is replaced, the live release stays.';
            $L[] = '- When the live release already makes the Done when true and only the evidence was short (the parts the verify said "not shown"; #370 and #372, #1136 r12): change no site file and send no zip. Add the test or check that shows each such part under tools/ (it runs against the live mirror; this job has a test database), run it, and commit only it on the branch pm-task-' . $call . ': git checkout -b pm-task-' . $call . ' && git add <its paths> && git commit -m "#' . $id . ': evidence for its live release (task call ' . $call . ')". Never push it elsewhere and never merge: the job lands the branch on main, and the ticket goes back to Confirmation on its live release with a new verify call that runs your test. Name no zip and end RESULT: pass — evidence: <the test and what it shows>. A part no test can show (a live page at 1280 and 390, a nightly run) is said as such in your result record.';
        } elseif ($kind === 'apply' && preg_match('/^rework\|(\d+)\|([^|]*)\|(.*)$/su', $ask, $rw)) {
            $L[] = (str_starts_with(trim($rw[3]), self::CHECKS_FAILED) ? '- Rework (#1136 r13): release #' . $rw[1] . ' (' . $rw[2] . ') was withdrawn by its own checks on staging, which found: ' . mb_strimwidth(trim($rw[3]), 0, 1500, '…') . ' Fix exactly what they found and nothing else (a check that names the ticket\'s Done when is answered by making the page show it):'
                : '- Rework (A7; #1136 r7): release #' . $rw[1] . ' (' . $rw[2] . ') was withdrawn by its review, which asked: ' . mb_strimwidth(trim($rw[3]), 0, 1500, '…') . ' Build exactly those changes and nothing else:') . ' start from the withdrawn build\'s files (releases/inbox/' . $rw[2] . ' on main) over the newest live mirror, change only what the review asked, and add no file it didn\'t carry.';
            $L[] = '- Put "replaces": ["' . $rw[2] . '"] in its release.json (with "team_ticket" and "ticket"): the resend fast path (#534, #1123) reuses its before look, the reviews that passed carry over, and the review that asked looks again only at what it asked.';
        }
        if ($kind === 'apply' && !$tools && !$fromBrief) $L[] = '- Apply the draft with code, never by hand: python3 tools/pm-task/apply_draft.py <the draft-<id>.md named above> --mirror traverse-3way-sync --out build. It checks each file\'s fingerprint and that each OLD block (exact text, which may end mid-line) occurs exactly once, and writes the changed files under build/ at their site paths; zip from there. When it refuses, record its line as your result and end RESULT: fail.';
        // help plan G23 (#372): tests under tools/ are the apply session's (the collect brief above, DraftCheck's draft prompt), so no draft can
        // change one; call 372-261210180613 applied cleanly and ended fail because tools/staging-tests/collation.php still asserted the CONVERT form the
        // draft removes, asking for a redraft no draft could make (moves 2635-2647)
        if ($kind === 'apply' && !$tools) $L[] = '- Tests are yours: an existing test under tools/ that asserts what the draft replaces (the old behaviour, an old query, an old line) is updated by you to the draft\'s behaviour, in the same PR, and named in your result record; never ask for a redraft for it. End RESULT: fail only when the draft\'s own behaviour is wrong against the ticket\'s Done when, or it breaks a test of something it doesn\'t touch.';
        // A7 (#1014 move 6005): an agent's release is marked so the site reviews its effect on staging; send.py refuses only a ticket the Team holds
        if ($kind === 'apply' && !$tools) $L[] = '- Send it with --team-ticket ' . $id . ', and put "team_ticket": ' . $id . ' in its release.json: the site reviews an agent\'s release on staging (a change to a visitor-facing page holds for the Design reviewer and its Tier 4 executive). When send.py refuses it (the Team holds the ticket for the Founder), record its line as your result and end RESULT: refused — held: <its line>.';
        if ($kind === 'apply' && !$tools) $L[] = '- If nothing was sent, return the claims send.py took: python3 tools/page-audit/checkout.py release <the paths> --release <zip> (#22\'s call 22-261210085151 left them for 4 hours).';
        if ($kind === 'apply' && !$tools) $L[] = '- When you send a zip, name it on the ticket too: python3 tools/page-audit/queue.py release ' . $id . ' <zip>' . $by . ' (the record alone doesn\'t: without it the ticket stays at Building and no verify call follows its Live). It counts only once the zip is on main: the job lands your PR after you (land.py), and a zip that never reaches main sends the ticket back to Building with why (help plan G24); say in your RESULT line whether your PR merged.';
        if ($kind === 'verify') $L[] = '- The live site: this job already read it, read-only, as the test Executive (tools/page-audit/live-read.mjs, read \'verify\'): live-read/ holds queue.json (every open ticket\'s row and the release records with their Live times) and the text of the Control Board, Alarms, Scheduled tasks (each job\'s last run and next due), Thresholds and Switches pages (live-read/verify-<page>-1280.txt and .json, one per page: verify-control-, verify-alarms-, verify-scheduler-, verify-thresholds-, verify-switches-). Judge the ticket\'s Done when from them and the live mirror; if live-read/ is missing, end RESULT: fail, not refused.';
        if ($kind === 'verify' && preg_match('/^evidence\|([0-9a-f]{7,40})$/', $ask, $evm)) $L[] = '- Evidence (#1136 r12): this ticket\'s last verify found parts "not shown", and its rework added the test that shows them, landed on main as commit ' . $evm[1] . ' (git show --stat ' . $evm[1] . '). Run that test here against the live mirror (traverse-3way-sync/sync-app as app/; the test database above): a part it shows passing counts as shown, cited by the test\'s path and its passing lines.';
        if ($kind === 'verify' && trim((string) ($t['stand_in_runs'] ?? '')) !== '') $L[] = '- ' . trim((string) $t['stand_in_runs']);
        if ($kind === 'verify') $L[] = '- In your result record, say for each part of the Done when what you saw and where (the file in live-read/ or the mirror\'s path); a part none of them shows is said as "not shown", with the event it needs and when that event is next due if the Scheduled tasks page says.';
        $L[] = '- Release: ' . ['apply' => $tools ? 'none: a tools-only ticket has no site release; your result is the commit on your branch, landed on main by the job' : 'send it with send.py as its plan says, and record its zip', 'verify' => 'none: you check, you send nothing', 'collect' => 'none: your result is the ticket\'s scope and build brief (queue.py plan), named in your result record',
            'scope' => 'none: your result is its gate\'s fields (queue.py goal, done-when, adr) or one precise question, named in your result record', 'approve' => $am ? 'none: your result is the answer record' : 'none: your result is the verdict record',
            'mockup' => 'none: your result is the mockup\'s files on main and its design record, or one precise question', 'design-review' => 'none: your result is one review record per role',
            'release-review' => 'none: your result is one review record per role due, in the exact words the release waits for'][$kind] . '.';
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
        // #1136 (order 11): an outcome that comes back after its call was marked call-lost stands; the lost mark stops counting (isLost, state)
        if (self::lostMarked($pdo, $id, $call)) QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ': its outcome came back late (' . $status . '), after it was marked call-lost: the outcome stands and the lost mark no longer counts.', 'project-manager');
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
        if ($status === 'done' && $kind === 'release-review' && !self::reviewed($pdo, $id, $session)) { $status = 'failed'; $detail = trim('no review recorded ("Design review of release #N: …" or "Tier 4 review of release #N: …")' . ($detail !== '' ? ' · ' . $detail : '')); }
        // #1136 r7: a review call that asked for changes ends: the agent's rework starts now that the ticket is free
        if ($kind === 'release-review') { try { self::afterReview($pdo, $id); } catch (Throwable $x) { error_log('rework #' . $id . ': ' . $x->getMessage()); } }
        if ($status === 'done' && in_array($kind, self::GATE_KINDS, true) && ($miss = self::gateUnmet($pdo, $id, $kind, $session)) !== '') { $status = 'failed'; $detail = trim($miss . ($detail !== '' ? ' · ' . $detail : '')); }
        if ($status === 'done' && in_array($kind, ['scope', 'mockup', 'design-review'], true)) { try { QueueDispatch::dispatch($pdo, $id, $pm, '', true); } catch (Throwable $x) { error_log('scope done #' . $id . ': ' . $x->getMessage()); } }   // its gate runs again now: the PM's lock takes an empty owner (Jason, 2026-12-03)
        // #1136 (order 9): an answer call that ended: the asking step's next call starts now (the claim is free only now)
        if ($status === 'done' && $kind === 'approve' && self::answerOf($pdo, $id, $call) > 0) self::afterAnswer($pdo, $id, $pm);
        // #1126 (the CEO, 12:52 UTC): a collect call that ended done set the plan (its files and brief): the apply starts now, on that event (R38).
        // Before, nothing started it: #1200, Critical, sat Ready to run at Building from 12:32 UTC with no call, waiting for the hourly offer.
        if ($status === 'done' && $kind === 'collect') { try { $ct = GaugeTasks::task($pdo, $id); if ($ct && (string) ($ct['stage'] ?? '') === 'building' && $ct['cleared_at'] === null) self::onReady($pdo, $ct); } catch (Throwable $x) { error_log('collect done #' . $id . ': ' . $x->getMessage()); } }
        if ($status === 'done') { ControlLog::add($pdo, 'control', '', 'Task #' . $id . ': task call ' . $call . ' done; its release and checks are judged by ReleaseWatch, and the Project Manager moves it (decisions/0182 §2.5)', $pm); return 'done'; }
        // #1136 r13: a verify that ran before its Done when could be seen (#708 before its byte check, #13 before the hourly run) is no failure
        if ($kind === 'verify' && $status === 'failed' && self::machinery($detail) === '' && ($early = self::verifyEarly($pdo, $id, $call)) !== '') { self::onVerifyEarly($pdo, $id, $call, $early, $pm); return 'early'; }
        $url = preg_match('#https://github\.com/\S+#', $detail, $u) ? $u[0] : '';
        $what = ['timeout' => 'ran past its time limit', 'refused' => 'refused the task', 'failed' => 'its check failed or it gave no verdict'][$status] . ($detail !== '' ? ': ' . mb_substr($detail, 0, 300) : '');
        $type = self::machinery($detail);
        $rid = QueueDispatch::incident($pdo, $id, self::RULE, $session, $what, $url, $type === 'site-unreachable' ? 'the machinery\'s: the verify is called again, not counted (help plan G15)' : ($type === 'live-read-empty' ? 'the machinery\'s: the live read\'s reader broke; not retried, not counted, with the ' . self::READER_OWNER . ' (help plan G25)' : 'not retried; the Project Manager\'s help request raised'));
        // the machinery's failure (its files held, the mirror unreadable, the site unreachable) is typed so and not counted (CEO Tier 4 ruling G3, #628 move 2088)
        if ($type !== '') { try { require_once __DIR__ . '/Corrections.php'; Corrections::ensure($pdo); Corrections::tag($pdo, $rid, $type, 'TaskCall'); } catch (Throwable $x) { error_log('task call machinery #' . $id . ': ' . $x->getMessage()); } }
        // #1126: a call Claude's usage or rate limit stopped mid-call (mid-apply, mid-release or mid-verify) is the machinery's: not counted, no help
        // request, no rework; its ticket keeps its stage and state, Delayed, and the same kind of call starts by itself when capacity returns
        if ($type === self::USAGE_STOP && self::usageStops($pdo, $id) <= self::USAGE_MAX) return self::onUsageStopped($pdo, $id, $call, $kind, $detail, $pm, $status);
        // #1136 r15: an apply refused at send only because its files were held (another release in flight, or its own earlier call's claim) is the
        // machinery's: no help request. It starts again now or once they are free (start's held(), the drain's offer), up to MAX_FAILS since the
        // last resolution. From 07:21 UTC #222 and #51 each waited on a help request no role answers, and no call started.
        if ($type === 'apply-send-blocked' && $kind === 'apply' && self::sendBlocks($pdo, $id) <= self::MAX_FAILS) { self::onSendBlocked($pdo, $id, $call, $pm); return $status; }
        // help plan G15: the live site unreachable (outcome.py MACHINERY_SITE) is the machinery's retry, not a help request, while under MAX_FAILS since the last resolution
        if ($type === 'site-unreachable' && ($n = self::siteMisses($pdo, $id)) < self::MAX_FAILS) {
            QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ': the live site couldn\'t be read by its job (' . $n . ' of ' . self::MAX_FAILS . ' since the last resolution): the machinery\'s, not counted and no help request; the ' . ($kind !== '' ? $kind : 'verify') . ' call starts again now (help plan G15).', 'project-manager');
            try { self::resume($pdo, $id); } catch (Throwable $x) { error_log('site retry #' . $id . ': ' . $x->getMessage()); }
            return $status;
        }
        if ($type === 'live-read-empty') return self::onReaderFault($pdo, $id, $call, $kind, $detail, $url, $pm, $status);
        // #1136 r11: a failed verify (not the machinery's) starts the rework now: an apply call with what it found as its brief
        if ($kind === 'verify' && $status === 'failed' && ($rw = self::onVerifyFailed($pdo, $id, $call, $detail, $pm)) === '') return $status;
        $gk = in_array($kind, self::GATE_KINDS, true) || $kind === 'release-review';   // #1136 r7: counted as its own kind's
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
            // #1136 r12 (#370, #372): a failed verify's rework whose live release was already right lands only its test, as evidence: the
            // ticket goes back to Confirmation on that live release and a new verify call runs the test (evidenceOf, the verify brief)
            if (!DraftCheck::toolsOnly(DraftCheck::scopeFor($pdo, $t)) && ($vr = self::verifyRework($pdo, $id)) && $vr['zip'] !== '') {
                $on = DraftCheck::onMain($sha);
                if ($on === false) return 'the job says its evidence landed on main (' . $sha . '), but GitHub says main doesn\'t hold that commit: the landing doesn\'t count';
                if ($on === null) return 'GitHub didn\'t answer whether main holds ' . $sha . ' (the rework\'s evidence): not counted yet';
                QueueDispatch::record($pdo, $id, $pm, 'release', DraftCheck::ON_MAIN . $sha . self::EVIDENCE . $vr['zip'] . ' (the rework of verify call ' . $vr['call'] . ', task call ' . $call . '): no site change; back to Confirmation on ' . $vr['zip'] . ' with a new verify call that runs it (#1136 r12).', 'project-manager');
                $pdo->prepare("UPDATE control_gauge_tasks SET rel = ? WHERE id = ? AND rel = ''")->execute([$vr['zip'], $id]);
                GaugeTasks::advanceOne($pdo, $id);
                return '';
            }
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
     * Said on the ticket; the next call of the planning step waits for its answer (decide), and the answer is sought at once (#1136,
     * order 9; answerOpen): by code where it is set, else by the role with authority at the ticket's tier, only Tier 5 by the
     * Founder. A scope call's filled fields run the gate again now, as a done one's do.
     */
    public static function onAsked(PDO $pdo, int $id, string $call, string $kind, string $question, string $pm): string
    {
        QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ' (' . $kind . ') ended on its question, its result: neither a failure nor a help request. The next step is its answer, by code where it is set, else by the role with authority at its tier (only Tier 5 goes to the Founder): "' . mb_strimwidth($question, 0, 400, '…') . '" (help plan G17; CLAUDE.md R20).', 'project-manager');
        if ($kind === 'scope') { try { QueueDispatch::dispatch($pdo, $id, $pm, '', true); } catch (Throwable $x) { error_log('scope asked #' . $id . ': ' . $x->getMessage()); } }
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ': task call ' . $call . ' (' . $kind . ') asked its question; it is answered by code or by its tier\'s role (help plan G17; #1136)', $pm);
        try { self::answerOpen($pdo, $id); } catch (Throwable $x) { error_log('answer #' . $id . ': ' . $x->getMessage()); }
        return 'asked';
    }

    /** The ticket's verify calls that couldn't reach the live site since its last resolution (help plan G15): incidents typed 'site-unreachable'. */
    public static function siteMisses(PDO $pdo, int $id): int
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'incident' AND rule = '" . self::RULE . "' AND etype = 'site-unreachable'"); $st->execute([$id, self::resolvedAt($pdo, $id)]);
        return (int) $st->fetchColumn();
    }

    /** #1136 r15: apply calls refused at send for held files (incidents typed apply-send-blocked) since the ticket's last resolution. */
    public static function sendBlocks(PDO $pdo, int $id): int
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'incident' AND rule = '" . self::RULE . "' AND etype = 'apply-send-blocked'"); $st->execute([$id, self::resolvedAt($pdo, $id)]);
        return (int) $st->fetchColumn();
    }

    /** #1136 r15: an apply refused at send for held files: said on the ticket, not counted, no help request; the apply starts again now or once they are free. Never throws. */
    public static function onSendBlocked(PDO $pdo, int $id, string $call, string $pm): string
    {
        QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ': send.py found its files held (another release in flight, or an earlier call\'s claim): the machinery\'s, not counted and no help request; the apply call starts again now, or once the files are free (#1136 r15).', 'project-manager');
        try { return self::resume($pdo, $id); } catch (Throwable $x) { error_log('send blocked #' . $id . ': ' . $x->getMessage()); return ''; }
    }

    /**
     * #1136 r15: the help requests a failed call left that the machinery's code now answers. An apply refused at send for held files
     * (machinery: apply-send-blocked) or one that found its draft stale (DraftCheck::staleAtApply) was read as the ticket's failure before r15:
     * its help request waits for a session's answer, and every call on the ticket waits on it ("waiting on the Project Manager's help request":
     * #222, #51 and #379 from 07:09-07:21 UTC on 2026-12-12, no call after 07:39). Each such request is answered by the Project Manager, its
     * incident typed the machinery's (never counted), and the ticket's next call starts (send-blocked) or its redraft (stale). Lines for the drain.
     */
    public static function helpSweep(PDO $pdo, int $limit = 20): array
    {
        $out = [];
        try {
            require_once __DIR__ . '/DraftCheck.php'; require_once __DIR__ . '/Corrections.php'; Corrections::ensure($pdo);
            $st = $pdo->query("SELECT q.id, q.task_id, q.body FROM control_ticket_sessions q JOIN control_gauge_tasks t ON t.id = q.task_id WHERE q.kind = 'question' AND q.answered_at IS NULL
                AND q.body LIKE 'Help request: task call %' AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.stage IN ('planning', 'building') AND t.session = '' ORDER BY q.id DESC LIMIT 2000");
            // r15b: every open one is read, newest first, and at most $limit are answered a run. r15 read the 20 oldest only: older help requests on
            // other tickets (real failures, left open) filled them, so #222's, #51's and #379's were never reached on live (08:35-08:50 UTC)
            $done = 0;
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $q) {
                if ($done >= $limit) break;
                if (!preg_match('/^Help request: task call (\d+-\d{12}) ended/', (string) $q['body'], $m)) continue;
                $id = (int) $q['task_id']; $call = $m[1];
                if (self::callKind($pdo, $id, $call) !== 'apply') continue;
                $o = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'outcome' AND body LIKE ? ORDER BY id DESC LIMIT 1"); $o->execute([$id, 'Task call ' . $call . ':%']);
                $p = self::parseOutcome((string) $o->fetchColumn()); if (!$p) continue;
                $detail = (string) $p[2]; $stale = DraftCheck::staleAtApply($detail); $type = $stale ? '' : self::machinery($detail);
                if (!$stale && $type !== 'apply-send-blocked') continue;
                $pm = QueueDispatch::pm($pdo);
                $i = $pdo->prepare("SELECT id FROM control_ticket_sessions WHERE task_id = ? AND kind = 'incident' AND rule = '" . self::RULE . "' AND who_ref = ? ORDER BY id DESC LIMIT 1"); $i->execute([$id, self::AS_PREFIX . $call . ')']);
                if (($rid = (int) $i->fetchColumn()) > 0) Corrections::tag($pdo, $rid, $stale ? self::STALE_TYPE : 'apply-send-blocked', 'TaskCall');
                $pdo->prepare('UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE id = ? AND answered_at IS NULL')->execute([(int) $q['id']]);
                QueueDispatch::record($pdo, $id, $pm, 'decision', 'Help request answered by code (#1136 r15): task call ' . $call . ' ' . ($stale ? 'found its draft stale' : 'was refused at send only because its files were held') . ', the machinery\'s, not the ticket\'s failure. Not counted; ' . ($stale ? 'the draft is redrafted on the live copy.' : 'the apply call starts again now, or once the files are free.'), 'project-manager');
                $w = $stale ? DraftCheck::onStaleApply($pdo, $id, $call, $detail) : self::resume($pdo, $id);
                $done++;
                $out[] = 'Task #' . $id . ': help request on ' . $call . ' answered by code (' . ($stale ? 'stale draft: redraft' : 'files held at send: apply again') . ')' . ($w !== '' ? ': ' . mb_substr($w, 0, 120) : '') . '.';
            }
        } catch (Throwable $x) { error_log('help sweep: ' . $x->getMessage()); }
        return $out;
    }

    /** What a done gate call left unmet ('' when nothing): a scope call's gate fields with no question from it; an approve call with no verdict. */
    public static function gateUnmet(PDO $pdo, int $id, string $kind, string $session): string
    {
        $st = $pdo->prepare("SELECT kind, body FROM control_ticket_sessions WHERE task_id = ? AND session = ? AND kind IN ('question', 'decision')"); $st->execute([$id, $session]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        if ($kind === 'approve' && preg_match('/^PM task call \((\S+)\)$/', $session, $cm) && self::answerOf($pdo, $id, $cm[1]) > 0) {   // #1136: an answer call's evidence is its answer
            foreach ($rows as $r) if ($r['kind'] === 'decision' && self::parseReply((string) $r['body'])) return ''; return 'no answer recorded ("<role> Tier N answer: … | tier 5 — …")'; }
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

    // ---- lost calls (#1136; pipeline map 2026-12-11 S4, order 11) -----------------------------------------------------------

    /** Whether call <call> on ticket $id carries the call-lost mark (its typed incident), whatever came after. */
    public static function lostMarked(PDO $pdo, int $id, string $call): bool
    {
        try { require_once __DIR__ . '/Corrections.php'; Corrections::ensure($pdo);
            $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'incident' AND etype = '" . self::LOST . "' AND who_ref = ?"); $st->execute([$id, self::AS_PREFIX . $call . ')']);
            return (int) $st->fetchColumn() > 0; } catch (Throwable $x) { return false; }
    }

    /** Whether call <call>'s own outcome record is on ticket $id (posted by pm-task.yml's report job as the call). */
    public static function hasOutcome(PDO $pdo, int $id, string $call): bool
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'outcome' AND session = ?"); $st->execute([$id, self::AS_PREFIX . $call . ')']);
        return (int) $st->fetchColumn() > 0;
    }

    /** The calls on ticket $id that are lost now: marked call-lost with no outcome since (a late outcome stands): [call => true]. */
    public static function lostSet(PDO $pdo, int $id): array
    {
        try { require_once __DIR__ . '/Corrections.php'; Corrections::ensure($pdo);
            $st = $pdo->prepare("SELECT i.who_ref FROM control_ticket_sessions i WHERE i.task_id = ? AND i.kind = 'incident' AND i.etype = '" . self::LOST . "' AND i.who_ref LIKE 'PM task call (%'
                AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions o WHERE o.task_id = i.task_id AND o.kind = 'outcome' AND o.session = i.who_ref)"); $st->execute([$id]);
            $out = []; foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $w) if (preg_match('/^PM task call \((\S+)\)$/', (string) $w, $m)) $out[$m[1]] = true;
            return $out; } catch (Throwable $x) { return []; }
    }

    public static function isLost(PDO $pdo, int $id, string $call): bool { return isset(self::lostSet($pdo, $id)[$call]); }

    /**
     * Per call kind, how many of ticket $id's latest calls in a row were lost, since its last session resolution: kind => n. A call
     * of that kind that ran (or runs now) starts the run again at 0, so one retry that comes back clears it.
     */
    public static function lostRuns(PDO $pdo, int $id): array
    {
        $out = array_fill_keys(array_keys(self::KINDS), 0);
        try {
            $lost = self::lostSet($pdo, $id); if (!$lost) return $out;
            $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'decision' AND body LIKE 'Called a task session (%' ORDER BY id"); $st->execute([$id, self::resolvedAt($pdo, $id)]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $b) if (preg_match('/^Called a task session \(([\w-]+), call ([^\s)]+)\)/', (string) $b, $m) && isset($out[$m[1]])) $out[$m[1]] = isset($lost[$m[2]]) ? $out[$m[1]] + 1 : 0;
        } catch (Throwable $x) { error_log('lost runs #' . $id . ': ' . $x->getMessage()); }
        return $out;
    }

    /**
     * Call <call> ($kind) on ticket $id came back with no outcome $age minutes after it was sent, past its kind's $mins minutes plus
     * the $margin (QueueDispatch::lostCalls, on the sweep: the drain's tick and every event, R38; no timer of its own). The machinery's
     * outcome: an 0182 incident typed call-lost (never the ticket's failure: MACHINERY), the claim returned, and said on the ticket.
     * The first lost call of its kind in a row starts that kind once more ($retry: only for a call inside the stall time; an older
     * one is left to the ticket's next event); a second goes to the escalation flow's help request, once (decisions/0182 §2.4: never
     * a retry loop). Returns its line for the sweep's run ('' when the call was already marked or has its outcome).
     */
    public static function onLost(PDO $pdo, int $id, string $kind, string $call, int $age, int $mins, int $margin, bool $retry = true, bool $never = false): string
    {
        if (!isset(self::KINDS[$kind]) || self::lostMarked($pdo, $id, $call) || self::hasOutcome($pdo, $id, $call)) return '';
        $t0 = GaugeTasks::task($pdo, $id); if (!$t0 || self::underReview($pdo, $t0) !== '') return '';   // under review (#618): nothing is written or started; the sweep after the review takes it
        $as = self::AS_PREFIX . $call . ')'; $pm = QueueDispatch::pm($pdo); $qid = $kind === 'approve' ? self::answerOf($pdo, $id, $call) : 0;
        $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?")->execute([$id, $as]);
        // the mark first, typed as it is written, so nothing reads it as the ticket's failure in between
        QueueDispatch::record($pdo, $id, QueueDispatch::BY, 'incident', self::RULE . ': ' . $as . ' · task #' . $id . ' · ' . gmdate('Y-m-d H:i') . ' UTC · call-lost: ' . ($never ? 'nothing came back, not even its start, ' . $age . ' minutes after its ' . $kind . ' call was sent (a call records its start within minutes; QueueDispatch::UNSTARTED_MIN): the run never started (pm-task.yml off or its dispatch dropped)'
            : 'no outcome came back ' . $age . ' minutes after its ' . $kind . ' call was sent (its limit ' . $mins . ' minutes plus ' . $margin . '): the run never started, was cancelled, or its report job failed') . ' · evidence: none on the ticket · action: the machinery\'s (call-lost), not counted against the ticket; its claim returned.',
            'the queue', ['rule' => self::RULE, 'who' => $as, 'etype' => self::LOST, 'eby' => 'TaskCall']);
        $n = self::lostRuns($pdo, $id)[$kind] ?? 1;
        if ($n >= self::MAX_FAILS) {
            QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ' (' . $kind . ') was lost: no outcome ' . $age . ' minutes after it was sent. That makes ' . $n . ' ' . $kind . ' calls in a row lost on this ticket: not started again (never a retry loop, decisions/0182 §2.4); a help request goes to the escalation flow.', 'project-manager');
            $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request (escalation): % calls in a row on this ticket were lost%'"); $st->execute([$id]);
            if ((int) $st->fetchColumn() === 0) QueueDispatch::record($pdo, $id, $pm, 'question', 'Help request (escalation): ' . $n . ' ' . $kind . ' calls in a row on this ticket were lost (no outcome came back: the run never started, was cancelled, or its report job failed), the latest ' . $call
                . '. The machinery\'s (call-lost), not the ticket\'s failures. By the escalation flow (decisions/0180, note of 2026-12-02) the COO approves by rule, then a session clears the obstacle and records "' . self::DONE . ': <what it cleared>" on this ticket (or answers this request): the count starts again and the next call starts by itself. Until then the Project Manager calls no more ' . $kind . ' sessions on it (decisions/0182 §2.4).', 'project-manager');
            return 'Task #' . $id . ': ' . $kind . ' call ' . $call . ' lost, ' . $n . ' in a row: help request raised.';
        }
        if (!$retry) {
            QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ' (' . $kind . ') was lost: no outcome ' . $age . ' minutes after it was sent, longer ago than the stall time. The machinery\'s (call-lost), not counted; it no longer counts as this ticket\'s ' . $kind . ' call, and its next event starts the call it needs.', 'project-manager');
            return 'Task #' . $id . ': ' . $kind . ' call ' . $call . ' lost (an old one): marked, left to its next event.';
        }
        QueueDispatch::record($pdo, $id, $pm, 'decision', 'Task call ' . $call . ' (' . $kind . ') was lost: ' . ($never ? 'not even its start came back ' . $age . ' minutes after it was sent' : 'no outcome ' . $age . ' minutes after it was sent (its limit ' . $mins . ' minutes plus ' . $margin . ')') . '. The machinery\'s (call-lost), not counted against the ticket; the ' . $kind . ' call starts once more now (one retry; a second lost call goes to a help request).', 'project-manager');
        $w = '';
        try { $w = $qid > 0 ? self::start($pdo, $id, 'approve', $qid) : self::again($pdo, $id, $kind); } catch (Throwable $x) { $w = 'error: ' . $x->getMessage(); }
        if ($w !== '' && !in_array($kind, ['verify', 'collect'], true)) QueueDispatch::record($pdo, $id, $pm, 'decision', ucfirst($kind) . ' call not started again after the lost call: ' . mb_substr($w, 0, 400), 'project-manager');   // a verify's and a collect's refusal is said by onLive and askCollect
        return 'Task #' . $id . ': ' . $kind . ' call ' . $call . ' lost; ' . ($w === '' ? 'started once more.' : 'not started again: ' . mb_strimwidth($w, 0, 120, '…'));
    }

    /** The one retry of a lost call's kind, through the kind's own door (its checks as on any event). '' when one started, else why not. */
    public static function again(PDO $pdo, int $id, string $kind): string
    {
        $t = GaugeTasks::task($pdo, $id); if (!$t) return 'No ticket #' . $id . '.';
        if (!self::on($pdo)) return 'task calls are switched off';
        if ($kind === 'apply') return self::onReady($pdo, $t);
        if ($kind === 'verify') return self::onLive($pdo, $id);
        if ($kind === 'collect') { require_once __DIR__ . '/DraftCheck.php'; return DraftCheck::askCollect($pdo, $id); }
        if ($kind === 'release-review') { $d = self::reviewDue($pdo, $id); if (!$d) return 'no release of it is held for a review'; try { require_once __DIR__ . '/Releases.php'; if (self::setting($pdo, 'agenthold:' . (int) $d['rid']) !== null) $d = Releases::reviewsDue($pdo, (int) $d['rid']); } catch (Throwable $x) {} return self::onReviewHold($pdo, $d, true); }
        if (self::gateKind($pdo, $t) !== $kind) return 'its gate no longer asks for a ' . $kind . ' call';
        if (in_array($kind, self::DESIGN_KINDS, true) && ($w = self::roundsLeft($pdo, $t, $kind)) !== '') return $w;
        return self::start($pdo, $id, $kind);
    }

    /**
     * Whether ticket $id's verify call for this Confirmation was made (GaugeTasks::advance: one per Confirmation, since $since): a
     * verify call, or a "Verify call not started" line, counts; a lost call doesn't, nor what came before it (#1136, order 11).
     */
    public static function verifyCalledSince(PDO $pdo, int $id, string $since): bool
    {
        // #1136 r4: a "Verify call not started" line stands for the call only within the hour it was said (QueueDispatch::CADENCE_MIN): #367's
        // refusal of 2026-12-10 (its help request open) counted as this Confirmation's verify call for good, so none started once the wait ended
        $st = $pdo->prepare("SELECT body, at FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND (body LIKE 'Called a task session (verify%' OR body LIKE 'Verify call not started%') AND at >= ? ORDER BY id");
        $st->execute([$id, $since]); $rows = $st->fetchAll(PDO::FETCH_ASSOC); if (!$rows) return false;
        $lost = self::lostSet($pdo, $id) + self::earlySet($pdo, $id); $n = 0;   // #1136 r13: nor one that ran too early
        $fresh = gmdate('Y-m-d H:i:s', time() - 60 * QueueDispatch::CADENCE_MIN);
        foreach ($rows as $r) { $b = (string) $r['body'];
            if (str_starts_with($b, 'Verify call not started')) { $n = (string) $r['at'] >= $fresh ? $n + 1 : $n; continue; }
            $n = (preg_match('/^Called a task session \(verify, call ([^\s)]+)\)/', $b, $m) && isset($lost[$m[1]])) ? 0 : $n + 1; }
        return $n > 0;
    }

    // ---- questions answered (#1136; pipeline map 2026-12-11 S6, orders 8 and 9; CLAUDE.md R20) ------------------------------

    /** Pure: the call kind a record's role names ("apply", "Project Manager · scope", "Release & QA (verify)"), else '' (#1136 move 7967). */
    public static function actsAs(string $role): string
    {
        return preg_match('/(?:^|[\s·:(\/])(design-review|apply|verify|collect|scope|approve|mockup)\)?\s*$/iu', trim($role), $m) ? strtolower($m[1]) : '';
    }

    /**
     * Ticket $id's open questions asked by its planning steps (help plan G17): a scope, collect or mockup call's own, and a session's
     * recorded under such a role (sessions mirror the agents, #1136 move 7967): [id, session, body, ask_kind, by_session], oldest first.
     */
    public static function openAsked(PDO $pdo, int $id): array
    {
        $st = $pdo->prepare("SELECT id, session, role, body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body NOT LIKE 'Help request%'
            AND (session LIKE 'PM task call (%' OR session LIKE '%(session_%') ORDER BY id"); $st->execute([$id]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (!is_array($r) || !isset($r['session'])) continue;
            $s = (string) $r['session']; $bySession = false;
            if (preg_match('/^PM task call \((\S+)\)$/', $s, $m)) $k = self::callKind($pdo, $id, $m[1]);
            elseif (self::isSession($s)) { $k = self::actsAs((string) $r['role']); $bySession = true; }
            else continue;
            if (in_array($k, self::ASK_KINDS, true)) $out[] = ['id' => (int) $r['id'], 'session' => $s, 'body' => (string) $r['body'], 'ask_kind' => $k, 'by_session' => $bySession];
        }
        return $out;
    }

    /**
     * Pure: how a question is answered: 'nopage' (a mockup step's "changes no page": DesignGate's rule decides), 'r5' (only the R5
     * link question, already ruled: R5_SET), else 'role' (the role with authority at the ticket's tier). A question that asks
     * anything beside the R5 link is 'role': code answers only what a decision or a recorded ruling states.
     */
    public static function questionFamily(string $q, string $askKind): string
    {
        if ($askKind === 'mockup' && preg_match(self::NOPAGE_ASK, $q)) return 'nopage';
        $first = (string) (preg_split('/(?<=[.?!;])\s+/u', trim($q))[0] ?? '');
        if (!preg_match(self::R5_ASK, $first)) return 'role';   // the R5 link is what it asks first, not a word in passing
        if (substr_count($q, '?') > 1 || preg_match('/\b(?:mockup|1280|390|design|waive|confirm|gaps?|also|duplicate|split|merge|consolidate|suggest a change)\b|\(\s*[12]\s*\)|,?\s+and\s+(?:what|which|who|whether|does|do|is|are|how|where|when)\b/iu', $q)) return 'role';
        foreach (preg_split('/(?<=[.?!;])\s+/u', trim($q)) ?: [] as $s) if (!preg_match(self::R5_ASK, $s) && preg_match('/\?|\b(?:missing|not set|needs?|must|should)\b/iu', $s) && !preg_match('/\b(?:nothing set|not stated|not named|names? (?:one|none)|logged, not built|searched)\b/iu', $s)) return 'role';
        return 'r5';
    }

    /** Whether question $qid on ticket $id was answered or sent to its answerer already (its "Question #<id> …" line). */
    public static function routed(PDO $pdo, int $id, int $qid): bool
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND (body LIKE ? OR body LIKE ?)"); $st->execute([$id, 'Question #' . $qid . ' answered%', 'Question #' . $qid . ' goes to%']);
        return (int) $st->fetchColumn() > 0;
    }

    /** Who answers a question on ticket $t: [tier, role]. Tiers 1-2 the Project Manager (CLAUDE.md R20); Tier 3-4 as reviewer() (money: the CFO). */
    public static function answerer(PDO $pdo, array $t): array
    {
        require_once __DIR__ . '/PmCommand.php';
        $tier = PmCommand::tierOf($pdo, $t);
        if ($tier <= 2 && (string) ($t['flag'] ?? '') === '') return [max(1, $tier), 'the Project Manager (8) (Tiers 1-2 are the Project Manager\'s, CLAUDE.md R20)'];
        return self::reviewer($pdo, $t);
    }

    /** The question an approve call answers (answer mode), from its "Called a task session (approve, call <call>) … to answer question #<id>" record; 0 for a review. */
    public static function answerOf(PDO $pdo, int $id, string $call): int
    {
        $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ? ORDER BY id DESC LIMIT 1"); $st->execute([$id, 'Called a task session (approve, call ' . $call . ')%']);
        return preg_match('/, to answer question #(\d+) /', (string) $st->fetchColumn(), $m) ? (int) $m[1] : 0;
    }

    /** Pure: an answer call's record: [role, tier, the answer], or null. */
    public static function parseReply(string $body): ?array
    {
        return preg_match(self::REPLY, trim($body), $m) && trim($m[3]) !== '' ? [trim($m[1]), (int) $m[2], trim($m[3])] : null;
    }

    /** Close one question (only it: an "answer" record closes every open one, help requests too). */
    private static function closeQuestion(PDO $pdo, int $qid): void
    {
        $pdo->prepare("UPDATE control_ticket_sessions SET answered_at = UTC_TIMESTAMP() WHERE id = ? AND kind = 'question' AND answered_at IS NULL")->execute([$qid]);
    }

    /**
     * Whether the answerer's answer (a "Question #… answered" line: by code or by the tier's role) came after ticket $id's latest $kind
     * call. A person's or session's "answer" record keeps the day's cap as before (it also answers help requests).
     */
    public static function answeredSince(PDO $pdo, int $id, string $kind): bool
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions a WHERE a.task_id = ? AND a.kind = 'decision' AND a.body LIKE 'Question #% answered%'
            AND a.id > (SELECT COALESCE(MAX(c.id), 0) FROM control_ticket_sessions c WHERE c.task_id = a.task_id AND c.kind = 'decision' AND c.body LIKE ?)"); $st->execute([$id, 'Called a task session (' . $kind . ',%']);
        return (int) $st->fetchColumn() > 0;
    }

    /** The answers given to ticket $id's questions (its newest three "Question #… answered" lines), for the next call's brief. */
    public static function answersText(PDO $pdo, int $id): string
    {
        try { $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE 'Question #% answered%' ORDER BY id DESC LIMIT 3"); $st->execute([$id]);
            return implode(' · ', array_map(fn ($b) => mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', (string) $b)), 0, 500, '…'), array_reverse($st->fetchAll(PDO::FETCH_COLUMN)))); }
        catch (Throwable $x) { return ''; }
    }

    private static array $answering = [];

    /**
     * Answer ticket $id's open planning-step questions (on the "asked" outcome, and on the sweep for any still open): by code where
     * the answer is set, else by the role with authority at its tier, a Tier 5 ticket's by the Founder's Decision Brief. Each
     * question is routed once (its "Question #<id> …" line). Lines for a log. Never throws.
     */
    public static function answerOpen(PDO $pdo, int $id): array
    {
        if (isset(self::$answering[$id])) return [];
        self::$answering[$id] = true; $out = [];
        try {
            $t = GaugeTasks::task($pdo, $id);
            if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null || !self::on($pdo)) return [];
            if (self::underReview($pdo, $t) !== '') return [];   // under review (#618): its question waits with it; the sweep after the review answers it
            foreach (self::openAsked($pdo, $id) as $q) {
                if (self::routed($pdo, $id, (int) $q['id'])) continue;
                try { $l = self::route($pdo, GaugeTasks::task($pdo, $id) ?? $t, $q); if ($l !== '') $out[] = 'Task #' . $id . ': question #' . $q['id'] . ' ' . $l; }
                catch (Throwable $x) { error_log('answer #' . $id . ' question #' . $q['id'] . ': ' . $x->getMessage()); }
            }
        } catch (Throwable $x) { error_log('answer #' . $id . ': ' . $x->getMessage()); }
        finally { unset(self::$answering[$id]); }
        return $out;
    }

    /** One open question's answer or answerer (answerOpen). Returns what it did ('' when it waits). */
    private static function route(PDO $pdo, array $t, array $q): string
    {
        $id = (int) $t['id']; $qid = (int) $q['id']; $pm = QueueDispatch::pm($pdo); $kind = (string) $q['ask_kind'];
        $said = mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', (string) $q['body'])), 0, 300, '…');
        $fam = self::questionFamily((string) $q['body'], $kind);
        // (1) by code, where the answer is set
        if ($fam === 'nopage') {
            require_once __DIR__ . '/DesignGate.php';
            if (DesignGate::noPageWhy($pdo, $t) === '') {
                self::closeQuestion($pdo, $qid);   // first: the notpage record runs the gate again, and the question mustn't hold it
                QueueDispatch::record($pdo, $id, $pm, 'decision', 'Question #' . $qid . ' answered by code, as the Project Manager\'s (decisions/0180\'s note of 2026-12-03: whether a ticket changes a page is decided from its words and paths, the PM able to override; pipeline map 2026-12-11, order 8): its mockup step found no page to draw and its words name no page path, so it is recorded as changing no page. Undo: queue.py design ' . $id . ' page. Asked: "' . $said . '"', 'project-manager');
                $w = DesignGate::noPageByRule($pdo, $id, (string) $q['body'], $pm);
                if ($w === '') return 'answered by code: it changes no page (notpage recorded as the Project Manager\'s).';
                $pdo->prepare('UPDATE control_ticket_sessions SET answered_at = NULL WHERE id = ?')->execute([$qid]);
                QueueDispatch::record($pdo, $id, $pm, 'decision', 'Question #' . $qid . ': the no-page record was not made (' . mb_substr($w, 0, 300) . '); the question is open again for its tier\'s role.', 'project-manager');
                return 'not answered by code: ' . $w;
            }
        }
        if ($fam === 'r5' && !self::codeAnswered($pdo, $id)) {
            self::closeQuestion($pdo, $qid);
            QueueDispatch::record($pdo, $id, $pm, 'decision', 'Question #' . $qid . ' answered by code (the ADR manager\'s check, CLAUDE.md R20): ' . self::R5_SET . '. Asked: "' . $said . '" The next ' . $kind . ' step starts now.', 'project-manager');
            self::afterAnswer($pdo, $id, $pm);
            return 'answered by code: the R5 link is already set.';
        }
        // (3) a Tier 5 ticket's question is the Founder's: his Decision Brief (the only question that reaches him)
        require_once __DIR__ . '/PmCommand.php';
        if (PmCommand::tierOf($pdo, $t) >= 5) {
            PmCommand::ask($pdo, $t, 5, 'its ' . $kind . ' step asks what only a Founder ruling settles: "' . $said . '" The CEO brings it to Jason as a Decision Brief (CLAUDE.md R20).');
            QueueDispatch::record($pdo, $id, $pm, 'decision', 'Question #' . $qid . ' goes to the Founder: the ticket is Tier 5, so its question is his Decision Brief, carried by the CEO; it holds until his answer (Jason, 2026-12-11, #1136 move 7899: only Tier 5 reaches him).', 'project-manager');
            return 'goes to the Founder (Tier 5): the Decision Brief.';
        }
        // the question-and-answer rounds a ticket may take before one help request: Thresholds design_rounds_max, reused (no setting of its own)
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'decision' AND body LIKE 'Question #% answered by %' AND body NOT LIKE 'Question #% answered by code%'"); $st->execute([$id, self::resolvedAt($pdo, $id)]);
        $max = self::DESIGN_ROUNDS; try { require_once __DIR__ . '/Thresholds.php'; $max = (int) Thresholds::get($pdo, 'design_rounds_max'); } catch (Throwable $x) {}
        if (($n = (int) $st->fetchColumn()) >= max(1, $max)) {
            $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'question' AND answered_at IS NULL AND body LIKE 'Help request: question rounds%'"); $st->execute([$id]);
            if ((int) $st->fetchColumn() === 0) QueueDispatch::record($pdo, $id, $pm, 'question', 'Help request: question rounds: ' . $n . ' questions were answered on this ticket by its tier\'s role and its ' . $kind . ' step asks again (Thresholds design_rounds_max: ' . $max . '): "' . $said . '" Answer here once settled; its next call starts then (decisions/0182 §2.4: never a loop).', 'project-manager');
            QueueDispatch::record($pdo, $id, $pm, 'decision', 'Question #' . $qid . ' goes to the escalation flow\'s help request: ' . $n . ' answered rounds on this ticket already.', 'project-manager');
            return 'goes to a help request (question rounds).';
        }
        // (2) else the role with authority at its tier: an approve call in answer mode; a refusal is said once an hour and tried again on the sweep
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND kind = 'decision' AND body LIKE ? AND at > UTC_TIMESTAMP() - INTERVAL " . (int) QueueDispatch::CADENCE_MIN . " MINUTE"); $st->execute([$id, 'Question #' . $qid . ': answer call not started%']);
        if ((int) $st->fetchColumn() > 0) return '';
        [$tier, $role] = self::answerer($pdo, $t);
        $w = self::start($pdo, $id, 'approve', $qid);
        if ($w !== '') { QueueDispatch::record($pdo, $id, $pm, 'decision', 'Question #' . $qid . ': answer call not started: ' . mb_substr($w, 0, 400) . ' It is tried again on the queue\'s sweep.', 'project-manager'); return ''; }
        QueueDispatch::record($pdo, $id, $pm, 'decision', 'Question #' . $qid . ' goes to ' . $role . ' (Tier ' . $tier . '): an answer call answers it within that role\'s authority, or says it needs a Founder ruling (CLAUDE.md R20; pipeline map 2026-12-11, order 9).', 'project-manager');
        return 'goes to ' . $role . ' (Tier ' . $tier . '): answer call started.';
    }

    /** Whether code already gave ticket $id the R5 answer since its last resolution: the same question asked again goes to its tier's role (never a loop). */
    public static function codeAnswered(PDO $pdo, int $id): bool
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM control_ticket_sessions WHERE task_id = ? AND id > ? AND kind = 'decision' AND body LIKE 'Question #% answered by code (the ADR manager%'"); $st->execute([$id, self::resolvedAt($pdo, $id)]);
        return (int) $st->fetchColumn() > 0;
    }

    /**
     * An answer call's record on ticket $id (verdict()): an answer closes question $qid and is said on the ticket (the asking step's
     * next call starts when this call ends: outcome → afterAnswer); "tier 5" sets the ticket Tier 5 and makes the Founder's Decision
     * Brief (PmCommand::ask), the question left open for him. Returns what it did.
     */
    public static function onReply(PDO $pdo, int $id, string $session, int $qid, array $a): string
    {
        [$role, $tier, $text] = $a; $pm = QueueDispatch::pm($pdo);
        try {
            $t = GaugeTasks::task($pdo, $id); if (!$t) return 'No ticket #' . $id . '.';
            require_once __DIR__ . '/PmCommand.php';
            if (preg_match('/^tier 5\b\s*(?:[\x{2014}\x{2013}:-]+\s*)?(.*)$/isu', $text, $m)) {
                $pdo->prepare('UPDATE control_gauge_tasks SET tier = 5 WHERE id = ?')->execute([$id]);
                PmCommand::ask($pdo, GaugeTasks::task($pdo, $id) ?? $t, 5, 'its open question needs a Founder ruling (' . $role . ', Tier ' . $tier . '): ' . mb_substr(trim($m[1]), 0, 600) . ' The CEO brings it to Jason as a Decision Brief (CLAUDE.md R20).');
                QueueDispatch::record($pdo, $id, $pm, 'decision', 'Question #' . $qid . ' goes to the Founder (Tier 5): ' . $role . ' found it needs his ruling: ' . mb_substr(trim($m[1]), 0, 600) . ' It holds until his answer to the Decision Brief.', 'project-manager');
                return 'tier 5';
            }
            self::closeQuestion($pdo, $qid);
            QueueDispatch::record($pdo, $id, $pm, 'decision', 'Question #' . $qid . ' answered by ' . $role . ' (Tier ' . $tier . '), within its authority: ' . mb_substr($text, 0, 1500), 'project-manager');
            return 'answered';
        } catch (Throwable $x) {
            QueueDispatch::record($pdo, $id, $pm, 'decision', 'Answer not acted on (' . $role . ', Tier ' . $tier . '): ' . mb_substr($x->getMessage(), 0, 400), 'project-manager');
            return 'error: ' . $x->getMessage();
        }
    }

    /** After a question's answer: the ticket's gate runs again (its next gate call starts on the hold, onHeld), and an open plan ask gets its collect call. Never throws. */
    public static function afterAnswer(PDO $pdo, int $id, string $pm): void
    {
        try {
            $t = GaugeTasks::task($pdo, $id); if (!$t || $t['cleared_at'] !== null || $t['undone_at'] !== null) return;
            if ((string) ($t['stage'] ?? '') === 'planning') QueueDispatch::dispatch($pdo, $id, $pm, '', true);
            require_once __DIR__ . '/DraftCheck.php';
            $t = GaugeTasks::task($pdo, $id) ?? $t;
            if (in_array((string) ($t['stage'] ?? ''), ['planning', 'building'], true) && trim((string) ($t['session'] ?? '')) === '' && DraftCheck::openAsk($pdo, $id) !== '') DraftCheck::askCollect($pdo, $id);
        } catch (Throwable $x) { error_log('after answer #' . $id . ': ' . $x->getMessage()); }
    }

    private static bool $sweeping = false;

    /**
     * The sweep's part (QueueDispatch::sweep: the drain's tick and every event; no timer of its own): open planning-step questions
     * not yet answered or sent to their answerer, on tickets no call or session holds, oldest first, at most $limit tickets a pass.
     */
    public static function answerSweep(PDO $pdo, int $limit = 40): array
    {
        if (self::$sweeping || !self::on($pdo)) return [];
        self::$sweeping = true; $out = [];
        try {
            $call = "SUBSTRING(q.session, 15, CHAR_LENGTH(q.session) - 15)"; $cad = (int) QueueDispatch::CADENCE_MIN;
            $ids = $pdo->query("SELECT DISTINCT q.task_id FROM control_ticket_sessions q JOIN control_gauge_tasks t ON t.id = q.task_id AND t.cleared_at IS NULL AND t.undone_at IS NULL AND t.session = ''
                WHERE q.kind = 'question' AND q.answered_at IS NULL AND q.body NOT LIKE 'Help request%'
                AND ((q.session LIKE 'PM task call (%' AND EXISTS (SELECT 1 FROM control_ticket_sessions c WHERE c.task_id = q.task_id AND c.kind = 'decision' AND (c.body LIKE CONCAT('Called a task session (scope, call ', $call, ')%')
                        OR c.body LIKE CONCAT('Called a task session (collect, call ', $call, ')%') OR c.body LIKE CONCAT('Called a task session (mockup, call ', $call, ')%'))))
                    OR (q.session LIKE '%(session_%' AND q.role REGEXP '(scope|collect|mockup)\\\\)?[[:space:]]*$'))
                AND NOT EXISTS (SELECT 1 FROM control_ticket_sessions d WHERE d.task_id = q.task_id AND d.kind = 'decision' AND (d.body LIKE CONCAT('Question #', q.id, ' answered%') OR d.body LIKE CONCAT('Question #', q.id, ' goes to%')
                    OR (d.body LIKE CONCAT('Question #', q.id, ': answer call not started%') AND d.at > UTC_TIMESTAMP() - INTERVAL $cad MINUTE)))
                ORDER BY q.task_id LIMIT " . max(1, min(200, $limit)))->fetchAll(PDO::FETCH_COLUMN);
            foreach ($ids as $id) foreach (self::answerOpen($pdo, (int) $id) as $l) $out[] = $l;
        } catch (Throwable $x) { error_log('answer sweep: ' . $x->getMessage()); }
        finally { self::$sweeping = false; }
        return $out;
    }

    // ---- sessions mirror the agents (Jason, 2026-12-11, #1136 move 7967; CLAUDE.md R0) --------------------------------------

    /** Pure: a session's outcome record under a call kind's role: "[<kind>: ]done|timeout|refused|failed|stale|asked[ · <detail>]" → [status, detail], or null. */
    public static function parseSessionOutcome(string $body): ?array
    {
        return preg_match('/^(?:Task call \S+: |[\w-]{3,20}: )?(done|timeout|refused|failed|stale|asked)\b\s*(?:·\s*)?(.*)$/su', trim($body), $m) ? [$m[1], trim($m[2])] : null;
    }

    /**
     * A session's outcome record on ticket $id, read as its role's call's (onRecord): only when the record's role names a call kind
     * (actsAs) and its words are an outcome's (parseSessionOutcome); any other session record means what it did. Done: its claim is
     * returned and a planning step's gate runs again. Asked (with its question on the ticket): its result; the answerer takes the
     * question. Timeout, refused or failed: an 0182 incident (its role column "session · <kind>", typed when the machinery's) and
     * the PM's help request, counted with that kind's failures (failures, kindFailures, collectFailures). Returns its status, or ''.
     */
    public static function sessionOutcome(PDO $pdo, int $id, string $session, string $body): string
    {
        $st = $pdo->prepare("SELECT role FROM control_ticket_sessions WHERE task_id = ? AND session = ? AND kind = 'outcome' ORDER BY id DESC LIMIT 1"); $st->execute([$id, $session]);
        $kind = self::actsAs((string) $st->fetchColumn()); $o = self::parseSessionOutcome($body);
        if ($kind === '' || !$o) return '';
        [$status, $detail] = $o; $pm = QueueDispatch::pm($pdo);
        $pdo->prepare("UPDATE control_gauge_tasks SET session = '', session_at = NULL WHERE id = ? AND session = ?")->execute([$id, $session]);
        if ($status === 'stale') $status = 'failed';
        if (in_array($status, ['asked', 'failed'], true) && in_array($kind, self::ASK_KINDS, true) && ($ask = self::askedBy($pdo, $id, $session)) !== '') {
            QueueDispatch::record($pdo, $id, $pm, 'decision', $session . ' (' . $kind . ') ended on its question, its result as a ' . $kind . ' call\'s: neither a failure nor a help request. It is answered by code where it is set, else by the role with authority at its tier: "' . mb_strimwidth($ask, 0, 400, '…') . '" (help plan G17; #1136 move 7967).', 'project-manager');
            if ($kind === 'scope') { try { QueueDispatch::dispatch($pdo, $id, $pm, '', true); } catch (Throwable $x) { error_log('session scope asked #' . $id . ': ' . $x->getMessage()); } }
            try { self::answerOpen($pdo, $id); } catch (Throwable $x) { error_log('answer #' . $id . ': ' . $x->getMessage()); }
            return 'asked';
        }
        if ($status === 'asked') { $status = 'failed'; $detail = trim('it ended on a question but recorded none on the ticket' . ($detail !== '' ? ' · ' . $detail : '')); }
        if ($status === 'done') {
            if (in_array($kind, ['scope', 'mockup', 'design-review'], true)) { try { QueueDispatch::dispatch($pdo, $id, $pm, '', true); } catch (Throwable $x) { error_log('session ' . $kind . ' done #' . $id . ': ' . $x->getMessage()); } }
            ControlLog::add($pdo, 'control', '', 'Task #' . $id . ': ' . $session . ' (' . $kind . ') done, read as that call\'s outcome; its release and checks are judged by ReleaseWatch, and the Project Manager moves it (decisions/0182 §2.5; #1136 move 7967)', $pm);
            return 'done';
        }
        $url = preg_match('#https://github\.com/\S+#', $detail, $u) ? $u[0] : '';
        $what = ['timeout' => 'ran past its time limit', 'refused' => 'refused the task', 'failed' => 'its check failed or it gave no verdict'][$status] . ($detail !== '' ? ': ' . mb_substr($detail, 0, 300) : '');
        $type = self::machinery($detail);
        $rid = QueueDispatch::incident($pdo, $id, self::RULE, $session, $what, $url, 'not retried; the Project Manager\'s help request raised (a session under the ' . $kind . ' role, read as that call\'s: #1136 move 7967)', QueueDispatch::BY, self::SESSION_ROLE . $kind);
        if ($type !== '') { try { require_once __DIR__ . '/Corrections.php'; Corrections::ensure($pdo); Corrections::tag($pdo, $rid, $type, 'TaskCall'); } catch (Throwable $x) { error_log('session outcome machinery #' . $id . ': ' . $x->getMessage()); } }
        $n = in_array($kind, self::GATE_KINDS, true) ? self::kindFailures($pdo, $id, $kind) : ($kind === 'collect' ? self::collectFailures($pdo, $id) : self::failures($pdo, $id));
        QueueDispatch::record($pdo, $id, $pm, 'question', $n >= self::MAX_FAILS ? self::helpWords($n, $session, $status, $kind)
            : 'Help request: task call by a session (' . $session . ', under the ' . $kind . ' role) ended (' . $status . ') and is not retried (decisions/0182 §2.4). An answer here lets the Project Manager start one fresh call; a second failure since the last resolution goes to the escalation flow.', 'project-manager');
        return $status;
    }
}
