# #2403: the test database starts without a container registry (built, 2026-12-25)

**Release:** docs-repo tooling, PR #2958 (branch `claude/2403-test-db-start`). No site zip.
- **Plan:** `2403-plan.md` r2.
- **Moves:** start 22594, built 22599, CI green 22621.
- **Gates:** see the ticket (Planning, ADR, design notpage, Release & QA, CTO Tier 4).

## What it does
- **`tools/page-audit/test-db-start.sh`:** the setup's database start, moved out of `action.yml`. It tries each source in order, and each failure is named:
  1. apt, if its MariaDB is 10.11;
  2. MariaDB's own 10.11 build from archive.mariadb.org, with its sha256 checked and run from `$RUNNER_TEMP`;
  3. ECR Public, then mirror.gcr.io, then Docker Hub, each twice with backoff;
  4. apt's own version, with a warning.

  It keeps tv/tv/lv_main and every DB_*, BENCH_DB_* and MYSQL_TEST_* value, and adds `TV_DB_SOURCE` and `TV_DB_ROOT`.
  Each run first stops what an earlier run started.
- **pm-run and pm-task** load the live schema through `$TV_DB_ROOT`, which works for any source.
- **Done-when:** `tools/release-tests/test-db-start-test.py`, run in the site-test-setup.yml smoke.
  - A fake `docker` refuses every call, the database still starts (on 26.04 from MariaDB's build), and the existing MariaDB tests pass on it.
  - With the non-registry sources skipped, the error names every registry.
- **Checks extended in place:** `site_setup_test.py` and `test_db_config_test.py` now read the script.

## Open
- `tools/support-step5-tests/ticket.php` "fix 2" fails on the current mirror, because the tasks and thread show "UTC" text. It renders the page and doesn't depend on the database. It is recorded on the ticket and not fixed here.

## What the system learned
- **One registry is one point of failure.** Docker Hub's pull limit, then ECR Public's data limit, each stopped a release that had every gate Go.
  A setup step that downloads needs a second source that works another way, not just a retry against the same one.
- **`ubuntu-latest` moves under you.** It became 26.04, whose apt MariaDB is 11.8. A source is accepted on the version it gives, never on its name.
  The script checks `SELECT VERSION()`, and the test asserts 10.11.
- **Simulate the outage the way it happens.** A fake `docker` that answers "Data limit exceeded" on PATH proves the fallback without touching the network.
  Run the real start on the real runner: the 26.04 gap and root@127.0.0.1's missing password showed up only in CI.
- **`mariadb-install-db` already makes root@127.0.0.1, with no password.** `CREATE USER IF NOT EXISTS` leaves it as it is, so ALTER it afterwards.
