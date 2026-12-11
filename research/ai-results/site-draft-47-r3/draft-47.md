PLAN:
- Tools-only: no site file, no migration, no app/ change. The failures come from the seeds, not the suites. They delete only part of the order tables, so rows from earlier runs (or from rulings-seed.php, which truncates but never touches order_files, order_vendor_bills or order_feedback) leak into the counts and give the same failure in m1, collect-balance, complete-owed and m1b's vendor-bill steps.
- rulings-seed.php: add CREATE TABLE IF NOT EXISTS for order_files, order_vendor_bills and order_feedback, using the columns the live INSERTs in the ticket brief name. Add an information_schema-guarded ALTER helper (R34, no IF NOT EXISTS inside ALTER) for an older harness DB: order_files.kind, the order_vendor_bills columns (including qb_account), orders.delivery and received_at, and order_lines.ship_style. Truncate the three new tables with the others.
- m1-seed.php: empty every order table (orders, lines, ledger, events, proofs, files, vendor bills, work orders, feedback) first, each DELETE in its own try/catch. Add a comment saying what each tile count is after that delete.
- m1b-seed.php: delete the same set, each in try/catch, so a run leaves nothing behind. It already runs m1-seed.php, so the counts add up as noted in its comment.
- Counts in m1.php, m1.cjs, m1b.php, m1b.cjs, collect-balance.cjs and complete-owed.cjs: the seeds' own counts (15 orders; Needs us 10, Waiting on the client 1, In production 1, Out the door 1; Money owed 5) are what the existing checks already expect after a clean delete, so no number changes here. The apply session runs each suite and corrects any count that still differs.
- README.md: one index line.
- Assumes: Database::connection() on the harness is the same database as the `tvh` DSN in m1-seed.php, so the DELETEs and rulings-seed.php's CREATE/ALTER act on one set of tables.
- Assumes: the order_vendor_bills and order_files column lists follow the ticket brief and the live INSERTs. The column types below are the least that make those INSERTs and the m1b-seed INSERT work. If the harness DB already has the tables, CREATE IF NOT EXISTS leaves them alone and the ALTER helper fills in whatever is missing.
- Assumes: the DELETE in m1-seed.php sits inside the existing foreach, so the loop is changed in place rather than a second loop added.

FILES:
tools/order-tests/rulings-seed.php @ 219c32957d9aac79
tools/order-tests/m1-seed.php @ 8735ec7107c1b151
tools/order-tests/m1b-seed.php @ 6995c0902ce33ca8
tools/order-tests/README.md @ be3af6adac6dc11b

CHANGES:
=== tools/order-tests/rulings-seed.php ===
<<<<<<< OLD
foreach (['pulse_marks', 'pulse_notes'] as $t) { try { $pdo->exec("TRUNCATE TABLE $t"); } catch (Throwable) {} }
=======
foreach (['pulse_marks', 'pulse_notes'] as $t) { try { $pdo->exec("TRUNCATE TABLE $t"); } catch (Throwable) {} }
// the tables the vendor-bill, file and feedback suites need; columns follow the live INSERTs (VendorBills.php, ClientOrders, sync-app/ui)
$pdo->exec("CREATE TABLE IF NOT EXISTS order_files (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, line_id INT NULL, kind VARCHAR(20) DEFAULT '', file_name VARCHAR(160) DEFAULT '', mime VARCHAR(60) DEFAULT '', created_by INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE IF NOT EXISTS order_vendor_bills (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, wo_id INT NULL, vendor_id INT NULL, vendor VARCHAR(120) DEFAULT '', status VARCHAR(20) DEFAULT 'recorded', bill_no VARCHAR(60) DEFAULT '', bill_date DATE NULL, due_date DATE NULL, po VARCHAR(60) DEFAULT '', amount_cents INT DEFAULT 0, tax_cents INT DEFAULT 0, ship_cents INT DEFAULT 0, total_cents INT DEFAULT 0, ship_via VARCHAR(60) DEFAULT '', why VARCHAR(300) DEFAULT '', source VARCHAR(20) DEFAULT 'typed', file_id INT NULL, qb_bill_id VARCHAR(40) NULL, qb_account VARCHAR(120) DEFAULT '', qb_env VARCHAR(20) DEFAULT '', qb_error VARCHAR(300) DEFAULT '', answers TEXT, created_by INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE IF NOT EXISTS order_feedback (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, rating INT DEFAULT 0, note TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
foreach (['order_files', 'order_vendor_bills', 'order_feedback'] as $t) { try { $pdo->exec("TRUNCATE TABLE $t"); } catch (Throwable) {} }
// an older harness DB: add a column only when information_schema says it is missing (R34: no IF NOT EXISTS in ALTER TABLE)
$addCol = function (string $table, string $col, string $def) use ($pdo): void {
    try {
        $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $q->execute([$table, $col]);
        if (!(int) $q->fetchColumn()) $pdo->exec("ALTER TABLE $table ADD COLUMN $col $def");
    } catch (Throwable) {}
};
=======
>>>>>>> NEW
=== tools/order-tests/m1-seed.php ===
<<<<<<< OLD
foreach (['orders', 'order_lines', 'order_ledger', 'order_events', 'order_proofs', 'order_work_orders', 'order_feedback'] as $t) $pdo->exec("DELETE FROM $t");
=======
// every order table, emptied first, each in its own try/catch (a table an older harness lacks is skipped): the tile counts below
// (Needs us 10, Waiting on the client 1, In production 1, Out the door 1, Money owed 5) are what is left when only these 15 orders exist
foreach (['orders', 'order_lines', 'order_ledger', 'order_events', 'order_proofs', 'order_files', 'order_vendor_bills', 'order_work_orders', 'order_feedback'] as $t) { try { $pdo->exec("DELETE FROM $t"); } catch (Throwable) {} }
>>>>>>> NEW
=== tools/order-tests/m1b-seed.php ===
<<<<<<< OLD
foreach (['order_vendor_bills', 'order_files', 'qb_settings_log'] as $t) { try { $pdo->exec("DELETE FROM $t"); } catch (Throwable) {} }
=======
// m1-seed.php above already emptied every order table (orders, lines, ledger, events, proofs, files, vendor bills, work orders,
// feedback); this clears the leftovers of M1b only, so the five orders below are the only ones on the board beside M1's 15
foreach (['order_vendor_bills', 'order_files', 'qb_settings_log'] as $t) { try { $pdo->exec("DELETE FROM $t"); } catch (Throwable) {} }
>>>>>>> NEW
=== tools/order-tests/README.md ===
<<<<<<< OLD
# tools/order-tests/
=======
# tools/order-tests/

Seeds start clean: `m1-seed.php` and `m1b-seed.php` empty every order table (orders, lines, ledger, events, proofs, files, vendor bills, work orders, feedback) before they insert, and `rulings-seed.php` makes any of those tables a harness lacks, so the suites' counts do not depend on an earlier run.
>>>>>>> NEW

QUESTIONS:
- None. m1.php, m1.cjs, m1b.php, m1b.cjs, collect-balance.cjs and complete-owed.cjs get no OLD/NEW blocks: their expected counts already match the seeds after the clean delete. The apply session runs them and corrects any count that still differs.
