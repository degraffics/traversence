<?php
// admin/support-ticket.php — one support ticket, inside Dashboard → Support queue at /admin/dashboard/support/<id> (the section's `item` key,
// decisions/0109; support queue step 5, r3; app/admin/support-ticket-console.php). The router draws this as a whole page; an address of its own
// (/admin/support-ticket.php?id=N) goes to the clean one.
declare(strict_types=1);

require_once __DIR__ . '/../../app/ui/admin-hub.php';
require_once __DIR__ . '/../../app/admin/sections.php';
require_once __DIR__ . '/../../app/admin/support-ticket-console.php';

$pdo = Database::connection();
[$me] = tv_admin_require($pdo);
$id = (int) ($_GET['id'] ?? 0);
if (!isset($tvItemRoute) && empty($_GET['embed']) && $_SERVER['REQUEST_METHOD'] === 'GET') { header('Location: /admin/dashboard/support' . ($id > 0 ? '/' . $id : ''), true, 301); exit; }
[$ok, $why] = Modules::canSection('backoffice', 'support');
$t = $ok ? SupportQueue::ticket($pdo, $id) : null;
$crumbs = [['Dashboard', '/admin/dashboard'], ['Support queue', '/admin/dashboard/support'], [$t ? (string) $t['ticket_no'] : 'Ticket', null]];
tv_admin_start('backoffice', $t ? 'Ticket ' . $t['ticket_no'] : 'Support ticket', '', null, $crumbs);
if (!$ok) { echo '<div class="hb-card tv-bleed"><p>' . tv_w_e($why) . '.</p></div>'; tv_admin_end(); return; }
if (!$t) { http_response_code(404); echo '<div class="hb-card tv-bleed"><p>That ticket isn\'t here. <a class="hb-go" href="/admin/dashboard/support">Back to the support queue</a></p></div>'; tv_admin_end(); return; }
echo tv_support_ticket_page($pdo, $t);
tv_admin_end();
