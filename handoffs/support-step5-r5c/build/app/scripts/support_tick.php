<?php
// app/scripts/support_tick.php — the Support queue's clock (decisions/0184 §2; support step 5 r5): the time allowed in each status, the
// Pending reminders and closes, a Scheduled date, a held reply email's growing wait. Every 5 minutes; sets itself up in cPanel through
// the API (Scheduler::AUTO). SupportQueue::tick does it all through the status engine, so each move has its thread line.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Scheduler.php';
Scheduler::run('support_tick');   // its runs show in System Configuration → Scheduled tasks
require_once __DIR__ . '/../lib/ControlLog.php';
require_once __DIR__ . '/../lib/SupportQueue.php';
$pdo = Database::connection();
require_once __DIR__ . '/../lib/SupportIntake.php';
$in = ['made' => [], 'skipped' => 0, 'missing' => [], 'failed' => [], 'flagged' => 0]; $p = []; $r = ['errors' => []];   // each part is its own: one that fails is recorded and never stops the others
try { $in = SupportIntake::runApproved($pdo); } catch (Throwable $x) { SupportIntake::noGo($pdo, 'The Work-ticket import stopped: ' . mb_substr($x->getMessage(), 0, 200), 'read the message, fix the map (app/data/support-intake-map.json) or the code it names; the clock tries again within 5 minutes'); echo 'Intake stopped: ' . mb_substr($x->getMessage(), 0, 200) . "\n"; }   // the first batch of Work tickets through the intake door (r5a): only once the map names who approved it; each ticket once, by its Work-queue id
try { $p = SupportQueue::proof($pdo); } catch (Throwable $x) { SupportIntake::noGo($pdo, 'The proof ticket stopped: ' . mb_substr($x->getMessage(), 0, 200), 'read the message and fix what it names; the clock tries again within 5 minutes'); echo 'Proof stopped: ' . mb_substr($x->getMessage(), 0, 200) . "\n"; }   // the live proof ticket (Done-when of support step 5): once; nothing after it is Resolved
try { $r = SupportQueue::tick($pdo); } catch (Throwable $x) { SupportIntake::noGo($pdo, 'The Support clock stopped: ' . mb_substr($x->getMessage(), 0, 200), 'read the message and fix what it names; tickets are not escalated until it runs'); echo 'Clock stopped: ' . mb_substr($x->getMessage(), 0, 200) . "\n"; $r = ['errors' => [], 'escalated' => 0, 'closed' => 0, 'resumed' => 0, 'reminded' => 0, 'retried' => 0, 'delivered' => 0, 'gave_up' => 0]; }
$did = [];
foreach (['escalated' => 'escalated', 'closed' => 'closed', 'resumed' => 'resumed', 'reminded' => 'reminded', 'retried' => 'email retries', 'delivered' => 'held replies delivered', 'gave_up' => 'gave up'] as $k => $w) if ($r[$k]) $did[] = $r[$k] . ' ' . $w;
if ($r['errors']) echo 'Errors: ' . implode('; ', array_slice($r['errors'], 0, 3)) . "\n";
if ($in['failed']) echo 'Intake failed for #' . implode(', #', array_keys($in['failed'])) . ".\n";
if ($in['made'] || $in['missing']) echo 'Intake: ' . count($in['made']) . ' made (' . $in['flagged'] . ' flagged needs mapping), ' . $in['skipped'] . ' already tickets' . ($in['missing'] ? ', not on the Work queue: #' . implode(', #', $in['missing']) : '') . ".\n";
if ($p) echo 'Proof ticket: ' . implode(', ', $p) . ".\n";
echo $did ? 'Support clock: ' . implode(', ', $did) . ".\n" : "Nothing is past its time.\n";
