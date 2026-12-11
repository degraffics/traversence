PLAN:
- Notify::promiseKinds() (new, beside kinds()): one row per kinds() key (every KINDS key plus each notice.<kind>), returning kind, name, level, channels, audience, link, state.
- channels: pulse always; email when emailOn's static rules allow it (not an engine-off check, which is per person); push unless in NO_PUSH. The default (email default flag, push by level) is reported per kind, not per person.
- audience: guest/member/owner from the 'for' field: business -> owner; member -> member; staff -> staff; any -> member. A guest is never a recipient of a Notify message, so guest has no row of its own; the 'for' value is returned as-is as well.
- link: the real url build used by send()/deliverPush()/deliverEmail(). send() takes the url from the caller, so a kind has no fixed link of its own. The only link the code itself fixes is the fallback, SITE . '/user/dashboard.php#pulse', used when a message carries no url. That is reported with link_source='fallback'. The link is never null for a kind that falls back, but is null where a BODIES process draws the message and no url is fixed (link_source='caller'), so such a kind is listed, never skipped.
- state words: BODIES entry (file, class, method) when the kind is drawn by a process, whose pulseBody returns the live 'state' line; else the kind's own name and description from KINDS (def[0], def[1]).
- website/api/message-paths.php (new): GET only, 503 if HEALTH_TOKEN unset, 401 if the Bearer token does not hash_equals, 405 on other methods. Cache-Control: no-store. Answers {ok, at, kinds, messages}, where messages is the latest 50 comms_messages rows (kind, title, url, updated_at; no person data, no to_user or body). Database handle is Database::connection().
- Assumes: Database::connection() returns a PDO (given in the reference). The app/lib bootstrap is `require_once __DIR__ . '/../../app/lib/...'`, as api/ files sit in website/api. Assumes: Notify::ready(PDO) guards the comms_messages query. 50 is a display bound for a health read, not a limit on user data. It is a literal in the endpoint, fixed by this ticket's brief ("latest rows"). If a Thresholds key is wanted, that is a follow-up.
- Tests (tools/path-checker-tests/promise-kinds.php) and faq.md are written by the applying session, not here.

FILES:
app/lib/Notify.php @ 88bcaf4f4424e8bc
website/api/message-paths.php @ new

CHANGES:
=== app/lib/Notify.php ===
<<<<<<< OLD
    private static function now(): string { return date('Y-m-d H:i:s'); }
=======
    /**
     * The promise check's register (Launch gate 1): every outbound kind with the channels it can use, who it is for, the
     * link it really carries and the state words it claims. A kind with no link of its own fixed here is listed with
     * link=null and link_source 'caller' (the sender gives the url), never skipped; one that falls back is given the
     * Pulse link send()/deliverPush()/deliverEmail() use.
     */
    public static function promiseKinds(): array
    {
        $out = [];
        foreach (self::kinds() as $k => $d) {
            $for = (string) $d[3];
            $audience = $for === 'business' ? 'owner' : ($for === 'staff' ? 'staff' : 'member');
            $channels = ['pulse'];
            if ($d[5] || $d[6]) $channels[] = 'email';
            if (!in_array($k, self::NO_PUSH, true)) $channels[] = 'push';
            $drawn = self::BODIES[$k] ?? null;
            $isDrawn = is_array($drawn) && count($drawn) === 3;
            $out[] = [
                'kind' => $k,
                'name' => (string) $d[0],
                'level' => (string) $d[2],
                'for' => $for,
                'audience' => $audience,
                'channels' => $channels,
                'link' => $isDrawn ? null : self::SITE . '/user/dashboard.php#pulse',
                'link_source' => $isDrawn ? 'caller' : 'fallback',
                'words' => $isDrawn ? ['source' => $drawn[1] . '::' . $drawn[2], 'live' => true] : ['source' => 'KINDS', 'live' => false, 'text' => (string) $d[1]],
            ];
        }
        return $out;
    }

    private static function now(): string { return date('Y-m-d H:i:s'); }
>>>>>>> NEW

=== website/api/message-paths.php ===
<<<<<<< OLD
=======
<?php
// website/api/message-paths.php: the promise check's read (Launch gate 1, decisions/0181): every outbound message kind
// with its link and words, for the path checker. Bearer HEALTH_TOKEN, GET only, never cached.
declare(strict_types=1);

require_once __DIR__ . '/../../app/lib/Database.php';
require_once __DIR__ . '/../../app/lib/Notify.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { http_response_code(405); echo json_encode(['ok' => false, 'error' => 'GET only']); exit; }

$want = getenv('HEALTH_TOKEN');
if ($want === false || trim((string) $want) === '') { http_response_code(503); echo json_encode(['ok' => false, 'error' => 'not configured']); exit; }

$got = '';
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if (stripos($auth, 'Bearer ') === 0) $got = trim(substr($auth, 7));
if ($got === '' || !hash_equals(trim((string) $want), $got)) { http_response_code(401); echo json_encode(['ok' => false, 'error' => 'unauthorized']); exit; }

$messages = [];
try {
    $pdo = Database::connection();
    if (Notify::ready($pdo)) {
        $st = $pdo->query('SELECT kind, title, url, updated_at FROM comms_messages ORDER BY id DESC LIMIT 50');
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $messages[] = ['kind' => (string) $r['kind'], 'title' => (string) $r['title'], 'url' => (string) $r['url'], 'at' => (string) $r['updated_at']];
        }
    }
} catch (Throwable $e) {
    error_log('message-paths: ' . $e->getMessage());
}

echo json_encode(['ok' => true, 'at' => date('c'), 'kinds' => Notify::promiseKinds(), 'messages' => $messages]);
>>>>>>> NEW
