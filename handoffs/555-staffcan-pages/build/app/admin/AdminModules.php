<?php
// app/admin/AdminModules.php (class Modules) — the registry: the 11 modules (Workspaces::ALL names them, AOS §8), their sections
// (app/admin/manifests.php), the tools (app/admin/tools.php), and the archive (old page → its section).
declare(strict_types=1);

require_once __DIR__ . '/Access.php';

final class Modules
{
    private static ?array $m = null;
    private static ?array $t = null;

    public static function all(): array { return self::$m ??= require __DIR__ . '/manifests.php'; }
    public static function tools(): array { return self::$t ??= require __DIR__ . '/tools.php'; }

    public static function module(string $k): ?array
    {
        if (!isset(Workspaces::ALL[$k], self::all()[$k])) return null;
        [$num, $name, $plain, $icon, $what] = Workspaces::ALL[$k];
        $m = ['key' => $k, 'num' => $num, 'name' => $name, 'plain' => $plain, 'icon' => $icon, 'what' => $what] + self::all()[$k];
        // a workflow made in the builder has its own section in the module it was made for
        foreach (self::custom() as $wk => $w) if ($w['module'] === $k && (int) $w['version'] > 0)
            $m['sections']['wf-' . $wk] = ['label' => $w['name'], 'icon' => 'settings', 'status' => 'live', 'widgets' => [['pipeline', $k . '/wf-' . $wk]], 'replaces' => []];
        return $m;
    }

    public static function tool(string $k): ?array
    {
        if (isset(self::tools()[$k])) return self::tools()[$k];
        if (!preg_match('#^([a-z]+)/wf-([a-z0-9_]+)$#', $k, $x) || !isset(self::custom()[$x[2]]) || self::custom()[$x[2]]['module'] !== $x[1]) return null;
        return self::customTool($x[2], self::custom()[$x[2]]);
    }

    /** The workflows made in the builder (wf_key => row). */
    private static ?array $c = null;
    public static function custom(): array
    {
        if (self::$c !== null) return self::$c;
        self::$c = [];
        try { foreach (Database::connection()->query('SELECT * FROM ' . Database::t('wf_workflows') . ' WHERE builtin = 0') as $r) self::$c[$r['wf_key']] = $r; } catch (Throwable) {}
        return self::$c;
    }

    /** A builder-made workflow's items as a tool: a list, a detail, and "New item". */
    private static function customTool(string $wk, array $w): array
    {
        return ['title' => $w['name'], 'view' => ['min' => 'staff', 'depts' => self::depts($w['module'])], 'workflow' => $wk, 'open' => 'detail',
            'columns' => [['title', 'Item', 'name'], ['stage', 'Stage', 'stage'], ['owner', 'Owner', 'text'], ['since', 'In this stage since', 'date']],
            'filters' => [['mine', 'Whose', ['' => 'Everyone\'s', 'me' => 'Mine']]],
            'list' => function (PDO $pdo, array $q, int $uid) use ($wk) {
                $w = ['i.wf_key = ?']; $a = [$wk];
                if (($q['mine'] ?? '') === 'me') { $w[] = 'i.owner_id = ?'; $a[] = $uid; }
                if (($t = trim((string) ($q['q'] ?? ''))) !== '') { $w[] = 'i.title LIKE ?'; $a[] = "%$t%"; }
                $st = $pdo->prepare('SELECT i.*, COALESCE(u.display_name, u.email) AS who FROM ' . Database::t('wf_items') . ' i LEFT JOIN users u ON u.id = i.owner_id WHERE ' . implode(' AND ', $w) . ' ORDER BY i.entered_at DESC LIMIT 500');
                $st->execute($a);
                $rows = []; $counts = [];
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $counts[$r['stage']] = ($counts[$r['stage']] ?? 0) + 1;
                    $rows[] = ['id' => (int) $r['item_id'], 'title' => $r['title'], 'stage' => $r['stage'], 'owner' => (string) $r['who'], 'since' => $r['entered_at']];
                }
                return [$rows, count($rows), $counts];
            },
            'get' => function (PDO $pdo, int $id) use ($wk) {
                $st = $pdo->prepare('SELECT i.*, COALESCE(u.display_name, u.email) AS who FROM ' . Database::t('wf_items') . ' i LEFT JOIN users u ON u.id = i.owner_id WHERE i.wf_key = ? AND i.item_id = ?');
                $st->execute([$wk, $id]);
                $r = $st->fetch(PDO::FETCH_ASSOC); if (!$r) return null;
                return ['title' => $r['title'], 'subtitle' => '', 'fields' => [['Owner', (string) $r['who']], ['In this stage since', $r['entered_at'] ? date('M j, Y g:ia', strtotime($r['entered_at'])) : '']], 'links' => []];
            },
            'create' => ['label' => 'New item', 'fields' => [['title', 'What it is', 'text']],
                'do' => function (PDO $pdo, array $in, int $uid) use ($wk) { return ['id' => Workflow::addItem($pdo, $wk, (string) ($in['title'] ?? ''), $uid), 'message' => 'Added.']; }]];
    }

    /** The departments that open a module (AOS §9A), for a tool's default rule. */
    public static function depts(string $module): array
    {
        $d = [];
        foreach (Workspaces::DEPARTMENTS as $k => [, $ws]) if (in_array($module, $ws, true)) $d[] = $k;
        return $d;
    }

    /** May the person use a tool (wherever it's opened)? [ok, why]. */
    public static function canTool(string $key): array
    {
        $t = self::tool($key);
        if (!$t) return [false, 'Not a tool'];
        $mod = strtok($key, '/');
        return Access::can($key . '.view', $t['view'] ?? ['min' => 'staff', 'depts' => self::depts($mod)]);
    }

    /** May the person open a section? Their department opens its module, or (from another module) their role reaches the tool. */
    public static function canSection(string $mod, string $sec): array
    {
        if (Access::canOpen($mod)) return [true, ''];
        foreach ((array) (self::all()[$mod]['sections'][$sec]['widgets'] ?? []) as $w) if (in_array($w[0], ['table', 'pipeline'], true)) return self::canTool($w[1]);
        return [false, 'Your department doesn\'t work in ' . Workspaces::ALL[$mod][1]];
    }

    /**
     * #555 (sm-staffcan-pages; #548's Nations::pageAllowed made general; R14, decisions/0109): may the person signed in open one of
     * today's pages that a section stands for (its manifest's 'replaces': /admin/landmarks.php is Local → Landmarks)? With a staff
     * login, as the admin's router decides the section (canSection: the login's department opens the module, or the section's
     * tool's own rule lets it; Executives and the Founder open everything). With none, only the section's tool's rule is asked
     * (canTool, Access::can), so a member with no staff login is refused: canSection's module check alone reads no staff login as
     * every module (Workspaces::opens(null)). [true, ''] or [false, why], the why in plain words. No new permission name.
     */
    public static function pageAllowed(string $mod, string $sec): array
    {
        if (Access::staff() !== null) return self::canSection($mod, $sec);
        foreach ((array) (self::all()[$mod]['sections'][$sec]['widgets'] ?? []) as $w) if (in_array($w[0], ['table', 'pipeline'], true)) return self::canTool($w[1]);
        return [false, 'Sign in with your staff login first'];
    }

    public static function url(string $mod, string $sec = '', int|string $id = ''): string
    {
        return '/admin/' . $mod . ($sec !== '' ? '/' . $sec : '') . ($id !== '' ? '/' . $id : '');
    }

    /** Old page → [module, section], for the archive banner and the site map. */
    public static function archive(): array
    {
        $a = [];
        foreach (self::all() as $mk => $m) foreach ($m['sections'] as $sk => $s) foreach ((array) ($s['replaces'] ?? []) as $old) $a[$old] ??= [$mk, $sk];
        return $a;
    }

    /** The menu: the modules this person opens (all of them for Founders), with each one's sections. */
    public static function rail(string $active): array
    {
        $out = [];
        foreach (Workspaces::ALL as $k => [$num, $name, $plain, $icon, $what]) {
            if (!isset(self::all()[$k]) || !Access::canOpen($k)) continue;
            $out[] = ['key' => $k, 'label' => $num . '. ' . $name, 'icon' => $icon, 'url' => self::url($k), 'what' => $plain !== $name ? $plain . ': ' . $what : $what, 'on' => $k === $active, 'section' => $k === 'dashboard' ? 'Admin' : ''];
        }
        return $out;
    }
}
