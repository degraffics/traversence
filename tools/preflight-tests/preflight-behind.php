<?php
// tools/preflight-tests/preflight-behind.php (ticket #220): the vector index's pre-flight line (Preflight::supabase) reads
// "Behind: N to go, about X" while Supabase answers, is locked down and the index is only incomplete; "Not ready" only when
// Supabase is down, unlocked, or stalled 24 h; the last batch's stop reason (vectors:stop) is quoted; a trip open from the
// old 'bad' line steps down to a notice with no push; ControlAlarms::actionOf says "Behind: …", never "Down: …".
// On a real MariaDB: TV_TEST=1 php preflight-behind.php <live app/lib> <the build's app/lib>
declare(strict_types=1);
[$lib, $bld] = [$argv[1] ?? '', $argv[2] ?? ''];
require_once dirname(__DIR__) . '/args_guard.php'; tv_args_guard('TV_TEST=1 php preflight-behind.php <live app/lib> <build app/lib>', ['live app/lib' => [$lib, 'ControlAlarms.php'], 'build app/lib' => [$bld, '']]);   // ticket 405: refuse an empty or unsafe path before any copy
if (!is_file($lib . '/ControlAlarms.php') || !is_dir($bld)) { fwrite(STDERR, "usage: TV_TEST=1 php preflight-behind.php <live app/lib> <build app/lib>\n"); exit(2); }
putenv('TV_TEST=1');
$tmp = sys_get_temp_dir() . '/pfb-' . getmypid(); @mkdir($tmp);
exec('cp -r ' . escapeshellarg($lib) . '/. ' . escapeshellarg($tmp));
foreach (['Preflight.php', 'ControlAlarms.php'] as $f) if (is_file($bld . '/' . $f)) { @unlink($tmp . '/' . $f); copy($bld . '/' . $f, $tmp . '/' . $f); }
$root = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'localhost') . ';charset=utf8mb4', getenv('DB_USERNAME') ?: 't', getenv('DB_PASSWORD') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec('DROP DATABASE IF EXISTS pfb'); $root->exec('CREATE DATABASE pfb CHARACTER SET utf8mb4'); $root->exec('USE pfb'); $pdo = $root;
putenv('SUPABASE_URL=https://example-test.supabase.co'); putenv('SUPABASE_SERVICE_KEY=test-key');
foreach (['Database', 'ControlLog', 'SearchIndex', 'ControlAlarms', 'Preflight'] as $c) require_once $tmp . '/' . $c . '.php';
$ok = 0; $bad = 0; $t = function (string $w, bool $p) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . "$w\n"; };
$pdo->exec("CREATE TABLE IF NOT EXISTS search_index_state (k VARCHAR(64) PRIMARY KEY, v VARCHAR(200), v_long MEDIUMTEXT)");
$pdo->exec("CREATE TABLE entities (id INT AUTO_INCREMENT PRIMARY KEY, entity_type VARCHAR(20), is_suppressed TINYINT DEFAULT 0, updated_at DATETIME)");
$pdo->exec("INSERT INTO entities (entity_type, updated_at) VALUES " . implode(',', array_fill(0, 40, "('merchant', '2026-12-01 00:00:00')")));
$sb = new ReflectionMethod('Preflight', 'supabase'); $sb->setAccessible(true);
$code = 206; $anon = 401;
Preflight::$fake = function (string $m, string $u) use (&$code, &$anon) {
    if ($m === 'HEAD') return [$code, '', $code ? '' : 'Could not resolve host', 12, ['content-range' => '0-0/10']];
    return [$anon, '', '', 9, []];
};
SearchIndex::setState($pdo, 'vectors:since', '2026-11-01 00:00:00');   // all 40 changed since: 40 waiting
SearchIndex::setState($pdo, 'vectors:stop', 'Dec 13 01:17 UTC: Gemini\'s background room was used up (20 of 20 by now), so the batch stopped after 8.');

// 1. Supabase answers, locked, incomplete: Behind, quoting its stop reason
$r = $sb->invoke(null, $pdo);
$t('incomplete while Supabase answers reads behind, not bad: ' . $r[0], $r[0] === 'behind');
$t('its words start "Behind: 40 to go"', str_starts_with($r[1], 'Behind: 40 to go'));
$t('its words quote why the last batch stopped (the ~8 an hour cause)', str_contains($r[1], 'Last batch stopped: Dec 13 01:17 UTC: Gemini\'s background room'));
$t('its mark is "Behind"', Preflight::MARKS['behind'] === 'Behind');

// 2. measured: 4 hours later 32 came off: "about X" from the rate
$tr = json_decode(SearchIndex::state($pdo, 'vectors:pf_track'), true); $tr['at0'] = time() - 4 * 3600; SearchIndex::setState($pdo, 'vectors:pf_track', json_encode($tr));
$pdo->exec("UPDATE entities SET updated_at = '2026-10-01 00:00:00' WHERE id <= 32");
$r = $sb->invoke(null, $pdo);
$t('once measured (32 in 4 h, 8 an hour): "Behind: 8 to go, about 1 h": ' . mb_substr($r[1], 0, 60), $r[0] === 'behind' && str_starts_with($r[1], 'Behind: 8 to go, about 1 h'));

// 3. Supabase down: Not ready
$code = 0; $r = $sb->invoke(null, $pdo); $code = 206;
$t('Supabase not answering stays bad', $r[0] === 'bad' && str_contains($r[1], 'didn\'t answer'));
// 4. unlocked: Not ready
$anon = 200; $r = $sb->invoke(null, $pdo); $anon = 401;
$t('answering without our key stays bad', $r[0] === 'bad' && str_contains($r[1], 'WITHOUT our key'));
// 5. complete: ok
$pdo->exec("UPDATE entities SET updated_at = '2026-10-01 00:00:00'");
$r = $sb->invoke(null, $pdo);
$t('complete reads ok, no Behind', $r[0] === 'ok' && !str_starts_with($r[1], 'Behind'));

// 6. the alarm: a trip open from the old 'bad' line steps down to a notice titled Behind, and its action reads Behind
ControlAlarms::ensure($pdo);
$pdo->prepare("INSERT INTO control_alarms (akey, proc, level, kind, title, first_at, last_at, tripped_at) VALUES ('pf:svc:supabase', 'svc:supabase', 'trip', 'check', 'Supabase: Not ready', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute();
$out = ['s' => 'behind', 'said' => 'Behind: 13,270 to go, about 69 days. Last batch stopped: x. Awake, 80 ms.', 'fix' => [], 'extra' => []];
Preflight::alarm($pdo, 'svc:supabase', ['svc', 'Supabase', false], $out);
$a = ControlAlarms::openOf($pdo, 'pf:svc:supabase');
$t('the open trip is now a notice: ' . ($a['level'] ?? '-'), ($a['level'] ?? '') === 'notice' && empty($a['tripped_at']));
$t('its title reads Behind: ' . ($a['title'] ?? ''), str_contains((string) ($a['title'] ?? ''), 'Behind: 13,270 to go, about 69 days'));
$t('its means says it works (not "on a backup")', str_starts_with((string) ($a['means'] ?? ''), 'It works: the index is still filling'));

// 7. actionOf's words, also on a "<line>: Behind: …" title still held as a trip
$act = ControlAlarms::actionOf(['akey' => 'pf:svc:supabase', 'title' => 'Supabase: Behind: 13,270 to go, about 69 days.', 'component' => 'svc:supabase'], 'trip');
$t('actionOf says "Behind: 13,270 to go…", not Down: ' . $act, str_starts_with($act, 'Behind: 13,270 to go') && !str_contains($act, 'Down'));
$act = ControlAlarms::actionOf(['akey' => 'pf:svc:supabase', 'title' => 'Supabase: didn\'t answer', 'component' => 'svc:supabase'], 'trip');
$t('a real outage still reads Down: ' . $act, $act === 'Down: the system is still trying');

// 8. a roll-up of a behind part is amber, never "Not needed yet"
$w = new ReflectionMethod('Preflight', 'worst'); $w->setAccessible(true);
$t('worst([ok, behind]) is warn', $w->invoke(null, ['ok', 'behind']) === 'warn');

$root->exec('DROP DATABASE IF EXISTS pfb'); exec('rm -rf ' . escapeshellarg($tmp));
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
