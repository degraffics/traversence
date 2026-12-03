<?php
// app/lib/TwilioVerify.php — the claim page's Verify number on Twilio (decisions/0070 §3 and its note of 2026-12-03, #128's
// "B works"; Work queue #203). A claimant texts the claim's code (TV-1234) to our number; Twilio posts it to
// /api/twilio-webhook.php. From the phone on the listing: ✓ Verified at once, by itself. From another number: the claim stays
// Managed by owner, the sender is put on the claim and the admins are told; an admin contacts them within 48 hours (§3).
// Switched off until the three .env keys exist (TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, TWILIO_VERIFY_NUMBER: Jason's step,
// R35; set from Outside services, decisions/0173 §3). The claim page shows the Twilio number only once a signed text has
// arrived (live()), so it never shows a number that doesn't answer; until then it shows the pilot number as before.
// Cost: Twilio's approved caps (decisions/0163's note of 2026-12-03: under about $5 a month). The site sends nothing out
// by Twilio's API: its one reply rides on the text received (TwiML), so no call here can move money (R29).
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Claims.php';

final class TwilioVerify
{
    public const KEYS = ['TWILIO_ACCOUNT_SID', 'TWILIO_AUTH_TOKEN', 'TWILIO_VERIFY_NUMBER'];
    /** The team's address in replies that need a person (R26). */
    public const HELP_EMAIL = 'support@traversence.com';

    private static function env(string $k): string
    {
        if (method_exists('Database', 'readEnv')) Database::readEnv();
        return trim((string) (getenv($k) ?: ''));
    }

    /** All three keys are in .env. */
    public static function on(): bool
    {
        foreach (self::KEYS as $k) if (self::env($k) === '') return false;
        return Claims::phone10(self::env('TWILIO_VERIFY_NUMBER')) !== '';
    }

    /** The keys that are still missing (named, never shown). */
    public static function missing(): array
    {
        return array_values(array_filter(self::KEYS, fn ($k) => self::env($k) === ''));
    }

    public static function number(): string
    {
        return Claims::fmtPhone(Claims::phone10(self::env('TWILIO_VERIFY_NUMBER')));
    }

    public static function ready(PDO $pdo): bool
    {
        static $ok = null;
        if ($ok !== null) return $ok;
        try { $pdo->query('SELECT 1 FROM twilio_texts LIMIT 1'); return $ok = true; } catch (Throwable) { return $ok = false; }
    }

    /** On, and a signed text has reached us on today's number: the number really answers. */
    public static function live(PDO $pdo): bool
    {
        if (!self::on() || !self::ready($pdo)) return false;
        try {
            $st = $pdo->prepare('SELECT 1 FROM twilio_texts WHERE to_phone = ? LIMIT 1');
            $st->execute([Claims::phone10(self::env('TWILIO_VERIFY_NUMBER'))]);
            return (bool) $st->fetchColumn();
        } catch (Throwable) { return false; }
    }

    /**
     * X-Twilio-Signature: base64 of HMAC-SHA1, keyed by the auth token, over the full URL Twilio called followed by each
     * POST field's name and value, the names sorted.
     */
    public static function signature(string $url, array $post, string $token): string
    {
        ksort($post, SORT_STRING);
        $s = $url;
        foreach ($post as $k => $v) $s .= $k . (is_array($v) ? implode('', $v) : (string) $v);
        return base64_encode(hash_hmac('sha1', $s, $token, true));
    }

    public static function signed(string $url, array $post, string $given): bool
    {
        $token = self::env('TWILIO_AUTH_TOKEN');
        return $token !== '' && $given !== '' && hash_equals(self::signature($url, $post, $token), $given);
    }

    /** The claim code in a text ("TV-1234", "tv 1234", "TV1234"), as stored (TV-1234), or ''. */
    public static function code(string $body): string
    {
        return preg_match('/\bTV[\s\-]*(\d{4,5})\b/i', $body, $m) ? 'TV-' . $m[1] : '';
    }

    /**
     * One text received (signed, from Twilio). Returns [outcome, reply]: outcome verified | waiting | no_code | no_claim |
     * locked | help | stop | seen. Each message is handled once (its MessageSid).
     */
    public static function inbound(PDO $pdo, string $sid, string $from, string $to, string $body): array
    {
        $from10 = Claims::phone10($from);
        $to10 = Claims::phone10($to);
        if ($sid !== '' && self::ready($pdo)) {
            $st = $pdo->prepare('SELECT outcome FROM twilio_texts WHERE sid = ?');
            $st->execute([$sid]);
            if ($st->fetchColumn() !== false) return ['seen', ''];
        }
        self::forget($pdo);
        $word = strtoupper(trim($body));
        $code = self::code($body);
        $claimId = null;
        if (in_array($word, ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT'], true)) {
            [$out, $reply] = ['stop', ''];   // Twilio's own opt-out answers STOP and blocks further replies (0108)
        } elseif (in_array($word, ['HELP', 'INFO'], true)) {
            [$out, $reply] = ['help', 'Traversence claims: text the code from your claim page, like TV-1234. Help: ' . self::HELP_EMAIL . '. Reply STOP to opt out.'];
        } elseif ($code === '') {
            [$out, $reply] = ['no_code', 'Traversence: no claim code found. Text the code from your claim page, like TV-1234, or write to ' . self::HELP_EMAIL . '.'];
        } elseif (self::guessing($pdo, $from10)) {
            // the CIO's F1 (#203): after 3 codes in 24 hours that match no waiting claim, no more lookups for that sender
            [$out, $reply] = ['locked', self::lockedToday($pdo, $from10) ? '' : 'Traversence: too many codes that don\'t match a claim. Please write to ' . self::HELP_EMAIL . ' and our team will help.'];
        } else {
            $st = $pdo->prepare("SELECT * FROM listing_claims WHERE text_code = ? AND status = 'managed' ORDER BY id DESC LIMIT 1");
            $st->execute([$code]);
            $c = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$c) {
                [$out, $reply] = ['no_claim', 'Traversence: no waiting claim has ' . $code . '. Check your claim page and text again, or write to ' . self::HELP_EMAIL . '.'];
            } else {
                $claimId = (int) $c['id'];
                $listed = (string) $c['listed_phone'];
                if ($from10 !== '' && $listed !== '' && $from10 === $listed) {
                    Claims::verify($pdo, $claimId, null, 'text', 'Text received from the listed number ' . Claims::fmtPhone($from10) . ' (Twilio, ' . $sid . ').');
                    [$out, $reply] = ['verified', 'Thanks, your Traversence claim ' . $code . ' is confirmed. Your listing now shows Verified.'];
                } else {
                    self::fromOther($pdo, $c, $from10, $sid);
                    [$out, $reply] = ['waiting', 'Traversence got ' . $code . ' from a number not on the listing; our team will contact you within 48 hours. Reply STOP to opt out, HELP for help.'];
                }
            }
        }
        if (self::ready($pdo)) {
            try {
                $pdo->prepare('INSERT IGNORE INTO twilio_texts (sid, from_phone, to_phone, code, claim_id, outcome, received_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([mb_substr($sid, 0, 64), $from10 !== '' ? $from10 : mb_substr(preg_replace('/[^\d+]/', '', $from), 0, 20), $to10, $code !== '' ? $code : null, $claimId, $out, date('Y-m-d H:i:s')]);
            } catch (Throwable $t) { error_log('twilio texts: ' . $t->getMessage()); }
        }
        return [$out, $reply];
    }

    /** Codes texted from this sender in the last 24 hours that matched no waiting claim (the CIO's F1: 4-digit codes). */
    public const GUESSES = 3;

    public static function guessing(PDO $pdo, string $from10): bool
    {
        if ($from10 === '' || !self::ready($pdo)) return false;
        $st = $pdo->prepare("SELECT COUNT(*) FROM twilio_texts WHERE from_phone = ? AND outcome = 'no_claim' AND received_at > ?");
        $st->execute([$from10, date('Y-m-d H:i:s', time() - 86400)]);
        return (int) $st->fetchColumn() >= self::GUESSES;
    }

    /** Already told today that lookups stopped: later texts get no reply. */
    private static function lockedToday(PDO $pdo, string $from10): bool
    {
        $st = $pdo->prepare("SELECT COUNT(*) FROM twilio_texts WHERE from_phone = ? AND outcome = 'locked' AND received_at > ?");
        $st->execute([$from10, date('Y-m-d H:i:s', time() - 86400)]);
        return (int) $st->fetchColumn() > 0;
    }

    /** Senders' numbers on texts that reached no claim are blanked after 30 days (the CIO's F3; decisions/0011), as each
     *  text arrives: the rows stay as counts, the number goes. */
    public static function forget(PDO $pdo): void
    {
        if (!self::ready($pdo)) return;
        try { $pdo->prepare("UPDATE twilio_texts SET from_phone = '' WHERE claim_id IS NULL AND from_phone <> '' AND received_at < ?")->execute([date('Y-m-d H:i:s', time() - 30 * 86400)]); }
        catch (Throwable $t) { error_log('twilio texts forget: ' . $t->getMessage()); }
    }

    /** A code from another number (0070 §3): the sender goes on the claim as the claimant's phone, a contact-log line says
     *  where it came from, and the admins are told. The 48-hour due time stays as it is. */
    private static function fromOther(PDO $pdo, array $c, string $from10, string $sid): void
    {
        $log = json_decode((string) ($c['contact_log'] ?? ''), true) ?: [];
        $log[] = ['at' => date('Y-m-d H:i'), 'by' => null, 'channel' => 'text', 'note' => 'Text received from ' . ($from10 !== '' ? Claims::fmtPhone($from10) : 'a hidden number') . ', not the listed number (Twilio, ' . $sid . ').'];
        $pdo->prepare('UPDATE listing_claims SET contact_log = ?, claimant_phone = COALESCE(NULLIF(claimant_phone, \'\'), ?) WHERE id = ?')
            ->execute([json_encode($log, JSON_UNESCAPED_UNICODE), $from10, $c['id']]);
        $l = Claims::listing($pdo, (int) $c['entity_id']);
        Claims::notifyAdmins($pdo, 'Claim text from another number: ' . ($l['name'] ?? ('listing ' . $c['entity_id'])),
            'Code ' . $c['text_code'] . ' came from ' . ($from10 !== '' ? Claims::fmtPhone($from10) : 'a hidden number') . '; the listed phone is '
            . (Claims::fmtPhone((string) $c['listed_phone']) ?: 'none') . '. Contact them by ' . ($c['due_at'] ?: 'the 48-hour due time') . ' (decisions/0070 §3): Claims queue, ' . rtrim((string) (getenv('APP_URL') ?: ''), '/') . '/admin/claims.php');
    }

    /** The reply Twilio sends back on the same message (TwiML); empty: no reply. */
    public static function twiml(string $reply): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8"?><Response>';
        if ($reply !== '') $x .= '<Message>' . htmlspecialchars($reply, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Message>';
        return $x . '</Response>';
    }
}
