<?php
// #2263 r5f3: the ticket page's CSS (Jason's phone screenshot; run 50383389727): php r5f3.php <built support-ticket-console.php>
$f = $argv[1] ?? ''; $s = is_file($f) ? file_get_contents($f) : ''; $fails = 0;
$ok = function (string $n, bool $c) use (&$fails) { echo ($c ? 'PASS ' : 'FAIL ') . $n . "\n"; if (!$c) $fails++; };
$ok('the Agent cell wraps', strpos($s, 'td.ag{min-width:8.5rem;max-width:28rem;white-space:normal;overflow-wrap:anywhere}') !== false && strpos($s, 'td.ag{white-space:nowrap') === false);
$ok('the subject wraps, no ellipsis', strpos($s, '.st-sj .t{min-width:0;white-space:normal;overflow-wrap:anywhere}') !== false);
$ok('below 768px the ticket clears the Shortcuts float and is full width', strpos($s, '.st-t{display:flex;flex-direction:column;gap:3px;clear:both;width:100%}') !== false);
$ok('the number is never cut', strpos($s, '.st-mh b{flex:1 1 auto;min-width:0;font-size:.9rem;white-space:normal;overflow-wrap:anywhere}') !== false);
echo ($fails ? "$fails FAILED\n" : "all passed\n"); exit($fails ? 1 : 0);
