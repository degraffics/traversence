#!/usr/bin/env python3
# #2563 (support queue release 3c, design #2487 B15): the ticket title's pencil, with a reason and Undo.
# Applies the release's edits to a copy of the live mirror laid out as a site root (<root>/app, <root>/website).
#   python3 handoffs/2563-release/edit.py <root>
# Each edit names its anchor; a missing anchor stops the script (rebuild on the newest live copy and fix the anchor).
import sys, pathlib

root = pathlib.Path(sys.argv[1])


def sub(rel, old, new, count=1):
    p = root / rel
    s = p.read_text()
    n = s.count(old)
    if n != count:
        raise SystemExit('%s: anchor found %d times (want %d): %s' % (rel, n, count, old[:90]))
    p.write_text(s.replace(old, new))


# ---- SupportQueue: the stored title (R34: add-only, guarded by information_schema, safe twice; R11: it runs itself in ensure) -------------
sub('app/lib/SupportQueue.php',
    "        foreach (['visibility_also' => \"VARCHAR(120) NOT NULL DEFAULT ''\", 'about_uid' => 'INT NULL', 'made_by_uid' => 'INT NULL'] as $col => $def) {",
    "        // #2563 (design #2487 B15; R34, add-only, guarded, safe twice): the ticket's title as a person set it with the pencil; NULL: none set, and\n"
    "        // shortTitle() reads the subject's first sentence as before. No row is changed when it is added (no data_reason needed).\n"
    "        $q = $pdo->prepare(\"SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'title'\"); $q->execute();\n"
    "        if ((int) $q->fetchColumn() === 0) self::addOnly($pdo, 'ALTER TABLE support_tickets ADD COLUMN title VARCHAR(255) NULL');\n"
    "        foreach (['visibility_also' => \"VARCHAR(120) NOT NULL DEFAULT ''\", 'about_uid' => 'INT NULL', 'made_by_uid' => 'INT NULL'] as $col => $def) {")
# maskStored's one pass covers the title too (planning 23124, Tier 4 23125); setTitle masks as it writes, so the column never holds a card number
sub('app/lib/SupportQueue.php',
    "foreach (['support_tickets' => ['subject', 'request', 'made_subject'], 'support_thread' => ['body', 'evidence'], 'support_tasks' => ['evidence']] as $tbl => $cols) {",
    "foreach (['support_tickets' => ['subject', 'request', 'made_subject', 'title'], 'support_thread' => ['body', 'evidence'], 'support_tasks' => ['evidence']] as $tbl => $cols) {   // title: #2563 (planning 23124, Tier 4 23125)")
# Find a ticket finds it by the title it shows (only where this login reads it in full, as the subject)
sub('app/lib/SupportQueue.php',
    "$w[] = '(ticket_no LIKE ? OR ' . $open('subject LIKE ?') . ')'; $a[] = $like; $a[] = $like; }",
    "$w[] = '(ticket_no LIKE ? OR ' . $open('(subject LIKE ? OR COALESCE(title, \\'\\') LIKE ?)') . ')'; $a[] = $like; $a[] = $like; $a[] = $like; }   // #2563: and by its title")

# ---- SupportRun: set_field title (page only, a reason, its old value kept for Undo) ---------------------------------------------------------
# SET_FIELDS (class top, claimed by #2583) is left as it is: applyActions takes 'title' beside it (#2563)
sub('app/lib/SupportRun.php',
    "                        if (!in_array($f, self::SET_FIELDS, true)) throw new RuntimeException('the field is ' . implode(' or ', self::SET_FIELDS));",
    "                        if (!in_array($f, self::SET_FIELDS, true) && $f !== 'title') throw new RuntimeException('the field is ' . implode(' or ', array_merge(self::SET_FIELDS, ['title'])));   // title: #2563, a person's only, from the page")
sub('app/lib/SupportRun.php',
    "if ($cite === '' && !((($f === 'tier' && $source === 'page') || $f === 'visibility') && $why !== ''))",
    "if ($cite === '' && !((($f === 'tier' && $source === 'page') || $f === 'visibility' || $f === 'title') && $why !== ''))")
sub('app/lib/SupportRun.php',
    "                        } elseif ($f === 'visibility') {   // #2525: narrowed by code or any role working it; widened only by the PM or the Founder (22285)\n"
    "                            [$w, $u] = self::setVisibility($pdo, $tk, (string) $v, $source);\n",
    "                        } elseif ($f === 'visibility') {   // #2525: narrowed by code or any role working it; widened only by the PM or the Founder (22285)\n"
    "                            [$w, $u] = self::setVisibility($pdo, $tk, (string) $v, $source);\n"
    "                        } elseif ($f === 'title') {   // #2563 (B15): the pencil by the heading; the old and new title and the reason on the thread, with Undo\n"
    "                            [$w, $u] = self::setTitle($pdo, $tk, (string) $v, $source);\n")
sub('app/lib/SupportRun.php',
    "    /** #2263 B1: the actions a person on the ticket page takes only with a reason (kept on the thread), each line holding the old value and offering Undo. */",
    "    public static function titleMax(): int\n"
    "    {\n"
    "        // #2563: a title is at most this long, so the heading and the list show it whole (shortTitle cuts at 90)\n"
    "        return 90;\n"
    "    }\n"
    "    private static function setTitle(PDO $pdo, array $tk, string $value, string $source): array\n"
    "    {\n"
    "        // #2563 (design #2487 B15): set the ticket's title (its heading, its tab and its list row) from the page, with its thread line and Undo. A\n"
    "        // person's only: code and agents are refused. The subject stays the record. The line keeps the stored old value (NULL: the subject's first\n"
    "        // sentence was shown) and the words shown before and after.\n"
    "        if ($source !== 'page') throw new RuntimeException('only a person renames a ticket, with the pencil on its page');\n"
    "        $v = SupportQueue::maskCards(self::one($value)); $max = self::titleMax();   // #2543 (the CFO's condition 1, 22517; planning 23124, Tier 4 23125): no card number is stored, in the column or its Undo\n"
    "        if (mb_strlen($v) < 4) throw new RuntimeException('write the new title: a few words that say what the ticket is about');\n"
    "        if (mb_strlen($v) > $max) throw new RuntimeException('a title is at most ' . $max . ' characters, so it shows whole; this one is ' . mb_strlen($v) . ' (nothing was cut)');\n"
    "        $was = SupportQueue::shortTitle($tk); $now = SupportQueue::shortTitle(['title' => $v] + $tk);\n"
    "        if ($now === $was) throw new RuntimeException('the title is already that');\n"
    "        $old = (($tk['title'] ?? null) !== null && (string) $tk['title'] !== '') ? (string) $tk['title'] : null;\n"
    "        $pdo->prepare('UPDATE support_tickets SET title = ? WHERE id = ?')->execute([$v, (int) $tk['id']]);\n"
    "        return ['Title: \"' . $was . '\" to \"' . $now . '\"', ['type' => 'set_field', 'field' => 'title', 'old' => $old, 'new' => $v, 'old_shown' => $was]];\n"
    "    }\n"
    "    /** #2263 B1: the actions a person on the ticket page takes only with a reason (kept on the thread), each line holding the old value and offering Undo. */")
sub('app/lib/SupportRun.php',
    "        } elseif ($u['type'] === 'task_withdraw') {\n"
    "            $t = self::task($pdo, (int) $u['task_id']);",
    "        } elseif ($u['type'] === 'set_field' && ($u['field'] ?? '') === 'title') {   // #2563: the title before the pencil comes back (NULL: the subject's first sentence)\n"
    "            if ((string) ($tk['title'] ?? '') !== (string) ($u['new'] ?? '')) throw new RuntimeException('the title has changed since: undo the later change first');\n"
    "            $pdo->prepare('UPDATE support_tickets SET title = ? WHERE id = ?')->execute([$u['old'] ?? null, $ticketId]);\n"
    "            $w = 'title back to \"' . SupportQueue::shortTitle(['title' => $u['old'] ?? null] + $tk) . '\" (was: \"' . SupportQueue::shortTitle($tk) . '\")';\n"
    "        } elseif ($u['type'] === 'task_withdraw') {\n"
    "            $t = self::task($pdo, (int) $u['task_id']);")

# ---- the page: the pencil by the heading (both widths), its form, its script --------------------------------------------------------------
C = 'app/admin/support-ticket-console.php'
sub(C,
    "<h1 id=\"st-h1\">' . $e($ttl) . '</h1>' . $badge . '</div>'\n"
    "        . '<div class=\"st-t\"><div class=\"st-mtt\" role=\"heading\" aria-level=\"1\">' . $e($ttl) . '</div><div class=\"st-mh\">",
    "<h1 id=\"st-h1\">' . $e($ttl) . '</h1>' . $tpen . $badge . '</div>'\n"
    "        . '<div class=\"st-t\"><div class=\"st-mtw\"><div class=\"st-mtt\" role=\"heading\" aria-level=\"1\">' . $e($ttl) . '</div>' . $tpen . '</div>' . $tform . '<div class=\"st-mh\">")
sub(C,
    "    $ttl = SupportQueue::shortTitle($t); if ($ttl === '') $ttl = (string) $t['ticket_no'];",
    "    $ttl = SupportQueue::shortTitle($t); if ($ttl === '') $ttl = (string) $t['ticket_no'];\n"
    "    // #2563 (design #2487 B15): the title's pencil, beside the heading at both widths; its form asks the new title and why (kept on the thread, with Undo)\n"
    "    $ttWhy = $t['merged_into'] !== null ? 'It is merged into another ticket: rename that one' : '';\n"
    "    $tpen = '<button class=\"st-ic st-tpen\" type=\"button\" data-st=\"ttledit\" aria-controls=\"st-ttlform\"' . ($ttWhy !== '' ? ' disabled title=\"' . tv_w_e($ttWhy) . '\" aria-label=\"Change the title: ' . tv_w_e($ttWhy) . '\"' : ' title=\"Change the title\" aria-label=\"Change the title\"') . '><svg class=\"i\" viewBox=\"0 0 24 24\" aria-hidden=\"true\"><path d=\"M4 20h4L19 9l-4-4L4 16z\"/></svg></button>';\n"
    "    $tform = $ttWhy !== '' ? '' : '<div class=\"st-rf st-ttf\" id=\"st-ttlform\" role=\"group\" aria-label=\"Change the title\" hidden><label for=\"ttl-v\">Title <span class=\"st-hint\">(a few words; at most ' . SupportRun::titleMax() . ' characters. The subject stays as it was sent)</span></label>'\n"
    "        . '<input id=\"ttl-v\" maxlength=\"' . SupportRun::titleMax() . '\" value=\"' . tv_w_e($ttl) . '\" autocomplete=\"off\" data-spell><label for=\"ttl-why\">Why (kept on the thread)</label><input id=\"ttl-why\" autocomplete=\"off\" data-spell>'\n"
    "        . '<p class=\"ak-note\" data-st-ttl hidden></p><div class=\"row\"><button class=\"st-b fill\" type=\"button\" data-st=\"ttlapply\">Save title</button><button class=\"st-b\" type=\"button\" data-st=\"ttlcancel\">Cancel</button></div></div>';")
# the thread says a title change in people's words (the PM's design condition on #2563): "Sam changed the title from "…" to "…" (why: …)"; the raw line stays in its fold
sub(C,
    "        // B1: a moment written in a line (a ruling's \"when\", ISO in UTC)",
    "        if (preg_match('/^Applied \\(page, (.+?)\\): set_field: Title: \"(.*)\" to \"(.*)\"(?: \\(why: (.*)\\))?$/su', $text, $tm)) $text = $tm[1] . ' changed the title from \"' . $tm[2] . '\" to \"' . $tm[3] . '\"' . (($tm[4] ?? '') !== '' ? ' (why: ' . $tm[4] . ')' : '');   // #2563: in people's words (PM's design condition)\n"
    "        elseif (preg_match('/^Applied \\(page, (.+?)\\): undo: line #\\d+: title back to \"(.*)\" \\(was: \"(.*)\"\\)(?: \\(why: (.*)\\))?$/su', $text, $tm)) $text = $tm[1] . ' changed the title back from \"' . $tm[3] . '\" to \"' . $tm[2] . '\" (Undo' . (($tm[4] ?? '') !== '' ? '; why: ' . $tm[4] : '') . ')';\n"
    "        // B1: a moment written in a line (a ruling's \"when\", ISO in UTC)")
# CSS: desktop hides the phone's title row; the form spans the grid above the two columns; on the phone it sits under the title
sub(C,
    ".st-ttl{display:flex;align-items:center;gap:.7rem;margin:0 0 .8rem}",
    ".st-ttl{display:flex;align-items:center;gap:.7rem;margin:0 0 .8rem}.st-mtw{display:none}.st-ttf{grid-column:1/-1;border:1px solid var(--st-edge);border-radius:.3rem;box-sizing:border-box;min-width:0}.st-ttf label{display:block;font-weight:600;margin:.3rem 0 .2rem}.st-ttf label .st-hint{font-weight:400;color:var(--st-meta);white-space:normal}.st-ttf input{width:100%;max-width:40rem;box-sizing:border-box}.st-ttf .row{margin-top:.5rem}")
sub(C,
    ".st-ttl{display:none}.st-mtt{display:block;order:-1;margin:.2rem .5rem 0;",
    ".st-ttl{display:none}.st-mtw{display:flex;align-items:center;gap:.3rem;order:-1}.st-mtw .st-tpen{margin:.2rem .5rem 0 0}.st-ttf{order:-1;margin:0 3px;align-self:stretch;width:auto}.st-mtt{display:block;flex:1;min-width:0;margin:.2rem .5rem 0;")
# the script: open, Cancel, Esc, and Save title through the one applier (a reason, then the page reloads with the new title)
sub(C,
    "        . 'var te=$(\"[data-st=tieredit]\");",
    "        . '$$(\"[data-st=ttledit]\").forEach(function(tb){if(tb.getAttribute(\"aria-disabled\")===\"true\"||!$(\"#st-ttlform\"))return;tb.addEventListener(\"click\",function(){pane(\"#st-ttlform\",true);var v=$(\"#ttl-v\");if(v&&v.select)v.select();});});'   // #2563 (B15)\n"
    "        . 'var ttc=$(\"[data-st=ttlcancel]\");if(ttc)ttc.addEventListener(\"click\",function(){pane(\"#st-ttlform\",false);var p=$$(\"[data-st=ttledit]\");for(var i=0;i<p.length;i++)if(p[i].offsetParent){p[i].focus();break;}});'\n"
    "        . 'var tta=$(\"[data-st=ttlapply]\");if(tta)tta.addEventListener(\"click\",function(){var b=this,v=need(\"#ttl-v\",\"Write the new title first.\",\"[data-st-ttl]\");if(v===null)return;var w=need(\"#ttl-why\",\"Say why: it is kept on the thread.\",\"[data-st-ttl]\");if(w===null)return;one(b,{type:\"set_field\",field:\"title\",value:v,reason:w},\"Title changed.\",\"[data-st-ttl]\");});'\n"
    "        . '[\"#ttl-v\",\"#ttl-why\"].forEach(function(s){var f=$(s);if(f)f.addEventListener(\"input\",function(){var x=$(\"[data-st-ttl]\");if(x)x.hidden=true;});});'\n"
    "        . 'var te=$(\"[data-st=tieredit]\");")
sub(C,
    "[\"#st-dwform\",\"#st-tierform\",\"#st-rl\"].forEach(",
    "[\"#st-dwform\",\"#st-tierform\",\"#st-rl\",\"#st-ttlform\"].forEach(")

# ---- the tab reads the title (C4, moved here from 3b): only for a login that reads the ticket in full; else its number; no access(): its number
sub('website/admin/support-ticket.php',
    "tv_admin_start('backoffice', 'Support ticket', '', null, []);",
    "// #2563 (C4, from 3b): the tab is the ticket's title for a login that reads it in full, else its number alone (fails closed: no access(), no title)\n"
    "$tab = 'Support ticket';\n"
    "if ($t) { $full = method_exists('SupportQueue', 'access') && SupportQueue::access($pdo, $t) === 'full'; $st = $full ? SupportQueue::shortTitle($t) : ''; $tab = $st !== '' ? $st . ' · ' . (string) $t['ticket_no'] : 'Support ticket ' . (string) $t['ticket_no']; }\n"
    "tv_admin_start('backoffice', $tab, '', null, []);")

# ---- FAQ (R16)
F = 'app/ui/faq/180-work-queue/0160-support-ticket-page-layout.md'
sub(F, " The browser tab showing the title is coming. Changing a title with a pencil and a reason, with Undo, is coming.",
    " The browser tab shows the same title. The pencil beside it changes the title: see \"How do I change a support ticket's title?\".")
(root / 'app/ui/faq/180-work-queue/0165-support-ticket-title.md').write_text(
    "### How do I change a support ticket's title?\n"
    "If you work on the team and can see the whole ticket, press the pencil beside its title, at the top of its page. Write the new title, a few words "
    "that say what the ticket is about (at most 90 characters, so it always shows whole), and say why. Press Save title.\n\n"
    "The new title is the page's heading, its browser tab and its row in the Support queue, and Find a ticket finds it by either title. The subject "
    "stays as it was sent.\n\n"
    "**What has happened** keeps a line with the old title, the new one and your reason, with Undo. Undo, with its own reason, brings the old title "
    "back; if the title was changed again since, undo the later change first.\n\n"
    "A private ticket shows its title only to the people who can see it; everyone else sees its number, in the tab too. A ticket merged into "
    "another one can't be renamed: rename the one it was merged into.\n\n"
    "Staff only: this is the team's page.\n")
print('applied')
