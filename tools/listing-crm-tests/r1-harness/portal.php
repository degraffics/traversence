<?php
// r1-harness: Market 360° → Marketing → Subscribers as the business router shows it (the router itself needs the whole site):
// the real app/business/subscribers.php, with the portal's checks standing in (the test member may view and edit).
require_once __DIR__ . '/../../app/bootstrap.php';
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/../../app/ui/page-shell.php';
function tv_biz_can(PDO $m, array $c, string $mod, string $need = 'view'): array { return getenv('R1_VIEWER') && $need === 'edit' ? [false, 'Your role (Viewer) can\'t change Subscribers. The owner can change your role.', 'role'] : [true, '', '']; }
function tv_biz_url(int $id, string $module = ''): string { return '/business/' . $id . ($module !== '' ? '/' . $module : ''); }
require_once __DIR__ . '/../../app/business/subscribers.php';
tv_page_start('Subscribers');
echo '<div class="wrap"><h1>Subscribers</h1>' . tv_biz_subscribers(Database::connection(), ['id' => 10, 'name' => 'Hometown Theater'], 7) . '</div>';
tv_page_end();
