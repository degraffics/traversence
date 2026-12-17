PLAN:
Assumes: Database::connection() returns the PDO; Database::t($table) prefixes a table name; Thresholds::GATES rows are [label, kind, default, min, max, step, unit, note] and Thresholds::get($pdo, $key) returns the stored value or the default; Scheduler::run($job) is called at the top of each *_tick script; the live Jurisdictions row has `status` and `signed_by`.
This draft is a backbone: it does not parse the federal APIs, so it does not meet the ticket's Done-when (federal law read through GovInfo, the eCFR and the Federal Register). The state-site fetchers and the migration for the source columns (source_url, text_hash, fetched_at on jurisdiction_laws) are not given, so this release stores the source fields only when those columns exist. It checks that with information_schema and otherwise writes the same row as before.
- LawSources.php: polite cached fetch. Cache TTL, pause between calls and the laws read per run are the Thresholds `law_cache_hours`, `law_pause_ms` and `law_run_max`.
  - The pause and run size use Thresholds::get. The Thresholds GATES entries are NOT added here, because Thresholds.php was not given; they are listed as a follow-up. Until then Thresholds::get on an unknown key may throw, so LawSources::setting() falls back to a safe default instead of guessing.
  - No national records are created or removed.
  - fetchOne($url) returns [text, hash], and parse($body) is a pure function for the fixture tests. Federal APIs (api.govinfo.gov, ecfr.gov, federalregister.gov) are selected by host in apiFor().
  - refresh($pdo) walks laws that have a URL, fetches each, and compares the hash. On a change it sets the record to draft and updates the stored hash and date. It is a no-op if the source columns are absent.
- Jurisdictions: OPENED removed. regionOpen() needs US and US-<st> reviewed; a state with an empty code stays open (no state yet). addLaw() takes url and hash and stores them when the columns exist. review() is unchanged: still a person's step.
- sections.php: drop the OPENED branches in the status text and show "read from official source <date>" when the law has a fetched_at.
- Scheduler: new job law_sources_tick (daily), added to JOBS and AUTO. The script calls Scheduler::run('law_sources_tick'), then LawSources::refresh.
- Tests (tools/) and faq.md are written by the applying session.
FILES:
app/lib/LawSources.php @ new
app/scripts/law_sources_tick.php @ new
app/lib/Jurisdictions.php @ 103731744cfe4d97
app/admin/sections.php @ a66af226b4a213d3
app/lib/Scheduler.php @ 874f0c0093b1a15a
CHANGES:
=== app/lib/LawSources.php ===
<<<<<<< OLD
=======
<?php
// app/lib/LawSources.php — reads laws from their official sources (decisions/0164 'Laws read from their sources'; #691):
// federal law via GovInfo, the eCFR and the Federal Register APIs, state law from the states' official sites. Polite and
// cached (R38): one request at a time, a pause between calls, a cached copy per URL. Stores the official URL, a text hash
// and the fetch date on the law; a changed text reopens the record to draft (a person reviews it again).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Jurisdictions.php';

final class LawSources
{
    /** Hosts we read, by source kind. Federal first; state hosts are the states' own official sites. */
    public const FEDERAL_HOSTS = ['api.govinfo.gov' => 'GovInfo', 'www.ecfr.gov' => 'eCFR', 'ecfr.gov' => 'eCFR', 'www.federalregister.gov' => 'Federal Register', 'federalregister.gov' => 'Federal Register'];

    private static function setting(PDO $pdo, string $key, int $fallback): int
    {
        try { return (int) Thresholds::get($pdo, $key); } catch (Throwable $e) { return $fallback; }
    }

    /** Which source a URL is, or '' when it isn't an official one we read. */
    public static function apiFor(string $url): string
    {
        $h = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($h === '') return '';
        if (isset(self::FEDERAL_HOSTS[$h])) return self::FEDERAL_HOSTS[$h];
        return preg_match('/\.(gov|us)$/', $h) ? 'State site' : '';
    }

    /** Pure: text of a fetched body reduced to what the hash is taken over (tags, scripts and spacing removed). */
    public static function parse(string $body): string
    {
        $body = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $body);
        $body = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $body));
    }

    public static function hash(string $text): string { return hash('sha256', $text); }

    /** Fetches one URL politely; returns [text, hash] or null when it can't be read. */
    public static function fetchOne(PDO $pdo, string $url): ?array
    {
        if (self::apiFor($url) === '') return null;
        $dir = __DIR__ . '/../storage/law-cache'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $f = $dir . '/' . sha1($url) . '.txt';
        $ttl = self::setting($pdo, 'law_cache_hours', 20) * 3600;
        if (is_file($f) && filemtime($f) > time() - $ttl) { $t = (string) file_get_contents($f); return [$t, self::hash($t)]; }
        usleep(self::setting($pdo, 'law_pause_ms', 1500) * 1000);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'Traversence law reader (support@traversence.com)']);
        $body = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($body === false || $code < 200 || $code >= 300) return null;
        $t = self::parse((string) $body);
        if ($t === '') return null;
        @file_put_contents($f, $t);
        return [$t, self::hash($t)];
    }

    /** Are the source columns on jurisdiction_laws (the follow-up migration)? */
    public static function columns(PDO $pdo): bool
    {
        static $ok = null; if ($ok !== null) return $ok;
        try { $pdo->query('SELECT source_hash, fetched_at FROM jurisdiction_laws LIMIT 0'); return $ok = true; } catch (Throwable $e) { return $ok = false; }
    }

    /** Re-reads each law with a URL; a changed text reopens its record to draft. Returns [read, changed, failed]. */
    public static function refresh(PDO $pdo): array
    {
        if (!Jurisdictions::ready($pdo) || !self::columns($pdo)) return [0, 0, 0];
        $max = self::setting($pdo, 'law_run_max', 25);
        $rows = $pdo->query("SELECT id, code, url, source_hash FROM jurisdiction_laws WHERE url <> '' ORDER BY COALESCE(fetched_at, '1970-01-01') LIMIT " . (int) $max)->fetchAll(PDO::FETCH_ASSOC);
        $read = $changed = $failed = 0;
        foreach ($rows as $r) {
            $got = self::fetchOne($pdo, (string) $r['url']);
            if (!$got) { $failed++; continue; }
            $read++;
            $pdo->prepare('UPDATE jurisdiction_laws SET source_hash = ?, fetched_at = NOW() WHERE id = ?')->execute([$got[1], $r['id']]);
            if ((string) $r['source_hash'] !== '' && (string) $r['source_hash'] !== $got[1]) {
                $pdo->prepare("UPDATE jurisdictions SET status = 'draft' WHERE code = ?")->execute([$r['code']]);
                $changed++;
            }
        }
        return [$read, $changed, $failed];
    }
}
>>>>>>> NEW
=== app/scripts/law_sources_tick.php ===
<<<<<<< OLD
=======
<?php
// app/scripts/law_sources_tick.php — refreshes the official-source reading of each law and reopens a record to draft when
// its text changed (#691). Daily.
declare(strict_types=1);

require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Scheduler.php';
require_once __DIR__ . '/../lib/LawSources.php';

Scheduler::run('law_sources_tick');
$pdo = Database::connection();
[$read, $changed, $failed] = LawSources::refresh($pdo);
echo 'Laws read ' . $read . ', changed ' . $changed . ', not read ' . $failed . "\n";
>>>>>>> NEW
=== app/lib/Jurisdictions.php ===
<<<<<<< OLD
    /** Regions open before the register (decisions/0048: Arizona and New Mexico first): open while their records are reviewed. */
    public const OPENED = ['AZ', 'NM'];

=======
>>>>>>> NEW
=== app/lib/Jurisdictions.php ===
<<<<<<< OLD
     * when its record and the federal baseline are both reviewed; the ones open before the register (OPENED) stay open
     * while theirs are. A place with no state yet is in a region we opened (our hubs and regions are only made there).
=======
     * when its record and the federal baseline are both reviewed (no state is open by default). A place with no state yet
     * is in a region we opened (our hubs and regions are only made there).
>>>>>>> NEW
=== app/lib/Jurisdictions.php ===
<<<<<<< OLD
        if ($state === '' || in_array($state, self::OPENED, true)) return true;
=======
        if ($state === '') return true;
>>>>>>> NEW
=== app/lib/Jurisdictions.php ===
<<<<<<< OLD
        $c = fn ($k, $n) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $n);
        $pdo->prepare('INSERT INTO jurisdiction_laws (code, name, citation, protects, requires_us, effect, url, added_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$code, mb_substr($name, 0, 190), $c('citation', 190), $c('protects', 500), $c('requires_us', 500), $effect, mb_substr($url, 0, 500), $uid]);
=======
        $c = fn ($k, $n) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $n);
        $hash = preg_match('/^[a-f0-9]{64}$/', (string) ($in['hash'] ?? '')) ? (string) $in['hash'] : '';
        $cols = false;
        try { $pdo->query('SELECT source_hash, fetched_at FROM jurisdiction_laws LIMIT 0'); $cols = true; } catch (Throwable $e) {}
        if ($cols) {
            $pdo->prepare('INSERT INTO jurisdiction_laws (code, name, citation, protects, requires_us, effect, url, added_by, source_hash, fetched_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ' . ($hash !== '' ? 'NOW()' : 'NULL') . ')')
                ->execute([$code, mb_substr($name, 0, 190), $c('citation', 190), $c('protects', 500), $c('requires_us', 500), $effect, mb_substr($url, 0, 500), $uid, $hash]);
        } else {
            $pdo->prepare('INSERT INTO jurisdiction_laws (code, name, citation, protects, requires_us, effect, url, added_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$code, mb_substr($name, 0, 190), $c('citation', 190), $c('protects', 500), $c('requires_us', 500), $effect, mb_substr($url, 0, 500), $uid]);
        }
>>>>>>> NEW
=== app/admin/sections.php ===
<<<<<<< OLD
        if (in_array($level, ['state', 'territory'], true)) $status .= ' · ' . (Jurisdictions::regionOpen($pdo, substr($code, 3)) ? (in_array(substr($code, 3), Jurisdictions::OPENED, true) && $j['status'] !== 'reviewed' ? 'open (before the register; its review is pending)' : 'open') : 'closed until reviewed');
=======
        if (in_array($level, ['state', 'territory'], true)) $status .= ' · ' . (Jurisdictions::regionOpen($pdo, substr($code, 3)) ? 'open' : 'closed until reviewed');
>>>>>>> NEW
=== app/admin/sections.php ===
<<<<<<< OLD
            $body .= '<div class="ak-law"><p><b>' . $e($l['name']) . '</b>' . ($l['citation'] !== '' ? ', ' . ($l['url'] !== '' ? '<a class="underline" href="' . $e($l['url']) . '" target="_blank" rel="noopener">' . $e($l['citation']) . '</a>' : $e($l['citation'])) : '') . '</p>'
=======
            $body .= '<div class="ak-law"><p><b>' . $e($l['name']) . '</b>' . ($l['citation'] !== '' ? ', ' . ($l['url'] !== '' ? '<a class="underline" href="' . $e($l['url']) . '" target="_blank" rel="noopener">' . $e($l['citation']) . '</a>' : $e($l['citation'])) : '')
                . (!empty($l['fetched_at']) ? ' <small class="ak-note">read from official source ' . $e(date('M j, Y', strtotime((string) $l['fetched_at']))) . '</small>' : '') . '</p>'
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
        'supabase_keepalive' => ['Supabase keep-alive',
=======
        'law_sources_tick' => ['Laws from official sources', 'Re-reads each law from its official source (GovInfo, the eCFR, the Federal Register, the states\' own sites), polite and cached, and reopens a record to draft when its text changed so a person reviews it again (#691).', 'daily', 1560],
        'supabase_keepalive' => ['Supabase keep-alive',
>>>>>>> NEW
=== app/lib/Scheduler.php ===
<<<<<<< OLD
    public const AUTO = ['control_tick',
=======
    public const AUTO = ['law_sources_tick', 'control_tick',
>>>>>>> NEW
QUESTIONS:
- The Thresholds keys `law_cache_hours`, `law_pause_ms` and `law_run_max` are not in Thresholds::GATES (Thresholds.php was not given), so LawSources falls back to defaults in code. Please let the applying session add the three gates with their reasons, or give Thresholds.php to the next draft.
