<?php
// #2125 blueprint stage B: the readiness lines (#2109's "a feature not set up, such as a missing table or migration", ~60 modes).
//   1. only structure checks are lines (a table or column there); a key or service check is never one;
//   2. a class whose ready() is false is ONE alarm (ready:<Class>), not a ticket per read; one that passes raises nothing;
//   (a structure check is LIMIT 0 or 1, SHOW TABLES/COLUMNS or information_schema)
//   3. the table made, the alarm clears itself; a class that throws is red, never thrown;
//   4. hourly (the throttle), unless forced; 5. the real library: every ready(PDO) class found is read from the source.
require __DIR__ . '/_boot.php';
$dir = sys_get_temp_dir() . '/ready-' . getmypid(); mkdir($dir);
file_put_contents($dir . '/ReadyGoodX.php', "<?php\nfinal class ReadyGoodX {\n    public static function ready(PDO \$pdo): bool { try { \$pdo->query('SELECT 1 FROM rl_good LIMIT 0'); return true; } catch (Throwable) { return false; } }\n}\n");
file_put_contents($dir . '/ReadyBadY.php', "<?php\nfinal class ReadyBadY {\n    /** x */\n    public static function ready(PDO \$pdo): bool\n    {\n        try { \$pdo->query('SELECT 1 FROM rl_bad LIMIT 0'); return true; } catch (Throwable \$e) { return false; }\n    }\n}\n");
file_put_contents($dir . '/ReadyKeyZ.php', "<?php\nfinal class ReadyKeyZ {\n    public static function ready(PDO \$pdo): bool { return getenv('SOME_KEY') !== false && \$pdo->query('SELECT 1 FROM rl_none LIMIT 0'); }\n}\n");
file_put_contents($dir . '/ReadyBoomW.php', "<?php\nfinal class ReadyBoomW {\n    public static function ready(PDO \$pdo): bool { \$pdo->query('SHOW TABLES LIKE \"x\"'); throw new RuntimeException('boom'); }\n}\n");
$pdo->exec('CREATE TABLE rl_good (id INT)');
ControlSensor::$libDir = $dir;
$cl = ControlSensor::readyClasses();
$ok('1. structure checks are lines; a key check is not', array_keys($cl) === ['ReadyBadY', 'ReadyBoomW', 'ReadyGoodX'], array_keys($cl));
$red = ControlSensor::readiness($pdo, true);
$open = fn () => array_column(array_filter($pdo->query("SELECT akey, level, cleared_at FROM control_alarms WHERE akey LIKE 'ready:%'")->fetchAll(PDO::FETCH_ASSOC), fn ($r) => $r['cleared_at'] === null), 'level', 'akey');
$ok('2. each red class is one alarm, a warning; the good one none', $open() === ['ready:ReadyBadY' => 'warning', 'ready:ReadyBoomW' => 'warning'] && $red === ['ReadyBadY', 'ReadyBoomW'], [$open(), $red]);
ControlSensor::readiness($pdo, true); ControlSensor::readiness($pdo, true);
$ok('2. … read again, still one alarm each (a count, never a stream)', (int) $pdo->query("SELECT COUNT(*) FROM control_alarms WHERE akey = 'ready:ReadyBadY'")->fetchColumn() === 1);
$ok('2. … no ticket yet (it opens only if it stays down: SystemTickets)', (int) $pdo->query("SELECT COUNT(*) FROM control_gauge_tasks")->fetchColumn() === 0);
$ok('4. the throttle: inside the hour a plain read does nothing', ControlSensor::readiness($pdo) === []);
$pdo->exec('CREATE TABLE rl_bad (id INT)');
ControlSensor::readiness($pdo, true);
$ok('3. the table made: its alarm clears itself; the thrower stays', $open() === ['ready:ReadyBoomW' => 'warning'], $open());
$a = $pdo->query("SELECT means, todo FROM control_alarms WHERE akey = 'ready:ReadyBoomW'")->fetch(PDO::FETCH_ASSOC);
$ok('3. … its words say what is wrong and what to do', str_contains($a['means'], 'not set up') && str_contains($a['todo'], 'database updates'), $a);
// the watch carries it (hourly there)
$pdo->exec("DELETE FROM site_release_settings WHERE k = 'sensor:ready'");
ControlSensor::$searchProbe = fn () => [true, 'ok']; ControlSensor::$signinProbe = fn () => [true, 'ok']; ControlSensor::$payProbe = fn () => ['na', ''];
$w = ControlSensor::watch($pdo);
$ok('4. the board\'s watch reads the lines', str_contains($w, '1 not set up'), $w);
// 5. the real library
ControlSensor::$libDir = null;
$all = ControlSensor::readyClasses();
$ok('5. the real library: dozens of classes found from the source', count($all) >= 40 && isset($all['Landmarks']), count($all));
$ok('5. … each is a real file with its class, and none reads a key', count(array_filter($all, fn ($f, $c) => is_file($f) && !preg_match('/getenv\\(|Env::/', (string) substr((string) file_get_contents($f), (int) strpos((string) file_get_contents($f), 'function ready(PDO'), 200)) && str_contains((string) file_get_contents($f), 'class ' . $c), ARRAY_FILTER_USE_BOTH)) === count($all));
array_map('unlink', glob($dir . '/*')); rmdir($dir);
$done();
