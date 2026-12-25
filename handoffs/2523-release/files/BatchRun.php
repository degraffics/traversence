<?php
// app/lib/BatchRun.php — the site sends Anthropic Message Batches itself, with its own key (Jason, 2026-12-04 ~02:12 UTC:
// "have the site send batch jobs with its own key so GitHub needs none"; ruled again ~02:15 UTC "Session must make this change";
// decisions/0182 release 1, ticket #286, moves 973 and 976). The path 0180's note to §6 already sets: the job's estimated cost is
// reserved at submit, settled at the result, never past the month's batch limit (Thresholds batch_month_usd, #2033) nor, with the
// site's AI, past Anthropic's Console limit for the key they share (Thresholds console_month_usd, 109 USD standing; the site's AI
// keeps its $40), through StagingGate::hold(), and every failure counted and said on the ticket.
//   submit()  the PM (AuditClock::batch) or a person asks for a jobs file on main: checked, reserved, sent, "start" on the ticket
//   tick()    every minute (Scheduler 'batch_tick'): looks again with backoff (1, 2, 4… minutes, capped at 10, 3 hours); at the end,
//             the answers go to research/ai-results/<name>/ on main (DocsRepo) and a "result" lands on the ticket; a failure or a
//             timeout is an incident carrying the API's own error line, never a retry (0182 section 2.4). A reach or save failure while Claude holds the results
//             (29 days) is a back-off, never an end: past its window it alarms and opens an incident on the ticket and looks hourly (#604); every call reports through
//             ServiceHealth and the call log (ClaudeCalls, #605)
//   #2034 (decisions/0183 §4.6, Jason 2026-12-16: "stack prompt caching, model routing, effort tuning and context hygiene on the
//             batch discount"): a job's files go before its question as cached blocks; a prefix 3+ jobs share is cached an hour
//             and its group's first job goes alone, the rest following once it ends so they read the cache (followLead); a prefix
//             no other job shares carries no write premium; a job's kind picks the cheapest model and effort that does the work
// The key is AiClient::claudeKey(), which is empty on staging; nothing is ever shown of it. ai_batches is the ledger.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class BatchRun
{
    /** The month's batch limit when Thresholds can't be read (its batch_month_usd default; #2033): every read goes through capUsd(). */
    public const CAP_USD = 69.0;
    /** Anthropic's Console limit for the shared key when Thresholds can't be read (its console_month_usd default, Jason 2026-12-16; #2033): every read goes through consoleUsd(). */
    public const CONSOLE_USD = 109.0;
    /** The site's AI month when AiClient can't be read (ai_month_usd's default, decisions/0163 §7): kept for it out of the Console limit. */
    public const AI_KEEP_USD = 40.0;
    /** The Batch API's own usage-limit refusal (#2033): one hold until the reset it names, not an incident a try. */
    public const HOLD = 'batch_usage_hold';
    public const LIMIT_WORDS = 'You have reached your specified API usage limits';
    /** The share of the platform's AI cap a non-Critical fast draft leaves for the site's own features: past it, drafts go by batch (#628). */
    public const FAST_RESERVE = 0.10;        // the Batch API's month (decisions/0180's note, Jason 2026-12-03 ~20:15 UTC)
    public const TIMEOUT_MIN = 180;     // looks for three hours, then an incident
    public const BACKOFF_CAP_MIN = 10;
    public const LATE_BACKOFF_MIN = 60;  // past its window the looks slow to hourly: the answers stay at Anthropic 29 days
    public const TICK_BUDGET_S = 20;     // #1488: batch_tick shares Fast's 45 s kill timer (Dispatcher); no new look starts after this, what is left stays due for the next minute
    public static ?float $budget = null;   // tests only: a shorter budget
    /** A session's request to run a jobs file through this lane (Jason, 2026-12-18: the session key is refused by its organization's network
     *  policy, and AuditClock::batch() lost its caller when pm-run was switched off): releases/batch-requests.json on main, written by
     *  tools/batch/request.py. Each request is taken once, by its number and time (kept in app/storage, never synced). */
    public const REQUESTS_FILE = 'releases/batch-requests.json';
    public const REQUEST_MAX_AGE_H = 72;
    /** The old Work queue's agent calls (TaskCall's batch lane, TeamRunner's drafts) send nothing (Jason, 2026-12-18 ~23:10 UTC: "Stop old
     *  queue work going to batch"; ~21:35 UTC: agents work the Support queue only; 0184: the support queue is the only lane). Their caller
     *  Delays the ticket with this line; nothing is spent. Sessions' requests (fromGit) are unchanged. Undo: this to ''; the end-to-end chain test sets it '' to keep checking the old flows. */
    public static string $oldQueueOff = 'Not sent: the old Work queue\'s agent calls are stopped (Jason, 2026-12-18: agents work the Support queue only; decisions/0184). A Batch job goes through releases/batch-requests.json on its ticket.';   // an older request is not sent: drafts go stale
    /**
     * Why the Batch lane may not call Claude now, or null (Jason, 2026-12-18: "we still need batch to work"; 0183 §5: a trip pauses
     * only the offender). A person's pause of Anthropic stands, and so does any other system pause and an open ServiceHealth issue
     * (a refusal, a back-off). The site-AI month cap's trip (ops:cap:anthropic, ai_month_usd, "out of budget") is not this lane's:
     * Batch has its own month limit and the Console limit (capUsd, consoleUsd), checked at every send. Before, that trip held every
     * submit and every status look (30 batches left 'sent' from 07:15 UTC on 2026-12-18).
     */
    public static function laneOff(?PDO $pdo): ?string
    {
        require_once __DIR__ . '/Automation.php';
        $w = Automation::provider('claude');   // a person's pause, else the system's
        if ($w !== null && stripos($w, 'out of budget') === false) return $w;
        if (!is_file(__DIR__ . '/ServiceHealth.php')) return null;
        try {
            require_once __DIR__ . '/ServiceHealth.php';
            $p = $pdo ?? Database::connection();
            $h = ServiceHealth::allowed($p, 'api.anthropic.com', true);
            if ($h !== null && stripos($h, 'out of budget') === false) return $h;
            // allowed() answers the pause first: with the cap's trip in force, an open issue (a refusal, a back-off) is read here
            if ($h !== null && method_exists('ServiceHealth', 'open') && ($r = ServiceHealth::open($p, 'api.anthropic.com', 'site')) && ServiceHealth::holding($r)) return 'an open issue with Claude (' . (string) ($r['kind'] ?? 'held') . ')';
        } catch (Throwable $x) { return 'the lane check stopped (' . mb_substr($x->getMessage(), 0, 160) . '): nothing is sent until it reads again'; }   // held, said by the caller on its ticket
        return null;
    }

    public static ?string $seenFile = null; // tests only: where the taken requests are kept
    public const LOOK_TIMEOUT_S = 25;    // a status look; the answers' fetch keeps its longer limit
    public const KEEP_DAYS = 28;         // looks until then (Claude keeps results 29 days), then an incident: never a silent 'failed' before
    public const MIN_TRIES = 30;        // looks before late() may end a row: about 4 hours at the 10-minute cap
    public const API = 'https://api.anthropic.com/v1/messages/batches';
    public const SNIPPET = 600;
    public const BY = 'Batch (site)';
    /** dollars per million tokens (input, output): the Batch API's half of the list prices. */
    public const PRICE = ['claude-haiku-5-5' => [0.05, 0.25], 'claude-sonnet-5-5' => [1.00, 5.00], 'claude-opus-5-5' => [2.00, 10.00]];
    /**
     * A job's kind => [model, effort, max_tokens] (#2034; 0183 §1's Build row: the cheapest model that does the work). A job's own
     * model, effort or max_tokens wins; no kind keeps the defaults (Haiku 5.5, low, 2000).
     */
    /** Each answer gets the room its task needs to finish (Jason, 2026-12-19: "send the appropriate amount to complete a task or phase";
     *  #2301's draft was cut off at 12000 against an expected 5000). A job's ceiling is twice its expected size (expect_tokens), never
     *  under its own or its kind's max_tokens and never over the model's 128K; the estimate and the month's reserve use the expected size,
     *  and the answer settles at its real cost. A task bigger than one answer is split into phases at Planning (the run profile, move 20564). */
    public const MAX_OUT = 128000;
    public const HEADROOM = 2;
    public const KINDS = [
        'classify' => ['claude-haiku-5-5', 'low', 1000],    // a label, a yes or no, a lane: Haiku at low effort
        'check'    => ['claude-haiku-5-5', 'low', 2000],    // an ADR or FAQ check against cited text
        'review'   => ['claude-sonnet-5-5', 'low', 4000],   // reading code or words for faults
        'draft'    => ['claude-sonnet-5-5', 'low', 4000],   // a plan and code changes (TeamRunner::draftJob's model and limit)
        'hard'     => ['claude-opus-5-5', 'medium', 16000], // the rare job the others can't do
    ];
    /** The smallest prefix worth a cache marker: about 512 tokens, the least the current models cache (shorter is silently not cached). */
    public const MIN_CACHE_CHARS = 2048;
    /** Jobs sharing a prefix before it is cached an hour (2× write) and its group goes lead first: the 1-hour write pays from the third read on. */
    public const SHARE_1H = 3;

    /** Tests only (cli with TV_TEST): answers the API in place of the network, fn(method, url, json): [code, body]. */
    public static $fake = null;
    /** Tests only: where the answers go in place of GitHub, fn(path, text, message): ['ok' => bool]. */
    public static $save = null;

    /** Minutes to wait before looking again, after $tries looks: 1, 2, 4, 8, then 10 at most. */
    public static function backoff(int $tries): int
    {
        return (int) min(self::BACKOFF_CAP_MIN, 2 ** max(0, $tries));
    }

    /** The estimated cost of one request, on the high side (about 3.5 characters a token). */
    public static function estimate(string $model, int $chars, int $maxTokens): float
    {
        [$pi, $po] = self::PRICE[$model] ?? [2.00, 10.00];
        return ($chars / 3.5) / 1e6 * $pi + $maxTokens / 1e6 * $po;
    }

    /** What the answer's usage cost, at the batch price. */
    public static function cost(string $model, int $in, int $out, int $cacheRead = 0, int $cacheWrite = 0, int $cacheWrite1h = 0): float
    {
        [$pi, $po] = self::PRICE[$model] ?? [2.00, 10.00];
        // #1126 r4 (0183 §4.6): input_tokens is the uncached rest; cache reads at 0.05× (Opus 5.5, Sonnet 5.5) or 0.1×, writes 1.25×
        // (#2034: the 1-hour share of cache_creation_input_tokens, usage.cache_creation.ephemeral_1h_input_tokens, at 2×)
        $rx = in_array($model, ['claude-opus-5-5', 'claude-sonnet-5-5'], true) ? 0.05 : 0.1;
        $w1 = min(max(0, $cacheWrite1h), max(0, $cacheWrite));
        return $in / 1e6 * $pi + $cacheRead / 1e6 * $pi * $rx + ($cacheWrite - $w1) / 1e6 * $pi * 1.25 + $w1 / 1e6 * $pi * 2.0 + $out / 1e6 * $po;
    }

    /** The characters a request sends (its system and its first message, a string or text blocks): for estimates. */
    public static function chars(array $params): int
    {
        $n = 0;
        foreach (is_array($params['system'] ?? null) ? $params['system'] : [['text' => (string) ($params['system'] ?? '')]] as $b) $n += mb_strlen((string) ($b['text'] ?? ''));
        $c = $params['messages'][0]['content'] ?? '';
        foreach (is_array($c) ? $c : [['text' => (string) $c]] as $b) $n += mb_strlen((string) ($b['text'] ?? ''));
        return $n;
    }

    /** A batch's answers' cache share (#2034; 0183 §4.6 records it per call): input tokens read, written and uncached, the hit rate (% of input read from the cache) and the cost per answer. */
    public static function cacheShare(array $answers): array
    {
        $rd = 0; $wr = 0; $un = 0; $usd = 0.0; $n = 0;
        foreach ($answers as $a) {
            $rd += (int) ($a['cache_read_input_tokens'] ?? 0); $wr += (int) ($a['cache_creation_input_tokens'] ?? 0); $un += (int) ($a['in'] ?? 0);
            $usd += (float) ($a['usd'] ?? 0); $n++;
        }
        $all = $rd + $wr + $un;
        return ['input' => $all, 'read' => $rd, 'written' => $wr, 'uncached' => $un, 'hit_rate' => $all > 0 ? round(100 * $rd / $all, 1) : 0.0,
            'answers' => $n, 'per_answer_usd' => $n > 0 ? round($usd / $n, 4) : 0.0];
    }

    /**
     * The jobs file's lines as API requests: [[requests], [id => model], estimate usd] or [[], [], 0.0, why]. $read(path): ?string reads a file of the repo.
     * #2034 (0183 §4.6): a job's files go first, each its own block, its question last, so jobs that attach the same files share a prefix;
     * the system and the files each carry a cache marker only when another job of the batch shares them (a 1-hour one when SHARE_1H do and
     * the prefix is big enough to cache), so a prefix no one reads back pays no write premium. The system keeps its marker even alone: the
     * PM's draft batches send one job each with the same rules. A job's kind (KINDS) gives its model, effort and output limit; a file named
     * twice is sent once. $only: the ids to return (a lead's rest), its markers counted over the whole file so they match the lead's.
     */
    public static function build(string $jobsText, int $ticket, callable $read, ?array $only = null): array
    {
        $jobs = []; $count = []; $n = 0;
        foreach (preg_split('/\R/', $jobsText) as $line) {
            if (trim($line) === '') continue;
            $n++;
            $j = json_decode($line, true);
            if (!is_array($j) || !isset($j['id'], $j['prompt'])) return [[], [], 0.0, 'Line ' . $n . ' of the jobs file is not a job (id and prompt).'];
            if ((string) ($j['ticket'] ?? '') !== (string) $ticket) return [[], [], 0.0, 'Job ' . (string) $j['id'] . ' names ticket ' . (string) ($j['ticket'] ?? 'none') . ', not #' . $ticket . '. A batch runs on one ticket.'];
            $kind = (string) ($j['kind'] ?? '');
            if ($kind !== '' && !isset(self::KINDS[$kind])) return [[], [], 0.0, 'Job ' . (string) $j['id'] . ': unknown kind ' . $kind . ' (' . implode(', ', array_keys(self::KINDS)) . ').'];
            [$km, $ke, $kx] = $kind !== '' ? self::KINDS[$kind] : ['claude-haiku-5-5', 'low', 2000];
            $model = (string) ($j['model'] ?? $km);
            if (!isset(self::PRICE[$model])) return [[], [], 0.0, 'Job ' . (string) $j['id'] . ': unknown model ' . $model . '.'];
            $blocks = [];
            foreach (array_values(array_unique(array_map('strval', (array) ($j['files'] ?? [])))) as $f) {   // a file named twice is sent once
                $c = $read($f);
                if ($c === null) return [[], [], 0.0, 'Job ' . (string) $j['id'] . ': the file ' . $f . ' is not on main.'];
                $blocks[] = ['type' => 'text', 'text' => "<file path=\"" . $f . "\">\n" . $c . "\n</file>"];
            }
            $effort = (string) ($j['effort'] ?? $ke);
            $thinking = $j['thinking'] ?? ($model === 'claude-sonnet-5-5' && in_array($effort, ['low', 'medium', 'high'], true) ? ['type' => 'between_tools'] : null);
            $system = (string) ($j['system'] ?? '');
            // what makes two jobs' prefixes the same: the model, the effort and thinking (a change of either is a new cache), then the system, then the files
            $sk = md5(json_encode([$model, $effort, $thinking, $system]));
            $fk = $blocks ? md5($sk . json_encode($blocks)) : '';
            $count[$sk] = ($count[$sk] ?? 0) + 1; if ($fk !== '') $count[$fk] = ($count[$fk] ?? 0) + 1;
            $floor = (int) ($j['max_tokens'] ?? $kx); $expect = (int) ($j['expect_tokens'] ?? 0);
            $jobs[] = [$j, $model, $effort, $thinking, $system, $blocks, $sk, $fk, min(self::MAX_OUT, max($floor, $expect * self::HEADROOM)), $expect > 0 ? min(self::MAX_OUT, $expect) : $floor];   // [.., ceiling, expected size]
        }
        if (!$jobs) return [[], [], 0.0, 'The jobs file has no jobs.'];
        $mark = function (int $share, int $chars, bool $alone = false): ?array {
            if ($share < 2 && !$alone) return null;                            // nothing else reads it back: no write premium
            return $share >= self::SHARE_1H && $chars >= self::MIN_CACHE_CHARS ? ['type' => 'ephemeral', 'ttl' => '1h'] : ['type' => 'ephemeral'];
        };
        $reqs = []; $models = []; $est = 0.0;
        foreach ($jobs as [$j, $model, $effort, $thinking, $system, $blocks, $sk, $fk, $max, $expect]) {
            if ($only !== null && !in_array((string) $j['id'], $only, true)) continue;
            $content = (string) $j['prompt'];
            if ($blocks) {
                $fchars = mb_strlen($system); foreach ($blocks as $b) $fchars += mb_strlen($b['text']);
                if (($m = $mark($count[$fk], $fchars)) !== null) $blocks[count($blocks) - 1]['cache_control'] = $m;
                $content = array_merge($blocks, [['type' => 'text', 'text' => (string) $j['prompt']]]);   // the question last: the part no two jobs share
            }
            $params = ['model' => $model, 'max_tokens' => $max, 'messages' => [['role' => 'user', 'content' => $content]]];
            // #1126 r4 (0183 §4.6): the jobs' shared system prompt is the fixed prefix, cached at its end so the batch's other requests read it
            if ($system !== '') $params['system'] = [['type' => 'text', 'text' => $system, 'cache_control' => $mark($count[$sk], mb_strlen($system), true)]];
            $params['output_config'] = ['effort' => $effort];   // thinking is capped so the output limit goes to the answer (waves 1 and 2)
            if ($thinking !== null) $params['thinking'] = $thinking;
            $reqs[] = ['custom_id' => (string) $j['id'], 'params' => $params];
            $models[(string) $j['id']] = $model;
            $est += self::estimate($model, self::chars($params), $expect);
        }
        if (!$reqs) return [[], [], 0.0, 'None of the jobs asked for is in the file.'];
        return [$reqs, $models, $est];
    }

    /** A request's deepest prefix cached an hour (a 1-hour marker on its files, else on its system), as a key; '' when it has none. */
    public static function prefixKeys(array $params): string
    {
        $c = $params['messages'][0]['content'] ?? '';
        $head = ['model' => $params['model'] ?? '', 'output_config' => $params['output_config'] ?? null, 'thinking' => $params['thinking'] ?? null, 'system' => $params['system'] ?? null];
        if (is_array($c)) {
            for ($i = count($c) - 1; $i >= 0; $i--) if (($c[$i]['cache_control']['ttl'] ?? '') === '1h') return md5(json_encode($head + ['files' => array_slice($c, 0, $i + 1)]));
        }
        foreach ((array) ($params['system'] ?? []) as $b) if (is_array($b) && ($b['cache_control']['ttl'] ?? '') === '1h') return md5(json_encode($head));
        return '';
    }

    /**
     * A fan-out waits for the first response so the rest read the cache (0183 §4.6; #2034): requests sharing a 1-hour prefix send their
     * group's first now and the rest once it has ended (followLead); requests that share nothing go now. [[requests now], [ids later]].
     */
    public static function split(array $reqs): array
    {
        $seen = []; $now = []; $later = [];
        foreach ($reqs as $r) {
            $k = self::prefixKeys((array) $r['params']);
            if ($k !== '' && isset($seen[$k])) { $later[] = (string) $r['custom_id']; continue; }
            if ($k !== '') $seen[$k] = true;
            $now[] = $r;
        }
        return [$now, $later];
    }

    /** The month's batch limit in USD: Thresholds batch_month_usd (#2033, the CFO's Tier 4, move 15172: at most the Console limit; was the $50 of 0180's note). Never throws. */
    public static function capUsd(PDO $pdo): float
    {
        if (is_file(__DIR__ . '/Thresholds.php')) try { require_once __DIR__ . '/Thresholds.php'; $v = Thresholds::get($pdo, 'batch_month_usd'); if ($v !== null) return (float) $v; }
        catch (Throwable $x) { error_log('batch cap: ' . $x->getMessage()); }
        return self::CAP_USD;
    }

    /** Anthropic's Console limit a month for the key the site's AI and batches share: Thresholds console_month_usd (Jason 2026-12-16: 109 USD, standing until a new Console reading; #2033). Never throws. */
    public static function consoleUsd(PDO $pdo): float
    {
        if (is_file(__DIR__ . '/Thresholds.php')) try { require_once __DIR__ . '/Thresholds.php'; $v = Thresholds::get($pdo, 'console_month_usd'); if ($v !== null) return (float) $v; }
        catch (Throwable $x) { error_log('batch console: ' . $x->getMessage()); }
        return self::CONSOLE_USD;
    }

    /** What the site's AI keeps of the Console limit this month: its spend, or its cap (ai_month_usd) while less is spent, so batches never starve it (#2033, move 15172). Never throws. */
    public static function aiKeptUsd(PDO $pdo): float
    {
        try { require_once __DIR__ . '/AiClient.php'; return max((float) AiClient::monthUsd($pdo), (float) AiClient::capUsd()); }
        catch (Throwable $x) { error_log('batch ai kept: ' . $x->getMessage()); }
        return self::AI_KEEP_USD;
    }

    /** The most batches may cost this month: the batch limit, or what the Console limit leaves after the site's AI, whichever is less (never below 0). */
    public static function limitUsd(PDO $pdo): float
    {
        return max(0.0, min(self::capUsd($pdo), self::consoleUsd($pdo) - self::aiKeptUsd($pdo)));
    }

    /** Pure: the reset an API usage-limit refusal names ("You will regain access on 2027-01-01 at 00:00 UTC"), as unix; else the first of next month, 00:00 UTC; null when it isn't that refusal. */
    public static function limitReset(string $line, ?int $now = null): ?int
    {
        if (stripos($line, self::LIMIT_WORDS) === false) return null;
        $now = $now ?? time();
        if (preg_match('/regain access on (\d{4}-\d{2}-\d{2})(?:\s+at\s+(\d{1,2}:\d{2}))?/i', $line, $m)) {
            $t = strtotime($m[1] . ' ' . ($m[2] ?? '00:00') . ' UTC');
            if ($t !== false && $t > $now) return $t;
        }
        return (int) gmmktime(0, 0, 0, (int) gmdate('n', $now) + 1, 1, (int) gmdate('Y', $now));
    }

    /** Sets the one batch hold until $until (a later one already set stands). True when it is new (the one incident is recorded then). */
    public static function hold(PDO $pdo, int $until, string $line): bool
    {
        $h = self::held($pdo); $new = $h === null;
        if ($h !== null && (int) $h['until'] > $until) $until = (int) $h['until'];
        if (is_file(__DIR__ . '/SearchIndex.php')) try { require_once __DIR__ . '/SearchIndex.php'; SearchIndex::setState($pdo, self::HOLD, json_encode(['until' => $until, 'why' => mb_substr($line, 0, 200), 'at' => gmdate('Y-m-d H:i'), 'cap' => self::capUsd($pdo), 'console' => self::consoleUsd($pdo)])); }
        catch (Throwable $x) { error_log('batch hold: ' . $x->getMessage()); }
        return $new;
    }

    /** The batch hold in force: ['until', 'why', 'at', 'cap', 'console'], or null once its moment has passed, or the month's limit (batch_month_usd) or the Console limit (console_month_usd) was changed since (its way back). Never throws. */
    public static function held(PDO $pdo): ?array
    {
        if (!is_file(__DIR__ . '/SearchIndex.php')) return null;
        try { require_once __DIR__ . '/SearchIndex.php'; $h = json_decode((string) SearchIndex::state($pdo, self::HOLD), true); } catch (Throwable $x) { return null; }
        if (!is_array($h) || (int) ($h['until'] ?? 0) <= time()) return null;
        if (isset($h['cap']) && abs((float) $h['cap'] - self::capUsd($pdo)) > 0.001) return null;
        if (isset($h['console']) && abs((float) $h['console'] - self::consoleUsd($pdo)) > 0.001) return null;
        return $h;
    }

    /** The line a held submit returns: '' when no hold is in force. */
    public static function holdLine(PDO $pdo): string
    {
        $h = self::held($pdo);
        return $h === null ? '' : 'Not sent: the Batch API refused at ' . $h['at'] . ' UTC with its usage limit ("' . $h['why'] . '"); batches wait until ' . gmdate('Y-m-d H:i', (int) $h['until']) . ' UTC, the reset it named. Raising the Console limit and recording it in Thresholds console_month_usd (or changing batch_month_usd) lifts this hold.';
    }

    /**
     * This month's batch spend in micro-dollars (UTC, as created_at is): the settled cost, or the reserve while it is still out. Every row
     * counts, since a request the API refused is booked at 0 and one that may have been charged (a timeout, a batch we stopped looking at)
     * keeps its reserve, so nothing possibly charged drops out of the cap (CFO Tier 4, #286, items 1 and 7).
     */
    public static function monthMicros(PDO $pdo): int
    {
        return (int) $pdo->query("SELECT COALESCE(SUM(COALESCE(cost_micros, est_micros)), 0) FROM " . Database::t('ai_batches') . " WHERE created_at >= '" . gmdate('Y-m-01') . "'")->fetchColumn();
    }

    /**
     * One call to the Batch API, reported like every Claude call (decisions/0164 §6.1, Jason 2026-12-09, #604): ServiceHealth is asked first
     * (a held host is not called: code -2), and told after (a failure opens or feeds its issue, an answer closes a back-off); each call is
     * one row in the call log. [code, body]; code < 0: nothing was sent (no key, held on staging, held by ServiceHealth).
     */
    private static function http(string $method, string $url, ?array $json = null, string $what = 'look', int $timeout = 120): array
    {
        [$code, $body] = self::raw($method, $url, $json, $timeout);
        if (is_file(__DIR__ . '/ClaudeCalls.php')) {
            try {
                require_once __DIR__ . '/ClaudeCalls.php';
                $err = $code === 0 && preg_match('/^Couldn\'t reach Claude \((.*)\)\.$/s', $body, $m) ? $m[1] : '';
                ClaudeCalls::after('batch', 'batch', $url, $code, $code === 0 ? false : mb_substr($body, 0, 1000), $err, [], '', 'batch ' . $what . ($code < 0 ? ': ' . mb_substr($body, 0, 150) : ''));
            } catch (Throwable $x) { error_log('batch report: ' . $x->getMessage()); }
        }
        return [$code, $body];
    }

    private static function raw(string $method, string $url, ?array $json = null, int $timeout = 120): array
    {
        require_once __DIR__ . '/AiClient.php';
        $key = AiClient::claudeKey();
        if ($key === '') return [-1, 'Claude isn\'t connected (ANTHROPIC_API_KEY in .env).'];   // -1: refused before any request was made
        require_once __DIR__ . '/StagingGate.php';
        if (($w = StagingGate::hold($url, 'Claude batch ' . $method, 'batch')) !== null) return [-1, $w];
        if (is_file(__DIR__ . '/ServiceHealth.php')) {   // a host ServiceHealth holds (a back-off, a refusal) is not called: the batch waits, and keeps its results at Anthropic
            try { require_once __DIR__ . '/ServiceHealth.php'; if (($w = self::laneOff(Database::connection())) !== null) return [-2, 'Claude is held: ' . $w]; }
            catch (Throwable $x) { error_log('batch allowed: ' . $x->getMessage()); }
        }
        if (self::$fake !== null && PHP_SAPI === 'cli' && getenv('TV_TEST')) return (self::$fake)($method, $url, $json);   // tests only, after the same guards
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => ['content-type: application/json', 'x-api-key: ' . $key, 'anthropic-version: 2023-06-01']]
            + ($json !== null ? [CURLOPT_POSTFIELDS => json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)] : []));
        $res = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
        return [$code, $res === false ? 'Couldn\'t reach Claude (' . $err . ').' : (string) $res];
    }

    /** The API's own error line (never the key), as the incident carries it. */
    public static function errorLine(int $code, string $body): string
    {
        $j = json_decode($body, true);
        $m = is_array($j) ? (string) ($j['error']['message'] ?? '') : '';
        if ($m === '') $m = $code <= 0 ? $body : 'HTTP ' . $code;
        return mb_substr(trim(preg_replace('/\s+/', ' ', $m)), 0, 300);
    }

    private static function incident(PDO $pdo, int $ticket, string $what, string $evidence = ''): void
    {
        try {
            require_once __DIR__ . '/QueueDispatch.php';
            QueueDispatch::incident($pdo, $ticket, '0182', self::BY, $what, $evidence !== '' ? $evidence : 'the batch ledger (ai_batches)', 'recorded for the Project Manager; the site retries nothing (0182 section 2.4)', self::BY, 'batch');
        } catch (Throwable $x) { error_log('batch incident: ' . $x->getMessage()); }
    }

    private static function note(PDO $pdo, int $ticket, string $kind, string $body): void
    {
        try { require_once __DIR__ . '/QueueDispatch.php'; QueueDispatch::record($pdo, $ticket, self::BY, $kind, $body, 'batch'); }
        catch (Throwable $x) { error_log('batch record: ' . $x->getMessage()); }
    }

    /** Sends a jobs file on main as one batch, on its ticket. '' when sent, else why not (said on the ticket too when it cost a try). */
    public static function submit(PDO $pdo, string $jobsPath, int $ticket, float $maxUsd, string $by = 'pm'): string
    {
        require_once __DIR__ . '/AuditClock.php';
        [$p, $why] = AuditClock::batchPayload($jobsPath, $ticket, $maxUsd, $by);
        if ($why !== '') return $why;
        require_once __DIR__ . '/Automation.php';
        if (($w = self::laneOff(null)) !== null) return $w;   // paused by a person: nothing is sent
        require_once __DIR__ . '/StagingGate.php';
        if (($w = StagingGate::hold(self::API, 'Claude batch submit', 'ticket ' . $ticket)) !== null) return $w;
        require_once __DIR__ . '/DocsRepo.php';
        $text = DocsRepo::now($jobsPath);
        if ($text === null) return 'The jobs file ' . $jobsPath . ' is not on main.';
        return self::send($pdo, $jobsPath, $text, $ticket, $maxUsd, $by);
    }

    /** The PM's own draft request (decisions/0182): one job built by the site from the ticket, sent through the same cap, duplicate check and records as submit(). '' when sent, else why not. */
    public static function submitDraft(PDO $pdo, int $ticket, array $job, float $maxUsd, string $by = 'pm', string $tag = ''): string
    {
        if (self::$oldQueueOff !== '') return self::$oldQueueOff;
        require_once __DIR__ . '/Automation.php';
        if (($w = self::laneOff(null)) !== null) return $w;
        require_once __DIR__ . '/StagingGate.php';
        if (($w = StagingGate::hold(self::API, 'Claude batch draft', 'ticket ' . $ticket)) !== null) return $w;
        return self::send($pdo, 'site:draft-' . $ticket . ($tag !== '' ? '-' . $tag : ''), json_encode($job, JSON_UNESCAPED_UNICODE), $ticket, $maxUsd, $by);   // a redraft's tag keeps its answers beside the first's (#604)
    }

    /** #2032: a task call's batch is named for its call: its answer is the call's, applied by TaskCall::onBatchAnswer, never a draft to apply. */
    public const TASK = 'site:task-';

    /**
     * #2032 (Jason, 2026-12-16; decisions/0183 note 8): a task call that needs no session (UsageMeter::BATCH_KINDS) sent as one batch while
     * Claude's subscription is held, on the API credit: the same cap, hold, balance floor, duplicate check and records as submitDraft. A
     * host ServiceHealth holds is said here and sends nothing, so a wait never becomes an incident a try. '' when sent, else why not.
     */
    public static function submitTask(PDO $pdo, int $ticket, string $call, array $job, float $maxUsd, string $by = 'pm'): string
    {
        if (self::$oldQueueOff !== '') return self::$oldQueueOff;
        require_once __DIR__ . '/Automation.php';
        if (($w = self::laneOff(null)) !== null) return $w;
        require_once __DIR__ . '/StagingGate.php';
        if (($w = StagingGate::hold(self::API, 'Claude batch task call', 'ticket ' . $ticket)) !== null) return $w;
        require_once __DIR__ . '/AiClient.php';
        if (AiClient::claudeKey() === '') return 'Not sent: Claude isn\'t connected (ANTHROPIC_API_KEY in .env).';
        if (is_file(__DIR__ . '/ServiceHealth.php')) {
            try { require_once __DIR__ . '/ServiceHealth.php'; if (($w = self::laneOff($pdo)) !== null) return 'Not sent: Claude is held: ' . $w; }
            catch (Throwable $x) { error_log('batch task allowed: ' . $x->getMessage()); }
        }
        return self::send($pdo, self::TASK . $call, json_encode($job, JSON_UNESCAPED_UNICODE), $ticket, $maxUsd, $by);
    }

    /** Jason, 2026-12-19: a support-queue task while the Claude plan is out (SupportRun::toBatch), named for its call; its answer is applied by SupportRun::onBatchAnswer. */
    public const STASK = 'site:stask-';

    /** The support queue's task as one batch on the API credit: the same lane checks, month cap and records as every batch (send). '' when sent, else why not. */
    /** Jason, 2026-12-23: a support build task by the site's own builder (SupportRun::toBuildJob): one release job (id rel-st…), its answer sent by ReleaseJob. */
    public static function submitBuildJob(PDO $pdo, int $ticket, string $call, array $job, float $maxUsd): string
    {
        require_once __DIR__ . '/Automation.php';
        if (($w = self::laneOff(null)) !== null) return $w;
        require_once __DIR__ . '/AiClient.php';
        if (AiClient::claudeKey() === '') return 'Not sent: Claude isn\'t connected (ANTHROPIC_API_KEY in .env).';
        return self::send($pdo, 'site:build-' . $call, json_encode($job, JSON_UNESCAPED_UNICODE), $ticket, $maxUsd, 'support queue');
    }

    public static function submitSupportTask(PDO $pdo, int $ticket, string $call, array $job, float $maxUsd): string
    {
        require_once __DIR__ . '/Automation.php';
        if (($w = self::laneOff(null)) !== null) return $w;
        require_once __DIR__ . '/AiClient.php';
        if (AiClient::claudeKey() === '') return 'Not sent: Claude isn\'t connected (ANTHROPIC_API_KEY in .env).';
        return self::send($pdo, self::STASK . $call, json_encode($job, JSON_UNESCAPED_UNICODE), $ticket, $maxUsd, 'support queue');
    }

    /**
     * The fast lane (#628 item 4; Jason 2026-12-09 22:40 UTC: "regular API for fast quick work, otherwise batch it"): a ticket's draft goes on the regular Messages API at
     * once, not a batch (a Critical one, DraftCheck::critical, may use the whole AI cap; others leave $reserve of it): the same job, prompt and answer format (build()), one call through AiClient (allow('pm_draft'): Claude on, not
     * paused, the platform's $40 AI cap and the feature's own switch and daily runs; logged in ai_call_log, its cost in ai_jobs). Its
     * answer is saved where a batch's goes (research/ai-results/site-draft-<n>/), the ticket gets the same "Batch … ended" result, and
     * DraftCheck checks it at once; review first and the apply gate are unchanged. A ledger row in ai_batches (status done, $0 against the
     * month's batch limit, its cost being the AI cap's) keeps one draft at a time and the redraft count. $ctx: what collect() kept, recorded
     * before the check. '' when drafted; "Not sent fast: …" when nothing was called (the caller sends the batch instead); else why it failed.
     */
    public static function fastDraft(PDO $pdo, int $ticket, array $job, array $ctx, float $maxUsd, string $by, string $tag, string $why, float $reserve = 0.0): string
    {
        require_once __DIR__ . '/AiClient.php'; require_once __DIR__ . '/DocsRepo.php';
        $name = 'site:draft-' . $ticket . ($tag !== '' ? '-' . $tag : '');
        [$reqs, , , $bwhy] = self::build(json_encode($job, JSON_UNESCAPED_UNICODE), $ticket, fn ($f) => DocsRepo::now($f)) + [3 => ''];
        if (!$reqs) return 'Not sent fast: ' . $bwhy;
        $params = $reqs[0]['params']; $model = (string) $params['model'];
        $chars = self::chars($params);   // #1126 r4: the system as cached blocks; #2034: the files as blocks before the question
        $est = AiClient::estimate($model, (int) ceil($chars / 3.5), (int) $params['max_tokens'], 0);   // the list price: no batch half
        if ($est > $maxUsd) return sprintf('Not sent fast: the estimate $%.2f is over the limit $%.2f.', $est, $maxUsd);
        [$ok, $no] = AiClient::allow($pdo, 'pm_draft');
        if (!$ok) return 'Not sent fast: ' . $no;
        $month = AiClient::monthUsd($pdo); $cap = AiClient::capUsd();
        if ($month + $est > $cap * (1 - $reserve)) return sprintf('Not sent fast: the month\'s AI cap is $%.2f%s, $%.2f is spent and this needs about $%.2f.', $cap, $reserve > 0 ? ' (' . round($reserve * 100) . '% of it kept for the site\'s own features)' : '', $month, $est);
        $lock = (int) $pdo->query("SELECT GET_LOCK('tv-batch-cap', 10)")->fetchColumn();
        if ($lock !== 1) return 'Not sent fast: another draft is being sent right now.';
        $bid = 'fast-' . $ticket . '-' . gmdate('ymdHis');
        try {
            $open = $pdo->prepare('SELECT batch_id FROM ' . Database::t('ai_batches') . " WHERE ticket = ? AND jobs_path = ? AND (status IN ('sending', 'sent') OR created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE)) ORDER BY id DESC LIMIT 1");
            $open->execute([$ticket, $name]);
            if ($open->fetch(PDO::FETCH_ASSOC) !== false) return 'That draft is already out for #' . $ticket . ': one at a time.';
            $pdo->prepare('INSERT INTO ' . Database::t('ai_batches') . " (ticket, name, jobs_path, jobs, batch_id, status, est_micros, max_micros, by_who, tries, next_at, created_at) VALUES (?, ?, ?, ?, ?, 'sending', 0, ?, ?, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())")
                ->execute([$ticket, mb_substr($name, 0, 120), $name, json_encode([(string) $reqs[0]['custom_id'] => $model]), $bid, (int) round($maxUsd * 1e6), mb_substr($by . ' (fast lane)', 0, 80)]);
            $row = (int) $pdo->lastInsertId();
        } finally { $pdo->query("SELECT RELEASE_LOCK('tv-batch-cap')"); }
        require_once __DIR__ . '/DraftCheck.php'; DraftCheck::keepContext($pdo, $ticket, $ctx);
        self::note($pdo, $ticket, 'start', sprintf('Fast draft %s sent by the site (%s): the regular Messages API, not a batch, estimated $%.2f, counted in the platform\'s AI cap ($%.2f of $%.0f spent this month), asked by %s.', $bid, $why, $est, $month, $cap, $by));
        $fail = function (string $line, int $micros = 0) use ($pdo, $row, $ticket, $bid): string {
            $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'failed', cost_micros = 0, error = ?, done_at = UTC_TIMESTAMP() WHERE id = ?")->execute([mb_substr($line, 0, 500), $row]);
            self::incident($pdo, $ticket, 'fast draft ' . $bid . ': ' . $line . ($micros > 0 ? sprintf(' (it cost $%.4f, in the AI cap)', $micros / 1e6) : ''), 'the AI call log (ai_call_log) and ai_jobs (pm_draft)');
            return 'Claude said: ' . $line;
        };
        try { $a = AiClient::claudeMessage($pdo, 'pm_draft', $params, $ticket); }
        catch (Throwable $x) { return $fail($x->getMessage()); }
        $usd = $a['micros'] / 1e6; $cid = (string) $reqs[0]['custom_id'];
        if (trim($a['text']) === '') return $fail('the answer has no text (' . ($a['stop'] ?: 'no stop reason') . ')', $a['micros']);
        $dir = 'research/ai-results/' . preg_replace('/[^A-Za-z0-9._-]/', '-', $name) . '/'; $safe = preg_replace('/[^A-Za-z0-9._-]/', '-', $cid);
        $paths = [$dir . $safe . '.md' => $a['text'] . "\n", $dir . 'cost.json' => json_encode(['batch' => $bid, 'lane' => 'fast (Messages API, the AI cap)', 'usd' => round($usd, 4), 'at' => gmdate('Y-m-d\TH:i\Z'),
            'answers' => [['id' => $cid, 'model' => $a['model'], 'stop_reason' => $a['stop'], 'in' => $a['in'], 'out' => $a['out'], 'usd' => round($usd, 4)]], 'blank' => []], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"];
        foreach ($paths as $path => $text) {
            $save = self::$save !== null && PHP_SAPI === 'cli' && getenv('TV_TEST') ? (self::$save)($path, $text, 'Fast draft ' . $bid . ': ticket #' . $ticket) : DocsRepo::saveAnswer($path, $text, 'Fast draft ' . $bid . ': ticket #' . $ticket . ' answer');
            if (empty($save['ok'])) return $fail('the answer could not be saved to main: ' . (string) ($save['error'] ?? 'unknown'), $a['micros']);
        }
        $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'done', cost_micros = 0, error = '', done_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$row]);   // $0 against the month's batch limit: its cost is the AI cap's (ai_jobs)
        self::note($pdo, $ticket, 'result', sprintf("Batch %s ended. Cost for this ticket's jobs: \$%.4f. BLANK: 0.\nOutput: %s.\n[%s] %s\nThe fast lane: the regular Messages API, counted in the platform's AI cap, not the month's batch limit.",
            $bid, $usd, implode(', ', array_keys($paths)), $cid, mb_substr(trim($a['text']), 0, self::SNIPPET)));
        if (preg_match('/^draft-' . $ticket . '$/', $cid)) { try { DraftCheck::onAnswer($pdo, $ticket, $a['text']); } catch (Throwable $x) { error_log('draft check #' . $ticket . ': ' . $x->getMessage()); } }   // checked at once, as a batch's answer
        return '';
    }

    private static function send(PDO $pdo, string $jobsPath, string $text, int $ticket, float $maxUsd, string $by, ?array $only = null): string
    {
        if (($w = self::holdLine($pdo)) !== '') return $w;   // #2033: one hold on the API's usage-limit refusal, no incident a try
        // #1126 r3 (decisions/0183 §4.3): the real API balance's floor is never spent (ApiBalance): nothing is sent or reserved at it
        try { require_once __DIR__ . '/ApiBalance.php'; if (($w = ApiBalance::stopWhy($pdo)) !== '') return 'Not sent: ' . substr($w, strlen('paused: ')) . '.'; } catch (Throwable $x) { error_log('api balance: ' . $x->getMessage()); }
        require_once __DIR__ . '/DocsRepo.php';
        [$reqs, $models, $est, $bwhy] = self::build($text, $ticket, fn ($f) => DocsRepo::now($f), $only) + [3 => ''];
        if (!$reqs) return $bwhy;
        // #2034 (0183 §4.6): a group sharing a 1-hour prefix sends its first job now and the rest once it ends (followLead), so they read the cache.
        // The whole file's estimate is checked and reserved now; the rest is checked again when it goes. A '#rest' send never splits again.
        $base = (string) preg_replace('/#(lead|led|rest)$/', '', $jobsPath); $later = [];
        if ($jobsPath === $base) { [$reqs, $later] = self::split($reqs); if ($later) { $models = array_intersect_key($models, array_flip(array_column($reqs, 'custom_id'))); $jobsPath = $base . '#lead'; } }
        if ($est > $maxUsd) return sprintf('The estimate $%.2f is over the limit $%.2f. Split the jobs or ask for more with a reason.', $est, $maxUsd);
        // one at a time: the cap check, the duplicate check and the reserve are one step (CFO Tier 4, items 3 and 4)
        $lock = (int) $pdo->query("SELECT GET_LOCK('tv-batch-cap', 10)")->fetchColumn();
        if ($lock !== 1) return 'Another batch is being sent right now; ask again in a minute.';
        try {
            if (str_ends_with($jobsPath, '#rest')) {   // the rest of a lead batch: only another rest still out stops it (its lead ended moments ago)
                $open = $pdo->prepare('SELECT batch_id, status FROM ' . Database::t('ai_batches') . " WHERE ticket = ? AND jobs_path = ? AND status IN ('sending', 'sent') ORDER BY id DESC LIMIT 1");
                $open->execute([$ticket, $jobsPath]);
            } else {   // the file, its lead or its rest out: one batch at a time per file
                $open = $pdo->prepare('SELECT batch_id, status FROM ' . Database::t('ai_batches') . " WHERE ticket = ? AND jobs_path IN (?, ?, ?, ?) AND (status IN ('sending', 'sent') OR created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE)) ORDER BY id DESC LIMIT 1");
                $open->execute([$ticket, $base, $base . '#lead', $base . '#led', $base . '#rest']);
            }
            if (($o = $open->fetch(PDO::FETCH_ASSOC)) !== false) return 'That jobs file is already out for #' . $ticket . ' (' . ((string) ($o['batch_id'] ?? '') !== '' ? 'batch ' . $o['batch_id'] : 'being sent') . '): one batch at a time per file.';
            $month = self::monthMicros($pdo) / 1e6;
            $cap = self::capUsd($pdo);
            if ($month + $est > $cap) return sprintf('This month\'s batch limit is $%.2f: $%.2f is spent or reserved and this one needs about $%.2f.', $cap, $month, $est);
            // #2033 (the CFO's Tier 4, move 15172): batches and the site's AI share one key under Anthropic's Console limit; the AI keeps its month
            $con = self::consoleUsd($pdo); $ai = self::aiKeptUsd($pdo);
            if ($month + $ai + $est > $con) return sprintf('Anthropic\'s Console limit is $%.2f a month for the site\'s AI and batches together: batches have $%.2f spent or reserved, the site\'s AI keeps $%.2f (its spend or its month\'s cap, whichever is more) and this one needs about $%.2f.', $con, $month, $ai, $est);
            $name = preg_replace('/\.jsonl$/', '', basename($base)) . ($later ? '-lead' : '');   // a lead's answers in <name>-lead/, the rest's in <name>/
            $pdo->prepare('INSERT INTO ' . Database::t('ai_batches') . " (ticket, name, jobs_path, jobs, status, est_micros, max_micros, by_who, tries, next_at, created_at) VALUES (?, ?, ?, ?, 'sending', ?, ?, ?, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())")
                ->execute([$ticket, mb_substr($name, 0, 120), mb_substr($jobsPath, 0, 255), json_encode($models), (int) round($est * 1e6), (int) round($maxUsd * 1e6), mb_substr($by, 0, 80)]);
            $id = (int) $pdo->lastInsertId();
        } finally { $pdo->query("SELECT RELEASE_LOCK('tv-batch-cap')"); }
        [$code, $body] = self::http('POST', self::API, ['requests' => $reqs], 'submit');
        $j = json_decode($body, true);
        if ($code !== 200 || !is_array($j) || empty($j['id'])) {
            $line = self::errorLine($code, $body);
            // only the API's own refusal (a 4xx) proves nothing was sent: that books $0. A timeout, no answer or a 5xx may have made the batch, so its reserve stays counted (item 2).
            $refused = ($code >= 400 && $code < 500) || $code < 0;   // < 0: stopped before any request was made (no key, held on staging, held by ServiceHealth)
            $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'failed', cost_micros = " . ($refused ? '0' : 'est_micros') . ", error = ?, done_at = UTC_TIMESTAMP() WHERE id = ?")->execute([mb_substr($line, 0, 500), $id]);
            if ($refused && ($until = self::limitReset($line)) !== null) {   // #2033: the usage limit: one hold, one incident, not one a try
                if (self::hold($pdo, $until, $line)) self::incident($pdo, $ticket, 'the Batch API\'s usage limit refused the submit (nothing was sent); batches are held until ' . gmdate('Y-m-d H:i', $until) . ' UTC, the reset it named · ' . $line);
                return self::holdLine($pdo) ?: 'Claude said: ' . $line;
            }
            self::incident($pdo, $ticket, $refused ? 'the submit stopped: nothing was sent · ' . $line : 'the submit got no clear answer, so the batch may exist and its reserve stays counted · ' . $line);
            return 'Claude said: ' . $line;
        }
        $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'sent', batch_id = ?, next_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) WHERE id = ?")->execute([(string) $j['id'], $id]);
        self::note($pdo, $ticket, 'start', sprintf('Batch %s submitted by the site: %d job(s) from %s, estimated $%.2f (limit $%.2f; the month\'s batch spend so far $%.2f of $%.0f, within the Console\'s $%.0f shared with the site\'s AI), asked by %s.',
            (string) $j['id'], count($reqs), $jobsPath, $est, $maxUsd, $month, $cap, $con, $by)
            . ($later ? sprintf(' The first job of each shared prefix goes first; the other %d follow when it ends, reading the cache (0183 §4.6).', count($later)) : ''));
        return '';
    }

    /**
     * A lead batch has ended (#2034; 0183 §4.6): the rest of its file goes now, while the hour's cache holds, within what the file was
     * allowed less what the lead cost. Once only: the row's path turns '#led' first. A rest that can't go is an incident on the ticket. '' when not due.
     */
    public static function followLead(PDO $pdo, array $r): string
    {
        $id = (int) $r['id']; $ticket = (int) $r['ticket']; $lead = (string) $r['jobs_path'];
        if (!str_ends_with($lead, '#lead')) return '';
        $base = substr($lead, 0, -5);
        $claim = $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET jobs_path = ? WHERE id = ? AND jobs_path = ? AND status IN ('done', 'failed') AND batch_id <> ''");   // a lead Claude never took: nothing follows
        $claim->execute([$base . '#led', $id, $lead]);
        if ($claim->rowCount() !== 1) return '';
        $row = $pdo->prepare('SELECT * FROM ' . Database::t('ai_batches') . ' WHERE id = ?'); $row->execute([$id]);
        $r = $row->fetch(PDO::FETCH_ASSOC) ?: $r;
        $sent = json_decode((string) ($r['jobs'] ?? ''), true) ?: [];
        require_once __DIR__ . '/DocsRepo.php';
        $text = DocsRepo::now($base);
        $rest = [];
        foreach (preg_split('/\R/', (string) $text) as $line) { $j = json_decode($line, true); if (is_array($j) && isset($j['id']) && !isset($sent[(string) $j['id']])) $rest[] = (string) $j['id']; }
        $why = $text === null ? 'the jobs file ' . $base . ' is no longer on main' : ($rest ? '' : 'none');
        if ($why === 'none') return '';
        $left = max(0.01, ((int) ($r['max_micros'] ?? 0) - (int) ($r['cost_micros'] ?? 0)) / 1e6);
        if ($why === '') $why = self::send($pdo, $base . '#rest', (string) $text, $ticket, $left, (string) ($r['by_who'] ?? 'pm'), $rest);
        if ($why === '') return '#' . $ticket . ' the rest of ' . $base . ' (' . count($rest) . ' job(s)) sent after its lead ' . (string) $r['batch_id'] . '.';
        self::incident($pdo, $ticket, 'the rest of ' . $base . ' (' . count($rest) . ' job(s)) was not sent after its lead batch ' . (string) $r['batch_id'] . ' ended: ' . $why);
        return '#' . $ticket . ' the rest of ' . $base . ' was not sent: ' . $why;
    }

    /**
     * The sessions' requests (REQUESTS_FILE), read from main through DocsRepo's 10-minute copy: each one not taken yet and under
     * REQUEST_MAX_AGE_H old is sent with submit() and marked taken, sent or not, so a refusal is said once on its ticket and never
     * retried (0182 section 2.4); a new request (a new number) asks again. $json: tests. Returns one line per request taken.
     */
    public static function fromGit(PDO $pdo, ?string $json = null, ?callable $send = null): array
    {
        if ($json === null) { require_once __DIR__ . '/DocsRepo.php'; $json = DocsRepo::raw(self::REQUESTS_FILE); }
        $d = $json !== null ? json_decode((string) $json, true) : null;
        if (!is_array($d) || !is_array($d['requests'] ?? null)) return [];
        $f = self::$seenFile ?? (dirname(__DIR__) . '/storage/batch-requests-taken.json');
        $seen = is_file($f) ? (array) json_decode((string) @file_get_contents($f), true) : [];
        $out = []; $changed = false;
        foreach ($d['requests'] as $r) {
            if (!is_array($r)) continue;
            $n = (int) ($r['n'] ?? 0); $at = trim((string) ($r['at'] ?? '')); $key = $n . '|' . $at;
            if ($n < 1 || isset($seen[$key])) continue;
            $ts = strtotime($at);
            if ($ts === false || time() - $ts > self::REQUEST_MAX_AGE_H * 3600) { $seen[$key] = 'old'; $changed = true; continue; }
            $jobs = trim((string) ($r['jobs'] ?? '')); $ticket = (int) ($r['ticket'] ?? 0); $max = (float) ($r['max_usd'] ?? 0);
            $by = mb_substr(trim((string) ($r['by'] ?? '')) ?: 'a session', 0, 80);
            $why = $send ? (string) $send($jobs, $ticket, $max, $by) : self::submit($pdo, $jobs, $ticket, $max, $by);
            $seen[$key] = $why === '' ? 'sent' : mb_substr($why, 0, 200); $changed = true;
            $line = 'Batch request ' . $n . ' (' . $jobs . ', #' . $ticket . ', by ' . $by . '): ' . ($why === '' ? 'sent' : 'not sent: ' . $why);
            $out[] = $line;
            if ($why !== '' && $ticket > 0) self::incident($pdo, $ticket, $line . '. Next: fix what it names and add a new request (tools/batch/request.py).', 'releases/batch-requests.json request ' . $n);
        }
        if ($changed) @file_put_contents($f, json_encode($seen, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return $out;
    }

    /** Looks at each batch that is due; lines for the run's note. */
    public static function tick(PDO $pdo): array
    {
        $out = []; $t0 = microtime(true);
        // a session's request on main (REQUESTS_FILE) is sent first, through submit(): the same cap, hold, duplicate check and records
        try { foreach (self::fromGit($pdo) as $l) $out[] = $l; } catch (Throwable $x) { $out[] = 'Batch requests: the look in git stopped: ' . mb_substr($x->getMessage(), 0, 160); }
        $over = function () use ($t0) { return microtime(true) - $t0 > (self::$budget ?? self::TICK_BUDGET_S); };
        // a row left 'sending' (a crash between the call and its record): the batch may exist, so its reserve stays counted and the ticket is told (item 5)
        $orph = $pdo->query('SELECT * FROM ' . Database::t('ai_batches') . " WHERE status = 'sending' AND created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE)")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($orph as $o) {
            $st = $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'failed', cost_micros = est_micros, error = 'left sending: no record of the answer', done_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'sending'");
            $st->execute([(int) $o['id']]);
            if ($st->rowCount() === 1) { self::incident($pdo, (int) $o['ticket'], 'a batch from ' . (string) $o['jobs_path'] . ' was left sending with no record of its answer; it may exist at Anthropic and its reserve stays counted'); $out[] = '#' . (int) $o['ticket'] . ' an orphan sending row closed.'; }
        }
        // #2034: a lead batch that has ended (or failed) sends the rest of its file: at once below, and here for one that ended another way
        foreach ($pdo->query('SELECT * FROM ' . Database::t('ai_batches') . " WHERE status IN ('done', 'failed') AND jobs_path LIKE '%#lead' AND batch_id <> '' ORDER BY id LIMIT 10")->fetchAll(PDO::FETCH_ASSOC) as $l) {
            if ($over()) { $out[] = 'Out of time: the rest waits for the next run.'; break; }
            if (($w = self::followLead($pdo, $l)) !== '') $out[] = $w;
        }
        $rows = $pdo->query('SELECT * FROM ' . Database::t('ai_batches') . " WHERE status = 'sent' AND next_at <= UTC_TIMESTAMP() ORDER BY id LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            if ($over()) { $out[] = 'Out of time: the rest waits for the next run.'; break; }   // untouched rows stay due (next_at not moved)
            $id = (int) $r['id']; $ticket = (int) $r['ticket']; $bid = (string) $r['batch_id'];
            // claim it: two overlapping ticks never work on the same batch (item 6)
            $claim = $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET next_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 MINUTE) WHERE id = ? AND status = 'sent' AND next_at <= UTC_TIMESTAMP()");
            $claim->execute([$id]);
            if ($claim->rowCount() !== 1) continue;
            [$code, $body] = self::http('GET', self::API . '/' . rawurlencode($bid), null, 'look', self::LOOK_TIMEOUT_S);
            $j = json_decode($body, true);
            if ($code < 0) { self::wait($pdo, $id, self::BACKOFF_CAP_MIN); $out[] = '#' . $ticket . ' ' . $bid . ' waits: ' . self::errorLine($code, $body); continue; }   // not called (held): no try used, nothing ends
            if ($code !== 200 || !is_array($j)) { $out[] = self::trouble($pdo, $r, 'could not look at the batch: ' . self::errorLine($code, $body)); continue; }   // a reach failure backs off; past its window it alarms and tickets, and still looks
            if (($j['processing_status'] ?? '') !== 'ended') { $out[] = self::trouble($pdo, $r, 'not ended after ' . self::TIMEOUT_MIN . ' minutes (' . (string) ($j['processing_status'] ?? '?') . ')', null, '#' . $ticket . ' ' . $bid . ' still ' . (string) ($j['processing_status'] ?? '?') . '.'); continue; }
            $out[] = self::finish($pdo, $r, (string) ($j['results_url'] ?? ''));
            if (str_ends_with((string) $r['jobs_path'], '#lead') && ($w = self::followLead($pdo, $r)) !== '') $out[] = $w;
            // #2033 r3 (item h, R38): a batch's end, its answer applied, starts the next submit at once (BatchFeeder), never a timer
            if (is_file(__DIR__ . '/BatchFeeder.php')) { try { require_once __DIR__ . '/BatchFeeder.php'; foreach (BatchFeeder::feed($pdo, 'batch ' . $bid . ' ended') as $l) $out[] = $l; } catch (Throwable $x) { error_log('batch feeder: ' . $x->getMessage()); } }
        }
        return $out ?: ['Nothing due.'];
    }

    /** Three hours old, and looked at often enough: a row put back to 'sent' by a data fix (tries reset to 0) gets its full run of looks first. */
    private static function late(array $r): bool { return (int) $r['tries'] >= self::MIN_TRIES && time() - (int) strtotime((string) $r['created_at'] . ' UTC') > self::TIMEOUT_MIN * 60; }

    private static function later(PDO $pdo, int $id, int $tries, int $capMin = 0): void
    {
        $pdo->prepare('UPDATE ' . Database::t('ai_batches') . ' SET tries = ?, next_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE) WHERE id = ?')->execute([$tries, $capMin > 0 ? $capMin : self::backoff($tries), $id]);
    }

    /** Looks again after $min minutes without using a try: the call wasn't made (Claude is held). */
    private static function wait(PDO $pdo, int $id, int $min): void
    {
        $pdo->prepare('UPDATE ' . Database::t('ai_batches') . ' SET next_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE) WHERE id = ?')->execute([$min, $id]);
    }

    /**
     * A look, a fetch or a save that failed while Claude may still hold the results (29 days): a back-off, never an end (Jason, 2026-12-09, #604).
     * Past its window (late(): MIN_TRIES looks and 3 hours) it says so once, an alarm and a ticket incident, looks hourly, and ends only after
     * KEEP_DAYS, with an incident, at the real cost when that is known. Returns the line for the run's note.
     */
    private static function trouble(PDO $pdo, array $r, string $why, ?float $usd = null, string $line = ''): string
    {
        $id = (int) $r['id']; $ticket = (int) $r['ticket']; $bid = (string) $r['batch_id']; $tries = (int) $r['tries'] + 1;
        $line = $line !== '' ? $line : '#' . $ticket . ' ' . $bid . ': ' . $why;
        if (!self::late($r)) { self::later($pdo, $id, $tries); return $line; }
        if (time() - (int) strtotime((string) $r['created_at'] . ' UTC') > self::KEEP_DAYS * 86400) { self::timeout($pdo, $r, 'gave up after ' . self::KEEP_DAYS . ' days: ' . $why, $usd); return '#' . $ticket . ' ' . $bid . ' gave up: ' . $why; }
        self::later($pdo, $id, $tries, self::LATE_BACKOFF_MIN);
        $first = strncmp((string) ($r['error'] ?? ''), 'late:', 5) !== 0;
        $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET error = ? WHERE id = ? AND status = 'sent'")->execute([mb_substr('late: ' . $why, 0, 500), $id]);
        if ($first) {
            self::incident($pdo, $ticket, 'batch ' . $bid . ' is past its window and still not settled: ' . $why . ' (Claude keeps the results ' . (self::KEEP_DAYS + 1) . ' days; the site looks hourly and stops only then)');
            if (is_file(__DIR__ . '/ControlAlarms.php')) {
                try {
                    require_once __DIR__ . '/ControlAlarms.php';
                    ControlAlarms::raise($pdo, 'batch:late:' . $id, 'svc:anthropic', 'warning', 'retry', 'A Claude batch for #' . $ticket . ' is past its window: ' . mb_substr($why, 0, 120),
                        'Claude still holds the batch\'s results for ' . (self::KEEP_DAYS + 1) . ' days; the site looks again every hour and saves them when it can. The ticket has the incident.',
                        'Nothing, unless it keeps going: it clears when the answers are saved.', 'batch ' . $bid . ', ' . $tries . ' looks', [], false);
                } catch (Throwable $x) { error_log('batch alarm: ' . $x->getMessage()); }
            }
        }
        return '#' . $ticket . ' ' . $bid . ' is past its window (' . $why . '); still looking.';
    }

    /** A batch we can't settle: its reserve stays counted (it may still be charged), an incident says why. */
    private static function timeout(PDO $pdo, array $r, string $why, ?float $usd = null): void
    {
        // the reserve stays counted, unless the batch has ended and its real cost is known: then that is booked (CFO Tier 4, #286)
        $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'failed', cost_micros = " . ($usd !== null ? '?' : 'est_micros') . ", error = ?, done_at = UTC_TIMESTAMP() WHERE id = ?")
            ->execute($usd !== null ? [(int) round($usd * 1e6), mb_substr($why, 0, 500), (int) $r['id']] : [mb_substr($why, 0, 500), (int) $r['id']]);
        self::incident($pdo, (int) $r['ticket'], 'batch ' . (string) $r['batch_id'] . ': ' . $why);
    }

    /** The batch has ended: its answers to main, its cost settled, a result on the ticket. */
    private static function finish(PDO $pdo, array $r, string $url): string
    {
        $ticket = (int) $r['ticket']; $bid = (string) $r['batch_id'];
        if ($url === '') { self::timeout($pdo, $r, 'ended with no results address'); return '#' . $ticket . ' ' . $bid . ' ended without results.'; }
        [$code, $body] = self::http('GET', $url, null, 'answers');
        if ($code < 0) { self::wait($pdo, (int) $r['id'], self::BACKOFF_CAP_MIN); return '#' . $ticket . ' ' . $bid . ' waits: ' . self::errorLine($code, $body); }
        if ($code !== 200) return self::trouble($pdo, $r, 'the answers could not be fetched: ' . self::errorLine($code, $body));
        $models = json_decode((string) $r['jobs'], true) ?: [];
        $dir = 'research/ai-results/' . preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $r['name']) . '/';   // 'site:draft-374' -> 'site-draft-374' (DocsRepo::saveAnswer takes only these)
        $usd = 0.0; $blank = []; $paths = []; $first = []; $answers = []; $said = [];
        foreach (preg_split('/\R/', $body) as $line) {
            if (trim($line) === '') continue;
            $a = json_decode($line, true);
            if (!is_array($a) || !isset($a['custom_id'])) continue;
            $cid = (string) $a['custom_id']; $msg = $a['result']['message'] ?? null;
            $text = ''; $in = 0; $outT = 0; $stop = ''; $cr = 0; $cw = 0; $w1 = 0;
            if (($a['result']['type'] ?? '') === 'succeeded' && is_array($msg)) {
                foreach ((array) ($msg['content'] ?? []) as $b) if (($b['type'] ?? '') === 'text') $text .= (string) ($b['text'] ?? '');
                $in = (int) ($msg['usage']['input_tokens'] ?? 0); $outT = (int) ($msg['usage']['output_tokens'] ?? 0); $stop = (string) ($msg['stop_reason'] ?? '');
                $cr = (int) ($msg['usage']['cache_read_input_tokens'] ?? 0); $cw = (int) ($msg['usage']['cache_creation_input_tokens'] ?? 0); $w1 = (int) ($msg['usage']['cache_creation']['ephemeral_1h_input_tokens'] ?? 0);   // #2034: 1-hour cache writes
            } else { $stop = (string) ($a['result']['type'] ?? 'unknown'); $said[$cid] = $stop . (($em = (string) ($a['result']['error']['error']['message'] ?? $a['result']['error']['message'] ?? '')) !== '' ? ': ' . mb_substr(trim($em), 0, 200) : ''); }   // #2523: the service's own word for an answer it didn't give
            $c = self::cost((string) ($models[$cid] ?? ''), $in, $outT, $cr, $cw, $w1); $usd += $c;
            $safe = preg_replace('/[^A-Za-z0-9._-]/', '-', $cid);
            if (trim($text) === '') { $blank[] = $cid; $paths[$dir . $safe . '.BLANK.json'] = json_encode(['id' => $cid, 'stop_reason' => $stop, 'output_tokens' => $outT, 'result' => $a['result']['type'] ?? null], JSON_PRETTY_PRINT) . "\n"; }
            else { $paths[$dir . $safe . '.md'] = $text . "\n"; $first[] = '[' . $cid . '] ' . mb_substr(trim($text), 0, self::SNIPPET); }
            $answers[] = ['id' => $cid, 'model' => $models[$cid] ?? '', 'stop_reason' => $stop, 'in' => $in, 'out' => $outT, 'cache_read_input_tokens' => $cr, 'cache_creation_input_tokens' => $cw, 'cache_1h_input_tokens' => $w1, 'usd' => round($c, 4)];
        }
        $share = method_exists(self::class, 'cacheShare') ? self::cacheShare($answers) : null;   // #2034: the cached share of the input
        $paths[$dir . 'cost.json'] = json_encode(['batch' => $bid, 'usd' => round($usd, 4), 'at' => gmdate('Y-m-d\TH:i\Z'), 'answers' => $answers, 'blank' => $blank] + ($share !== null ? ['cache' => $share] : []), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        require_once __DIR__ . '/DocsRepo.php';
        foreach ($paths as $path => $text) {
            $save = self::$save !== null && PHP_SAPI === 'cli' && getenv('TV_TEST') ? (self::$save)($path, $text, 'Batch ' . $bid . ': ticket #' . $ticket . ' answers') : DocsRepo::saveAnswer($path, $text, 'Batch ' . $bid . ': ticket #' . $ticket . ' answers');
            if (empty($save['ok'])) {   // the answers stay at Anthropic for 29 days: look again, and say it if it lasts
                return self::trouble($pdo, $r, 'the answers could not be saved to main: ' . (string) ($save['error'] ?? 'unknown'), $usd);   // a back-off, then an alarm and a ticket; never an end while Claude holds the results
            }
        }
        $settle = $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'done', cost_micros = ?, error = NULL, done_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'sent'");
        $settle->execute([(int) round($usd * 1e6), (int) $r['id']]);
        if ($settle->rowCount() !== 1) return '#' . $ticket . ' ' . $bid . ' was already settled.';   // never recorded twice (item 6)
        if (is_file(__DIR__ . '/ClaudeCalls.php')) { try { require_once __DIR__ . '/ClaudeCalls.php'; ClaudeCalls::log($pdo, 'batch', 'batch', 'settled', 200, '', ['micros' => (int) round($usd * 1e6), 'note' => 'batch ' . $bid . ' settled for #' . $ticket]); } catch (Throwable $x) {} }   // the cost, once, in the call log
        if (is_file(__DIR__ . '/ControlAlarms.php')) { try { require_once __DIR__ . '/ControlAlarms.php'; ControlAlarms::clear($pdo, 'batch:late:' . (int) $r['id'], 'Its answers were saved.'); } catch (Throwable $x) {} }
        // #2263 (2026-12-19): a release job's answer (custom id 'rel-…', tools/batch/release_job.py) is sent as a release by the site itself:
        // ReleaseJob puts its zip in the inbox, the way a session's send.py does; a refusal is a ticket event, and nothing here stops the settle
        foreach ($paths as $pp => $tx) {
            if (!str_ends_with($pp, '.md') || !str_starts_with(basename($pp), 'rel-')) continue;
            require_once __DIR__ . '/ReleaseJob.php';
            self::note($pdo, $ticket, 'result', ReleaseJob::send($pdo, $ticket, basename($pp, '.md'), (string) $tx));
        }
        // #2523 (Jason, 2026-12-25: "response should trigger action"): a support build job the service ended with no answer to send (errored, expired,
        // canceled, blank) is told to its task at once: the stop rule re-sends it once, and a second failure opens one machinery ticket (SupportRun::buildFailed)
        if (str_starts_with((string) $r['name'], 'site:build-rel-st')) {
            $call = substr((string) $r['name'], strlen('site:build-'));
            if (!isset($paths[$dir . preg_replace('/[^A-Za-z0-9._-]/', '-', $call) . '.md'])) {
                $what = $said[$call] ?? (in_array($call, $blank, true) ? 'a blank answer' : 'no answer for ' . $call);
                try { require_once __DIR__ . '/SupportRun.php'; SupportRun::onBuildAnswer($pdo, $call, false, 'the Batch service ended batch ' . $bid . ' with ' . $what); }
                catch (Throwable $x) {   // the sweep's catch-up (SupportRun::lostBuilds) tells it within BUILD_SETTLE_MIN; the failure itself is a ticket event
                    error_log('build job ' . $call . ': ' . $x->getMessage());
                    try { require_once __DIR__ . '/SupportIntake.php'; SupportIntake::receive('system', ['id' => 'build-job-end-' . $call, 'what' => 'A build job\'s end could not be told to its task (#' . $ticket . ')',
                        'detail' => $call . ' (batch ' . $bid . ', ended with ' . mb_substr($what, 0, 200) . '): ' . mb_substr($x->getMessage(), 0, 300) . '. Next: the sweep\'s catch-up (SupportRun::lostBuilds) tells the task within ' . SupportRun::BUILD_SETTLE_MIN . ' minutes; if it does not, re-run the task from its ticket.', 'component' => 'releases'], $pdo); }
                    catch (Throwable $y) { self::incident($pdo, $ticket, 'build job ' . $call . '\'s end could not be told to its task, and its system ticket did not open: ' . mb_substr($y->getMessage(), 0, 200)); }   // the Work ticket's incident (QueueDispatch), a second door
                }
            }
        }
        // Jason, 2026-12-19: a support task done by the Batch lane while the plan is out: its answer is applied to its task (SupportRun::onBatchAnswer)
        if (str_starts_with((string) $r['name'], self::STASK)) {
            $call = substr((string) $r['name'], strlen(self::STASK)); $text = '';
            foreach ($paths as $pp => $tx) if (str_ends_with($pp, '.md')) $text = (string) $tx;
            require_once __DIR__ . '/SupportRun.php';
            $line = SupportRun::onBatchAnswer($pdo, $call, $text);
            self::note($pdo, $ticket, 'result', sprintf('The Batch lane: support task call %s came back (batch %s, $%.4f, the API credit). %s', $call, $bid, $usd, $line));
            return '#' . $ticket . ' ' . $bid . ' (support task ' . $call . ') done, $' . number_format($usd, 4) . '.';
        }
        // #2032: a task call's batch: its answer is the call's records, applied by the site; never "Batch … ended", which reads as a draft to apply (TaskCall::state)
        if (str_starts_with((string) $r['name'], self::TASK)) {
            $call = substr((string) $r['name'], strlen(self::TASK)); $text = '';
            foreach ($paths as $pp => $tx) if (str_ends_with($pp, '.md')) $text = (string) $tx;
            self::note($pdo, $ticket, 'result', sprintf('The Batch lane: task call %s\'s answer came back (batch %s, $%.4f, the API credit). Saved: %s.', $call, $bid, $usd, implode(', ', array_keys($paths))));
            if (is_file(__DIR__ . '/TaskCall.php')) { try { require_once __DIR__ . '/TaskCall.php'; TaskCall::onBatchAnswer($pdo, $ticket, $call, $text); } catch (Throwable $x) { error_log('batch task #' . $ticket . ': ' . $x->getMessage()); } }
            return '#' . $ticket . ' ' . $bid . ' (task call ' . $call . ') done, $' . number_format($usd, 4) . '.';
        }
        self::note($pdo, $ticket, 'result', sprintf("Batch %s ended. Cost for this ticket's jobs: \$%.4f. BLANK: %d%s.\nOutput: %s.\n%s", $bid, $usd, count($blank), $blank ? ' (' . implode(', ', $blank) . ')' : '',
            implode(', ', array_keys($paths)), implode("\n", $first)) . ($share !== null ? sprintf(' Input %d tokens, %.1f%% read from the cache; $%.4f an answer.', $share['input'], $share['hit_rate'], $share['per_answer_usd']) : ''));
        // a site draft: check it before anything applies it (collect, check, review first; #604 release 2); $0, no Claude, never stops the settle
        if (preg_match('/^site:draft-' . $ticket . '(-r\d+)?$/', (string) $r['name']) && is_file(__DIR__ . '/DraftCheck.php')) {
            foreach ($paths as $pp => $tx) if (str_ends_with($pp, '/draft-' . $ticket . '.md')) { try { require_once __DIR__ . '/DraftCheck.php'; DraftCheck::onAnswer($pdo, $ticket, $tx); } catch (Throwable $x) { error_log('draft check #' . $ticket . ': ' . $x->getMessage()); } }
        }
        if ($blank) self::incident($pdo, $ticket, 'batch ' . $bid . ' came back BLANK for ' . implode(', ', $blank) . ' (no text; see the BLANK.json files)');
        return '#' . $ticket . ' ' . $bid . ' done, $' . number_format($usd, 4) . '.';
    }
}
