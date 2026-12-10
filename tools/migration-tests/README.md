# Migration tests

`bench_284.php <app folder>`: #284's case on the bench (decisions/0162, note of 2026-12-10; #42, release #490). A data migration whose `CREATE TABLE IF NOT EXISTS` names an existing table still runs its inserts, is recorded by its own `db_updates_log` entry, and is safe twice. Runs on a local MariaDB only (BENCH_DB_* or the local test defaults).
