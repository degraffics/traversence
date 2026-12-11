PLAN:
- Root cause: the seeds run on a harness DB that may already hold rows from earlier runs; `m1-seed.php` already DELETEs from order tables but is not guarded per table, so a missing table (order_feedback, never created by `rulings-seed.php`) aborts the foreach; `m1b-seed.php` only clears its own three tables.
- rulings-seed.php: add CREATE TABLE IF NOT EXISTS for order_files, order_vendor_bills, order_feedback, plus an information_schema-guarded ALTER helper (R34) for columns that older harness DBs lack (order_files.kind, order_vendor_bills.qb_account and the rest, orders.delivery/received_at, order_lines.ship_style). Truncate the three new tables with the other tables.
- m1-seed.php: wrap each DELETE in try/catch so a missing table cannot abort the seed, and add order_vendor_bills and order_files to the set it empties.
- m1b-seed.php: delete the same set of order tables again (each in try/catch) before seeding.
- README.md: one index line for the seed behaviour.
- m1.php, m1.cjs, m1b.php, m1b.cjs, collect-balance.cjs, complete-owed.cjs: no change (counts already match the seeds, per the ticket).
- Assumes: the live columns of order_files, order_vendor_bills and order_feedback are those used by the INSERTs in VendorBills.php, ClientOrders and the ui. I was not given those files, so the columns below are the ones the carried tests and seeds touch.
- Assumes: the column types in the ALTER helper (VARCHAR for kind, qb_account, qb_bill_id, qb_env; TEXT for answers and why) match the live migrations.
- Not changed: tests under tools/ and faq.md are written by the applying session.

FILES:
tools/order-tests/rulings-seed.php @ 219c32957d9aac79
tools/order-tests/m1-seed.php @ 8735ec7107c1b151
tools/order-tests/m1b-seed.php @ 6995c0902ce33ca8
tools/order-tests/README.md @ be3af6adac6dc11b

CHANGES:
=== tools/order-tests/rulings-seed.php ===
<<<<<<< OLD
$pdo = Database::connection();
foreach (['orders', 'order_lines', 'order_ledger', 'order_events', 'order_proofs', 'order_projects', 'order_work_orders', 'order_work_order_log', 'qr_issued', 'order_line_parts'] as $t) { try { $pdo->exec("TRUNCATE TABLE $t"); } catch (Throwable) {} }
=======
$pdo = Database::connection();
// R34: no IF NOT EXISTS inside ALTER TABLE on Bluehost's MySQL; guard each added column with information_schema
$addCol = function (string $table, string $col, string $def) use ($pdo): void {
    $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $q->execute([$table, $col]);
    if (!(int) $q->fetchColumn()) { try { $pdo->exec("ALTER TABLE $table ADD COLUMN $col $def"); } catch (Throwable) {} }
};
$pdo->exec("CREATE TABLE IF NOT EXISTS order_files (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, line_id INT NULL, kind VARCHAR(20) DEFAULT '', file_name VARCHAR(160) DEFAULT '', mime VARCHAR(60) DEFAULT '', created_by INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE IF NOT EXISTS order_vendor_bills (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, wo_id INT NULL, vendor VARCHAR(120) DEFAULT '', status VARCHAR(20) DEFAULT 'recorded', bill_no VARCHAR(60) DEFAULT '', bill_date DATE NULL, due_date DATE NULL, po VARCHAR(60) DEFAULT '',
  amount_cents INT DEFAULT 0, total_cents INT DEFAULT 0, source VARCHAR(20) DEFAULT 'typed', qb_bill_id VARCHAR(40) NULL, qb_env VARCHAR(20) DEFAULT '', created_by INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE IF NOT EXISTS order_feedback (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, rating INT DEFAULT 0, comment TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$addCol('order_files', 'kind', "VARCHAR(20) DEFAULT ''");
$addCol('order_vendor_bills', 'qb_account', "VARCHAR(120) DEFAULT ''");
$addCol('order_vendor_bills', 'qb_error', "VARCHAR(300) DEFAULT ''");
$addCol('order_vendor_bills', 'answers', 'TEXT NULL');
$addCol('order_vendor_bills', 'why', 'TEXT NULL');
$addCol('order_vendor_bills', 'tax_cents', 'INT DEFAULT 0');
$addCol('order_vendor_bills', 'ship_cents', 'INT DEFAULT 0');
$addCol('order_vendor_bills', 'ship_via', "VARCHAR(80) DEFAULT ''");
$addCol('orders', 'delivery', "VARCHAR(20) DEFAULT ''");
$addCol('orders', 'received_at', 'DATETIME NULL');
$addCol('order_lines', 'ship_style', "VARCHAR(20) DEFAULT ''");
foreach (['orders', 'order_lines', 'order_ledger', 'order_events', 'order_proofs', 'order_projects', 'order_work_orders', 'order_work_order_log', 'qr_issued', 'order_line_parts', 'order_files', 'order_vendor_bills', 'order_feedback'] as $t) { try { $pdo->exec("TRUNCATE TABLE $t"); } catch (Throwable) {} }
>>>>>>> NEW

=== tools/order-tests/m1-seed.php ===
<<<<<<< OLD
foreach (['orders', 'order_lines', 'order_ledger', 'order_events', 'order_proofs', 'order_work_orders', 'order_feedback'] as $t) $pdo->exec("DELETE FROM $t");
=======
foreach (['orders', 'order_lines', 'order_ledger', 'order_events', 'order_proofs', 'order_work_orders', 'order_feedback', 'order_vendor_bills', 'order_files', 'order_projects', 'order_work_order_log', 'order_line_parts', 'qr_issued'] as $t) { try { $pdo->exec("DELETE FROM $t"); } catch (Throwable) {} }
>>>>>>> NEW

=== tools/order-tests/m1b-seed.php ===
<<<<<<< OLD
foreach (['order_vendor_bills', 'order_files', 'qb_settings_log'] as $t) { try { $pdo->exec("DELETE FROM $t"); } catch (Throwable) {} }
=======
foreach (['orders', 'order_lines', 'order_ledger', 'order_events', 'order_proofs', 'order_work_orders', 'order_feedback', 'order_vendor_bills', 'order_files', 'qb_settings_log'] as $t) { try { $pdo->exec("DELETE FROM $t"); } catch (Throwable) {} }
$pdo->exec('ALTER TABLE orders AUTO_INCREMENT = 1');
>>>>>>> NEW

=== tools/order-tests/README.md ===
<<<<<<< OLD
## Index (moved from the root README, 2026-11-28)
=======
Seeds: `rulings-seed.php` makes every order table it needs (order_files, order_vendor_bills, order_feedback too) and adds missing columns behind an information_schema guard; `m1-seed.php` and `m1b-seed.php` empty every order table first, so rows left by an earlier run never reach a suite's counts.

## Index (moved from the root README, 2026-11-28)
>>>>>>> NEW

One catch: m1b-seed.php re-runs m1-seed.php through `require`, and my DELETE there already empties the order tables, so the m1b DELETE is only a safeguard when m1b-seed is run on its own. The AUTO_INCREMENT reset in m1b-seed.php is also redundant (m1-seed.php already does it), but it is harmless.
