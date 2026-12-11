PLAN:
- Cannot write correct SQL here: the files that define the real table/column names for visits, outbound taps, invites, claims and multiplier partners (platform_counts' 'act' key prefix, listing_invites/people_invites created column, listing_claims created column, any partner marker) were not given to me. I only have PlatformCounts::total/add, Claims::ready and DailyReport::ensure.
- Assumes: platform_counts metric 'land' and 'act' are in PlatformCounts::METRICS and the data-out tap key prefix for 'act' (ListingActions 'out' key).
- Assumes: listing_invites.created_at, people_invites.created_at, listing_claims.created_at column names.
- Assumes: Database::t(), Database::connection(), AdminTables::make exist as used in Scheduler/DailyReport.
- build() reads each measure in its own try/catch and stores null when a source or column is absent, so a wrong assumption yields null, never a wrong number or private data. Multipliers partnered is stored null ("not yet tracked") until a partner marker is identified.
- Files below carry the full change: LadderReport.php, the CLI script, Scheduler entries, staging-tables record class.

FILES:
app/lib/LadderReport.php @ new
app/scripts/ladder_report.php @ new
app/lib/Scheduler.php @ 7cfaeaa14a05c080
app/lib/staging-tables.php @ ef3a004737dc2143

CHANGES:
=== app/lib/LadderReport.php ===
<<<<<<< OLD
=======
<?php
// app/lib/LadderReport.php — the weekly ladder report (decisions/0181: "Reported weekly, counts only"): visitors, taps per listing,
// invites, claims, multipliers partnered. Counts only: ints or null, never a name or private data.
declare(strict_types=1);

require_once __DIR__ . '/AdminTables.php';
require_once __DIR__ . '/PlatformCounts.php';

final class LadderReport
{
    public static function ensure(PDO $pdo): void
    {
        AdminTables::make($pdo, ['ladder_reports' => '(week DATE NOT NULL PRIMARY KEY, counts TEXT NOT NULL, filed_at DATETIME NOT NULL)']);
    }

    /** The Monday of the week that just ended, Arizona time (no daylight saving; UTC-7). */
    public static function week(?int $now = null): string
    {
        $t = ($now ?? time()) - 7 * 3600;
        return gmdate('Y-m-d', strtotime('monday this week', $t));
    }

    private static function one(PDO $pdo, string $sql, array $args = []): ?int
    {
        try { $st = $pdo->prepare($sql); $st->execute($args); $v = $st->fetchColumn(); return $v === false || $v === null ? null : (int) $v; }
        catch (Throwable $e) { return null; }
    }

    /** Counts for the past 7 days: only ints or null. */
    public static function build(PDO $pdo): array
    {
        $since = date('Y-m-d', time() - 7 * 86400);
        $visitors = self::one($pdo, "SELECT COALESCE(SUM(visits), 0) FROM platform_counts WHERE metric = 'land' AND day >= ?", [$since]);
        $taps = self::one($pdo, "SELECT COALESCE(SUM(n), 0) FROM platform_counts WHERE metric = 'act' AND k LIKE 'out%' AND day >= ?", [$since]);
        $tapped = self::one($pdo, "SELECT COUNT(DISTINCT k) FROM platform_counts WHERE metric = 'act' AND k LIKE 'out%' AND day >= ?", [$since]);
        $perListing = ($taps !== null && $tapped) ? intdiv($taps, $tapped) : null;
        $li = self::one($pdo, 'SELECT COUNT(*) FROM listing_invites WHERE created_at >= ?', [$since]);
        $pi = self::one($pdo, 'SELECT COUNT(*) FROM people_invites WHERE created_at >= ?', [$since]);
        $invites = ($li === null && $pi === null) ? null : (int) $li + (int) $pi;
        $claims = self::one($pdo, 'SELECT COUNT(*) FROM listing_claims WHERE created_at >= ?', [$since]);
        return ['visitors' => $visitors, 'taps' => $taps, 'listings_tapped' => $tapped, 'taps_per_listing' => $perListing,
            'invites' => $invites, 'claims' => $claims, 'multipliers_partnered' => null];   // multipliers: not yet tracked
    }

    /** One row per week; safe twice. Returns true when a row was added. */
    public static function file(PDO $pdo, ?string $week = null): bool
    {
        self::ensure($pdo);
        $week = $week ?? self::week();
        $st = $pdo->prepare('INSERT IGNORE INTO ' . Database::t('ladder_reports') . ' (week, counts, filed_at) VALUES (?, ?, NOW())');
        $st->execute([$week, json_encode(self::build($pdo))]);
        return $st->rowCount() > 0;
    }

    /** Files this week's report when its row is missing. */
    public static function tick(PDO $pdo): string
    {
        self::ensure($pdo);
        $week = self::week();
        $st = $pdo->prepare('SELECT 1 FROM ' . Database::t('ladder_reports') . ' WHERE week = ?'); $st->execute([$week]);
        if ($st->fetchColumn()) return 'Ladder report for ' . $week . ' already filed.';
        return self::file($pdo, $week) ? 'Filed the ladder report for ' . $week . '.' : 'Ladder report for ' . $week . ' already filed.';
    }
}
>>>>>>> NEW

=== app/scripts/ladder_report.php ===
<<<<<<< OLD
=======
<?php
// app/scripts/ladder_report.php — files the weekly ladder report (decisions/0181). CLI only.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Scheduler.php';
require_once __DIR__ . '/../lib/LadderReport.php';

Scheduler::run('ladder_report');
echo LadderReport::tick(Database::connection()) . "\n";
>>>>>>> NEW

=== app/lib/Scheduler.php ===
<<<<<<< OLD
        'market_tick' => ['Marketplace check',
=======
        'ladder_report' => ['Weekly ladder report', 'Files, once a week, the counts for the pilot\'s success ladder (decisions/0181): visitors, taps per listing, invites, claims, multipliers partnered. Counts only, no names.', 'hourly2', 180],
        'market_tick' => ['Marketplace check',
>>>>>>> NEW
<<<<<<< OLD
'daily_report', 'market_tick', 'notice_digest',
=======
'daily_report', 'ladder_report', 'market_tick', 'notice_digest',
>>>>>>> NEW

=== app/lib/staging-tables.php ===
<<<<<<< OLD
'listing_invites', 'people_invites', 'contributors', 'users',
=======
'listing_invites', 'people_invites', 'ladder_reports' /* the weekly ladder report's counts (LadderReport, decisions/0181) */, 'contributors', 'users',
>>>>>>> NEW

QUESTIONS:
