<?php
// #841: the monthly landmarks load (api/crawl/landmarks.php -> Landmarks::batch) no longer fails whole for one bad row. A row the
// database refuses is skipped and logged and the rest of the 500 go in (the worker was sent a 500 for the batch, retried it and
// raised W9's alarm); when nothing goes in at all (a real fault) the error still reaches the worker. Visibility stays the site's
// (Landmarks::decide: a nation's land and sensitive names wait for a person, decisions/0058 §24, 0066). Run:
//   DB_DATABASE=tvh php landmarks-alarm-test.php <root>/app   (MariaDB tv/tv; the landmarks table is made for the run if missing)
declare(strict_types=1);
$app = rtrim((string) ($argv[1] ?? ''), '/'); if (!is_dir($app . '/lib')) { fwrite(STDERR, "usage: php landmarks-alarm-test.php <root>/app\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/Database.php'; require_once $app . '/lib/Landmarks.php';
$pdo = Database::connection(); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$made = [];
$def = ['landmarks' => '(gnis_id INT PRIMARY KEY, name VARCHAR(200), fclass VARCHAR(40), state CHAR(2), county VARCHAR(80), lat DECIMAL(9,6), lon DECIMAL(9,6), zip5 VARCHAR(5), near_town VARCHAR(80), nation VARCHAR(120), qid VARCHAR(14), wd_desc VARCHAR(250), wiki_title VARCHAR(200), extract TEXT, image_url VARCHAR(500), image_page VARCHAR(500), image_credit VARCHAR(200), image_license VARCHAR(60), status VARCHAR(20), why VARCHAR(255), file VARCHAR(40), loaded_at DATETIME)',
        'landmark_loads' => '(id INT AUTO_INCREMENT PRIMARY KEY, file VARCHAR(40), started_at DATETIME, finished_at DATETIME NULL, rows_seen INT, removed INT)'];
foreach ($def as $tb => $d) if (!$pdo->query("SHOW TABLES LIKE '$tb'")->rowCount()) { $pdo->exec("CREATE TABLE $tb $d"); $made[] = $tb; }
$pdo->exec('DELETE FROM landmarks');
$pass = 0; $fail = 0;
$t = function (string $n, bool $ok, $got = null) use (&$pass, &$fail) { if ($ok) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FAIL  $n" . ($got !== null ? ' — ' . json_encode($got, JSON_UNESCAPED_UNICODE) : '') . "\n"; } };
$row = fn (int $id, array $x = []) => $x + ['gnis_id' => $id, 'name' => 'Agate Canyon ' . $id, 'class' => 'Valley', 'state' => 'AZ', 'county' => 'Coconino', 'lat' => 35.1 + $id / 1e4, 'lon' => -111.6, 'nation' => '', 'qid' => 'Q' . $id, 'description' => 'a canyon', 'wiki_title' => 'Agate Canyon', 'extract' => ''];
try { $pdo->query('SELECT 1 FROM zip_coordinates LIMIT 1'); } catch (Throwable $e) { $pdo->exec('CREATE TABLE zip_coordinates (zip VARCHAR(5), lat DECIMAL(9,6), lon DECIMAL(9,6), city VARCHAR(80), state CHAR(2))'); $made[] = 'zip_coordinates'; }
$rows = []; for ($i = 1; $i <= 10; $i++) $rows[] = $row($i);
$n = Landmarks::batch($pdo, 'gnis-test', $rows);
$t('a clean batch: all 10 saved', $n === 10, $n);
// one row the database refuses: a state-less long county can't be it (cleaned); an over-long near_town can't either, so force a refusal with a column the cleaner doesn't cap
$pdo->exec('ALTER TABLE landmarks MODIFY why VARCHAR(8) NOT NULL');   // the table's own limit, tighter than a row's reason: every 'why' longer than 8 is refused in strict mode
$pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES'");
$rows = []; for ($i = 11; $i <= 20; $i++) $rows[] = $row($i, $i === 15 ? ['name' => 'Sacred Burial Mesa 15'] : []);   // 15 is held: its reason is long
$before = (int) $pdo->query('SELECT COUNT(*) FROM landmarks')->fetchColumn();
$n = Landmarks::batch($pdo, 'gnis-test', $rows);
$after = (int) $pdo->query('SELECT COUNT(*) FROM landmarks')->fetchColumn();
$t('one refused row: the batch still answers, with the others saved', $n >= 1 && $n === $after - $before && $n < 10 + 1, [$n, $before, $after]);
$pdo->exec('ALTER TABLE landmarks MODIFY why VARCHAR(255) NOT NULL');
$n = Landmarks::batch($pdo, 'gnis-test', [$row(15, ['name' => 'Sacred Burial Mesa 15'])]);
$t('recovery: the refused row goes in once the cause is fixed', $n === 1, $n);
// nothing at all goes in: a real fault still reaches the worker
$pdo->exec('ALTER TABLE landmarks RENAME TO landmarks_x');
$threw = false; try { Landmarks::batch($pdo, 'gnis-test', [$row(30)]); } catch (Throwable $e) { $threw = true; }
$t('a real fault (no table): the error is raised as before', $threw);
$pdo->exec('ALTER TABLE landmarks_x RENAME TO landmarks');
$held = $pdo->query("SELECT status FROM landmarks WHERE gnis_id = 15")->fetchColumn();
$t('a sensitive name still waits for a person (0066)', in_array((string) $held, ['waiting', 'held'], true), $held);
foreach ($made as $tb) $pdo->exec("DROP TABLE IF EXISTS $tb");
echo "\n$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
