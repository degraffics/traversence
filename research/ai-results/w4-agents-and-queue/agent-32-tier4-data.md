**Row 32 matches its `TeamRunner` entry exactly, so no new Founder press is needed.** The entry and the row agree on:
- the words and role `cio`
- `team.tier4-data`, Executive, no department
- proposes at all four ceilings
- $0, and not in `STEP_AI` (code only)

**Works words are set by a person's ✎ Edit, not a migration.** A roster `UPDATE` would put this release in the data territory. A role's words are also a person's entry, kept with History. The words and the step to set them are in `release.json`.

## 1. `app/lib/TeamRunner.php` (the only changed file)

```php
<?php
// app/lib/TeamRunner.php — the Team's agent runner (decisions/0179's Piece 2, release P2-3; handoffs/piece2-team.md §5, approved
// by Jason 2026-11-25). A scheduled job (team_tick) that, on staging only, takes one ticket, does one step for one active role,
// logs it, and stops. What it does reaches live only when staging is published, inside the approved batch (Jason's Q1 A: the
// Work queue's tables are records).
//
// The rules it keeps (each from the design and the session manager's rulings):
//   - Staging only: Staging::here() or it does nothing and logs nothing (on live the job is QUIET, so its silence isn't late).
//   - Off until switched on: the switch team_runner (System Configuration → Switches, on staging).
//   - One run at a time (GET_LOCK), one step a run, a ticket at most once an hour.
//   - Never a ticket a person has (owner a person's name): only unowned ones, or ones a Team role has ("system · <role>").
//   - Never a Founder ruling (Tier 5, decisions/0180 §1): on a Resolution ticket it may only propose the brief's words; only
//     the Founder answers.
//   - Its permissions only through Access::canAs, for the role's level and department (TeamRoster::can); never test accounts.
//   - Internal first and free: every step here reads our own records and writes through the owning library. No step calls an
//     outside service or paid AI (Jason's Q4 B), so none asks StagingGate::hold() or AiClient::allow(); a paid step, if ever
//     added, holds alone at the cap and raises one brief per ticket (Jason, 2026-11-25; piece2-team.md §5.1).
//   - A person's words are never overwritten: where a step would write words a person may have written, it proposes them,
//     and a person's Accept applies them as an Edit with History.
//   - Every run has Undo (an action rolled back as if never done), or says why it can't; a second Undo is refused.
//   - Each run notes what it touched (touches), for piece 3's before-and-after check.
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ControlLog.php';
require_once __DIR__ . '/GaugeTasks.php';
require_once __DIR__ . '/TeamRoster.php';

final class TeamRunner
{
    public const SWITCH = 'team_runner';
    /** A ticket is worked at most once in this many minutes (piece2-team.md §5: "no run on it in the last hour"). */
    public const GAP_MINUTES = 60;
    /** Each step: [the role's slug, what it's called, the Access action it needs, that action's default rule]. */
    public const STEPS = [
        'gate' => ['project-manager', 'Moves a Work ticket from Planning to Building once its gate passes', 'team.gate', ['min' => 'manager', 'depts' => ['ops']]],
        'handoff' => ['system-architect', 'Writes a Building ticket\'s build brief and hands it to the session manager', 'team.handoff', ['min' => 'staff', 'depts' => ['eng']]],
        'brief' => ['translator', 'Proposes a Resolution brief\'s plain words from its ticket and its decisions', 'team.brief', ['min' => 'staff', 'depts' => ['ops']]],
        'audit' => ['ops-reconciliation', 'Runs the daily health and drift audit: a finding is looked at twice before it opens a ticket', 'team.audit', ['min' => 'manager', 'depts' => ['ops']]],
        // the 42 agents' steps, in the four waves' order (handoffs/team-agents-rules.md; Jason's ruling B, decisions/0180 §2: one approval for the
        // listed rule changes). An entry here is a rule only: a step works once its agent's release adds its code and names it in BUILT.
        'sequence' => ['project-manager', 'Proposes a Work ticket\'s priority from what it depends on: its goal, or the tickets waiting on it. Never over a priority a person set', 'team.sequence', ['min' => 'manager', 'depts' => ['ops']]],
        'stall' => ['project-manager', 'Finds a Priority 1 or 2 Work ticket idle 3 days at its stage and opens one "Unstick" ticket in its lane; if that sits 3 days too, asks a session once', 'team.stall', ['min' => 'manager', 'depts' => ['ops']]],
        'release-watch' => ['staging-release', 'Proposes the next step for a release that stopped on staging (a failed check, a look that didn\'t finish): send again, withdraw, or Roll back by the rules', 'team.release-watch', ['min' => 'staff', 'depts' => []]],
        'policy' => ['ops-policy', 'Proposes the operating procedure and time limit that apply to a ticket, from the routing policy', 'team.policy', ['min' => 'staff', 'depts' => []]],
        'triage' => ['it-manager', 'Proposes a triage for a Work ticket in the IT Manager\'s lane: its tier, the checks its specialists record, and where any reasoning goes', 'team.triage', ['min' => 'manager', 'depts' => ['eng']]],
        'tier4-ops' => ['coo', 'Proposes the Tier 4 review of a change in the Project Manager\'s and Customer Service Manager\'s lanes, with the Prior Ruling Check', 'team.tier4-ops', ['min' => 'executive', 'depts' => []]],
        'schema' => ['schema-guards', 'Proposes a migration\'s tier from what it does: only adds (Tier 2), or updates, deletes, drops, renames, truncates or alters a column (a high-risk territory)', 'team.schema', ['min' => 'staff', 'depts' => []]],
        'privacy' => ['privacy-guards', 'Proposes the privacy and 0066 check for a ticket: held names, and every surface that could expose them', 'team.privacy', ['min' => 'staff', 'depts' => []]],
        'editorial' => ['editorial-director', 'Proposes an Editorial lane ticket\'s checks as steps: the FAQ, the words, 390px, one clear next action, a territory\'s Tier 4, held names, a person\'s words', 'team.editorial', ['min' => 'manager', 'depts' => []]],
        'content' => ['content-editor', 'Proposes an editorial Work ticket\'s goal, scope and Done when from its kind (FAQ, words, guide, listing); a person accepts', 'team.content', ['min' => 'staff', 'depts' => []]],
        'simplicity' => ['cognitive-load', 'Proposes trimming a ticket\'s scope or a screen that grows heavy: one screen, one clear next action', 'team.simplicity', ['min' => 'staff', 'depts' => []]],
        'flow' => ['ux-prototyper', 'Proposes the wireframe or flow a ticket needs, in the brand\'s tokens, as a step for a person', 'team.flow', ['min' => 'staff', 'depts' => []]],
        'triage-service' => ['customer-service-manager', 'Proposes a triage for a ticket in the Customer Service lane (members and businesses), and routes an advocate\'s experience ticket for its screens', 'team.triage-service', ['min' => 'manager', 'depts' => []]],
        'support' => ['member-support', 'Proposes the answer or standing notice for a member or business report, and names the friction it shows', 'team.support', ['min' => 'staff', 'depts' => []]],
        'order-check' => ['orders', 'Proposes an order\'s checks (proof, work order, fulfilment). Reading only: it never moves money', 'team.order-check', ['min' => 'staff', 'depts' => []]],
        'tier4-eng' => ['cto', 'Proposes the Tier 4 review of a data, address or privacy change in the IT Manager\'s lane, with the Prior Ruling Check', 'team.tier4-eng', ['min' => 'executive', 'depts' => []]],
        'tier4-data' => ['cio', 'Proposes the Tier 4 review of a data mutation or privacy change, with the CTO, with the Prior Ruling Check', 'team.tier4-data', ['min' => 'executive', 'depts' => []]],
        'tier4-mission' => ['cmo', 'Proposes the Tier 4 review of a marketing, editorial or sales change against the mission, with the Prior Ruling Check', 'team.tier4-mission', ['min' => 'executive', 'depts' => []]],
        'tier4-money' => ['cfo', 'Proposes the Tier 4 review of every edit that touches money (0180 §4.1), with the Prior Ruling Check. It never moves money', 'team.tier4-money', ['min' => 'executive', 'depts' => []]],
        'triage-accounting' => ['accounting-manager', 'Proposes a triage for a ticket in the Accounting lane; prepares a refund record only (a refund runs with Jason\'s OK, 0178)', 'team.triage-accounting', ['min' => 'manager', 'depts' => []]],
        'billing-check' => ['finance', 'Proposes the tax, sandbox-isolation and billing-accuracy checks for a ticket. Reading only: it never moves money', 'team.billing-check', ['min' => 'staff', 'depts' => []]],
        'triage-marketing' => ['marketing-director', 'Proposes a triage for a ticket in the Marketing lane (brand, campaigns, SEO, taxonomy, funnels)', 'team.triage-marketing', ['min' => 'manager', 'depts' => []]],
        'triage-sales' => ['sales-director', 'Proposes a triage for a ticket in the Sales lane (leads, onboarding, partnerships, retention)', 'team.triage-sales', ['min' => 'manager', 'depts' => []]],
        'brand' => ['brand-strategists', 'Proposes a brand or campaign ticket\'s checks, within the zero-commission commitment', 'team.brand', ['min' => 'staff', 'depts' => []]],
        'seo' => ['seo-analysts', 'Proposes an SEO, taxonomy or funnel ticket\'s checks, from privacy-safe counts only', 'team.seo', ['min' => 'staff', 'depts' => []]],
        'onboarding' => ['growth', 'Proposes the next step for a business claim, lead or partner onboarding', 'team.onboarding', ['min' => 'staff', 'depts' => []]],
        'retention' => ['partnerships', 'Proposes the next step for a partner or a retention case', 'team.retention', ['min' => 'staff', 'depts' => []]],
    ];
    /**
     * The ceiling (Jason, 2026-11-25: "limit agents and build to only the initial work que stage until I fully vet the builds";
     * decisions/0179's note on how the Team's capacity grows): the furthest stage agents work in. key => [name, what agents do].
     */
    public const CEILINGS = [
        'planning' => ['Planning', 'Agents only propose: the Project Manager says a ticket is ready for Building, the Translator suggests a brief\'s words, the audit opens tickets. A person accepts or dismisses each.'],
        // Jason, 2026-11-25 (through the session manager): the Project Manager acts at Building and takes audit-raised tickets
        // itself; at Implementation the brief goes straight to a build session; at Confirmation, Tier 1 and 2 publish alone (decisions/0180 §1)
        'building' => ['Building', 'The Project Manager moves a ticket to Building once its gate passes, and takes the tickets the audit raised itself; a ticket a person entered still waits for Give it to the Team. The System Architect writes build briefs for the session manager.'],
        'implementation' => ['Implementation', 'As Building, and the System Architect\'s build brief goes straight to a build session, through the report (build-requests.json).'],
        'confirmation' => ['Confirmation and safe publish', 'Agents act as at Implementation, and a release that touches no high-risk territory publishes by itself once staging\'s checks and the advocates pass it (Tier 1 and Tier 2, rule 2); one that touches a territory comes to the Founder as a Decision Brief.'],
    ];
    /**
     * How far Implementation reaches (P3-6, the fence; decisions/0179's note "agents work on the backend first", Jason,
     * 2026-11-26: "get the agents active … without them pushing live file, except for the backend"; "Admin does count for
     * backend"). key => [name, what it means]. Ships "backend"; only the Founder changes it (setReach).
     */
    public const REACH = [
        'backend' => ['Backend only', 'A brief whose change stays in the backend (the admin, the site\'s internal code, the workers) goes to a build session; one that reaches a page a visitor, member or business sees stops at its brief and waits for you.'],
        'everywhere' => ['Everywhere', 'Briefs go to a build session wherever their change reaches.'],
    ];
    /** What each step does at each ceiling: act, propose, or off. */
    public const STEP_AT = [
        'gate' => ['planning' => 'propose', 'building' => 'act', 'implementation' => 'act', 'confirmation' => 'act'],
        'handoff' => ['planning' => 'off', 'building' => 'act', 'implementation' => 'act', 'confirmation' => 'act'],
        'brief' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'audit' => ['planning' => 'act', 'building' => 'act', 'implementation' => 'act', 'confirmation' => 'act'],
        'sequence' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'stall' => ['planning' => 'propose', 'building' => 'act', 'implementation' => 'act', 'confirmation' => 'act'],
        'release-watch' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'policy' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'triage' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'tier4-ops' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'schema' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'privacy' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'editorial' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'content' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'simplicity' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'flow' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'triage-service' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'support' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'order-check' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'tier4-eng' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'tier4-data' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'tier4-mission' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'tier4-money' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'triage-accounting' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'billing-check' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'triage-marketing' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'triage-sales' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'brand' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'seo' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'onboarding' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
        'retention' => ['planning' => 'propose', 'building' => 'propose', 'implementation' => 'propose', 'confirmation' => 'propose'],
    ];
    /**
     * The high-risk territories (decisions/0180 §4, which kept 0179's note: "detected by what a change or finding touches"), each
     * from the code: its libraries, tables, page paths, jobs and services. Words are only a secondary flag (TIER5_WORDS). Until
     * R3 brings the Tier 4 review (0180's rollout), a change that touches one waits for a Founder ruling (Tier 5), as before.
     */
    public const TERRITORIES = [
        'money' => ['libs' => ['QuickBooksPay', 'Billing', 'Orders', 'ClientOrders', 'Wallet', 'MarketPay', 'AccountDomains'],
            'tables' => ['orders', 'order_lines', 'order_ledger', 'order_events', 'order_refund_requests', 'order_payment_cancels', 'subscriptions', 'subscription_charges', 'wallet_cards', 'account_domains', 'domain_cart', 'market_orders', 'market_pay_events'],
            'paths' => ['/order.php', '/user/orders.php', '/market/cart.php', '/market/order.php', '/qr/cart.php', '/shop/domains.php', '/user/domains/', '/business/pay-connect.php', '/api/market-pay.php', '/api/market-webhook.php', '/api/qb-webhook.php', '/api/client-order.php', '/api/domains.php', '/api/admin/client-order.php', '/admin/order.php', '/admin/client-order.php', '/admin/quickbooks.php', '/admin/backoffice/orders', '/admin/backoffice/production'],
            'jobs' => ['billing_tick', 'pay_wait_tick', 'qb_orders_tick', 'got_it_tick', 'market_tick'], 'services' => ['quickbooks', 'stripe', 'square']],
        // a migration is high-risk (data) by what it does, not by being one (Jason, 2026-11-25, through the session manager: CREATE
        // TABLE IF NOT EXISTS or a guarded ADD COLUMN/INDEX alone is 0179's safe additive; UPDATE, DELETE, DROP, MODIFY or
        // RENAME stays high-risk (0180 §4, item 2); TRUNCATE deletes and CHANGE renames or modifies a column). ReleaseKind::writes() reads them.
        'data' => ['libs' => ['DataMove', 'DbUpdates', 'StagingPublish'], 'tables' => ['db_updates_log'], 'paths' => ['/admin/config/dbupdates'], 'jobs' => [], 'services' => [],
            'sql' => ['UPDATE', 'DELETE', 'DROP', 'MODIFY', 'RENAME', 'TRUNCATE', 'CHANGE']],
        'address' => ['libs' => [], 'tables' => ['short_codes', 'business_domains'], 'paths' => ['/.htaccess', '/admin/router.php', 'trvgo/index.php', 'trvgo/.htaccess', 'site-audit/pages.md'], 'jobs' => ['domains_tick'], 'services' => ['cloudflare', 'namecom', 'fly']],
        // HeldNames and its read (P3-5, the session manager, 2026-11-26: 0066's own area, a data entry only)
        'nations' => ['libs' => ['Landmarks', 'Nations', 'HeldNames'], 'tables' => ['landmarks', 'nations', 'nation_decision_log'], 'paths' => ['/place/landmark.php', '/admin/landmarks.php', '/admin/nations.php', '/api/crawl/landmarks.php', '/api/held-hashes.php'], 'jobs' => ['landmark_photos_tick', 'heritage_tick'], 'services' => []],
        'privacy' => ['libs' => ['Auth', 'StaffLogin', 'TestAccounts', 'People', 'StepUpAuth', 'AccountDeletion'], 'tables' => ['users', 'staff_accounts', 'email_confirmations', 'people_connections', 'contact_cards', 'messages', 'user_otp_challenges', 'two_step_devices', 'test_records'],
            'paths' => ['/api/auth/', '/user/accounts.php', '/user/delete-account.php', '/user/api/delete-account.php', '/user/api/profile.php', '/user/api/people.php', '/admin/people.php', '/admin/api/people.php', '/admin/config/testaccounts', '/privacy.php', 'app/storage/'], 'jobs' => ['guest_tick'], 'services' => []],
    ];

    /**
     * What one step may cost (Piece 3, P3-4: "a spending limit per agent"). No step calls paid AI or an outside service
     * (Q4 B), so each is $0; a step that ever costs more than its role's limit this month is refused (spendLimit).
     */
    public const STEP_COST_MICROS = ['gate' => 0, 'handoff' => 0, 'brief' => 0, 'audit' => 0,
        'sequence' => 0, 'stall' => 0, 'release-watch' => 0, 'policy' => 0, 'triage' => 0, 'tier4-ops' => 0, 'schema' => 0, 'privacy' => 0, 'editorial' => 0, 'content' => 0, 'simplicity' => 0, 'flow' => 0, 'triage-service' => 0, 'support' => 0, 'order-check' => 0, 'tier4-eng' => 0, 'tier4-data' => 0, 'tier4-mission' => 0, 'tier4-money' => 0, 'triage-accounting' => 0, 'billing-check' => 0, 'triage-marketing' => 0, 'triage-sales' => 0, 'brand' => 0, 'seo' => 0, 'onboarding' => 0, 'retention' => 0];

    /**
     * How each step reaches reasoning, in order (decisions/0180's note to §6: code and templates ($0) wherever they settle it,
     * then the agents' API for a focused call, then a session). A step not listed is code only.
     */
    public const STEP_AI = [
        'gate' => ['code'],
        'sequence' => ['code'],
        'stall' => ['code', 'api', 'session'],
    ];
    /** The agents' paid API (0180's correction "Separate each": its own counter first). Off: turning it on is its own rule change and approval. */
    public const AGENTS_API_LIVE = false;
    /** A Work ticket at Priority 1 or 2 idle this many days at its stage is stalled (the Project Manager's stall step). */
    public const STALL_DAYS = 3;

    /**
     * The steps whose code is live. Not a rule (it is not in ruleData): each agent's release adds its step here with its code,
     * and the fingerprint stays. A step in STEPS and not here does nothing and reads "coming with its release".
     * tier4-data: agent 32, the Chief Information Officer (6).
     */
    public const BUILT = ['gate', 'handoff', 'brief', 'audit', 'tier4-data'];
    public static function built(string $step): bool { return in_array($step, self::BUILT, true); }

    /** A role's monthly limit in micro-dollars (team_settings "spend:<slug>"; $0 unless the Founder sets one). */
    public static function spendLimit(PDO $pdo, string $slug): int { $v = self::setting($pdo, 'spend:' . $slug); return $v !== null && is_numeric($v['v']) ? max(0, (int) $v['v']) : 0; }

    /** What a role's runs cost this month (team_runs.cost_micros). */
    public static function spentTh