PLAN:
Assumes: Bookkeeper::VIEW and Bookkeeper::REVIEW are [action, rule] pairs, so Access::can(...Bookkeeper::VIEW) returns [bool, reason] (shape as seen in Access::can calls elsewhere).
Assumes: Auth::currentUserId() returns ?int (given).
Assumes: Access::staff() returns an array with a 'name' key or null, as used in decisions console.
Assumes: Access::can(string $action, array $rule): array{0:bool,1:string}.
Assumes: tv_icon(), tv_w_e() and TvAsk/data-confirm work as in other consoles.
ExpenseRegister::ensure() self-creates expense_register and expense_register_log (safe twice, R11/R34). Staging class (R14): the zip check wants it classed in app/lib/staging-tables.php, which I was not given, so apply session must add both tables there (records).
add() validates (vendor, date, amount > 0, category, paid_by) and logs. void() sets voided_at/by/reason and never deletes. The Void/Undo button is one action (undo = void). No money moves, no QuickBooks call (R29).
The console follows the bookkeeper-console shape: CSRF, greyed with reason, data-tv-flash, data-tv-time. Wired into manifests.php and sections.php. The FAQ goes in as a new file by the apply session (faq.md assembles from app/ui/faq/ files; not given here).
Tests and faq entry: apply session.
Limits: category list is a fixed set in code, not a limit.

FILES:
app/lib/ExpenseRegister.php @ new
app/admin/expenses-console.php @ new
app/admin/manifests.php @ 9dc3060cd9b5e975
app/admin/sections.php @ fe327866d7dc4d80

CHANGES:
=== app/lib/ExpenseRegister.php ===
<<<<<<< OLD
=======
<?php
// app/lib/ExpenseRegister.php: the operating-expense register, release 1 (Work-queue #214).
// Logs expenses Jason paid personally. Moves no money, posts nothing to QuickBooks.
declare(strict_types=1);

final class ExpenseRegister
{
    public const CATEGORIES = ['software' => 'Software and AI', 'hosting' => 'Hosting and servers', 'domains' => 'Domains', 'email' => 'Email and messaging', 'other' => 'Other'];

    public static function ensure(PDO $pdo): void
    {
        static $done = false;
        if ($done) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS " . Database::t('expense_register') . " (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, vendor VARCHAR(120) NOT NULL,
            spent_on DATE NOT NULL, amount_cents INT NOT NULL, category VARCHAR(20) NOT NULL DEFAULT 'other', receipt_ref VARCHAR(255) NOT NULL DEFAULT '',
            paid_by VARCHAR(80) NOT NULL DEFAULT '', voided_at DATETIME NULL, voided_by INT NOT NULL DEFAULT 0, voided_reason VARCHAR(255) NOT NULL DEFAULT '',
            created_by INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, KEY spent (spent_on)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS " . Database::t('expense_register_log') . " (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, expense_id INT UNSIGNED NOT NULL,
            what VARCHAR(20) NOT NULL, uid INT NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '', at DATETIME NOT NULL, KEY ex (expense_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $done = true;
    }

    public static function mayView(): array { return Access::can(Bookkeeper::VIEW[0], Bookkeeper::VIEW[1]); }
    public static function mayEdit(): array { return Access::can(Bookkeeper::REVIEW[0], Bookkeeper::REVIEW[1]); }

    private static function log(PDO $pdo, int $id, string $what, int $uid, string $note): void
    {
        $pdo->prepare('INSERT INTO ' . Database::t('expense_register_log') . ' (expense_id, what, uid, note, at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())')
            ->execute([$id, $what, $uid, mb_substr($note, 0, 255)]);
    }

    /** Logs one expense; returns its id. Throws InvalidArgumentException with a plain message. */
    public static function add(PDO $pdo, array $in, int $uid): int
    {
        self::ensure($pdo);
        $vendor = trim((string) ($in['vendor'] ?? ''));
        $date = trim((string) ($in['spent_on'] ?? ''));
        $cat = (string) ($in['category'] ?? '');
        $paid = trim((string) ($in['paid_by'] ?? ''));
        $amt = (string) ($in['amount'] ?? '');
        if ($vendor === '' || mb_strlen($vendor) > 120) throw new InvalidArgumentException('Give the vendor (up to 120 characters).');
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) throw new InvalidArgumentException('Give the date as year-month-day.');
        if (!isset(self::CATEGORIES[$cat])) throw new InvalidArgumentException('Choose a category.');
        if ($paid === '') throw new InvalidArgumentException('Say who paid it.');
        if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', trim($amt)) || (float) $amt <= 0) throw new InvalidArgumentException('Give the amount in dollars, more than zero.');
        $cents = (int) round((float) $amt * 100);
        $pdo->prepare('INSERT INTO ' . Database::t('expense_register') . ' (vendor, spent_on, amount_cents, category, receipt_ref, paid_by, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())')
            ->execute([$vendor, $date, $cents, $cat, mb_substr(trim((string) ($in['receipt_ref'] ?? '')), 0, 255), mb_substr($paid, 0, 80), $uid]);
        $id = (int) $pdo->lastInsertId();
        self::log($pdo, $id, 'add', $uid, $vendor . ' ' . $cents);
        return $id;
    }

    /** Voids (the undo); the row is kept. */
    public static function void(PDO $pdo, int $id, int $uid, string $reason): void
    {
        self::ensure($pdo);
        $reason = trim($reason) !== '' ? trim($reason) : 'Undone';
        $st = $pdo->prepare('UPDATE ' . Database::t('expense_register') . ' SET voided_at = UTC_TIMESTAMP(), voided_by = ?, voided_reason = ? WHERE id = ? AND voided_at IS NULL');   // data_reason: void keeps the row, never deletes
        $st->execute([$uid, mb_substr($reason, 0, 255), $id]);
        if ($st->rowCount() < 1) throw new InvalidArgumentException('That expense is already voided or not there.');
        self::log($pdo, $id, 'void', $uid, $reason);
    }

    public static function list(PDO $pdo, int $limit = 200): array
    {
        self::ensure($pdo);
        return $pdo->query('SELECT * FROM ' . Database::t('expense_register') . ' ORDER BY spent_on DESC, id DESC LIMIT ' . (int) $limit)->fetchAll(PDO::FETCH_ASSOC);
    }
}
>>>>>>> NEW

=== app/admin/expenses-console.php ===
<<<<<<< OLD
=======
<?php
// app/admin/expenses-console.php: Back-Office → Expenses, the register of expenses Jason paid personally (Work-queue #214).
declare(strict_types=1);
require_once __DIR__ . '/../lib/ExpenseRegister.php';

function tv_admin_mod_expenses(PDO $pdo): string
{
    $e = 'tv_w_e';
    [$canView, $whyView] = ExpenseRegister::mayView();
    if (!$canView) return '<div class="ak-card">' . $e($whyView) . '</div>';
    [$can, $why] = ExpenseRegister::mayEdit();
    $csrf = (string) ($_SESSION['csrf_token'] ?? ''); $msg = ''; $uid = (int) (Auth::currentUserId() ?? 0);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !empty($_POST['exp']) && hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
        try {
            if (!$can) throw new RuntimeException($why);
            if ($_POST['exp'] === 'add') { ExpenseRegister::add($pdo, $_POST, $uid); $msg = '<p class="ak-flash" role="status" data-tv-flash="ok">Logged. It moves no money and posts nothing to QuickBooks.</p>'; }
            elseif ($_POST['exp'] === 'void') { ExpenseRegister::void($pdo, (int) ($_POST['id'] ?? 0), $uid, (string) ($_POST['reason'] ?? '')); $msg = '<p class="ak-flash" role="status" data-tv-flash="ok">Undone: it is struck in the register and kept.</p>'; }
        } catch (InvalidArgumentException | RuntimeException $x) { $msg = '<p class="ak-flash bad" role="status" data-tv-flash="error">' . $e($x->getMessage()) . '</p>'; }
        catch (Throwable $x) { error_log('expenses: ' . $x->getMessage()); $msg = '<p class="ak-flash bad" role="status" data-tv-flash="error">That did not work: try again.</p>'; }
    }
    $dis = $can ? '' : ' disabled title="' . $e($why) . '"';
    $opts = ''; foreach (ExpenseRegister::CATEGORIES as $k => $l) $opts .= '<option value="' . $k . '">' . $e($l) . '</option>';
    $h = $msg . '<p class="ak-note">Operating costs Jason pays personally (Claude Max, Railway, Name.com, Fly.io, Bluehost…), logged so the books are true. This register moves no money and posts nothing to QuickBooks yet.' . ($can ? '' : ' <b>' . $e($why) . '</b>') . '</p>'
        . '<form method="post" class="ak-card tv-bleed ak-ask"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="exp" value="add">'
        . '<label>Vendor<input class="ak-in" name="vendor" maxlength="120" required' . $dis . '></label>'
        . '<label>Date<input class="ak-in" type="date" name="spent_on" value="' . $e(date('Y-m-d')) . '" required' . $dis . '></label>'
        . '<label>Amount ($)<input class="ak-in" name="amount" inputmode="decimal" required' . $dis . '></label>'
        . '<label>Category<select class="ak-in" name="category"' . $dis . '>' . $opts . '</select></label>'
        . '<label>Receipt reference<input class="ak-in" name="receipt_ref" maxlength="255"' . $dis . '></label>'
        . '<label>Paid by<input class="ak-in" name="paid_by" maxlength="80" value="Jason" required' . $dis . '></label>'
        . '<div class="ak-acts"><button class="ak-b go"' . $dis . '>Log the expense</button></div></form>';
    $rows = ExpenseRegister::list($pdo);
    if (!$rows) return $h . '<p class="ak-note">Nothing logged yet.</p>';
    $h .= '<div class="ak-card tv-bleed" style="overflow-x:auto"><table class="ak-tbl"><thead><tr><th>Date</th><th>Vendor</th><th>Category</th><th>Amount</th><th>Paid by</th><th>Receipt</th><th>Logged</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $v = $r['voided_at'] !== null;
        $s = $v ? ' style="text-decoration:line-through;opacity:.6"' : '';
        $h .= '<tr' . $s . '><td>' . $e((string) $r['spent_on']) . '</td><td>' . $e((string) $r['vendor']) . '</td><td>' . $e(ExpenseRegister::CATEGORIES[$r['category']] ?? (string) $r['category']) . '</td>'
            . '<td>$' . number_format((int) $r['amount_cents'] / 100, 2) . '</td><td>' . $e((string) $r['paid_by']) . '</td><td>' . $e((string) $r['receipt_ref']) . '</td>'
            . '<td><time datetime="' . $e(gmdate('c', (int) strtotime((string) $r['created_at'] . ' UTC'))) . '" data-tv-time>' . $e((string) $r['created_at']) . ' UTC</time></td><td>';
        if ($v) $h .= '<small class="ak-note">Voided: ' . $e((string) $r['voided_reason']) . '</small>';
        else $h .= '<form method="post" style="margin:0"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="exp" value="void"><input type="hidden" name="id" value="' . (int) $r['id'] . '">'
            . '<button class="ak-b" title="Undo (void)" aria-label="Undo (void) this expense" data-confirm="Undo this expense? It is struck through and kept." data-yes="Undo" data-danger' . $dis . '>' . tv_icon('x', 'ak-svg') . '</button></form>';
        $h .= '</td></tr>';
    }
    return $h . '</tbody></table></div>';
}
>>>>>>> NEW

=== app/admin/manifests.php ===
<<<<<<< OLD
        'people' => $W('People', 'users', [['table', 'backoffice/members'], ['table', 'backoffice/staff']], ['/admin/people.php', '/admin/staff.php', '/admin/staff-profile.php']),
=======
        'expenses' => $W('Expenses', 'chart', [['html', 'tv_admin_mod_expenses']]),   // the operating-expense register: what Jason paid personally, logged and voidable; posts nothing to QuickBooks yet (Work-queue #214)
        'people' => $W('People', 'users', [['table', 'backoffice/members'], ['table', 'backoffice/staff']], ['/admin/people.php', '/admin/staff.php', '/admin/staff-profile.php']),
>>>>>>> NEW

=== app/admin/sections.php ===
<<<<<<< OLD
require_once __DIR__ . '/bookkeeper-console.php';   // Back-Office → Money, the standalone Bookkeeper (Work-queue #184)
=======
require_once __DIR__ . '/bookkeeper-console.php';   // Back-Office → Money, the standalone Bookkeeper (Work-queue #184)
require_once __DIR__ . '/expenses-console.php';   // Back-Office → Expenses, the register of what Jason paid personally (Work-queue #214)
>>>>>>> NEW

QUESTIONS:
