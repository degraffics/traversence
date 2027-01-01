<?php
// tools/market-tests/wo-db.php: the test database for write-order.php and write-order-place.php (support #490, sm-market-tests-tv).
// They sign in as the test user tv/tv over TCP (DB_HOST, default 127.0.0.1; DB_PORT, default 3306), the sealed release test
// database's login (tools/page-audit/test-db-lock.sh: object privileges on its own databases, no global privilege, root locked)
// and the setup's (test-db-start.sh). No root, no CREATE USER or GRANT, no SET GLOBAL: each test makes and drops its own databases.
// BusinessData::ensure creates a stored function (tv_tenant). A server that writes a binary log refuses that to a login without
// SUPER unless log_bin_trust_function_creators is on, a global-only setting; the sealed server and the setup's run no binary
// log, so it isn't needed. On a server that would refuse it, the test stops before any check (exit 2) and says why, rather
// than turning the setting on itself.
declare(strict_types=1);

function wo_db(): array
{
    $host = getenv('DB_HOST') ?: '127.0.0.1'; $port = getenv('DB_PORT') ?: '3306';
    if (!preg_match('/^[A-Za-z0-9.\-]+$/D', $host) || !ctype_digit($port)) { fwrite(STDERR, "DB_HOST / DB_PORT aren't a host and a port\n"); exit(2); }
    $sys = new PDO("mysql:host=$host;port=$port", 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    [$bin, $trust] = $sys->query('SELECT @@log_bin + 0, @@log_bin_trust_function_creators + 0')->fetch(PDO::FETCH_NUM);
    $super = (bool) preg_grep('/\bGRANT (ALL PRIVILEGES|.*\bSUPER\b).* ON \*\.\*/', $sys->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN));
    if ((int) $bin && !(int) $trust && !$super) {
        fwrite(STDERR, "this server writes a binary log with log_bin_trust_function_creators off, so tv can't create BusinessData's tv_tenant(); use the sealed test database (tools/page-audit/test-db-lock.sh) or a server without log_bin\n");
        exit(2);
    }
    foreach (['wo_main', 'wo_list'] as $d) { $sys->exec("DROP DATABASE IF EXISTS $d"); $sys->exec("CREATE DATABASE $d CHARACTER SET utf8mb4"); }
    $env = "DB_HOST=$host\nDB_PORT=$port\nDB_DATABASE=wo_main\nDB_USERNAME=tv\nDB_PASSWORD=tv\nDB_LISTINGS_DATABASE=wo_list\nDB_LISTINGS_USERNAME=tv\nDB_LISTINGS_PASSWORD=tv\n";
    $list = fn () => new PDO("mysql:host=$host;port=$port;dbname=wo_list", 'tv', 'tv', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    return [$sys, $env, $list];
}

function wo_db_drop(PDO $sys): void
{
    foreach (['wo_main', 'wo_list'] as $d) $sys->exec("DROP DATABASE IF EXISTS $d");
}
