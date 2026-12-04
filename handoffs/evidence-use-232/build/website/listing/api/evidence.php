<?php
// listing/api/evidence.php — what we found about a claimed business, offered to its owner (decisions/0062, 2026-10-04).
// On a claimed listing the owner decides: evidence never changes it on its own. What its own website, official
// registries and other matching pages say that differs from the listing is offered here, with where it was found, to
// use or dismiss. Owner only.
//   GET  ?id=8753 -> {offers: [{fact_id, fact, label, value, now, sources: [{kind, site, url, label}]}], csrf}
//   POST {id, fact_id, action: use|dismiss} (X-CSRF-Token) -> {offers}

declare(strict_types=1);

require_once __DIR__ . '/../../../app/bootstrap.php';
require_once __DIR__ . '/../../../app/lib/Identity.php';

header('Cache-Control: no-store');
$me = Auth::currentUser();
if ($me === null) Response::error('Sign in first.', 401, 'unauthenticated');
$pdo = Database::connection();
$body = $_SERVER['REQUEST_METHOD'] === 'POST' ? Response::jsonBody() : $_GET;
$id = (int) ($body['id'] ?? 0);
$st = $pdo->prepare("SELECT owner_user_id FROM entities WHERE id = ? AND entity_type = 'merchant'");
$st->execute([$id]);
if ((int) $st->fetchColumn() !== (int) $me['id'] || $id <= 0) Response::error('Only the owner of this listing can see this.', 403, 'forbidden');
if (!Identity::ready($pdo)) Response::json(['ok' => true, 'offers' => [], 'csrf' => (string) ($_SESSION['csrf_token'] ?? '')]);

try {
    $msg = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        Response::requireCsrf();
        $fid = (int) ($body['fact_id'] ?? 0);
        $act = (string) ($body['action'] ?? '');
        if ($act === 'use') $msg = Identity::ownerUse($pdo, $id, $fid, (int) $me['id']);
        elseif ($act === 'dismiss') Identity::ownerDismiss($pdo, $id, $fid, (int) $me['id']);
        else Response::error('Use or dismiss.', 422, 'bad_request');
    }
    $out = ['ok' => true, 'offers' => Identity::offers($pdo, $id), 'csrf' => (string) ($_SESSION['csrf_token'] ?? '')];
    if ($msg !== null) $out['message'] = $msg;
    Response::json($out);
} catch (InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422, 'bad_request');
}
