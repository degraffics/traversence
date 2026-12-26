<?php
// /api/support-create.php — Create ticket on the support queue, for staff logins (#2530, release 6a of #2487; the CTO's Tier IV ruling, move 22301;
// decisions/0184 §1 and its submission note of 2026-12-25 ~14:55 UTC, steps 1 and 2). Every ticket enters by the one door: SupportIntake::fromStaff →
// SupportIntake::receive('staff', …) → SupportQueue::open(). Its own file because every act of /api/support.php needs a ticket first.
//   POST JSON, X-CSRF-Token:  {act: create, key, subject, request, category?, area?, priority?, about?, member?, tz?}
//                                → the ticket ({id, ticket_no, link, created, flags}); the same key again finds the ticket it made (created: false)
//                             {act: created, key}   → Look now: the ticket this login's form key made, or {found: false}; only to the login that made it
//                             {act: close_test, id} → its maker closes a test ticket (is_test; the PM's condition 6), never another ticket
//                             {act: members, q}     → accounts for "About a member" (2 characters at least, 8 at most), only for logins that read members
// Who may create is its own permission, Access::can('support.create') (default: every active staff login, move 22301 (1)); no Back-Office check here.
// A refusal says why and changes nothing; the page answers with TvAsk.say, never a browser dialog (R24). Nothing is sent to a member (move 22301 (4)).
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/lib/SupportIntake.php';

header('Cache-Control: no-store');
$me = Auth::currentUser();
if (!$me) Response::error('Sign in with your staff login.', 401, 'unauthenticated');
Response::requireMethod('POST');
Response::requireCsrf();
if (!class_exists('Access')) require_once __DIR__ . '/../../app/admin/Access.php';
require_once __DIR__ . '/../../app/lib/Workspaces.php';
$staff = Access::staff();
if ($staff === null) Response::error('Sign in with your staff login to create a ticket.', 403, 'not_allowed');
[$may, $why] = Access::can('support.create', ['min' => 'staff', 'depts' => []]);
if (!$may) Response::error('Your login can\'t create tickets: ' . $why . '. Ask the CIO for the role.', 403, 'not_allowed');
$pdo = Database::connection();
$in = Response::jsonBody();
$uid = (int) $me['id'];
$name = trim((string) ($staff['name'] ?? '')) !== '' ? trim((string) $staff['name']) : (trim((string) ($me['display_name'] ?? '')) !== '' ? trim((string) $me['display_name']) : 'Staff #' . $uid);
$readsMembers = Access::canOpen('backoffice');
try {
    switch ((string) ($in['act'] ?? '')) {
        case 'create':
            $r = SupportIntake::fromStaff($pdo, $in, ['uid' => $uid, 'name' => $name, 'founder' => Access::isFounder(), 'test' => Workspaces::isTestLogin($staff), 'members' => $readsMembers], (string) ($in['tz'] ?? ''));
            Response::success(['message' => ($r['created'] ? 'Created: ' : 'Already created: ') . $r['ticket_no'] . '.', 'id' => (int) $r['id'], 'ticket_no' => $r['ticket_no'], 'link' => $r['link'], 'created' => (bool) $r['created'], 'flags' => $r['flags']]);
        case 'created':
            $o = SupportIntake::madeBy($pdo, (string) ($in['key'] ?? ''), $uid);
            Response::success($o ? ['found' => true, 'message' => 'It was created: ' . $o['ticket_no'] . '.'] + $o : ['found' => false, 'message' => 'It isn\'t there: nothing was created. Create ticket tries again with the same form.']);
        case 'close_test':
            Response::success(['message' => SupportIntake::closeTest($pdo, (int) ($in['id'] ?? 0), $uid, $name, (string) ($in['tz'] ?? ''))]);
        case 'members':
            if (!$readsMembers) Response::error('Your login doesn\'t read member accounts: choose "A member, but I can\'t find them" and the team will find them.', 403, 'not_allowed');
            Response::success(['members' => SupportIntake::members($pdo, (string) ($in['q'] ?? ''))]);
        default: Response::error('Say what to do: create, created, close_test or members.', 422, 'bad_act');
    }
} catch (RuntimeException $x) {
    Response::error($x->getMessage(), 422, 'not_allowed');
} catch (Throwable $x) {
    $where = get_class($x) . ' at ' . basename($x->getFile()) . ':' . $x->getLine();   // never the form's words (fix (d))
    try { if (isset($pdo)) SupportIntake::receive('system', ['id' => 'support-create-failed', 'what' => 'Create ticket failed on the server: ' . $where, 'detail' => 'The maker was told nothing was created and their words are kept in the form. Next: the IT manager reads the server error log (support create) at ' . $where . ' and fixes its cause; the maker sends the same form again (one ticket per form key).', 'component' => 'support-queue'], $pdo); }
    catch (Throwable $y) { SupportIntake::noGo($pdo, 'Create ticket failed on the server (' . $where . ') and its ticket could not be opened: ' . get_class($y), 'read the server error log (support create) and fix its cause'); }
    Response::error('Not created. Something failed on our side; your words are kept. Try again, or write to support@traversence.com.', 500, 'failed');
}
