<?php
// tools/report-tests/report-csp-2090.php — #2090 r6 (the CEO, 20:05 UTC, after #715 and #716 were withdrawn on "406 /api/stg-csp.php" on
// /admin/config/control): the Report the board draws can't raise a Content Security Policy report on staging. A CSP report is sent only when
// the page loads something its policy (StagingGate::csp: scripts and styles from 'self' and inline, images, fonts, frames and connections
// from named hosts) doesn't allow. So the Report's page part may hold no element that loads anything: no script, img, iframe, link, object,
// embed, source, video or audio; no src, srcset, style or on* attribute; no url() or @import in its <style>; every link our own path or anchor.
// Checked on the Report as compose() draws it from a full fixture (every section, the Building now table, a ticket title carrying markup
// and an outside URL, which must come out as text).
//   php report-csp-2090.php <app folder: the live sync-app with the build's app/ over it>
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/');
if (!is_file("$app/lib/Report.php")) { fwrite(STDERR, "usage: php report-csp-2090.php <app folder>\n"); exit(2); }
foreach (['Database', 'ControlLog', 'GaugeTasks', 'QueueTruth', 'Report'] as $c) if (is_file("$app/lib/$c.php")) require_once "$app/lib/$c.php";
$f = 0; $n = 0; $ok = function (bool $b, string $w) use (&$f, &$n) { $n++; echo ($b ? '  ok  ' : 'FAIL  ') . $w . "\n"; if (!$b) $f++; };

$now = time(); $evil = 'Fix <img src="https://tracker.example/x.gif"> and <script src="https://evil.example/a.js"></script> https://example.com/page';
$row = fn (int $id, string $sec, array $x = []) => $x + ['id' => $id, 'title' => $id === 3 ? $evil : 'T' . $id, 'stage' => ucfirst($sec), 'at' => gmdate('c', $now - 3600), 'cond' => ['k' => 'queued', 'why' => '', 'until' => ''], 'status' => ['word' => 'Queued'], 'sub' => '', 'sort' => ['due' => PHP_INT_MAX]];
$secs = ['needs' => [], 'planning' => [$row(1, 'planning', ['_late' => true]), $row(2, 'planning')], 'building' => [$row(3, 'building', ['cond' => ['k' => 'progress', 'why' => 'building <b>it</b>', 'until' => ''], 'sess' => ['who' => 'Session', 'id' => 's', 'href' => 'https://claude.ai/code/s']])],
    'implementation' => [], 'confirmation' => [], 'stuck' => [$row(4, 'stuck')], 'done' => [$row(5, 'done', ['_state' => 'done', '_stage' => 'confirmation', 'at' => gmdate('c', $now - 60)])]];
$in = ['now' => $now, 'since' => $now - 86400, 'since_label' => '24 hours ago', 'sections' => $secs,
    'stage_rows' => [['id' => 1, 'ticket' => 'work', 'stage' => 'planning'], ['id' => 2, 'ticket' => 'work', 'stage' => 'planning'], ['id' => 3, 'ticket' => 'work', 'stage' => 'building'], ['id' => 4, 'ticket' => 'work', 'stage' => 'hold'], ['id' => 6, 'ticket' => 'audit', 'stage' => 'found']],
    'verifies' => [5 => [['call' => 'a', 'at' => $now - 100, 'outcome' => 'done']], 2 => [['call' => 'b', 'at' => $now - 50, 'outcome' => 'failed']]], 'confirms' => [], 'releases' => [5 => [['id' => 9, 'zip' => 'x.zip', 'state' => 'live']]],
    'withdrawn' => [['id' => 7, 'zip' => 'w.zip', 'title' => 'w', 'at' => $now - 100]], 'questions' => [1 => 1], 'run_failures' => [['id' => 1, 'at' => $now - 10, 'body' => 'Workflow run failed: see https://github.com/x/y/actions/runs/1']],
    'rulings' => [['id' => 2, 'at' => $now - 500, 'body' => "Founder's direction (Jason): 'never <img src=x onerror=alert(1)> a ticket unattended.' Measure: open tickets to zero"], ['id' => 2, 'at' => $now - 400, 'body' => "Founder's ruling: 'Lift A'."]],
    'jason' => [1], 'opened' => [$now - 100], 'moves' => [['id' => 3, 'from' => 'Planning', 'to' => 'Building', 'at' => $now - 200]],
    'founder' => ['waiting' => [['id' => 8, 'title' => 'Decide <i>it</i>', 'at' => gmdate('Y-m-d H:i:s', $now - 300)]], 'brief' => []]];
$r = Report::compose($in); $html = Report::css() . Report::html($r);
$ok(count($r["sections"]) === 5 && str_contains($html, '<table class="rp-tb">') && str_contains(Report::text($r), 'Directions with no measure set: 1'), 'the fixture draws every section, the Building now table and the Objectives line');

$d = new DOMDocument(); libxml_use_internal_errors(true); $d->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>'); libxml_clear_errors();
$loads = ['script', 'img', 'iframe', 'frame', 'link', 'object', 'embed', 'source', 'video', 'audio', 'track', 'picture', 'svg', 'image', 'form', 'base', 'meta'];
$found = []; foreach ($loads as $tag) if ($d->getElementsByTagName($tag)->length) $found[] = $tag;
$ok(!$found, 'no element that loads anything (script, img, iframe, link, form, base…)' . ($found ? ' (found: ' . implode(', ', $found) . ')' : ''));
$attrs = []; $hrefs = [];
foreach ($d->getElementsByTagName('*') as $el) foreach ($el->attributes as $a) {
    $k = strtolower($a->name);
    if (in_array($k, ['src', 'srcset', 'style', 'background', 'poster', 'data', 'action', 'formaction', 'ping'], true) || str_starts_with($k, 'on')) $attrs[] = $el->nodeName . '[' . $k . ']';
    if ($k === 'href') $hrefs[] = $a->value;
}
$ok(!$attrs, 'no src, style or on* attribute' . ($attrs ? ' (found: ' . implode(', ', array_unique($attrs)) . ')' : ''));
$bad = array_filter($hrefs, fn ($h) => !preg_match('#^(/(?!/)|\#)#', $h));
$ok($hrefs && !$bad, 'every link is our own path or an anchor (' . count($hrefs) . ' links)' . ($bad ? ' (outside: ' . implode(', ', $bad) . ')' : ''));
$css = ''; foreach ($d->getElementsByTagName('style') as $s) $css .= $s->textContent;
$ok($css !== '' && !preg_match('/url\s*\(|@import|expression\s*\(/i', $css), 'its <style> loads nothing (no url(), @import)');
$ok(str_contains($d->textContent, 'Fix <img src="https://tracker.example/x.gif">') && str_contains($d->textContent, "never <img src=x onerror=alert(1)> a ticket"), 'markup and outside URLs in a ticket\'s title or a ruling come out as text, never loaded');
echo $f ? "FAILED $f of $n\n" : "all $n passed\n"; exit($f ? 1 : 0);
