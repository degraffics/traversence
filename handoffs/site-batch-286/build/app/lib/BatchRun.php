<?php
// app/lib/BatchRun.php — the site sends Anthropic Message Batches itself, with its own key (Jason, 2026-12-04 ~02:12 UTC:
// "have the site send batch jobs with its own key so GitHub needs none"; ruled again ~02:15 UTC "Session must make this change";
// decisions/0182 release 1, ticket #286, moves 973 and 976). The path 0180's note to §6 already sets: the job's estimated cost is
// reserved at submit, settled at the result, never past the month's $50 batch limit (0180: the Batch API's $50 a month, kept
// apart from the platform's $40), through StagingGate::hold(), and every failure counted and said on the ticket.
//   submit()  the PM (AuditClock::batch) or a person asks for a jobs file on main: checked, reserved, sent, "start" on the ticket
//   tick()    every minute (Scheduler 'batch_tick'): looks again with backoff (1, 2, 4… minutes, capped at 10, 3 hours); at the end,
//             the answers go to research/ai-results/<name>/ on main (DocsRepo) and a "result" lands on the ticket; a failure or a
//             timeout is an incident carrying the API's own error line, never a retry (0182 section 2.4)
// The key is AiClient::claudeKey(), which is empty on staging; nothing is ever shown of it. ai_batches is the ledger.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class BatchRun
{
    public const CAP_USD = 50.0;        // the Batch API's month (decisions/0180's note, Jason 2026-12-03 ~20:15 UTC)
    public const TIMEOUT_MIN = 180;     // looks for three hours, then an incident
    public const BACKOFF_CAP_MIN = 10;
    public const API = 'https://api.anthropic.com/v1/messages/batches';
    public const SNIPPET = 600;
    public const BY = 'Batch (site)';
    /** dollars per million tokens (input, output): the Batch API's half of the list prices. */
    public const PRICE = ['claude-haiku-5-5' => [0.05, 0.25], 'claude-sonnet-5-5' => [1.00, 5.00], 'claude-opus-5-5' => [2.00, 10.00]];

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
    public static function cost(string $model, int $in, int $out): float
    {
        [$pi, $po] = self::PRICE[$model] ?? [2.00, 10.00];
        return $in / 1e6 * $pi + $out / 1e6 * $po;
    }

    /** The jobs file's lines as API requests: [[requests], [id => model], estimate usd] or [[], [], 0.0, why]. $read(path): ?string reads a file of the repo. */
    public static function build(string $jobsText, int $ticket, callable $read): array
    {
        $reqs = []; $models = []; $est = 0.0; $n = 0;
        foreach (preg_split('/\R/', $jobsText) as $line) {
            if (trim($line) === '') continue;
            $n++;
            $j = json_decode($line, true);
            if (!is_array($j) || !isset($j['id'], $j['prompt'])) return [[], [], 0.0, 'Line ' . $n . ' of the jobs file is not a job (id and prompt).'];
            if ((string) ($j['ticket'] ?? '') !== (string) $ticket) return [[], [], 0.0, 'Job ' . (string) $j['id'] . ' names ticket ' . (string) ($j['ticket'] ?? 'none') . ', not #' . $ticket . '. A batch runs on one ticket.'];
            $model = (string) ($j['model'] ?? 'claude-haiku-5-5');
            if (!isset(self::PRICE[$model])) return [[], [], 0.0, 'Job ' . (string) $j['id'] . ': unknown model ' . $model . '.'];
            $text = (string) $j['prompt'];
            foreach ((array) ($j['files'] ?? []) as $f) {
                $c = $read((string) $f);
                if ($c === null) return [[], [], 0.0, 'Job ' . (string) $j['id'] . ': the file ' . (string) $f . ' is not on main.'];
                $text .= "\n\n<file path=\"" . $f . "\">\n" . $c . "\n</file>";
            }
            $max = (int) ($j['max_tokens'] ?? 2000);
            $params = ['model' => $model, 'max_tokens' => $max, 'messages' => [['role' => 'user', 'content' => $text]]];
            if (!empty($j['system'])) $params['system'] = (string) $j['system'];
            $effort = (string) ($j['effort'] ?? 'low');
            $params['output_config'] = ['effort' => $effort];   // thinking is capped so the output limit goes to the answer (waves 1 and 2)
            if (isset($j['thinking'])) $params['thinking'] = $j['thinking'];
            elseif ($model === 'claude-sonnet-5-5' && in_array($effort, ['low', 'medium', 'high'], true)) $params['thinking'] = ['type' => 'between_tools'];
            $reqs[] = ['custom_id' => (string) $j['id'], 'params' => $params];
            $models[(string) $j['id']] = $model;
            $est += self::estimate($model, mb_strlen($text . (string) ($j['system'] ?? '')), $max);
        }
        if (!$reqs) return [[], [], 0.0, 'The jobs file has no jobs.'];
        return [$reqs, $models, $est];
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

    /** One call to the Batch API. [code, body]; the key is never kept or shown. */
    private static function http(string $method, string $url, ?array $json = null): array
    {
        require_once __DIR__ . '/AiClient.php';
        $key = AiClient::claudeKey();
        if ($key === '') return [-1, 'Claude isn\'t connected (ANTHROPIC_API_KEY in .env).'];   // -1: refused before any request was made
        require_once __DIR__ . '/StagingGate.php';
        if (($w = StagingGate::hold($url, 'Claude batch ' . $method, 'batch')) !== null) return [-1, $w];
        if (self::$fake !== null && PHP_SAPI === 'cli' && getenv('TV_TEST')) return (self::$fake)($method, $url, $json);   // tests only, after the same guards
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => true,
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
        if (($w = Automation::provider('claude')) !== null) return $w;   // paused by a person: nothing is sent
        require_once __DIR__ . '/StagingGate.php';
        if (($w = StagingGate::hold(self::API, 'Claude batch submit', 'ticket ' . $ticket)) !== null) return $w;
        require_once __DIR__ . '/DocsRepo.php';
        $text = DocsRepo::now($jobsPath);
        if ($text === null) return 'The jobs file ' . $jobsPath . ' is not on main.';
        [$reqs, $models, $est, $bwhy] = self::build($text, $ticket, fn ($f) => DocsRepo::now($f)) + [3 => ''];
        if (!$reqs) return $bwhy;
        if ($est > $maxUsd) return sprintf('The estimate $%.2f is over the limit $%.2f. Split the jobs or ask for more with a reason.', $est, $maxUsd);
        // one at a time: the cap check, the duplicate check and the reserve are one step (CFO Tier 4, items 3 and 4)
        $lock = (int) $pdo->query("SELECT GET_LOCK('tv-batch-cap', 10)")->fetchColumn();
        if ($lock !== 1) return 'Another batch is being sent right now; ask again in a minute.';
        try {
            $open = $pdo->prepare('SELECT batch_id, status FROM ' . Database::t('ai_batches') . " WHERE ticket = ? AND jobs_path = ? AND (status IN ('sending', 'sent') OR created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE)) ORDER BY id DESC LIMIT 1");
            $open->execute([$ticket, $jobsPath]);
            if (($o = $open->fetch(PDO::FETCH_ASSOC)) !== false) return 'That jobs file is already out for #' . $ticket . ' (' . ((string) ($o['batch_id'] ?? '') !== '' ? 'batch ' . $o['batch_id'] : 'being sent') . '): one batch at a time per file.';
            $month = self::monthMicros($pdo) / 1e6;
            if ($month + $est > self::CAP_USD) return sprintf('This month\'s batch limit is $%.2f: $%.2f is spent or reserved and this one needs about $%.2f.', self::CAP_USD, $month, $est);
            $name = preg_replace('/\.jsonl$/', '', basename($jobsPath));
            $pdo->prepare('INSERT INTO ' . Database::t('ai_batches') . " (ticket, name, jobs_path, jobs, status, est_micros, max_micros, by_who, tries, next_at, created_at) VALUES (?, ?, ?, ?, 'sending', ?, ?, ?, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())")
                ->execute([$ticket, mb_substr($name, 0, 120), mb_substr($jobsPath, 0, 255), json_encode($models), (int) round($est * 1e6), (int) round($maxUsd * 1e6), mb_substr($by, 0, 80)]);
            $id = (int) $pdo->lastInsertId();
        } finally { $pdo->query("SELECT RELEASE_LOCK('tv-batch-cap')"); }
        [$code, $body] = self::http('POST', self::API, ['requests' => $reqs]);
        $j = json_decode($body, true);
        if ($code !== 200 || !is_array($j) || empty($j['id'])) {
            $line = self::errorLine($code, $body);
            // only the API's own refusal (a 4xx) proves nothing was sent: that books $0. A timeout, no answer or a 5xx may have made the batch, so its reserve stays counted (item 2).
            $refused = ($code >= 400 && $code < 500) || $code === -1;   // -1: stopped before any request was made (no key, held on staging)
            $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'failed', cost_micros = " . ($refused ? '0' : 'est_micros') . ", error = ?, done_at = UTC_TIMESTAMP() WHERE id = ?")->execute([mb_substr($line, 0, 500), $id]);
            self::incident($pdo, $ticket, $refused ? 'the submit stopped: nothing was sent · ' . $line : 'the submit got no clear answer, so the batch may exist and its reserve stays counted · ' . $line);
            return 'Claude said: ' . $line;
        }
        $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'sent', batch_id = ?, next_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) WHERE id = ?")->execute([(string) $j['id'], $id]);
        self::note($pdo, $ticket, 'start', sprintf('Batch %s submitted by the site: %d job(s) from %s, estimated $%.2f (limit $%.2f; the month\'s batch spend so far $%.2f of $%.0f), asked by %s.',
            (string) $j['id'], count($reqs), $jobsPath, $est, $maxUsd, $month, self::CAP_USD, $by));
        return '';
    }

    /** Looks at each batch that is due; lines for the run's note. */
    public static function tick(PDO $pdo): array
    {
        $out = [];
        // a row left 'sending' (a crash between the call and its record): the batch may exist, so its reserve stays counted and the ticket is told (item 5)
        $orph = $pdo->query('SELECT * FROM ' . Database::t('ai_batches') . " WHERE status = 'sending' AND created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE)")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($orph as $o) {
            $st = $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'failed', cost_micros = est_micros, error = 'left sending: no record of the answer', done_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'sending'");
            $st->execute([(int) $o['id']]);
            if ($st->rowCount() === 1) { self::incident($pdo, (int) $o['ticket'], 'a batch from ' . (string) $o['jobs_path'] . ' was left sending with no record of its answer; it may exist at Anthropic and its reserve stays counted'); $out[] = '#' . (int) $o['ticket'] . ' an orphan sending row closed.'; }
        }
        $rows = $pdo->query('SELECT * FROM ' . Database::t('ai_batches') . " WHERE status = 'sent' AND next_at <= UTC_TIMESTAMP() ORDER BY id LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $id = (int) $r['id']; $ticket = (int) $r['ticket']; $bid = (string) $r['batch_id'];
            // claim it: two overlapping ticks never work on the same batch (item 6)
            $claim = $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET next_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 MINUTE) WHERE id = ? AND status = 'sent' AND next_at <= UTC_TIMESTAMP()");
            $claim->execute([$id]);
            if ($claim->rowCount() !== 1) continue;
            [$code, $body] = self::http('GET', self::API . '/' . rawurlencode($bid));
            $j = json_decode($body, true);
            $tries = (int) $r['tries'] + 1;
            if ($code !== 200 || !is_array($j)) {   // a passing trouble looks again; the end of the three hours is an incident
                $line = self::errorLine($code, $body);
                if (self::late($r)) { self::timeout($pdo, $r, 'could not look at the batch: ' . $line); $out[] = '#' . $ticket . ' ' . $bid . ' stopped looking.'; }
                else { self::later($pdo, $id, $tries); $out[] = '#' . $ticket . ' ' . $bid . ': ' . $line; }
                continue;
            }
            if (($j['processing_status'] ?? '') !== 'ended') {
                if (self::late($r)) { self::timeout($pdo, $r, 'not ended after ' . self::TIMEOUT_MIN . ' minutes'); $out[] = '#' . $ticket . ' ' . $bid . ' timed out.'; }
                else { self::later($pdo, $id, $tries); $out[] = '#' . $ticket . ' ' . $bid . ' still ' . (string) ($j['processing_status'] ?? '?') . '.'; }
                continue;
            }
            $out[] = self::finish($pdo, $r, (string) ($j['results_url'] ?? ''));
        }
        return $out ?: ['Nothing due.'];
    }

    private static function late(array $r): bool { return time() - (int) strtotime((string) $r['created_at'] . ' UTC') > self::TIMEOUT_MIN * 60; }

    private static function later(PDO $pdo, int $id, int $tries): void
    {
        $pdo->prepare('UPDATE ' . Database::t('ai_batches') . ' SET tries = ?, next_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE) WHERE id = ?')->execute([$tries, self::backoff($tries), $id]);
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
        [$code, $body] = self::http('GET', $url);
        if ($code !== 200) {
            $line = self::errorLine($code, $body);
            if (self::late($r)) { self::timeout($pdo, $r, 'the answers could not be fetched: ' . $line); return '#' . $ticket . ' ' . $bid . ' answers not fetched.'; }
            self::later($pdo, (int) $r['id'], (int) $r['tries'] + 1);
            return '#' . $ticket . ' ' . $bid . ': ' . $line;
        }
        $models = json_decode((string) $r['jobs'], true) ?: [];
        $dir = 'research/ai-results/' . (string) $r['name'] . '/';
        $usd = 0.0; $blank = []; $paths = []; $first = []; $answers = [];
        foreach (preg_split('/\R/', $body) as $line) {
            if (trim($line) === '') continue;
            $a = json_decode($line, true);
            if (!is_array($a) || !isset($a['custom_id'])) continue;
            $cid = (string) $a['custom_id']; $msg = $a['result']['message'] ?? null;
            $text = ''; $in = 0; $outT = 0; $stop = '';
            if (($a['result']['type'] ?? '') === 'succeeded' && is_array($msg)) {
                foreach ((array) ($msg['content'] ?? []) as $b) if (($b['type'] ?? '') === 'text') $text .= (string) ($b['text'] ?? '');
                $in = (int) ($msg['usage']['input_tokens'] ?? 0); $outT = (int) ($msg['usage']['output_tokens'] ?? 0); $stop = (string) ($msg['stop_reason'] ?? '');
            } else $stop = (string) ($a['result']['type'] ?? 'unknown');
            $c = self::cost((string) ($models[$cid] ?? ''), $in, $outT); $usd += $c;
            $safe = preg_replace('/[^A-Za-z0-9._-]/', '-', $cid);
            if (trim($text) === '') { $blank[] = $cid; $paths[$dir . $safe . '.BLANK.json'] = json_encode(['id' => $cid, 'stop_reason' => $stop, 'output_tokens' => $outT, 'result' => $a['result']['type'] ?? null], JSON_PRETTY_PRINT) . "\n"; }
            else { $paths[$dir . $safe . '.md'] = $text . "\n"; $first[] = '[' . $cid . '] ' . mb_substr(trim($text), 0, self::SNIPPET); }
            $answers[] = ['id' => $cid, 'model' => $models[$cid] ?? '', 'stop_reason' => $stop, 'in' => $in, 'out' => $outT, 'usd' => round($c, 4)];
        }
        $paths[$dir . 'cost.json'] = json_encode(['batch' => $bid, 'usd' => round($usd, 4), 'at' => gmdate('Y-m-d\TH:i\Z'), 'answers' => $answers, 'blank' => $blank], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        require_once __DIR__ . '/DocsRepo.php';
        foreach ($paths as $path => $text) {
            $save = self::$save !== null && PHP_SAPI === 'cli' && getenv('TV_TEST') ? (self::$save)($path, $text, 'Batch ' . $bid . ': ticket #' . $ticket . ' answers') : DocsRepo::saveAnswer($path, $text, 'Batch ' . $bid . ': ticket #' . $ticket . ' answers');
            if (empty($save['ok'])) {   // the answers stay at Anthropic for 29 days: look again, and say it if it lasts
                $why = 'the answers could not be saved to main: ' . (string) ($save['error'] ?? 'unknown');
                if (self::late($r)) { self::timeout($pdo, $r, $why, $usd); return '#' . $ticket . ' ' . $bid . ' ' . $why; }
                self::later($pdo, (int) $r['id'], (int) $r['tries'] + 1);
                return '#' . $ticket . ' ' . $bid . ': ' . $why;
            }
        }
        $settle = $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'done', cost_micros = ?, done_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'sent'");
        $settle->execute([(int) round($usd * 1e6), (int) $r['id']]);
        if ($settle->rowCount() !== 1) return '#' . $ticket . ' ' . $bid . ' was already settled.';   // never recorded twice (item 6)
        self::note($pdo, $ticket, 'result', sprintf("Batch %s ended. Cost for this ticket's jobs: \$%.4f. BLANK: %d%s.\nOutput: %s.\n%s", $bid, $usd, count($blank), $blank ? ' (' . implode(', ', $blank) . ')' : '',
            implode(', ', array_keys($paths)), implode("\n", $first)));
        if ($blank) self::incident($pdo, $ticket, 'batch ' . $bid . ' came back BLANK for ' . implode(', ', $blank) . ' (no text; see the BLANK.json files)');
        return '#' . $ticket . ' ' . $bid . ' done, $' . number_format($usd, 4) . '.';
    }
}
