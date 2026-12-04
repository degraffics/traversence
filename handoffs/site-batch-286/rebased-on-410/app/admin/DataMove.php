<?php
// app/admin/DataMove.php — moves the admin's tables out of the main database into the admin database, one group at a
// time, with Undo (decisions/0110 phase B). A move copies each table, checks the row counts match, renames the old one
// in main to _moved_<name> (kept as a backup) and records it in main's data_moves, so Database::t() points at the new
// place. Undo copies the rows back (with anything written since), restores the name and forgets the move.
declare(strict_types=1);

require_once __DIR__ . '/../lib/Database.php';

final class DataMove
{
    /** The groups, in order. Each: [name, tables, ready to move (the code reads them through Database::t())]. */
    public const GROUPS = [
        1 => ['Workflows, Pulse and permissions', ['wf_workflows', 'wf_versions', 'wf_items', 'wf_history', 'pulse_marks', 'pulse_notes', 'pulse_posts', 'pulse_settings', 'admin_permissions', 'admin_edit_log', 'job_runs'], true],
        2 => ['QuickBooks keys', ['qb_connection', 'qb_settings', 'company_identity', 'company_identity_log' /* the company's sealed EIN and its log (Work-queue #218), read through Database::t() */], true],
        3 => ['Staff and access', ['staff_accounts', 'staff_log', 'staff_recovery_codes', 'staff_settings', 'admin_access', 'role_grants', 'role_log', 'role_perms', 'audit_log'], true],
        4 => ['The data pipeline', ['crawl_jobs', 'crawl_targets', 'crawler_raw_index', 'crawler_sources', 'reference_sources', 'source_facts', 'identity_jobs', 'irs_loads', 'irs_orgs', 'npi_loads', 'npi_orgs', 'rec_loads', 'landmark_loads', 'ai_jobs', 'ai_batches'], true],
        5 => ['Our sales', ['prospects', 'prospect_log', 'sales_cards', 'sales_territories', 'lead_scores', 'vendor_orders', 'vendor_jobs', 'products', 'order_inbox', 'crm_customers', 'crm_tags', 'crm_customer_tags', 'crm_notes', 'crm_sync', 'commerce_settings', 'tax_rates', 'ship_rules', 'price_lists', 'price_list_rules', 'plan_features'], true],
    ];

    /**
     * Tables that stay in the main database, whatever group they were once in: the identity record is the business's
     * one primary record, read by public listing cards (decisions/0133, Jason 2026-11-01). One moved out by an earlier
     * build comes home on its own (home()).
     */
    public const STAY_MAIN = ['identity_facts', 'identity_fact_sources', 'identity_applied'];

    /**
     * Brings any STAY_MAIN table an earlier move took to the admin database back to main, with everything written to it
     * since (once per run; scheduled jobs and the Data separation page call it, and it costs one query when nothing moved). Returns what it did.
     */
    public static function home(PDO $pdo, bool $now = false): array
    {
        static $done = false;
        if ($done && !$now) return [];
        $done = true;
        $moves = self::recorded($pdo);
        $todo = array_values(array_filter(self::STAY_MAIN, fn ($t) => isset($moves[$t])));
        if (!$todo) return [];
        $main = Database::mainName();
        [$adb] = Database::realmConfig('admin');
        if (!$adb) return [];
        $log = [];
        foreach ($todo as $t) {
            if (!self::exists($pdo, (string) $adb, $t)) { $pdo->prepare('DELETE FROM data_moves WHERE tbl = ?')->execute([$t]); $log[] = "$t: back in main."; continue; }
            $n = self::undoTable($pdo, $main, (string) $adb, $t);
            $log[] = "$t: back in main, $n rows.";
        }
        Database::forgetMoves();
        return $log;
    }

    private static function q(string $db, string $t): string { return '`' . str_replace('`', '', $db) . '`.`' . str_replace('`', '', $t) . '`'; }

    /** Where each group is now: ['moved' => n of tables moved, 'tables' => [name => [where, rows]]]. */
    public static function status(PDO $pdo): array
    {
        $main = Database::mainName();
        [$adb] = Database::realmConfig('admin');
        $moves = self::recorded($pdo);
        $out = [];
        foreach (self::GROUPS as $g => [$name, $tables, $ready]) {
            $rows = []; $n = 0;
            foreach ($tables as $t) {
                $where = isset($moves[$t]) ? 'admin' : (self::exists($pdo, $main, $t) ? 'main' : 'none');
                if ($where === 'admin') $n++;
                $cnt = null;
                try { $cnt = $where === 'none' ? null : (int) $pdo->query('SELECT COUNT(*) FROM ' . self::q($where === 'admin' ? (string) $adb : $main, $t))->fetchColumn(); } catch (Throwable) {}
                $rows[$t] = [$where, $cnt];
            }
            $out[$g] = ['name' => $name, 'ready' => $ready, 'moved' => $n, 'present' => count(array_filter($rows, fn ($r) => $r[0] !== 'none')), 'tables' => $rows];
        }
        return $out;
    }

    /** Moves one group. Returns what was done, line by line; throws (having put back what it started) on a problem. */
    public static function move(PDO $pdo, int $g): array
    {
        [$name, $tables, $ready] = self::GROUPS[$g] ?? [null, [], false];
        if (!$name) throw new InvalidArgumentException('Not a group.');
        if (!$ready) throw new RuntimeException('This group isn\'t ready to move yet: its code is updated in a later build.');
        if (Database::signedInAs() !== 'admin') throw new RuntimeException('The admin pages aren\'t signed in as the admin login, so a move would leave them unable to reach these tables.');
        $main = Database::mainName();
        [$adb] = Database::realmConfig('admin');
        if (!$adb) throw new RuntimeException('The admin database isn\'t set in .env.');
        self::ensureTable($pdo);
        if ($g >= 2 && !Database::mainCanSee((string) $adb)) throw new RuntimeException('Public pages and scheduled scripts also read this group, and the main login (' . Database::mainUser() . ') can\'t reach the admin database yet. In cPanel → MySQL Databases, add it to ' . $adb . ' with All Privileges, then move.');
        $moves = self::recorded($pdo);
        $log = []; $done = [];
        try {
            foreach ($tables as $t) {
                if (isset($moves[$t])) { $log[] = "$t: already moved."; continue; }
                if (!self::exists($pdo, $main, $t)) { $log[] = "$t: not in this database (nothing to move)."; continue; }
                if (self::exists($pdo, (string) $adb, $t)) throw new RuntimeException("$t is already in the admin database. Remove it there first, or ask for help.");
                $pdo->exec('CREATE TABLE ' . self::q((string) $adb, $t) . ' LIKE ' . self::q($main, $t));
                $pdo->exec('INSERT INTO ' . self::q((string) $adb, $t) . ' SELECT * FROM ' . self::q($main, $t));
                $a = (int) $pdo->query('SELECT COUNT(*) FROM ' . self::q($main, $t))->fetchColumn();
                $b = (int) $pdo->query('SELECT COUNT(*) FROM ' . self::q((string) $adb, $t))->fetchColumn();
                if ($a !== $b) { $pdo->exec('DROP TABLE ' . self::q((string) $adb, $t)); throw new RuntimeException("$t: the copy has $b rows, the original $a. Nothing changed for this table."); }
                if (self::exists($pdo, $main, '_moved_' . $t)) $pdo->exec('DROP TABLE ' . self::q($main, '_moved_' . $t));   // an old backup from an earlier move
                $pdo->exec('RENAME TABLE ' . self::q($main, $t) . ' TO ' . self::q($main, '_moved_' . $t));
                $pdo->prepare('INSERT INTO data_moves (tbl, realm, moved_at, rows_moved) VALUES (?, \'admin\', NOW(), ?) ON DUPLICATE KEY UPDATE realm = VALUES(realm), moved_at = VALUES(moved_at), rows_moved = VALUES(rows_moved)')->execute([$t, $a]);
                $done[] = $t;
                $log[] = "$t: moved, $a rows. The old copy is kept in main as _moved_$t.";
            }
        } catch (Throwable $e) {
            foreach (array_reverse($done) as $t) { try { self::undoTable($pdo, $main, (string) $adb, $t); } catch (Throwable) {} }
            Database::forgetMoves();
            throw new RuntimeException($e->getMessage() . ' Everything moved in this run was put back.');
        }
        Database::forgetMoves();
        return $log;
    }

    /** Puts a group back in the main database, with anything written to it since the move. */
    public static function undo(PDO $pdo, int $g): array
    {
        [$name, $tables] = self::GROUPS[$g] ?? [null, []];
        if (!$name) throw new InvalidArgumentException('Not a group.');
        $main = Database::mainName();
        [$adb] = Database::realmConfig('admin');
        $moves = self::recorded($pdo);
        $log = [];
        foreach ($tables as $t) {
            if (!isset($moves[$t])) continue;
            $n = self::undoTable($pdo, $main, (string) $adb, $t);
            $log[] = "$t: back in main, $n rows.";
        }
        Database::forgetMoves();
        return $log ?: ['Nothing in this group had moved.'];
    }

    private static function undoTable(PDO $pdo, string $main, string $adb, string $t): int
    {
        if (!self::exists($pdo, $main, $t)) {
            if (self::exists($pdo, $main, '_moved_' . $t)) $pdo->exec('RENAME TABLE ' . self::q($main, '_moved_' . $t) . ' TO ' . self::q($main, $t));
            else $pdo->exec('CREATE TABLE ' . self::q($main, $t) . ' LIKE ' . self::q($adb, $t));
        }
        // the crawler's tables point at listings and at each other; their rows come back as they were, so the keys aren't
        // checked (or set to NULL by a delete) while they're copied
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $pdo->exec('DELETE FROM ' . self::q($main, $t));
            $pdo->exec('INSERT INTO ' . self::q($main, $t) . ' SELECT * FROM ' . self::q($adb, $t));
        } finally { $pdo->exec('SET FOREIGN_KEY_CHECKS = 1'); }
        $n = (int) $pdo->query('SELECT COUNT(*) FROM ' . self::q($main, $t))->fetchColumn();
        $pdo->exec('DROP TABLE ' . self::q($adb, $t));
        $pdo->prepare('DELETE FROM data_moves WHERE tbl = ?')->execute([$t]);
        return $n;
    }

    private static function ensureTable(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS data_moves (tbl VARCHAR(64) NOT NULL PRIMARY KEY, realm VARCHAR(16) NOT NULL, moved_at DATETIME NOT NULL, rows_moved INT UNSIGNED NOT NULL DEFAULT 0)
                    ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    }

    private static function recorded(PDO $pdo): array
    {
        $m = [];
        try { foreach ($pdo->query('SELECT tbl, realm FROM data_moves') as $r) $m[(string) $r['tbl']] = (string) $r['realm']; } catch (Throwable) {}
        return $m;
    }

    private static function exists(PDO $pdo, string $db, string $t): bool
    {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');
        $st->execute([$db, $t]);
        return (int) $st->fetchColumn() > 0;
    }
}
