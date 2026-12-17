<?php
// /api/report.php — the standard Report (#2090; Jason, 2026-12-17: "available from session or site request"), for a session's
// `queue.py report` (through live-read.yml READ=report) and any reader with the site audit's token. The same Report the Control
// Board's Report view shows (/admin/config/control?sreport=1), built by app/lib/Report.php from the live records the same minute.
// Read only: it writes nothing of its own (the queue's own steps that run on any read of it run as on the Board, as queue-read.php).
// Locked as health.php and queue-read.php are: Authorization: Bearer <HEALTH_TOKEN> (or X-Health-Token); off while HEALTH_TOKEN isn't set.
//   GET /api/report.php             -> {ok, at, source: "report", text, report: {at, since, since_label, sections, numbers, errors}}
//   GET /api/report.php?format=text -> the text alone (text/plain), what `queue.py report` prints
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
header('Cache-Control: no-store');

Database::readEnv();
$want = (string) (getenv('HEALTH_TOKEN') ?: '');
if ($want === '') Response::error('The Report read is off (no HEALTH_TOKEN).', 503, 'off');
$got = '';
if (preg_match('/^Bearer\s+(\S+)$/i', (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''), $m)) $got = $m[1];
if ($got === '') $got = (string) ($_SERVER['HTTP_X_HEALTH_TOKEN'] ?? '');
if (!hash_equals($want, $got)) Response::error('Not allowed.', 401, 'not_allowed');

@set_time_limit(120);
require_once __DIR__ . '/../../app/lib/Report.php';
try {
    $r = Report::build(Database::connection());
} catch (Throwable $e) {
    error_log('report: ' . $e->getMessage());
    Response::error('The Report couldn\'t be read: ' . mb_substr($e->getMessage(), 0, 200), 500, 'read_failed');
}
$text = Report::text($r);
if ((string) ($_GET['format'] ?? '') === 'text') { header('Content-Type: text/plain; charset=utf-8'); echo $text; exit; }
foreach ($r['sections'] as &$s) $s['lines'] = array_map([Report::class, 'line'], $s['lines']); unset($s);
Response::json(['ok' => true, 'at' => gmdate('c', (int) $r['at']), 'source' => 'report', 'text' => $text, 'report' => $r]);
