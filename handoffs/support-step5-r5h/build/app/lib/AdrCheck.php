<?php
// app/lib/AdrCheck.php: the ADR check by the system (Jason, 2026-12-03, the overhaul's R3; Work ticket #187). Every new
// ticket's plan (TicketIntake::plan, the one intake path both ways in use) is checked against what is already set before
// it is built (R3, R3a, R20): a code index first (the decision register and the decisions' own words, read from GitHub and
// kept, R36 and R38; the FAQ; the rules), the site's AI only for a real conflict and within its cap (TicketIntake's own
// feature and day limit), and the ADR manager session only when the site can't decide or for Tier 4–5. The answer is
// worded "already set: <source>" or "open: <what>" (the ADR manager's check, 2026-12-03), shown with the plan's
// conflicts, and recorded on the ticket once it is queued (a session record, kind decision; a question to the ADR manager
// when it is theirs, which holds the ticket at Planning until it is answered).
declare(strict_types=1);

final class AdrCheck
{
    /** Who records the answer on the ticket (a role of the system, not a person). */
    public const BY = 'system · ADR check';
    /** A source covering this share of a ticket title's words (at least MIN of them) answers "already set". */
    private const STRONG = 0.6;
    private const MIN = 2;
    /** How many decisions' own words are read per check (the register's nearest by title, then those it names). */
    private const READ = 6;

    /**
     * The check: ['answer' => set|open|ask, 'line' => the answer's words, 'by' => code|ai, 'src' => [sources], 'why' =>
     * why the ADR manager is asked (ask only), 'key' => what it was decided on (a later plan reuses an AI answer for it)].
     * $d: the draft (what, why); $text: all its words; $conf: the plan's conflicts so far; $prev: the last check.
     */
    public static function run(PDO $pdo, array $d, string $text, array $conf, int $tier, string $area, array $prev = []): array
    {
        $what = trim((string) $d['what']);
        $kw = self::words($what); if (count($kw) < self::MIN) $kw = self::words($what . ' ' . (string) ($d['why'] ?? ''));
        $all = self::decisions();
        // the decisions its words name: standing ones are what it builds on; a replaced or unknown one is a real conflict
        $named = []; $bad = [];
        if (preg_match_all('/\b(?:decisions\/|ADR\s*|decision\s+)?(0\d{3})\b/i', $text, $m)) foreach (array_unique($m[1]) as $n) {
            if (!isset($all[$n])) { $bad[] = 'decision ' . $n . ' isn\'t in the register'; continue; }
            $rb = trim((string) ($all[$n]['replaced_by'] ?? '')); $st = (string) ($all[$n]['status'] ?? '');
            if ($rb !== '' && ltrim($rb, '0') === ltrim((string) $n, '0')) $rb = '';   // r5h: a decision the register says is replaced by itself still stands (0184 was read as "replaced by 0184", so every ticket naming it went to the ADR manager)
            if ($rb !== '' || stripos($st, 'replaced') !== false || stripos($st, 'superseded') !== false) $bad[] = $n . ' is ' . ($rb !== '' ? 'replaced by ' . $rb : strtolower($st));
            else $named[] = $n;
        }
        // the code index: each source scored by how much of the ticket's words it covers
        $need = max(self::MIN, (int) ceil(count($kw) * self::STRONG)); $cand = [];
        foreach ($all as $n => $x) {
            $hit = count(array_intersect($kw, self::words((string) $x['title'])));
            if ($hit >= 1 || in_array((string) $n, $named, true)) $cand['d' . $n] = ['kind' => 'decision', 'num' => (string) $n, 'title' => (string) $x['title'], 'src' => (string) ($x['file'] ?? ''), 'hit' => $hit, 'body' => ''];
        }
        uasort($cand, fn ($a, $b) => $b['hit'] <=> $a['hit']);
        $read = 0;
        $topic = (bool) preg_match('/\b(standby|stand-by|retired|active|roster)\b/i', $text);   // a role or rule status asked about: its dated note is the answer
        foreach ($cand as $k => $c) {   // the nearest decisions' own words (kept 10 minutes by DocsRepo; nothing read twice)
            if ($read >= self::READ && !in_array($c['num'], $named, true)) continue;
            $body = self::body($c['src']); $read++;
            if ($body === '') continue;
            $cand[$k]['body'] = mb_substr($body, 0, 1500);
            $notes = self::notes($body);   // the whole body, not the 1500 cut: a later dated note overrides the body
            $cand[$k]['notes'] = $notes;
            $pickN = $notes[0] ?? null;
            if ($topic) foreach ($notes as $nt) if (preg_match('/\b(standby|stand-by|retired|active|roster)\b/i', $nt['line'])) { $pickN = $nt; break; }
            $cand[$k]['note'] = $pickN ? ['date' => $pickN['date'], 'line' => $pickN['line']] : null;
            $bw = self::words(mb_substr($body, 0, 20000)); $cand[$k]['hit'] = max($c['hit'], min($need - 1, count(array_intersect($kw, $bw)) >= $need + 1 ? $need - 1 : 0));   // its words alone make it near, never set: a decision's body uses many words
        }
        foreach (self::faq() as $q) {
            $hit = count(array_intersect($kw, self::words($q['q'])));
            if ($hit >= 1) $cand['f' . $q['id']] = ['kind' => 'faq', 'num' => '', 'title' => $q['q'], 'src' => 'faq.md#' . $q['id'], 'hit' => $hit, 'body' => mb_substr($q['a'], 0, 1200)];
        }
        uasort($cand, fn ($a, $b) => $b['hit'] <=> $a['hit']);
        $strong = array_values(array_filter($cand, fn ($c) => $c['hit'] >= $need));
        $near = array_values(array_filter($cand, fn ($c) => $c['hit'] >= self::MIN && $c['hit'] < $need));
        $rules = array_values(array_filter($conf, fn ($c) => ($c['kind'] ?? '') === 'rule' && str_starts_with((string) ($c['src'] ?? ''), 'CLAUDE.md')));
        $key = md5(json_encode([$kw, array_map(fn ($c) => $c['src'], array_slice($cand, 0, 8)), $bad, $named]));
        $say = fn ($c) => ($c['kind'] === 'decision' ? $c['num'] . ' (' . $c['title'] . '), ' . $c['src'] : '"' . $c['title'] . '", ' . $c['src']);
        $cite = fn ($c) => !empty($c['note']) ? '; latest note ' . $c['note']['date'] . ': ' . $c['note']['line'] : '';   // every answer cites the dated note it rests on
        // Tier 4–5 or a high-risk territory: the ADR manager session checks it (R20), with what the index found
        if ($tier >= 4 || $area !== '') {
            $why = ($tier >= 5 ? 'a Founder ruling (Tier 5)' : 'Tier 4' . ($area !== '' ? ', it touches ' . (class_exists('GaugeTasks') ? (GaugeTasks::BOUNDARIES[$area] ?? $area) : $area) : ''))
                . ': the ADR manager checks it' . ($strong || $near ? ' (the site found ' . implode('; ', array_map($say, array_slice($strong ?: $near, 0, 3))) . ')' : '');
            return self::out('ask', 'for the ADR manager: ' . $why, 'code', array_column(array_slice($strong ?: $near, 0, 3), 'src'), $why, $key);
        }
        // one clear answer from the index: what it names and stands, or one source that covers it
        if (!$bad && $named) {   // what it names and stands is what it builds on; other sources are for its reader
            $src = array_map(fn ($n) => $n . ' (' . $all[$n]['title'] . '), ' . ($all[$n]['file'] ?? '') . (isset($cand['d' . $n]) ? $cite($cand['d' . $n]) : ''), $named);
            return self::out('set', 'already set: ' . implode('; ', $src) . ($rules ? '; ' . implode('; ', array_map(fn ($r) => (string) $r['src'], $rules)) : ''), 'code', array_map(fn ($n) => (string) ($all[$n]['file'] ?? ''), $named), '', $key);
        }
        if (!$bad && count($strong) === 1) return self::out('set', 'already set: ' . $say($strong[0]) . $cite($strong[0]) . ($rules ? '; ' . implode('; ', array_map(fn ($r) => (string) $r['src'], $rules)) : ''), 'code', [$strong[0]['src']], '', $key);
        if (!$bad && !$strong && !$near) {
            return self::out('open', 'open: nothing set covers "' . $what . '"' . ($rules ? ' beyond ' . implode(', ', array_map(fn ($r) => (string) $r['src'], $rules)) : '') . '; anything it adds is a "Suggest a change to <decision>" decided by its tier before Building (R3a)', 'code', [], '', $key);
        }
        // a real conflict: several sources cover it, or only in part, or it names a decision that doesn't stand. The site's
        // AI reads them (within its cap); an answer already given for the same words and sources stands, nothing asked twice
        if (($prev['key'] ?? '') === $key && ($prev['by'] ?? '') === 'ai' && in_array($prev['answer'] ?? '', ['set', 'open'], true)) return $prev;
        $pick = array_slice($strong ?: $near, 0, 4);
        $ai = self::askAi($pdo, $d, $text, $pick, $bad, (int) ($d['id'] ?? 0));
        if ($ai !== null) return self::out($ai['answer'], $ai['line'], 'ai', $ai['src'], '', $key);
        $why = ($bad ? implode('; ', $bad) . '. ' : '') . ($pick ? 'The site can\'t tell which of these sets it: ' . implode('; ', array_map($say, $pick)) : 'The site can\'t decide it alone');
        return self::out('ask', 'for the ADR manager: ' . $why, 'code', array_column($pick, 'src'), $why, $key);
    }

    /** The needs line the plan carries for the check. */
    public static function needs(array $c): string
    {
        if (($c['answer'] ?? '') === 'ask') return 'The ADR manager\'s check, asked on the ticket once it is queued (R20): ' . $c['why'] . '.';
        return 'The ADR check (by the site' . (($c['by'] ?? '') === 'ai' ? '\'s AI' : '') . '): ' . $c['line'] . ' (R3).';
    }

    /** The plan's conflicts line for it (shown with the others under "Conflicts and what is already set"). */
    public static function conflict(array $c): array
    {
        return ['kind' => 'check', 'what' => 'ADR check: ' . $c['line'] . '.', 'src' => implode(', ', array_slice((array) $c['src'], 0, 3)) ?: 'decisions/index.md, faq.md, CLAUDE.md',
            'answer' => $c['answer'], 'by' => $c['by'], 'why' => $c['why'], 'key' => $c['key'], 'line' => $c['line']];
    }

    /** The last check among a plan's conflicts ([] when none). */
    public static function of(array $conf): array
    {
        foreach ($conf as $c) if (($c['kind'] ?? '') === 'check') return ['answer' => (string) ($c['answer'] ?? ''), 'line' => (string) ($c['line'] ?? ''), 'by' => (string) ($c['by'] ?? ''), 'src' => array_filter(explode(', ', (string) ($c['src'] ?? ''))), 'why' => (string) ($c['why'] ?? ''), 'key' => (string) ($c['key'] ?? '')];
        return [];
    }

    /** Recorded on the ticket once it is queued: the answer (kind decision), and the ADR manager's question when it is theirs. */
    public static function record(PDO $pdo, int $tid, array $c): void
    {
        if (!$c || ($c['answer'] ?? '') === '') return;
        require_once __DIR__ . '/QueueDispatch.php';
        QueueDispatch::record($pdo, $tid, self::BY, 'decision', 'ADR check (' . (($c['by'] ?? '') === 'ai' ? 'the site\'s AI, within its cap' : 'the site\'s code index') . '): ' . $c['line'] . '.', 'ADR manager');
        if ($c['answer'] === 'ask') QueueDispatch::record($pdo, $tid, self::BY, 'question', 'For the ADR manager: ' . $c['why'] . '. Answer with "already set: <source>" or "open: <what>" (queue.py record ' . $tid . ' answer --as "ADR manager (<session>)" --note "…").', 'ADR manager');
    }

    /** The ADR manager's question on a ticket, while it is unanswered ('' when there is none). */
    public static function waiting(PDO $pdo, int $tid): string
    {
        try {
            $st = $pdo->prepare("SELECT body FROM control_ticket_sessions WHERE task_id = ? AND session = ? AND kind = 'question' AND answered_at IS NULL ORDER BY id DESC LIMIT 1");
            $st->execute([$tid, self::BY]); return (string) ($st->fetchColumn() ?: '');
        } catch (Throwable $x) { return ''; }
    }

    private static function out(string $answer, string $line, string $by, array $src, string $why, string $key): array
    {
        return ['answer' => $answer, 'line' => mb_substr($line, 0, 700), 'by' => $by, 'src' => array_values(array_filter($src)), 'why' => mb_substr($why, 0, 600), 'key' => $key];
    }

    /** The site's AI, for a real conflict only, within the month's cap and TicketIntake's own day limit. null: not asked or no clear answer. */
    private static function askAi(PDO $pdo, array $d, string $text, array $pick, array $bad, int $draft): ?array
    {
        if (!$pick && !$bad) return null;
        try {
            require_once __DIR__ . '/AiClient.php'; require_once __DIR__ . '/TicketIntake.php';
            [$ok] = AiClient::allow($pdo, TicketIntake::AI_FEATURE);
            if (!$ok || AiClient::used($pdo, TicketIntake::AI_FEATURE)['today'] >= TicketIntake::AI_PER_DAY) return null;
            $srcs = ''; foreach ($pick as $i => $c) {
                $srcs .= "\n[" . ($i + 1) . '] ' . $c['src'] . ' · ' . $c['title'] . "\n" . $c['body'] . "\n";
                foreach (array_slice((array) ($c['notes'] ?? []), 0, 3) as $nt) $srcs .= 'Dated note ' . $nt['date'] . ': ' . $nt['line'] . "\n";
            }
            $ask = "You are Traversence's ADR manager's first look. A new Work ticket is checked against what is already set before it is built. "
                . "Ticket: " . $d['what'] . "\nIts words: " . mb_substr($text, 0, 3000) . "\n" . ($bad ? 'Decisions it names that do not stand: ' . implode('; ', $bad) . "\n" : '')
                . "What the index found:" . $srcs . "\nAnswer 'set' only when one of these sources already decides what the ticket asks (cite it by its number in brackets); "
                . "'open' when none decides it (say in a few words what is open); 'unsure' when you can't tell. Never invent a source. "
                . "A later dated note overrides the body it follows: read the notes to the end before stating a role, rule or status, and cite the note's date.";
            $schema = ['type' => 'object', 'properties' => ['answer' => ['type' => 'string', 'enum' => ['set', 'open', 'unsure']], 'source' => ['type' => 'integer'], 'what' => ['type' => 'string']], 'required' => ['answer', 'source', 'what'], 'additionalProperties' => false];
            $f = AiClient::feature($pdo, TicketIntake::AI_FEATURE);
            $r = AiClient::claudeAsk($ask, $schema, (string) $f['model'], 0, 400, 'low');
            AiClient::record($pdo, TicketIntake::AI_FEATURE, $draft, 'done', $r, 0, 'staff');
            $a = (array) ($r['data'] ?? []); $ans = (string) ($a['answer'] ?? ''); $w = trim((string) ($a['what'] ?? ''));
            if ($ans === 'set' && isset($pick[(int) ($a['source'] ?? 0) - 1])) { $c = $pick[(int) $a['source'] - 1];
                return ['answer' => 'set', 'line' => 'already set: ' . ($c['kind'] === 'decision' ? $c['num'] . ' (' . $c['title'] . '), ' : '"' . $c['title'] . '", ') . $c['src'] . (!empty($c['note']) ? '; latest note ' . $c['note']['date'] . ': ' . $c['note']['line'] : '') . ($w !== '' ? ' (' . mb_strimwidth($w, 0, 200, '…') . ')' : ''), 'src' => [$c['src']]]; }
            if ($ans === 'open' && $w !== '') return ['answer' => 'open', 'line' => 'open: ' . mb_strimwidth($w, 0, 300, '…') . '; it is a "Suggest a change to <decision>" decided by its tier before Building (R3a)', 'src' => array_column($pick, 'src')];
        } catch (Throwable $x) { error_log('adr check ai: ' . $x->getMessage()); }
        return null;
    }

    /** The register (GaugeTasks::decisions: DocsRepo's, else the bundled list). */
    private static function decisions(): array
    {
        try { return class_exists('GaugeTasks') ? GaugeTasks::decisions() : []; } catch (Throwable $x) { return []; }
    }

    /** A decision's own words, from DocsRepo (kept 10 minutes; '' when GitHub can't be read, as on staging). */
    private static function body(string $file): string
    {
        if ($file === '') return '';
        try { require_once __DIR__ . '/DocsRepo.php'; return (string) (DocsRepo::raw($file) ?? ''); } catch (Throwable $x) { return ''; }
    }

    /** The dated notes of a decision ('> **Note (YYYY-MM-DD…' blocks), newest first: [['date' => ..., 'line' => ...]]. */
    private static function notes(string $body): array
    {
        $out = []; $cur = null;
        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            if (preg_match('/^>\s*\*\*Note\s*\((\d{4}-\d{2}-\d{2})/i', $line, $m)) {
                if ($cur) $out[] = $cur;
                $cur = ['date' => $m[1], 'line' => trim(ltrim($line, "> \t"))];
            } elseif ($cur && str_starts_with(ltrim($line), '>')) {
                $cur['line'] .= ' ' . trim(ltrim(ltrim($line), "> \t"));
            } elseif ($cur) { $out[] = $cur; $cur = null; }
        }
        if ($cur) $out[] = $cur;
        foreach ($out as $i => $n) $out[$i]['line'] = mb_substr(trim((string) preg_replace('/\s+/', ' ', str_replace('**', '', $n['line']))), 0, 400);
        usort($out, fn ($a, $b) => strcmp($b['date'], $a['date']));   // newest first (a stable sort is not needed: same-day notes read alike)
        return $out;
    }

    /** The FAQ's questions and answers, with faq.php's anchors (read once per request). */
    public static function faq(?string $file = null): array
    {
        static $kept = [];
        $key = $file ?? 'faq'; if (isset($kept[$key])) return $kept[$key];
        // one file per entry (#2035 r3d): app/ui/faq/, assembled as faq.php reads it (app/ui/faq-source.php); a named file is read as it is
        if ($file === null && is_file(__DIR__ . '/../ui/faq-source.php')) { require_once __DIR__ . '/../ui/faq-source.php'; $lines = explode("\n", tv_faq_markdown()); }
        else { $file = $file ?? __DIR__ . '/../ui/faq.md'; $lines = is_file($file) ? (array) file($file, FILE_IGNORE_NEW_LINES) : []; }
        $out = []; $used = []; $cur = null;
        foreach ($lines as $line) {
            if (str_starts_with($line, '### ')) {
                if ($cur) $out[] = $cur;
                $q = trim(substr($line, 4)); $id = substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(html_entity_decode(strip_tags($q)))), '-') ?: 'q', 0, 60);
                $b = $id; $n = 2; while (isset($used[$id])) $id = $b . '-' . $n++; $used[$id] = true;
                $cur = ['q' => $q, 'id' => $id, 'a' => ''];
            } elseif (str_starts_with($line, '## ')) { if ($cur) $out[] = $cur; $cur = null; }
            elseif ($cur) $cur['a'] .= $line . "\n";
        }
        if ($cur) $out[] = $cur;
        return $kept[$key] = $out;
    }

    /** Significant words (a ticket's, a title's, a question's), with simple plurals folded. */
    public static function words(string $s): array
    {
        static $stop = ['the', 'and', 'for', 'with', 'from', 'that', 'this', 'into', 'its', 'are', 'was', 'not', 'one', 'all', 'any', 'how', 'what', 'when', 'who', 'why', 'new', 'our',
            'out', 'can', 'each', 'every', 'only', 'more', 'than', 'they', 'them', 'his', 'her', 'has', 'have', 'been', 'will', 'should', 'would', 'about', 'page', 'site', 'make', 'need',
            'needs', 'does', 'did', 'where', 'which', 'there', 'their', 'your', 'you', 'get', 'see', 'use', 'it\'s', 'add', 'fix', 'show', 'way', 'like', 'also', 'just', 'then', 'once'];
        preg_match_all('/[a-z][a-z0-9-]{2,}/', mb_strtolower($s), $m);
        $w = array_map(fn ($x) => strlen($x) > 4 && str_ends_with($x, 's') && !str_ends_with($x, 'ss') ? substr($x, 0, -1) : $x, array_diff($m[0], $stop));
        return array_values(array_unique($w));
    }
}
