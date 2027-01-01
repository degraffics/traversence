<?php
// /api/locate.php — POST id=<listing>: place a listing whose pin is only approximate at its street address, now
// (Geocoder::locateOne, decisions/0058 §14). Asked by the map's card when someone opens such a listing. A visit can
// ask at most 20 times an hour. -> {ok, lat, lon, matched[, nation]} or {ok:false}. The point is only the one the listing now shows
// (#489 r2, R33, decisions/0066): on a nation's land, a public place near or nothing; never the Census's raw point.
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/lib/Geocoder.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') Response::error('POST only.', 405, 'method');
$id = (int) ($_POST['id'] ?? 0);
$hour = date('YmdH');
$_SESSION['tv_locate'] = ($_SESSION['tv_locate']['h'] ?? '') === $hour ? $_SESSION['tv_locate'] : ['h' => $hour, 'n' => 0];
if ($id <= 0 || $_SESSION['tv_locate']['n']++ >= 20) Response::json(['ok' => false]);
try {
    $pt = Geocoder::locateOne(Database::connection(), $id);
    Response::json($pt && $pt['lat'] !== null && $pt['lon'] !== null ? ['ok' => true, 'lat' => $pt['lat'], 'lon' => $pt['lon'], 'matched' => (string) ($pt['matched'] ?? '')]
        + (isset($pt['nation']) ? ['nation' => (string) $pt['nation']] : []) : ['ok' => false]);   // #510: nation = held on its land, shown at its public place
} catch (Throwable $e) {
    error_log('locate.php: ' . $e->getMessage());
    Response::json(['ok' => false]);
}
