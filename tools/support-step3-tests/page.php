<?php
// Support queue step 3 r2: System Configuration → Direct upload (app/admin/direct-upload-console.php), the Founder path rendered with the
// real classes and seams (there is no Test Founder login). No database.
//   php tools/support-step3-tests/page.php <site root>/app [<file to write the Founder's page to, for page.mjs>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/admin/direct-upload-console.php')) { fwrite(STDERR, "usage: php page.php <site root>/app [out.html]\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/DirectUpload.php';
if (!function_exists('tv_w_e')) { function tv_w_e(string $s): string { return htmlspecialchars($s, ENT_QUOTES); } }
require_once $app . '/admin/direct-upload-console.php';
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };

$store = DirectUpload::store(); @mkdir($store . '/direct-20261218-151500-a1b2', 0777, true); @mkdir($store . '/direct-20261217-224000-c3d4', 0777, true);
file_put_contents($store . '/direct-20261218-151500-a1b2/manifest.json', json_encode(['id' => 'direct-20261218-151500-a1b2', 'at' => '2026-12-18T15:15:00+00:00', 'ticket' => 2171, 'reason' => 'The sync reverted a hand upload of TaskCall.php', 'files' => ['app/lib/TaskCall.php' => [], 'app/lib/NewThing.php' => []], 'undone' => null]));
file_put_contents($store . '/direct-20261217-224000-c3d4/manifest.json', json_encode(['id' => 'direct-20261217-224000-c3d4', 'at' => '2026-12-17T22:40:00+00:00', 'ticket' => 2125, 'reason' => 'An earlier fix, put back', 'files' => ['app/lib/X.php' => []], 'undone' => '2026-12-17T23:02:00+00:00']));
$pdo = new PDO('sqlite::memory:');

// the Founder
DirectUpload::$founderFn = function () {};
$f = tv_admin_mod_directupload($pdo);
if (!empty($argv[2])) file_put_contents($argv[2], '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body>' . $f);
$ok('founder: the form has the ticket, why and the zip, and the submit starts disabled', str_contains($f, 'id="du-t"') && str_contains($f, 'id="du-r"') && str_contains($f, 'data-du-file') && preg_match('/data-du="submit" disabled/', $f) === 1);
$ok('founder: the why field is spell-checked (R25)', str_contains($f, 'id="du-r" rows="2" data-spell'));
$ok('founder: no code field, no emailed code anywhere on the page (Jason, 2026-12-18: "uneccessary. I am logged in and this gate is not needed.")', !preg_match('/code|Code/', preg_replace('/<code>.*?<\/code>/', '', $f)) , $f);
$ok('founder: the wake condition needs the ticket and why only', str_contains($f, 'function ok(){return /^#?\d+$/.test(t.value.trim())&&r.value.trim().length>=10}'));
$ok('founder: the zip goes through the one uploader to the site_zip_direct target (R31)', str_contains($f, 'TvUpload.bind(f,{target:"site_zip_direct"') && str_contains($f, 'data-art="upload"'));
$ok('founder: it asks once through TvAsk.gate and answers through TvAsk.say, and uses no browser dialog (R24)', str_contains($f, 'TvAsk.gate(b,') && str_contains($f, 'TvAsk.say(') && !preg_match('/\b(alert|confirm|prompt)\s*\(/', $f));
$ok('founder: both cards are edge-to-edge cards (R17)', substr_count($f, 'ak-card tv-bleed') === 2);
$ok('founder: the history shows both uploads with ticket link, why, file count and a time in the viewer\'s zone (R27)', substr_count($f, 'data-tv-time') === 3 && str_contains($f, '#2171') && str_contains($f, '#wq-2171') && str_contains($f, '2 files') && str_contains($f, '1 file<') && str_contains($f, 'The sync reverted a hand upload of TaskCall.php'));
$ok('founder: Undo is on the live upload only, and the undone one says when it was undone', substr_count($f, 'data-du-undo=') === 1 && str_contains($f, 'data-du-undo="direct-20261218-151500-a1b2"') && str_contains($f, 'Undone <time'));
$ok('founder: Undo asks through TvAsk.gate and the icon is a 30px flat SVG, not an emoji (R17)', str_contains($f, 'TvAsk.gate(u,') && str_contains($f, '.du-ic{flex:0 0 30px;width:30px;height:30px') && str_contains($f, '<svg'));
$ok('founder: the order is newest first', strpos($f, 'direct-20261218-151500-a1b2') < strpos($f, 'direct-20261217-224000-c3d4'));
$ok('founder: the page says it goes live without staging and Verifying runs afterwards', str_contains($f, 'Goes live now, without staging. Verifying runs afterwards.'));

// anyone else: everything greyed with the reason, and no script
$why = 'Only the Founder, signed in with their own staff login, can upload straight onto the live site';
DirectUpload::$founderFn = function () use ($why) { throw new InvalidArgumentException($why . '.'); };
$g = tv_admin_mod_directupload($pdo);
$ok('other staff: ticket, why, zip, submit and Undo are disabled, each with the reason as its title', substr_count($g, 'disabled title="' . $why . '"') >= 3 && preg_match('/data-du="submit" disabled title="' . preg_quote($why, '/') . '"/', $g) === 1 && preg_match('/data-du-undo="direct-20261218-151500-a1b2"[^>]*title="' . preg_quote($why, '/') . '" disabled/', $g) === 1, $g);
$ok('other staff: the status line says why (R26), and no script runs', str_contains($g, $why . '.') && !str_contains($g, '<script>'));

// wiring: the manifest and the sections file
$man = (string) file_get_contents($app . '/admin/manifests.php'); $sec = (string) file_get_contents($app . '/admin/sections.php');
$ok('manifest: "directupload" is a Config section named Direct upload (R14), and sections.php loads its console', str_contains($man, "'directupload' => \$W('Direct upload'") && str_contains($man, "'tv_admin_mod_directupload'") && str_contains($sec, "direct-upload-console.php"));
$ok('DirectUpload::may says yes for the Founder and the reason for anyone else', (function () { DirectUpload::$founderFn = function () {}; $a = DirectUpload::may(); DirectUpload::$founderFn = function () { throw new InvalidArgumentException('Nope.'); }; $b = DirectUpload::may(); return $a === [true, ''] && $b === [false, 'Nope']; })());

echo "\n" . ($fails ? "$fails of $n FAILED" : "all $n passed") . "\n";
exec('rm -rf ' . escapeshellarg($store . '/direct-20261218-151500-a1b2') . ' ' . escapeshellarg($store . '/direct-20261217-224000-c3d4'));
exit($fails ? 1 : 0);
