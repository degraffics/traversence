PLAN:
Assumes: PlatformCounts::METRICS includes 'land' and 'act' (given above). PlatformCounts::total($pdo, 'land', 7) returns ['n','visits']; visitors = its 'visits' (the SUM(visits) the brief names, day-level, no identity). PlatformCounts::total with a LIKE filter gives taps; I read 'act' keys with a prefix 'out' (the data-out taps in ListingActions): the exact key shape is unconfirmed, so taps per listing uses LIKE 'out%'; if that matches nothing the count is 0, not wrong data.
Assumes: Database::connection() returns a PDO; Database::t($table) returns a quoted table name for SQL; AdminTables::make($pdo, ['name' => '(cols)']) creates the table (all as given above).
Assumes: listing_invites and people_invites each have a created_at column, and listing_claims has a created_at column. These are not in the files given. Each query is in try/catch and returns null on failure, so a wrong column gives "not tracked" (null), never wrong numbers.
Assumes: the multiplier source: no table known, so multipliers_partnered is always null ("not yet tracked") until a source is named. Follow-up needed.
New LadderReport: ensure() makes ladder_reports (week DATE PK, counts JSON, filed_at DATETIME). build() returns only ints/null for the 5 measures. file() does INSERT IGNORE one row per Monday (Arizona), safe twice. tick() files when this week's row is missing, using the current week's Monday and the past 7 days of counts.
Scheduler: add a 'ladder_report' job (hourly2 preset, 180 late) and AUTO entry.
staging-tables.php: 'ladder_reports' added to RECORDS (R14, as the brief says: records class).
Tests under tools/ are written by the applying session.
Limits: the 7-day window is the report's fixed period (decisions/0181: weekly), cited in a comment.
FILES:
app/lib/LadderReport.php @ new
app/scripts/ladder_report.php @ new
app/lib/Scheduler.php @ 3178737525a4138c
app/lib/staging-tables.php @ ef3a004737dc2143
CHANGES:
=== app/lib/LadderReport.php ===
<<<<<<< OLD
=======
<?php
// app/lib/LadderReport.php — the weekly ladder report (decisions/0181: "Reported weekly (counts only)").
// Five counts only: visitors, taps per listing, invites, claims, multipliers partnered. No names, no private data.
declare(strict_types=1);

require_once __DIR__ . '/AdminTables.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/PlatformCounts.php';

final class LadderReport
{
    /** The report covers the past 7 days (a week: decisions/0181 "Reported weekly"). */
    private const DAYS = 7;

    public static function ensure(PDO $pdo): void
    {
        AdminTables::make($pdo, ['ladder_reports' => '(week DATE NOT NULL PRIMARY KEY, counts TEXT NOT NULL, filed_at DATETIME NOT NULL)']);
    }

    /** One COUNT over a table's created_at in the window; null when the table or column isn't there. */
    private static function countSince(PDO $pdo, string $table): ?int
    {
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM ' . Database::t($table) . ' WHERE created_at >= NOW() - INTERVAL ' . self::DAYS . ' DAY');
            $st->execute();
            return (int) $st->fetchColumn();
        } catch (Throwable $e) { return null; }
    }

    /** The five measures for the past 7 days: ints or null, never a name or a row. */
    public static function build(PDO $pdo): array
    {
        $visitors = null; $taps = null; $perListing = null;
        try { $visitors = (int) PlatformCounts::total($pdo, 'land', self::DAYS)['visits']; } catch (Throwable $e) {}
        try {
            $taps = (int) PlatformCounts::total($pdo, 'act', self::DAYS, 'out%')['n'];
            $st = $pdo->prepare("SELECT COUNT(DISTINCT k) FROM platform_counts WHERE metric = 'act' AND k LIKE 'out%' AND day >= ?");
            $st->execute([date('Y-m-d', time() - self::DAYS * 86400)]);
            $listings = (int) $st->fetchColumn();
            $perListing = $listings > 0 ? intdiv($taps, $listings) : 0;
        } catch (Throwable $e) { $taps = null; $perListing = null; }
        $li = self::countSince($pdo, 'listing_invites');
        $pi = self::countSince($pdo, 'people_invites');
        return [
            'visitors' => $visitors,
            'taps' => $taps,
            'taps_per_listing' => $perListing,
            'invites' => ($li === null && $pi === null) ? null : (int) $li + (int) $pi,
            'claims' => self::countSince($pdo, 'listing_claims'),
            'multipliers_partnered' => null,   // not yet tracked: no source named
        ];
    }

    /** The Monday (Arizona, no daylight saving) of the current week, as Y-m-d. */
    public static function week(): string
    {
        $az = new DateTimeImmutable('now', new DateTimeZone('America/Phoenix'));
        return $az->modify('monday this week')->format('Y-m-d');
    }

    /** Files this week's report once; a second call does nothing. True when a row was written. */
    public static function file(PDO $pdo): bool
    {
        self::ensure($pdo);
        $counts = json_encode(self::build($pdo), JSON_UNESCAPED_SLASHES);
        $st = $pdo->prepare('INSERT IGNORE INTO ' . Database::t('ladder_reports') . ' (week, counts, filed_at) VALUES (?, ?, NOW())');
        $st->execute([self::week(), $counts]);
        return $st->rowCount() > 0;
    }

    /** Files the report when this week's row is missing. Returns a line for the job's log. */
    public static function tick(PDO $pdo): string
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT 1 FROM ' . Database::t('ladder_reports') . ' WHERE week = ?');
        $st->execute([self::week()]);
        if ($st->fetchColumn()) return 'Already filed for the week of ' . self::week();
        return self::file($pdo) ? 'Filed the ladder report for the week of ' . self::week() : 'Not filed';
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
        'ladder_report' => ['Weekly ladder report', 'Files, once a week, the counts for the pilot\'s success ladder (decisions/0181): visitors, taps per listing, invites, claims, multipliers partnered. Counts only: no names or private data. It checks each hour and files when the week\'s report is missing.', 'hourly2', 180],
        'market_tick' => ['Marketplace check',
>>>>>>> NEW
<<<<<<< OLD
'daily_report', 'market_tick', 'notice_digest',
=======
'daily_report', 'ladder_report', 'market_tick', 'notice_digest',
>>>>>>> NEW
=== app/lib/staging-tables.php ===
<<<<<<< OLD
'listing_claims', 'listing_invites', 'people_invites', 'contributors', 'users',
=======
'listing_claims', 'listing_invites', 'people_invites', 'ladder_reports', 'contributors', 'users',
>>>>>>> NEW

QUESTIONS:
- None blocking. Open assumption for follow-up: the source for multipliers partnered (stored as null, "not yet tracked").
