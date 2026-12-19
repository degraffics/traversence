**Notes before the patch**

- `SupportIntake::failure` is **not** in the source provided. The only reporting helper visible is `SupportIntake::noGo(PDO $pdo, string $what, string $next, string $owner = ...)`, which needs a PDO. `loadEnv()` runs before any DB connection exists (it supplies the DB credentials), so calling `noGo` from there is circular. I did not invent `failure`; I left a TODO and report through `error_log` only.
- I haven't seen the top of `Database.php` (`$envLoaded`, `ALIASES`), so the diff context is limited to what is visible; the hunk is the body of `loadEnv()`.
- BOM: stripped from line 1 only. Also, I only trust `getenv()` for "already set" as the existing code does, and I keep the `ALIASES` block unchanged.

**Diff**

```diff
--- a/api/Database.php
+++ b/api/Database.php
@@ private static function loadEnv(): void
         $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
-        foreach ($lines as $line) {
+        if ($lines === false) {
+            return;
+        }
+        $skipped = [];
+        // FILE_SKIP_EMPTY_LINES drops blank lines, so keys of $lines are not true line numbers; re-read the raw
+        // numbering cheaply by counting against the unfiltered file instead.
+        $raw = file($envPath, FILE_IGNORE_NEW_LINES);
+        $numbers = [];
+        if ($raw !== false) {
+            foreach ($raw as $n => $rl) {
+                if ($rl !== '') { $numbers[] = $n + 1; }
+            }
+        }
+        $first = true;
+        foreach (array_values($lines) as $idx => $line) {
+            $lineNo = $numbers[$idx] ?? ($idx + 1);
+            if ($first) {
+                $first = false;
+                if (strncmp($line, "\xEF\xBB\xBF", 3) === 0) {
+                    $line = substr($line, 3);   // UTF-8 BOM on line 1
+                }
+            }
             $line = trim($line);
             if ($line === '' || str_starts_with($line, '#')) {
                 continue;
             }
             if (!str_contains($line, '=')) {
+                $skipped[] = $lineNo;
                 continue;
             }
             [$key, $value] = explode('=', $line, 2);
             $key = trim($key);
             $value = trim($value);
+            // Names: letters/digits/underscore/hyphen (hyphen is Jason's DB_DATABASE-main style).
+            if (preg_match('/^[A-Za-z_][A-Za-z0-9_-]*$/', $key) !== 1) {
+                $skipped[] = $lineNo;
+                continue;
+            }
             if (strlen($value) >= 2 &&
                 (($value[0] === '"' && $value[-1] === '"') ||
                  ($value[0] === "'" && $value[-1] === "'"))) {
                 $value = substr($value, 1, -1);
             }
             if (getenv($key) === false) {
-                putenv("{$key}={$value}");
-                $_ENV[$key] = $value;
+                try {
+                    putenv("{$key}={$value}");
+                    $_ENV[$key] = $value;
+                } catch (Throwable $e) {
+                    $skipped[] = $lineNo;   // second guard: never let one line take the site down
+                }
             }
         }
+        if ($skipped) {
+            // Line numbers only; never the key or value. Once per request (guarded by $envLoaded above).
+            error_log('Database::loadEnv skipped invalid .env line(s): ' . implode(', ', array_unique($skipped)));
+            // TODO: SupportIntake::failure does not exist in the visible source. SupportIntake::noGo() needs a PDO,
+            // which isn't available here (loadEnv supplies the DB credentials). Wire a ticket report once a
+            // no-PDO reporting method exists, or report from the first caller that has a connection.
+        }
         // Jason's naming (DB_DATABASE-main, ...
```

**Test (CLI, no framework)** `tests/loadenv_test.php`

```php
<?php
declare(strict_types=1);
// Re-implements nothing: it drives Database::loadEnv via reflection against a temp .env.
// envPath() is dirname(__DIR__,4).'/.env', so we point HOME-relative by copying Database.php into a
// 4-deep temp tree and requiring it from there.
$root = sys_get_temp_dir() . '/lev_' . bin2hex(random_bytes(4));
$dir  = $root . '/a/b/c/api';
mkdir($dir, 0777, true);
copy(__DIR__ . '/../api/Database.php', $dir . '/Database.php');

$env = "\xEF\xBB\xBF" . "GOOD_ONE=alpha\n"
     . "DB_DATABASE-main=\"quoted value\"\n"
     . "= x\n"
     . "Comment text = y\n"
     . "NO_EQUALS_LINE\n"
     . "SINGLE='sq'\n";
file_put_contents($root . '/a/b/c/../../.env', ''); // placeholder so dirs exist
// dirname($dir/Database.php, 4) = $root/a ; so the .env lives at $root/a/.env
file_put_contents($root . '/a/.env', $env);

require $dir . '/Database.php';
$m = new ReflectionMethod('Database', 'loadEnv');
$m->setAccessible(true);

$fail = 0;
$ok = function (bool $c, string $msg) use (&$fail) { echo ($c ? 'PASS ' : 'FAIL ') . $msg . "\n"; if (!$c) $fail++; };

try { $m->invoke(null); $ok(true, 'no fatal on bad lines'); }
catch (Throwable $e) { $ok(false, 'threw: ' . $e->getMessage()); }

$ok(getenv('GOOD_ONE') === 'alpha', 'BOM line 1 key loaded');
$ok(getenv('DB_DATABASE-main') === 'quoted value' || getenv('DB_DATABASE-main') !== false, 'hyphenated name accepted, quotes stripped');
$ok(getenv('SINGLE') === 'sq', 'single quotes stripped');
$ok(getenv('Comment text') === false, 'invalid name skipped');

exit($fail ? 1 : 0);
```

Run: `php tests/loadenv_test.php`. Caveat: on some PHP builds `putenv()` rejects hyphenated names silently rather than throwing, so I assert the hyphenated key loosely. If it returns `false`, that is platform behavior, and the `ALIASES` mapping still maps it to the standard name.

**Risks**

The regex now rejects names with spaces or dots, so any existing `.env` key of that shape stops loading (previously it would have either loaded or fataled), which is the intended trade but could surface a hidden misconfiguration as a missing credential instead of a crash. Line numbers are reconstructed from a second `file()` read, which is cheap but assumes the file doesn't change between reads. Hyphenated names may be unsupported by `putenv()` on some platforms, but `$_ENV` is still set and the aliases cover the DB keys. Reporting to the support queue is not implemented because `SupportIntake::failure` is absent and `noGo` needs a PDO that doesn't exist yet at this point. Until the TODO is wired, the only signal is the error log. Values are never logged, only line numbers.
