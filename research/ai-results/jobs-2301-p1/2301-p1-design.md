The attached draft's `IncidentRegister` stays as settled (the `incident_register` table, `open()`, `note()`, `close()`, `type()`, `setCause()`, `countFor()`, `get()`, `list()`, `migrate()`, `undo()`, `retire()`, and the Corrections, ControlIncidents and QueueDispatch diffs). This phase fixes what it left open: the fields, one write method, repeat counts, the repeat rule and where a rule lands.

I have no decision for the one register or for `releases/rules-brief.json`, and I cannot see that file's shape. **Suggest a change to 0184 §5:** record move 20561, the register's shape and a decision number (R3).

## 1) Table and fields

Additive guarded ALTERs on `incident_register` (the CREATE already ran in the draft's `ensure()`); each add is skipped if `information_schema.columns` already shows it, so the migration is safe twice. No DELIMITER.

| Field | Holds | Source line |
|---|---|---|
| `class` | `rule_break`, `correction`, `trip` (the three kinds) | draft `CLASSES` |
| `rule` | rule code ("R6"), rule_break only | `QueueDispatch.php` `incident()` `$code` |
| `etype` | correction type, from `Corrections::TYPES` | `Corrections.php` `TYPES` |
| `cause` (new) | trip or rule_break cause key, e.g. trip kind `down`, or a rule code | `ControlIncidents.php` `signature()` returns host and kind |
| `who` | the role or step that made it (correction), the breaker (rule_break), `T-####` (trip) | `Corrections.php` `eby`; `QueueDispatch.php` `who_ref` |
| `role` (new) | the owning lane, for repeat counts per role | `Corrections.php` `TYPES[...][2]` |
| `link` (new) | evidence link: ticket URL, record id, or `Corrections::DEV . task_id` | `Corrections.php` `DEV` |
| `task_id` | the ticket | `control_ticket_sessions.task_id` |
| `src_table`, `src_id` | the old reference, so IR-####, and record ids already cited, still resolve; T-/W-#### stay derivable from `control_alarms.id` via `ControlIncidents::tripId/warningId` and sit in `who` | draft `number()` |

```sql
-- migration: safe twice (each ALTER guarded; run as separate statements)
SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'incident_register' AND column_name = 'cause');
SET @s := IF(@c = 0, 'ALTER TABLE incident_register ADD COLUMN cause VARCHAR(60) NOT NULL DEFAULT \'\'', 'SELECT 1'); PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;
SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'incident_register' AND column_name = 'role');
SET @s := IF(@c = 0, 'ALTER TABLE incident_register ADD COLUMN role VARCHAR(40) NOT NULL DEFAULT \'\'', 'SELECT 1'); PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;
SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'incident_register' AND column_name = 'link');
SET @s := IF(@c = 0, 'ALTER TABLE incident_register ADD COLUMN link VARCHAR(255) NOT NULL DEFAULT \'\'', 'SELECT 1'); PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;
SET @c := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'incident_register' AND index_name = 'cls_key');
SET @s := IF(@c = 0, 'ALTER TABLE incident_register ADD KEY cls_key (class, rule, etype, cause, role)', 'SELECT 1'); PREPARE p FROM @s; EXECUTE p; DEALLOCATE PREPARE p;
```

The draft's CREATE gains these three columns and the key for fresh installs; the ALTERs cover tables made earlier. (Both belong in `IncidentRegister::ensure()`; the ALTERs run there guarded, as `Corrections::ensure` does with `SHOW COLUMNS`.)

## 2) The writer API: one write method

`open()` stays the only insert. Callers pass only the fields above; there is no other write path. Patch to the draft's `open()` INSERT (`cause`, `role`, `link` added) and the repeat hook:

```php
// IncidentRegister::open(), after the INSERT and lastInsertId()
$id = (int) $pdo->lastInsertId();
self::note($pdo, $id, 'Opened: ' . (string) ($f['title'] ?? $f['body'] ?? ''));
self::repeats($pdo, $id);          // counts and the "check or rule" ticket (section 3)
return $id;
```

The INSERT column list becomes `(class, src_table, src_id, opened_at, task_id, rule, etype, cause, role, who, host, signature, title, body, evidence, link, source)` with `mb_substr($f['cause'] ?? '', 0, 60)`, `mb_substr($f['role'] ?? '', 0, 40)`, `mb_substr($f['link'] ?? '', 0, 255)` supplied.

## 3) Repeat counts and the repeat rule

Counts per rule, per role and per cause come from one query over the register, replacing `countFor`'s two columns:

```php
/** [rule, role, cause] repeat counts for the row's class key. */
public static function counts(PDO $pdo, array $r): array
{
    $key = $r['class'] === 'correction' ? ['etype', (string) $r['etype']] : ($r['class'] === 'rule_break' ? ['rule', (string) $r['rule']] : ['cause', (string) $r['cause']]);
    $q = $pdo->prepare("SELECT COUNT(*) FROM incident_register WHERE class = ? AND {$key[0]} = ?");   // {$key[0]} is one of three literals above
    $q->execute([$r['class'], $key[1]]); $all = (int) $q->fetchColumn();
    $q = $pdo->prepare("SELECT COUNT(*) FROM incident_register WHERE class = ? AND {$key[0]} = ? AND role = ?");
    $q->execute([$r['class'], $key[1], (string) $r['role']]); $role = (int) $q->fetchColumn();
    return ['key' => $key[1], 'all' => $all, 'role' => $role];
}
```

The rule: at `Corrections::REPEAT` (2, "the second correction of a type", `Corrections.php` header (3)) repeats of one key, `repeats()` opens one ticket "Make this a check or rule: …", through the existing `Corrections::open()` path for corrections. For rule_break and trip keys it calls the same helper so the ticket, its lane and its `correction_patterns` row (`etype` holds the key; one ticket per key, `ON DUPLICATE KEY`) are the same machinery:

```php
public static function repeats(PDO $pdo, int $id): void
{
    try {
        $r = self::get($pdo, $id); if (!$r) return;
        $c = self::counts($pdo, $r);
        require_once __DIR__ . '/Corrections.php';
        if ($c['all'] >= Corrections::REPEAT && $c['key'] !== '') Corrections::openFor($pdo, $r['class'], $c['key'], $c);
    } catch (Throwable $x) { error_log('incident repeats: ' . $x->getMessage()); }
}
```

`Corrections::openFor` (new, small) wraps `open()`: for `correction` it passes the existing `TYPES` entry; for `rule_break` the label "R6 broken" with the rule's own check as logic; for `trip` the cause key. Existing `correction_patterns` dedupe stops a second ticket. The reopen-after-done step (`reopenIfReturned`) is unchanged, now reading `incident_register` rows after `cleared_at`.

## 4) Where the rule lands in releases/rules-brief.json

I cannot see the file, so I set no schema. The ticket's Done-when (draft section 3) already says the rule's key appears in `releases/rules-brief.json`. The check is a string-presence test run by the ticket's verify:

```php
/** A "make this a rule" ticket is done only when its key is in the brief. */
public static function landed(string $briefJson, string $key): bool
{
    return $key !== '' && strpos($briefJson, '"' . $key . '"') !== false;
}
```

**Next:** confirm the brief's shape (owner: the release builder) so the string test can become a key lookup.

## Not in the sources

`GaugeTasks::report`, queue.py's `record --type/--by`, and the callers of the three old APIs are unseen; patch them in phase 2 from their own files.
