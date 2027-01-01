<?php
// /admin/nations.php — tribal nations and their visitor rules (decisions/0058 §26).
// One row per nation whose land touches our regions: its own name, the Census areas that are its land, its website and
// visitor page, its tourism office, and the rules a visitor most often misses (permits, fees, guides, photography,
// drones, alcohol, its time zone). The rules show on its places' pages only after a person ticks "Checked against the
// nation's own site"; any later change clears the tick until it's checked again.
// Who (#548, R14, decisions/0109): the staff its manifest section opens for (Local → Nations: Nations::pageAllowed, through Access);
// saving a nation's details and Undo need data.nations (#555: through Access; Nations::undoAllowed).
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
header('Content-Type: text/html; charset=utf-8'); // bootstrap defaults to JSON
require_once __DIR__ . '/../../app/ui/page-shell.php';
require_once __DIR__ . '/../../app/lib/Nations.php';
require_once __DIR__ . '/../../app/admin/Access.php';
require_once __DIR__ . '/../../app/lib/Landmarks.php';
require_once __DIR__ . '/../../app/lib/Journeys.php';

$pdo = Database::connection();
$me = Auth::currentUser();
$uid = $me ? (int) $me['id'] : 0;
$ready = Nations::ready($pdo);
// #548: opening the page is its manifest section's (Access, through Nations::pageAllowed), not the older Roles path; saving keeps its own
[$viewOk, $viewNo] = $uid ? Nations::pageAllowed() : [false, ''];
// #555 (sm-staffcan-pages): saving a nation's details is data.nations (Nations' land: its Editor-confirmed rule, ApprovalMatrix), through
// Access as the Undo asks it (Nations::UNDO_RULE: an Editor or Manager in Content, Executives, the Founder), not the older Roles path
[$saveOk, $saveNo] = $uid ? Access::can(Nations::UNDO_ACCESS, Nations::UNDO_RULE) : [false, 'Sign in with your staff login first'];
$saveWhy = 'Saving a nation\'s details needs data.nations: ' . rtrim((string) $saveNo, '.');   // the greyed Save's reason (R14)
$can = ['publish' => $saveOk];
if (!$viewOk || !$ready) {
    http_response_code($me ? ($viewOk ? 503 : 403) : 401);
    tv_page_start('Nations', ['section' => 'admin', 'active' => 'nations']);
    $noStaff = $me && Access::staff() === null;
    echo '<div class="max-w-xl"><h1 class="font-serif font-bold text-2xl">' . (!$me || !$viewOk ? 'Staff only' : 'Not set up yet') . '</h1><p class="text-sm text-[#5C4632] mt-2">'
        . (!$me ? 'Please <a class="underline" href="/admin/login.php?next=/admin/nations.php">sign in with your staff login</a>.'
            : (!$viewOk ? 'Nations is for Traversence staff who work in Get Local (Operations or Content), and for Executives. ' . tv_e(rtrim($viewNo, '.')) . '. '
                . ($noStaff ? '<a class="underline" href="/admin/login.php?next=/admin/nations.php">Sign in with your staff login</a>.' : 'If your work needs it, ask the Founder to change your login in <a class="underline" href="/admin/people.php?sec=logins">Staff logins</a>.')
            : 'Run app/migrations/2026-10-17_nations.sql first.')) . '</p></div>';
    tv_page_end();
    exit;
}
$csrf = (string) ($_SESSION['csrf_token'] ?? '');
$edit = (int) ($_GET['id'] ?? 0);
$held = !empty($_GET['held']);
// #510 (R23, R24, decisions/0066's authorization line): Undo for the points held on a nation's land. Only an Editor with
// data.nations (Access::can, through Nations::undoAllowed), on a ticket, with a reason, the Editor who confirmed it and
// the public source; the rollback of the walk on a ticket too. Disallowed: greyed, with the reason. #537: the Editor is picked
// from the accounts data.nations allows and recorded as the account; the rollback takes an incident ticket only (Issue or Alert).
[$undoOk, $undoNo] = Nations::undoAllowed('editor');
// #510 design (move 2957): what held each point, in plain words; the stored value stays in a title for staff who need it
$heldBy = function (string $src): string {
    $w = ['walk1' => 'the check over pins already stored', 'geocoder:census' => 'the Census address lookup', 'geocoder:site' => 'the business\'s own website map',
          'api/ingest.php' => 'the guide crawler', 'crawler:upsertEntity' => 'the guide crawler', 'intake approve' => 'Intake from a website, when approved',
          'intake merge' => 'Intake from a website, when merged', 'add-business:zip-middle' => 'Add a business, from the ZIP\'s centre',
          'zip-middle' => 'a new address, from the ZIP\'s centre'][$src] ?? (str_starts_with($src, 'geocoder:') ? 'the map-point lookup' : 'code');
    return '<span title="' . tv_e($src) . '">' . tv_e($w) . '</span>';
};
// the permission in words: what it lets someone do and who has it; the check's own reason stays in the title
$undoWords = 'Undo here puts a held pin back on the map. Only an Editor in Content, or someone above an Editor, can do it. Your login doesn\'t have it: ask an Editor.';
// #537 (the Guard's advisory (b), move 3009): who confirmed an Undo is picked from the staff accounts data.nations allows (Nations::confirmers)
$noWho = 'No staff login can confirm an undo yet: it takes an Editor in Content, or someone above an Editor, with an active staff login. Ask the Founder to set one up in Staff logins (/admin/people.php?sec=logins).';
$undoBy = $me ? mb_substr(trim((string) ($me['name'] ?? $me['display_name'] ?? '')) . ' (staff #' . $uid . ')', 0, 60) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string) ($_POST['what'] ?? ''), ['undo', 'rollback'], true)) {
    try {
        if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) throw new InvalidArgumentException('Your session expired. Reload the page and try again.');
        if (!$undoOk) throw new InvalidArgumentException($undoWords);
        if ($_POST['what'] === 'undo') {
            $line = Nations::undoHold($pdo, (int) ($_POST['hold'] ?? 0), $undoBy, 'editor', (string) ($_POST['ticket'] ?? ''), (string) ($_POST['why'] ?? ''),
                (string) ($_POST['confirmed_by'] ?? ''), (string) ($_POST['source'] ?? ''));
        } else {
            [, , $line] = Nations::undoSource($pdo, Nations::WALK, $undoBy, (string) ($_POST['ticket'] ?? ''), 'editor');
        }
        $_SESSION['nt_flash'] = [true, $line];
    } catch (InvalidArgumentException $e) {
        $_SESSION['nt_flash'] = [false, $e->getMessage()];
    }
    header('Location: /admin/nations.php?held=1', true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) throw new InvalidArgumentException('Your session expired. Reload the page and try again.');
        if (!$can['publish']) throw new InvalidArgumentException($saveWhy . '.');
        Nations::save($pdo, $uid, $edit, $_POST);
        $_SESSION['nt_flash'] = [true, !empty($_POST['verified']) ? 'Saved and checked. Its rules now show on its places\' pages.' : 'Saved. Its rules show on pages once someone ticks "Checked against the nation\'s own site".'];
        header('Location: /admin/nations.php', true, 303);
        exit;
    } catch (InvalidArgumentException $e) {
        $_SESSION['nt_flash'] = [false, $e->getMessage()];
        header('Location: /admin/nations.php?id=' . $edit, true, 303);
        exit;
    }
}
$flash = $_SESSION['nt_flash'] ?? null; unset($_SESSION['nt_flash']);
$all = Nations::all($pdo);
$n = $edit ? Nations::get($pdo, $edit) : null;
$open = [];   // places opened on each nation's land, for the list
try {
    foreach ($pdo->query("SELECT nation, COUNT(*) AS c FROM landmarks WHERE nation <> '' AND " . Landmarks::visibleSql() . " GROUP BY nation")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $nn = Nations::byShape($pdo, (string) $r['nation']);
        if ($nn) $open[(int) $nn['id']] = ($open[(int) $nn['id']] ?? 0) + (int) $r['c'];
    }
} catch (PDOException) {}

tv_page_start('Nations', ['section' => 'admin', 'active' => 'nations', 'no_crumbs' => true]);
?>
<style>
  .nt{max-width:56rem}.nt h1{font-family:var(--tv-font-head,ui-serif,Georgia,serif);font-size:1.7rem;margin:0 0 .3rem}
  .nt-lead{font-size:.9rem;color:#5C4632;margin:0 0 .8rem;line-height:1.5}
  .nt-msg{border-radius:.6rem;padding:.5rem .75rem;font-size:.88rem;margin-bottom:.7rem}.nt-msg.ok{background:#E8F2EC;color:#2F5D4A}.nt-msg.err{background:#FEE2E2;color:#991B1B}
  .nt-list{background:#FFFBF2;border:1px solid #CBB98D;border-radius:.8rem;overflow:hidden}
  .nt-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.6rem;align-items:center;padding:.55rem .8rem;border-top:1px solid #EADFC4;text-decoration:none;color:#3E2B1F}
  .nt-row:first-child{border-top:0}.nt-row:hover{background:#F7EFDC}.nt-row b{color:#92400E;text-decoration:underline;text-decoration-color:rgba(146,64,14,.3)}
  .nt-row small{display:block;color:#8A7355;font-size:.76rem;margin-top:.1rem}
  .nt-tag{font-size:.7rem;font-weight:700;border-radius:999px;padding:.12rem .5rem;white-space:nowrap}.nt-tag.ok{background:#E8F2EC;color:#2F5D4A}.nt-tag.no{background:#F7EFDC;color:#8A7355}
  .nt-f{background:#FFFBF2;border:1px solid #CBB98D;border-radius:.8rem;padding:.8rem .9rem;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.55rem .75rem}
  .nt-f label{display:flex;flex-direction:column;gap:.2rem;font-size:.78rem;font-weight:600;color:#5C4632}.nt-f .w{grid-column:1/-1}
  .nt-f input[type=text],.nt-f input[type=url],.nt-f textarea{border:1px solid #CBB98D;border-radius:.45rem;padding:.42rem .5rem;font:inherit;font-size:.88rem;font-weight:400;background:#fff;color:#3E2B1F;min-width:0}
  .nt-f .ck{flex-direction:row;align-items:center;gap:.45rem;font-weight:600;color:#2F5D4A}
  .nt-f h2{grid-column:1/-1;margin:.4rem 0 0;font-size:.72rem;letter-spacing:.08em;text-transform:uppercase;color:#8A7355}
  .nt-b{border:1px solid #CBB98D;border-radius:999px;padding:.35rem .9rem;font-size:.85rem;font-weight:600;background:#FFFBF2;color:#3E2B1F;cursor:pointer;text-decoration:none}
  .nt-b.go{background:#2F5D4A;border-color:#2F5D4A;color:#fff}
  .nt-held{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.6rem;align-items:start;padding:.55rem .8rem;border-top:1px solid #EADFC4;color:#3E2B1F}
  .nt-held:first-child{border-top:0}.nt-held small{display:block;color:#8A7355;font-size:.76rem;margin-top:.1rem}.nt-name{font-weight:700;color:#92400E;text-decoration:underline;text-decoration-color:rgba(146,64,14,.3)}
  .nt-held .nt-done{color:#2F5D4A}.nt-no{display:block;color:#8A7355;font-size:.76rem;max-width:22rem}
  .nt-undo{justify-self:end;text-align:right;max-width:13rem}.nt-undo .nt-no{text-align:right;margin-top:.25rem}.nt-undo .nt-f{text-align:left}.nt-undo summary{list-style:none;display:inline-block}.nt-undo summary::-webkit-details-marker{display:none}
  .nt-undo[open]{grid-column:1/-1;justify-self:stretch;max-width:none}.nt-undo[open] .nt-f{margin-top:.5rem}
  .nt-hint{display:block;font-weight:400;color:#8A7355;font-size:.74rem;line-height:1.35}
  .nt-f select{border:1px solid #CBB98D;border-radius:.45rem;padding:.42rem .5rem;font:inherit;font-size:.88rem;font-weight:400;background:#fff;color:#3E2B1F}
  .nt-q{display:flex;gap:.4rem;margin:0 0 .6rem}.nt-q input{flex:1;min-width:0;border:1px solid #CBB98D;border-radius:.45rem;padding:.42rem .5rem;font:inherit;font-size:.88rem;background:#fff}
  @media (max-width:640px){.nt-f{grid-template-columns:minmax(0,1fr)}}
</style>
<div class="nt">
  <h1><?= $held ? 'Points held on a nation\'s land' : ($n ? tv_e($n['name']) : 'Nations') ?></h1>
  <?php if ($flash): ?><p class="nt-msg <?= $flash[0] ? 'ok' : 'err' ?>"><?= tv_e($flash[1]) ?></p><?php endif; ?>
  <?php if ($held): $hl = Nations::heldList($pdo, 100, (string) ($_GET['q'] ?? '')); $who = Nations::confirmers($pdo); $dis = fn (string $why): string => ' disabled title="' . tv_e($why) . '" style="opacity:.55;cursor:not-allowed"'; ?>
    <p class="nt-lead"><a class="underline" href="/admin/nations.php">‹ All nations</a> · On a nation's land a listing's pin shows only at a place the nation opens to visitors. These are the points code held: the raw point is kept here, and the listing shows the public place near it, or no pin. Undo puts the raw point back only when it is off the land (the boundary was wrong) or the nation opens it to visitors, on a ticket, with the Editor who checked a public source.</p>
    <?php if (!$undoOk): ?><p class="nt-msg err" role="status" title="<?= tv_e($undoNo) ?>">Undo is greyed. <?= tv_e($undoWords) ?></p><?php endif; ?>
    <form method="get" class="nt-q"><input type="hidden" name="held" value="1"><input type="search" name="q" maxlength="80" value="<?= tv_e((string) ($_GET['q'] ?? '')) ?>" placeholder="Nation, listing or its number" aria-label="Find a held point"><button class="nt-b">Find</button></form>
    <div class="nt-list tv-bleed">
      <?php if (!$hl['rows']): ?><p class="nt-row" style="display:block">No points are held<?= ($_GET['q'] ?? '') !== '' ? ' that match' : '' ?>.</p><?php endif; ?>
      <?php foreach ($hl['rows'] as $r): $shown = Nations::stillShown($r); $hid = (int) $r['id']; ?>
        <div class="nt-held">
          <div><a class="nt-name" href="/admin/listing-edit.php?id=<?= (int) $r['entity_id'] ?>"><?= tv_e((string) ($r['name'] ?? ('Listing #' . (int) $r['entity_id']))) ?></a>
            <small><?= tv_e($r['nation']) ?> land · <?= $r['shown_lat'] !== null ? 'shown at a public place near it' : 'shown with no pin' ?> · held <span data-tv-time="<?= tv_e(date('c', strtotime((string) $r['held_at']))) ?>"><?= tv_e(date('M j, Y', strtotime((string) $r['held_at']))) ?></span> by <?= $heldBy((string) $r['source']) ?></small>
            <?php if ($r['undone_at'] !== null): ?><small class="nt-done"><?= $r['undone_by'] === Nations::ROLLBACK ? 'Rolled back' : 'Undone' ?> on ticket #<?= tv_e((string) $r['undo_ticket']) ?><?= $r['confirmed_by'] ? ', confirmed by ' . tv_e((string) $r['confirmed_by']) : '' ?><?= isset(Nations::UNDO_WHY[(string) $r['undo_why']]) ? ': ' . tv_e(Nations::UNDO_WHY[(string) $r['undo_why']]) : '' ?>.</small><?php endif; ?>
          </div>
          <?php if ($r['undone_at'] === null): $no = !$undoOk ? $undoWords : (!$shown ? 'The listing\'s point changed after it was held, so Undo would overwrite a newer point. Set the pin with Edit listing instead.' : (!$who ? $noWho : '')); ?>
            <?php if ($no !== ''): ?><div class="nt-undo"><button type="button" class="nt-b"<?= $dis($no) ?>>Undo…</button><?php if ($undoOk): ?><small class="nt-no"><?= tv_e($no) ?></small><?php endif; ?></div>
            <?php else: ?><details class="nt-undo"><summary class="nt-b">Undo…</summary>
              <form method="post" class="nt-f" data-confirm="Put this listing's raw point back on the map? It shows on every page and in search, and code won't hold it again." data-yes="Undo the hold">
                <input type="hidden" name="csrf" value="<?= tv_e($csrf) ?>"><input type="hidden" name="what" value="undo"><input type="hidden" name="hold" value="<?= $hid ?>">
                <label>Ticket <input type="text" name="ticket" maxlength="12" placeholder="#510" required inputmode="numeric" spellcheck="false"></label>
                <label>Why <select name="why" required><option value="">Choose…</option><?php foreach (Nations::UNDO_WHY as $k => $l): ?><option value="<?= tv_e($k) ?>">It is <?= tv_e($l) ?></option><?php endforeach; ?></select></label>
                <label>Editor who confirmed it <select name="confirmed_by" required><option value="">Choose…</option><?php foreach ($who as $c): ?><option value="staff:<?= (int) $c['id'] ?>"><?= tv_e($c['label']) ?></option><?php endforeach; ?></select>
                  <small class="nt-hint">Only an Editor in Content, or someone above an Editor, with an active staff login can be picked. Their account is recorded with the undo.</small></label>
                <label>Public source they checked <input type="url" name="source" maxlength="300" placeholder="https://…" required spellcheck="false"></label>
                <p class="w" style="margin:0"><button class="nt-b go">Undo the hold</button></p>
              </form>
            </details><?php endif; ?>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if ($hl['walk_open'] > 0): ?>
      <form method="post" class="nt-f tv-bleed" style="margin-top:.8rem" data-confirm="Roll back the check over stored pins on this ticket? <?= (int) $hl['walk_open'] ?> listing<?= (int) $hl['walk_open'] === 1 ? '' : 's' ?> get their stored point back on the pages that read it. Search still shows none of them at a raw point, and the next machine write holds each again." data-yes="Roll back" data-danger>
        <h2>Roll back the check over pins already stored</h2>
        <p class="w" style="margin:0;font-size:.82rem;color:#5C4632">The emergency Undo for that check: <?= (int) $hl['walk_open'] ?> pin<?= (int) $hl['walk_open'] === 1 ? '' : 's' ?> it held. Each row is kept and marked rolled back; a point changed since is left as it is. This is never an exemption.</p>
        <p class="w" style="margin:0;font-size:.82rem;color:#5C4632"><b>For an incident only:</b> when something went wrong with the check itself. The ticket must be a support ticket of category Issue or Alert; any other ticket is refused with why. To put back one listing's pin, use its Undo above.</p>
        <input type="hidden" name="csrf" value="<?= tv_e($csrf) ?>"><input type="hidden" name="what" value="rollback">
        <label>Incident ticket <input type="text" name="ticket" maxlength="12" placeholder="#510" required inputmode="numeric" spellcheck="false"></label>
        <p class="w" style="margin:0"><button class="nt-b"<?= $undoOk ? '' : $dis($undoWords) ?>>Roll back the check</button><?php if (!$undoOk): ?> <small class="nt-no"><?= tv_e($undoWords) ?></small><?php endif; ?></p>
      </form>
    <?php endif; ?>
  <?php elseif (!$n): ?>
    <p class="nt-lead">On a nation's land Traversence shows what is public (established boundaries, key resources and infrastructure, public listings and places), each with the nation's own name and rules; what is sensitive or specific to the nation is held until the nation says. Fill in each nation from its own website: its tourism office, its visitor page, and the rules visitors most often miss. Rules show on pages only once someone has checked them against the nation's own site. Places are opened in <a class="underline" href="/admin/landmarks.php">Landmarks</a>.<?= Landmarks::NATION_TOOLS ? '' : ' Until the nation tools, sensitive places stay held and unused; there\'s no review queue.' ?></p>
    <p class="nt-lead"><a class="underline" href="/admin/nations.php?held=1">Points held on a nation's land</a>: listings' map points that code moved to a public place or took off the map, with Undo.</p>
    <div class="nt-list tv-bleed">
      <?php foreach ($all as $x): ?>
        <a class="nt-row" href="?id=<?= (int) $x['id'] ?>"><span><b><?= tv_e($x['name']) ?></b><small><?= tv_e(implode(' · ', array_filter([$x['office'], $x['website'] !== '' ? preg_replace('#^https?://(www\.)?#', '', rtrim((string) $x['website'], '/')) : 'No website yet', ($open[(int) $x['id']] ?? 0) ? ($open[(int) $x['id']] . ' place' . ($open[(int) $x['id']] === 1 ? '' : 's') . ' open') : '']))) ?></small></span>
          <span class="nt-tag <?= $x['verified_at'] ? 'ok' : 'no' ?>"><?= $x['verified_at'] ? 'Checked ' . tv_e(date('M Y', strtotime((string) $x['verified_at']))) : 'Not checked' ?></span></a>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <p class="nt-lead"><a class="underline" href="/admin/nations.php">‹ All nations</a> · Take everything from the nation's own site. A county's, a state's or a travel site's page isn't the nation's word.</p>
    <form method="post" class="nt-f tv-bleed">
      <input type="hidden" name="csrf" value="<?= tv_e($csrf) ?>">
      <label class="w">The nation's name, as it uses it <input type="text" name="name" maxlength="120" value="<?= tv_e($n['name']) ?>" required></label>
      <label class="w">Its land in the Census map (area names, separated by |) <input type="text" name="match_names" maxlength="400" value="<?= tv_e($n['match_names']) ?>"></label>
      <label>Website <input type="text" name="website" maxlength="300" value="<?= tv_e($n['website']) ?>" placeholder="https://…"></label>
      <label>Visitor page <input type="text" name="visitor_url" maxlength="300" value="<?= tv_e($n['visitor_url']) ?>" placeholder="https://… (tourism, parks, or visitor rules)"></label>
      <label class="w">Tourism or parks office <input type="text" name="office" maxlength="160" value="<?= tv_e($n['office']) ?>"></label>
      <label>Office phone <input type="text" name="office_phone" maxlength="60" value="<?= tv_e($n['office_phone']) ?>"></label>
      <label>Office email <input type="text" name="office_email" maxlength="160" value="<?= tv_e($n['office_email']) ?>"></label>
      <h2>Visitor rules, shown on each of its places</h2>
      <?php foreach (['permits' => 'Permits and licenses (e.g. a state fishing license isn\'t valid)', 'fees' => 'Fees', 'guides' => 'Where a tribal guide is required', 'photography' => 'Photography and recording',
                      'drones' => 'Drones', 'alcohol' => 'Alcohol', 'other_rules' => 'Anything else a visitor should know'] as $c => $l): ?>
        <label class="w"><?= tv_e($l) ?> <textarea name="<?= $c ?>" maxlength="1000" rows="2"><?= tv_e((string) $n[$c]) ?></textarea></label>
      <?php endforeach; ?>
      <label class="w">Time (e.g. "Observes daylight saving time, unlike the rest of Arizona") <input type="text" name="time_zone" maxlength="160" value="<?= tv_e($n['time_zone']) ?>"></label>
      <label class="w ck"><input type="checkbox" name="verified" value="1"<?= $n['verified_at'] ? ' checked' : '' ?>> Checked against the nation's own site today</label>
      <p class="w" style="margin:0;font-size:.78rem;color:#8A7355">On its land we show only the places the nation lists for visitors. Untick to stop showing these rules until they're checked again.<?= $n['verified_at'] ? ' Last checked ' . tv_e(date('M j, Y', strtotime((string) $n['verified_at']))) . '.' : '' ?></p>
      <p class="w" style="margin:0"><?php if ($can['publish']): ?><button class="nt-b go">Save</button><?php else: ?><button class="nt-b go" type="button" disabled aria-disabled="true" style="opacity:.5;cursor:not-allowed" title="<?= tv_e($saveWhy) ?>">Save</button> <span style="font-size:.82rem;color:#8A7355"><?= tv_e($saveWhy) ?>.</span><?php endif; ?> <a class="nt-b" href="/admin/nations.php">Cancel</a></p>
    </form>
  <?php endif; ?>
</div>
<?php tv_page_end();
