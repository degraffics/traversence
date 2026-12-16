<?php
// tools/money-review-tests/client-payment-once.php <root> (#759, #727 M15; R29): a client-order payment recorded by our team is
// posted once and never lost; the card path keeps its ledger row. <root>/app/lib is the live lib with the release's files over it,
// and Database::envPath() reads a .env two folders above <root> (DB_* of a database of its own: the tables are dropped and remade).
// Mail is a stub written over <root>/app/lib/Mailer.php; QuickBooks is QB_ENV=mock: no real call, no money moves.
declare(strict_types=1);
$root = rtrim($argv[1], '/');
putenv('QB_ENV=mock');
file_put_contents($root . '/app/lib/Mailer.php', '<?php class Mailer { public static array $sent = []; public static function send($to, $s, $b, $n = "") { self::$sent[] = [$to, $s, $b]; return true; } }');
foreach (['Database', 'Mailer', 'Orders', 'ClientOrders', 'WorkOrders', 'QrIssue', 'Pulse'] as $c) require_once "$root/app/lib/$c.php";
require_once $root . '/app/admin/Workflow.php'; require_once $root . '/app/admin/Access.php';
$pdo = Database::connection();
$ok = 0; $bad = 0;
function t(string $name, bool $c) { global $ok, $bad; echo ($c ? 'ok   ' : 'FAIL ') . $name . "\n"; $c ? $ok++ : $bad++; }
function thrown(callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } }
$tables = 'orders, order_lines, order_ledger, order_events, order_proofs, order_projects, order_work_orders, qr_issued, users, order_work_order_log, order_feedback, vendor_orders, admin_permissions, order_line_parts, pulse_marks, pulse_notes';
$pdo->exec("DROP TABLE IF EXISTS $tables");
$pdo->exec("CREATE TABLE orders (id INT AUTO_INCREMENT PRIMARY KEY, created_by INT NULL, user_id INT NULL, guest_key CHAR(64) NULL, status VARCHAR(20), stage VARCHAR(20) DEFAULT '',
  review VARCHAR(20) DEFAULT '', pay_mode VARCHAR(20) DEFAULT 'full', deposit_pct INT DEFAULT 0, deposit_cents INT DEFAULT 0, subtotal_cents INT DEFAULT 0,
  tax_cents INT DEFAULT 0, total_cents INT DEFAULT 0, invoice_id VARCHAR(20) NULL, invoice_no VARCHAR(20) DEFAULT '', qb_env VARCHAR(20) DEFAULT '', note VARCHAR(300) DEFAULT '',
  bill_name VARCHAR(120) DEFAULT 'Pat Client', bill_email VARCHAR(160) DEFAULT 'pat@example.com', client_company VARCHAR(120) DEFAULT '', client_phone VARCHAR(40) DEFAULT '', tracking VARCHAR(160) DEFAULT '',
  bill_street VARCHAR(160) DEFAULT '', bill_city VARCHAR(80) DEFAULT '', bill_state VARCHAR(40) DEFAULT '', bill_zip VARCHAR(12) DEFAULT '',
  ship_name VARCHAR(120) DEFAULT '', ship_street VARCHAR(160) DEFAULT '', ship_city VARCHAR(80) DEFAULT '', ship_state VARCHAR(40) DEFAULT '', ship_zip VARCHAR(12) DEFAULT '',
  paid_at DATETIME NULL, approved_at DATETIME NULL, approved_name VARCHAR(160) DEFAULT '', sent_at DATETIME NULL, expires_at DATETIME NULL, access_token CHAR(40) DEFAULT 'tok', notify_progress TINYINT DEFAULT 1,
  updated_at DATETIME NULL, created_at DATETIME NULL, order_no VARCHAR(20) NULL, pay_method VARCHAR(20) DEFAULT '', pay_report VARCHAR(80) DEFAULT '', due_terms VARCHAR(20) DEFAULT 'receipt', due_date DATE NULL, po_number VARCHAR(60) DEFAULT '')");
$pdo->exec("CREATE TABLE order_lines (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, product VARCHAR(20), product_id INT NULL, ref_id INT NULL, title VARCHAR(160), qty INT DEFAULT 1,
  unit_cents INT DEFAULT 0, options TEXT, note VARCHAR(300) DEFAULT '', service_type VARCHAR(20) DEFAULT '', status VARCHAR(20) DEFAULT 'open', item_status VARCHAR(30) DEFAULT '', tracking VARCHAR(160) DEFAULT '',
  project_id INT NULL, collateral_id INT NULL, position INT DEFAULT 0, ship_to VARCHAR(40) DEFAULT '', approved_at DATETIME NULL, created_at DATETIME NULL)");
$pdo->exec("CREATE TABLE order_projects (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, title VARCHAR(120), position INT DEFAULT 0, created_at DATETIME NULL)");
$pdo->exec("CREATE TABLE order_ledger (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, kind VARCHAR(30), amount_cents INT, method VARCHAR(30), qb_ref VARCHAR(60), note VARCHAR(300),
  actor_user_id INT NULL, request_key VARCHAR(80), created_at DATETIME DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY (request_key))");
$pdo->exec("CREATE TABLE order_events (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, line_id INT NULL, event VARCHAR(40), note TEXT, actor_user_id INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE order_proofs (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, line_id INT, version INT DEFAULT 1, file_name VARCHAR(160), mime VARCHAR(60), status VARCHAR(20) DEFAULT 'waiting',
  kind VARCHAR(10) DEFAULT 'proof', reuse_of INT NULL, created_by INT NULL, decided_at DATETIME NULL)");
$pdo->exec("CREATE TABLE order_work_orders (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, wo_no VARCHAR(20), vendor VARCHAR(120), vendor_email VARCHAR(160), vendor_id INT NULL,
  line_ids VARCHAR(200) DEFAULT '', files TEXT, ship_to VARCHAR(400) DEFAULT '', due_on DATE NULL, due_time TIME NULL, note TEXT, token CHAR(40) DEFAULT '', expires_at DATETIME NULL,
  created_by INT NULL, status VARCHAR(20) DEFAULT 'draft', status_at DATETIME NULL, delivery VARCHAR(20) DEFAULT '', po_no VARCHAR(60) DEFAULT '', project VARCHAR(160) DEFAULT '',
  cost_cents INT NULL, cost_state VARCHAR(20) DEFAULT '', parts TEXT, sent_at DATETIME NULL, opened_at DATETIME NULL, carrier VARCHAR(30) DEFAULT '', tracking VARCHAR(160) DEFAULT '',
  job_no VARCHAR(60) DEFAULT '', accepted_by VARCHAR(120) DEFAULT '', promised_on DATE NULL, vendor_note TEXT, received_by VARCHAR(120) DEFAULT '', received_on DATE NULL, receive_note TEXT, reprint_of INT NULL)");
$pdo->exec("CREATE TABLE order_work_order_log (id INT AUTO_INCREMENT PRIMARY KEY, wo_id INT, status VARCHAR(20), note TEXT, by_vendor TINYINT DEFAULT 0, staff_id INT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE qr_issued (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, status VARCHAR(20), issued_at DATETIME NULL, user_id INT NULL, guest_key CHAR(64) NULL)");
$pdo->exec("CREATE TABLE order_line_parts (id INT AUTO_INCREMENT PRIMARY KEY, line_id INT, title VARCHAR(160), qty INT DEFAULT 1, unit_cents INT DEFAULT 0, cost_cents INT DEFAULT 0, position INT DEFAULT 0, created_at DATETIME NULL)");
$pdo->exec("CREATE TABLE users (id INT PRIMARY KEY, email VARCHAR(160), display_name VARCHAR(120), role VARCHAR(20))"); $pdo->exec("INSERT INTO users VALUES (1, 'staff@example.com', 'Staff', 'admin')");
$order = function (int $total = 10000) use ($pdo): int {
    $pdo->prepare("INSERT INTO orders (created_by, status, total_cents, subtotal_cents, invoice_id, invoice_no, approved_at) VALUES (1, 'pending', ?, ?, '', '', NOW())")->execute([$total, $total]);
    return (int) $pdo->lastInsertId();
};
$rows = fn (int $o) => (int) $pdo->query("SELECT COUNT(*) FROM order_ledger WHERE order_id = $o")->fetchColumn();
$paid = fn (int $o) => Orders::money($pdo, $o)['paid'];

// #759: the same submission twice posts once (with the form's token)
$o = $order(); ClientOrders::recordPayment($pdo, $o, 2500, 'check', '1001', 1, false, 'tok-abc'); ClientOrders::recordPayment($pdo, $o, 2500, 'check', '1001', 1, false, 'tok-abc');
t('the same submission twice (same token) posts once', $rows($o) === 1 && $paid($o) === 2500);
// two identical real payments entered separately are both kept (different tokens, or none and not seconds apart)
ClientOrders::recordPayment($pdo, $o, 2500, 'check', '1001', 1, false, 'tok-def');
t('two identical payments entered separately (own tokens) are both kept', $rows($o) === 2 && $paid($o) === 5000);
$pdo->exec("UPDATE order_ledger SET created_at = created_at - INTERVAL 1 HOUR WHERE order_id = $o");
ClientOrders::recordPayment($pdo, $o, 2500, 'check', '1001', 1, false);
t('no token: an identical payment an hour later is a real second payment, kept', $rows($o) === 3 && $paid($o) === 7500);
ClientOrders::recordPayment($pdo, $o, 2500, 'check', '1001', 1, false);
t('no token: an identical payment seconds later is a double tap, posted once', $rows($o) === 3);
$k = $pdo->query("SELECT request_key FROM order_ledger WHERE order_id = $o")->fetchAll(PDO::FETCH_COLUMN);
t('no key is a minute-bucket hash: the keys differ and none holds a date part', count(array_unique($k)) === 3);
t('over what is left is still refused', str_contains(thrown(fn () => ClientOrders::recordPayment($pdo, $o, 9999, 'cash', '', 1, false, 'tok-x')), 'more than is left'));
// the lock: while another process holds tv-pay-<oid>, recording waits and is refused rather than racing
$o2 = $order(); $pdo2 = Database::connection(); $lk = $pdo->quote('tv-pay-' . $o2); $held = new PDO($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) . ':host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';dbname=' . getenv('DB_DATABASE'), (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'));
$held->query("SELECT GET_LOCK($lk, 1)");
t('recordPayment takes the tv-pay lock (refused while a card payment holds it)', $rows($o2) === 0 && str_contains(thrown(function () use ($pdo, $o2) { ClientOrders::recordPayment($pdo, $o2, 1000, 'cash', '', 1, false, 'tok-lock'); }), 'being paid already') && $rows($o2) === 0);
$held->query("SELECT RELEASE_LOCK($lk)");
// the card path keeps its ledger row even if received() throws (here: an order event table gone)
$o3 = $order(5000); $pdo->exec("UPDATE orders SET qb_env = 'sandbox' WHERE id = $o3");
$pdo->exec('ALTER TABLE qr_issued RENAME TO qr_issued_gone');   // received() throws on a full payment's QR step, after the ledger row
$err = thrown(fn () => ClientOrders::pay($pdo, Orders::get($pdo, $o3), 'tok_mock_123456'));
$pdo->exec('ALTER TABLE qr_issued_gone RENAME TO qr_issued');
t('a charged card has its ledger row though received() threw, and the order says what stopped', $err === '' && $rows($o3) === 1 && $paid($o3) === 5000 && (int) $pdo->query("SELECT COUNT(*) FROM order_events WHERE order_id = $o3 AND event = 'needs_books'")->fetchColumn() === 1);
echo "$ok passed, $bad failed\n"; $pdo->exec("DROP TABLE IF EXISTS $tables"); exit($bad ? 1 : 0);
