PLAN:
- Part 1 only (the site). Add `Notify::promiseKinds()` beside `kinds()`: one entry per `kinds()` key (KINDS plus each `notice.<kind>`), carrying kind, name, channels, audience, link and the state words.
- Channels come from the same rules `emailOn`/`pushOn`/`setChannel` use: pulse always; email when the kind can be emailed (default on, or can be turned on); push unless in NO_PUSH.
- Audience maps KINDS `for`: business → owner; member and notice kinds → member; staff → "staff"; any → every signed-in person (listed as member).
- Link: the real one is set by the caller in `$about['url']` at send time, so a kind has no fixed link in the register. `promiseKinds` returns `link` as what the message falls back to when `url` is empty (`SITE + /user/dashboard.php#pulse`, the same build as `send()`/`deliverPush()`/`deliverEmail()`), and `link_source: "fallback"`. It also returns `has_body` (BODIES) so the checker knows when the real opened body is drawn by the owning class. A kind is never skipped.
- State words: BODIES' `state` line is read live from `pulseBody` with a real row, so `promiseKinds` returns `words` = the kind's name and what-it-is line from KINDS/Notices, plus `body_by` (the `Class::pulseBody` that draws the live state) when it has one.
- `website/api/message-paths.php` (new): GET only, token check against `HEALTH_TOKEN`, no-store, answers `{ok, at, kinds:[...], sent:[...]}`. `sent` is the latest real `comms_messages` rows per kind (kind, url, title, `created_at`), no person fields.
- Assumes: `Database::pdo()` returns the shared PDO (the way other `website/api` files get it); the token is read from header `X-Health-Token` or query `token`, compared with `hash_equals` to `getenv('HEALTH_TOKEN')`. I was not given `api/guide-paths.php`, so I cannot copy its exact bootstrap.
- Assumes: `Notices::KINDS` entries are `[label, why]` (as `kinds()` destructures them).
- Tests (`tools/path-checker-tests/promise-kinds.php`) and `faq.md` are written by the applying session.

FILES:
app/lib/Notify.php @ 88bcaf4f4424e8bc
website/api/message-paths.php @ new

CHANGES:
=== app/lib/Notify.php ===
<<<<<<< OLD
    private static function now(): string { return date('Y-m-d H:i:s'); }

    /**
     * Sends a message of this kind.
=======
    /**
     * The promise check's register (decisions/0181 gate 1): every kind, notices included, with the channels it can
     * reach, who it's for, the link it carries when its sender gives none (the same fallback as send(), deliverPush()
     * and deliverEmail(): absolute against SITE), and the words it states. A kind with no fixed link says so; none is skipped.
     * Returns a list of [kind, name, channels, audience, link, link_source, words, body_by, level].
     */
    public static function promiseKinds(): array
    {
        $out = [];
        foreach (self::kinds() as $k => $d) {
            $channels = ['pulse'];
            if ($d[5] || $d[6] || in_array($d[2], self::ALWAYS, true)) $channels[] = 'email';
            if (!in_array($k, self::NO_PUSH, true)) $channels[] = 'push';
            $audience = $d[3] === 'business' ? 'owner' : ($d[3] === 'staff' ? 'staff' : 'member');
            $b = self::BODIES[$k] ?? null;
            $out[] = ['kind' => $k, 'name' => (string) $d[0], 'channels' => $channels, 'audience' => $audience,
                'link' => self::SITE . '/user/dashboard.php#pulse', 'link_source' => 'fallback: the sender gives the real url when it sends',
                'words' => (string) $d[0] . ': ' . (string) $d[1], 'body_by' => $b && count($b) === 3 ? $b[1] . '::' . $b[2] : '',
                'level' => (string) $d[2]];
        }
        return $out;
    }

    private static function now(): string { return date('Y-m-d H:i:s'); }

    /**
     * Sends a message of this kind.
>>>>>>> NEW

=== website/api/message-paths.php ===
<<<<<<< OLD
=======
<?php
// website/api/message-paths.php: the promise check's feed (decisions/0181 gate 1). GET only, locked by the checks' token.
// Answers every outbound message kind (Notify::promiseKinds) and the latest real sent rows' public fields (kind, url, title).
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { http_response_code(405); echo json_encode(['ok' => false, 'error' => 'GET only']); exit; }

$want = (string) (getenv('HEALTH_TOKEN') ?: '');
$got = (string) ($_SERVER['HTTP_X_HEALTH_TOKEN'] ?? ($_GET['token'] ?? ''));
if ($want === '' || !hash_equals($want, $got)) { http_response_code(401); echo json_encode(['ok' => false, 'error' => 'token required']); exit; }

require_once __DIR__ . '/../../app/lib/Notify.php';

$sent = [];
try {
    require_once __DIR__ . '/../../app/lib/Database.php';
    $pdo = Database::pdo();
    if (Notify::ready($pdo)) {
        $st = $pdo->query('SELECT kind, url, title, created_at FROM comms_messages ORDER BY id DESC LIMIT 200');
        $seen = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (isset($seen[$r['kind']])) continue;   // the latest real row of each kind
            $seen[$r['kind']] = true;
            $sent[] = ['kind' => (string) $r['kind'], 'url' => (string) $r['url'], 'title' => (string) $r['title'], 'at' => (string) $r['created_at']];
        }
    }
} catch (Throwable $e) { error_log('message-paths: ' . $e->getMessage()); }

echo json_encode(['ok' => true, 'at' => gmdate('c'), 'kinds' => Notify::promiseKinds(), 'sent' => $sent], JSON_UNESCAPED_SLASHES);
>>>>>>> NEW

QUESTIONS:
- What are the exact bootstrap for the DB handle and the header the checks send their token in? I assumed `Database::pdo()` and `X-Health-Token`; I was not given `api/guide-paths.php`.
