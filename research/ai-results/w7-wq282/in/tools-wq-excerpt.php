<?php // EXCERPT of sync-app/admin/tools.php lines 2260-2340 (config/wq tool)
            foreach (ControlLog::feed($pdo, '', $at + 1, 200) as $j => [$a, $tz, $kind, $proc, $what, $who, $why]) if ($a === $at) return ['title' => $what, 'subtitle' => (ControlLog::KINDS[$kind] ?? $kind) . ' · ' . gmdate('M j, H:i', $a) . ' UTC' . ($tz !== '' ? ' (logged in ' . $tz . ')' : ''),
                'fields' => [['Who', $who], ['Why', $why !== '' ? $why : '—'], ['Process', $proc !== '' ? $proc : 'The system']], 'links' => [['The board\'s logbook', '/admin/config/control#log', 'page']]];
            return null;
        },
    ],
    // the System Control Board's parts as the admin's one table (design/table-standard.md, T1; 2026-11-19): a group row per
    // system, each part opening its own page; drawn on the board by tv_cb_process_table() (app/admin/control-console.php)
    'config/processes' => [
        'title' => 'The parts of the system', 'view' => ['min' => 'executive', 'depts' => []], 'open' => '/admin/config/control?proc={ref}', 'count_by' => 'show', 'pages_all' => true,
        'columns' => [['name', 'Process', 'name'], ['light', 'Status', 'status'], ['stage', 'Stage', 'pill'], ['where', 'Where it stands', 'text'], ['runs', 'Last 24 hours', 'text'], ['speed', 'Speed', 'text'], ['ok', 'OK', 'text']],
        'filters' => [['show', 'Show', ['' => 'Every part', 'bad' => 'Tripped', 'hold' => 'Held', 'warn' => 'On a backup', 'maint' => 'In maintenance', 'off' => 'Off', 'wait' => 'Not tested', 'ok' => 'Working']]],
        'list' => function (PDO $pdo, array $q) { require_once __DIR__ . '/control-console.php'; return tv_cb_table_rows($pdo, $q); },
    ],
    // a process's own data (Jason, 2026-11-19: "How do I see what data the workflow is creating"): every record its calls
    // created or changed, from the ledger's records (ids and what happened only, never contents: 0171 §4), paged in SQL
    'config/proc_records' => [
        'title' => 'Its data', 'view' => ['min' => 'executive', 'depts' => []], 'open' => '', 'count_by' => 'what',
        'columns' => [['label', 'Record', 'name'], ['what', 'What happened', 'pill'], ['call', 'Its call', 'text'], ['at', 'When', 'when']],
        'filters' => [['what', 'Show', ['' => 'Everything', 'stored' => 'Stored', 'updated' => 'Updated', 'review' => 'Sent to Review', 'refused' => 'Refused']]],
        'list' => function (PDO $pdo, array $q) { require_once __DIR__ . '/control-console.php'; return tv_cb_proc_records($pdo, $q); },
    ],
    // the Work queue as a table (#186; design/work-queue-table revision 2): its rows by section, the search and Filters, and
    // their counts, from the server (tv_cb_wq_list); the page draws them. Acts: Request session, and an assign's Undo.
    'config/wq' => [
        'title' => 'Work queue', 'view' => ['min' => 'executive', 'depts' => []], 'edit' => ['min' => 'executive', 'depts' => []], 'open' => 'lead',
        'columns' => [['status', 'Status', 'status'], ['ref', 'ID', 'text'], ['title', 'Title', 'name'], ['stage', 'Stage', 'text'], ['role', 'Assigned role', 'text'], ['area', 'Area', 'text'], ['age', 'Age', 'text'], ['next', 'Next action', 'action']],
        'list' => function (PDO $pdo, array $q) { require_once __DIR__ . '/control-console.php'; return tv_cb_wq_list($pdo, $q); },
        'get' => function (PDO $pdo, int $id) { require_once __DIR__ . '/../lib/GaugeTasks.php'; $t = GaugeTasks::task($pdo, $id); return $t ? ['title' => '#' . $id . ' ' . (string) $t['what']] : null; },
        'act' => function (PDO $pdo, int $id, string $key, array $in, int $uid = 0) {
            require_once __DIR__ . '/control-console.php'; require_once __DIR__ . '/../lib/GaugeTasks.php';
            $who = (string) (Access::staff()['name'] ?? ''); if ($who === '') { require_once __DIR__ . '/../lib/TeamRoster.php'; $who = TeamRoster::whoName($pdo, $uid); }
            if ($key === 'request') return tv_cb_wq_request($pdo, $id, $who);
            if ($key === 'unassign') return tv_cb_wq_unassign($pdo, $id, (string) ($in['was'] ?? ''), (string) ($in['now'] ?? ''), $who);
            throw new InvalidArgumentException('Unknown action.');
        },
    ],
    'config/ledger' => [
        'title' => 'Ledger', 'view' => ['min' => 'executive', 'depts' => []], 'open' => 'detail', 'count_by' => 'show',
        'columns' => [['title', 'Call', 'name'], ['code', 'Answer', 'pill'], ['received', 'Received', 'count'], ['stored', 'Stored', 'count'], ['refused', 'Refused', 'count'], ['ms', 'ms', 'count'], ['at', 'When', 'date']],
        'filters' => [['show', 'Show', ['' => 'Every call', 'errors' => 'Server errors', 'refused' => 'With refusals']]],
        'list' => function (PDO $pdo, array $q) {
            $f = (string) ($q['show'] ?? ''); $t = trim((string) ($q['q'] ?? ''));
            $w = ['at >= UTC_TIMESTAMP() - INTERVAL 7 DAY']; $a = [];
            if ($f === 'errors') $w[] = 'code >= 500'; elseif ($f === 'refused') $w[] = 'n_refused > 0';
            if ($t !== '') { $w[] = 'endpoint LIKE ?'; $a[] = "%$t%"; }
            $rows = [];
            try { $st = $pdo->prepare('SELECT * FROM control_ledger WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT 500'); $st->execute($a);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[] = ['id' => (int) $r['id'], 'title' => $r['method'] . ' /api/' . $r['endpoint'] . ($r['run_id'] ? ' · run #' . (int) $r['run_id'] : ''), 'code' => (string) $r['code'],
                    'received' => (int) $r['n_received'], 'stored' => (int) $r['n_stored'], 'refused' => (int) $r['n_refused'], 'ms' => (int) $r['ms'], 'at' => (string) $r['at']]; } catch (Throwable $x) {}
            return [$rows, count($rows), []];
        },
        'get' => function (PDO $pdo, int $id) {
            try { $st = $pdo->prepare('SELECT * FROM control_ledger WHERE id = ?'); $st->execute([$id]); $r = $st->fetch(PDO::FETCH_ASSOC); } catch (Throwable $x) { return null; }
            if (!$r) return null;
            $recs = []; try { $rs = $pdo->prepare('SELECT kind, ref_id, what FROM control_records WHERE ledger_id = ? ORDER BY id LIMIT 50'); $rs->execute([$id]); $recs = $rs->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $x) {}
            return ['title' => $r['method'] . ' /api/' . $r['endpoint'], 'subtitle' => 'Answered ' . $r['code'] . ' in ' . $r['ms'] . ' ms · ' . $r['at'] . ' UTC' . ($r['run_id'] ? ' · crawler run #' . (int) $r['run_id'] : ''),
                'fields' => [['Handed out', (int) $r['n_sent']], ['Received', (int) $r['n_received']], ['Stored', (int) $r['n_stored']], ['Updated', (int) $r['n_updated']], ['For review', (int) $r['n_review']], ['Refused', (int) $r['n_refused'] . ($r['reasons'] ? ': ' . $r['reasons'] : '')],
                    ['Records it touched', $recs ? implode("\n", array_map(fn ($x) => $x['what'] . ' ' . $x['kind'] . ' #' . (int) $x['ref_id'], $recs)) . ((int) $r['records'] > count($recs) ? "\n(and " . ((int) $r['records'] - count($recs)) . ' more)' : '') : 'None kept']],
                'links' => [['On the board', '/admin/config/control', 'page']]];
        },
    ],
    'config/upkeep' => [
        'title' => 'Upkeep calendar', 'view' => ['min' => 'executive', 'depts' => []], 'open' => 'detail', 'count_by' => 'show',
        'columns' => [['title', 'What', 'name'], ['when', 'When', 'date'], ['how', 'How often', 'text'], ['state', 'Where it stands', 'text']],
        'filters' => [['show', 'Show', ['' => 'Coming up', 'windows' => 'Maintenance windows']]],
        'list' => function (PDO $pdo, array $q) {
            require_once __DIR__ . '/../lib/ControlMaintenance.php';
            $rows = [];
            if ((string) ($q['show'] ?? '') === 'windows') {
                foreach (ControlMaintenance::listing($pdo) as $m) $rows[] = ['id' => 100000 + (int) $m['id'], 'title' => (string) $m['proc'] . ': ' . (string) $m['why'], 'when' => (string) $m['from_at'], 'how' => 'until ' . $m['until_at'] . ' UTC', 'state' => (string) $m['state'] . ($m['by_name'] ? ' · ' . $m['by_name'] : '')];
            } else foreach (ControlMaintenance::upkeep($pdo) as $i => $u) $rows[] = ['id' => $i + 1, 'title' => (string) $u[0], 'when' => $u[1] ? gmdate('Y-m-d H:i:s', (int) $u[1]) : '', 'how' => (string) $u[2], 'state' => (string) $u[3]];
            return [$rows, count($rows), []];
        },
        'get' => function (PDO $pdo, int $id) {
            require_once __DIR__ . '/../lib/ControlMaintenance.php';
            if ($id > 100000) { foreach (ControlMaintenance::listing($pdo) as $m) if ((int) $m['id'] === $id - 100000) return ['title' => (string) $m['proc'] . ': ' . (string) $m['why'], 'subtitle' => ucfirst((string) $m['state']) . ($m['by_name'] ? ', set by ' . $m['by_name'] : ''),
                'fields' => [['From', $m['from_at'] . ' UTC'], ['Back by', $m['until_at'] . ' UTC'], ['What it stopped', (string) ($m['stopped'] ?? '—')], ['Back', $m['back_at'] ? $m['back_at'] . ' UTC' . ($m['back_by'] ? ', by ' . $m['back_by'] : '') : 'Not yet']],
                'links' => [['Maintenance on the board', '/admin/config/control#maintenance', 'page']]]; return null; }
            $u = ControlMaintenance::upkeep($pdo)[$id - 1] ?? null; if (!$u) return null;
            return ['title' => (string) $u[0], 'subtitle' => $u[1] ? 'Next ' . gmdate('M j, H:i', (int) $u[1]) . ' UTC' : 'Not scheduled', 'fields' => [['How often', (string) $u[2]], ['Where it stands', (string) $u[3]]],
                'links' => [['Maintenance on the board', '/admin/config/control#maintenance', 'page']]];
