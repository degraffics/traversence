#!/usr/bin/env bash
# The site test setup's test database (ticket #2403; .github/actions/site-test-setup runs it). MariaDB 10.11 at 127.0.0.1:3306, user tv / tv,
# database lv_main, tv granted all (the tests make their own databases); root / root for a step that loads a schema. A test database, never a live one.
# Run 51810512883 (#2523's release) failed on ECR Public's "Data limit exceeded", and run 49900417000 on Docker Hub's pull limit, so no one
# registry is relied on. The sources are tried in order, each failure named, and the first that answers is used:
#   1. apt: the runner's own Ubuntu packages (24.04's mariadb-server is 10.11); no container registry at all;
#   2. ECR Public, 3. mirror.gcr.io, 4. Docker Hub (the same image), each tried twice with backoff.
# Exports to $GITHUB_ENV (or prints them, outside Actions): DB_*, BENCH_DB_*, MYSQL_TEST_* (tools/test-db.json's values), TV_DB_SOURCE (the
# source that answered), TV_DB_ROOT (a root client command, either source: $TV_DB_ROOT -e "…", $TV_DB_ROOT db < schema.sql) and, for a
# container, TV_DB_CONTAINER.
#   TV_DB_SKIP_APT=1   skip source 1 (the test of the registry order, tools/release-tests/test-db-start-test.py)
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
  tv_sql="$tv_sql CREATE USER IF NOT EXISTS 'tv'@'$h' IDENTIFIED BY 'tv'; GRANT ALL ON *.* TO 'tv'@'$h';"
done

from_apt() {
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
  for h in 127.0.0.1 %; do root_sql="$root_sql CREATE USER IF NOT EXISTS 'root'@'$h' IDENTIFIED BY 'root'; GRANT ALL ON *.* TO 'root'@'$h' WITH GRANT OPTION;"; done
  $SUDO mariadb -e "$tv_sql $root_sql FLUSH PRIVILEGES;" >>"$log" 2>&1 || { fail apt "the users couldn't be made ($(tail -1 "$log"))"; return 1; }
  mariadb -h127.0.0.1 -P3306 -utv -ptv -e "SELECT 1" lv_main >/dev/null 2>&1 || { fail apt "tv couldn't sign in on 127.0.0.1:3306"; return 1; }
  local v; v=$(mariadb -h127.0.0.1 -P3306 -utv -ptv -N -e "SELECT VERSION()" 2>/dev/null)
  case "$v" in 10.11.*) ;; *) echo "::warning::the test database from apt is MariaDB $v, not 10.11";; esac
  { echo "TV_DB_SOURCE=apt"; echo "TV_DB_ROOT=mariadb -h127.0.0.1 -P3306 -uroot -proot"; } >> "$OUT"
  echo "test database: up from apt (MariaDB $v)"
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

started=0
if [ "${TV_DB_SKIP_APT:-0}" != 1 ] && from_apt; then started=1; fi
if [ "$started" = 0 ]; then
  for src in "ECR Public|public.ecr.aws/docker/library/mariadb:10.11" "mirror.gcr.io|mirror.gcr.io/library/mariadb:10.11" "Docker Hub|docker.io/library/mariadb:10.11"; do
    from_image "${src%%|*}" "${src#*|}" && { started=1; break; }
  done
fi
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
