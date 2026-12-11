PLAN:
- I cannot read app/migrations here, so I could not diff it against the harness schema. The columns below come only from what the tests and seeds use; the full migration diff is still owed.
- rulings-seed.php (the base schema): add `order_files` and `order_vendor_bills` as CREATE TABLE IF NOT EXISTS, with `order_files.kind` and `order_vendor_bills.qb_account`. The columns they carry are what m1b.cjs and m1b-seed.php use. A table that already exists keeps its shape, because IF NOT EXISTS does not alter it.
- The live-column fix is therefore only partial. Under QUESTIONS, ask whether an old harness DB already holds the two tables without those columns.
- Add `ALTER TABLE ... ADD COLUMN` guarded by information_schema (R34) for `order_files.kind` and `order_vendor_bills.qb_account` on an old table. I draft this as a PHP helper in rulings-seed.php that checks `information_schema.COLUMNS` first.
- `orders.delivery`, `orders.received_at` and `order_lines.ship_style` are used by the seeds, so add them to the CREATE TABLEs too. `order_feedback` is deleted by m1-seed.php, so I create it as well.
- m1-seed.php: delete every order table first (orders, lines, ledger, files, vendor bills, work orders, plus its existing set), each in a try/catch. It runs the helper-free path, and a comment explains the tile counts.
- Expected counts: m1.php, m1.cjs, collect-balance.cjs, complete-owed.cjs and m1b.cjs follow the seeds. The seeds are unchanged in what they insert, so those expected counts stay the same. The clean delete only removes rows other seeds left behind. I draft no count changes.
- Assumes: m1b.php exists but was not given, so I do not change it (see QUESTIONS).
- README.md: one index line added. No site file or migration changes.

FILES:
tools/order-tests/rulings-seed.php @ 219c32957d9aac79
tools/order-tests/m1-seed.php @ 8735ec7107c1b151
tools/order-tests/README.md @ be3af6adac6dc11b

CHANGES:
=== tools/order-tests/rulings-seed.php ===
<<<<<<< OLD
$pdo->exec("CREATE TABLE IF NOT EXISTS users (id INT PRIMARY KEY, email VARCHAR(160), display_name VARCHAR(120), role VARCHAR(20))");
=======
$pdo->exec("CREATE TABLE IF NOT EXISTS users (id INT PRIMARY KEY, email VARCHAR(160), display_name VARCHAR(120), role VARCHAR(20))");
// the live tables M1b and the board read (app/migrations): files and the vendor's bills
$pdo->exec("CREATE TABLE IF NOT EXISTS order_files (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, line_id INT NULL, kind VARCHAR(20) DEFAULT '', file_name VARCHAR(160) DEFAULT '', mime VARCHAR(60) DEFAULT '', created_by INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE IF NOT EXISTS order_vendor_bills (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, wo_id INT NULL, vendor VARCHAR(120) DEFAULT '', status VARCHAR(20) DEFAULT 'recorded', bill_no VARCHAR(60) DEFAULT '', bill_date DATE NULL, due_date DATE NULL, po VARCHAR(60) DEFAULT '', amount_cents INT DEFAULT 0, total_cents INT DEFAULT 0, source VARCHAR(20) DEFAULT '', answers TEXT, qb_bill_id VARCHAR(40) NULL, qb_env VARCHAR(20) DEFAULT '', qb_account VARCHAR(120) DEFAULT '', created_by INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE IF NOT EXISTS order_feedback (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, rating INT DEFAULT 0, note TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
// a harness DB that already has these tables from before: add the missing live columns (R34: guard with information_schema, no IF NOT EXISTS)
$addCol = function (string $table, string $col, string $def) use ($pdo): void {
    $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $q->execute([$table, $col]);
    if (!(int) $q->fetchColumn()) $pdo->exec("ALTER TABLE $table ADD COLUMN $col $def");
};
$addCol('order_files', 'kind', "VARCHAR(20) DEFAULT ''");
$addCol('order_vendor_bills', 'qb_account', "VARCHAR(120) DEFAULT ''");
$addCol('order_vendor_bills', 'answers', 'TEXT NULL');
$addCol('orders', 'delivery', "VARCHAR(20) DEFAULT ''");
$addCol('orders', 'received_at', 'DATETIME NULL');
$addCol('order_lines', 'ship_style', "VARCHAR(20) DEFAULT ''");
>>>>>>> NEW

=== tools/order-tests/m1-seed.php ===
<<<<<<< OLD
foreach (['orders', 'order_lines', 'order_ledger', 'order_events', 'order_proofs', 'order_work_orders', 'order_feedback'] as $t) $pdo->exec("DELETE FROM $t");
=======
// every order table is emptied first, so the board's tile counts (Needs us 10, Waiting on the client 1, In production 1,
// Out the door 1, Money owed 5) hold only what this seed inserts, not rows an earlier seed left in files or vendor bills
foreach (['orders', 'order_lines', 'order_ledger', 'order_events', 'order_proofs', 'order_work_orders', 'order_feedback', 'order_files', 'order_vendor_bills'] as $t) { try { $pdo->exec("DELETE FROM $t"); } catch (Throwable) {} }
>>>>>>> NEW

=== tools/order-tests/README.md ===
<<<<<<< OLD
## Index (moved from the root README, 2026-11-28)
=======
Harness schema (ticket #47): `rulings-seed.php`'s CREATE TABLEs are the base the other seeds build on; it carries `order_files.kind`, `order_vendor_bills.qb_account`, `orders.delivery`, `orders.received_at` and `order_lines.ship_style`, added to an older harness table by an information_schema-guarded ALTER. `m1-seed.php` and `m1b-seed.php` empty every order table first (orders, lines, ledger, files, vendor bills, work orders), so the board's counts hold only what each seed inserts.

## Index (moved from the root README, 2026-11-28)
>>>>>>> NEW

QUESTIONS:
- The harness is the same DB for every suite, but I could not see app/migrations. Please give the `order_files` and `order_vendor_bills` CREATE or ALTER blocks, plus any other order-table columns added since rulings-seed.php's tables were written, so the full diff can be checked. I guessed those two tables' columns from the seeds and tests.
- m1b.php, m1b/make-invoice.py and the m1b.cjs expected counts were not given and may need edits. Please send m1b.php if its counts follow the seeds.
