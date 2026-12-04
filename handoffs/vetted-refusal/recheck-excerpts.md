# Every call of autoPublish in Releases.php (grep -n), with context
```php
925-                // it stays on staging (decisions/0165 §2: nothing goes live by itself); "review": true also asks for the review
926-                // approved in chat before it was sent: it goes live by itself once its checks on staging pass, unless its
927-                // release.json sends it for review (decisions/0165 correction, Jason 2026-11-15)
928:                $out[] = self::autoPublish($pdo, $id, $uid, self::planHold($data));
--
1948-                'An advocate\'s view was worse after it (decisions/0179 rule 2\'s four rules): ' . $v['first'] . '. It withdrew itself; nothing on the live site changed. Fix it and send it again.' . ($v['run'] !== '' ? ' The report: ' . $v['run'] : ''), 2
1949-            return ($w !== '' ? $w : 'Release #' . $id . ': stopped by the before-and-after check.') . ' Task #' . $t . ' in the Work queue.';
1950-        }
1951:        return self::autoPublish($pdo, $id, 0, $hold);
--
2017-        // resumed: a release that passed on staging while it was paused publishes now, as it would have then
2018-        if (!$paused) foreach ($pdo->query("SELECT k FROM site_release_settings WHERE k LIKE 'autopub:%'")->fetchAll(PDO::FETCH_COLUMN) as $k) {
2019-            $pdo->prepare('DELETE FROM site_release_settings WHERE k = ?')->execute([$k]);
2020:            try { $l = self::autoPublish($pdo, (int) substr((string) $k, 8), 0, false); if ($l !== '') $out[] = $l; } catch (Throwable $e) { error_log('releases tick, ' . $k . ': ' . $e->getMessage()); }
```

self::note($r, …, 0): uid 0 is the system's own note, as checkedByAdvocates (note($r2, 'Published alone …', 0)) and the live-check pause (note($r, 'A check on live failed …', 0)) already write.

GaugeTasks::auditOpen dedupes only on an OPEN ticket with the same audit_key (WHERE … undone_at IS NULL AND cleared_at IS NULL); after it's closed, a new refusal raises a new ticket (tested).
