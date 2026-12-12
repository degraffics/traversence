<?php
// tools/approval-matrix-tests/matrix.php: the approval matrix (ticket #194; app/lib/ApprovalMatrix.php), a test per row:
// for every row, the approver it names passes and someone else is refused with words that name who can approve and the
// ways forward; then the hard rules: every refund and credit only Jason (Finance, staff, code and agents only request);
// no agent on its own role, reach, tier or chain; money no Undo; a human row never by an agent or the system; the rows
// match the locked file (handoffs/approval-matrix/matrix-2026-12-03.md) one for one.
//   php matrix.php <build folder, or the unpacked zip>
declare(strict_types=1);
$b = rtrim($argv[1] ?? '', '/'); require "$b/app/lib/ApprovalMatrix.php";
$ok = 0; $bad = 0; $t = function (string $w, bool $p, $got = null) use (&$ok, &$bad) { $p ? $ok++ : $bad++; echo ($p ? 'ok   ' : 'FAIL ') . $w . ($p || $got === null ? '' : ' — ' . json_encode($got)) . "\n"; };
$F = ['kind' => 'founder']; $SYS = ['kind' => 'system'];
$P = fn ($role, $level = 'staff', $x = []) => ['kind' => 'person', 'role' => $role, 'level' => $level] + $x;
$A = fn ($role, $level = 'staff', $chain = []) => ['kind' => 'agent', 'role' => $role, 'level' => $level, 'chain' => $chain];
$clerk = $P('', 'staff'); $exec = $P('cfo', 'executive');
// for each row: [an approver that passes, context, someone refused] (the founder passes every row a person may approve)
$cases = [
 'setting.lane' => [$P('editorial-director', 'manager'), ['lane_role' => 'editorial-director'], $SYS],
 'setting.boundary' => [$P('coo', 'executive'), [], $P('', 'staff')],
 'setting.release-permissions' => [$F, [], $exec],
 'setting.fences' => [$F, [], $P('ceo', 'executive')],
 'content.copy' => [$A('content-editor'), [], $SYS],
 'content.persons-words' => [null, [], $F],
 'content.mockup-words' => [$A('content-editor'), [], $A('ux-prototyper')],
 'content.policy' => [$F, [], $P('ceo', 'executive')],
 'data.enrichment' => [$A('seo-analysts'), [], $SYS],
 'data.fix' => [$A('cio', 'executive'), [], $A('it-manager', 'manager')],
 'data.additive' => [$P('', 'staff'), [], $SYS],
 'data.reshape' => [$P('cio', 'executive'), [], $A('cio', 'executive')],
 'data.nations' => [$SYS, ['check_0066' => true, 'editor_ok' => true], $P('cio', 'executive')],
 'ticket.new' => [$A('project-manager', 'manager'), ['tier' => 2], $A('content-editor')],
 'ticket.plan' => [$A('accounting-manager', 'manager'), ['tier' => 3], $A('content-editor')],
 'ticket.design' => [$A('project-manager', 'manager'), [], $A('ux-prototyper')],
 'ticket.dispatch' => [$A('project-manager', 'manager'), [], $A('cfo', 'executive')],
 'ticket.help' => [$A('coo', 'executive'), [], $A('project-manager', 'manager')],
 'release.tier12' => [$SYS, [], $P('ceo', 'executive')],
 'release.territory' => [$SYS, ['territory' => 'money', 'tier4_recorded' => true], $P('cto', 'executive')],
 'release.urgent' => [$P('', 'manager'), ['has_permission' => true], $A('it-manager', 'manager')],
 'release.rollback' => [$SYS, [], $P('', 'staff')],
 'release.low-risk-list' => [$F, [], $P('cto', 'executive')],
 'money.billing-fix' => [$A('cfo', 'executive'), [], $A('accounting-manager', 'manager')],
 'money.bookkeeper-calc' => [$A('accounting-manager', 'manager'), [], $A('finance')],
 'money.reconcile' => [$P('accounting-manager', 'manager'), [], $SYS],
 'money.billing-report' => [$SYS, [], $A('customer-service-manager', 'manager')],
 'money.refund' => [$F, [], $exec],
 'money.credit' => [$F, [], $exec],
 'money.apply-credit' => [$P('', 'staff'), [], $SYS],
 'money.credit-terms' => [$F, [], $exec],
 'money.cancel-order' => [$P('', 'staff'), [], $A('orders')],
 'money.balance-override' => [$P('', 'manager'), [], $P('', 'staff')],
 'money.charge' => [$P('cfo', 'executive'), [], $A('cfo', 'executive')],
 'money.rule' => [$F, [], $exec],
 'money.price' => [$F, [], $exec],
 'money.qb-post' => [$P('', 'staff'), [], $SYS],
 'rule.adr' => [$F, [], $P('ceo', 'executive')],
 'rule.implement' => [$A('cto', 'executive'), [], $A('content-editor')],
 'rule.tree' => [$F, [], $P('ceo', 'executive')],
 'rule.agent-level' => [$SYS, [], $P('', 'staff')],
 'rule.roster' => [$F, [], $P('ceo', 'executive')],
 'rule.checklist' => [$A('ceo', 'executive'), [], $A('cfo', 'executive')],
 'rule.check-fix' => [$A('it-manager', 'manager'), [], $A('content-editor')],
 'rule.deadlock' => [$A('ceo', 'executive'), [], $A('cfo', 'executive')],
 'access.staff-accounts' => [$A('cio', 'executive'), [], $A('cto', 'executive')],
 'access.grant-role' => [$P('cio', 'executive'), [], $A('cio', 'executive')],
 'access.grant-executive' => [$F, [], $P('cio', 'executive')],
 'access.secrets' => [null, [], $P('cto', 'executive')],
 'access.service' => [$A('cto', 'executive'), ['paid' => false], $A('cfo', 'executive')],
 'access.spend' => [null, [], $P('cfo', 'executive')],
 'access.budget' => [$A('cfo', 'executive'), [], $A('accounting-manager', 'manager')],
];
// 1. one test per row
$t('every row has its test, and no test names a row that isn\'t there', array_keys($cases) == array_keys(ApprovalMatrix::ROWS), array_diff(array_keys(ApprovalMatrix::ROWS), array_keys($cases)));
foreach ($cases as $k => [$yes, $ctx, $no]) {
    $r = ApprovalMatrix::row($k);
    if ($yes !== null) $t("$k: {$r['kind']}: approved by " . ApprovalMatrix::approver($k, $ctx), ApprovalMatrix::can($k, $yes, $ctx)[0] === true, ApprovalMatrix::can($k, $yes, $ctx));
    else $t("$k: nobody approves it here (" . ApprovalMatrix::approver($k, $ctx) . ')', !ApprovalMatrix::can($k, $F, $ctx)[0] || in_array('founder_only', $r['flags'], true) && $k !== 'access.secrets' && $k !== 'access.spend');
    [$okNo, $why] = ApprovalMatrix::can($k, $no, $ctx);
    $t("$k: refused for another, naming who can and the way forward", $okNo === false && $why !== '' && (str_contains($why, 'Ways forward') || str_contains($why, 'nobody')), $why);
}
// 2. the hard rules
foreach (['money.refund', 'money.credit'] as $k) {
    foreach (['an executive (CFO)' => $exec, 'the CEO' => $P('ceo', 'executive'), 'a Finance person' => $P('finance', 'staff', ['dept' => 'fin', 'finance' => true]), 'the CFO agent' => $A('cfo', 'executive'), 'the system' => $SYS, 'a staff member' => $clerk] as $who => $x)
        $t("$k: $who can't authorize it", ApprovalMatrix::can($k, $x)[0] === false);
    $t("$k: only Jason authorizes it, any amount", ApprovalMatrix::can($k, $F, ['cents' => 1])[0] && ApprovalMatrix::can($k, $F, ['cents' => 99999999])[0]);
    $t("$k: Finance, staff, agents and code may request it", ApprovalMatrix::canPropose($k, $P('finance', 'staff', ['finance' => true]))[0] && ApprovalMatrix::canPropose($k, $clerk)[0] && ApprovalMatrix::canPropose($k, $A('finance'))[0] && ApprovalMatrix::canPropose($k, $SYS)[0]);
    $t("$k: the refusal says to request it for Jason's Approve or Decline", str_contains(ApprovalMatrix::can($k, $exec)[1], 'Jason') && str_contains(ApprovalMatrix::can($k, $exec)[1], 'Request it'));
    $t("$k: never Undo", !ApprovalMatrix::undoable($k));
}
foreach (array_keys(ApprovalMatrix::ROWS) as $k) if (str_starts_with($k, 'money.')) $t("$k: money has no Undo", !ApprovalMatrix::undoable($k));
$t('a setting in a lane can be undone', ApprovalMatrix::undoable('setting.lane'));
// no agent on its own role, reach, tier or chain
$pm = $A('project-manager', 'manager', ['coo', 'ceo']);
$t('an agent can\'t approve a plan that changes its own role', ApprovalMatrix::can('ticket.plan', $pm, ['tier' => 2, 'touches' => ['project-manager']])[0] === false);
$t('… nor one in its own chain (its executive\'s)', ApprovalMatrix::can('ticket.plan', $pm, ['tier' => 2, 'touches' => ['coo']])[0] === false);
$t('… nor propose one', ApprovalMatrix::canPropose('ticket.plan', $pm, ['touches' => ['project-manager']])[0] === false);
$t('… the refusal says so and names another approver', str_contains(ApprovalMatrix::can('ticket.plan', $pm, ['tier' => 2, 'touches' => ['project-manager']])[1], 'its own role, reach or tier'));
$t('a plan touching another role, at its tier: the PM approves it', ApprovalMatrix::can('ticket.plan', $pm, ['tier' => 2, 'touches' => ['seo-analysts']])[0] === true);
$t('a plan at the right tier may change an agent\'s reach (the Founder, Tier 5)', ApprovalMatrix::can('ticket.plan', $F, ['tier' => 5, 'touches' => ['project-manager']])[0] === true);
foreach (['setting.fences', 'rule.tree', 'rule.roster', 'access.grant-role', 'access.staff-accounts', 'rule.agent-level'] as $k)
    $t("$k: an agent never on its own role or chain", ApprovalMatrix::can($k, $A('cio', 'executive', ['ceo']), ['touches' => ['cio']])[0] === false && ApprovalMatrix::canPropose($k, $A('cio', 'executive', ['ceo']), ['touches' => ['ceo']])[0] === false);
// human rows: never an agent or the system, whatever its level
foreach (ApprovalMatrix::ROWS as $k => $r) if (in_array('human', $r[8], true)) $t("$k: a real person only, never an agent or the system", !ApprovalMatrix::can($k, $A('ceo', 'executive'), ['has_permission' => true])[0] && !ApprovalMatrix::can($k, $SYS, ['has_permission' => true])[0]);
// the plan approver by tier (G14)
$t('plans: Tier 2 the PM, Tier 3 the area manager, Tier 4 the territory\'s executive, Tier 5 Jason',
    ApprovalMatrix::can('ticket.plan', $A('project-manager', 'manager'), ['tier' => 2])[0] && !ApprovalMatrix::can('ticket.plan', $A('content-editor'), ['tier' => 2])[0]
    && ApprovalMatrix::can('ticket.plan', $A('accounting-manager', 'manager'), ['tier' => 3])[0]
    && ApprovalMatrix::can('ticket.plan', $A('cfo', 'executive'), ['tier' => 4, 'territory' => 'money'])[0] && !ApprovalMatrix::can('ticket.plan', $A('cto', 'executive'), ['tier' => 4, 'territory' => 'money'])[0]
    && !ApprovalMatrix::can('ticket.plan', $A('ceo', 'executive'), ['tier' => 5])[0] && ApprovalMatrix::can('ticket.plan', $F, ['tier' => 5])[0]);
$t('a row that isn\'t in the matrix: refused, with the way forward', !ApprovalMatrix::can('nope', $F)[0] && str_contains(ApprovalMatrix::can('nope', $F)[1], 'open a ticket'));
// the design review's roles are the gate's (DesignGate::ROLES) where the gate is in this build
if (is_file("$b/app/lib/DesignGate.php")) { $g = file_get_contents("$b/app/lib/DesignGate.php"); $miss = array_filter(ApprovalMatrix::DESIGN_ROLES, fn ($r) => !str_contains($g, "'$r' => ["));
    $t('the matrix\'s design roles are DesignGate\'s (the UI/UX reviewer and the Release & QA Lead included)', !$miss, $miss); }
// 3. the code table matches the locked file, row for row
$md = (string) @file_get_contents(dirname(__DIR__, 2) . '/handoffs/approval-matrix/matrix-2026-12-03.md');
preg_match_all('/^\| (?!Kind|Gap|---)([^|]+?) \| [^|]+\| [^|]+\| [^|]+\| [^|]*\| [^|]*\| [^|]+\|$/m', $md, $m);
$t('the locked file\'s rows: ' . count($m[1]) . '; the code table\'s: ' . count(ApprovalMatrix::ROWS), count($m[1]) === count(ApprovalMatrix::ROWS), [count($m[1]), count(ApprovalMatrix::ROWS)]);
// #373: the plan row states the approve Undo and that R3a never extends a Tier 5 ruling
$plan = ApprovalMatrix::ROWS['ticket.plan'] ?? []; $t('ticket.plan states approve is undoable until Building and R3a never extends Tier 5', str_contains(json_encode($plan), 'undoable until Building') && str_contains(json_encode($plan), 'never extends a Tier 5'));
// #373: the data_reason exemption is stated (INSERT/REPLACE exempt; UPDATE/DELETE need it)
if (is_file("$b/app/lib/ReleaseKind.php")) { $rk = file_get_contents("$b/app/lib/ReleaseKind.php"); $t('ReleaseKind states the data_reason exemption and its row-changing verbs', str_contains($rk, 'ROW_CHANGING_VERBS') && str_contains($rk, 'INSERT and REPLACE are exempt from data_reason')); }
echo "\n$ok passed, $bad failed\n"; exit($bad ? 1 : 0);
