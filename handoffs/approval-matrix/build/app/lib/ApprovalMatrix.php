<?php
// app/lib/ApprovalMatrix.php — who may propose and who approves each kind of change: the one table every gate reads (ticket
// #194; Jason, 2026-12-03: "the biggest addition to what we are working on right now is the who can approve what. This must
// be ironclad so our system and agents can work autonomously"). Its rows are the locked matrix
// (handoffs/approval-matrix/matrix-2026-12-03.md; approved by Jason 2026-12-03, queue moves 78 and 79; his rulings are dated
// notes in 0178, 0179, 0180 and 0181). Locked: a row changes only through an approved plan at Tier 5 naming the row, recorded
// as a note in the decision the row cites; then here, in the same release, with its test (tools/approval-matrix-tests).
//
// Every row: who may propose, who approves, the routes ((a) a plan on a ticket, (b) a direct change with its confirmation),
// the checks before live, where it's recorded, and its source. can() answers for one actor: [ok, why]. A refusal always says
// who can approve and the ways forward ("Open a ticket for this change" and, where the row allows it, "Change it now
// (confirm)"): never a dead end (R26; queue move 64).
//
// The hard rules, kept here and proved by the tests:
//   - Every refund and every credit is authorized by Jason (the Founder, on his own Founder login), any amount; Finance, staff,
//     code and agents only request; accepted or denied, recorded (0178's notes of 2026-12-03; moves 78, 79).
//   - No agent proposes or approves a change to its own role, reach or tier, or a plan in its own chain (0180's note of
//     2026-12-03 (3); move 78, G12). A plan approved at the right tier may change other agents' reach.
//   - Money has no Undo: a mistaken credit or payment is reversed by a cancelling entry (0178's note of 2026-12-03 (3)).
//   - A row marked human is never approved by an agent or the system, whatever its level.
// Nothing here moves money, spends, or calls an AI ($0, R29, R36).
declare(strict_types=1);

final class ApprovalMatrix
{
    /** Who approves, in words a person acts on: approver token => words. */
    public const WHO = [
        'founder' => 'Jason (the Founder), on his own Founder staff login',
        'checks' => 'the release\'s own checks (no person): it goes live the moment they pass',
        'self' => 'the role itself (its operational authority)',
        'pm' => 'the Project Manager (8)',
        'area' => 'the area\'s middle manager (Tier 3)',
        'executive' => 'its Tier 4 executive',
        'tier' => 'by its tier: the Project Manager (8) at Tiers 1–2, the area\'s middle manager at Tier 3, its executive at Tier 4, Jason at Tier 5',
        'tier2' => 'its department manager (Tier 2)',
        'tier3' => 'the lane\'s middle manager (Tier 3)',
        'tier4' => 'its Tier 4 executive, with the Prior Ruling Check',
        'cfo' => 'the CFO (4)', 'cio' => 'the CIO (6)', 'cto' => 'the CTO (5)', 'cmo' => 'the CMO (7)', 'ceo' => 'the CEO (2)', 'coo' => 'the COO (3)',
        'accounting-manager' => 'the Accounting Manager (10)',
        'design' => 'the named specialists (the UI/UX reviewer, 15, 12, the Editor, and the Release & QA Engineering Lead where named) and then the Project Manager (8); never Jason',
        'editor' => 'the Editor, with 15 and 12 and the Project Manager (8)',
        'staff' => 'a staff member, pressing it',
        'admin' => 'an admin, with a reason',
        'permission' => 'whoever holds the permission (granted per role)',
        'system' => 'the system, by its rule',
        'code0066' => 'the access and 0066 code check (blocking), with the Editor\'s confirmation',
        'nobody' => 'nobody: it is never overwritten',
        'jason-enters' => 'Jason enters it himself (agents have no path to a live key)',
        'never' => 'never autonomous: revenue covers it first, then Jason',
    ];
    /** The admin's Access actions that are a matrix row (Access::can reads it: a Founder-only row isn't an Executive's). */
    // config.env isn't here: it guards Settings' plain, non-secret values (EnvSettings::EDITABLE); the secrets have their own
    // Founder-only writer (EnvSettings::secrets(), 0167 §4, 0173 §3), which is the matrix's access.secrets (#399's look, 2026-12-03)
    public const ACCESS = ['config.permissions.edit' => 'rule.tree'];
    /** Roles by their V12 slugs (decisions/0180 §5's numbers) for the approver tokens that are one role. */
    /** The design review's roles, the same slugs as DesignGate::ROLES (the gate and the matrix agree; #189's fix, the CEO 2026-12-03). */
    public const DESIGN_ROLES = ['ux-prototyper', 'ui-ux-reviewer', 'cognitive-load', 'editorial-director', 'content-editor', 'privacy-guards', 'release-qa-lead', 'project-manager'];
    public const ROLE_OF = ['pm' => 'project-manager', 'cfo' => 'cfo', 'cio' => 'cio', 'cto' => 'cto', 'cmo' => 'cmo', 'ceo' => 'ceo', 'coo' => 'coo', 'accounting-manager' => 'accounting-manager'];
    /** Executive roles (Tier 4) and middle managers (Tier 3), by slug. */
    public const EXECUTIVES = ['ceo', 'coo', 'cfo', 'cto', 'cio', 'cmo'];
    public const MANAGERS = ['project-manager', 'customer-service-manager', 'accounting-manager', 'it-manager', 'editorial-director', 'marketing-director', 'sales-director', 'data-trust-lead'];
    /** Tier 4 owners by territory (frame 5). */
    public const TERRITORY_OWNER = ['money' => 'cfo', 'data' => 'cio', 'address' => 'cto', 'nations' => 'code0066', 'privacy' => 'cio', 'mission' => 'cmo', 'deadlock' => 'ceo'];

    /**
     * The rows. key => [section, kind, propose (tokens: anyone, staff, agent, role:<slug>, specialists, tier2, tier3, …),
     * approve (approver tokens, any one suffices unless 'all'), routes ('a', 'b', 'system'), checks, record, source, flags].
     * Flags: human (never an agent or the system), founder_only, no_undo (money), no_agent_self (the self-role rule),
     * closed (no one approves: it never happens).
     */
    public const ROWS = [
        // 1. Settings
        'setting.lane' => ['Settings', 'A setting inside a role\'s lane (workflows, queues, layouts, step order)', ['self', 'staff', 'agent'], ['self'], ['a', 'b'], 'R23 confirmation; Undo; the high-risk check if it touches a territory', 'History', '0180 §2; moves 64–65; R14', []],
        'setting.boundary' => ['Settings', 'An operational boundary adjustment (inside the rules)', ['tier3'], ['tier4'], ['a'], 'Prior Ruling Check', 'Ticket', '0180 §1 Tier 3–4, §2', []],
        'setting.release-permissions' => ['Settings', 'Release permissions (releases.publish, .schedule, .turn_off, .rollback)', ['staff'], ['founder'], ['b'], 'Access::can', 'History', '0145 "Who may publish" (2026-11-08)', ['human', 'founder_only']],
        'setting.fences' => ['Settings', 'Fences: stage ceilings, the reach fence, spend limits, standby/active switches', ['anyone'], ['founder'], ['a', 'b'], '', 'Team page; decision note', '0180 §7 "Fences", §2; 0180\'s note of 2026-12-03 (3)', ['human', 'founder_only', 'no_agent_self']],
        // 2. Content and words
        'content.copy' => ['Content and words', 'Copy, typos, the FAQ, formatting, labels', ['specialists', 'staff', 'agent'], ['self'], ['a', 'b'], 'Staging and the before-and-after check; R16', 'Daily digest, Undo', '0180 §1 Tier 1; 0179 rule 2', []],
        'content.persons-words' => ['Content and words', 'A person\'s own words (reviews, posts, a business\'s text)', [], ['nobody'], [], '', '', '0164; 0180 §7; R12', ['closed']],
        'content.mockup-words' => ['Content and words', 'Words on a page change\'s mockup (legibility, reading grade)', ['role:ux-prototyper'], ['editor'], ['a'], '0180 §8 fidelity', 'Ticket', '0180\'s note of 2026-12-03 "design before build"', []],
        'content.policy' => ['Content and words', 'Published Terms, Privacy, refund wording (policy)', ['anyone'], ['founder'], ['a'], 'ADR manager\'s check', 'Decision note', '0180 §2–§3; 0178\'s notes of 2026-12-02', ['human', 'founder_only']],
        // 3. Listings and data
        'data.enrichment' => ['Listings and data', 'Listing enrichment, regional guides, SEO, taxonomy', ['specialists', 'agent'], ['tier2'], ['a', 'b'], 'Staging, checks; 0164\'s rules; never a person\'s words', 'Digest', '0180 §1 Tier 2; R12', []],
        'data.fix' => ['Listings and data', 'Data fix (UPDATE or DELETE with data_reason)', ['staff', 'agent'], ['self+cio'], ['a', 'b'], 'Backed up first; Undo; checks; the CIO\'s Tier 4 review', 'Digest', '0179\'s note of 2026-12-02 ~13:45 (1); 0180 §4 territory 2; R11', []],
        'data.additive' => ['Listings and data', 'Additive table, column or index', ['specialists', 'agent'], ['tier2'], ['a'], 'Zip check (no drops)', 'Release record', '0180 §1 Tier 2, §4 territory 2', []],
        'data.reshape' => ['Listings and data', 'Drop, rename, truncate, reshape existing structures', ['tier3'], ['cio'], ['a'], '--drops only with Jason\'s OK (R3); Founder if irreversible and no ADR pre-authorizes it', 'Ticket', '0180 §3, §4 territory 2; R3', ['human']],
        'data.nations' => ['Listings and data', 'Nations\' land: landmarks, held names, heritage jobs', ['anyone'], ['code0066'], ['a'], 'Landmarks::visibleSql(); Editor-confirmed authorization line; never delete the data', 'Ticket', '0066; R33', []],
        // 4. Tickets and plans
        'ticket.new' => ['Tickets and plans', 'A new ticket', ['anyone'], ['tier'], ['a'], 'ADR manager\'s check first; no duplicates; R5 scope', 'Work queue', 'R3, R20; 0180 §5, §7; 0180\'s note of 2026-12-03 (7)', []],
        'ticket.plan' => ['Tickets and plans', 'A ticket\'s plan (Planning → Building)', ['role:project-manager', 'agent', 'staff'], ['tier'], ['a'], 'ADR manager\'s check; "Suggest a change" decided before Building', 'Ticket', 'R3a; 0180\'s notes of 2026-12-02 ~14:55 and 2026-12-03 (3), (9)', ['no_agent_self']],
        'ticket.design' => ['Tickets and plans', 'A page-changing ticket entering Building', ['role:ux-prototyper'], ['design'], ['a'], 'Mockup review recorded (DesignGate)', 'Ticket', '0180\'s note of 2026-12-03 "design before build"', ['no_agent_self']],
        'ticket.dispatch' => ['Tickets and plans', 'Assigning and dispatching tickets', ['system'], ['pm'], ['system'], 'Single owner; one claim per file (0161)', 'Work queue', '0179\'s note of 2026-12-02 ~13:10 order 4; 0180 §7', []],
        'ticket.help' => ['Tickets and plans', 'A session\'s help request (agent → session)', ['agent'], ['coo'], ['system'], 'Unanswered 1 hour escalates; money or over budget: the CFO (4)', 'Ticket', '0180\'s note of 2026-12-02 ~13:30', []],
        // 5. Releases
        'release.tier12' => ['Releases', 'Tier 1–2 release', ['staff', 'agent'], ['checks'], ['a'], 'Zip check; staging; the narrowed before-and-after check; access and 0066 check', 'Release record; digest', '0179 rule 2 and notes of 2026-11-28, 2026-12-03; R5', []],
        'release.territory' => ['Releases', 'A release touching a high-risk territory', ['staff', 'agent'], ['checks+tier4'], ['a'], 'The checks plus its Tier 4 owner\'s recorded review and Prior Ruling Check', 'Ticket', '0180 §3–§4; 0179\'s note of 2026-12-02 ~13:45 (2)', []],
        'release.urgent' => ['Releases', 'Urgent fix for a live harm', ['permission'], ['permission'], ['b'], 'Checked straight after', 'Release record', '0145 "Urgent fixes"', ['human']],
        'release.rollback' => ['Releases', 'Roll back', ['system', 'permission'], ['system', 'permission'], ['system', 'b'], '', 'Release record', '0180 §8; 0145', []],
        'release.low-risk-list' => ['Releases', 'Growing the low-risk list', ['anyone'], ['founder'], ['a'], '', '0179 note', '0179 "How it works"', ['human', 'founder_only']],
        // 6. Money
        'money.billing-fix' => ['Money', 'Billing code and workflow bug fixes (no rule change)', ['tier2', 'tier3', 'agent'], ['cfo'], ['a'], 'Prior Ruling Check; the CFO\'s Tier 4 review before live', 'Ticket', '0180 §1 Tier 2, §4, §4.1', []],
        'money.bookkeeper-calc' => ['Money', 'Bookkeeper calculation changes (read and report)', ['role:accounting-manager', 'role:finance'], ['accounting-manager'], ['a'], 'No money moves; nothing posted', 'Ticket', '0178\'s note of 2026-12-03 (4); queue move 71', []],
        'money.reconcile' => ['Money', 'Reconciling ledger entries, preparing invoices and refund records', ['role:accounting-manager', 'role:finance', 'staff'], ['tier2', 'tier3'], ['a', 'b'], 'No money moves', 'QuickBooks; History', '0180 §4.1', []],
        'money.billing-report' => ['Money', 'A customer\'s billing report', ['customer'], ['system', 'cfo'], ['system'], 'Order, payment, tracking, proof, duplicates, Terms', 'Ticket', '0178\'s note of 2026-12-02 ~14:20', []],
        'money.refund' => ['Money', 'A real refund (money sent)', ['staff', 'agent', 'system', 'role:finance'], ['founder'], ['a'], 'guardReal(); connector guard', 'Pulse case; QuickBooks', '0178 §1 and notes of 2026-12-02, 2026-12-03; 0180 §4.1; moves 78, 79', ['human', 'founder_only', 'no_undo']],
        'money.credit' => ['Money', 'A credit or credit memo', ['staff', 'agent', 'system', 'role:finance'], ['founder'], ['a'], 'Nothing credited until accepted; a cancelling entry reverses it', 'Pulse case', '0178\'s notes of 2026-11-24 and 2026-12-03; moves 78, 79', ['human', 'founder_only', 'no_undo']],
        'money.apply-credit' => ['Money', 'Applying an existing credit to an invoice', ['system'], ['staff'], ['b'], 'Never applied by itself', 'Order', '0178 §3 and note of 2026-12-03 (3)', ['human', 'no_undo']],
        'money.credit-terms' => ['Money', 'Credit terms (Net 15, Net 30)', ['staff'], ['founder'], ['a'], '', 'Client\'s account', '0178 §4', ['human', 'founder_only']],
        'money.cancel-order' => ['Money', 'Cancelling an order (until the vendor accepts the work order)', ['staff'], ['staff'], ['b'], 'Greyed after the vendor accepts', 'Order', '0178 §2', ['human']],
        'money.balance-override' => ['Money', '"Delivered, balance due" override', ['admin'], ['admin'], ['b'], 'Reason kept', 'History', '0178 §6', ['human']],
        'money.charge' => ['Money', 'A real charge, payout or transfer', ['staff'], ['cfo'], ['a'], 'guardReal(); staging refuses payments; 0180 §4\'s human check', 'QuickBooks', '0180 §4.1; 0178\'s note of 2026-12-03 (4); move 71; R29', ['human', 'no_undo']],
        'money.rule' => ['Money', 'A billing rule (price, charge, refund, payout, ledger rule)', ['anyone'], ['founder'], ['a'], '', 'Decision note', '0180 §4.1 last line', ['human', 'founder_only']],
        'money.price' => ['Money', 'A plan price change', ['cfo', 'role:sales-director'], ['founder'], ['a'], 'Members accept before it applies, 72 h notice', 'Decision note', '0108\'s and 0169\'s notes of 2026-12-02; 0178\'s ~14:45 note', ['human', 'founder_only']],
        'money.qb-post' => ['Money', 'QuickBooks posting from an order (payment, vendor bill)', ['system'], ['staff'], ['b'], 'Money never Undo; ↗ to QuickBooks', 'QuickBooks', '0178\'s note of 2026-11-23 (b), (c)', ['human', 'no_undo']],
        // 7. Rules, roles and the decision tree
        'rule.adr' => ['Rules, roles and the tree', 'Amending a settled ADR, or new policy', ['anyone'], ['founder'], ['a'], 'ADR manager\'s check (R20); a 4-part Decision Brief from the CEO', 'Decision note', '0180 §2–§3; R3, R20', ['human', 'founder_only']],
        'rule.implement' => ['Rules, roles and the tree', 'Implementing, enforcing or repairing what an ADR says', ['tier2', 'tier3', 'agent'], ['tier4'], ['a'], 'Prior Ruling Check', 'Ticket; digest line', '0180 §3', []],
        'rule.tree' => ['Rules, roles and the tree', 'Decision-tree rules, tier definitions, a role\'s permissions', ['anyone'], ['founder'], ['a', 'b'], 'Fingerprint', 'Decision note; History', '0180 §2 and notes of 2026-11-28, 2026-12-03 (2), (3); moves 62–65', ['human', 'founder_only', 'no_agent_self']],
        'rule.agent-level' => ['Rules, roles and the tree', 'An agent role\'s level and department within the approved rules list', ['system'], ['system'], ['system'], '', 'Team page', '0180 §2\'s note of 2026-11-28 20:15', ['no_agent_self']],
        'rule.roster' => ['Rules, roles and the tree', 'The roster (V12) and any new role', ['anyone'], ['founder'], ['a'], '', 'Decision note', '0180\'s note of 2026-12-03 (1), (6)', ['human', 'founder_only', 'no_agent_self']],
        'rule.checklist' => ['Rules, roles and the tree', 'Launch Checklist items', ['executive'], ['ceo'], ['a'], 'Each item measurable on live; a Tier 5 item stays Jason\'s', 'Checklist', '0181\'s note of 2026-12-03 (2)', []],
        'rule.check-fix' => ['Rules, roles and the tree', 'Fixing a misconfigured check (never money, security, private data or 0066)', ['tier3'], ['tier3'], ['a'], 'Never a check of money, security, private data or 0066', 'Ticket', '0180\'s note of 2026-11-28', []],
        'rule.deadlock' => ['Rules, roles and the tree', 'A deadlock', ['executive'], ['ceo', 'founder'], ['a'], 'Each side argued fresh; CEO first, then Tier 5', 'Decision Brief', '0180 §4 territory 7 and note of 2026-11-27', []],
        // 8. Access, accounts, outside services and spend
        'access.staff-accounts' => ['Access and spend', 'Staff accounts, sign-in, two-step, sessions', ['role:data-trust-lead'], ['cio'], ['a', 'b'], 'Access check', 'History', '0180 §4 territory 5 and note of 2026-12-03 (6)', ['no_agent_self']],
        'access.grant-role' => ['Access and spend', 'Granting a role to a staff member (within the approved roster)', ['tier3'], ['cio'], ['a', 'b'], 'Access::can; executive or owner level, or a new role: the Founder', 'role_log', '0180\'s note of 2026-12-03 (6); 0145', ['human', 'no_agent_self']],
        'access.grant-executive' => ['Access and spend', 'Granting executive or owner level, or a new role', ['tier3'], ['founder'], ['a', 'b'], '', 'role_log', '0180\'s note of 2026-12-03 (6)', ['human', 'founder_only', 'no_agent_self']],
        'access.secrets' => ['Access and spend', '.env secrets and outside-service keys', ['role:release-qa-lead'], ['jason-enters'], [], '', '', 'R35; 0180 §4.1', ['human', 'founder_only']],
        'access.service' => ['Access and spend', 'A new outside service or connector', ['anyone'], ['cto+'], ['a'], 'R36; 0164 (nothing private to free tiers); plus the CFO if paid, the Data & Trust Lead if private data goes to it', '0163\'s register', '0163; R36; 0180\'s note of 2026-12-03 (5)', []],
        'access.spend' => ['Access and spend', 'External spend above $0', ['anyone'], ['never'], ['a'], 'R36: revenue covers it first', '', '0180 §4.1, §7; R36', ['human', 'founder_only']],
        'access.budget' => ['Access and spend', 'A project\'s budget (from its cost projection)', ['role:accounting-manager'], ['cfo'], ['a'], 'Within the envelope Jason set', 'Ticket', '0180\'s note of 2026-11-27', []],
    ];

    /** One row, or null. */
    public static function row(string $key): ?array
    {
        $r = self::ROWS[$key] ?? null; if (!$r) return null;
        [$sec, $kind, $prop, $appr, $routes, $checks, $rec, $src, $flags] = $r;
        return ['key' => $key, 'section' => $sec, 'kind' => $kind, 'propose' => $prop, 'approve' => $appr, 'routes' => $routes, 'checks' => $checks, 'record' => $rec, 'source' => $src, 'flags' => $flags];
    }

    public static function has(string $key, string $flag): bool { $r = self::row($key); return $r !== null && in_array($flag, $r['flags'], true); }

    /** Money never has Undo (0178's note of 2026-12-03 (3)): a mistaken credit or payment is reversed by a cancelling entry. */
    public static function undoable(string $key): bool { $r = self::row($key); return $r !== null && !in_array('no_undo', $r['flags'], true) && !str_starts_with($key, 'money.'); }

    /** Who approves a row, in words ($ctx: tier, territory). */
    public static function approver(string $key, array $ctx = []): string
    {
        $r = self::row($key); if (!$r) return 'nobody yet: it isn\'t in the approval matrix';
        $w = [];
        foreach ($r['approve'] as $a) {
            if ($a === 'tier') { $t = (int) ($ctx['tier'] ?? 0); $w[] = $t >= 5 ? self::WHO['founder'] : ($t === 4 ? self::WHO['executive'] . (isset($ctx['territory']) ? ' (' . self::territoryOwner((string) $ctx['territory']) . ')' : '') : ($t === 3 ? self::WHO['area'] : ($t > 0 ? self::WHO['pm'] : self::WHO['tier']))); }
            elseif ($a === 'self+cio') $w[] = 'the team member, plus the CIO (6)\'s Tier 4 review';
            elseif ($a === 'checks+tier4') $w[] = 'the checks, plus ' . (isset($ctx['territory']) ? self::territoryOwner((string) $ctx['territory']) : self::WHO['tier4']) . '\'s recorded review and Prior Ruling Check';
            elseif ($a === 'cto+') $w[] = 'the CTO (5); plus the CFO (4) if it\'s paid; plus the Data & Trust Governance Lead if private data goes to it';
            else $w[] = self::WHO[$a] ?? $a;
        }
        return implode(' or ', $w);
    }

    /** The Tier 4 owner of a territory, in words. */
    public static function territoryOwner(string $t): string { $o = self::TERRITORY_OWNER[$t] ?? ''; return $o === '' ? self::WHO['tier4'] : (self::WHO[$o] ?? $o); }

    /**
     * Normalize an actor: ['kind' => founder|person|agent|system, 'role' => slug, 'level' => staff..executive, 'dept' => …,
     * 'chain' => [slugs it reports through], 'session' => …]. The Founder is a person on his own Founder login, never inferred.
     */
    public static function actor(array $a): array
    {
        $k = (string) ($a['kind'] ?? 'person'); if (!in_array($k, ['founder', 'person', 'agent', 'system'], true)) $k = 'person';
        return ['kind' => $k, 'role' => (string) ($a['role'] ?? ''), 'level' => (string) ($a['level'] ?? ''), 'dept' => (string) ($a['dept'] ?? ''), 'chain' => array_values(array_map('strval', (array) ($a['chain'] ?? []))), 'finance' => !empty($a['finance'])];
    }

    /** Does the change touch this actor's own role, reach or tier, or its chain? ($ctx['touches']: role slugs the change names.) */
    public static function touchesSelf(array $actor, array $ctx): bool
    {
        $t = array_map('strval', (array) ($ctx['touches'] ?? [])); if (!$t) return false;
        $mine = array_filter(array_merge([$actor['role']], $actor['chain']));
        return (bool) array_intersect($t, $mine);
    }

    /** Is this actor one the approver token names? */
    private static function fits(string $tok, array $a, array $ctx): bool
    {
        $role = $a['role']; $isExec = in_array($role, self::EXECUTIVES, true) || $a['level'] === 'executive'; $isMgr = in_array($role, self::MANAGERS, true) || $a['level'] === 'manager' || $a['level'] === 'director';
        switch ($tok) {
            case 'founder': return $a['kind'] === 'founder';
            case 'checks': case 'system': return $a['kind'] === 'system';
            case 'self': return $a['kind'] !== 'system' && ($a['kind'] === 'founder' || (string) ($ctx['lane_role'] ?? '') === '' || (string) ($ctx['lane_role'] ?? '') === $role || $isExec);
            case 'staff': return in_array($a['kind'], ['person', 'founder'], true);
            case 'admin': return in_array($a['kind'], ['person', 'founder'], true) && in_array($a['level'], ['manager', 'director', 'executive', 'founder'], true) || $a['kind'] === 'founder';
            case 'permission': return in_array($a['kind'], ['person', 'founder'], true) && !empty($ctx['has_permission']);
            case 'pm': return $role === 'project-manager' || $a['kind'] === 'founder';
            case 'area': case 'tier3': return $isMgr || $isExec || $a['kind'] === 'founder';
            case 'tier2': return $a['kind'] !== 'system' && ($a['level'] !== '' || $role !== '' || $a['kind'] === 'founder');
            case 'executive': case 'tier4':
                if (isset($ctx['territory'])) { $o = self::TERRITORY_OWNER[(string) $ctx['territory']] ?? ''; if ($o !== '' && $o !== 'code0066') return $role === $o || $a['kind'] === 'founder'; }
                return $isExec || $a['kind'] === 'founder';
            case 'tier': $t = (int) ($ctx['tier'] ?? 2);
                if ($t >= 5) return $a['kind'] === 'founder';
                if ($t === 4) return self::fits('tier4', $a, $ctx);
                if ($t === 3) return self::fits('area', $a, $ctx);
                return self::fits('pm', $a, $ctx);
            case 'design': return $role === 'project-manager';   // the PM's approval after the specialists (DesignGate keeps the specialists' reviews)
            case 'editor': return in_array($role, ['content-editor', 'editorial-director', 'project-manager'], true);
            case 'self+cio': return $role === 'cio' || $a['kind'] === 'founder';   // the team member acts; the CIO's Tier 4 review approves
            case 'checks+tier4': return $a['kind'] === 'system' && !empty($ctx['tier4_recorded']);
            case 'cto+': return $role === 'cto' && (empty($ctx['paid']) || !empty($ctx['cfo_ok'])) && (empty($ctx['private_data']) || !empty($ctx['data_trust_ok'])) || $a['kind'] === 'founder';
            case 'code0066': return $a['kind'] === 'system' && !empty($ctx['check_0066']) && !empty($ctx['editor_ok']);
            case 'nobody': case 'never': case 'jason-enters': return false;
            default: return isset(self::ROLE_OF[$tok]) && ($role === self::ROLE_OF[$tok] || $a['kind'] === 'founder');
        }
    }

    /** May this actor propose (or, for a refund or credit, request) a change of this row? [ok, why]. */
    public static function canPropose(string $key, array $actor, array $ctx = []): array
    {
        $r = self::row($key); $a = self::actor($actor);
        if (!$r) return [false, 'This kind of change isn\'t in the approval matrix yet: open a ticket for it, and the Project Manager routes it (the matrix changes only by an approved plan at Tier 5)'];
        if (in_array('closed', $r['flags'], true)) return [false, $r['kind'] . ': ' . self::WHO['nobody'] . ' (' . $r['source'] . ')'];
        if ($a['kind'] === 'agent' && in_array('no_agent_self', $r['flags'], true) && self::touchesSelf($a, $ctx)) return [false, self::selfWords($r, $ctx)];
        if ($a['kind'] === 'founder') return [true, ''];
        foreach ($r['propose'] as $p) {
            if ($p === 'anyone' || ($p === 'staff' && $a['kind'] === 'person') || ($p === 'agent' && $a['kind'] === 'agent') || ($p === 'system' && $a['kind'] === 'system')) return [true, ''];
            if ($p === 'self' && $a['kind'] !== 'system') return [true, ''];
            if (in_array($p, ['specialists', 'tier2'], true) && $a['kind'] !== 'system') return [true, ''];
            if (in_array($p, ['tier3', 'executive', 'admin', 'permission', 'cfo'], true) && $a['kind'] !== 'system' && self::fits($p === 'executive' ? 'tier4' : ($p === 'cfo' ? 'cfo' : ($p === 'admin' ? 'admin' : ($p === 'permission' ? 'permission' : 'tier3'))), $a, $ctx)) return [true, ''];
            if (str_starts_with($p, 'role:') && ($a['role'] === substr($p, 5) || ($p === 'role:finance' && $a['finance']))) return [true, ''];
        }
        return [false, 'You can\'t propose this here: ' . $r['kind'] . ' is proposed by ' . implode(', ', array_map(fn ($p) => str_starts_with($p, 'role:') ? 'the ' . substr($p, 5) . ' role' : $p, $r['propose'])) . '. ' . self::forward($r, $ctx)];
    }

    /** May this actor approve a change of this row? [ok, why]: a refusal names who can and the ways forward. */
    public static function can(string $key, array $actor, array $ctx = []): array
    {
        $r = self::row($key); $a = self::actor($actor);
        if (!$r) return [false, 'This kind of change isn\'t in the approval matrix yet: open a ticket for it, and the Project Manager routes it (the matrix changes only by an approved plan at Tier 5)'];
        if (in_array('closed', $r['flags'], true)) return [false, $r['kind'] . ': ' . self::WHO['nobody'] . ' (' . $r['source'] . ')'];
        if ($a['kind'] === 'agent' && (in_array('no_agent_self', $r['flags'], true) || $key === 'ticket.plan') && self::touchesSelf($a, $ctx)) return [false, self::selfWords($r, $ctx)];
        if (in_array('human', $r['flags'], true) && in_array($a['kind'], ['agent', 'system'], true)) return [false, $r['kind'] . ' is approved by a real person, never an agent or the system: ' . self::approver($key, $ctx) . '. ' . self::forward($r, $ctx)];
        if (in_array('founder_only', $r['flags'], true) && $a['kind'] !== 'founder') return [false, 'Only Jason (the Founder) ' . (str_starts_with($key, 'money.') ? 'authorizes it, any amount, signed in on his own Founder staff login; Finance, staff and agents only request it, and he accepts or denies it, recorded' : 'approves it, on his own Founder staff login') . ' (' . $r['kind'] . '). ' . self::forward($r, $ctx + ['founder_only' => true])];
        foreach ($r['approve'] as $tok) if (self::fits($tok, $a, $ctx)) return [true, ''];
        return [false, 'Who can approve: ' . self::approver($key, $ctx) . '. ' . self::forward($r, $ctx)];
    }

    /** The ways forward for a refusal (R26; move 64): a plan on a ticket, and a direct change where the row allows one. */
    public static function forward(array $r, array $ctx = []): string
    {
        $w = [];
        $fo = !empty($ctx['founder_only']);   // only Jason may: the ticket goes to his Needs Founder through the PM; no direct change offered
        if (in_array('a', $r['routes'], true) || $fo) $w[] = $fo ? 'Open a ticket for this change (the Project Manager routes it to Jason\'s Needs Founder; his approval of its plan carries it through)' : 'Open a ticket for this change (its plan, approved by ' . self::approver($r['key'], $ctx) . ', carries it through)';
        if (in_array('b', $r['routes'], true) && !$fo) $w[] = 'Change it now (confirm), if your role allows it';
        if (str_starts_with($r['key'], 'money.refund') || $r['key'] === 'money.credit') $w = ['Request it: it waits in Pulse for Jason\'s Approve or Decline'];
        if (!$w) $w[] = 'Ask the Project Manager on its ticket (the Work queue)';
        return 'Ways forward: ' . implode('; or ', $w) . '.';
    }

    private static function selfWords(array $r, array $ctx): string
    {
        return 'No agent proposes or approves a change to its own role, reach or tier, or a plan in its own chain (0180\'s note of 2026-12-03 (3)): ' . $r['kind'] . ' goes to ' . self::approver($r['key'], $ctx) . ', another role than yours. ' . self::forward($r, $ctx);
    }

    /** The matrix as rows for the page and the tests: [key, section, kind, propose, approver words, routes, checks, record, source]. */
    public static function table(): array
    {
        $out = []; foreach (array_keys(self::ROWS) as $k) { $r = self::row($k); $out[] = ['key' => $k, 'section' => $r['section'], 'kind' => $r['kind'], 'approve' => self::approver($k), 'routes' => $r['routes'], 'source' => $r['source'], 'flags' => $r['flags']]; }
        return $out;
    }

    /** A signed-in staff member as an actor (the admin's Access): the Founder only on his own Founder login (Access::isFounder). */
    public static function staffActor(): array
    {
        require_once __DIR__ . '/../admin/Access.php';
        if (Access::isFounder()) return ['kind' => 'founder'];
        $s = Access::staff(); if ($s === null) return ['kind' => 'person', 'level' => ''];
        [$lv, $dep] = Access::who();
        return ['kind' => 'person', 'level' => (string) $lv, 'dept' => (string) $dep, 'role' => (string) ($s['role'] ?? ''), 'finance' => $dep === 'fin'];
    }

    /** A Team role as an actor (TeamRoster's row): an agent, its chain from reports_to. */
    public static function agentActor(PDO $pdo, array $roster): array
    {
        $chain = []; $seen = [];
        try { require_once __DIR__ . '/TeamRoster.php'; $r = $roster; while ($r && ($up = (string) ($r['reports_to'] ?? '')) !== '' && !isset($seen[$up])) { $seen[$up] = true; $chain[] = $up; $r = TeamRoster::bySlug($pdo, $up); } } catch (Throwable $x) {}
        $lv = (string) ($roster['kind'] ?? ''); $lv = $lv === 'executive' ? 'executive' : ($lv === 'manager' ? 'manager' : 'staff');
        return ['kind' => 'agent', 'role' => (string) ($roster['slug'] ?? ''), 'level' => $lv, 'chain' => $chain];
    }
}
