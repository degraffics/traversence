<?php
// Direct upload r3 (#2261): System Configuration → Direct upload (app/admin/direct-upload-console.php) in each state, rendered with the real classes
// and seams (there is no Test Founder login). No MariaDB.
//   php tools/support-step3-tests/page.php <site root>/app [<dir to write the states' pages to, for page.mjs>]
declare(strict_types=1);
$app = rtrim($argv[1] ?? '', '/'); if (!is_file($app . '/admin/direct-upload-console.php')) { fwrite(STDERR, "usage: php page.php <site root>/app [outdir]\n"); exit(2); }
putenv('TV_TEST=1');
require_once $app . '/lib/DirectUpload.php'; require_once $app . '/lib/GaugeTasks.php';
if (!function_exists('tv_w_e')) { function tv_w_e(string $s): string { return htmlspecialchars($s, ENT_QUOTES); } }
require_once $app . '/admin/direct-upload-console.php';
$fails = 0; $n = 0;
$ok = function (string $name, bool $c, $got = null) use (&$fails, &$n) { $n++; echo ($c ? 'PASS ' : 'FAIL ') . $name . (!$c && $got !== null ? ' — ' . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 300) : '') . "\n"; if (!$c) $fails++; };
$out = $argv[2] ?? ''; if ($out !== '') @mkdir($out, 0777, true);
$save = function (string $name, string $html) use ($out) { if ($out !== '') file_put_contents($out . '/' . $name . '.html', '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body>' . $html); };

$store = DirectUpload::store(); $ids = ['direct-20261218-151500-a1b2' => ['2026-12-18T15:15:00+00:00', 2171, 'The sync reverted a hand upload of TaskCall.php', ['app/lib/TaskCall.php' => [], 'app/lib/NewThing.php' => []], null, 2306], 'direct-20261217-224000-c3d4' => ['2026-12-17T22:40:00+00:00', 2125, 'An earlier fix, put back', ['app/lib/X.php' => []], '2026-12-17T23:02:00+00:00', 0]];
foreach ($ids as $id => [$at, $t, $why, $files, $un, $lk]) { @mkdir($store . '/' . $id, 0777, true); file_put_contents($store . '/' . $id . '/manifest.json', json_encode(['id' => $id, 'at' => $at, 'ticket' => $t, 'reason' => $why, 'files' => $files, 'undone' => $un, 'linked' => $lk])); }

// a package on disk
$tmp = sys_get_temp_dir() . '/dup-' . bin2hex(random_bytes(3)); @mkdir($tmp);
$zp = $tmp . '/fix.zip'; $z = new ZipArchive(); $z->open($zp, ZipArchive::CREATE); $z->addFromString('app/lib/TaskCall.php', "<?php\n"); $z->addFromString('app/lib/QueueDispatch.php', "<?php\n"); $z->addFromString('app/lib/Releases.php', "<?php\n"); $z->close();
$row = ['id' => 2305, 'what' => 'Fix TaskCall.php start after the sync reverted it', 'item' => '', 'cleared_at' => null, 'undone_at' => null, 'stage' => 'building', 'done_when' => 'a defined check', 'rel' => 'fix.zip'];
$mine = fn (string $p) => ['path' => $p, 'kind' => 'change', 'why' => '#2305 · fix', 'session' => 'Builder (session_x)', 'until' => time() + 7200];
$claims = [$mine('app/lib/TaskCall.php'), $mine('app/lib/QueueDispatch.php'), $mine('app/lib/Releases.php')];
DirectUpload::$claimsFn = function () use (&$claims) { return $claims; };
DirectUpload::$packageFn = fn ($pdo, array $t) => [$zp, 'fix.zip', ''];
$pdo = new PDO('sqlite::memory:'); $pdo->exec("CREATE TABLE control_gauge_tasks (id INTEGER PRIMARY KEY, kind TEXT, ticket TEXT, what TEXT, stage TEXT, done_when TEXT, cleared_at TEXT, undone_at TEXT)");
$pdo->exec("INSERT INTO control_gauge_tasks VALUES (2305, 'fix', 'work', 'Fix TaskCall.php start', 'building', 'dw', NULL, NULL), (2299, 'fix', 'work', 'Restore Releases.php after sync revert', 'implementation', 'dw', NULL, NULL), (2290, 'fix', 'work', 'Still planning', 'planning', 'dw', NULL, NULL)");
$rp = new ReflectionProperty('GaugeTasks', 'ready'); $rp->setAccessible(true); $rp->setValue(null, true);
DirectUpload::$founderFn = function () {};
DirectUpload::$taskFn = function (int $id) use (&$row) { return $id === (int) $row['id'] ? $row : null; };

// READY: every file held by this ticket
$f = tv_admin_mod_directupload($pdo, 2305); $save('ready', $f);
$ok('ready: the ticket number is text with a link to the ticket, never an input (it comes with the link)', str_contains($f, '#2305</a>') && !preg_match('/<input[^>]*id="du-t"/', $f) && str_contains($f, 'href="/admin/config/control?tab=development#wq-2305"'));
$ok('ready: the reason is one of four, plus a sentence that is spell-checked (R25)', substr_count($f, '<option value=') === 5 /* the four reasons and the prompt */ && str_contains($f, 'id="du-r" rows="2" data-spell'));
$ok('ready: "Before you send" is one line, "Ready · 4 of 4", folded', str_contains($f, 'Ready · 4 of 4') && preg_match('/<details><summary><h3>Before you send/', $f) === 1);
$ok('ready: "Files" says the 3 in the package are all held by this ticket, folded', str_contains($f, '3 in the package, all held by this ticket') && preg_match('/<details><summary><h3>Files/', $f) === 1);
$ok('ready: two send cards, each with a heading, one next-step line and one button', str_contains($f, '<h3>Ticket\'s package</h3>') && str_contains($f, '<h3>Upload manually</h3>') && str_contains($f, 'Next: send fix.zip (3 files).') && substr_count($f, 'data-tv-status') >= 3);
$ok('ready: every status line is a next step, never "Success" (R23, R24)', !str_contains($f, 'Success') && preg_match_all('/data-tv-status[^>]*>([^<]*)</', $f, $m) && !array_filter($m[1], fn ($x) => $x !== '' && !str_starts_with(trim(strip_tags($x)), 'Next:') && !str_starts_with(trim($x), '<b>Next:')), $m[1] ?? null);
$ok('ready: both buttons start asleep until the reason is in, the package asks once (TvAsk.gate) and nothing uses a browser dialog (R24)', preg_match('/data-du="package" disabled/', $f) === 1 && preg_match('/data-du="manual" disabled/', $f) === 1 && str_contains($f, 'ask(pk,') && str_contains($f, 'TvAsk.gate(b,') && !preg_match('/\b(alert|confirm|prompt)\s*\(/', $f));
$ok('ready: the package goes by act package, the files through the one uploader to site_zip_direct with the reason key and the file\'s path (R31)', str_contains($f, 'act:"package"') && str_contains($f, 'TvUpload.bind(f,{target:"site_zip_direct"') && str_contains($f, 'reason_key:k.value') && str_contains($f, 'data-art="upload"') && str_contains($f, ' multiple '));
$ok('ready: the sent card replaces the two cards (it is not a separate block)', str_contains($f, 'data-du-sent') && str_contains($f, 'getElementById("du-send").style.display="none"'));
$ok('ready: the history is folded, newest first, with a linked ticket, a time in the viewer\'s zone (R27) and Undo on the live upload only (R23)', strpos($f, 'direct-20261218-151500-a1b2') < strpos($f, 'direct-20261217-224000-c3d4') && substr_count($f, 'data-tv-time') === 3 && substr_count($f, 'data-du-undo=') === 1 && str_contains($f, 'linked <a') && str_contains($f, '#2306') && preg_match('/<details><summary><h3>Direct uploads/', $f) === 1);
$ok('ready: Undo asks through TvAsk.gate once, and its icon is a 30px flat SVG, never an emoji (R17)', substr_count($f, 'TvAsk.gate(u,') === 1 && str_contains($f, '.du-ic{flex:0 0 30px;width:30px;height:30px') && str_contains($f, '<svg'));
$ok('ready: cards are edge-to-edge cards (R17)', substr_count($f, 'ak-card tv-bleed') >= 6);

// BLOCKED: one file held by another ticket
$claims = [$mine('app/lib/TaskCall.php'), $mine('app/lib/QueueDispatch.php'), ['path' => 'app/lib/Releases.php', 'kind' => 'change', 'why' => '#2291 · other', 'session' => 'Builder (session_k9Q2)', 'until' => 1797600000]];
$g = tv_admin_mod_directupload($pdo, 2305); $save('blocked', $g);
$ok('blocked: "Before you send" opens by itself and shows only the failing item, with who holds it and the way forward (R26)', preg_match('/<details open><summary><h3>Before you send/', $g) === 1 && str_contains($g, '3 of 4') && str_contains($g, 'app/lib/Releases.php is held by #2291, Builder (session_k9Q2)') && str_contains($g, 'Next: Ask the holder') && !str_contains(explode('Files', $g)[0] . '', 'Past planning'));
$ok('blocked: "Files" opens with the count needing attention', preg_match('/<details open><summary><h3>Files/', $g) === 1 && str_contains($g, '1 of 3 need attention'));
$ok('blocked: the package card says to clear it, and no claim is written (the page only reads: no DocsRepo, no checkout write)', str_contains($g, 'Next: clear what is listed above.') && !preg_match('/DocsRepo|saveDelivery|checkouts\.json/', $g));
$claims = [$mine('app/lib/TaskCall.php')];
$g2 = tv_admin_mod_directupload($pdo, 2305);
$ok('blocked: a file nobody reserved for this ticket is named as such', str_contains($g2, 'reserved by this ticket') && str_contains($g2, 'QueueDispatch.php'));
$row['stage'] = 'planning'; $row['done_when'] = '';
$g3 = tv_admin_mod_directupload($pdo, 2305);
$ok('blocked: a ticket still at planning with no Done-when names both, each with its way forward, and the manual way is not offered a wake', str_contains($g3, 'still at planning') && str_contains($g3, 'no Done-when') && str_contains($g3, 'Next: Finish its planning') && str_contains($g3, '"base":false'));
$row['stage'] = 'building'; $row['done_when'] = 'a defined check';
DirectUpload::$packageFn = fn ($pdo, array $t) => [null, '', 'The ticket names no release yet (queue.py release <id> <zip>).'];
$claims = [$mine('app/lib/TaskCall.php')];
$g4 = tv_admin_mod_directupload($pdo, 2305);
$ok('blocked: no package says why and offers the manual way (R26)', str_contains($g4, 'no package (The ticket names no release yet') && str_contains($g4, 'Upload files by hand') && str_contains($g4, '"pkg":false'));
DirectUpload::$packageFn = fn ($pdo, array $t) => [$zp, 'fix.zip', ''];

// NO TICKET: the ones that qualify
$l = tv_admin_mod_directupload($pdo, 0); $save('none', $l);
$ok('no ticket: it lists the tickets that qualify, each linking in with its number, and nothing else (no ticket made, none typed)', str_contains($l, '?ticket=2305') && str_contains($l, '?ticket=2299') && !str_contains($l, '?ticket=2290') && !str_contains($l, '<input') && str_contains($l, 'Next: open the ticket this is for.'));
$pdo->exec('DELETE FROM control_gauge_tasks'); $l2 = tv_admin_mod_directupload($pdo, 0);
$ok('no ticket: none qualifying says what a ticket needs (R26)', str_contains($l2, 'Next: none qualifies') && str_contains($l2, 'Done-when'));

// NOT THE FOUNDER: greyed with the reason
$why = 'Only the Founder, signed in with their own staff login, can upload straight onto the live site';
DirectUpload::$founderFn = function () use ($why) { throw new InvalidArgumentException($why . '.'); };
$o = tv_admin_mod_directupload($pdo, 2305); $save('nf', $o);
$ok('other staff: the button and Undo are disabled with the reason as their title, the status line says why (R26), and no script runs', preg_match('/data-du="package" disabled title="' . preg_quote($why, '/') . '"/', $o) === 1 && preg_match('/data-du-undo="direct-20261218-151500-a1b2"[^>]*title="' . preg_quote($why, '/') . '" disabled/', $o) === 1 && str_contains($o, $why . '.') && !str_contains($o, '<script>') && !str_contains($o, 'du-k'), $o);
$ok('other staff: nothing of the ticket is read (no files, no claims shown)', !str_contains($o, 'Before you send') && !str_contains($o, 'Files'));
DirectUpload::$founderFn = function () {};

// wiring
$man = (string) file_get_contents($app . '/admin/manifests.php'); $sec = (string) file_get_contents($app . '/admin/sections.php'); $cc = (string) file_get_contents($app . '/admin/control-console.php'); $ap = (string) file_get_contents($app . '/../website/api/direct-upload.php');
$ok('manifest: "directupload" is a Config section named Direct upload (R14), and sections.php loads its console', str_contains($man, "'directupload' => \$W('Direct upload'") && str_contains($man, "'tv_admin_mod_directupload'") && str_contains($sec, 'direct-upload-console.php'));
$ok('entry: the old Work queue\'s ticket view links to ?ticket=<id> for a Founder on a ticket past planning, and only then', str_contains($cc, '/admin/config/directupload?ticket=') && str_contains($cc, 'DirectUpload::STAGES_OK') && str_contains($cc, 'DirectUpload::may()[0]'));
$ok('endpoint: Founder only, CSRF, act package added with the reason key, no browser dialog', str_contains($ap, "case 'package'") && str_contains($ap, 'DirectUpload::applyPackage') && str_contains($ap, 'DirectUpload::needFounder()') && str_contains($ap, 'Response::requireCsrf()'));
$ok('DirectUpload::may says yes for the Founder and the reason for anyone else', (function () { DirectUpload::$founderFn = function () {}; $a = DirectUpload::may(); DirectUpload::$founderFn = function () { throw new InvalidArgumentException('Nope.'); }; $b = DirectUpload::may(); return $a === [true, ''] && $b === [false, 'Nope']; })());

echo "\n" . ($fails ? "$fails of $n FAILED" : "all $n passed") . "\n";
exec('rm -rf ' . escapeshellarg($store . '/direct-20261218-151500-a1b2') . ' ' . escapeshellarg($store . '/direct-20261217-224000-c3d4') . ' ' . escapeshellarg($tmp));
exit($fails ? 1 : 0);
