<?php
// tools/order-tests/qb-probe-standin.php — a local stand-in for Intuit's QuickBooks Payments API, for qb-probe.php only (php -S 127.0.0.1:<port> this).
// It answers as the sandbox is documented to (tokens, charges with capture:false, one capture per charge, void by Request-Id, a GET by id, a card
// on file; a test may set decline_card or fail_tokens in the state file), keeps its state in QBP_STATE and logs every request (method, path, headers, body) to QBP_LOG, so the test reads what was sent.
// It is a stand-in, not Intuit: what Intuit really does is what the probe measures on live.
$state = is_file(getenv('QBP_STATE')) ? (json_decode((string) file_get_contents(getenv('QBP_STATE')), true) ?: []) : [];
$state += ['n' => 0, 'charges' => [], 'byRid' => [], 'tokens' => []];
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = (string) file_get_contents('php://input');
$hdr = function_exists('getallheaders') ? getallheaders() : [];
$rid = (string) ($hdr['Request-Id'] ?? $hdr['request-id'] ?? '');
file_put_contents(getenv('QBP_LOG'), json_encode(['m' => $_SERVER['REQUEST_METHOD'], 'path' => $path, 'host' => $_SERVER['HTTP_HOST'] ?? '', 'rid' => $rid, 'auth' => isset($hdr['Authorization']), 'body' => $body]) . "\n", FILE_APPEND);
$j = json_decode($body, true) ?: [];
$tid = 'standin-' . (++$state['n']);
header('intuit_tid: ' . $tid);
header('Content-Type: application/json');
$say = function (int $code, array $out) use (&$state) { file_put_contents(getenv('QBP_STATE'), json_encode($state)); http_response_code($code); echo json_encode($out); exit; };
if ($rid !== '' && isset($state['byRid'][$rid])) $say(200, $state['byRid'][$rid]);   // the same Request-Id: the first answer again
$keep = function (array $out) use (&$state, $rid) { if ($rid !== '') $state['byRid'][$rid] = $out; return $out; };
if (preg_match('#/quickbooks/v4/payments/tokens$#', $path)) {
    if (!empty($state['fail_tokens'])) $say(400, ['errors' => [['code' => 'PMT-4001', 'message' => 'Card could not be tokenized']]]);
    $tok = 'tok' . $state['n'] . str_repeat('x', 8); $state['tokens'][$tok] = (string) ($j['card']['number'] ?? '');
    $say(200, $keep(['value' => $tok]));
}
if (preg_match('#/quickbooks/v4/customers/([^/]+)/cards/createFromToken$#', $path, $m)) {
    // as the sandbox did on a second run (record 43648 on #2372): the same card kept again is a 409 PMT-4009 naming the card already on file
    $num = (string) ($state['tokens'][$j['value'] ?? ''] ?? ''); $key = $m[1] . '|' . $num;
    if ($num !== '' && isset($state['cards'][$key])) $say(409, ['errors' => [['code' => 'PMT-4009', 'type' => 'invalid_request', 'message' => 'Card already exists.', 'detail' => 'Existing Card id is ' . $state['cards'][$key] . '.']]]);
    $id = 'CARD' . $state['n']; if ($num !== '') { $state['cards'][$key] = $id; }
    $say(201, $keep(['id' => $id, 'number' => 'xxxxxxxxxxxx1111', 'cardType' => 'Visa']));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('#/quickbooks/v4/payments/charges$#', $path)) {
    $id = 'EZ' . $state['n'];
    $num = (string) ($state['tokens'][$j['token'] ?? ''] ?? '');
    if ($num !== '' && $num === (string) ($state['decline_card'] ?? '')) $say(201, $keep(['id' => 'EZ' . $state['n'], 'status' => 'DECLINED']));
    $c = ['id' => $id, 'status' => empty($j['capture']) ? 'AUTHORIZED' : 'CAPTURED', 'amount' => $j['amount'] ?? '', 'rid' => $rid, 'captures' => 0];
    $state['charges'][$id] = $c;
    $say(201, $keep($c));
}
if (preg_match('#/quickbooks/v4/payments/charges/([^/]+)/capture$#', $path, $m)) {
    $c = $state['charges'][$m[1]] ?? null;
    if (!$c || $c['status'] !== 'AUTHORIZED') $say(400, ['errors' => [['code' => 'PMT-4000', 'type' => 'invalid_request', 'message' => 'Charge is not in AUTHORIZED state', 'detail' => 'capture']]]);
    $c['status'] = 'CAPTURED'; $c['captured'] = $j['amount'] ?? ''; $state['charges'][$m[1]] = $c;
    $say(201, $keep($c));
}
if (preg_match('#/quickbooks/v4/payments/txn-requests/([^/]+)/void$#', $path, $m)) {
    foreach ($state['charges'] as $id => $c) if ($c['rid'] === $m[1]) { $state['charges'][$id]['status'] = 'VOIDED'; $say(200, $keep(['id' => $id, 'status' => 'VOIDED'])); }
    $say(404, ['errors' => [['code' => 'PMT-4040', 'message' => 'No transaction for that request id']]]);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && preg_match('#/quickbooks/v4/payments/charges/([^/]+)$#', $path, $m)) {
    if (isset($state['charges'][$m[1]])) $say(200, $state['charges'][$m[1]]);
    $say(404, ['errors' => [['code' => 'PMT-4040', 'message' => 'Not found']]]);
}
$say(404, ['errors' => [['code' => 'STANDIN', 'message' => 'The stand-in has no answer for ' . $path]]]);
