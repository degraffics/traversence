<?php
// app/lib/CartMove.php — "Check out as <account>": the change of customer at checkout moves what can move into that account's cart (#2372 R1;
// Jason 2026-12-25; mockup #switchacct, #switched, #switchreview, #switchfree, #undone; the ADR check 22350, the CFO's 22353, the CTO's rules
// in handoffs/2372-cart-build.md). Switched off with CartHold (CartHold::on()) until R3.
//
//   accounts(uid, from)   the person's own accounts they can pay for (Billing::canManage; 0055; 20727), never a Steward or Admin context,
//                         each with what would move and, when nothing can, "Nothing in this cart can move here" and why.
//   move(uid, from, to)   all in one transaction: both carts locked in holder-id order and canManage checked again on both inside it; prices
//                         read again (old → new for any that change); a move id with a compare-and-set Undo; a duplicate domain becomes one line;
//                         a second plan of the same kind is refused and stays put with its packs; rows that can't move stay, with their reason;
//                         the promo code is checked again for the new account (kept, or dropped with a line saying why, never silently).
//   fit(uid, from, to, except)  each row's fate for the Change list (#2372 R3c-1): move, merge, stay (with why), waits (a pack priced
//                         at 0 until the account has a plan) or kept (the person chose "Keep it in my cart").
//   $except (plan, fit, move): row keys ('domain_cart:12', 'cart_plans:5', 'qr_issued:7') the person keeps in their own cart (R3c-1;
//                         "Keep it in my cart", 22375 (1)); they stay, with "You're keeping it in your cart.", and never move.
//   undo(uid, move_id)    puts back exactly what moved, only if nothing moved since (each row still as the move left it); refused once an
//                         order is placed, with the reason. Acting-as is switched by R3 through the one switcher (tv_acting; ADR 22350).
// No order exists before Place order (the CFO), so a move never meets a live authorization; CartHold::locked() refuses it after.
declare(strict_types=1);

require_once __DIR__ . '/Billing.php';
require_once __DIR__ . '/CartHold.php';

final class CartMove
{
    public const NOTHING = 'Nothing in this cart can move here';
    public const KEPT = 'You\'re keeping it in your cart.';

    /** A row's key for $except: its table and id ('domain_cart:12'). */
    public static function rowKey(array $r): string { return $r['table'] . ':' . (int) $r['id']; }

    /**
     * The Change list's per-item fit for one account (R3c-1, #switchacct): [{key, kind, item, title, cents, fit, why}], fit one of
     * move, merge ("already in X's cart"), stay (why), waits (moves, but X has no plan, so nothing is charged for it now) or kept;
     * a row that moves carries its adapter's note and its price there (to_cents).
     */
    public static function fit(PDO $pdo, int $uid, array $from, array $to, array $except = []): array
    {
        $p = self::plan($pdo, $uid, $from, $to, $except);
        $name = self::name($pdo, $to); $out = [];
        $one = fn (array $r, string $fit, string $why) => ['key' => self::rowKey($r), 'kind' => $r['kind'], 'item' => $r['item'], 'title' => $r['title'], 'cents' => (int) $r['cents'], 'fit' => $fit, 'why' => $why];
        foreach ($p['move'] as $r) {
            $pr = [];   // its price in $to's account, by its own adapter: a pack prorated on that plan, or "Waits for a plan"
            if (($a = self::adapterOf($r))) { try { $pr = $a->price($pdo, ['kind' => $r['kind'], 'ref' => (string) $r['id'], 'title' => $r['title'], 'cents' => $r['cents']], $to); } catch (Throwable) {} }
            $waits = (string) ($pr['waits'] ?? '');
            $out[] = $one($r, $waits !== '' ? 'waits' : 'move', $waits) + ['note' => (string) ($pr['note'] ?? ''), 'to_cents' => isset($pr['cents']) ? (int) $pr['cents'] : (int) $r['cents']];
        }
        foreach ($p['merge'] as $r) $out[] = $one($r, 'merge', 'It\'s in ' . $name . '\'s cart already, so we won\'t add it twice.');
        foreach ($p['stay'] as $s) $out[] = $one($s['row'], !empty($s['kept']) ? 'kept' : 'stay', $s['why']);
        $at = array_flip(array_map([self::class, 'rowKey'], self::rows($pdo, $uid, $from)));   // in the cart's own order
        usort($out, fn ($x, $y) => ($at[$x['key']] ?? 0) <=> ($at[$y['key']] ?? 0));
        return $out;
    }

    public static function ensure(PDO $pdo): void
    {
        static $done = false;
        if ($done) return;
        CartHold::ensure($pdo);
        $pdo->exec("CREATE TABLE IF NOT EXISTS cart_locks (holder_type VARCHAR(10) NOT NULL, holder_id INT NOT NULL, version INT NOT NULL DEFAULT 0, PRIMARY KEY (holder_type, holder_id)) DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS cart_moves (
            id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, from_type VARCHAR(10) NOT NULL, from_id INT NOT NULL, to_type VARCHAR(10) NOT NULL, to_id INT NOT NULL,
            rows_json MEDIUMTEXT NOT NULL, last_hold INT NOT NULL DEFAULT 0, state VARCHAR(10) NOT NULL DEFAULT 'done', created_at DATETIME NOT NULL, undone_at DATETIME NULL, KEY who (user_id, id)
        ) DEFAULT CHARSET=utf8mb4");
        $done = true;
    }

    private static function col(PDO $pdo, string $t, string $c): bool
    {
        static $m = [];
        if (!isset($m["$t.$c"])) { try { $pdo->query("SELECT $c FROM $t LIMIT 0"); $m["$t.$c"] = true; } catch (Throwable) { $m["$t.$c"] = false; } }
        return $m["$t.$c"];
    }

    private static function now(): string { return date('Y-m-d H:i:s', CartHold::$now ?? time()); }
    private static function key(array $h): string { return $h['type'] . ':' . (int) $h['id']; }
    private static function name(PDO $pdo, array $h): string { try { return (string) Billing::owner($pdo, $h['type'], (int) $h['id'])['name']; } catch (Throwable) { return 'that account'; } }

    /** The accounts this person may pay for: themself, and each business where Billing::canManage is true. Never a Steward or Admin context. */
    public static function payable(PDO $pdo, int $uid): array
    {
        $out = [['type' => 'user', 'id' => $uid]];
        $ids = [];
        foreach (["SELECT id FROM entities WHERE owner_user_id = ?", "SELECT entity_id FROM listing_access WHERE user_id = ?", "SELECT listing_id FROM listing_memberships WHERE user_id = ? AND status = 'active'"] as $q) {
            try { $st = $pdo->prepare($q); $st->execute([$uid]); foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $i) $ids[(int) $i] = true; } catch (Throwable) {}
        }
        ksort($ids);
        foreach (array_keys($ids) as $i) if ($i > 0 && Billing::canManage($pdo, $uid, 'listing', $i)) $out[] = ['type' => 'listing', 'id' => $i];
        return $out;
    }

    /**
     * Every row in a holder's cart: [{table, id, kind, item, title, cents, row}]. Plans and packs (cart_plans), domains (cart_plans 'oneoff'
     * lines on domain_cart), one-off purchases (a person's own), and GO Codes (qr_issued in the cart; a business's under guest_key 'listing:<id>').
     */
    public static function rows(PDO $pdo, int $uid, array $h): array
    {
        $out = [];
        $t = $h['type']; $id = (int) $h['id'];
        try {
            $live = self::col($pdo, 'cart_plans', 'removed_at') ? ' AND removed_at IS NULL' : '';   // a removed row (R3a-1's Undo) doesn't move; a saved one does
            $st = $pdo->prepare("SELECT * FROM cart_plans WHERE owner_type = ? AND owner_id = ?$live ORDER BY id"); $st->execute([$t, $id]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $plan = isset(Billing::PLANS[$r['item']]);
                $out[] = ['table' => 'cart_plans', 'id' => (int) $r['id'], 'kind' => $plan ? 'plan' : 'pack', 'item' => (string) $r['item'], 'row' => $r,
                    'title' => $plan ? Billing::PLANS[$r['item']][0] . ' plan' : (Billing::ADDONS[$r['item']][0] ?? $r['item']),
                    'cents' => $plan ? Billing::planPrice((string) $r['item'], (string) $r['cycle']) : (int) (Billing::ADDONS[$r['item']][1] ?? 0) * (int) $r['qty']];
            }
            $st = $pdo->prepare("SELECT cp.id AS line, cp.item, dc.* FROM cart_plans cp JOIN domain_cart dc ON dc.id = cp.owner_id WHERE cp.owner_type = 'oneoff'" . str_replace('removed_at', 'cp.removed_at', $live) . " AND cp.item IN ('domain_purchase','domain_renewal') AND dc.owner_type = ? AND dc.owner_id = ? ORDER BY cp.id");
            $st->execute([$t, $id]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $out[] = ['table' => 'domain_cart', 'id' => (int) $r['id'], 'line' => (int) $r['line'], 'kind' => 'domain', 'item' => (string) $r['item'], 'row' => $r, 'title' => (string) $r['domain'], 'cents' => (int) $r['price_cents']];
        } catch (PDOException) {}
        if ($t === 'user') {
            try {
                $st = $pdo->prepare("SELECT * FROM cart_plans WHERE user_id = ?" . (self::col($pdo, 'cart_plans', 'removed_at') ? ' AND removed_at IS NULL' : '') . " AND owner_type IN ('oneoff','media') AND item NOT IN ('domain_purchase','domain_renewal') ORDER BY id"); $st->execute([$id]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $out[] = ['table' => 'cart_plans', 'id' => (int) $r['id'], 'kind' => 'oneoff', 'item' => (string) $r['item'], 'row' => $r, 'title' => (string) $r['item'], 'cents' => 0];
            } catch (PDOException) {}
        }
        try {
            require_once __DIR__ . '/QrIssue.php';
            $st = $t === 'listing' ? $pdo->prepare("SELECT * FROM qr_issued WHERE user_id IS NULL AND guest_key = ? AND status = 'cart' ORDER BY id") : $pdo->prepare("SELECT * FROM qr_issued WHERE user_id = ? AND status = 'cart' ORDER BY id");
            $st->execute([$t === 'listing' ? 'listing:' . $id : $id]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $out[] = ['table' => 'qr_issued', 'id' => (int) $r['id'], 'kind' => 'go_code', 'item' => 'go_code', 'row' => $r, 'title' => 'GO Code: ' . $r['title'], 'cents' => (int) $r['price_cents']];
        } catch (PDOException) {}
        return $out;
    }

    /**
     * What happens to each row if it moves to $to: ['move' => rows that move, 'stay' => [{row, why}], 'merge' => duplicate domains (one line)].
     * The rules per kind (ADR 22350; the CFO's 22353): plans have a kind, user or listing; the QR plan, a Pro month and Keep in 4K are a
     * person's; storage and AI packs go to any account, with that account's plan (priced there; "Waits for a plan" on Free or a trial, R2);
     * the Maps add-on only where its plan allows; domains go to any account (the registrant becomes it; WHOIS privacy kept); GO Codes to a
     * business too (20740 point 7). A second plan of the same kind is refused and stays put with its packs.
     */
    public static function plan(PDO $pdo, int $uid, array $from, array $to, array $except = []): array
    {
        $keep = array_flip(array_map('strval', $except));
        $src = self::rows($pdo, $uid, $from); $dst = self::rows($pdo, $uid, $to);
        $move = []; $stay = []; $merge = [];
        $dstPlans = []; foreach ($dst as $r) if ($r['kind'] === 'plan') $dstPlans[Billing::kind($r['item'])] = $r['item'];
        $dstDomains = []; foreach ($dst as $r) if ($r['kind'] === 'domain') $dstDomains[strtolower($r['row']['domain']) . '|' . $r['row']['kind']] = $r;
        $planStays = false; $toPlan = '';
        foreach ($src as $r) {
            if ($r['kind'] !== 'plan') continue;
            $kind = Billing::kind($r['item']);
            if ((Billing::PLANS[$r['item']][1] ?? '') !== $to['type']) { $stay[] = ['row' => $r, 'why' => $r['item'] === 'qr_plan' ? 'The QR plan is for a person only.' : 'That plan is for a ' . ($to['type'] === 'user' ? 'business' : 'personal account') . '.']; if ($kind === '') $planStays = true; continue; }
            if (isset($dstPlans[$kind])) { $stay[] = ['row' => $r, 'why' => self::name($pdo, $to) . ' has a plan in its cart already, so this one stays here with its packs.']; if ($kind === '') $planStays = true; continue; }
            $move[] = $r; if ($kind === '') $toPlan = $r['item'];
        }
        $target = $toPlan !== '' ? $toPlan : ($dstPlans[''] ?? '');
        if ($target === '') { $s = Billing::current($pdo, $to['type'], (int) $to['id']); $target = $s ? (string) $s['plan'] : ($to['type'] === 'user' ? 'personal_free' : 'free'); }
        foreach ($src as $r) {
            switch ($r['kind']) {
                case 'plan': break;
                case 'pack':
                    if ($planStays) { $stay[] = ['row' => $r, 'why' => 'It stays with its plan.']; break; }
                    if (isset(Billing::ADDON_PLANS[$r['item']]) && ($why = Billing::addonWhyNot($r['item'], $target)) !== '') { $stay[] = ['row' => $r, 'why' => $why]; break; }
                    $move[] = $r; break;
                case 'oneoff':
                    $stay[] = ['row' => $r, 'why' => 'It\'s for a person only.']; break;
                case 'domain':
                    $k = strtolower($r['row']['domain']) . '|' . $r['row']['kind'];
                    if (isset($dstDomains[$k])) $merge[] = $r; else $move[] = $r;
                    break;
                case 'go_code':
                    $move[] = $r; break;
            }
        }
        if ($keep) {   // "Keep it in my cart" (R3c-1): a row the person keeps never moves, and a pack whose plan they keep stays with it
            $kept = fn ($r) => isset($keep[self::rowKey($r)]);
            $planKept = (bool) array_filter($move, fn ($r) => $r['kind'] === 'plan' && Billing::kind($r['item']) === '' && $kept($r));
            $go = [];
            foreach ($move as $r) {
                if ($kept($r)) $stay[] = ['row' => $r, 'why' => self::KEPT, 'kept' => true];
                elseif ($planKept && $r['kind'] === 'pack') $stay[] = ['row' => $r, 'why' => 'It stays with its plan.'];
                else $go[] = $r;
            }
            $move = $go;
            $go = []; foreach ($merge as $r) { if ($kept($r)) $stay[] = ['row' => $r, 'why' => self::KEPT, 'kept' => true]; else $go[] = $r; }
            $merge = $go;
        }
        if ($to['type'] === 'user' && (int) $to['id'] !== $uid) { $stay = array_merge($stay, array_map(fn ($r) => ['row' => $r, 'why' => 'Only your own accounts can be chosen.'], $move, $merge)); $move = $merge = []; }
        return ['move' => $move, 'stay' => $stay, 'merge' => $merge];
    }

    /** The Customer step's Change list: each account, what would move, and greyed with the reason when nothing can. */
    public static function accounts(PDO $pdo, int $uid, array $from): array
    {
        $out = [];
        foreach (self::payable($pdo, $uid) as $h) {
            if (self::key($h) === self::key($from)) continue;
            $p = self::plan($pdo, $uid, $from, $h);
            $n = count($p['move']) + count($p['merge']);
            $lock = CartHold::locked($pdo, $h) ? 'An order for ' . self::name($pdo, $h) . ' is going through: wait for it to finish.' : '';
            $out[] = ['type' => $h['type'], 'id' => (int) $h['id'], 'name' => self::name($pdo, $h), 'moves' => $n, 'stays' => count($p['stay']),
                'greyed' => $n === 0 || $lock !== '', 'why' => $lock !== '' ? $lock : ($n === 0 ? self::NOTHING . ': ' . ($p['stay'] ? rtrim($p['stay'][0]['why'], '.') . '.' : 'the cart is empty.') : '')];
        }
        return $out;
    }

    /** Both carts locked in holder-id order (user before listing, then by id), inside the caller's transaction. Returns their versions. */
    private static function lockBoth(PDO $pdo, array $a, array $b): void
    {
        $hs = [$a, $b];
        usort($hs, fn ($x, $y) => [$x['type'] === 'user' ? 0 : 1, (int) $x['id']] <=> [$y['type'] === 'user' ? 0 : 1, (int) $y['id']]);
        foreach ($hs as $h) self::lock($pdo, $h);
    }

    /** One cart's lock row, FOR UPDATE, inside the caller's transaction: CartHold::place takes it around its checks and its INSERT (one order per cart). */
    public static function lock(PDO $pdo, array $h): void
    {
        $pdo->prepare('INSERT IGNORE INTO cart_locks (holder_type, holder_id, version) VALUES (?, ?, 0)')->execute([(string) $h['type'], (int) $h['id']]);
        $pdo->prepare('SELECT version FROM cart_locks WHERE holder_type = ? AND holder_id = ? FOR UPDATE')->execute([(string) $h['type'], (int) $h['id']]);
    }

    private static function bump(PDO $pdo, array $h): void { $pdo->prepare('UPDATE cart_locks SET version = version + 1 WHERE holder_type = ? AND holder_id = ?')->execute([$h['type'], (int) $h['id']]); }

    private static function guard(PDO $pdo, int $uid, array $from, array $to): void
    {
        foreach ([$from, $to] as $h) {
            if (!in_array($h['type'] ?? '', ['user', 'listing'], true) || ($h['type'] === 'user' && (int) $h['id'] !== $uid) || !Billing::canManage($pdo, $uid, $h['type'], (int) $h['id']))
                throw new RuntimeException('Only your own accounts, the ones you can pay for, can be chosen here.');
            if (CartHold::locked($pdo, $h)) throw new RuntimeException('An order is going through for ' . self::name($pdo, $h) . ', so its cart can\'t change until it finishes.');
        }
    }

    /** One row's owner columns, as they are and as they'll be in $to's cart. */
    private static function owner(array $r, array $to, int $uid): array
    {
        if ($r['table'] === 'qr_issued') return $to['type'] === 'listing' ? ['user_id' => null, 'guest_key' => 'listing:' . (int) $to['id']] : ['user_id' => $uid, 'guest_key' => null];
        return ['owner_type' => $to['type'], 'owner_id' => (int) $to['id']];
    }

    private static function cols(string $table, array $row, array $keys): array { $o = []; foreach ($keys as $k) $o[$k] = $row[$k] ?? null; return $o; }

    private static function setRow(PDO $pdo, string $table, int $id, array $set, ?array $was): int
    {
        $sql = 'UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn ($k) => "$k = ?", array_keys($set))) . ' WHERE id = ?'; $v = [...array_values($set), $id];
        if ($was !== null) foreach ($was as $k => $x) { if ($x === null) $sql .= " AND $k IS NULL"; else { $sql .= " AND $k = ?"; $v[] = $x; } }   // compare-and-set
        $st = $pdo->prepare($sql); $st->execute($v);
        return $st->rowCount();
    }

    /**
     * Moves what can move from $from's cart to $to's. $promo: the code on the order, checked again for $to. Returns ['move_id', 'moved'
     * [{kind, title}], 'stayed' [{kind, title, why}], 'merged' [{title, why}], 'prices' [{title, old, new}], 'promo' ['code', 'kept', 'why']].
     */
    public static function move(PDO $pdo, int $uid, array $from, array $to, string $promo = '', array $except = []): array
    {
        if (!CartHold::on()) throw new RuntimeException('Changing the customer at checkout isn\'t switched on yet.');
        self::ensure($pdo);
        $from = ['type' => (string) ($from['type'] ?? ''), 'id' => (int) ($from['id'] ?? 0)]; $to = ['type' => (string) ($to['type'] ?? ''), 'id' => (int) ($to['id'] ?? 0)];
        if (self::key($from) === self::key($to)) throw new RuntimeException('That\'s the account you\'re checking out as already.');
        $pdo->beginTransaction();
        try {
            self::lockBoth($pdo, $from, $to);
            self::guard($pdo, $uid, $from, $to);   // inside the locks: canManage and no order going through, on both
            $p = self::plan($pdo, $uid, $from, $to, $except);
            $last = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM cart_holds')->fetchColumn();   // an order placed after this move ends its Undo
            $pdo->prepare('INSERT INTO cart_moves (user_id, from_type, from_id, to_type, to_id, rows_json, last_hold, state, created_at) VALUES (?, ?, ?, ?, ?, \'[]\', ?, \'done\', ?)')
                ->execute([$uid, $from['type'], $from['id'], $to['type'], $to['id'], $last, self::now()]);
            $mid = (int) $pdo->lastInsertId();   // first, so each kind's moved() hook has its move id
            $log = []; $moved = []; $prices = []; $merged = [];
            foreach ($p['move'] as $r) {
                $set = self::owner($r, $to, $uid);
                $was = self::cols($r['table'], $r['row'], array_keys($set));
                if ($r['table'] === 'domain_cart') { $set['user_id'] = $uid; $was['user_id'] = $r['row']['user_id']; }   // the registrant becomes $to (R2 shows it); WHOIS privacy kept in `who`
                if (self::setRow($pdo, $r['table'], $r['id'], $set, $was) !== 1) throw new RuntimeException('Your cart changed while it was moving. Nothing moved: try again.');
                $log[] = ['table' => $r['table'], 'id' => $r['id'], 'item' => $r['item'], 'was' => $was, 'now' => $set];
                $moved[] = ['kind' => $r['kind'], 'title' => $r['title']];
                if (($a = self::adapterOf($r)) instanceof CartMoveAware) $log[count($log) - 1]['hook'] = $a->moved($pdo, $r, $from, $to, $mid);   // the registrant, a pack's new price… (R2)
                $new = self::price($pdo, $r, $to);
                if ($new !== null && $new !== (int) $r['cents']) {
                    $prices[] = ['title' => $r['title'], 'old' => (int) $r['cents'], 'new' => $new];
                    if ($r['table'] === 'cart_plans' && class_exists('CartLines') && method_exists('CartLines', 'reprice')) CartLines::reprice($pdo, 'plan:' . $r['id'], $new);   // one path for old → new (R3a-1)
                }
            }
            foreach ($p['merge'] as $r) {   // the other cart has it already: one line ("so we won't add it twice")
                $lr = $pdo->prepare('SELECT * FROM cart_plans WHERE id = ?'); $lr->execute([(int) $r['line']]);
                $lineRow = $lr->fetch(PDO::FETCH_ASSOC) ?: null;   // the whole cart line, so Undo puts it back as it was (Release & QA's 22620, point 5)
                $pdo->prepare('DELETE FROM cart_plans WHERE id = ?')->execute([(int) $r['line']]);
                $pdo->prepare('DELETE FROM domain_cart WHERE id = ?')->execute([$r['id']]);
                $log[] = ['table' => 'domain_cart', 'id' => $r['id'], 'deleted' => $r['row'], 'line' => ['id' => (int) $r['line'], 'user_id' => (int) $r['row']['user_id'], 'owner_type' => 'oneoff', 'owner_id' => $r['id'], 'item' => $r['item']], 'line_row' => $lineRow];
                $merged[] = ['title' => $r['title'], 'why' => self::name($pdo, $to) . '\'s cart has ' . $r['title'] . ' already, so we won\'t add it twice.'];
            }
            if (!$log) throw new RuntimeException(self::NOTHING . ($p['stay'] ? ': ' . rtrim($p['stay'][0]['why'], '.') . '.' : '.'));
            self::bump($pdo, $from); self::bump($pdo, $to);
            $pdo->prepare('UPDATE cart_moves SET rows_json = ? WHERE id = ?')->execute([json_encode($log), $mid]);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        return ['move_id' => $mid, 'moved' => $moved, 'merged' => $merged, 'prices' => $prices,
            'stayed' => array_map(fn ($s) => ['kind' => $s['row']['kind'], 'title' => $s['row']['title'], 'why' => $s['why'], 'kept' => !empty($s['kept'])], $p['stay']),
            'promo' => self::promo($pdo, $uid, $to, $promo)];
    }

    /** The price in $to's cart, read again through its kind's adapter where one is registered (R2's packs prorate there); null when unchanged by the move. */
    /** A row's adapter: by its item first (R2 registers domain_purchase, domain_renewal…), else by its kind; null when none. */
    private static function adapterOf(array $r): ?CartHoldAdapter
    {
        foreach ([(string) $r['item'], (string) $r['kind']] as $k) if ($k !== '' && CartHold::has($k)) return CartHold::adapter($k);
        return null;
    }

    private static function price(PDO $pdo, array $r, array $to): ?int
    {
        if (!($a = self::adapterOf($r))) return null;
        try { $p = $a->price($pdo, ['kind' => $r['kind'], 'ref' => (string) $r['id'], 'title' => $r['title'], 'cents' => $r['cents']], $to); } catch (Throwable) { return null; }
        return ($p['waits'] ?? '') !== '' ? 0 : (int) $p['cents'];
    }

    /** The promo code, checked again for the new account (Promotions::check with the new owner): kept if valid, else dropped with why. */
    private static function promo(PDO $pdo, int $uid, array $to, string $code): array
    {
        $code = trim($code);
        if ($code === '') return ['code' => '', 'kept' => false, 'why' => ''];
        try {   // for a business, the business is the one checked (a person's own code doesn't follow them there)
            require_once __DIR__ . '/Promotions.php';
            $o = Billing::owner($pdo, $to['type'], (int) $to['id']);
            Promotions::check($pdo, $code, 'quote', ['type' => $to['type'], 'id' => (int) $to['id'], 'uid' => $to['type'] === 'user' ? $uid : 0, 'email' => (string) $o['email']]);
            return ['code' => $code, 'kept' => true, 'why' => ''];
        } catch (Throwable $e) {
            return ['code' => $code, 'kept' => false, 'why' => $code . ' was removed: ' . rtrim($e->getMessage(), '.') . '.'];
        }
    }

    /** Undo: puts back exactly what the move moved, only if each row is still as the move left it, and never once an order is placed. */
    public static function undo(PDO $pdo, int $uid, int $moveId): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare('SELECT * FROM cart_moves WHERE id = ? AND user_id = ?'); $st->execute([$moveId, $uid]);
        $m = $st->fetch(PDO::FETCH_ASSOC);
        if (!$m) throw new RuntimeException('That change isn\'t here.');
        if ($m['state'] !== 'done') throw new RuntimeException('That change was undone already.');
        $from = ['type' => (string) $m['from_type'], 'id' => (int) $m['from_id']]; $to = ['type' => (string) $m['to_type'], 'id' => (int) $m['to_id']];
        $pdo->beginTransaction();
        try {
            self::lockBoth($pdo, $from, $to);
            // inside the locks (Release & QA's 22620, point 2): place() takes the same lock row, so an order can't be placed between this check and the Undo
            $st = $pdo->prepare("SELECT COUNT(*) FROM cart_holds WHERE ((holder_type = ? AND holder_id = ?) OR (holder_type = ? AND holder_id = ?)) AND id > ?");
            $st->execute([$from['type'], $from['id'], $to['type'], $to['id'], (int) $m['last_hold']]);
            if ((int) $st->fetchColumn() > 0) throw new RuntimeException('The order was placed after this change, so it can\'t be undone here. Ask our team at support@traversence.com if something is wrong with it.');
            $st = $pdo->prepare('SELECT state FROM cart_moves WHERE id = ? FOR UPDATE'); $st->execute([$moveId]);
            if ($st->fetchColumn() !== 'done') throw new RuntimeException('That change was undone already.');
            self::guard($pdo, $uid, $from, $to);
            foreach (array_reverse((array) json_decode((string) $m['rows_json'], true)) as $l) {
                if (isset($l['deleted'])) {
                    $d = $l['deleted']; unset($d['line'], $d['item']);
                    $pdo->prepare('INSERT INTO domain_cart (' . implode(', ', array_keys($d)) . ') VALUES (' . implode(', ', array_fill(0, count($d), '?')) . ')')->execute(array_values($d));
                    if (!empty($l['line_row'])) { $lr = (array) $l['line_row']; $pdo->prepare('INSERT INTO cart_plans (' . implode(', ', array_keys($lr)) . ') VALUES (' . implode(', ', array_fill(0, count($lr), '?')) . ')')->execute(array_values($lr)); }   // as it was
                    else $pdo->prepare('INSERT INTO cart_plans (id, user_id, owner_type, owner_id, item, qty, cycle, created_at) VALUES (?, ?, ?, ?, ?, 1, \'month\', ?)')->execute([$l['line']['id'], $l['line']['user_id'], 'oneoff', $l['line']['owner_id'], $l['line']['item'], self::now()]);
                    continue;
                }
                if (self::setRow($pdo, $l['table'], (int) $l['id'], $l['was'], $l['now']) !== 1) throw new RuntimeException('The cart changed since, so this can\'t be undone. Nothing was put back.');
                if (isset($l['hook'])) {
                    $kind = ['qr_issued' => 'go_code', 'domain_cart' => 'domain'][$l['table']] ?? '';
                    $row = $l['table'] === 'cart_plans' ? ($pdo->query('SELECT * FROM cart_plans WHERE id = ' . (int) $l['id'])->fetch(PDO::FETCH_ASSOC) ?: []) : [];
                    $a = self::adapterOf(['item' => (string) ($row['item'] ?? ($l['item'] ?? '')), 'kind' => $kind]);
                    if ($a instanceof CartMoveAware) $a->unmoved($pdo, ['table' => $l['table'], 'id' => (int) $l['id'], 'row' => $row], (array) $l['hook']);
                }
            }
            $pdo->prepare("UPDATE cart_moves SET state = 'undone', undone_at = ? WHERE id = ? AND state = 'done'")->execute([self::now(), $moveId]);
            self::bump($pdo, $from); self::bump($pdo, $to);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        return ['undone' => $moveId, 'back_to' => $from];
    }
}
