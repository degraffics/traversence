<?php
// a ticket's page shows the sessions on it (Jason, 2026-12-03): who owns it, who works it, each record, an open question.
//   php page.php <the dispatch.php bench root /tmp/qd-<pid>>   (after dispatch.php; database qd_test)
putenv('TV_TEST=1'); putenv('DB_DATABASE=qd_test'); foreach (['DB_HOST' => 'localhost', 'DB_USERNAME' => 't', 'DB_PASSWORD' => 't'] as $k => $v) if (!getenv($k)) putenv("$k=$v");
$S = $argv[1]; require "$S/app/lib/Database.php"; require "$S/app/lib/DocsRepo.php"; require "$S/app/lib/TicketIntake.php";
$_SERVER['REQUEST_URI'] = '/admin/config/control'; $_SESSION = []; require_once "$S/app/ui/app-shell.php"; require_once "$S/app/admin/control-console.php";
$pdo = Database::connection(); $id = (int) $pdo->query('SELECT task_id FROM control_ticket_sessions ORDER BY id LIMIT 1')->fetchColumn();
$h = tv_cb_wq_page($pdo, $id); $bad = 0;
foreach (['Sessions on it', 'owned by system · Project Manager', 'Open question', 'sent x.zip', 'Answered'] as $w) { $p = str_contains($h, $w); $bad += $p ? 0 : 1; echo ($p ? 'ok   ' : 'FAIL ') . "the page shows: $w\n"; }
exit($bad ? 1 : 0);
