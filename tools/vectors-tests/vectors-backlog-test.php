<?php
// #862: the vector index catches up. Gemini's free tier counts CALLS (about 1,000 a day, shared), so Vectors::tick sends up to
// Vectors::BATCH listings in ONE batchEmbedContents call (never one call a listing), writes them to Supabase in one POST, moves
// 'vectors:since' past what it did, stops at the first call that doesn't go (and says why), never sends a confidential place, and
// a second run takes up where the first stopped until none are waiting (the pre-flight's 'none waiting').
// Both services are stood in for (Vectors::$http). Run: DB_DATABASE=tvh php vectors-backlog-test.php <root>/app  (MariaDB tv/tv)
declare(strict_types=1);
$app = rtrim((string) ($argv[1] ?? ''), '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php vectors-backlog-test.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1'); putenv('SUPABASE_URL=https://x.supabase.test'); putenv('SUPABASE_SERVICE_KEY=k'); putenv('GEMINI_API_KEY=g');
require_once $app . '/lib/Database.php'; require_once $app . '/lib/Vectors.php'; require_once $app . '/lib/SearchIndex.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$made = [];
foreach (['entities' => '(id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190), entity_type VARCHAR(20), category_id INT NULL, is_suppressed TINYINT DEFAULT 0, updated_at DATETIME)',
          'categories' => '(id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100))',
          'entity_metadata' => '(id INT AUTO_INCREMENT PRIMARY KEY, entity_id INT, meta_key VARCHAR(60), meta_value TEXT)'] as $tb => $def)
    if (!$pdo->query("SHOW TABLES LIKE '$tb'")->rowCount()) { $pdo->exec("CREATE TABLE $tb $def"); $made[] = $tb; }
$pdo->exec('DELETE FROM entities'); $pdo->exec('DELETE FROM entity_metadata');
foreach (['vectors:since', 'vectors:stop'] as $k) SearchIndex::setState($pdo, $k, '');
SearchIndex::setState($pdo, 'vectors:day:' . gmdate('Y-m-d'), '0');
$pdo->exec("REPLACE INTO ai_features (feature, enabled, model, per_day, month_usd, searches, updated_by, provider) VALUES ('vector_index', 1, 'gemini-embedding-001', 0, 0, 0, 0, 'gemini')");
try { $pdo->exec('DELETE FROM service_issues'); } catch (Throwable $x) {}   // no hold left from an earlier run
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$N = 130; $ins = $pdo->prepare("INSERT INTO entities (name, entity_type, is_suppressed, updated_at) VALUES (?, 'merchant', 0, ?)");
for ($i = 1; $i <= $N; $i++) $ins->execute(['Place ' . $i, gmdate('Y-m-d H:i:s', 1700000000 + $i)]);
$calls = ['gemini' => 0, 'supabase' => 0, 'texts' => 0, 'rows' => 0]; $gemOk = true;
Vectors::$http = function (string $m, string $url, array $h, ?string $body) use (&$calls, &$gemOk) {
    if (str_contains($url, 'batchEmbedContents')) {
        $calls['gemini']++; if (!$gemOk) return [429, '{"error":"quota"}', ''];
        $rq = json_decode((string) $body, true)['requests']; $calls['texts'] += count($rq);
        return [200, json_encode(['embeddings' => array_map(fn () => ['values' => array_fill(0, Vectors::DIM, 0.1)], $rq)]), ''];
    }
    if (str_contains($url, 'tv_vectors')) { $calls['supabase']++; $calls['rows'] += count(json_decode((string) $body, true) ?: []); return [201, '', '']; }
    return [500, '', 'unexpected ' . $url];
};
$off = Vectors::off($pdo);
$t('the index may run in the test (off() says nothing)', $off === null, $off);
$behind = fn () => (int) $pdo->query("SELECT COUNT(*) FROM entities WHERE entity_type='merchant' AND is_suppressed=0 AND updated_at > " . $pdo->quote(SearchIndex::state($pdo, 'vectors:since') ?: '2000-01-01'))->fetchColumn();
$n1 = Vectors::tick($pdo, 100);
$t('one run indexes 100 listings', $n1 === 100, $n1);
$t('…in 2 Gemini calls (50 a call), not 100', $calls['gemini'] === 2 && $calls['texts'] === 100, $calls);
$t('…and 2 Supabase writes of 100 rows', $calls['supabase'] === 2 && $calls['rows'] === 100, $calls);
$t('30 still wait', $behind() === 30, $behind());
// failure: Gemini refuses; nothing moves, the reason is kept
$gemOk = false; $b0 = $behind(); $n2 = Vectors::tick($pdo, 100);
$t('failure: Gemini 429 indexes none and moves nothing', $n2 === 0 && $behind() === $b0, [$n2, $behind()]);
$t('…and says why', str_contains((string) SearchIndex::state($pdo, 'vectors:stop'), 'UTC'), SearchIndex::state($pdo, 'vectors:stop'));
// recovery
$why = (string) SearchIndex::state($pdo, 'vectors:stop');
foreach (['service_issues', 'service_holds'] as $tb) { try { $pdo->exec("DELETE FROM $tb"); } catch (Throwable $x) {} }   // the failed call's hold on Gemini lifts, as it does by itself
$gemOk = true; $n3 = Vectors::tick($pdo, 100);
$t('recovery: the next run takes the last 30', $n3 === 30 && $behind() === 0, [$n3, $behind()]);
$t('…the stop reason is cleared', (string) SearchIndex::state($pdo, 'vectors:stop') === '');
$g = $calls['gemini']; $n4 = Vectors::tick($pdo, 100);
$t('none waiting: a run does nothing and calls nothing', $n4 === 0 && $calls['gemini'] === $g);
// the day's allowance is still kept
SearchIndex::setState($pdo, 'vectors:day:' . gmdate('Y-m-d'), '999999');
$pdo->prepare("INSERT INTO entities (name, entity_type, is_suppressed, updated_at) VALUES ('Late', 'merchant', 0, UTC_TIMESTAMP())")->execute();
$g = $calls['gemini']; $n5 = Vectors::tick($pdo, 100);
$t('past supabase_daily: nothing is sent', $n5 === 0 && $calls['gemini'] === $g);
try { $pdo->exec("DELETE FROM service_issues"); } catch (Throwable $x) {}
Vectors::$http = null; $pdo->exec("DELETE FROM ai_features WHERE feature = 'vector_index'");
foreach ($made as $tb) $pdo->exec("DROP TABLE $tb");
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
