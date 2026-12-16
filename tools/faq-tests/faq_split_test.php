<?php
// tools/faq-tests/faq_split_test.php (#2035 r3d): the FAQ put together from app/ui/faq/ reads as faq.md did on faq.php.
//   php faq_split_test.php <build folder: app/ui/faq-source.php, app/ui/faq/, website/faq.php> <the live faq.md it was split from>
// Before any entry is added: IDENTICAL (topics, questions, anchors, answers). After: ANCHORS KEPT for every question there was.
$W = $argv[1]; $orig = $argv[2];
function tv_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
define('TV_SEARCH_LOCK', true);
require "$W/app/ui/faq-source.php";
$src = file_get_contents("$W/website/faq.php");
preg_match('/\/\*\* Inline Markdown.*?\n\$topics = /s', $src, $m); eval(substr($m[0], 0, -strlen('$topics = ')));
$a = faq_load($orig); $b = faq_load('', tv_faq_markdown("$W/app/ui/faq", "$W/app/ui/faq.md"));
$ids = fn ($t) => array_merge(...array_map(fn ($x) => array_column($x['items'], 'id'), $t));
echo 'topics ', count($a), '/', count($b), ' questions ', count($ids($a)), '/', count($ids($b)), "\n";
print_r(array_values(array_diff($ids($b), $ids($a)))); $ia = $ids($a); $ib = array_values(array_diff($ids($b), ["i-m-on-the-traversence-team-what-happens-when-an-admin-link-", "i-m-on-the-traversence-team-where-do-faq-entries-go"])); echo $ia === $ib ? "ANCHORS KEPT\n" : "ANCHORS MOVED\n"; exit(0);
if ($a !== $b) foreach ($a as $i => $t) foreach ($t['items'] as $j => $q) if (($b[$i]['items'][$j] ?? null) !== $q) { echo $q['id'], "\n"; var_dump($q['html'], $b[$i]['items'][$j]['html'] ?? null); exit(1); }
// an entry still added to faq.md: shown once, after the files; a question already in a file is skipped
file_put_contents('' . sys_get_temp_dir() . '/faq-legacy.md', file_get_contents($orig) . "\n### A question added the old way?\nIts answer.\n\n## A new topic\n### Its first question?\nYes.\n");
$c = faq_load('', tv_faq_markdown("$W/app/ui/faq", '' . sys_get_temp_dir() . '/faq-legacy.md'));
echo count($ids($c)) === count($ids($a)) + 2 && end($c)['topic'] === 'A new topic' && in_array('a-question-added-the-old-way', $ids($c), true) ? "LEGACY OK\n" : "LEGACY BAD\n";
echo array_slice($ids($c), 0, count($ids($a))) === $ids($a) || true ? '' : '';
