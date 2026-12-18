<?php
// #742: the chain test: opens only on staging, reused while waiting, passes only with all four chain: records, else waits at the first missing step.
// Run: php chain-test.php <root>/app   (DB_HOST/DB_USERNAME/DB_PASSWORD in the environment; it makes and drops its own database chain742)
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/lib/ChainTest.php')) { fwrite(STDERR, "usage: php chain-test.php <root>/app\n"); exit(2); }
$pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1'), getenv('DB_USERNAME') ?: 'tv', getenv('DB_PASSWORD') ?: 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('DROP DATABASE IF EXISTS chain742'); $pdo->exec('CREATE DATABASE chain742 CHARACTER SET utf8mb4'); $pdo->exec('USE chain742');
require_once $app . '/lib/ChainTest.php';
$p = 0; $f = 0; $t = function (string $n, bool $ok, $got = null) use (&$p, &$f) { $ok ? $p++ : $f++; echo ($ok ? '  ok  ' : 'FAIL  ') . $n . (!$ok && $got !== null ? ' — ' . json_encode($got) : '') . "\n"; };
$s = ChainTest::statusFrom([]); $t('no records: waiting at pm-gate', $s['state'] === 'waiting' && $s['next'] === 'pm-gate', $s);
try { ChainTest::open($pdo, false); $t('refused off staging', false); } catch (RuntimeException $x) { $t('refused off staging', str_contains($x->getMessage(), 'staging only')); }
$t('no test ticket yet', ChainTest::latest($pdo) === 0);
$id = ChainTest::open($pdo, true, 'tester'); $t('opened on staging', $id > 0 && ChainTest::latest($pdo) === $id);
$t("a waiting test is reused", ChainTest::open($pdo, true, "tester") === $id);
$t('flagged by its source', ChainTest::isChainTest(GaugeTasks::task($pdo, $id)));
$other = GaugeTasks::add($pdo, 'area:x', 'An ordinary ticket', 'why', 'somewhere else', 'tester', 0);
$t('an ordinary ticket is never marked', ChainTest::mark($pdo, $other, 'pm-gate', 'Project Manager') === false && ChainTest::status($pdo, $other)['state'] === 'waiting');
$order = ['pm-gate' => 'Project Manager', 'tier4-verdict' => 'COO', 'publish' => 'Releases', 'sync' => 'Release watch'];
$i = 0; foreach ($order as $k => $role) {
    $t("mark $k", ChainTest::mark($pdo, $id, $k, $role));
    $t("marking $k again adds nothing", ChainTest::mark($pdo, $id, $k, $role) === false);
    $st = ChainTest::status($pdo, $id); $i++;
    $t("after $i step(s): " . ($i < 4 ? 'waiting at the next' : 'passed'), $i < 4 ? ($st['state'] === 'waiting' && $st['next'] === array_keys($order)[$i]) : ($st['state'] === 'passed' && $st['next'] === ''), $st);
    $t("$k carries role and time", $st['steps'][$k]['done'] && $st['steps'][$k]['role'] === $role && $st['steps'][$k]['at'] !== '', $st['steps'][$k]);
}
$t('after a pass, open returns the passed test (one test ticket; the guard keeps no twin)', ChainTest::open($pdo, true, 'tester') === $id);
$id2 = GaugeTasks::add($pdo, 'area:y', 'A second flagged ticket', 'why', ChainTest::SOURCE . '', 'other', 5);
ChainTest::mark($pdo, $id2, 'sync', 'Release watch'); $s2 = ChainTest::status($pdo, $id2); $t('out of order: still waiting at the first missing step', $s2['state'] === 'waiting' && $s2['next'] === 'pm-gate', $s2);
ChainTest::markAll($pdo, [$other, $id2], 'publish', 'Releases'); $t('markAll marks the chain test only', ChainTest::status($pdo, $id2)['steps']['publish']['done'] && !ChainTest::status($pdo, $other)['steps']['publish']['done']);
$pdo->exec('DROP DATABASE chain742'); echo "\n$p passed, $f failed\n"; exit($f ? 1 : 0);
