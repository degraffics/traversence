<?php
// /api/twilio-webhook.php — texts to the claim page's Verify number, posted by Twilio (decisions/0070 §3 and its note of
// 2026-12-03; app/lib/TwilioVerify.php; Work queue #203). Jason points the number's "A message comes in" webhook here.
// Switched off until the three .env keys exist (503, nothing read). Each post is checked against X-Twilio-Signature with
// the auth token (403 otherwise), handled once (its MessageSid), and answered with TwiML: the one reply on the same
// message. Staging never takes them (0165: staging holds outside services; Twilio only ever calls the live address).
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/lib/StagingGate.php';
require_once __DIR__ . '/../../app/lib/TwilioVerify.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Content-Type: text/plain'); echo 'POST only'; exit; }
if (StagingGate::here()) { http_response_code(503); header('Content-Type: text/plain'); echo 'Staging takes no texts.'; exit; }
if (!TwilioVerify::on()) { http_response_code(503); header('Content-Type: text/plain'); echo 'The Verify number isn\'t switched on yet.'; exit; }

// The URL Twilio signed: the address it called, as configured (APP_URL's host, or the request's own).
$path = (string) ($_SERVER['REQUEST_URI'] ?? '/api/twilio-webhook.php');
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$urls = array_unique(array_filter([
    rtrim((string) (getenv('APP_URL') ?: ''), '/') !== '' ? rtrim((string) getenv('APP_URL'), '/') . $path : '',
    ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . $path,
]));
$given = (string) ($_SERVER['HTTP_X_TWILIO_SIGNATURE'] ?? '');
$ok = false;
foreach ($urls as $u) if (TwilioVerify::signed($u, $_POST, $given)) { $ok = true; break; }
if (!$ok) { http_response_code(403); header('Content-Type: text/plain'); echo 'Bad signature'; exit; }

$pdo = Database::connection();
try {
    [$out, $reply] = TwilioVerify::inbound($pdo, (string) ($_POST['MessageSid'] ?? ''), (string) ($_POST['From'] ?? ''), (string) ($_POST['To'] ?? ''), (string) ($_POST['Body'] ?? ''));
} catch (Throwable $t) {
    error_log('twilio-webhook: ' . $t->getMessage());
    $reply = 'Something went wrong on our side reading your code. Please text it again in a few minutes, or write to ' . TwilioVerify::HELP_EMAIL . '.';
}
header('Content-Type: text/xml; charset=utf-8');
echo TwilioVerify::twiml($reply);
