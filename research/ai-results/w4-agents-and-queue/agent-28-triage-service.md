**Row 28 holds exactly, so no new Founder press is needed.** This release changes nothing in `ruleData()`:

- `team.triage-service` keeps Manager with no department.
- It proposes at every ceiling.
- It costs $0 and is not in `STEP_AI`, so it is code only.
- `AGENTS_API_LIVE` stays false.

The step's code is added and `triage-service` joins `BUILT`, nothing else.

**Before the step can run:** the Customer Service Manager has no Permissions level yet. Only the Founder can give one, on /admin/config/permissions. Until then its runs are logged as `refused`.

## 1. Changed files

### `app/lib/TeamRunner.php` (the rules release's file and agent 28's step)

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
        'triage-service' => ['planning' => 'propose', 'building'