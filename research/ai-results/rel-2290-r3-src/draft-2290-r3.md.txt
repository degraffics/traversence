# #2290 release 3: no stale Founder sends

## 1) Diagnosis / goal

**Cause (FounderMail.php, `messages()`):** the unsent list is built from every message in releases/batch.json plus gauges.json's copy (`allMessages()`), with no age limit. `once()` then sends whatever is unsent. When release 2 (#810) made the Founder's device reachable again, the first tick sent every message that had never gone: two older PM triage briefs ("deciding PM #605 live") went out as new (handoff checkpoint).

**Same backlog risk on email:** `once()` sends through `Notify::send` to the Founder's staff channels. If email is on for `founder.message`, the backlog goes by email too. The fix sits in `once()`'s callers, so it covers both channels.

**Goal:** a message goes out only if it is fresh (created after the Founder's device last worked, or within 24h). Older unsent ones are marked `expired` in `founder_mail_sent` and never resent. Only Tier 5 Decision Briefs and notices Jason asked for reach him (R20).

**Not in the sources:**
- A created-at field on batch.json messages. I read `$m['at']`/`$m['created']`, which is a guess. If the real field differs, change it in the first diff. If messages carry no date at all, they cannot be aged; the fallback below treats a message with no date as stale unless it is a `critical`/`decision`/`batch`, which are never aged here.
- Whether `push_subs` has a `last_ok_at` column. Notify's excerpt shows only `failed_at`, `fails`, `id` and `user_id`. The done-when names `last_ok_at`; I guard its use with an `information_schema` check and otherwise fall back to the 24h window.
- Which `kind` the PM triage briefs and "Live:" notices are stored under in `comms_messages`. The expiry migration matches by title prefix and flags this for a data check before running.

Suggest a change to 0184 §7 note: it says a merged batch.json message is "sent at once". Add "unless older than 24h and older than the device's last working time", so the rule is recorded where the decision lives.

## 2) Files and functions to change

- `app/lib/FounderMail.php`: add `STALE_HOURS`, `cutoff()`, `markExpired()`; filter in `messages()`.
- `app/migrations/2026-12-18-founder-mail-expire-old.sql` (new): expire the leftovers, with a backup table.
- `tools/notify-founder-tests/stale.php` (new): the test.

Not touched: `tokenExpiry()`, `decision()`, `critical()` and `batch()` are Tier 5 or Jason-requested notices and are never aged.

## 3) Patch

```diff
--- a/app/lib/FounderMail.php
+++ b/app/lib/FounderMail.php
@@ final class FounderMail
     public const WORK_TICKET = 2283;
+    /** A message older than this, and older than the device's last working time, is never sent (ticket 2290 r3). */
+    public const STALE_HOURS = 24;
@@
+    /**
+     * The oldest a message may be and still go: the later of (now - STALE_HOURS) and the Founder's device's last good push.
+     * A message created before this moment is stale: marked 'expired', never sent. Returns a UTC timestamp.
+     */
+    public static function cutoff(PDO $pdo): int
+    {
+        $cut = time() - self::STALE_HOURS * 3600;
+        try {
+            $has = $pdo->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'push_subs' AND COLUMN_NAME = 'last_ok_at'")->fetchColumn();
+            if ($has) {
+                $in = implode(',', array_map('intval', self::founders($pdo)) ?: [0]);
+                $ok = $pdo->query("SELECT MAX(last_ok_at) FROM push_subs WHERE user_id IN ($in)")->fetchColumn();
+                $t = $ok ? strtotime((string) $ok . ' UTC') : false;
+                if ($t !== false && $t > $cut) $cut = $t;   // a device that worked recently: only what came after it is fresh
+            }
+        } catch (Throwable $x) { error_log('FounderMail cutoff: ' . $x->getMessage()); }
+        return $cut;
+    }
+
+    /** Records a message as expired so it is never sent and never re-examined. */
+    public static function markExpired(PDO $pdo, string $k): void
+    {
+        self::ensure($pdo);
+        try { $pdo->prepare("INSERT IGNORE INTO founder_mail_sent (k, at, users) VALUES (?, UTC_TIMESTAMP(), 'expired')")->execute([mb_substr($k, 0, 120)]); }
+        catch (Throwable $x) { error_log('FounderMail markExpired: ' . $x->getMessage()); }
+    }
+
@@ public static function messages(PDO $pdo, array $cfg, ?string $batchJson = null): array
-        $todo = [];   // the unsent ones first, then the cap: a sent message never takes one of the 20 places (ticket 2290)
+        $todo = [];   // the unsent ones first, then the cap: a sent message never takes one of the 20 places (ticket 2290)
+        $cut = self::cutoff($pdo);
         foreach ((array) ($cfg['messages'] ?? []) as $m) {
             if (!is_array($m) || !preg_match('/^[A-Za-z0-9._:-]{1,80}$/', (string) ($m['id'] ?? '')) || trim((string) ($m['subject'] ?? '')) === '') continue;
             if (self::sent($pdo, 'message:' . $m['id'])) continue;
+            // stale: no date, or older than the cutoff. Marked expired once; never sent (2290 r3).
+            $made = strtotime((string) ($m['at'] ?? $m['created'] ?? ''));
+            if ($made === false || $made < $cut) { self::markExpired($pdo, 'message:' . $m['id']); continue; }
             $todo[] = $m;
         }
```

Effect on a message that has never sent and has no date: it is expired, not sent. This is the safe side for the Founder, but a session manager message with no `at` field will silently expire. Add `"at"` to the batch.json message shape; the playbook is not in the sources, so I cannot edit it here.

## 4) Data changes

Expire the old pipeline's leftovers now, backed up first, with an Undo. Safe to run twice. The `comms_messages` columns (`id`, `kind`, `title`, `to_user`) are those the excerpt reads; `read_at` and the `kind` values below are not in the sources, so check them first.

```sql
CREATE TABLE IF NOT EXISTS founder_mail_expired_backup (
  k VARCHAR(120) NOT NULL PRIMARY KEY, at DATETIME NOT NULL, users VARCHAR(120) NOT NULL DEFAULT '', backed_up_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Backup: what founder_mail_sent held for these keys before (usually nothing; kept so Undo is exact).
INSERT IGNORE INTO founder_mail_expired_backup (k, at, users, backed_up_at)
SELECT k, at, users, UTC_TIMESTAMP() FROM founder_mail_sent WHERE users = 'expired' OR k LIKE 'message:pm-%' OR k LIKE 'message:live-%';

-- Expire the leftovers: PM triage briefs and operational "Live:" notices.
-- data_reason: ticket 2290 r3, remove the old pipeline's stale Founder messages
INSERT IGNORE INTO founder_mail_sent (k, at, users)
SELECT CONCAT('message:', m.thing), UTC_TIMESTAMP(), 'expired'
FROM comms_messages m
WHERE m.kind = 'founder.message'
  AND (m.title LIKE 'PM triage%' OR m.title LIKE 'Live:%' OR m.title LIKE 'deciding PM%');
```

**Undo:** `DELETE FROM founder_mail_sent WHERE users = 'expired' AND k IN (SELECT k FROM founder_mail_expired_backup)` restores the pre-run rows; keys with no backup row were created by this run and are removed by `DELETE ... WHERE users='expired' AND at >= <run time>`.

The title prefixes and `message:`+`thing` key shape are inferred from the checkpoint's wording ("deciding PM #605 live"), not read from a source. Run the SELECT half first and compare the count to the two known briefs plus the "Live:" notices before the INSERT.

## 5) Tests

`tools/notify-founder-tests/stale.php` (with the local MariaDB, user tv/tv, DB_HOST=127.0.0.1):

1. Seed `push_subs` for the Founder with `last_ok_at` = now - 1h; seed three messages in a cfg array: A `at` = now - 3 days, B `at` = now - 30 min, C no `at`.
2. Call `FounderMail::messages($pdo, $cfg)` with `Notify` stubbed to record sends.
3. Assert only B was sent; A and C have `founder_mail_sent` rows with `users='expired'`; a second call sends nothing and writes nothing new.
4. Set `last_ok_at` = now - 3 days, so the 24h window governs: a message at now - 30h is expired, one at now - 2h goes.
5. Assert `cutoff()` falls back to the 24h window when `last_ok_at` is absent (drop the column in a scratch DB).
6. Assert `decision()`, `critical()`, `batch()` and `tokenExpiry()` are unaffected by age (call each with an old timestamp and confirm it still sends).
7. Email path: the stub records one send per message regardless of channel, so the same filter covers email; assert no stale message reaches `Notify::send`.

## 6) Done-when (code checks)

- `stale.php` passes all seven assertions.
- On live, after the migration: `SELECT COUNT(*) FROM founder_mail_sent WHERE users='expired'` covers the two PM briefs and the "Live:" notices, and the Sent list (CommsSetup::sent) shows no new send for them on the next tick.
- Evidence of freshness: a new test message created after `push_subs.last_ok_at` appears in the Sent list as "Push sent", and a seeded old one does not.

## 7) Risks

- **Date field unknown:** a wrong field name expires every message. Mitigation: confirm the `at` field against a real batch.json entry before merge; the test seeds C (no date) to show the failure mode is "expired", never "sent late".
- **`last_ok_at` may not exist:** the cutoff then uses 24h alone, so the done-when's push_subs evidence needs that column added by a separate migration (not in the sources).
- **Migration matches by title text:** may miss or over-match. Run the SELECT first.
- **A real message with no `at` silently expires:** surfaced only in the Sent list. Suggest a change to 0184 §7 note to require `at` in batch.json messages.
- **A 24h window can drop a real message** the Founder never saw while away. Nothing below Tier 5 should need that, but a Critical ticket is exempt by design.
