<?php
// #2142: staging's CSP reports reach Held past Bluehost's ModSecurity. The browser's own report-uri body (bare web
// addresses: the page, the blocked address, the whole policy) was refused with a 406 before PHP ran, and the release
// check counted that 406 on /admin/config/control as the page's error (#612, #683, #690, #699, #715, #716). Now the
// policy names no report-uri; each page reports what it blocked itself (Staging::cspReporter()), every string tvb64:-
// wrapped as js/tv-ask.js's tvSafe() does (R32), and StagingGate::cspReport() reads it back. Fails on the old code.
//   php tools/staging-tests/csp-report-2142.php <folder holding app/ and website/>   (e.g. a copy of the mirror with the build over it)
$root = rtrim($argv[1] ?? '', '/');
if ($root !== '' && is_file("$root/lib/Staging.php")) $root = dirname($root);   // the release check passes the app folder (donewhen.py run_tests)
if ($root === '' || !is_file("$root/app/lib/Staging.php") || !is_file("$root/app/lib/StagingGate.php")) { fwrite(STDERR, "usage: csp-report-2142.php <folder with app/ and website/>\n"); exit(2); }
require_once "$root/app/lib/Staging.php";
require_once "$root/app/lib/StagingGate.php";
$fails = 0; $n = 0;
function ok(bool $c, string $what): void { global $fails, $n; $n++; echo ($c ? '  ok  ' : 'FAIL  ') . $what . "\n"; if (!$c) $fails++; }
// R32's test of what ModSecurity refuses (js/tv-ask.js: LINK = /:\/\/|www\./i)
$modsecSafe = fn (string $body): bool => !preg_match('~://|www\.~i', $body);

// 1. the policy sends no browser report (the 406's source) and still blocks what it blocked
$csp = StagingGate::csp();
ok(!str_contains($csp, 'report-uri') && !str_contains($csp, 'report-to'), 'the staging policy names no report-uri (the browser\'s body of bare addresses that ModSecurity refused with 406)');
ok(str_contains($csp, "default-src 'self'") && str_contains($csp, "object-src 'none'") && str_contains($csp, "frame-ancestors 'self'"), 'the policy still blocks as before (default-src, object-src, frame-ancestors)');

// 2. the page's own reporter: a script that hears the violation and posts a ModSecurity-safe body to /api/stg-csp.php
ok(method_exists('Staging', 'cspReporter'), 'Staging::cspReporter() exists');
$js = method_exists('Staging', 'cspReporter') ? Staging::cspReporter() : '';
ok(str_contains($js, 'securitypolicyviolation') && str_contains($js, '/api/stg-csp.php') && str_contains($js, 'tvb64:'), 'the reporter listens for securitypolicyviolation and posts tvb64:-wrapped fields to /api/stg-csp.php');
ok($modsecSafe($js), 'the reporter itself carries no bare address');
// run it in node with a stand-in page, and read the body it would send
$body = '';
if ($js !== '' && preg_match('~<script[^>]*>(.*)</script>~s', $js, $m) && trim((string) shell_exec('command -v node'))) {
    $harness = 'const sent=[];let h=null;global.window=global;global.btoa=s=>Buffer.from(s,"binary").toString("base64");'
        . 'global.location={pathname:"/admin/config/control"};global.document={addEventListener:(t,f)=>{if(t==="securitypolicyviolation")h=f;}};'
        . 'global.fetch=(u,o)=>{sent.push({u,o});return Promise.resolve({});};' . $m[1]
        . ';const ev={blockedURI:"https://www.evil.example/x.js?id=1",effectiveDirective:"script-src-elem",violatedDirective:"script-src-elem"};'
        . 'h&&h(ev);h&&h(ev);console.log(JSON.stringify(sent));';
    $f = tempnam(sys_get_temp_dir(), 'cspr') . '.cjs'; file_put_contents($f, $harness);
    $sent = json_decode((string) shell_exec('node ' . escapeshellarg($f) . ' 2>&1'), true); @unlink($f);
    ok(is_array($sent) && count($sent) === 1, 'one violation sends one report (a repeat on the page is sent once)');
    $o = $sent[0]['o'] ?? []; $body = (string) ($o['body'] ?? '');
    ok(($sent[0]['u'] ?? '') === '/api/stg-csp.php' && ($o['method'] ?? '') === 'POST' && ($o['credentials'] ?? '') === 'same-origin', 'it posts to /api/stg-csp.php with the viewing password\'s credentials (same origin)');
    ok($body !== '' && $modsecSafe($body), 'the body it sends holds no bare address (ModSecurity lets it through): ' . substr($body, 0, 120));
} else ok(false, 'the reporter runs (node, and a <script> in cspReporter())');

// 3. the endpoint's reader gives back the real address from that body, and still reads a browser's report
ok(method_exists('StagingGate', 'cspReport'), 'StagingGate::cspReport() exists');
if (method_exists('StagingGate', 'cspReport')) {
    $r = StagingGate::cspReport($body);
    ok($r === ['https://www.evil.example/x.js?id=1', '/admin/config/control', 'script-src-elem'], 'the reporter\'s body is read back to the blocked address, the page and the directive: ' . json_encode($r));
    $r2 = StagingGate::cspReport((string) json_encode(['csp-report' => ['blocked-uri' => 'https://evil.example/y.js', 'document-uri' => 'https://staging.trvgo.us/user/?a=1', 'violated-directive' => 'script-src']]));
    ok($r2 === ['https://evil.example/y.js', '/user/', 'script-src'], 'a browser\'s own report is still read as before');
    ok(StagingGate::cspReport('') === null && StagingGate::cspReport('{"tv_csp":{"blocked":""}}') === null && StagingGate::cspReport('not json') === null, 'an empty or unreadable report records nothing');
}
$ep = is_file("$root/website/api/stg-csp.php") ? (string) file_get_contents("$root/website/api/stg-csp.php") : '';
ok(str_contains($ep, 'StagingGate::cspReport(') && strpos($ep, 'Staging::viewing()') < strpos($ep, 'StagingGate::cspReport('), 'the endpoint reads through cspReport(), after the viewing password check (#237 kept)');

// 4. every staging page carries the reporter: in <head> when the part has it, else at the top of <body>
$rib = new ReflectionMethod('Staging', 'ribbon'); $rib->setAccessible(true);
$page = function (string $html) use ($rib): string { ob_start(); $rib->invoke(null); echo $html; ob_end_flush(); return (string) ob_get_clean(); };
$out = $page('<!doctype html><html><head><title>t</title></head><body class="x"><p>hi</p></body></html>');
$hs = strpos($out, '<head>'); $rs = strpos($out, 'securitypolicyviolation'); $bs = strpos($out, '<body');
ok($rs !== false && $hs !== false && $rs > $hs && $rs < $bs, 'the ribbon puts the reporter first in <head>');
ok(substr_count($out, 'securitypolicyviolation') === 1 && str_contains($out, 'Staging · safe mode'), 'once per page, with the staging mark kept');
$out2 = $page('<body><p>no head</p></body>');
ok(substr_count($out2, 'securitypolicyviolation') === 1 && strpos($out2, 'securitypolicyviolation') > strpos($out2, '<body'), 'a page with no <head> gets it at the top of <body>');

echo "\n$n checks, $fails failed\n";
exit($fails ? 1 : 0);
