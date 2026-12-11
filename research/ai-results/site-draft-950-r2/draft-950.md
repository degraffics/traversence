PLAN:
- lane(): wrap every return in a new private helper `held()` that maps a retired lane through RETIRED_LANES; the audit fallback returns release-qa-lead directly.
- laneOf(): the it-manager row is split in two. A new first-match row 'data-trust-lead' holds the territories data/address/nations/privacy. The rest of the old row (libs, paths, jobs, words) becomes 'release-qa-lead'. The old 'it-manager' key is removed from LANE_ROUTES, so laneOf() can no longer return it. Order is kept: the data-trust row sits where it-manager was, ahead of release-qa-lead, so a data-territory ticket that also names a release lib still goes to data-trust-lead (the territory check runs in the data-trust row, which comes first). The lib and path matches in the data-trust row are empty, so it only fires on territory.
- LANES: add 'data-trust-lead'. LANE_NAMES: add 'data-trust-lead' => 'Data & Trust Governance Lead'. 'it-manager' stays in both so old stored tickets still resolve a name.
- areaLane(): keeps its guard (unchanged).
- Assumes: TeamRunner::touches(array $targets): string returns the territory key or '' (given as a reference; used as it already is).
- Assumes: ApprovalMatrix::MANAGERS already lists 'data-trust-lead' (reference), so the slug matches the roster of record.
- Assumes: a stored lane of 'it-manager' on an old ticket is not in LANES-for-set but remains in LANES; I keep it in LANES so the stored-lane check passes and then held() maps it to release-qa-lead.
- The tools test (audit and /admin/releases to release-qa-lead, a data-territory ticket to data-trust-lead, none returns it-manager) is written by the applying session. The follow-ups (close incidents #272, #276, #277, #278 via queue.py; the CEO brief cites 0179) need no site file.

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
        'it-manager' => ['territories' => ['data', 'address', 'nations', 'privacy'],
            'libs' => ['Releases',
=======
        'data-trust-lead' => ['territories' => ['data', 'address', 'nations', 'privacy']],
        'release-qa-lead' => [
            'libs' => ['Releases',
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        $stored = (string) ($t['lane'] ?? ''); if (in_array($stored, self::LANES, true)) return $stored;
=======
        $stored = (string) ($t['lane'] ?? ''); if (in_array($stored, self::LANES, true)) return self::RETIRED_LANES[$stored] ?? $stored;
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        if ((string) ($t['ticket'] ?? '') === 'audit') return 'it-manager';
        return self::laneOf(self::ticketTargets($t), implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['build_brief'] ?? '')]));
=======
        if ((string) ($t['ticket'] ?? '') === 'audit') return self::RETIRED_LANES['it-manager'];
        $l = self::laneOf(self::ticketTargets($t), implode(' ', [(string) ($t['what'] ?? ''), (string) ($t['why'] ?? ''), (string) ($t['goal'] ?? ''), (string) ($t['build_brief'] ?? '')]));
        return self::RETIRED_LANES[$l] ?? $l;
>>>>>>> NEW
=== app/lib/TeamRoster.php ===
<<<<<<< OLD
        'it-manager' => 'IT Manager', 'editorial-director' => 'Editorial Director', 'marketing-director' => 'Marketing Director', 'sales-director' => 'Sales Director', 'release-qa-lead' => 'Release & QA Engineering Lead'];
=======
        'it-manager' => 'IT Manager', 'editorial-director' => 'Editorial Director', 'marketing-director' => 'Marketing Director', 'sales-director' => 'Sales Director', 'release-qa-lead' => 'Release & QA Engineering Lead',
        'data-trust-lead' => 'Data & Trust Governance Lead'];
>>>>>>> NEW
