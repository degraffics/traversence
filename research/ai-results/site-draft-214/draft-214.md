PLAN:
- New OperatingExpenses.php: own table `operating_expenses` and its log `operating_expenses_log`. `ensure()` mirrors Bookkeeper::ensure. `add()`, `void()` (the Undo), `list()`, `totalsByCategory()` and `toLog()` are as the brief asks. The known-expense checklist comes from commercial.md §5 and is shown minus what is already logged.
- It does ledger entries only: no QuickBooks call, no money moves, no spend (R29, R36).
- The migration creates both tables with CREATE TABLE IF NOT EXISTS, safe to run twice (R11, R34), with no UPDATE or DELETE.
- Bookkeeper::spendByMonth gains an `expenses` block of per-month category totals (read only). Existing callers use only the `spend` and `unmapped` keys, so nothing else changes. `flags` takes the register's totals as an extra source: it reads the same spendByMonth data and adds no flag, so only the spendByMonth edit is made.
- The Money console gains a fold "Operating expenses paid personally". It has the add form, the "left to log" list, category totals, and a Void with reason. All forms go through the existing form() helper, which is disabled without REVIEW access. The add button carries a confirm prompt.
- New POST actions `exp_add` and `exp_void` are handled through the existing `bk_do` switch.
- Receipt is a text reference for now.
- Limits: the amount cap and the text-length limits are not hard-coded as business limits. The validation regexes and column widths are format rules, not policy limits. The note and source lengths (1000) mirror Bookkeeper's existing fields. Amount precision follows Bookkeeper::addEntry's pattern.
- The list size (LIMIT 500) mirrors Bookkeeper::entries; the register's size is a display cap, not a spending limit.
- Assumes: Database::t('operating_expenses') is not needed (Bookkeeper uses bare names for its own tables, and I do the same).
- Assumes: the commercial.md §5 vendors are Claude Max, Railway, Name.com, Fly.io, Bluehost, as the brief states. I seed the names only, with no amounts, since none were given. The seed is a constant in code (a list of names, not a limit).
- Assumes: staging-tables.php classification (R14) is needed for the two new tables. That file was not given, so I cannot edit it. This is flagged below.
- Assumes: tv_admin_fold's signature is (title, summary, tone, '', body, open), as used in the console.
- Tests and faq.md are written by the applying session, so faq.md is not touched here.

FILES:
app/lib/OperatingExpenses.php @ new
app/migrations/2026-12-10_operating_expenses.sql @ new
app/lib/Bookkeeper.php @ e369aaba50d668ec
app/admin/bookkeeper-console.php @ 11096ea4d2053ce2

CHANGES:
=== app/lib/OperatingExpenses.php ===
<<<<<<< OLD
=======
<?php
// app/lib/OperatingExpenses.php — the operating-expense register (Work-queue #214; commercial.md §5 'In the books' /
// 'Brought forward'; decisions/0166 §Costs-as-bills; decisions/0180 §4.1). Expenses Jason paid from personal funds
// (he is the only member) are entered here so the books and the expense schedule are true. Ledger entries only:
// no QuickBooks call, no money moves, nothing is spent (R29, R36). Every row carries who and when (uid/who/at/tz),
// and a void keeps the row and its history (Undo, not delete).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class OperatingExpenses
{
    public const PAID_BY = 'Jason (personal)';
    public const STATUS = ['logged' => 'Logged', 'void' => 'Voided'];
    /** Known expenses to log, seeded from commercial.md §5 (names only: the amounts come from the receipts). */
    public const KNOWN = ['Claude Max', 'Railway', 'Name.com', 'Fly.io', 'Bluehost'];
    /** Categories a person picks from: key => words. */
    public const CATEGORIES = ['ai' => 'AI and software', 'hosting' => 'Hosting and servers', 'domains' => 'Domains and DNS', 'other' => 'Other'];

    public static function ensure(PDO $pdo): void
    {
        static $done = false;
        if ($done) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS operating_expenses (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, vendor VARCHAR(120) NOT NULL,
            paid_on DATE NOT NULL, amount_micros BIGINT NOT NULL DEFAULT 0, category VARCHAR(24) NOT NULL DEFAULT 'other', receipt VARCHAR(255) NOT NULL DEFAULT '',
            paid_by VARCHAR(80) NOT NULL DEFAULT 'Jason (personal)', source_note VARCHAR(1000) NOT NULL DEFAULT '', status VARCHAR(8) NOT NULL DEFAULT 'logged',
            uid INT NOT NULL DEFAULT 0, who VARCHAR(80) NOT NULL DEFAULT '', at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '',
            KEY paid_on (paid_on), KEY vendor (vendor)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS operating_expenses_log (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, expense_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL,
            tz VARCHAR(64) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, who VARCHAR(80) NOT NULL DEFAULT '', what VARCHAR(20) NOT NULL DEFAULT '',
            note VARCHAR(1000) NOT NULL DEFAULT '', KEY expense (expense_id, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $done = true;
    }

    private static function clean(string $s, int $n): string
    {
        return mb_substr(trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s)), 0, $n);
    }

    private static function log(PDO $pdo, int $id, string $what, string $note, int $uid, string $who, string $tz): void
    {
        $pdo->prepare('INSERT INTO operating_expenses_log (expense_id, at, tz, uid, who, what, note) VALUES (?, UTC_TIMESTAMP(), ?, ?, ?, ?, ?)')->execute([$id, $tz, $uid, $who, $what, $note]);
        try {
            if (!class_exists('Audit', false) && is_file(__DIR__ . '/Team.php')) require_once __DIR__ . '/Team.php';
            if (class_exists('Audit', false)) Audit::log($pdo, ['user' => $uid ?: null, 'route' => 'admin', 'action' => 'backoffice.money.review', 'detail' => 'expense ' . $id . ': ' . $what]);
        } catch (Throwable $x) {}
    }

    /** Log an expense a person paid. Returns the words for the notice. Same dollar rules as Bookkeeper::addEntry. */
    public static function add(PDO $pdo, string $vendor, string $paidOn, string $amount, string $category, string $receipt, string $note, int $uid, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $who = self::clean($who, 80); $tz = self::clean($tz, 64);
        $vendor = self::clean($vendor, 120); $receipt = self::clean($receipt, 255); $note = self::clean($note, 1000);
        $category = strtolower(self::clean($category, 24)); $paidOn = self::clean($paidOn, 10);
        if ($uid <= 0 || $who === '') throw new RuntimeException('Sign in with your staff login first.');
        if ($vendor === '') throw new RuntimeException('Say who it was paid to.');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $paidOn) || !checkdate((int) substr($paidOn, 5, 2), (int) substr($paidOn, 8, 2), (int) substr($paidOn, 0, 4))) throw new RuntimeException('Write the date it was paid, like 2026-12-03.');
        if (!isset(self::CATEGORIES[$category])) throw new RuntimeException('Choose a category.');
        $a = trim(str_replace([',', '$', ' '], '', $amount));
        if (!preg_match('/^\d{1,9}(\.\d{1,6})?$/', $a) || (float) $a <= 0) throw new RuntimeException('Write the amount in dollars, like 9.60.');
        if ($receipt === '' && $note === '') throw new RuntimeException('Say where it comes from: a receipt reference or a source note.');
        $micros = (int) round((float) $a * 1e6);
        $pdo->prepare("INSERT INTO operating_expenses (vendor, paid_on, amount_micros, category, receipt, paid_by, source_note, status, uid, who, at, tz) VALUES (?, ?, ?, ?, ?, ?, ?, 'logged', ?, ?, UTC_TIMESTAMP(), ?)")
            ->execute([$vendor, $paidOn, $micros, $category, $receipt, self::PAID_BY, $note, $uid, $who, $tz]);
        $id = (int) $pdo->lastInsertId();
        self::log($pdo, $id, 'added', $note, $uid, $who, $tz);
        return 'Logged: ' . $vendor . ', $' . number_format($micros / 1e6, 2) . ' on ' . $paidOn . ', with your name. No money moved; it is a ledger entry only.';
    }

    /** Undo a logged expense (kept, marked void) with the reason. */
    public static function void(PDO $pdo, int $id, string $reason, int $uid, string $who, string $tz = ''): string
    {
        self::ensure($pdo);
        $who = self::clean($who, 80); $reason = self::clean($reason, 1000); $tz = self::clean($tz, 64);
        if ($uid <= 0 || $who === '') throw new RuntimeException('Sign in with your staff login first.');
        if ($reason === '') throw new RuntimeException('Say why it is voided: it is kept with the entry.');
        $st = $pdo->prepare('SELECT status FROM operating_expenses WHERE id = ?'); $st->execute([$id]);
        $cur = $st->fetchColumn();
        if ($cur === false) throw new RuntimeException('That entry is not there.');
        if ($cur === 'void') throw new RuntimeException('That entry is already voided.');
        $pdo->prepare("UPDATE operating_expenses SET status = 'void' WHERE id = ?")->execute([$id]);
        self::log($pdo, $id, 'void', $reason, $uid, $who, $tz);
        return 'Voided. The entry and its reason stay in the history with your name.';
    }

    /** Entries, newest first (logged and void). */
    public static function list(PDO $pdo, int $n = 200): array
    {
        self::ensure($pdo);
        $st = $pdo->query('SELECT * FROM operating_expenses ORDER BY paid_on DESC, id DESC LIMIT ' . max(1, min(500, $n)));
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** One entry's history, newest first. */
    public static function history(PDO $pdo, int $id, int $n = 20): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM operating_expenses_log WHERE expense_id = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $n))); $st->execute([$id]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Logged (not void) totals by month and category: month => category => usd, for the months given. */
    public static function totalsByCategory(PDO $pdo, array $months): array
    {
        self::ensure($pdo);
        $out = array_fill_keys($months, []);
        if (!$months) return $out;
        $from = end($months) . '-01'; $to = date('Y-m-01', strtotime($months[0] . '-01 +1 month'));
        $st = $pdo->prepare("SELECT DATE_FORMAT(paid_on, '%Y-%m') m, category, COALESCE(SUM(amount_micros), 0) c FROM operating_expenses WHERE status = 'logged' AND paid_on >= ? AND paid_on < ? GROUP BY m, category");
        $st->execute([$from, $to]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) if (isset($out[$r['m']])) $out[$r['m']][(string) $r['category']] = (int) $r['c'] / 1e6;
        return $out;
    }

    /** The known-expense checklist minus what is already logged (by vendor name, case-insensitive): the list left to log. */
    public static function toLog(PDO $pdo): array
    {
        self::ensure($pdo);
        $have = [];
        foreach ($pdo->query("SELECT DISTINCT vendor FROM operating_expenses WHERE status = 'logged'")->fetchAll(PDO::FETCH_COLUMN) as $v) $have[strtolower((string) $v)] = true;
        $left = [];
        foreach (self::KNOWN as $k) if (!isset($have[strtolower($k)])) $left[] = $k;
        return $left;
    }
}
>>>>>>> NEW

=== app/migrations/2026-12-10_operating_expenses.sql ===
<<<<<<< OLD
=======
-- #214: the operating-expense register (expenses Jason paid personally, logged as ledger entries). Safe to run twice (R11, R34).
CREATE TABLE IF NOT EXISTS operating_expenses (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, vendor VARCHAR(120) NOT NULL,
  paid_on DATE NOT NULL, amount_micros BIGINT NOT NULL DEFAULT 0, category VARCHAR(24) NOT NULL DEFAULT 'other', receipt VARCHAR(255) NOT NULL DEFAULT '',
  paid_by VARCHAR(80) NOT NULL DEFAULT 'Jason (personal)', source_note VARCHAR(1000) NOT NULL DEFAULT '', status VARCHAR(8) NOT NULL DEFAULT 'logged',
  uid INT NOT NULL DEFAULT 0, who VARCHAR(80) NOT NULL DEFAULT '', at DATETIME NOT NULL, tz VARCHAR(64) NOT NULL DEFAULT '',
  KEY paid_on (paid_on), KEY vendor (vendor)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS operating_expenses_log (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, expense_id INT UNSIGNED NOT NULL, at DATETIME NOT NULL,
  tz VARCHAR(64) NOT NULL DEFAULT '', uid INT NOT NULL DEFAULT 0, who VARCHAR(80) NOT NULL DEFAULT '', what VARCHAR(20) NOT NULL DEFAULT '',
  note VARCHAR(1000) NOT NULL DEFAULT '', KEY expense (expense_id, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
>>>>>>> NEW

=== app/lib/Bookkeeper.php ===
<<<<<<< OLD
        if (!$months) return ['spend' => $out, 'unmapped' => $unmapped];
        [$from] = self::bounds(end($months)); [, $to] = self::bounds($months[0]);
        try {
            $st = $pdo->prepare("SELECT DATE_FORMAT(at, '%Y-%m') m, service, COALESCE(SUM(usd_micros), 0) c FROM crawl_costs WHERE at >= ? AND at < ? GROUP BY m, service");
=======
        if (!$months) return ['spend' => $out, 'unmapped' => $unmapped, 'expenses' => []];
        [$from] = self::bounds(end($months)); [, $to] = self::bounds($months[0]);
        try {
            $st = $pdo->prepare("SELECT DATE_FORMAT(at, '%Y-%m') m, service, COALESCE(SUM(usd_micros), 0) c FROM crawl_costs WHERE at >= ? AND at < ? GROUP BY m, service");
>>>>>>> NEW
=== app/lib/Bookkeeper.php ===
<<<<<<< OLD
        foreach ($out as &$bySvc) { $bySvc = array_filter($bySvc, fn ($v) => $v > 0); arsort($bySvc); }
        unset($bySvc);
        return ['spend' => $out, 'unmapped' => array_filter($unmapped)];
=======
        foreach ($out as &$bySvc) { $bySvc = array_filter($bySvc, fn ($v) => $v > 0); arsort($bySvc); }
        unset($bySvc);
        $expenses = [];   // the operating-expense register's category totals per month (read only; #214)
        try { require_once __DIR__ . '/OperatingExpenses.php'; $expenses = OperatingExpenses::totalsByCategory($pdo, $months); } catch (Throwable $x) { $expenses = []; }
        return ['spend' => $out, 'unmapped' => array_filter($unmapped), 'expenses' => $expenses];
>>>>>>> NEW

=== app/admin/bookkeeper-console.php ===
<<<<<<< OLD
            elseif ($_POST['bk_do'] === 'add') $msg = Bookkeeper::addEntry(
=======
            elseif ($_POST['bk_do'] === 'exp_add') { require_once __DIR__ . '/../lib/OperatingExpenses.php'; $msg = OperatingExpenses::add($pdo, (string) ($_POST['vendor'] ?? ''), (string) ($_POST['paid_on'] ?? ''), (string) ($_POST['amount'] ?? ''), (string) ($_POST['category'] ?? ''), (string) ($_POST['receipt'] ?? ''), (string) ($_POST['note'] ?? ''), $uid, $who, $tz); }
            elseif ($_POST['bk_do'] === 'exp_void') { require_once __DIR__ . '/../lib/OperatingExpenses.php'; $msg = OperatingExpenses::void($pdo, (int) ($_POST['id'] ?? 0), (string) ($_POST['note'] ?? ''), $uid, $who, $tz); }
            elseif ($_POST['bk_do'] === 'add') $msg = Bookkeeper::addEntry(
>>>>>>> NEW
=== app/admin/bookkeeper-console.php ===
<<<<<<< OLD
    return $h . '<script>(function(){var z="";
=======
    // 4. operating expenses Jason paid personally (#214): ledger entries only, no money moves
    require_once __DIR__ . '/../lib/OperatingExpenses.php';
    $xl = OperatingExpenses::list($pdo); $left = OperatingExpenses::toLog($pdo);
    $catOpts = ''; foreach (OperatingExpenses::CATEGORIES as $ck => $cw) $catOpts .= '<option value="' . $e($ck) . '">' . $e($cw) . '</option>';
    $body = '<p class="ak-note" style="margin:0">Expenses Jason paid from personal funds, logged so the books and the expense schedule are true. A ledger entry only: no money moves and nothing is posted to QuickBooks.</p>';
    $body .= $left ? '<p data-tv-keep data-tv-status="bad" data-tv-label="Left to log:">' . $e(implode(', ', $left)) . '</p>' : '<p data-tv-keep data-tv-status="ok" data-tv-label="Left to log:">Every known expense is logged.</p>';
    $body .= str_replace('<button class="ak-b go"', '<button class="ak-b go" data-confirm="Log this expense in the ledger? No money moves."', $form('exp_add',
        '<input class="ak-in" name="vendor" placeholder="Paid to (vendor)" aria-label="Vendor" maxlength="120"><input class="ak-in" name="paid_on" placeholder="Date paid, 2026-12-03" aria-label="Date paid" maxlength="10">'
        . '<input class="ak-in" name="amount" inputmode="decimal" placeholder="Amount, like 9.60" aria-label="Amount in dollars"><select class="ak-in" name="category" aria-label="Category">' . $catOpts . '</select>'
        . '<input class="ak-in" name="receipt" placeholder="Receipt reference" aria-label="Receipt reference" maxlength="255"><textarea class="ak-in" name="note" data-spell placeholder="Source note: where the figure comes from" aria-label="Source note" maxlength="1000"></textarea>', 'Log the expense'));
    $tot = OperatingExpenses::totalsByCategory($pdo, $months); $rows = [];
    foreach ($months as $m) foreach ($tot[$m] ?? [] as $ck => $v) $rows[] = [$e(Bookkeeper::monthWord($m)), $e(OperatingExpenses::CATEGORIES[$ck] ?? $ck), $e($usd($v))];
    $body .= $rows ? $table(['Month', 'Category', 'Total'], $rows) : '<p class="ak-note">No expenses logged in these months.</p>';
    $rows = [];
    foreach ($xl as $x) {
        $void = $x['status'] === 'void';
        $rows
