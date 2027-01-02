<?php
// r1-harness: /business/api/10/subscribers as business/api.php runs it for this module (CSRF, then tv_biz_subscribers_act).
require_once __DIR__ . '/../../app/bootstrap.php';
Response::requireCsrf();
function tv_biz_can(PDO $m, array $c, string $mod, string $need = 'view'): array { return [true, '', '']; }
function tv_biz_url(int $id, string $module = ''): string { return '/business/' . $id . ($module !== '' ? '/' . $module : ''); }
require_once __DIR__ . '/../../app/business/subscribers.php';
$in = Response::jsonBody();
try { $r = tv_biz_subscribers_act(Database::connection(), ['id' => 10, 'name' => 'Hometown Theater'], 7, (string) ($in['action'] ?? ''), $in, Auth::currentUser()); Response::success(is_array($r) ? $r : ['message' => $r]); }
catch (InvalidArgumentException | RuntimeException $x) { Response::error($x->getMessage(), 422, 'not_allowed'); }
