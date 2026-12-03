# Ticket #271 (0180 G1): eight lanes, IT Manager retired

## 1. Finding check

The finding is still true in the attached live code. Line numbers below are counted from the attached files. Each function is also named by its signature, so the ranges can be checked by eye.

**`sync-app/lib/TeamRoster.php`**

- Lines 135–136:
  ```
  /** The seven middle managers' lanes (0180 §5, Layer 3), by slug. */
  public const LANES = ['project-manager', 'customer-service-manager', 'accounting-manager', 'it-manager', 'editorial-director', 'marketing-director', 'sales-director'];
  ```
- Line 151 starts the IT Manager's route: `'it-manager' => ['territories' => ['data', 'address', 'nations', 'privacy'],`. Lines 152–154 continue it with its libs, paths, `'jobs' => ['*']` and words.
- Line 171, in `lane()`: `if ((string) ($t['ticket'] ?? '') === 'audit') return 'it-manager';`
- Lines 204–206 hold `LANE_NAMES`, which has only the seven names, including `'it-manager' => 'IT Manager'`.

**`sync-app/lib/GaugeTasks.php`**, in `handOff()`:
```
if (!in_array($to, TeamRoster::LANES, true)) throw new RuntimeException('Choose one of the seven lanes.');
```

**`sync-app/lib/QueueDispatch.php`**, in `setLane()`:
```
if (!in_array($lane, TeamRoster::LANES, true)) throw new RuntimeException('An area role is one of: ' . implode(', ', TeamRoster::LANES) . '.');
```
Nothing tells the user that `it-manager` is retired. Nothing re-routes open tickets that store `lane = 'it-manager'`.

The split comes from `research/ai-results/w6-wave1/tv12-roster-map.md`, row id 11. It says release and engineering go to the Release & QA Engineering Lead (CTO), and internal systems, data, audit and reconciliation go to the Data & Trust Governance Lead (CIO). It cites the 0180 note of 2026-12-02 ~13:35, and says the split is inferred.

Files I don't need for this fix:
- The `team_roster` seed and 0180 itself are not attached. `laneName()` falls back to `LANE_NAMES`, so the code doesn't need the seed.
- `TeamRunner.php` is not attached. It is only called through existing calls (`targetsOf`, `touches`), so the fix doesn't need it.

## 2. Plan

1. **`TeamRoster::LANES` becomes eight lanes.** `it-manager` is replaced by `release-qa-lead` and `data-trust-lead`, placed where `it-manager` was. This rests on 0180 G1, as the ticket states.
2. **The retired lane stays readable.**
   - `LANE_NAMES` keeps `it-manager` and adds the two new names. `laneName()` is unchanged.
   - A new constant `RETIRED_LANES` names each retired lane, its successors, and the message users see.
   - Per R3, nothing is dropped from `LANE_NAMES`.
3. **The `it-manager` route in `LANE_ROUTES` is split by the CTO/CIO definitions** (roster map row 11).
   - **Release & QA Engineering Lead** (roles 20–22: System Architect, Build & QA, Staging & Release) gets:
     - the Releases, BeforeAfter and Staging* libs;
     - the `/admin/staging` and `/admin/releases` paths;
     - the release-pipeline words: zip check, release pipeline, before-and-after check, tools/page-audit.
   - **Data & Trust Governance Lead** (roles 23–25: Ops & Reconciliation, Schema & Migration Guards, Privacy & 0066 Guards) gets:
     - the data, address, nations and privacy territories;
     - DbUpdates and the word "migration" (schema guards);
     - internal systems: Scheduler, TeamRunner, TeamRoster, GaugeTasks, ControlAlarms, ControlGauges, Switches, CPanel, Notify, Mailer, and the config, control and cluster-tools paths;
     - ingestion: the crawler, sources, auto-imports and `/api/crawl/` paths, per the map's Tier 2 rename;
     - the `jobs '*'` catch-all.
   - Audit tickets go to the Data & Trust Governance Lead, because audit is the CIO's per the map.
   - **Route order:** Release & QA comes first, then Data & Trust. Both sit where `it-manager` sat, so the Customer Service and Accounting job routes still win.
   - **Why this changes `LANE_ROUTES`:** dropping the `it-manager` key is the ticket's own change. Keeping it would let `laneOf` return a retired lane.
4. **`laneOf` gains an optional `$only` filter.** The default behaviour is unchanged (R3). A new method `successor()` routes a ticket over the successors only, which is how a retired lane's tickets are re-routed by the split.
5. **Choosing a retired lane is refused with a clear message.**
   - `QueueDispatch::setLane` and `GaugeTasks::handOff` refuse it, naming the two successors.
   - The check now runs before any database work. That costs nothing and makes it testable without a DB.
   - The "seven lanes" message becomes a list of the eight lane names.
   - Per the rules, the message never shows exception or DB text.
6. **A one-time re-route, safe to run twice.** `QueueDispatch::rerouteRetired()` re-routes every open ticket stored at `lane = 'it-manager'`:
   - The update is `UPDATE … WHERE id = ? AND lane = 'it-manager'`, so a second run finds nothing.
   - Each move is logged in the ticket's History, under the Project Manager.
   - It runs from `drain()`, which is every 10 minutes and live only, under the drain's existing lock. So it runs once in effect, as soon as the release is live.
   - Closed tickets keep `it-manager` for history.
   - Tickets whose lane was only computed, never stored, re-route by themselves, because `lane()` now computes over the new routes.
   - No SQL migration is needed. A migration can't compute routes, and doing it in code avoids R34's traps.
   - If a ticket matches neither successor route, its stored lane is cleared to `''`, so it routes like any ticket would, and the log says a person sets its area role. This is not settled policy:
     - *Suggest a change to 0180 (§5 routing note): name a default successor for an IT Manager ticket that matches neither the CTO nor the CIO routes.*
7. **Out of scope here:**
   - Seeding the two lead rows in `team_roster` and marking `it-manager` inactive. The seed is not attached.
   - The 0180 text renames.
   - *Suggest a change to 0180 (appendix and §5): record the lib, path and territory split in step 3 as the decided table, since V12 itself doesn't state it.*
   - No money path is touched, so R29 does not apply. There are no browser dialogs (R24).

## 3. Edits

### `sync-app/lib/TeamRoster.php`

**Replaces live lines 133–158** (the section header, `LANES` and `LANE_ROUTES`):

```php
    // ---- decisions/0180 R2: swimlanes (§5 "Every ticket routes to exactly one of the middle managers by its domain"; 0180 G1:
    // the V12 roster's eight) --

    /** The eight middle managers' lanes (0180 §5, Layer 3; 0180 G1: the V12 roster retires the IT Manager (11), its lane split into the Release & QA Engineering Lead (CTO) and the Data & Trust Governance Lead (CIO)), by slug. */
    public const LANES = ['project-manager', 'customer-service-manager', 'accounting-manager', 'release-qa-lead', 'data-trust-lead', 'editorial-director', 'marketing-director', 'sales-director'];

    /**
     * Lanes that are retired (0180 G1): kept so a past ticket still names its lane (laneName), never chosen again (setLane and
     * handOff refuse them), and their open tickets re-routed once to a successor (QueueDispatch::rerouteRetired, successor()).
     */
    public const RETIRED_LANES = [
        'it-manager' => ['to' => ['release-qa-lead', 'data-trust-lead'],
            'say' => 'choose the Release & QA Engineering Lead for release and engineering work, or the Data & Trust Governance Lead for internal systems, data, audit and reconciliation'],
    ];

    /**
     * Which lane a ticket's targets fall in: a gap 0180 §5 leaves, filled by who does the work (the appendix's reporting lines;
     * the session manager's review of R2, 2026-11-26). First match wins. Orders and fulfilment are Customer Service's (17
     * reports there), billing the Accounting Manager's (19); a ticket that's both is Customer Service's, Accounting gets it by
     * hand-off. The IT Manager's old routes are split by the CTO/CIO definitions (0180 G1; 0180 note 2026-12-02 ~13:35): release
     * and engineering (System Architect, Build & QA, Staging & Release, 20-22) to the Release & QA Engineering Lead; internal
     * systems, data, ingestion, audit and reconciliation (23-25) to the Data & Trust Governance Lead. Territory still decides the
     * Tier 4 review whatever the lane (0180 §4). Routing only: never in TeamRunner::ruleData, so the decision tree's approval stands.
     */
    public const LANE_ROUTES = [
        'customer-service-manager' => ['libs' => ['Orders', 'ClientOrders', 'WorkOrders', 'OrderFiles', 'Proofs'], 'tables' => ['orders', 'order_lines', 'order_events', 'order_files', 'work_orders'],
            'paths' => ['/order.php', '/user/orders.php', '/market/cart.php', '/market/order.php', '/qr/cart.php', '/admin/backoffice', '/admin/orders', '/admin/clients', '/user/support', '/contact.php'], 'jobs' => ['qb_orders_tick', 'got_it_tick', 'pay_wait_tick']],
        'accounting-manager' => ['libs' => ['Billing', 'QuickBooksPay', 'QuickBooks', 'Wallet', 'MarketPay', 'AccountDomains'], 'tables' => ['subscriptions', 'subscription_charges', 'order_ledger', 'order_refund_requests', 'order_payment_cancels', 'wallet_cards'],
            'paths' => ['/admin/ecommerce/plans', '/admin/backoffice/plans', '/user/billing', '/business/pay-connect.php', '/api/market-pay.php'], 'jobs' => ['billing_tick'], 'services' => ['quickbooks', 'stripe', 'square']],
        'release-qa-lead' => ['libs' => ['Releases', 'BeforeAfter', 'Staging', 'StagingSite', 'StagingSync', 'StagingPublish', 'StagingGate'],
            'paths' => ['/admin/staging', '/admin/releases'],
            'words' => '/\b(zip check|zipcheck|release pipeline|before-and-after check|tools\/page-audit)\b/i'],   // the release pipeline's own tools
        'data-trust-lead' => ['territories' => ['data', 'address', 'nations', 'privacy'],
            'libs' => ['DbUpdates', 'Scheduler', 'TeamRunner', 'TeamRoster', 'GaugeTasks', 'ControlAlarms', 'ControlGauges', 'Switches', 'CPanel', 'Notify', 'Mailer'],
            'paths' => ['/admin/config', '/admin/control', '/admin/crawler', '/admin/sources', '/admin/auto-imports', '/admin/cluster-tools', '/admin/insights/crawler', '/api/crawl/'], 'jobs' => ['*'],
            'words' => '/\b(migration)\b/i'],   // schema and migration guards (24)
        'sales-director' => ['libs' => ['MarketBiz', 'Storefront', 'Claims', 'Partners'], 'paths' => ['/market', '/shop', '/business', '/claim', '/admin/marketplace', '/admin/partners', '/admin/claims', '/storefront']],
        'marketing-director' => ['words' => '/\b(SEO|taxonomy|campaign|funnel|brand drift)\b/i', 'paths' => ['/admin/marketing', '/admin/seo']],
        'editorial-director' => ['libs' => [], 'paths' => ['/faq.php', 'app/ui/faq.md', '/place', '/listing', '/guide', '/journey', '/explore', '/community', '/admin/content', '/admin/guides', 'design/'], 'words' => '/\b(FAQ|copy|wording|microcopy|guide|design)\b/i'],
    ];
```

**Replaces live lines 160–173** (`lane()`):

```php
    /**
     * A ticket's lane: the one it was handed off to (a retired lane is never kept: it routes again), else the parent's (a
     * Resolution keeps its work's lane), else audits the Data & Trust Governance Lead's (audit is the CIO's, 0180 G1), else the
     * first route its targets match (TeamRunner::targetsOf over its words, its gauge's job), else the Project Manager's
     * ("Swimlane: delivery", the fallback). $t: a control_gauge_tasks row.
     */
    public static function lane(PDO $pdo, array $t, int $depth = 0): string
    {
        $stored = (string) ($t['lane'] ?? ''); if (in_array($stored, self::LANES, true)) return $stored;
        if (!empty($t['parent_id']) && $depth < 3) {
            try { $st = $pdo->prepare('SELECT * FROM control_gauge_tasks WHERE id = ?'); $st->execute([(int) $t['parent_id']]); if ($p = $st->fetch(PDO::FETCH_ASSOC)) return self::lane($pdo, $p, $depth + 1); } catch (Throwable $x) {}
        }
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'data-trust-lead';
        return self::laneOf(self::ticketTargets($t), implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['build_brief'] ?? '')]));
    }

    /**
     * Where a ticket stored in a retired lane goes (0180 G1: by the CTO/CIO split): the first of that lane's successors whose
     * route its targets match (an audit: the Data & Trust Governance Lead's), or '' when none matches (a person sets it).
     */
    public static function successor(array $t): string
    {
        $to = self::RETIRED_LANES[(string) ($t['lane'] ?? '')]['to'] ?? []; if (!$to) return '';
        if ((string) ($t['ticket'] ?? '') === 'audit' && in_array('data-trust-lead', $to, true)) return 'data-trust-lead';
        return self::laneOf(self::ticketTargets($t), implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['build_brief'] ?? '')]), $to);
    }

    /** The words for a retired lane chosen (0180 G1): its name, and which lanes to choose instead. Never a database's words. */
    public static function retiredWhy(PDO $pdo, string $lane): string
    {
        return 'The ' . self::laneName($pdo, $lane) . '\'s lane is retired (decisions/0180, the V12 roster); past tickets keep its name. Instead, ' . (self::RETIRED_LANES[$lane]['say'] ?? 'choose another lane') . '.';
    }
```

**Replaces live lines 186–201** (`laneOf()`):

```php
    /**
     * The lane for a set of targets (and the words, for the routes that read words), by LANE_ROUTES' order. $only: just these
     * lanes' routes (a retired lane's successors), and '' when none matches; without it, the Project Manager's as before.
     */
    public static function laneOf(array $targets, string $text = '', array $only = []): string
    {
        if (!class_exists('TeamRunner')) require_once __DIR__ . '/TeamRunner.php';
        $kinds = ['path' => 'paths', 'job' => 'jobs', 'svc' => 'services', 'lib' => 'libs', 'table' => 'tables'];
        foreach (self::LANE_ROUTES as $lane => $r) {
            if ($only && !in_array($lane, $only, true)) continue;
            foreach ($targets as $tg) {
                [$k, $v] = array_pad(explode(':', (string) $tg, 2), 2, ''); $v = trim($v); if ($v === '' || !isset($kinds[$k])) continue;
                if ($k === 'path') { $v = (string) (parse_url($v, PHP_URL_PATH) ?? $v); $v = preg_replace('#^(website|sync-storage)/#', '/', $v); }
                foreach ($r[$kinds[$k]] ?? [] as $x) if ($x === '*' || ($k === 'path' ? ($v === $x || str_starts_with($v, $x) || str_starts_with(ltrim($v, '/'), ltrim($x, '/'))) : strcasecmp($v, $x) === 0)) return $lane;
            }
            if (!empty($r['territories']) && in_array(TeamRunner::touches($targets), $r['territories'], true)) return $lane;
            if (!empty($r['words']) && $text !== '' && preg_match($r['words'], $text)) return $lane;
        }
        return $only ? '' : 'project-manager';
    }
```

**Replaces live lines 203–207** (`LANE_NAMES` and `laneName()`):

```php
    /** A lane's name, for its chip: the manager's name on the Team (its own words), else the slug in words. */
    /** The lanes' names as decisions/0180 writes them (layer 3; 0180 G1's two leads), for when the Team has no row yet; the retired IT Manager kept so past tickets name it. */
    public const LANE_NAMES = ['project-manager' => 'Project Manager', 'customer-service-manager' => 'Customer Service Manager', 'accounting-manager' => 'Accounting Manager',
        'it-manager' => 'IT Manager', 'release-qa-lead' => 'Release & QA Engineering Lead', 'data-trust-lead' => 'Data & Trust Governance Lead',
        'editorial-director' => 'Editorial Director', 'marketing-director' => 'Marketing Director', 'sales-director' => 'Sales Director'];
    public static function laneName(PDO $pdo, string $lane): string { $n = self::names($pdo)[$lane] ?? ''; return $n !== '' ? $n : (self::LANE_NAMES[$lane] ?? $lane); }
```

### `sync-app/lib/GaugeTasks.php`

**Replaces `handOff()`** (live lines ≈119–136; find it by its signature `public static function handOff(`):

```php
    /**
     * Hand a ticket off to another lane (decisions/0180 §7 "Sequential hand-offs: cross-lane work moves one lane at a time,
     * with hand-off notes"; R2). The note is required and kept; a Team role's hold is released so the receiving lane takes it
     * up (a person's stays theirs); the lane is stored from here on. A retired lane (0180 G1) is never chosen. $actor: the
     * role's slug, or 'founder' (TeamRoster::mayHandOff).
     */
    public static function handOff(PDO $pdo, int $id, string $to, string $note, string $who, string $actor, string $tz = ''): string
    {
        require_once __DIR__ . '/TeamRoster.php';
        if (isset(TeamRoster::RETIRED_LANES[$to])) throw new RuntimeException(TeamRoster::retiredWhy($pdo, $to));
        if (!in_array($to, TeamRoster::LANES, true)) throw new RuntimeException('Choose one of the ' . count(TeamRoster::LANES) . ' lanes: ' . implode(', ', array_map(fn ($l) => TeamRoster::laneName($pdo, $l), TeamRoster::LANES)) . '.');
        $r = self::task($pdo, $id); if (!$r) throw new RuntimeException('That task isn\'t in the queue.');
        if ($r['cleared_at'] !== null || $r['undone_at'] !== null) throw new RuntimeException('Task #' . $id . ' is closed: nothing to hand off.');
        $from = TeamRoster::lane($pdo, $r);
        if ($to === $from) return 'It\'s in ' . TeamRoster::laneName($pdo, $to) . '\'s lane already.';
        $note = trim($note); if (mb_strlen($note) < 10) throw new RuntimeException('Say what the next lane needs to know (a sentence): it goes with the ticket.');
        [$ok, $why] = TeamRoster::mayHandOff($pdo, $from, $actor); if (!$ok) throw new RuntimeException($why);
        $role = str_starts_with((string) $r['owner'], 'system · ');
        $pdo->prepare('UPDATE control_gauge_tasks SET lane = ?, handoff = ?' . ($role ? ', owner = \'\', owner_at = NULL' : '') . ' WHERE id = ?')->execute([$to, mb_substr($note, 0, 400), $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' handed off from ' . TeamRoster::laneName($pdo, $from) . ' to ' . TeamRoster::laneName($pdo, $to) . ': ' . $note, $who, '', $tz);
        return 'Handed off to ' . TeamRoster::laneName($pdo, $to) . ', with your note.' . ($role ? ' ' . $r['owner'] . ' no longer holds it.' : '');
    }
```

### `sync-app/lib/QueueDispatch.php`

**Replaces `setLane()`** (live lines ≈245–255) and **adds `rerouteRetired()`** directly after it:

```php
    /** Set a ticket's area role (its lane, TeamRoster::LANES), from either way in (the page, or a session's "lane" move). A retired lane (0180 G1) is refused with which to choose instead. */
    public static function setLane(PDO $pdo, int $id, string $lane, string $who, string $tz = ''): string
    {
        require_once __DIR__ . '/TeamRoster.php';
        if (isset(TeamRoster::RETIRED_LANES[$lane])) throw new RuntimeException(TeamRoster::retiredWhy($pdo, $lane));
        if (!in_array($lane, TeamRoster::LANES, true)) throw new RuntimeException('An area role is one of: ' . implode(', ', TeamRoster::LANES) . '.');
        self::ensure($pdo);
        $r = GaugeTasks::task($pdo, $id); if (!$r) throw new RuntimeException('No open ticket by that id.');
        if ((string) ($r['lane'] ?? '') === $lane) return 'Its area role is ' . TeamRoster::laneName($pdo, $lane) . ' already.';
        $pdo->prepare('UPDATE control_gauge_tasks SET lane = ? WHERE id = ?')->execute([$lane, $id]);
        ControlLog::add($pdo, 'control', '', 'Task #' . $id . ' area role: ' . ((string) ($r['lane'] ?? '') !== '' ? TeamRoster::laneName($pdo, (string) $r['lane']) . ' → ' : '') . TeamRoster::laneName($pdo, $lane), $who, '', $tz);
        return 'Area role: ' . TeamRoster::laneName($pdo, $lane) . '.';
    }

    /**
     * 0180 G1's one-time re-route: every open ticket stored in a retired lane (the IT Manager's) goes to its successor by the
     * CTO/CIO split (TeamRoster::successor), the Project Manager's move, in its History. Safe twice: it only changes a row still
     * in the retired lane, so a second run finds none. Closed tickets keep the old lane for history. No successor route
     * matches: the stored lane is cleared (it routes as any ticket does) and its line says a person sets its area role.
     */
    public static function rerouteRetired(PDO $pdo): array
    {
        self::ensure($pdo); require_once __DIR__ . '/TeamRoster.php';
        $out = []; $pm = self::pm($pdo);
        foreach (TeamRoster::RETIRED_LANES as $old => $x) {
            $st = $pdo->prepare("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND lane = ? ORDER BY id LIMIT 200"); $st->execute([$old]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $to = TeamRoster::successor($r);
                $u = $pdo->prepare('UPDATE control_gauge_tasks SET lane = ? WHERE id = ? AND lane = ?'); $u->execute([$to, (int) $r['id'], $old]);
                if ($u->rowCount() < 1) continue;   // moved meanwhile: nothing to do
                $line = 'Task #' . $r['id'] . ' area role: ' . TeamRoster::laneName($pdo, $old) . ' (retired) → '
                    . ($to !== '' ? TeamRoster::laneName($pdo, $to) . ', by the CTO/CIO split (decisions/0180, the V12 roster)'
                        : 'none: no route of the CTO/CIO split matches, so it routes as any ticket does until a person sets its area role');
                ControlLog::add($pdo, 'control', '', $line, $pm);
                $out[] = $line;
            }
        }
        return $out;
    }
```

**Replaces `drain()`** (live lines ≈172–196):

```php
    /**
     * The drain (queue_drain_tick, every 10 minutes): first 0180 G1's re-route of open tickets left in a retired lane (safe
     * every run: it finds none once done); then held tickets a role has, and Planning tickets nobody has, checked again (at most
     * once an hour each); Ready to Run tickets offered again (at most once an hour each). Lines for its run.
     */
    public static function drain(PDO $pdo): array
    {
        self::ensure($pdo);
        if ((int) $pdo->query("SELECT GET_LOCK('queue_drain', 0)")->fetchColumn() !== 1) return ['Another drain is running: this one did nothing.'];
        try {
            $out = []; $moved = 0; $held = 0; $cad = self::CADENCE_MIN;
            try { foreach (self::rerouteRetired($pdo) as $l) $out[] = $l; } catch (Throwable $x) { error_log('queue reroute: ' . $x->getMessage()); }
            $st = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND COALESCE(ticket, 'work') = 'work' AND stage = 'planning'
                AND (owner = '' OR owner LIKE 'system · %') AND (hold_at IS NULL OR hold_at < UTC_TIMESTAMP() - INTERVAL $cad MINUTE) ORDER BY COALESCE(priority, 4), id LIMIT 40");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                // nobody has it: checked, and taken only when its gate passes (a hold is shown, nobody's queue changes)
                $d = self::dispatch($pdo, (int) $r['id'], 'the queue\'s drain', '', trim((string) $r['owner']) !== '');
                if ($d['state'] === 'ready') { $moved++; $out[] = 'Task #' . $r['id'] . ': Building, Ready to Run.'; } elseif ($d['state'] === 'held') $held++;
            }
            $st = $pdo->query("SELECT * FROM control_gauge_tasks WHERE kind = 'fix' AND cleared_at IS NULL AND undone_at IS NULL AND stage = 'building' AND rel = '' AND owner LIKE 'system · %'
                AND (offered_at IS NULL OR offered_at < UTC_TIMESTAMP() - INTERVAL $cad MINUTE) ORDER BY COALESCE(priority, 4), id LIMIT 40");
            $again = self::offer($pdo, $st->fetchAll(PDO::FETCH_ASSOC));
            if ($again) $out[] = $again . ' Ready to Run ticket' . ($again === 1 ? '' : 's') . ' offered to the session manager (build-requests.json).';
            if ($held) $out[] = $held . ' held at Planning, each with its reason on its row.';
            foreach (self::silent($pdo) as $l) $out[] = $l;
            return $out ?: ['Nothing to move: no ticket due its hourly check.'];
        } finally { $pdo->query("SELECT RELEASE_LOCK('queue_drain')"); }
    }
```

## 4. Tests

The test file is `tools/lane-tests/lanes-0180-g1-test.php`.

```php
<?php
// tools/lane-tests/lanes-0180-g1-test.php — ticket #271 (0180 G1): eight lanes, it-manager retired but readable, routes split
// CTO/CIO, a retired lane refused with a clear message. Static: no MySQL. Run: php tools/lane-tests/lanes-0180-g1-test.php
declare(strict_types=1);

// TeamRunner stub (only what laneOf/ticketTargets call), so no DB and no real runner are loaded
if (!class_exists('TeamRunner')) {
    final class TeamRunner {
        public static function targetsOf(string $f, array $paths, string $text): array { return array_map(fn ($p) => 'path:' . $p, $paths); }
        public static function touches(array $t): string { foreach ($t as $x) if ($x === 'territory:privacy') return 'privacy'; return ''; }
    }
}
$root = dirname(__DIR__, 2) . '/sync-app/lib';
require_once $root . '/TeamRoster.php';

$fails = 0; $n = 0;
function ok(bool $c, string $what): void { global $fails, $n; $n++; if (!$c) { $fails++; echo "FAIL: $what\n"; } else echo "ok: $what\n"; }

ok(count(TeamRoster::LANES) === 8, 'eight lanes');
ok(!in_array('it-manager', TeamRoster::LANES, true), 'it-manager is not choosable');
ok(in_array('release-qa-lead', TeamRoster::LANES, true) && in_array('data-trust-lead', TeamRoster::LANES, true), 'the two leads are lanes');
ok(defined('TeamRoster::RETIRED_LANES') && isset(TeamRoster::RETIRED_LANES['it-manager']), 'it-manager listed as retired');
ok((TeamRoster::LANE_NAMES['it-manager'] ?? '') === 'IT Manager', 'it-manager still has its name for history');
ok(!isset(TeamRoster::LANE_ROUTES['it-manager']), 'no route leads to the retired lane');
foreach (TeamRoster::LANES as $l) ok(isset(TeamRoster::LANE_NAMES[$l]), "lane $l has a name");

ok(TeamRoster::laneOf(['lib:Releases']) === 'release-qa-lead', 'Releases → Release & QA');
ok(TeamRoster::laneOf(['lib:StagingGate']) === 'release-qa-lead', 'StagingGate → Release & QA');
ok(TeamRoster::laneOf([], 'fix the zip check') === 'release-qa-lead', 'zip check words → Release & QA');
ok(TeamRoster::laneOf(['lib:DbUpdates']) === 'data-trust-lead', 'DbUpdates → Data & Trust');
ok(TeamRoster::laneOf(['path:/admin/crawler/x']) === 'data-trust-lead', 'crawler → Data & Trust');
ok(TeamRoster::laneOf(['job:some_tick']) === 'data-trust-lead', 'other jobs → Data & Trust');
ok(TeamRoster::laneOf(['job:billing_tick']) === 'accounting-manager', 'billing job still Accounting');
ok(TeamRoster::laneOf([], 'nothing here') === 'project-manager', 'fallback unchanged');
ok(TeamRoster::laneOf([], 'nothing here', ['release-qa-lead', 'data-trust-lead']) === '', 'successor filter: no match is empty');
ok(TeamRoster::successor(['lane' => 'it-manager', 'ticket' => 'audit', 'what' => 'x']) === 'data-trust-lead', 'audit ticket → Data & Trust');
ok(TeamRoster::successor(['lane' => 'it-manager', 'what' => 'the release pipeline stalls']) === 'release-qa-lead', 'release words ticket → Release & QA');
ok(TeamRoster::successor(['lane' => 'sales-director', 'what' => 'x']) === '', 'a live lane has no successor');

// the refusal, before any database work (sqlite stands in only as a PDO; the message must be the plain one)
if (extension_loaded('pdo_sqlite')) {
    require_once $root . '/QueueDispatch.php';
    $pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    foreach ([fn () => QueueDispatch::setLane($pdo, 1, 'it-manager', 'test'), fn () => GaugeTasks::handOff($pdo, 1, 'it-manager', 'a long enough note', 'test', 'founder')] as $i => $f) {
        $msg = ''; try { $f(); } catch (RuntimeException $x) { $msg = $x->getMessage(); }
        ok(str_contains($msg, 'retired') && str_contains($msg, 'Release & QA Engineering Lead') && str_contains($msg, 'Data & Trust Governance Lead') && !str_contains($msg, 'SQLSTATE'), "retired lane refused clearly ($i)");
    }
} else echo "skip: pdo_sqlite missing, refusal checked statically only\n";

$gt = (string) file_get_contents($root . '/GaugeTasks.php');
ok(!str_contains($gt, 'seven lanes'), "no 'seven lanes' message");
$qd = (string) file_get_contents($root . '/QueueDispatch.php');
ok(str_contains($qd, 'function rerouteRetired') && str_contains($qd, 'AND lane = ?') && str_contains($qd, 'self::rerouteRetired($pdo)'), 're-route is guarded and runs from the drain');

echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
```

Before the fix, the lane-count, `it-manager`, route and refusal checks fail. After the fix, all checks pass. One check (`job:billing_tick`) passes both before and after. It is there to show Accounting's routing doesn't change.

## 5. FAQ

None, because this changes only the internal Work queue's lanes, which only staff see. Nothing a visitor sees or does changes.

## 6. Risks and what a person must verify before it ships

1. **The CTO/CIO split by lib, path and word is inferred, not ruled.** The roster map says V12 doesn't state it. Check these placements especially:
   - CPanel, `/admin/cluster-tools`, Notify and Mailer went to Data & Trust as "internal systems". They could be read as engineering.
   - The `address` territory (public addresses) went to Data & Trust.
   - The word "migration" went to Data & Trust (schema guards).
   - Then: *Suggest a change to 0180 (appendix/§5): record the split table.*
2. **Route order.** Release & QA is checked before Data & Trust. A ticket naming both a Staging lib and a data territory lands with Release & QA. Its Tier 4 review is unaffected (0180 §4).
3. **Unmatched re-routes.** An open `it-manager` ticket that matches neither successor gets its lane cleared, then routes like any ticket, possibly to the Project Manager. Check the log lines after the first drain. Then: *Suggest a change to 0180 §5 note: name the default successor.*
4. **The two lead rows are not in `team_roster`.**
   - What still works: their chips use `LANE_NAMES`.
   - What doesn't yet:
     - `mayHandOff` from their lanes is limited to the lane itself or the Founder until rows with `reports_to` (cto/cio) exist.
     - `doer()` finds no row for them.
   - The seed and retiring the `it-manager` row are a separate change. The seed file isn't attached.
5. **Owners are not changed.** Tickets owned by `system · IT Manager` keep that owner. Check with `SELECT id FROM control_gauge_tasks WHERE owner = 'system · IT Manager' AND cleared_at IS NULL AND undone_at IS NULL`.
6. **Live line ranges in GaugeTasks.php and QueueDispatch.php are approximate.** Match them by function signature when applying the edits.
7. **The test loads `Database.php` and `ControlLog.php` through `require_once`.** Confirm they only define classes and don't connect on load. If they do connect, run the test where config exists, or isolate it.
8. **Run on staging before live.**
   - Run `drain()` twice.
   - The first run logs one line per re-routed ticket. The second run logs none.
   - Closed tickets still show "IT Manager".
   - The lane picker offers eight lanes, and picking `it-manager` through a session move shows the plain refusal.