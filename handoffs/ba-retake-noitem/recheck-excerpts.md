# Excerpts for the Release & QA re-check (#427, ba-retake-noitem.zip)
```php
    public static function waiting(PDO $pdo): array
    {
        $out = [];
        try { foreach ($pdo->query("SELECT k, v FROM site_release_settings WHERE k LIKE 'ba:%'")->fetchAll(PDO::FETCH_ASSOC) as $r) { $d = json_decode((string) $r['v'], true); if (is_array($d) && preg_match('/^ba:(\d+)$/', $r['k'], $m)) $out[(int) $m[1]] = $d; } } catch (Throwable $x) {}
        ksort($out);
        return $out;
    }
    public static function retake(PDO $pdo): array
    {
        $out = []; $waiting = self::waiting($pdo);
        foreach (Releases::all($pdo, 30) as $r) {
            if (($r['state'] ?? '') !== 'staged') continue;
            $item = null; foreach ((array) ($r['checks']['items'] ?? []) as $i) if (($i[0] ?? '') === self::ITEM) $item = $i;
            $id = (int) $r['id'];
            // also one with no item at all and nothing waiting for it: its waiting entry went without its verdict being decided
            // (#426, 2026-12-04: passed at 03:08 on main, still staged, no item), so no step would ever read it again
            if ($item === null ? (isset($waiting[$id]) || !self::on($pdo)) : $item[1] !== null) continue;
            if (Releases::held($pdo, $r) !== '') continue;   // the pipeline paused: nothing moves, as for the waiting releases (CTO review, fix 2)
            $v = self::verdict($id);
            if (!$v || $v['phase'] !== 'after-done' || !in_array($v['verdict'], ['pass', 'block'], true) || $v['run'] === '' || str_contains((string) ($item[2] ?? ''), $v['run'])) continue;
            // a verdict is taken once, even if deciding it throws before the release is saved (CTO review, fix 1): its run is kept first
            $st = $pdo->prepare('SELECT v FROM site_release_settings WHERE k = ?'); $st->execute(['ba-retake:' . $id]);
            if ((string) $st->fetchColumn() === $v['run']) continue;
            $pdo->prepare('REPLACE INTO site_release_settings (k, v) VALUES (?, ?)')->execute(['ba-retake:' . $id, $v['run']]);
            $line = self::$decideFn ? (string) (self::$decideFn)($id, $v) : Releases::checkedByAdvocates($pdo, $id, $v, false);
            foreach ($v['far'] as $n) Releases::noteFromCheck($pdo, $id, $n);
            $out[] = 'Release #' . $id . ' (a later look took its verdict): ' . $line;
        }
        return $out;
    }
```

Releases.php (live) line 69: `id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY` (site_releases): a release id is never reused. A release reaches 'staged' only through its own staging step (Releases.php:782), and each look's verdict file is keyed by that id.
