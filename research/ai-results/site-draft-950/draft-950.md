PLAN:
- lane() and laneOf() can still return 'it-manager' (retired, read-only). Map both through RETIRED_LANES so no ticket lands in it.
- Add data-trust-lead to LANES and LANE_NAMES. Data, address, nations and privacy territories go to the Data & Trust Governance Lead; all other it-manager routes (releases, audits, system pages) go to release-qa-lead.
- Implementation: LANE_ROUTES keeps the 'it-manager' key, which is a lookup key only. A new 'data-trust-lead' route carries the territories. The 'it-manager' route drops its territories, so its remaining routes map to release-qa-lead via RETIRED_LANES. The data-trust-lead route is placed before it-manager, so first match still sends territory work there.
- lane(): the audit fallback returns release-qa-lead directly. The stored lane check also maps through RETIRED_LANES, so an old stored 'it-manager' reads as release-qa-lead.
- areaLane() is unchanged and keeps its guard.
- Assumes: ApprovalMatrix::MANAGERS names 'data-trust-lead' as the slug (given in reference).
- Assumes: TeamRunner::touches($targets) returns a territory key string such as 'data', 'address', 'nations' or 'privacy'; existing code compares it with in_array, which I keep.
- Assumes: the team_roster has no data-trust-lead row yet. laneName() falls back to LANE_NAMES, so I add the name there. A roster row, if needed, is a migration outside this change and a follow-up.
- Follow-ups outside this release (ticket records, no site file): close incidents #272, #276, #277, #278 with their corrections via queue.py. No CEO-brief text was found in app/lib, so whether the brief cites 0179 for in-tier data fixes is a question for the CEO/PM lane if it lives elsewhere.
- Test the apply session adds: a tools test that an 'audit' ticket and one touching /admin/releases get release-qa-lead, never it-manager, and that a data-territory ticket gets data-trust-lead.

FILES:
app/lib/TeamRoster.php @ feda955a3a781817

CHANGES:
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
    public const LANES = ['project-manager', 'customer-service-manager', 'accounting-manager', 'it-manager', 'editorial-director', 'marketing-director', 'sales-director', 'release-qa-lead'];
=======
    public const LANES = ['project-manager', 'customer-service-manager', 'accounting-manager', 'it-manager', 'editorial-director', 'marketing-director', 'sales-director', 'release-qa-lead', 'data-trust-lead'];
>>>>>>> NEW
<<<<<<< OLD
        'it-manager' => ['territories' => ['data', 'address', 'nations', 'privacy'],
            'libs' => ['Releases',
=======
        'data-trust-lead' => ['territories' => ['data', 'address', 'nations', 'privacy']],
        'it-manager' => [
            'libs' => ['Releases',
>>>>>>> NEW
<<<<<<< OLD
        $stored = (string) ($t['lane'] ?? ''); if (in_array($stored, self::LANES, true)) return $stored;
=======
        $stored = (string) ($t['lane'] ?? ''); $stored = self::RETIRED_LANES[$stored] ?? $stored; if (in_array($stored, self::LANES, true)) return $stored;
>>>>>>> NEW
<<<<<<< OLD
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'it-manager';
        return self::laneOf(
=======
        if ((string) ($t['ticket'] ?? '') === 'audit') return self::RETIRED_LANES['it-manager'];
        return self::laneOf(
>>>>>>> NEW
<<<<<<< OLD
                foreach ($r[$kinds[$k]] ?? [] as $x) if ($x === '*' || ($k === 'path' ? ($v === $x || str_starts_with($v, $x) || str_starts_with(ltrim($v, '/'), ltrim($x, '/'))) : strcasecmp($v, $x) === 0)) return $lane;
            }
            if (!empty($r['territories']) && in_array(TeamRunner::touches($targets), $r['territories'], true)) return $lane;
            if (!empty($r['words']) && $text !== '' && preg_match($r['words'], $text)) return $lane;
=======
                foreach ($r[$kinds[$k]] ?? [] as $x) if ($x === '*' || ($k === 'path' ? ($v === $x || str_starts_with($v, $x) || str_starts_with(ltrim($v, '/'), ltrim($x, '/'))) : strcasecmp($v, $x) === 0)) return self::RETIRED_LANES[$lane] ?? $lane;
            }
            if (!empty($r['territories']) && in_array(TeamRunner::touches($targets), $r['territories'], true)) return self::RETIRED_LANES[$lane] ?? $lane;
            if (!empty($r['words']) && $text !== '' && preg_match($r['words'], $text)) return self::RETIRED_LANES[$lane] ?? $lane;
>>>>>>> NEW
<<<<<<< OLD
'sales-director' => 'Sales Director', 'release-qa-lead' => 'Release & QA Engineering Lead'];
=======
'sales-director' => 'Sales Director', 'release-qa-lead' => 'Release & QA Engineering Lead', 'data-trust-lead' => 'Data & Trust Governance Lead'];
>>>>>>> NEW

QUESTIONS:
- None blocking.
