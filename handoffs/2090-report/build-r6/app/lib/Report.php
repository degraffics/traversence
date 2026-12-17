<?php
// app/lib/Report.php — the standard Report (#2090; Jason, 2026-12-17 ~12:30 UTC: "We need a standard format for report. What the
// current expectations are and current objectives. What's done, what's in progress, what needs attention. Numbers reflecting for
// queue stages. The report needs to be generated from site actual data and available from session or site request." Then: "Reports
// are different from status checks": this isn't #311's Status report, which it leaves alone).
//
// Five fixed sections, in order, every line read from the live records the same minute, nothing typed in:
//   1 Objectives       the Founder's standing directions in force that have a measure (the 'decision' records on tickets that open
//                      "Founder's direction|ruling|word|spec" or "Jason's direction|ruling" and carry "Measure:"), each with its
//                      measure and its "Now" reading; one-off rulings ('Lift A', 'Omit 6') and directions with no measure are one
//                      line, "Directions with no measure set: N", naming the owner who sets one (the CEO, who records his rulings;
//                      the CEO's verify of #2090, move 17865)
//   2 Done             verified Done (closed Done with its verify passed: a verify call's outcome "done", or the PM's confirm
//                      "closed") since the last daily report and today, each with its release #
//   3 In progress      the whole queue without overwhelming (Jason's steer, 2026-12-17, recorded on #2090 by the CEO): one line per
//                      stage with its count and its flow since the last report (in, out, past expected time), each linking to that
//                      stage on the Work queue; "Building now": every ticket in active build, sessions and agent runs in one table
//                      (who, ticket, what, where it is, next step), about 10 rows; by name only the exceptions (Jason's own
//                      requests here; past expected time, failed verifies, withdrawn, waiting on Jason under Needs attention);
//                      everything else counted, not listed. Session work is never a separate list.
//   4 Needs attention  past its expected time (Late or Stalled), failed verifies, withdrawn releases, unanswered questions,
//                      Tier 5 briefs, run failures
//   5 Numbers          open by stage (the queue's own stage records: control_gauge_tasks.stage, the key build-requests.json
//                      exports, named by GaugeTasks::stageName, On hold included; the CEO's verify, move 17865), closed or merged, verified Done, first-time-right %, Jason's own requests live, the
//                      burn-down to zero
// Read only: it writes nothing of its own (the queue's own steps that run on any read of it run as on the Board, as
// QueueRead::export). One text for every reader: Report::text() is what a session's `queue.py report` prints and the lines the
// Control Board's Report view shows (Report::html() draws the same lines; times shown in the viewer's zone, R27).
// Served by website/api/report.php (HEALTH_TOKEN) and the Board's view (/admin/config/control?sreport=1).
declare(strict_types=1);

final class Report
{
    /** The sections, in their fixed order: key => title. */
    public const SECTIONS = ['objectives' => 'Objectives', 'done' => 'Done', 'progress' => 'In progress', 'attention' => 'Needs attention', 'numbers' => 'Numbers'];
    /** The four stages of a work ticket, in order (GaugeTasks::STAGES['work']). */
    public const STAGES = ['planning' => 'Planning', 'building' => 'Building', 'implementation' => 'Implementation', 'confirmation' => 'Confirmation'];
    /** Always shown in the stage counts, even at 0: the work stages and On hold (GaugeTasks::HOLD), in the queue's order. */
    public const STAGE_ORDER = ['planning', 'building', 'implementation', 'confirmation', 'hold'];
    /** Who sets a direction's measure: the CEO records the Founder's rulings on tickets ("Founder's direction (Jason, …): … Measure: …"). */
    public const MEASURE_OWNER = 'the CEO';
    /** A Founder's standing direction, as the CEO and sessions record it on a ticket ('decision' records). */
    public const RULING = '/^(?:Founder\'s (?:direction|ruling|word|spec)|Jason\'s (?:direction|ruling))\b/i';
    /** Lines per list before "and N more on the Work queue" (DailyReport's PER_SECTION). */
    public const PER_LIST = 40;
    /** Verified Done and first-time-right are read over this many days. */
    public const DAYS = 30;
    /** A time inside a line: replaced by "Dec 17, 12:30 UTC" in text and by a <time data-tv-time> on the page (R27). */
    private const T = "\x01";
    /** A line's link (to its stage on the Work queue): "\x02<url>\x02" at its start; text drops it, the page links the line's label. */
    private const L = "\x02";
    /** A table row ("Building now"): "\x04" then its cells split by "\x05"; the first row of a run is its header. Text: one line, " · " between. */
    private const R = "\x04";
    private const C = "\x05";
    /** "Building now" shows this many rows, then "and N more". */
    public const NOW_ROWS = 10;
    /** A stage on the Work queue (the board's Development view, its section opened by admin-control.js). */
    public static function stageUrl(string $k): string { return '/admin/config/control?tab=development#wq-' . $k; }

    // ---- read: the live records, in one go --------------------------------------------------------------------------

    /** The Report from the live records (read only). */
    public static function build(PDO $pdo, ?int $now = null): array
    {
        return self::compose(self::read($pdo, $now ?? time()));
    }

    /** Everything compose() needs, read from the live tables. Each part that can't be read is named in 'errors'. */
    public static function read(PDO $pdo, int $now): array
    {
        require_once __DIR__ . '/../admin/control-console.php';
        require_once __DIR__ . '/TaskCall.php';
        $in = ['now' => $now, 'errors' => [], 'sections' => [], 'since' => $now - 86400, 'since_label' => '24 hours ago',
            'verifies' => [], 'moves' => [], 'confirms' => [], 'releases' => [], 'withdrawn' => [], 'questions' => [], 'run_failures' => [], 'rulings' => [], 'jason' => [], 'opened' => []];
        $in['sections'] = tv_cb_wq_sections($pdo);
        // the queue's own stage records (the CEO's verify, move 17865): every open ticket's stored stage, the same rows and key
        // GaugeTasks::report exports to build-requests.json ('stage'), read the same minute; compose() counts them by that key
        try { $in['stage_rows'] = array_map(fn ($x) => ['id' => (int) $x['id'], 'ticket' => (string) ($x['ticket'] ?? 'work'), 'stage' => (string) ($x['stage'] ?? '')],
                $pdo->query("SELECT id, ticket, stage FROM control_gauge_tasks WHERE kind = 'fix' AND undone_at IS NULL AND cleared_at IS NULL ORDER BY id")->fetchAll(PDO::FETCH_ASSOC)); }
        catch (Throwable $x) { $in['errors'][] = 'stage records: ' . mb_substr($x->getMessage(), 0, 120); }
        // since the last report: the last daily report that went out (DailyReport, stored in Arizona time)
        try {
            $s = (string) $pdo->query('SELECT MAX(sent_at) FROM daily_reports WHERE ok = 1')->fetchColumn();
            if ($s !== '') { $t = (new DateTime($s, new DateTimeZone('America/Phoenix')))->getTimestamp(); if ($t > $now - 7 * 86400 && $t <= $now) { $in['since'] = $t; $in['since_label'] = 'the last daily report'; } }
        } catch (Throwable $x) {}
        $from = gmdate('Y-m-d H:i:s', $now - self::DAYS * 86400);
        $doneIds = [];
        foreach ((array) ($in['sections']['done'] ?? []) as $r) if (($r['_state'] ?? '') === 'done' && empty($r['_merged']) && strtotime((string) $r['at']) >= $now - self::DAYS * 86400) $doneIds[] = (int) $r['id'];
        $open = []; foreach (self::openRows($in['sections']) as $r) $open[] = (int) $r['id'];
        $ids = array_values(array_unique(array_merge($doneIds, $open)));
        if ($ids) {
            $in_ = implode(',', array_map('intval', $ids));
            try {   // each ticket's verify calls, oldest first, and every task call's outcome
                $calls = [];
                foreach ($pdo->query("SELECT task_id, at, body FROM control_ticket_sessions WHERE task_id IN ($in_) AND kind = 'decision' AND body LIKE 'Called a task session (verify, call %' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $d)
                    if (preg_match('/^Called a task session \(verify, call ([^\s)]+)\)/', (string) $d['body'], $m)) $calls[$m[1]] = [(int) $d['task_id'], (string) $d['at']];
                $out = [];
                foreach ($pdo->query("SELECT task_id, body FROM control_ticket_sessions WHERE task_id IN ($in_) AND kind IN ('outcome', 'incident', 'decision') AND body LIKE 'Task call %' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $o)
                    if (($p = TaskCall::parseOutcome((string) $o['body'])) && isset($calls[$p[0]])) $out[$p[0]] = $p[1];
                foreach ($calls as $c => [$tid, $at]) $in['verifies'][$tid][] = ['call' => $c, 'at' => strtotime($at . ' UTC'), 'outcome' => $out[$c] ?? ''];
                require_once __DIR__ . '/DecidingPm.php';
                $st = $pdo->prepare("SELECT DISTINCT task_id FROM control_ticket_sessions WHERE task_id IN ($in_) AND body LIKE ?"); $st->execute([DecidingPm::CONFIRM . 'closed%']);
                foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tid) $in['confirms'][(int) $tid] = true;
            } catch (Throwable $x) { $in['errors'][] = 'verify calls: ' . mb_substr($x->getMessage(), 0, 120); }
            try { require_once __DIR__ . '/VerifyReads.php'; foreach (VerifyReads::releases($pdo, $doneIds) as $tid => $rels) $in['releases'][(int) $tid] = array_values($rels); }
            catch (Throwable $x) { $in['errors'][] = 'releases by ticket: ' . mb_substr($x->getMessage(), 0, 120); }
        }
        try {   // each stage move since the last report (GaugeTasks::setStage's "Task #N moved: Planning → Building")
            $st = $pdo->prepare("SELECT at, what FROM control_log WHERE at >= ? AND what LIKE 'Task #% moved: %'"); $st->execute([gmdate('Y-m-d H:i:s', $in['since'])]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $x) if (preg_match('/^Task #(\d+) moved: (.+?) → (.+?)(?: \(|$)/u', (string) $x['what'], $m)) $in['moves'][] = ['id' => (int) $m[1], 'from' => trim($m[2]), 'to' => trim($m[3]), 'at' => strtotime($x['at'] . ' UTC')];
        } catch (Throwable $x) { $in['errors'][] = 'stage moves: ' . mb_substr($x->getMessage(), 0, 120); }
        try {
            $st = $pdo->prepare("SELECT id, zip_name, title, updated_at FROM site_releases WHERE state = 'withdrawn' AND updated_at >= ? ORDER BY id DESC"); $st->execute([gmdate('Y-m-d H:i:s', $now - 7 * 86400)]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $w) $in['withdrawn'][] = ['id' => (int) $w['id'], 'zip' => (string) $w['zip_name'], 'title' => (string) $w['title'], 'at' => strtotime($w['updated_at'] . ' UTC')];
        } catch (Throwable $x) { $in['errors'][] = 'withdrawn releases: ' . mb_substr($x->getMessage(), 0, 120); }
        try { require_once __DIR__ . '/QueueDispatch.php'; $in['questions'] = QueueDispatch::openQuestions($pdo); } catch (Throwable $x) { $in['errors'][] = 'open questions: ' . mb_substr($x->getMessage(), 0, 120); }
        try {
            $st = $pdo->prepare("SELECT task_id, at, body FROM control_ticket_sessions WHERE kind = 'result' AND body LIKE 'Workflow run failed%' AND at >= ? ORDER BY id DESC"); $st->execute([gmdate('Y-m-d H:i:s', $in['since'])]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) $in['run_failures'][] = ['id' => (int) $f['task_id'], 'at' => strtotime($f['at'] . ' UTC'), 'body' => (string) $f['body']];
        } catch (Throwable $x) { $in['errors'][] = 'run failures: ' . mb_substr($x->getMessage(), 0, 120); }
        try {
            foreach ($pdo->query("SELECT task_id, at, body FROM control_ticket_sessions WHERE kind = 'decision' AND (body LIKE 'Founder%' OR body LIKE 'Jason%') ORDER BY id DESC LIMIT 400")->fetchAll(PDO::FETCH_ASSOC) as $d)
                if (preg_match(self::RULING, (string) $d['body'])) $in['rulings'][] = ['id' => (int) $d['task_id'], 'at' => strtotime($d['at'] . ' UTC'), 'body' => (string) $d['body']];
        } catch (Throwable $x) { $in['errors'][] = 'the Founder\'s directions: ' . mb_substr($x->getMessage(), 0, 120); }
        try {
            $in['jason'] = array_map('intval', $pdo->query("SELECT id FROM control_gauge_tasks WHERE asked_by LIKE '%Jason%' OR asked_by LIKE '%Founder%' OR expedited_why LIKE '%Jason%'")->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $x) {
            try { $in['jason'] = array_map('intval', $pdo->query("SELECT id FROM control_gauge_tasks WHERE asked_by LIKE '%Jason%' OR asked_by LIKE '%Founder%'")->fetchAll(PDO::FETCH_COLUMN)); }
            catch (Throwable $y) { $in['errors'][] = 'Jason\'s requests: ' . mb_substr($y->getMessage(), 0, 120); }
        }
        // #2090 rework (the CEO, 17:03 UTC, Jason's request): past expected time is result vs time's own count (ExpectedTime, #2067 r4: each
        // open ticket's expected time and its condition), not the queue's due-date flag; Needs Founder counts the Resolution briefs sent and
        // waiting for Jason, read from the tickets themselves (a brief the queue's view leaves out still waits on him)
        try { require_once __DIR__ . '/ExpectedTime.php'; $in['expected'] = ExpectedTime::all($pdo); }
        catch (Throwable $x) { $in['errors'][] = 'expected times: ' . mb_substr($x->getMessage(), 0, 120); }
        try {
            foreach ($pdo->query("SELECT id, what, stage, at, stage_at FROM control_gauge_tasks WHERE kind = 'fix' AND ticket = 'resolution' AND stage IN ('waiting', 'brief') AND cleared_at IS NULL AND undone_at IS NULL ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $x)
                $in['founder'][(string) $x['stage'] === 'waiting' ? 'waiting' : 'brief'][] = ['id' => (int) $x['id'], 'title' => (string) $x['what'], 'at' => (string) (($x['stage_at'] ?? '') ?: $x['at'])];
        } catch (Throwable $x) { $in['errors'][] = 'Founder briefs: ' . mb_substr($x->getMessage(), 0, 120); }
        try {
            $st = $pdo->prepare('SELECT at FROM control_gauge_tasks WHERE at >= ?'); $st->execute([gmdate('Y-m-d H:i:s', $now - 7 * 86400)]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $a) $in['opened'][] = strtotime($a . ' UTC');
        } catch (Throwable $x) { $in['errors'][] = 'tickets opened: ' . mb_substr($x->getMessage(), 0, 120); }
        return $in;
    }

    // ---- compose: pure, for the tests -------------------------------------------------------------------------------

    /** The open rows, each once: every section but Done and In order (QueueRead::sections), in the board's order. */
    public static function openRows(array $sections): array
    {
        $out = []; $seen = [];
        foreach ($sections as $k => $rows) {
            if ($k === 'done' || $k === 'order' || str_starts_with((string) $k, '_')) continue;
            foreach ((array) $rows as $r) { $id = (int) ($r['id'] ?? 0); if ($id > 0 && !isset($seen[$id])) { $seen[$id] = true; $out[] = $r + ['_sec' => (string) $k]; } }
        }
        return $out;
    }

    /**
     * The open tickets' stage records (pure): [['id', 'ticket', 'stage']…] as read(), else (no records read) the table's open rows, each
     * at its fold (Stuck as On hold, Needs Founder as a Resolution waiting).
     */
    public static function stageRows(array $in): array
    {
        if (isset($in['stage_rows'])) return array_values((array) $in['stage_rows']);
        $fold = ['stuck' => ['work', 'hold'], 'needs' => ['resolution', 'waiting']];
        return array_map(fn ($r) => ['id' => (int) $r['id'], 'ticket' => $fold[$r['_sec']][0] ?? 'work', 'stage' => $fold[$r['_sec']][1] ?? (string) $r['_sec']], self::openRows((array) ($in['sections'] ?? [])));
    }

    /**
     * The count of each stage key (pure), as the queue's own records hold it: [key => count], the work stages and On hold always (0
     * too), then each other key found (an Audit's or a Resolution's stage, '' for none recorded), in the queue's order.
     */
    public static function stageCounts(array $rows): array
    {
        $c = array_fill_keys(self::STAGE_ORDER, 0);
        foreach ($rows as $r) { $k = (string) ($r['stage'] ?? ''); $c[$k] = ($c[$k] ?? 0) + 1; }
        $rank = []; $i = 0;
        foreach (['work', 'audit', 'resolution'] as $tk) foreach (array_keys(class_exists('GaugeTasks') ? GaugeTasks::stagesOf($tk) : ($tk === 'work' ? self::STAGES : [])) as $k) $rank[$k] ??= $i++;
        $rank['hold'] = 3.5; $rank[''] = PHP_INT_MAX;
        uksort($c, fn ($a, $b) => [$rank[$a] ?? PHP_INT_MAX - 1, $a] <=> [$rank[$b] ?? PHP_INT_MAX - 1, $b]);
        return $c;
    }

    /** A stage key's name in the queue's words (GaugeTasks::stageName): "Planning", "On hold", "Audit · Found"; '' is "no stage recorded". */
    public static function stageLabel(string $k, array $rows = []): string
    {
        if ($k === '') return 'no stage recorded';
        if (isset(self::STAGES[$k])) return self::STAGES[$k];
        if ($k === 'hold') return class_exists('GaugeTasks') ? GaugeTasks::HOLD_NAME : 'On hold';
        $tk = ''; foreach ($rows as $r) if ((string) ($r['stage'] ?? '') === $k) { $tk = (string) ($r['ticket'] ?? ''); break; }
        $nm = class_exists('GaugeTasks') && $tk !== '' ? GaugeTasks::stageName($tk, $k) : '';
        return $nm !== '' ? ucfirst($tk) . ' · ' . $nm : $k;
    }

    /** A ticket's verify verdict from its verify calls (oldest first) and its confirm: [verified, first time right, failed now]. */
    public static function verdict(array $calls, bool $confirmed): array
    {
        $final = array_values(array_filter($calls, fn ($c) => in_array($c['outcome'], ['done', 'failed', 'refused', 'asked'], true)));   // timeout and stale are the machinery's, not the work's
        $passed = $confirmed || (bool) array_filter($final, fn ($c) => $c['outcome'] === 'done');
        $first = $passed && (!$final ? $confirmed : $final[0]['outcome'] === 'done');
        $last = $final ? end($final)['outcome'] : '';
        return [$passed, $first, $last !== '' && $last !== 'done'];
    }

    /** The Report: ['at', 'since', 'since_label', 'sections' => [key => ['title', 'lines' => [..]]], 'numbers' => [...], 'errors']. */
    public static function compose(array $in): array
    {
        $now = (int) $in['now']; $since = (int) $in['since']; $day0 = (int) strtotime(gmdate('Y-m-d', $now) . ' 00:00:00 UTC');
        $secs = (array) $in['sections']; $open = self::openRows($secs); $openById = []; foreach ($open as $r) $openById[(int) $r['id']] = $r;
        $t = fn (int $at) => self::T . $at . self::T;
        $title = fn (array $r) => '#' . (int) $r['id'] . ' ' . self::clip((string) ($r['title'] ?? ''), 90);

        // Numbers first: the other sections quote them
        $srows = self::stageRows($in); $byStage = self::stageCounts($srows); $stageOf = []; foreach ($srows as $x) $stageOf[(int) $x['id']] = (string) $x['stage'];
        $stuck = 0; $other = 0;
        // #2090 rework: the briefs waiting for Jason, from the tickets (read()); the queue's Needs Founder section where they weren't read
        $fw = isset($in['founder']) ? (array) ($in['founder']['waiting'] ?? []) : array_map(fn ($r) => ['id' => (int) $r['id'], 'title' => (string) ($r['title'] ?? ''), 'at' => (string) ($r['at'] ?? '')], (array) ($secs['needs'] ?? []));
        $fb = (array) ($in['founder']['brief'] ?? []);
        $needs = count($fw);
        foreach ($open as $r) {   // the table's folds, kept beside the records for the board's own words (Stuck)
            if ($r['_sec'] === 'needs') continue;
            if ($r['_sec'] === 'stuck') { $stuck++; continue; }
            if (!isset(self::STAGES[$r['_sec']])) $other++;
        }
        $closed = ['done' => 0, 'merged' => 0, 'withdrawn' => 0]; $closedSince = $closed; $closedToday = $closed; $closedAt = [];
        foreach ((array) ($secs['done'] ?? []) as $r) {
            $k = !empty($r['_merged']) ? 'merged' : ((($r['_state'] ?? '') === 'withdrawn') ? 'withdrawn' : 'done'); $at = (int) strtotime((string) ($r['at'] ?? ''));
            $closed[$k]++; if ($at >= $since) $closedSince[$k]++; if ($at >= $day0) $closedToday[$k]++;
            if ($at >= $now - 7 * 86400) $closedAt[] = $at;
        }
        $verified = []; $ftr = 0; $failedNow = [];
        foreach ((array) ($secs['done'] ?? []) as $r) {
            $id = (int) $r['id']; $at = (int) strtotime((string) ($r['at'] ?? ''));
            if (($r['_state'] ?? '') !== 'done' || !empty($r['_merged']) || $at < $now - self::DAYS * 86400) continue;
            [$ok, $first] = self::verdict((array) ($in['verifies'][$id] ?? []), !empty($in['confirms'][$id]));
            if (!$ok) continue;
            $verified[$id] = ['row' => $r, 'at' => $at, 'first' => $first]; if ($first) $ftr++;
        }
        foreach ($open as $r) { [, , $bad] = self::verdict((array) ($in['verifies'][(int) $r['id']] ?? []), false); if ($bad) $failedNow[] = $r; }
        $vSince = array_filter($verified, fn ($v) => $v['at'] >= $since); $vToday = array_filter($verified, fn ($v) => $v['at'] >= $day0);
        $ftrPct = $verified ? (int) round($ftr / count($verified) * 100) : null;
        $jason = array_flip(array_map('intval', (array) $in['jason'])); $jLive = 0; $jOpen = 0;
        foreach ((array) ($secs['done'] ?? []) as $r) if (isset($jason[(int) $r['id']]) && ($r['_state'] ?? '') === 'done' && empty($r['_merged'])) $jLive++;
        foreach ($srows as $r) if (isset($jason[(int) $r['id']])) $jOpen++;
        $nOpen = count($srows);   // the open tickets are the queue's open records, each once
        $opened7 = count(array_filter((array) $in['opened'], fn ($a) => $a >= $now - 7 * 86400)); $closed7 = count($closedAt);
        $net = round(($closed7 - $opened7) / 7, 1);
        // #2090 rework: past expected time = ExpectedTime's late tickets (#2067 r4), each with its condition; the queue's flags where it isn't read
        $exp = isset($in['expected']) ? (array) $in['expected'] : null; $lateIds = [];
        if ($exp !== null) { require_once __DIR__ . '/ExpectedTime.php'; foreach ($exp as $id => $x) if (ExpectedTime::state($x, $now) === 'late') $lateIds[(int) $id] = $x; }
        $late = $exp !== null ? array_values(array_map(fn ($id) => ($openById[$id] ?? ['id' => $id, 'title' => '', 'stage' => '', 'at' => '']) + ['_exp' => $lateIds[$id]], array_keys($lateIds)))
            : array_values(array_filter($open, fn ($r) => !empty($r['_late']) || !empty($r['_stalled'])));
        $num = ['open' => $nOpen, 'by_stage' => $byStage, 'needs_founder' => $needs, 'stuck' => $stuck, 'other' => $other,
            'closed' => $closed, 'closed_since' => $closedSince, 'closed_today' => $closedToday,
            'verified' => count($verified), 'verified_since' => count($vSince), 'verified_today' => count($vToday), 'first_time_right' => $ftr, 'ftr_pct' => $ftrPct,
            'jason_live' => $jLive, 'jason_open' => $jOpen, 'jason_all' => count($jason), 'past_expected' => count($late),
            'opened_7d' => $opened7, 'closed_7d' => $closed7, 'net_per_day' => $net, 'days_to_zero' => $nOpen === 0 ? 0 : ($net > 0 ? (int) ceil($nOpen / $net) : null)];

        // 1 Objectives
        // (the CEO's verify, move 17865): only standing directions that have a measure, each with its measure and its Now reading; a one-off
        // ruling ('Lift A', 'Omit 6') or a direction with no measure is counted in one line, naming who sets one. Read from the recorded
        // rulings, never typed in; a Now is never a number guessed from a direction's words (#692)
        $obj = []; $seen = []; $noMeasure = 0;
        foreach ((array) $in['rulings'] as $d) {
            $b = trim(preg_replace('/\s+/', ' ', (string) $d['body'])); $key = mb_strtolower(mb_substr($b, 0, 160));
            if (isset($seen[$key])) continue; $seen[$key] = true;
            $measure = self::measure($b);
            if ($measure === '') { $noMeasure++; continue; }
            $words = trim(preg_split('/\s+Measure:\s*/i', $b)[0]);
            $obj[] = self::clip($words, 260) . ' (#' . (int) $d['id'] . ', ' . $t((int) $d['at']) . ')'
                . "\n    Measure: " . self::clip($measure, 200)
                . "\n    Now: " . self::value($measure, $num);
        }
        $num['objectives'] = count($obj); $num['no_measure'] = $noMeasure;
        if (!$obj) $obj[] = 'No standing direction with a measure is recorded on a ticket yet ("Founder\'s direction (Jason, …): … Measure: …" records).';
        $obj[] = 'Directions with no measure set: ' . $noMeasure . ($noMeasure ? ' (one-off rulings and directions recorded without "Measure:"; ' . self::MEASURE_OWNER . ' sets one when recording the direction)' : '');

        // 2 Done
        $rels = fn (int $id) => implode(', ', array_map(fn ($x) => 'release #' . (int) $x['id'] . ($x['zip'] !== '' ? ' (' . $x['zip'] . ')' : '') . (strtolower((string) $x['state']) === 'live' ? '' : ', ' . $x['state']),
            array_slice((array) ($in['releases'][$id] ?? []), 0, 3))) ?: 'no release (a records-only change)';
        $done = [];
        foreach ([['Today (UTC)', $vToday], ['Before today, since ' . $in['since_label'] . ' (' . $t($since) . ')', array_diff_key($vSince, $vToday)]] as [$head, $list]) {
            uasort($list, fn ($a, $b) => $b['at'] <=> $a['at']);
            $done[] = $head . ': ' . count($list) . ' verified Done';
            foreach (array_slice($list, 0, self::PER_LIST, true) as $id => $v) $done[] = '  ' . $title($v['row']) . ' · ' . $rels((int) $id) . ' · closed ' . $t($v['at']) . ($v['first'] ? '' : ' · not first time right');
            if (count($list) > self::PER_LIST) $done[] = '  and ' . (count($list) - self::PER_LIST) . ' more on the Work queue (Done)';
        }

        // 3 In progress: one line per stage (its count and flow), Building now in one table, the exceptions by name, the rest counted
        $prog = []; $names = array_flip(self::STAGES) + ['On hold' => 'hold'];
        $flowIn = array_fill_keys(self::STAGE_ORDER, 0); $flowOut = $flowIn;
        foreach ((array) ($in['moves'] ?? []) as $mv) {
            if ((int) $mv['at'] < $since) continue;
            if (isset($names[$mv['to']])) $flowIn[$names[$mv['to']]]++;
            if (isset($names[$mv['from']])) $flowOut[$names[$mv['from']]]++;
        }
        $flowIn['planning'] += count(array_filter((array) $in['opened'], fn ($a) => $a >= $since));   // a new ticket starts at Planning
        foreach ((array) ($secs['done'] ?? []) as $r) if ((int) strtotime((string) ($r['at'] ?? '')) >= $since && isset($flowOut[(string) ($r['_stage'] ?? '')])) $flowOut[(string) $r['_stage']]++;   // closed from that stage
        // each stage's count is the queue's own count of that stage key (the same records as Numbers), its late ones by ticket id
        $flagged = []; foreach ($open as $r) if (!empty($r['_late']) || !empty($r['_stalled'])) $flagged[(int) $r['id']] = true;
        foreach (self::STAGE_ORDER as $k) {
            $ids = array_keys(array_filter($stageOf, fn ($s) => $s === $k)); $lateK = count(array_filter($ids, fn ($id) => $exp !== null ? isset($lateIds[$id]) : isset($flagged[$id])));
            $prog[] = self::L . self::stageUrl($k === 'hold' ? 'stuck' : $k) . self::L . self::stageLabel($k) . ': ' . (int) $byStage[$k] . ' · since ' . $in['since_label'] . ': ' . $flowIn[$k] . ' in, ' . $flowOut[$k] . ' out · ' . $lateK . ' past expected time';
        }
        $now_ = array_values(array_filter($open, fn ($r) => ($r['cond']['k'] ?? '') === 'progress'));
        $prog[] = 'Building now: ' . count($now_) . ' (sessions and agent runs together)';
        if ($now_) {
            $prog[] = self::R . implode(self::C, ['Who', 'Ticket', 'What', 'Where it is', 'Next step']);
            foreach (array_slice($now_, 0, self::NOW_ROWS) as $r)
                $prog[] = self::R . implode(self::C, [self::who($r), '#' . (int) $r['id'], self::clip((string) ($r['title'] ?? ''), 70), self::clip(trim((string) ($r['stage'] ?? '') . (($w = (string) ($r['status']['word'] ?? '')) !== '' ? ' · ' . $w : '')), 50), self::next($r)]);
            if (count($now_) > self::NOW_ROWS) $prog[] = '  and ' . (count($now_) - self::NOW_ROWS) . ' more in progress on the Work queue (In order)';
        }
        $jl = array_values(array_filter($open, fn ($r) => isset($jason[(int) $r['id']])));
        $prog[] = 'Jason\'s own requests open: ' . count($jl);
        foreach (array_slice($jl, 0, self::PER_LIST) as $r) $prog[] = '  ' . $title($r) . ' · ' . ($r['stage'] ?? '') . ' · next: ' . self::next($r) . ' · expected: ' . self::expected($r, $t);
        if (count($jl) > self::PER_LIST) $prog[] = '  and ' . (count($jl) - self::PER_LIST) . ' more on the Work queue';
        $prog[] = 'Named under Needs attention: ' . count($late) . ' past expected time, ' . count($failedNow) . ' failed verif' . (count($failedNow) === 1 ? 'y' : 'ies') . ', '
            . count((array) $in['withdrawn']) . ' withdrawn release' . (count((array) $in['withdrawn']) === 1 ? '' : 's') . ', ' . $needs . ' waiting on Jason. Everything else is counted above, each stage on the Work queue.';

        // 4 Needs attention
        $att = [];
        $list = function (string $head, array $items) use (&$att) {
            $att[] = $head . ': ' . count($items);
            foreach (array_slice($items, 0, self::PER_LIST) as $i) $att[] = '  ' . $i;
            if (count($items) > self::PER_LIST) $att[] = '  and ' . (count($items) - self::PER_LIST) . ' more on the Work queue';
        };
        $list('Past its expected time', array_map(fn ($r) => isset($r['_exp'])
            ? $title($r) . ' · ' . (string) $r['_exp']['step'] . ' expected by ' . $t((int) strtotime((string) $r['_exp']['due_at'] . ' UTC')) . ' · ' . (trim((string) ($r['_exp']['cond'] ?? '')) !== '' ? self::clip((string) $r['_exp']['cond'], 160) : 'no condition recorded yet')
            : $title($r) . ' · ' . (!empty($r['_late']) ? 'Late' : 'Stalled') . ' · ' . ($r['stage'] ?? '') . ' · in stage since ' . $t((int) strtotime((string) $r['at'])), $late));
        $list('Failed verifies', array_map(fn ($r) => $title($r) . ' · its last verify failed · ' . ($r['stage'] ?? ''), $failedNow));
        $list('Withdrawn releases (7 days)', array_map(fn ($w) => 'release #' . $w['id'] . ' ' . ($w['zip'] !== '' ? $w['zip'] : $w['title']) . ' · ' . $t((int) $w['at']), (array) $in['withdrawn']));
        $q = []; foreach ((array) $in['questions'] as $id => $n) if (isset($openById[(int) $id])) $q[] = $title($openById[(int) $id]) . ' · ' . (int) $n . ' open question' . ((int) $n === 1 ? '' : 's');
        $list('Unanswered questions', $q);
        $list('Tier 5 briefs (Needs Founder)', array_map(fn ($r) => $title($r) . ' · waiting since ' . $t((int) strtotime((string) $r['at'] . (preg_match('/[zZ]|[+-]\d\d:?\d\d$/', (string) $r['at']) ? '' : ' UTC'))), $fw));
        if ($fb) $list('Tier 5 briefs being completed', array_map(fn ($r) => $title($r) . ' · its brief is being written', $fb));
        $list('Run failures since ' . $in['since_label'], array_map(fn ($f) => '#' . $f['id'] . ' · ' . self::clip(preg_replace('/^Workflow run failed(?: \([^)]*\))?:\s*/', '', $f['body']), 140) . ' · ' . $t((int) $f['at']), (array) $in['run_failures']));

        // 5 Numbers
        $n = [];
        $n[] = 'Open: ' . $nOpen . ' (' . implode(', ', array_map(fn ($k, $v) => self::stageLabel((string) $k, $srows) . ' ' . $v, array_keys($byStage), $byStage)) . ') · by the queue\'s own stage records';
        $n[] = 'Waiting on Jason: ' . $needs . ' Tier 5 brief' . ($needs === 1 ? '' : 's') . ($fb ? ' (and ' . count($fb) . ' being completed)' : '');
        $n[] = 'Closed or merged: today ' . array_sum($closedToday) . ', since ' . $in['since_label'] . ' ' . array_sum($closedSince) . ', in all ' . array_sum($closed)
            . ' (Done ' . $closed['done'] . ', merged ' . $closed['merged'] . ', withdrawn ' . $closed['withdrawn'] . ')';
        $n[] = 'Verified Done: today ' . count($vToday) . ', since ' . $in['since_label'] . ' ' . count($vSince) . ', last ' . self::DAYS . ' days ' . count($verified);
        $n[] = 'First time right: ' . ($ftrPct === null ? 'no verified Done in the last ' . self::DAYS . ' days' : $ftrPct . '% (' . $ftr . ' of ' . count($verified) . ' verified Done passed their first verify, last ' . self::DAYS . ' days)');
        $n[] = 'Jason\'s own requests: ' . $jLive . ' live of ' . count($jason) . ' (' . $jOpen . ' open)';
        $n[] = 'Burn-down to zero: ' . $nOpen . ' open; last 7 days ' . $opened7 . ' opened, ' . $closed7 . ' closed (net ' . ($net > 0 ? '−' . $net : '+' . abs($net)) . ' a day)'
            . ' · ' . ($nOpen === 0 ? 'at zero' : ($num['days_to_zero'] !== null ? 'zero in about ' . $num['days_to_zero'] . ' days at this rate' : 'not falling: at this rate it never reaches zero'));
        $n[] = 'Past expected time: ' . count($late);

        $sections = [];
        foreach (self::SECTIONS as $k => $name) $sections[$k] = ['title' => $name, 'lines' => ['objectives' => $obj, 'done' => $done, 'progress' => $prog, 'attention' => $att, 'numbers' => $n][$k]];
        return ['at' => $now, 'since' => $since, 'since_label' => (string) $in['since_label'], 'sections' => $sections, 'numbers' => $num, 'errors' => array_values((array) ($in['errors'] ?? []))];
    }

    /** A ruling's measure: the words after "Measure:", '' when it has none (or says none). */
    public static function measure(string $body): string
    {
        $m = preg_match('/\bMeasure:\s*(.+)$/is', trim(preg_replace('/\s+/', ' ', $body)), $x) ? trim($x[1]) : '';
        return preg_match('/^(?:none|n\/a|not set|-+)\b\W*$/i', $m) ? '' : $m;
    }

    /** A measure's current value, where a number the Report reads is that measure (never guessed). */
    public static function value(string $measure, array $n): string
    {
        $m = mb_strtolower($measure); $v = [];
        if (preg_match('/open tickets|tickets? (?:to|at) zero|to zero|queue to zero/', $m)) $v[] = $n['open'] . ' open' . ($n['days_to_zero'] !== null && $n['open'] ? ' (zero in about ' . $n['days_to_zero'] . ' days at this rate)' : ($n['open'] ? ' (not falling)' : ''));
        if (preg_match('/expected time|unattended|without a move|sitting/', $m)) $v[] = $n['past_expected'] . ' past expected time';
        if (preg_match('/first[- ]time/', $m)) $v[] = $n['ftr_pct'] === null ? 'first time right: no verified Done yet' : 'first time right ' . $n['ftr_pct'] . '%';
        if (preg_match('/verified|done a day|closed a day/', $m)) $v[] = $n['verified_today'] . ' verified Done today';
        if (preg_match('/founder|jason\'s (?:own )?requests|special request/', $m) && !$v) $v[] = $n['jason_live'] . ' of ' . $n['jason_all'] . ' of Jason\'s requests live';
        return $v ? implode(' · ', $v) : 'no number on the site measures it yet';
    }

    /** A row's next step: why it waits and what ends it, else its button's step. */
    public static function next(array $r): string
    {
        $c = (array) ($r['cond'] ?? []); $why = trim((string) ($c['why'] ?? ''));
        if ($why !== '') return self::clip($why, 120);
        $s = trim((string) ($r['sub'] ?? '')); if ($s !== '') return self::clip($s, 120);
        $nx = $r['next'] ?? ''; $w = is_array($nx) ? (string) ($nx['title'] ?? ($nx['label'] ?? '')) : (string) $nx;
        return $w !== '' ? self::clip($w, 120) : 'the Project Manager takes it in the order';
    }

    /** Who has a row: its session or agent run, else its owner, else its role. */
    public static function who(array $r): string
    {
        $str = fn ($v) => is_array($v) ? (string) ($v['who'] ?? ($v['name'] ?? ($v['label'] ?? ''))) : (string) $v;   // a row's session is {who, id, href} (#692 showed "Array")
        foreach ([$str($r['sess'] ?? ''), $str($r['owner'] ?? ''), $str($r['role'] ?? '')] as $w)
            if (trim($w) !== '') return self::clip(trim(strip_tags($w)), 50);
        return 'the Project Manager';
    }

    /** A row's expected time: its due date, else the event that ends its condition. */
    public static function expected(array $r, callable $t): string
    {
        $due = (int) ($r['sort']['due'] ?? PHP_INT_MAX);
        if ($due > 0 && $due < PHP_INT_MAX) return 'due ' . gmdate('M j', $due) . (!empty($r['_late']) ? ' (late)' : '');
        $u = trim((string) ($r['cond']['until'] ?? ''));
        return $u !== '' ? 'when ' . self::clip($u, 80) : 'no date set';
    }

    private static function clip(string $s, int $n): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s));
        return mb_strlen($s) > $n ? rtrim(mb_substr($s, 0, $n - 1)) . '…' : $s;
    }

    // ---- show: one text for sessions and the page --------------------------------------------------------------------

    /** A line with its times as UTC (the session's text; the page's text before its script shows the viewer's zone). */
    public static function line(string $s): string
    {
        $s = preg_replace('/^' . self::L . '[^' . self::L . ']*' . self::L . '/', '', $s);
        if (str_starts_with($s, self::R)) $s = '  ' . str_replace(self::C, ' · ', substr($s, 1));
        return preg_replace_callback('/' . self::T . '(\d+)' . self::T . '/', fn ($m) => gmdate('M j, H:i', (int) $m[1]) . ' UTC', $s);
    }

    /** The Report as text: what `queue.py report` prints, line for line what the Board's Report view shows. */
    public static function text(array $r): string
    {
        $o = ['Traversence Report · ' . gmdate('M j, Y H:i', (int) $r['at']) . ' UTC · read from the live records; nothing changed'];
        foreach ($r['sections'] as $s) { $o[] = ''; $o[] = $s['title']; foreach ($s['lines'] as $l) $o[] = self::line($l); }
        if (!empty($r['errors'])) { $o[] = ''; $o[] = 'Not read: ' . implode('; ', $r['errors']); }
        return implode("\n", $o) . "\n";
    }

    /** The Report as the Board's view: the same lines, each section a card; times in the viewer's zone, labelled (R27). */
    public static function html(array $r): string
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $tm = fn (string $s) => preg_replace_callback('/' . self::T . '(\d+)' . self::T . '/', fn ($m) => '<time datetime="' . gmdate('c', (int) $m[1]) . '" data-tv-time>' . gmdate('M j, H:i', (int) $m[1]) . ' UTC</time>', $s);
        $h = '<div class="rp" id="rp-report" data-copy="The Report"><p class="rp-h">Traversence Report · <time datetime="' . gmdate('c', (int) $r['at']) . '" data-tv-time>' . gmdate('M j, Y H:i', (int) $r['at']) . ' UTC</time> · read from the live records; nothing changed</p>';
        foreach ($r['sections'] as $k => $s) {
            $h .= '<section class="ak-card tv-bleed rp-sec" id="rp-' . $e($k) . '" data-copy="' . $e($s['title']) . '"><h3 class="rp-t">' . $e($s['title']) . '</h3><ul class="rp-l">';
            $rows = [];
            $flush = function () use (&$rows, &$h, $tm, $e) {
                if (!$rows) return;
                $hd = array_shift($rows);
                $h .= '</ul><table class="rp-tb"><thead><tr>' . implode('', array_map(fn ($c) => '<th scope="col">' . $e($c) . '</th>', $hd)) . '</tr></thead><tbody>';
                foreach ($rows as $cells) $h .= '<tr>' . implode('', array_map(fn ($c, $i) => '<td data-label="' . $e($hd[$i] ?? '') . '">' . $tm($e($c)) . '</td>', $cells, array_keys($cells))) . '</tr>';
                $h .= '</tbody></table><ul class="rp-l">'; $rows = [];
            };
            foreach ($s['lines'] as $l) {
                if (str_starts_with($l, self::R)) { $rows[] = explode(self::C, substr($l, 1)); continue; }
                $flush();
                $url = preg_match('/^' . self::L . '([^' . self::L . ']*)' . self::L . '/', $l, $um) ? $um[1] : ''; if ($url !== '') $l = substr($l, strlen($um[0]));
                $sub = str_starts_with($l, '  '); $parts = explode("\n", $l);
                $lab = function (string $p) use ($sub, $tm, $e, $url) {
                    if ($sub || !preg_match('/^([^:\x01]{1,90}):(\s.*)$/su', $p, $m)) return $tm($e($p));
                    $b = '<b>' . $tm($e($m[1])) . ':</b>';
                    return ($url !== '' ? '<a class="underline" href="' . $e($url) . '" target="_top" title="Open ' . $e($m[1]) . ' on the Work queue">' . $b . '</a>' : $b) . $tm($e($m[2]));
                };   // a group line's label bold (linked to its stage where it has one), its value plain
                $h .= '<li class="' . ($sub ? 'rp-i' : 'rp-g') . '">' . implode('<br>', array_map(fn ($p) => $lab(ltrim($p)), $parts)) . '</li>';
            }
            $flush();
            $h .= '</ul></section>';
        }
        if (!empty($r['errors'])) $h .= '<p data-tv-status="info" data-tv-label="Not read:">' . $e(implode('; ', $r['errors'])) . '</p>';
        return $h . '<p class="ak-note rp-f">The same text for a session: <code>python3 tools/page-audit/queue.py report</code>. Read only: opening it changes nothing.</p></div>';
    }

    /** The page's own styles (the Board's card look; phones edge to edge, R17). */
    public static function css(): string
    {
        return '<style>.rp{display:grid;gap:.6rem;max-width:72rem}.rp-h{margin:.2rem 0;font-weight:600}.rp-sec{padding:.7rem .9rem}.rp-t{margin:0 0 .35rem;font-size:1.05rem}'
            . '.rp-l{list-style:none;margin:0;padding:0;font-size:14px;line-height:1.45}.rp-g{margin-top:.35rem}.rp-g b{font-weight:600}.rp-i{padding-left:1rem;overflow-wrap:anywhere}'
            . '.rp-f{margin:.2rem 0}.rp-tb{width:100%;border-collapse:collapse;font-size:13.5px;margin:.3rem 0}.rp-tb th{text-align:left;font-weight:600;border-bottom:1px solid #EFE6D6;padding:.25rem .4rem}'
            . '.rp-tb td{border-bottom:1px solid #F4EEE3;padding:.3rem .4rem;vertical-align:top;overflow-wrap:anywhere}'
            . '@media (max-width:767px){.rp-sec{padding:.6rem .5rem}.rp-l{font-size:13.5px}.rp-i{padding-left:.6rem}.rp-tb thead{display:none}.rp-tb tr{display:block;padding:.35rem 0;border-bottom:1px solid #EFE6D6}'
            . '.rp-tb td{display:block;border:0;padding:.05rem .2rem}.rp-tb td::before{content:attr(data-label) ": ";font-weight:600}}</style>';
    }
}
