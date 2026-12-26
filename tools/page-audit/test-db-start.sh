#!/usr/bin/env bash
# The site test setup's test database (ticket #2403; .github/actions/site-test-setup runs it). MariaDB 10.11 at 127.0.0.1:3306, user tv / tv,
# database lv_main, tv granted all (the tests make their own databases); root / root for a step that loads a schema. A test database, never a live one.
# Run 51810512883 (#2523's release) failed on ECR Public's "Data limit exceeded", and run 49900417000 on Docker Hub's pull limit, so no one
# registry is relied on. The sources are tried in order, each failure named, and the first that answers is used:
#   1. apt: the runner's own Ubuntu packages, when they are 10.11 (24.04's are; 26.04's are 11.8, run 51811831647);
#   2. MariaDB's own 10.11 build (archive.mariadb.org's bintar, its sha256 checked), run from a temp folder;
#   3. ECR Public, 4. mirror.gcr.io, 5. Docker Hub (the same image), each tried twice with backoff;
#   6. last, apt's own version whatever it is (a warning says which), so a registry's limit never stops a release.
# Sources 1 and 2 use no container registry. Each run first stops what an earlier run of this script started.
# Exports to $GITHUB_ENV (or prints them, outside Actions): DB_*, BENCH_DB_*, MYSQL_TEST_* (tools/test-db.json's values), TV_DB_SOURCE (the
# source that answered), TV_DB_ROOT (a root client command, either source: $TV_DB_ROOT -e "…", $TV_DB_ROOT db < schema.sql) and, for a
# container, TV_DB_CONTAINER.
#   TV_DB_SKIP_APT=1, TV_DB_SKIP_ARCHIVE=1   skip sources 1 and 6, or 2 (the test of the registry order, tools/release-tests/test-db-start-test.py)
#   TV_DB_BACKOFF=0    no sleeps between tries (that test)
set -u
OUT="${GITHUB_ENV:-/dev/stdout}"
BACKOFF="${TV_DB_BACKOFF:-1}"
SUDO=""; [ "$(id -u)" = 0 ] || SUDO="sudo"
failed=()

nap() { [ "$BACKOFF" = 0 ] || sleep "$1"; }
fail() { failed+=("$1: $2"); echo "::warning::the test database's source $1 failed: $2"; }

tv_sql="CREATE DATABASE IF NOT EXISTS lv_main;"
for h in localhost 127.0.0.1 %; do
  tv_sql="$tv_sql CREATE USER IF NOT EXISTS 'tv'@'$h' IDENTIFIED BY 'tv'; ALTER USER 'tv'@'$h' IDENTIFIED BY 'tv'; GRANT ALL ON *.* TO 'tv'@'$h';"
done

from_apt() {   # $1 strict: only 10.11; any: whatever apt has
  command -v apt-get >/dev/null 2>&1 || { fail apt "no apt-get here"; return 1; }
  local log; log=$(mktemp)
  if ! command -v mariadbd >/dev/null 2>&1 && ! [ -x /usr/sbin/mariadbd ]; then
    # the runner image's MySQL 8 holds /var/lib/mysql and conflicts with mariadb-server: purge it first (a throwaway runner)
    $SUDO systemctl stop mysql >/dev/null 2>&1 || $SUDO service mysql stop >/dev/null 2>&1 || true
    if dpkg -l 'mysql-server*' 2>/dev/null | grep -q '^ii'; then
      $SUDO env DEBIAN_FRONTEND=noninteractive apt-get purge -y -q 'mysql-server*' 'mysql-client*' mysql-common >>"$log" 2>&1 || true
      $SUDO rm -rf /var/lib/mysql /etc/mysql
    fi
    local ok=0
    for i in 1 2 3; do
      $SUDO env DEBIAN_FRONTEND=noninteractive apt-get -o Acquire::Retries=3 update -q >>"$log" 2>&1
      $SUDO env DEBIAN_FRONTEND=noninteractive apt-get -o Acquire::Retries=3 install -y -q --no-install-recommends mariadb-server mariadb-client >>"$log" 2>&1 && { ok=1; break; }
      echo "apt couldn't install mariadb-server (try $i)"; nap $((i * 5))
    done
    [ "$ok" = 1 ] || { fail apt "$(grep -v '^\s*$' "$log" | tail -1)"; return 1; }
  fi
  $SUDO systemctl start mariadb >>"$log" 2>&1 || $SUDO service mariadb start >>"$log" 2>&1 || $SUDO service mysql start >>"$log" 2>&1
  local up=0
  for i in $(seq 1 30); do $SUDO mariadb-admin ping >/dev/null 2>&1 && { up=1; break; }; sleep 1; done
  [ "$up" = 1 ] || { fail apt "the server didn't answer ($(tail -1 "$log"))"; return 1; }
  local root_sql="ALTER USER 'root'@'localhost' IDENTIFIED VIA unix_socket OR mysql_native_password USING PASSWORD('root');"
  for h in 127.0.0.1 %; do root_sql="$root_sql CREATE USER IF NOT EXISTS 'root'@'$h' IDENTIFIED BY 'root'; ALTER USER 'root'@'$h' IDENTIFIED BY 'root'; GRANT ALL ON *.* TO 'root'@'$h' WITH GRANT OPTION;"; done   # ALTER: mariadb-install-db makes root@127.0.0.1 with no password
  $SUDO mariadb -e "$tv_sql $root_sql FLUSH PRIVILEGES;" >>"$log" 2>&1 || { fail apt "the users couldn't be made ($(tail -1 "$log"))"; return 1; }
  mariadb -h127.0.0.1 -P3306 -utv -ptv -e "SELECT 1" lv_main >/dev/null 2>&1 || { fail apt "tv couldn't sign in on 127.0.0.1:3306"; return 1; }
  local v; v=$(mariadb -h127.0.0.1 -P3306 -utv -ptv -N -e "SELECT VERSION()" 2>/dev/null)
  case "$v" in
    10.11.*) ;;
    *) if [ "$1" = strict ]; then apt_stop; fail apt "its MariaDB is $v, not 10.11"; return 1; fi
       echo "::warning::the test database is apt's MariaDB $v, not 10.11: every 10.11 source failed";;
  esac
  { echo "TV_DB_SOURCE=apt"; echo "TV_DB_ROOT=mariadb -h127.0.0.1 -P3306 -uroot -proot"; } >> "$OUT"
  echo "test database: up from apt (MariaDB $v)"
}

apt_stop() { $SUDO systemctl stop mariadb >/dev/null 2>&1 || $SUDO service mariadb stop >/dev/null 2>&1 || true; }

AR="${RUNNER_TEMP:-/tmp}/tv-mariadb"   # MariaDB's own build: its files, data and socket
ar_stop() { [ -f "$AR/run/pid" ] && kill "$(cat "$AR/run/pid")" 2>/dev/null; for _ in $(seq 1 20); do [ -f "$AR/run/pid" ] && kill -0 "$(cat "$AR/run/pid")" 2>/dev/null || break; sleep 1; done; rm -rf "$AR/run" "$AR/data"; }

from_archive() {
  command -v curl >/dev/null 2>&1 || { fail mariadb.org "no curl here"; return 1; }
  local base=https://archive.mariadb.org ver log; log=$(mktemp)
  ver=$(curl -fsSL --retry 3 --max-time 30 "$base/" 2>>"$log" | grep -o 'mariadb-10\.11\.[0-9]*/' | sed 's#mariadb-##; s#/##' | sort -uV | tail -1)
  [ -n "$ver" ] || { fail mariadb.org "its index didn't answer ($(tail -1 "$log"))"; return 1; }
  local name="mariadb-$ver-linux-systemd-x86_64" dir="$base/mariadb-$ver/bintar-linux-systemd-x86_64"
  mkdir -p "$AR"
  if [ ! -x "$AR/$name/bin/mariadbd" ]; then
    curl -fsSL --retry 3 --max-time 300 -o "$AR/$name.tar.gz" "$dir/$name.tar.gz" 2>>"$log" || { fail mariadb.org "$name.tar.gz didn't download ($(tail -1 "$log"))"; return 1; }
    local want; want=$(curl -fsSL --retry 3 --max-time 30 "$dir/sha256sums.txt" 2>>"$log" | awk -v f="$name.tar.gz" '$2 == f || $2 == "*" f {print $1}')
    [ -n "$want" ] && [ "$(sha256sum "$AR/$name.tar.gz" | cut -d' ' -f1)" = "$want" ] || { fail mariadb.org "$name.tar.gz's sha256 didn't match ($dir/sha256sums.txt)"; return 1; }
    tar -xzf "$AR/$name.tar.gz" -C "$AR" 2>>"$log" || { fail mariadb.org "$name.tar.gz didn't unpack"; return 1; }
    rm -f "$AR/$name.tar.gz"
  fi
  local B="$AR/$name"
  # Ubuntu 24.04+ ship libaio as libaio.so.1t64; the build asks for libaio.so.1
  if ! ldconfig -p 2>/dev/null | grep -q 'libaio\.so\.1 '; then
    local t64; t64=$(ldconfig -p 2>/dev/null | awk '/libaio\.so\.1t64 /{print $NF; exit}')
    [ -n "$t64" ] || { $SUDO env DEBIAN_FRONTEND=noninteractive apt-get install -y -q libaio1t64 >>"$log" 2>&1 || $SUDO env DEBIAN_FRONTEND=noninteractive apt-get install -y -q libaio1 >>"$log" 2>&1; t64=$(ldconfig -p 2>/dev/null | awk '/libaio\.so\.1(t64)? /{print $NF; exit}'); }
    [ -n "$t64" ] && mkdir -p "$B/compat" && ln -sf "$t64" "$B/compat/libaio.so.1"
  fi
  export LD_LIBRARY_PATH="$B/compat${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"
  mkdir -p "$AR/run" "$AR/data"
  local opts=(--no-defaults --basedir="$B" --datadir="$AR/data" --socket="$AR/run/sock" --port=3306 --bind-address=127.0.0.1 --skip-name-resolve --character-set-server=utf8mb4 --collation-server=utf8mb4_general_ci)
  "$B/scripts/mariadb-install-db" --no-defaults --basedir="$B" --datadir="$AR/data" --auth-root-authentication-method=normal --user="$(id -un)" >>"$log" 2>&1 \
    || { fail mariadb.org "mariadb-install-db failed ($(tail -1 "$log"))"; return 1; }
  nohup "$B/bin/mariadbd" "${opts[@]}" --user="$(id -un)" --pid-file="$AR/run/pid" --log-error="$AR/run/err.log" >/dev/null 2>&1 &
  local up=0
  for _ in $(seq 1 30); do "$B/bin/mariadb-admin" --no-defaults -S "$AR/run/sock" -uroot ping >/dev/null 2>&1 && { up=1; break; }; sleep 1; done
  [ "$up" = 1 ] || { fail mariadb.org "the server didn't answer ($(tail -1 "$AR/run/err.log" 2>/dev/null))"; ar_stop; return 1; }
  local root_sql="ALTER USER 'root'@'localhost' IDENTIFIED BY 'root';"
  for h in 127.0.0.1 %; do root_sql="$root_sql CREATE USER IF NOT EXISTS 'root'@'$h' IDENTIFIED BY 'root'; ALTER USER 'root'@'$h' IDENTIFIED BY 'root'; GRANT ALL ON *.* TO 'root'@'$h' WITH GRANT OPTION;"; done   # ALTER: mariadb-install-db makes root@127.0.0.1 with no password
  "$B/bin/mariadb" --no-defaults -S "$AR/run/sock" -uroot -e "$tv_sql $root_sql FLUSH PRIVILEGES;" >>"$log" 2>&1 || { fail mariadb.org "the users couldn't be made ($(tail -1 "$log"))"; ar_stop; return 1; }
  local v; v=$("$B/bin/mariadb" --no-defaults -h127.0.0.1 -P3306 -utv -ptv -N -e "SELECT VERSION()" lv_main 2>>"$log") || { fail mariadb.org "tv couldn't sign in on 127.0.0.1:3306"; ar_stop; return 1; }
  { echo "TV_DB_SOURCE=mariadb.org"; echo "TV_DB_ROOT=$B/bin/mariadb --no-defaults -h127.0.0.1 -P3306 -uroot -proot"; } >> "$OUT"
  echo "test database: up from MariaDB's own build ($name, MariaDB $v)"
}

from_image() {   # $1 the registry's name, $2 the image
  command -v docker >/dev/null 2>&1 || { fail "$1" "no docker here"; return 1; }
  local err=""
  for i in 1 2; do
    docker rm -f tv-mariadb >/dev/null 2>&1 || true
    if err=$(docker run -d --name tv-mariadb -p 3306:3306 -e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=lv_main -e MARIADB_USER=tv -e MARIADB_PASSWORD=tv \
        --health-cmd="healthcheck.sh --connect --innodb_initialized" --health-interval=3s --health-timeout=5s --health-retries=40 "$2" 2>&1 >/dev/null); then
      for _ in $(seq 1 60); do [ "$(docker inspect -f '{{.State.Health.Status}}' tv-mariadb 2>/dev/null)" = healthy ] && break; sleep 2; done
      if [ "$(docker inspect -f '{{.State.Health.Status}}' tv-mariadb 2>/dev/null)" = healthy ]; then
        docker exec tv-mariadb mariadb -uroot -proot -e "GRANT ALL ON *.* TO 'tv'@'%'; FLUSH PRIVILEGES;" || echo "::warning::the test database's grant failed"
        { echo "TV_DB_SOURCE=$1"; echo "TV_DB_CONTAINER=tv-mariadb"; echo "TV_DB_ROOT=docker exec -i tv-mariadb mariadb -uroot -proot"; } >> "$OUT"
        echo "test database: up from $1 ($2)"
        return 0
      fi
      err="never became healthy: $(docker logs tv-mariadb 2>&1 | tail -1)"
    fi
    echo "$1 didn't start the database (try $i): $(echo "$err" | tail -1)"; nap $((i * i * 5))
  done
  docker rm -f tv-mariadb >/dev/null 2>&1 || true
  fail "$1" "$(echo "$err" | tail -1)"; return 1
}

# stop what an earlier run of this script started (the smoke's test runs it again after the setup)
docker rm -f tv-mariadb >/dev/null 2>&1 || true; ar_stop; apt_stop
started=0
if [ "${TV_DB_SKIP_APT:-0}" != 1 ] && from_apt strict; then started=1; fi
if [ "$started" = 0 ] && [ "${TV_DB_SKIP_ARCHIVE:-0}" != 1 ] && from_archive; then started=1; fi
if [ "$started" = 0 ]; then
  for src in "ECR Public|public.ecr.aws/docker/library/mariadb:10.11" "mirror.gcr.io|mirror.gcr.io/library/mariadb:10.11" "Docker Hub|docker.io/library/mariadb:10.11"; do
    from_image "${src%%|*}" "${src#*|}" && { started=1; break; }
  done
fi
if [ "$started" = 0 ] && [ "${TV_DB_SKIP_APT:-0}" != 1 ] && command -v mariadbd >/dev/null 2>&1 && from_apt any; then started=1; fi
if [ "$started" = 0 ]; then
  msg=$(printf '%s; ' "${failed[@]}")
  echo "::error::the test database couldn't start from any source: ${msg%; }"
  exit 1
fi
{
  echo "DB_HOST=127.0.0.1"; echo "DB_USERNAME=tv"; echo "DB_PASSWORD=tv"; echo "DB_DATABASE=lv_main"
  echo "BENCH_DB_HOST=127.0.0.1"; echo "BENCH_DB_NAME=lv_main"; echo "BENCH_DB_USER=tv"; echo "BENCH_DB_PASS=tv"
  echo "MYSQL_TEST_DSN=mysql:host=127.0.0.1;dbname=lv_main"; echo "MYSQL_TEST_USER=tv"; echo "MYSQL_TEST_PASS=tv"
} >> "$OUT"
