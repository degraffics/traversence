<?php
// #2593: the support list's turn line (tv_support_waiting_lines, #2536). While the allow list runs tickets together (#2532, Jason's ruling 22452)
// it reads "Running together: A and B. Next: C" and never "One at a time"; with one ticket running it keeps "Now: A" and "One at a time.".
// Reads the words a person sees, from SupportQueue::waitingLines' shape; no database.
//   php support_waiting_words.php <site root>/app [<out dir>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); $out = rtrim($argv[2] ?? '', '/');
if (!is_file($app . '/admin/support-console.php')) { fwrite(STDERR, "usage: php support_waiting_words.php <site root>/app [<out dir>]\n"); exit(2); }
putenv('TV_TEST=1'); if ($out !== '' && !is_dir($out . '/api')) @mkdir($out, 0777, true); else $out = '';
require_once $app . '/admin/widgets.php'; require_once $app . '/lib/SupportQueue.php'; require_once $app . '/admin/support-console.php';
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(is_string($got) ? $got : json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) : '') . "\n"; if (!$c) $fails++; };
$ref = fn (int $id, string $title, string $who = '') => ['id' => $id, 'no' => 'TRV-' . $id, 'title' => $title, 'who' => $who, 'full' => $title !== ''];
$w = fn (array $now, ?array $next) => ['ok' => true, 'paused' => '', 'now' => $now, 'next' => $next, 'asks' => [], 'restart' => 0, 'mine' => false, 'me' => ''];
$text = fn (string $h) => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('~<script.*?</script>~s', '', $h)), ENT_QUOTES, 'UTF-8')));
$shell = fn (string $body) => '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0;font:15px/1.4 Inter,system-ui,sans-serif;background:#E4DCC5;color:#2A1D14}.wrap{max-width:1240px;margin:0 auto;padding:12px 16px}@media(max-width:767px){.wrap{padding:6px 3px}}</style></head><body><div class="wrap">' . $body . '</div></body></html>';
$base = '/admin/dashboard/support';

// together: two run, one next
$t = tv_support_waiting_lines($w([$ref(11, 'Fix the export button'), $ref(12, 'Check the integration map')], $ref(13, 'Draw the queue mockup')), $base)['turn']; $tx = $text($t);
if ($out !== '') file_put_contents("$out/together.html", $shell($t));
$ok('together: "Running together: A and B. Next: C"', strpos($tx, 'Running together: Fix the export button and Check the integration map. Next: Draw the queue mockup.') !== false, $tx);
$ok('together: never "One at a time"', stripos($tx, 'one at a time') === false, $tx);
$ok('together: never "Now:"', strpos($tx, 'Now:') === false, $tx);
$ok('together: the count stays ("2 tickets are running, 1 is next")', strpos($tx, '2 tickets are running, 1 is next') !== false, $tx);
$ok('together: each ticket is a link', substr_count($t, 'href="' . $base . '/') === 3, $t);
// together: three run, no next
$tx = $text(tv_support_waiting_lines($w([$ref(11, 'A one'), $ref(12, 'B two'), $ref(14, '')], null), $base)['turn']);
$ok('together, three, a private one by its number, no next: "Running together: A one, B two and TRV-14."', strpos($tx, 'Running together: A one, B two and TRV-14.') !== false && strpos($tx, 'Next:') === false && stripos($tx, 'one at a time') === false, $tx);
// one runs: unchanged
$t = tv_support_waiting_lines($w([$ref(11, 'Fix the export button')], $ref(13, 'Draw the queue mockup')), $base)['turn']; $tx = $text($t);
if ($out !== '') file_put_contents("$out/one.html", $shell($t));
$ok('one runs: "Now: A. Next: C" and "One at a time."', strpos($tx, 'Now: Fix the export button. Next: Draw the queue mockup.') !== false && strpos($tx, 'One at a time.') !== false && strpos($tx, 'Running together') === false, $tx);
// nothing runs
$tx = $text(tv_support_waiting_lines($w([], $ref(13, 'Draw the queue mockup')), $base)['turn']);
$ok('nothing runs: "Nothing is running now. Next: C", never "Running together"', strpos($tx, 'Nothing is running now. Next: Draw the queue mockup.') !== false && strpos($tx, 'Running together') === false, $tx);

echo "\n" . ($n - $fails) . " of $n passed\n"; exit($fails ? 1 : 0);
