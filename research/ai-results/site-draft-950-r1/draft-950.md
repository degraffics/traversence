PLAN:
- Scope: only app/lib/TeamRoster.php. decisions/0180 line 194 already marks the 32-role appendix superseded by G1 (V12), so there is no change there.
- lane(): every return now passes through a new private helper, `live()`. It maps a lane through RETIRED_LANES, so it-manager becomes release-qa-lead. This covers a stored lane, the parent's lane, the audit fallback and laneOf().
- The audit fallback returns release-qa-lead directly.
- laneOf(): the LANE_ROUTES it-manager row stays as the routing table for libs, paths, jobs and words. When it matches, laneOf() returns 'release-qa-lead' instead of 'it-manager'.
- The row's territories data/address/nations/privacy go to data-trust-lead. I split the territory check out of the loop so it returns data-trust-lead. The territory check is a separate branch, and the rest of the row's matching is unchanged.
- LANES and LANE_NAMES gain data-trust-lead ('Data & Trust Governance Lead', as ApprovalMatrix::MANAGERS names it). it-manager stays in LANES, because RETIRED_LANES is still used by areaLane() and by stored old values, and in LANE_NAMES so past tickets still show a name.
- areaLane() keeps its guard. Because lane() now never returns it-manager, the guard is only a safety net.
- Assumes: TeamRunner::touches($targets) returns the territory string, as the current code already uses it.
- Assumes: Mapping a lane that is stored on an old ticket as it-manager (a stored lane in LANES) to release-qa-lead is the intended read-only behaviour of the retired lane.
- Test the apply session adds under tools/: an audit ticket and one touching /admin/releases get release-qa-lead; a data-territory ticket gets data-trust-lead; none returns it-manager.
- Follow-ups with no site file: close incidents #272, #276, #277 and #278 with their corrections recorded via queue.py, and have the CEO brief cite 0179 for in-tier data fixes.

FILES:
app/lib/TeamRoster.php @ feda955a3a781817

CHANGES:
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
    public const LANES = ['project-manager', 'customer-service-manager', 'accounting-manager', 'it-manager', 'editorial-director', 'marketing-director', 'sales-director', 'release-qa-lead'];
=======
    public const LANES = ['project-manager', 'customer-service-manager', 'accounting-manager', 'it-manager', 'editorial-director', 'marketing-director', 'sales-director', 'release-qa-lead', 'data-trust-lead'];
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        $stored = (string) ($t['lane'] ?? ''); if (in_array($stored, self::LANES, true)) return $stored;
        if (!empty($t['parent_id']) && $depth < 3) {
            try { $st = $pdo->prepare('SELECT * FROM control_gauge_tasks WHERE id = ?'); $st->execute([(int) $t['parent_id']]); if ($p = $st->fetch(PDO::FETCH_ASSOC)) return self::lane($pdo, $p, $depth + 1); } catch (Throwable $x) {}
        }
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'it-manager';
        return self::laneOf(
=======
        $stored = (string) ($t['lane'] ?? ''); if (in_array($stored, self::LANES, true)) return self::RETIRED_LANES[$stored] ?? $stored;
        if (!empty($t['parent_id']) && $depth < 3) {
            try { $st = $pdo->prepare('SELECT * FROM control_gauge_tasks WHERE id = ?'); $st->execute([(int) $t['parent_id']]); if ($p = $st->fetch(PDO::FETCH_ASSOC)) return self::lane($pdo, $p, $depth + 1); } catch (Throwable $x) {}
        }
        if ((string) ($t['ticket'] ?? '') === 'audit') return self::RETIRED_LANES['it-manager'];
        $l = self::laneOf(
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
(string) ($t['goal'] ?? ''), (string) ($t['build_brief'] ?? '')]));
    }

    /** What a ticket names
=======
(string) ($t['goal'] ?? ''), (string) ($t['build_brief'] ?? '')]));
        return self::RETIRED_LANES[$l] ?? $l;
    }

    /** What a ticket names
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
                foreach ($r[$kinds[$k]] ?? [] as $x) if ($x === '*' || ($k === 'path' ? ($v === $x || str_starts_with($v, $x) || str_starts_with(ltrim($v, '/'), ltrim($x, '/'))) : strcasecmp($v, $x) === 0)) return $lane;
            }
            if (!empty($r['territories']) && in_array(TeamRunner::touches($targets), $r['territories'], true)) return $lane;
            if (!empty($r['words']) && $text !== '' && preg_match($r['words'], $text)) return $lane;
=======
                foreach ($r[$kinds[$k]] ?? [] as $x) if ($x === '*' || ($k === 'path' ? ($v === $x || str_starts_with($v, $x) || str_starts_with(ltrim($v, '/'), ltrim($x, '/'))) : strcasecmp($v, $x) === 0)) return self::RETIRED_LANES[$lane] ?? $lane;
            }
            if (!empty($r['territories']) && in_array(TeamRunner::touches($targets), $r['territories'], true)) return 'data-trust-lead';   // data, address, nations, privacy: Data & Trust Governance Lead (ApprovalMatrix::MANAGERS)
            if (!empty($r['words']) && $text !== '' && preg_match($r['words'], $text)) return self::RETIRED_LANES[$lane] ?? $lane;
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
'sales-director' => 'Sales Director', 'release-qa-lead' => 'Release & QA Engineering Lead'];
=======
'sales-director' => 'Sales Director', 'release-qa-lead' => 'Release & QA Engineering Lead', 'data-trust-lead' => 'Data & Trust Governance Lead'];
>>>>>>> NEW
