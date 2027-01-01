#!/usr/bin/env bash
# The locked test database for a PR's named tests (support ticket sm-release-test-sandbox; Release & QA's No-go, support move 2573).
# The setup's MariaDB (test-db-start.sh) runs with the runner's network, tv has GRANT ALL ON *.* and root/root answers over TCP, so a test
# in the sandbox could make the server connect out (INSTALL SONAME ha_federatedx, a FEDERATED table, replication) or read the runner's files
# (LOAD_FILE, INTO OUTFILE). release-send.yml's send job runs this after the setup, before send.py. It stops the setup's server and starts
# a fresh one from the same binaries (apt's or MariaDB's own build; a container is refused), where:
#   - the server is in its own network namespace with no interface up (unshare --net) and --skip-networking: it reaches nothing, even
#     with every privilege; it answers on a unix socket only;
#   - plugin_dir is an empty root-owned folder (INSTALL PLUGIN / SONAME finds nothing), secure_file_priv an empty root-only folder, no
#     local-infile; these are start-up settings, so no SQL user can change them;
#   - the server runs as its own OS user (tvdb), its data folder private to it;
#   - root is unix_socket for the OS's root only, then locked; no anonymous user, no test database;
#   - tv/tv has no global privilege: the object privileges (tables, views, routines, triggers, events) on every database name except
#     `mysql` (by name patterns: the first characters that can't start "mysql", then mysql + one more character), so it makes its own
#     databases as before but can't write mysql.* (no routine, plugin or user rows), and no SUPER, FILE, PROCESS, RELOAD or replication;
#   - 127.0.0.1:3306 on the runner is a relay to the socket (sandbox.py --db-relay) for the job's own steps; a sandboxed test gets the
#     database only through sandbox.py's relay to the same socket (TV_DB_LOCKED_SOCKET), whose folder it can't see.
# Root is locked at the end (ACCOUNT LOCK): nothing signs in as it, through any relay. Exports to $GITHUB_ENV (or prints):
# TV_DB_LOCKED_SOCKET, and TV_DB_ROOT=false (no root client in a job that runs PR tests). It checks each
# of the above before it exits 0; tools/workflow-tests/test_named_test_sandbox.py tries each from inside the sandbox.
set -u
OUT="${GITHUB_ENV:-/dev/stdout}"
HERE="$(cd "$(dirname "$0")" && pwd)"
SUDO=""; [ "$(id -u)" = 0 ] || SUDO="sudo -n"
L=/var/lib/tv-db-locked
die() { echo "::error::the locked test database: $1"; exit 1; }

case "${TV_DB_SOURCE:-apt}" in
  apt) BASE=/usr; D=/usr/sbin/mariadbd; I=$(command -v mariadb-install-db || echo /usr/bin/mariadb-install-db); C=$(command -v mariadb || echo /usr/bin/mariadb); LIB="";;
  mariadb.org)
    B=$(dirname "$(dirname "${TV_DB_ROOT%% *}")")
    [ -x "$B/bin/mariadbd" ] || die "MariaDB's own build isn't at $B"
    BASE=/opt/tv-db-locked-build; $SUDO rm -rf "$BASE"; $SUDO cp -a "$B" "$BASE"; $SUDO chown -R root:root "$BASE"; $SUDO chmod -R a+rX,go-w "$BASE"
    D=$BASE/bin/mariadbd; I=$BASE/scripts/mariadb-install-db; C=$BASE/bin/mariadb; LIB=""; [ -d "$BASE/compat" ] && LIB="$BASE/compat";;
  *) die "its server came from ${TV_DB_SOURCE} (a container), which this lock can't start in a network namespace: no test runs on it";;
esac
[ -x "$D" ] && [ -x "$I" ] || die "no mariadbd or mariadb-install-db at $BASE"

# the setup's server goes (it answers on 127.0.0.1:3306 with the runner's network)
$SUDO systemctl stop mariadb >/dev/null 2>&1 || $SUDO service mariadb stop >/dev/null 2>&1 || true
AR="${RUNNER_TEMP:-/tmp}/tv-mariadb"; [ -f "$AR/run/pid" ] && kill "$(cat "$AR/run/pid")" 2>/dev/null
[ -f "$L/run/pid" ] && $SUDO kill "$($SUDO cat "$L/run/pid")" 2>/dev/null
pkill -f "sandbox.py --db-relay" 2>/dev/null || true
for _ in $(seq 1 20); do pgrep -x mariadbd >/dev/null || break; sleep 1; done
pgrep -x mariadbd >/dev/null && die "the setup's server didn't stop"

id tvdb >/dev/null 2>&1 || $SUDO useradd --system --no-create-home --shell /usr/sbin/nologin tvdb || die "no OS user for the server"
$SUDO rm -rf "$L"
$SUDO mkdir -p "$L/data" "$L/run" "$L/noplugins" "$L/nofiles"
$SUDO chown root:root "$L" "$L/noplugins" "$L/nofiles"; $SUDO chmod 755 "$L" "$L/noplugins"; $SUDO chmod 700 "$L/nofiles"
$SUDO chown tvdb:tvdb "$L/data" "$L/run"; $SUDO chmod 700 "$L/data"; $SUDO chmod 755 "$L/run"
log=$(mktemp)
$SUDO env ${LIB:+LD_LIBRARY_PATH=$LIB} "$I" --no-defaults --basedir="$BASE" --datadir="$L/data" --user=tvdb --skip-test-db \
  --auth-root-authentication-method=socket --auth-root-socket-user=root >"$log" 2>&1 || die "mariadb-install-db failed ($(tail -1 "$log"))"
opts=(--no-defaults --basedir="$BASE" --datadir="$L/data" --socket="$L/run/sock" --skip-networking --plugin-dir="$L/noplugins"
      --secure-file-priv="$L/nofiles" --local-infile=0 --skip-name-resolve --character-set-server=utf8mb4 --collation-server=utf8mb4_general_ci
      --user=tvdb --pid-file="$L/run/pid" --log-error="$L/run/err.log")
$SUDO env ${LIB:+LD_LIBRARY_PATH=$LIB} setsid unshare --net -- "$D" "${opts[@]}" </dev/null >/dev/null 2>&1 &
root() { $SUDO env ${LIB:+LD_LIBRARY_PATH=$LIB} "$C" --no-defaults -S "$L/run/sock" -uroot "$@"; }
up=0; for _ in $(seq 1 30); do root -N -e "SELECT 1" >/dev/null 2>&1 && { up=1; break; }; sleep 1; done
[ "$up" = 1 ] || die "the server didn't answer ($($SUDO tail -1 "$L/run/err.log" 2>/dev/null))"

# tv: every database name but `mysql` (LIKE patterns: _ and % are wildcards, \_ a literal underscore)
chars=(a b c d e f g h i j k l m n o p q r s t u v w x y z A B C D E F G H I J K L M N O P Q R S T U V W X Y Z 0 1 2 3 4 5 6 7 8 9 '\_' '$' '-')
PRIVS="SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, INDEX, ALTER, CREATE TEMPORARY TABLES, LOCK TABLES, CREATE VIEW, SHOW VIEW, CREATE ROUTINE, ALTER ROUTINE, EXECUTE, EVENT, TRIGGER, REFERENCES"
pats=(); word=mysql; pre=""
for i in 0 1 2 3 4; do
  next=${word:$i:1}
  for c in "${chars[@]}"; do
    [ "$c" = "$next" ] || [ "$c" = "${next^^}" ] || pats+=("$pre$c%")
  done
  pre="$pre$next"; [ "$i" = 4 ] || pats+=("$pre")   # m, my, mys, mysq as whole names
done
pats+=("mysql_%")   # mysql and at least one more character
sql="DELETE FROM mysql.global_priv WHERE User=''; DROP USER IF EXISTS 'tv'@'localhost'; CREATE USER 'tv'@'localhost' IDENTIFIED BY 'tv'; CREATE DATABASE IF NOT EXISTS lv_main;"
for p in "${pats[@]}"; do sql="$sql GRANT $PRIVS ON \`$p\`.* TO 'tv'@'localhost';"; done
root -e "$sql FLUSH PRIVILEGES;" >"$log" 2>&1 || die "tv couldn't be made ($(tail -1 "$log"))"

# the job's own steps reach it on 127.0.0.1:3306 (send.py's database check), as the runner
setsid nohup python3 -I "$HERE/sandbox.py" --db-relay 3306 "$L/run/sock" </dev/null >/dev/null 2>&1 &
for _ in $(seq 1 20); do python3 -c "import socket; socket.create_connection(('127.0.0.1', 3306), timeout=2)" 2>/dev/null && break; sleep 0.5; done

# each part checked before anything runs on it
got=$(root -N -e "SELECT CONCAT_WS('|', @@skip_networking+0, @@plugin_dir, @@secure_file_priv, @@local_infile+0)") || die "its settings couldn't be read"
[ "$got" = "1|$L/noplugins/|$L/nofiles/|0" ] || die "its settings are $got"
g=$(root -N -e "SHOW GRANTS FOR 'tv'@'localhost'" | head -1)
case "$g" in "GRANT USAGE ON *.* TO \`tv\`@\`localhost\`"*) ;; *) die "tv holds a global privilege ($g)";; esac
n=$(root -N -e "SELECT COUNT(*) FROM mysql.db WHERE User='tv' AND 'mysql' LIKE Db") ; [ "$n" = 0 ] || die "a pattern of tv's matches mysql"
pid=$($SUDO cat "$L/run/pid")
$SUDO nsenter -t "$pid" -n python3 -c "
import socket, sys
try:
    socket.create_connection(('1.1.1.1', 443), timeout=5); sys.exit(1)
except OSError: pass" || die "the server's network reaches out"
# last: root is locked, so no relay (even one running as the OS's root, a local session's) and no step after this signs in as it
root -e "ALTER USER 'root'@'localhost' ACCOUNT LOCK; FLUSH PRIVILEGES;" >"$log" 2>&1 || die "root couldn't be locked ($(tail -1 "$log"))"
root -N -e "SELECT 1" >/dev/null 2>&1 && die "root still signs in"
{ echo "TV_DB_LOCKED_SOCKET=$L/run/sock"; echo "TV_DB_ROOT=false"; } >> "$OUT"   # no root client: a step that needs one fails plainly
echo "test database: locked ($($C --version 2>/dev/null | head -1 | cut -c1-60); no network, no plugins, no files, tv with ${#pats[@]} database patterns and no global privilege)"
