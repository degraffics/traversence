<?php
// r1-harness: php -S's router for the copy: the portal page and its API, the session, otherwise the website/ files as they are.
$p = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($p === '/business/10/subscribers') { require __DIR__ . '/_r1/portal.php'; return true; }
if ($p === '/business/api/10/subscribers') { require __DIR__ . '/_r1/api.php'; return true; }
if ($p === '/api/auth/session.php') { require __DIR__ . '/_r1/session.php'; return true; }
if ($p === '/mail') { header('Content-Type: text/plain'); echo @file_get_contents(getenv('R1_MAILS')); return true; }
return false;
