<?php
// tools/cart-tests/qb-hold-standin.php — a local stand-in for Intuit's QuickBooks Payments API, for test_cart_hold.php (#2372 R1; from #2415's qb-probe-standin.php) (php -S 127.0.0.1:<port> this).
// It answers as the sandbox is documented to (tokens, charges with capture:false, one capture per charge, void by Request-Id, a GET by id, a card
// on file; a test may set decline_card, fail_tokens, refuse_capture (a 402), temp_capture (N answers of PMT-6000) in the state file); a void on a
// captured charge answers 400 PMT-6000 and the capture stands (sandbox 43648). The accounting paths (#2372 r2): query, customer, item, invoice
// (tax 8.6% on TAX lines, or the state's tax_rate), invoice/{id}, its send and void, payment; a requestid repeats the first answer, keeps its state in QBP_STATE and logs every request (method, path, headers, body) to QBP_LOG, so the test reads what was sent.
// It is a stand-in, not Intuit: what Intuit really does is what the probe measures on live.
$state = is_file(getenv('QBP_STATE')) ? (json_decode((string) file_get_contents(getenv('QBP_STATE')), true) ?: []) : [];
$state += ['n' => 0, 'charges' => [], 'byRid' => [], 'tokens' => [], 'invoices' => [], 'payments' => []];
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = (string) file_get_contents('php://input');
$hdr = function_exists('getallheaders') ? getallheaders() : [];
$rid = (string) ($hdr['Request-Id'] ?? $hdr['request-id'] ?? '');
file_put_contents(getenv('QBP_LOG'), json_encode(['m' => $_SERVER['REQUEST_METHOD'], 'path' => $path, 'qs' => (string) ($_SERVER['QUERY_STRING'] ?? ''), 'host' => $_SERVER['HTTP_HOST'] ?? '', 'rid' => $rid, 'auth' => isset($hdr['Authorization']), 'body' => $body]) . "\n", FILE_APPEND);
$j = json_decode($body, true) ?: [];
$tid = 'standin-' . (++$state['n']);
header('intuit_tid: ' . $tid);
header('Content-Type: application/json');
$say = function (int $code, array $out) use (&$state) { file_put_contents(getenv('QBP_STATE'), json_encode($state)); http_response_code($code); echo json_encode($out); exit; };
if ($rid !== '' && isset($state['byRid'][$rid])) $say(200, $state['byRid'][$rid]);   // the same Request-Id: the first answer again
if (!empty($state['slow_ms']) && str_contains($path, '/payments/')) usleep(1000 * (int) $state['slow_ms']);   // a test's slow Intuit (support #58, the CTO's move 545: the sweep's time budget)
if (!empty($state['down']) && str_contains($path, '/payments/')) { $state['down']--; $say(503, ['errors' => [['code' => 'STANDIN-503', 'message' => 'Service unavailable']]]); }   // a test's "no answer", for the next N calls
$keep = function (array $out) use (&$state, $rid) { if ($rid !== '') $state['byRid'][$rid] = $out; return $out; };
if (preg_match('#/quickbooks/v4/payments/tokens$#', $path)) {
    if (!empty($state['fail_tokens'])) $say(400, ['errors' => [['code' => 'PMT-4001', 'message' => 'Card could not be tokenized']]]);
    $tok = 'tok' . $state['n'] . str_repeat('x', 8); $state['tokens'][$tok] = (string) ($j['card']['number'] ?? '');
    $say(200, $keep(['value' => $tok]));
}
if (preg_match('#/quickbooks/v4/customers/([^/]+)/cards/createFromToken$#', $path)) $say(201, $keep(['id' => 'CARD-' . $state['n'], 'number' => 'xxxxxxxxxxxx1111', 'cardType' => 'Visa']));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('#/quickbooks/v4/payments/charges$#', $path)) {
    $id = 'EZ' . $state['n'];
    $num = (string) ($state['tokens'][$j['token'] ?? ''] ?? '');
    if (($j['token'] ?? '') === (string) ($state['decline_token'] ?? '-')) $say(201, $keep(['id' => 'EZ' . $state['n'], 'status' => 'DECLINED']));
    if ($num !== '' && $num === (string) ($state['decline_card'] ?? '')) $say(201, $keep(['id' => 'EZ' . $state['n'], 'status' => 'DECLINED']));
    $c = ['id' => $id, 'status' => empty($j['capture']) ? 'AUTHORIZED' : 'CAPTURED', 'amount' => $j['amount'] ?? '', 'rid' => $rid, 'captures' => 0];
    $state['charges'][$id] = $c;
    $say(201, $keep($c));
}
if (preg_match('#/quickbooks/v4/payments/charges/([^/]+)/capture$#', $path, $m)) {
    $c = $state['charges'][$m[1]] ?? null;
    if (!empty($state['odd_capture'])) { $state['odd_capture']--; $say(201, ['id' => $m[1], 'status' => 'PENDING']); }   // a 2xx with a status we don't know
    if (!empty($state['refuse_capture'])) $say(400, ['errors' => [['code' => 'PMT-5000', 'type' => 'invalid_request', 'message' => 'Card issuer declined the capture']]]);
    if (!empty($state['temp_capture'])) { $state['temp_capture']--; $say(400, ['errors' => [['code' => 'PMT-6000', 'type' => 'system_error', 'message' => 'A temporary error occurred']]]); }
    if (!$c || $c['status'] !== 'AUTHORIZED') $say(400, ['errors' => [['code' => 'PMT-4000', 'type' => 'invalid_request', 'message' => 'Charge is not in AUTHORIZED state', 'detail' => 'capture']]]);
    $c['status'] = 'CAPTURED'; $c['captured'] = $j['amount'] ?? ''; $state['charges'][$m[1]] = $c;
    $say(201, $keep($c));
}
if (preg_match('#/quickbooks/v4/payments/txn-requests/([^/]+)/void$#', $path, $m)) {
    foreach ($state['charges'] as $id => $c) if ($c['rid'] === $m[1] && $c['status'] === 'CAPTURED') $say(400, ['errors' => [['code' => 'PMT-6000', 'type' => 'system_error', 'message' => 'A temporary error occurred']]]);   // sandbox 43648: the capture stays
    foreach ($state['charges'] as $id => $c) if ($c['rid'] === $m[1]) { $state['charges'][$id]['status'] = 'VOIDED'; $say(200, $keep(['id' => $id, 'status' => 'VOIDED'])); }
    $say(404, ['errors' => [['code' => 'PMT-4040', 'message' => 'No transaction for that request id']]]);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && preg_match('#/quickbooks/v4/payments/charges/([^/]+)$#', $path, $m)) {
    if (isset($state['charges'][$m[1]])) $say(200, $state['charges'][$m[1]]);
    $say(404, ['errors' => [['code' => 'PMT-4040', 'message' => 'Not found']]]);
}
// ---- the accounting API (/v3/company/{realm}/…) ----
if (preg_match('#^/v3/company/[^/]+/(.+)$#', $path, $m)) {
    parse_str((string) ($_SERVER['QUERY_STRING'] ?? ''), $qs);
    $p = $m[1]; $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    $qk = $post && !empty($qs['requestid']) ? 'q:' . $p . ':' . $qs['requestid'] . ':' . ($qs['operation'] ?? '') : '';
    if ($qk !== '' && isset($state['byRid'][$qk])) $say(200, $state['byRid'][$qk]);
    $keepQ = function (array $out) use (&$state, $qk) { if ($qk !== '') $state['byRid'][$qk] = $out; return $out; };
    $inv = function (string $id) use (&$state) { $i = $state['invoices'][$id]; return ['Id' => $id, 'DocNumber' => 'S-' . $id, 'SyncToken' => (string) $i['sync'], 'TotalAmt' => $i['void'] ? 0 : $i['total'],
        'Balance' => $i['void'] ? 0 : $i['total'] - $i['paid'], 'TxnTaxDetail' => ['TotalTax' => $i['void'] ? 0 : $i['tax']], 'CustomerRef' => ['value' => 'CU1'], 'InvoiceLink' => 'https://standin.example/pay/' . $id, 'Line' => $i['lines']]; };
    if ($p === 'query') {
        $q = (string) ($qs['query'] ?? '');
        if (stripos($q, 'from Account') !== false) $say(200, ['QueryResponse' => ['Account' => [['Id' => '79']]]]);
        $say(200, ['QueryResponse' => []]);
    }
    if ($post && $p === 'customer') $say(200, $keepQ(['Customer' => ['Id' => 'CU' . $state['n']]]));
    if ($post && $p === 'item') $say(200, $keepQ(['Item' => ['Id' => 'IT' . $state['n']]]));
    if ($post && $p === 'invoice' && ($qs['operation'] ?? '') === 'void') {
        if (!empty($state['fail_invoice_void'])) { $state['fail_invoice_void']--; $say(503, ['Fault' => ['Error' => [['Message' => 'Service unavailable']]]]); }   // a test's failed invoice void, for the next N calls
        $id = (string) ($j['Id'] ?? '');
        if (!isset($state['invoices'][$id])) $say(400, ['Fault' => ['Error' => [['Message' => 'Object Not Found']]]]);
        $state['invoices'][$id]['void'] = true; $state['invoices'][$id]['sync']++;
        $say(200, ['Invoice' => $inv($id)]);
    }
    if ($post && $p === 'invoice') {
        $sub = 0.0; $taxable = 0.0;
        foreach ((array) ($j['Line'] ?? []) as $l) { $a = (float) ($l['Amount'] ?? 0); $sub += $a; if (($l['SalesItemLineDetail']['TaxCodeRef']['value'] ?? '') === 'TAX') $taxable += $a; }
        $tax = isset($j['TxnTaxDetail']['TotalTax']) ? round((float) $j['TxnTaxDetail']['TotalTax'], 2) : round($taxable * (float) ($state['tax_rate'] ?? 0.086), 2);   // a tax set on the invoice is kept, as QuickBooks does
        $id = (string) (count($state['invoices']) + 101);
        $state['invoices'][$id] = ['total' => round($sub + $tax, 2), 'tax' => $tax, 'paid' => 0, 'void' => false, 'sync' => 0, 'lines' => $j['Line'] ?? []];
        $say(200, $keepQ(['Invoice' => $inv($id)]));
    }
    if (preg_match('#^invoice/([^/]+)/send$#', $p, $mm)) $say(200, ['Invoice' => $inv($mm[1])]);
    if (!$post && preg_match('#^invoice/([^/]+)$#', $p, $mm)) { if (!isset($state['invoices'][$mm[1]])) $say(400, ['Fault' => ['Error' => [['Message' => 'Object Not Found']]]]); $say(200, ['Invoice' => $inv($mm[1])]); }
    if ($post && $p === 'payment') {
        $tx = (string) ($j['Line'][0]['LinkedTxn'][0]['TxnId'] ?? '');
        if (isset($state['invoices'][$tx])) $state['invoices'][$tx]['paid'] += (float) ($j['TotalAmt'] ?? 0);
        $state['payments'][] = ['invoice' => $tx, 'amount' => $j['TotalAmt'] ?? 0, 'ref' => $j['PaymentRefNum'] ?? ''];
        $say(200, $keepQ(['Payment' => ['Id' => 'PY' . $state['n']]]));
    }
}
$say(404, ['errors' => [['code' => 'STANDIN', 'message' => 'The stand-in has no answer for ' . $path]]]);
