<?php
// app/scripts/cart_hold_tick.php — the cart's held orders, every minute (support #58; the CTO's 22613, move 534): an order its buyer left
// is ended at its window's end, not up to a Routine run later (CartHold::sweep: extended by itself while an item is still being confirmed,
// else voided, nothing charged, everything still in the cart), and a void Intuit didn't answer is sent again on the CFO's 21603 backoff
// (1, 2, 5, 15, 60 minutes, then hourly; cart_holds.void_next_at). A Fast job (Dispatcher::CLASS_OF), well inside Fast's 50 seconds:
// at most 50 orders a run, only those past their time. Sets itself up in cPanel through the API (Scheduler::AUTO, CRITICAL).
// pay_wait_tick still runs the same sweep every 15 minutes as the fail-safe. While the new cart is switched off it has nothing to do.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Scheduler.php';
Scheduler::run('cart_hold_tick');   // its runs show in System Configuration → Scheduled tasks
require_once __DIR__ . '/../lib/CartHold.php';
$pdo = Database::connection();
echo 'Cart holds looked at: ' . CartHold::sweep($pdo) . "\n";
