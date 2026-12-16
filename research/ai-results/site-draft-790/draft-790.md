PLAN:
Release 1 of the expense register: a new ExpenseRegister class (self-creating tables, add, void, list, permissions), a new admin console function, a new Expenses section, and the FAQ.
Assumes: Bookkeeper::REVIEW exists as [action, rule] beside Bookkeeper::VIEW (only VIEW was given), and I use VIEW for both view and edit, with its department ['fin'] (the CFO's lane), because REVIEW's shape was not carried.
Assumes: Access::can(string $action, array $rule) returns [bool, string], as used in sections.php.
Assumes: Auth::currentUserId() returns the id or null, as used in sections.php.
Assumes: the DB column names `id` and `created_at` are free to use; the id is AUTO_INCREMENT.
Assumes: app/lib/staging-tables.php (not given) must class the two new tables in this release (R14 staging). I cannot edit it here, so the applying session adds expense_register and expense_register_log to the "records" list, plus the test under tools/ and the FAQ entry (faq.md is only a stub; entries are files under app/ui/faq/, written by the session that applies this).
Assumes: admin API/POST handling lives in the console itself, as in identity-console.php; no separate API file.
No money moves, no QuickBooks call, no migration file (tables self-create, safe twice, R11/R34).
Limit: amount ceiling and the vendor and receipt length caps are fixed schema facts (column sizes), not behaviour thresholds; the amount only has to be positive.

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
// app/lib/ExpenseRegister.php: operating expenses Jason paid personally (Work-queue #214, release 1).
// Moves no money and posts nothing to QuickBooks. A void keeps the row (never deleted); undo = void.
declare(strict_types=1);

final class ExpenseRegister
{
    public const CATEGORIES = ['Software', 'Hosting', 'Domains', 'Email', 'Services', 'Other'];
    public const PAID_BY = ['Jason'];

    public static function ensure(PDO $pdo): void
    {
        static $done = false;
        if ($done) return;
        $pdo->exec("CREATE TABLE IF NOT EXISTS " . Database::t('expense_register') . " (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            vendor VARCHAR(120) NOT NULL, spent_on DATE NOT NULL, amount_cents INT NOT NULL, category VARCHAR(40) NOT NULL,
            receipt_ref VARCHAR(160) NOT NULL DEFAULT '', paid_by VARCHAR(80) NOT NULL DEFAULT 'Jason',
            voided_at DATETIME NULL, voided_by INT NOT NULL DEFAULT 0, voided_reason VARCHAR(255) NOT NULL DEFAULT '',
            created_by INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, KEY spent (spent_on)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS " . Database::t('expense_register_log') . " (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            expense_id INT UNSIGNED NOT NULL, what VARCHAR(20) NOT NULL, uid INT NOT NULL DEFAULT 0, note VARCHAR(255) NOT NULL DEFAULT '',
            at DATETIME NOT NULL, KEY ex (expense_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $done = true;
    }

    public static function mayView(): array { return Access::can(Bookkeeper::VIEW[0], Bookkeeper::VIEW[1]); }
    public static function mayEdit(): array { return Access::can(Bookkeeper::VIEW[0], Bookkeeper::VIEW[1]); }

    /** @return int the new id; throws InvalidArgumentException on bad input. */
    public static function add(PDO $pdo, array $in, int $uid): int
    {
        self::ensure($pdo);
        $vendor = trim((string) ($in['vendor'] ?? ''));
        $date = (string) ($in['spent_on'] ?? '');
        $cat = (string) ($in['category'] ?? '');
        $by = trim((string) ($in['paid_by'] ?? '')) ?: 'Jason';
        $amt = (float) str_replace([',', '$'], '', (string) ($in['amount'] ?? ''));
        $cents = (int) round($amt * 100);
        if ($vendor === '' || mb_strlen($vendor) > 120) throw new InvalidArgumentException('Give the vendor (up to 120 characters).');
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) throw new InvalidArgumentException('Give the date the money was spent.');
        if ($cents <= 0) throw new InvalidArgumentException('The amount must be more than zero.');
        if (!in_array($cat, self::CATEGORIES, true)) throw new InvalidArgumentException('Choose a category.');
        $ref = mb_substr(trim((string) ($in['receipt_ref'] ?? '')), 0, 160);
        $pdo->prepare('INSERT INTO ' . Database::t('expense_register') . ' (vendor, spent_on, amount_cents, category, receipt_ref, paid_by, created_by, created_at) VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())')
            ->execute([$vendor, $date, $cents, $cat, $ref, mb_substr($by, 0, 80), $uid]);
        $id = (int) $pdo->lastInsertId();
        self::log($pdo, $id, 'added', $uid, '');
        return $id;
    }

    /** Undo = void: the row is kept, marked. */
    public static function void(PDO $pdo, int $id, string $reason, int $uid): void
    {
        self::ensure($pdo);
        $reason = trim($reason);
        if ($reason === '') $reason = 'Voided';
        $st = $pdo->prepare('UPDATE ' . Database::t('expense_register') . ' SET voided_at = UTC_TIMESTAMP(), voided_by = ?, voided_reason = ? WHERE id = ? AND voided_at IS NULL'); // data_reason: undo an entry by voiding it, never deleting
        $st->execute([$uid, mb_substr($reason, 0, 255), $id]);
        if ($st->rowCount() < 1) throw new InvalidArgumentException('That expense is already voided or does not exist.');
        self::log($pdo, $id, 'voided', $uid, $reason);
    }

    public static function list(PDO $pdo): array
    {
        self::ensure($pdo);
        return $pdo->query('SELECT * FROM ' . Database::t('expense_register') . ' ORDER BY spent_on DESC, id DESC LIMIT 500')->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function log(PDO $pdo, int $id, string $what, int $uid, string $note): void
    {
        $pdo->prepare('INSERT INTO ' . Database::t('expense_register_log') . ' (expense_id, what, uid, note, at) VALUES (?,?,?,?,UTC_TIMESTAMP())')
            ->execute([$id, $what, $uid, mb_substr($note, 0, 255)]);
    }
}
>>>>>>> NEW

=== app/admin/expenses-console.php ===
<<<<<<< OLD
=======
<?php
// app/admin/expenses-console.php: Back-Office -> Expenses (Work-queue #214). Log and void personal-paid operating expenses.
declare(strict_types=1);
require_once __DIR__ . '/../lib/ExpenseRegister.php';

function tv_admin_mod_expenses(PDO $pdo): string
{
    $e = 'tv_w_e';
    ExpenseRegister::ensure($pdo);
    [$canView, $whyView] = ExpenseRegister::mayView();
    if (!$canView) return '<div class="ak-card"><p class="ak-note">' . $e($whyView) . '</p></div>';
    [$can, $why] = ExpenseRegister::mayEdit();
    $csrf = (string) ($_SESSION['csrf_token'] ?? ''); $uid = (int) (Auth::currentUserId() ?? 0); $msg = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !empty($_POST['exp']) && hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
        try {
            if (!$can) throw new RuntimeException($why);
            if ($_POST['exp'] === 'add') { ExpenseRegister::add($pdo, $_POST, $uid); $msg = '<p class="ak-flash" role="status" data-tv-flash="ok">Expense logged.</p>'; }
            elseif ($_POST['exp'] === 'void') { ExpenseRegister::void($pdo, (int) ($_POST['id'] ?? 0), (string) ($_POST['reason'] ?? ''), $uid); $msg = '<p class="ak-flash" role="status" data-tv-flash="ok">Voided. It stays in the register, struck through.</p>'; }
        } catch (InvalidArgumentException | RuntimeException $x) { $msg = '<p class="ak-flash bad" role="status" data-tv-flash="error">' . $e($x->getMessage()) . '</p>'; }
        catch (Throwable $x) { error_log('expenses: ' . $x->getMessage()); $msg = '<p class="ak-flash bad" role="status" data-tv-flash="error">That did not work: try again.</p>'; }
    }
    $dis = $can ? '' : ' disabled title="' . $e($why) . '"';
    $cats = implode('', array_map(fn ($c) => '<option>' . $e($c) . '</option>', ExpenseRegister::CATEGORIES));
    $h = $msg . '<p class="ak-note">Operating costs Jason pays personally. This register moves no money and posts nothing to QuickBooks yet.</p>'
        . '<form method="post" class="ak-ask ak-card tv-bleed"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="exp" value="add">'
        . '<label>Vendor<input class="ak-in" name="vendor" required maxlength="120"></label><label>Date<input class="ak-in" type="date" name="spent_on" required></label>'
        . '<label>Amount ($)<input class="ak-in" name="amount" inputmode="decimal" required></label><label>Category<select class="ak-in" name="category">' . $cats . '</select></label>'
        . '<label>Receipt ref<input class="ak-in" name="receipt_ref" maxlength="160"></label><label>Paid by<input class="ak-in" name="paid_by" value="Jason" maxlength="80"></label>'
        . '<div class="ak-acts"><button class="ak-b go"' . $dis . '>Log expense</button>' . ($can ? '' : '<span class="ak-why">' . $e($why) . '</span>') . '</div></form>';
    $rows = ExpenseRegister::list($pdo);
    if (!$rows) return $h . '<p class="ak-note">No expenses logged yet.</p>';
    $h .= '<div class="ak-card tv-bleed" style="overflow-x:auto"><table class="ak-tbl"><thead><tr><th>Date</th><th>Vendor</th><th>Category</th><th>Amount</th><th>Receipt</th><th>Paid by</th><th>Logged</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $v = $r['voided_at'] !== null;
        $s = $v ? ' style="text-decoration:line-through;opacity:.6"' : '';
        $h .= '<tr' . $s . '><td>' . $e((string) $r['spent_on']) . '</td><td>' . $e((string) $r['vendor']) . '</td><td>' . $e((string) $r['category']) . '</td><td>$' . number_format((int) $r['amount_cents'] / 100, 2) . '</td>'
            . '<td>' . $e((string) $r['receipt_ref']) . '</td><td>' . $e((string) $r['paid_by']) . '</td><td><time datetime="' . $e(gmdate('c', (int) strtotime((string) $r['created_at'] . ' UTC'))) . '" data-tv-time>' . $e((string) $r['created_at']) . '</time></td><td style="text-decoration:none">'
            . ($v ? '<small>Voided: ' . $e((string) $r['voided_reason']) . '</small>'
                : '<form method="post" style="margin:0"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="exp" value="void"><input type="hidden" name="id" value="' . (int) $r['id'] . '">'
                  . '<button class="ak-b" title="Undo (void)" data-confirm="Void this expense? It stays in the register, struck through." data-yes="Void" data-danger' . $dis . '>' . (function_exists('tv_icon') ? tv_icon('x', 'ak-svg') : '') . ' Undo</button></form>') . '</td></tr>';
    }
    return $h . '</tbody></table></div>';
}
>>>>>>> NEW

=== app/admin/manifests.php ===
<<<<<<< OLD
        'people' => $W('People', 'users', [['table', 'backoffice/members'], ['table', 'backoffice/staff']], ['/admin/people.php', '/admin/staff.php', '/admin/staff-profile.php']),
=======
        'expenses' => $W('Expenses', 'chart', [['html', 'tv_admin_mod_expenses']]),   // operating expenses Jason paid personally: log and void; posts nothing to QuickBooks yet (Work-queue #214)
        'people' => $W('People', 'users', [['table', 'backoffice/members'], ['table', 'backoffice/staff']], ['/admin/people.php', '/admin/staff.php', '/admin/staff-profile.php']),
>>>>>>> NEW

=== app/admin/sections.php ===
<<<<<<< OLD
require_once __DIR__ . '/bookkeeper-console.php';   // Back-Office → Money, the standalone Bookkeeper (Work-queue #184)
=======
require_once __DIR__ . '/bookkeeper-console.php';   // Back-Office → Money, the standalone Bookkeeper (Work-queue #184)
require_once __DIR__ . '/expenses-console.php';   // Back-Office → Expenses, the personal-paid expense register (Work-queue #214)
>>>>>>> NEW

QUESTIONS:
