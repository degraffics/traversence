<?php
// admin/support-ticket.php — one support ticket, inside Dashboard → Support queue at /admin/dashboard/support/<id> (the section's `item` key,
// decisions/0109; support queue step 5, r3; app/admin/support-ticket-console.php). The router draws this as a whole page; an address of its own
// (/admin/support-ticket.php?id=N) goes to the clean one.
declare(strict_types=1);

require_once __DIR__ . '/../../app/ui/admin-hub.php';
require_once __DIR__ . '/../../app/admin/sections.php';
require_once __DIR__ . '/../../app/admin/support-ticket-visibility.php';   // #2543 (1b): the ticket's page with who can see it, the person's check and the Billing read log

$pdo = Database::connection();
[$me] = tv_admin_require($pdo);
$id = (int) ($_GET['id'] ?? 0);
if (!isset($tvItemRoute) && empty($_GET['embed']) && $_SERVER['REQUEST_METHOD'] === 'GET') { header('Location: /admin/dashboard/support' . ($id > 0 ? '/' . $id : ''), true, 301); exit; }
[$ok, $why] = Modules::canSection('backoffice', 'support');
$t = $ok ? SupportQueue::ticket($pdo, $id) : null;
// #2263 r5f (Jason, "Redundancy"): the ticket number shows once, in the back-arrow row; no page title and no breadcrumb here (R17: none)
// #2563 (C4, from 3b): the tab is the ticket's title for a login that reads it in full, else its number alone (fails closed: no access(), no title)
$tab = 'Support ticket';
if ($t) { $full = method_exists('SupportQueue', 'access') && SupportQueue::access($pdo, $t) === 'full'; $st = $full ? SupportQueue::shortTitle($t) : ''; $tab = $st !== '' ? $st . ' · ' . (string) $t['ticket_no'] : 'Support ticket ' . (string) $t['ticket_no']; }
tv_admin_start('backoffice', $tab, '', null, []);
echo '<style>.hb-h1{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}</style>';
if (!$ok) { echo '<div class="hb-card tv-bleed"><p>' . tv_w_e($why) . '.</p></div>'; tv_admin_end(); return; }
if (!$t) { http_response_code(404); echo '<div class="hb-card tv-bleed"><p>That ticket isn\'t here. <a class="hb-go" href="/admin/dashboard/support">Back to the support queue</a></p></div>'; tv_admin_end(); return; }
echo tv_support_ticket_page_1b($pdo, $t);
tv_admin_end();
