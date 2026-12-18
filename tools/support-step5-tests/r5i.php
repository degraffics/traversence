<?php
// #2263 r5i: after a Support release goes live, an automatic run reads each page its own Done-when names (as the test Executive, 1280 and 390),
// records Go or No-go per item on its ticket, and the release record's "Pages answer" couldn't-check line names that run. No database.
//   php r5i.php <site root>/app [<repo root>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $root = rtrim($argv[2] ?? dirname(__DIR__, 2), '/');
if (!is_file($app . '/lib/ReleaseWatch.php')) { fwrite(STDERR, "usage: php r5i.php <site root>/app [<repo root>]\n"); exit(2); }
$n = 0; $fails = 0;
$ok = function (string $name, bool $c, $i = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . ($c || $i === null ? '' : ' ' . json_encode($i)) . "\n"; if (!$c) $fails++; };
$rw = (string) file_get_contents($app . '/lib/ReleaseWatch.php'); $rl = (string) file_get_contents($app . '/lib/Releases.php');
preg_match('/    public static function supportReadLine\(array \$runs, string \$zip\): string\n    \{.*?\n    \}\n/s', $rw, $m) or exit("FAIL: supportReadLine not found\n");
eval('class RwStub { ' . $m[0] . ' }');
preg_match('/    public static function smokeItem\(array \$answers, string \$host, string \$read = \'\'\): array\n    \{.*?\n    \}\n/s', $rl, $m2) or exit("FAIL: smokeItem not found\n");
eval('class RelStub { ' . $m2[0] . ' }');
$runs = [['Delivery support-step5-r5f: live (release #801, byte-checked)', 'completed', 'success', 'https://x/runs/1'], ['Support live read support-step5-r5g.zip', 'completed', 'failure', 'https://x/runs/2'], ['Delivery support-step5-r5h: live', 'in_progress', '', 'https://x/runs/3']];
$ok('a completed green run reads Go with its link', RwStub::supportReadLine($runs, 'support-step5-r5f.zip') === 'run https://x/runs/1 · Go');
$ok('a red run reads No-go (a re-verify is matched by its zip)', RwStub::supportReadLine($runs, 'support-step5-r5g.zip') === 'run https://x/runs/2 · No-go');
$ok('a run still going reads running', RwStub::supportReadLine($runs, 'support-step5-r5h.zip') === 'run https://x/runs/3 · running');
$ok('no run for the release reads empty', RwStub::supportReadLine($runs, 'other-zip.zip') === '' && RwStub::supportReadLine([], 'a.zip') === '');
$gated = [['/admin/dashboard/support/2', 302, '', 'https://traversence.com/admin/login.php?next=%2Fadmin']];
$a = RelStub::smokeItem($gated, 'traversence.com', 'run https://x/runs/1 · Go');
$ok('the couldn\'t-check line names the automatic run and its Go/No-go, and is still null (never a pass)', $a[1] === null && strpos($a[2], 'support-live-read.yml run (#2271)') !== false && strpos($a[2], 'run https://x/runs/1 · Go') !== false, $a);
$b = RelStub::smokeItem($gated, 'traversence.com');
$ok('with no run yet it names where the run will be', $b[1] === null && strpos($b[2], 'actions/workflows/support-live-read.yml') !== false, $b);
$ok('a pass is unchanged', RelStub::smokeItem([['/x', 200, 'ok', '']], 'h') === ['Pages answer', true, '1 pages answered on h']);
$ok('Releases::checks asks for the read only when a page was gated', strpos($rl, 'ReleaseWatch::supportRead((string) $r[\'zip_name\'])') !== false && strpos($rl, "\$smoke[1] === null") !== false);
// the repo side, through python: per-item Go/No-go, the Done-when's pages, which releases trigger
$py = <<<'PY'
import sys, json; sys.path.insert(0, ROOT + '/tools/page-audit'); import support_verify as s
rel = {'ticket': '2263', 'done_when': [{'page': '/admin/dashboard/support/3', 'shows': 'Confirm category and area'}, {'page': '/admin/dashboard/support/2'}]}
print(s.done_when_text(rel)); print(s.names_support(rel), s.names_support({'done_when': [{'page': '/admin/config/control'}]}))
f = {'donewhen.json': json.dumps({'pages': [{'page': '/a', 'width': 1280, 'read': True, 'shows': [{'words': 'x', 'found': True}]}, {'page': '/a', 'width': 390, 'read': True, 'shows': [{'words': 'y', 'found': False}]}, {'page': '/b', 'width': 390, 'read': False}]}).encode()}
print([(p, w, g) for p, w, g, _ in s.items(f)])
print(s.verdict([{'status': 'pass'}]), s.verdict([{'status': 'fail'}]), s.verdict([{'status': 'unread'}]), s.verdict([]))
PY;
$o = explode("\n", trim((string) shell_exec('python3 -c ' . escapeshellarg('ROOT = ' . var_export($root, true) . "\n" . $py) . ' 2>&1')));
$ok('the Done-when becomes the pages the read opens', ($o[0] ?? '') === '/admin/dashboard/support/3 shows "Confirm category and area"; /admin/dashboard/support/2', $o);
$ok('a release naming a Support page triggers its own read; another does not', ($o[1] ?? '') === 'True False', $o);
$ok('Go, No-go and Unread are told per item, never a pass for an unread page', ($o[2] ?? '') === "[('/a', 1280, 'Go'), ('/a', 390, 'No-go'), ('/b', 390, 'Unread')]", $o);
$ok('the verdict is Go only when every read passed', ($o[3] ?? '') === 'Go No-go Unread Unread', $o);
$wf = (string) file_get_contents($root . '/.github/workflows/support-live-read.yml'); $sl = (string) file_get_contents($root . '/tools/page-audit/support_live.py');
$ok('the workflow runs support_verify.py for the releases that went live, can re-verify several by zip, and is named for its delivery', strpos($wf, 'support_verify.py run') !== false && strpos($wf, 'zips:') !== false && strpos($wf, 'run-name:') !== false && strpos($wf, 'contents: write') !== false);
$ok('support_live.py also triggers on a release whose Done-when names a Support page', strpos($sl, 'names_support') !== false);
foreach (['lib/ReleaseWatch.php', 'lib/Releases.php'] as $f) $ok($f . ' is clean PHP', strpos((string) shell_exec('php -l ' . escapeshellarg($app . '/' . $f) . ' 2>&1'), 'No syntax errors') !== false);
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
