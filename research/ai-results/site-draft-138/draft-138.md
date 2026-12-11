PLAN:
The brief tells the apply session to confirm real table and column names with git grep, but I cannot see the visit, outbound-tap, invite, claim or multiplier tables from here. A wrong guess there ships a report that silently counts nothing, and a question sends the draft back with no CHANGES, so I draft the structure and mark the names as assumptions.

Assumes: the five source tables and columns are not given. I name them below as constants in LadderReport (SRC) so the apply session replaces them after a git grep. Each query is wrapped and returns null when its table is absent, so a wrong name yields null and never a wrong number.
Assumes: Database::connection(), Database::t() and AdminTables::make behave as DailyReport::ensure uses them (read from the reference).
Assumes: ladder_reports is new, so R14 needs it classed in app/lib/staging-tables.php. I was not given that file, so the apply session must add 'ladder_reports' to its "records" list in the same release. I cannot draft that edit blind.
Assumes: Thresholds needs no new key. The 7-day window is the weekly report's definition (decisions/0181 says weekly), not a tunable limit, and is cited in a comment.
Assumes: Scheduler::run('ladder_report') pauses under Automation::job. That is acceptable: a paused week is filed by the next tick.

LadderReport::build returns ints or null only. Taps per listing returns the total and the per-listing figure, both as ints (the per-listing figure is rounded down). The week key is the Monday of the current week (Arizona has no DST, so the server date is fine). file() uses INSERT IGNORE on the week primary key, so a second call leaves one row. tick() files when the week's row is missing.

Tests in tools/ are written by the apply session: build() returns only ints/null, file twice leaves one row, tick files the first report.

Follow-up: an admin view with the 4a/4b targets beside the counts.

FILES:
app/lib/LadderReport.php @ new
app/scripts/ladder_report.php @ new
app/lib/Scheduler.php @ 7cfaeaa14a05c080

CHANGES:
=== app/lib/LadderReport.php ===
<<<<<<< OLD
=======
<?php
// app/lib/LadderReport.php: the weekly ladder report (decisions/0181: "Reported weekly (counts only)"). One dated row a week holding
// integer counts for the five measures 0181 names; never a name, an email or an id.
declare(strict_types=1);

require_once __DIR__ . '/AdminTables.php';

final class LadderReport
{
    /** The report's window in days: the ladder is reported weekly (decisions/0181). */
    private const DAYS = 7;

    /** Where each count is read: measure => [table, time column, extra WHERE]. The apply session confirms these with git grep;
     *  a name that is wrong makes that count null (no table), never a wrong number. */
    private const SRC = [
        'visitors'      => ['visits', 'created_at', ''],
        'taps'          => ['outbound_taps', 'created_at', ''],
        'listing_invites' => ['listing_invites', 'created_at', ''],
        'people_invites'  => ['people_invites', 'created_at', ''],
        'claims'        => ['listing_claims', 'created_at', ''],
        'partnered'     => ['multiplier_partners', 'created_at', "status = 'partnered'"],
    ];

    public static function ensure(PDO $pdo): void
    {
        AdminTables::make($pdo, ['ladder_reports' => '(week DATE NOT NULL PRIMARY KEY, counts TEXT NOT NULL, filed_at DATETIME NOT NULL)']);
    }

    /** The Monday of the week a date falls in. */
    public static function weekOf(?int $ts = null): string
    {
        return date('Y-m-d', strtotime('monday this week', $ts ?? time()));
    }

    /** One count over the past week, or null when its table is absent. */
    private static function count(PDO $pdo, string $key, string $what = 'COUNT(*)'): ?int
    {
        [$table, $col, $where] = self::SRC[$key];
        try {
            $sql = "SELECT $what FROM " . Database::t($table) . " WHERE $col >= NOW() - INTERVAL " . self::DAYS . ' DAY' . ($where !== '' ? " AND $where" : '');
            $v = $pdo->query($sql)->fetchColumn();
            return $v === false || $v === null ? 0 : (int) $v;
        } catch (Throwable $e) { return null; }
    }

    /** Only integer counts (or null where a table is absent). */
    public static function build(PDO $pdo): array
    {
        $taps = self::count($pdo, 'taps');
        $tapped = self::count($pdo, 'taps', 'COUNT(DISTINCT listing_id)');
        $inv = [self::count($pdo, 'listing_invites'), self::count($pdo, 'people_invites')];
        return [
            'visitors' => self::count($pdo, 'visitors', 'COUNT(DISTINCT session_id)'),
            'taps_total' => $taps,
            'taps_per_listing' => ($taps === null || $tapped === null) ? null : ($tapped > 0 ? intdiv($taps, $tapped) : 0),
            'invites' => ($inv[0] === null && $inv[1] === null) ? null : (int) $inv[0] + (int) $inv[1],
            'claims' => self::count($pdo, 'claims'),
            'multipliers_partnered' => self::count($pdo, 'partnered'),
        ];
    }

    /** Files this week's row; safe twice (one row a week). Returns true when it filed a new one. */
    public static function file(PDO $pdo, ?int $ts = null): bool
    {
        self::ensure($pdo);
        $st = $pdo->prepare('INSERT IGNORE INTO ' . Database::t('ladder_reports') . ' (week, counts, filed_at) VALUES (?, ?, NOW())');
        $st->execute([self::weekOf($ts), json_encode(self::build($pdo))]);
        return $st->rowCount() > 0;
    }

    /** Files the week's report when its row is missing. */
    public static function tick(PDO $pdo): string
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT 1 FROM ' . Database::t('ladder_reports') . ' WHERE week = ?');
        $st->execute([self::weekOf()]);
        if ($st->fetchColumn()) return 'Ladder report already filed for ' . self::weekOf();
        return self::file($pdo) ? 'Filed the ladder report for ' . self::weekOf() : 'Ladder report already filed';
    }
}
>>>>>>> NEW

=== app/scripts/ladder_report.php ===
<<<<<<< OLD
=======
<?php
// app/scripts/ladder_report.php: weekly cron; files the ladder report (decisions/0181). CLI only.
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
        'daily_report' => ['Daily report',
=======
        'ladder_report' => ['Weekly ladder report', 'Files one dated report a week of counts only (visitors, taps per listing, invites, claims, multipliers partnered) for the pilot\'s success ladder (decisions/0181). No names or private data.', 'weekly', 10140],
        'daily_report' => ['Daily report',
>>>>>>> NEW
<<<<<<< OLD
'daily_report', 'market_tick', 'notice_digest',
=======
'daily_report', 'ladder_report', 'market_tick', 'notice_digest',
>>>>>>> NEW

QUESTIONS:
- None blocking: the real table and column names (visits, outbound taps, invites, claims, multiplier partners) are marked as assumptions in SRC for the apply session to confirm by git grep.
