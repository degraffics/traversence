"""No dead ends (Jason, 2026-12-18 ~18:20 UTC: "no gos have steps included to resolve failed instances. no deadends!"; decisions/0184 §5's note; R26 for process).

Every refusal a gate tool prints (send.py, package_gate, map_check, rules_check, playbook_check, checkout, layover) ends with "Next: <the concrete step
that resolves it>". add(msg, tool) appends it: the first pattern below that matches the message, else the tool's own step. A message that already
carries a "Next:" is left as it is. tools/rules-tests/test_no_dead_ends.py triggers each refusal and asserts the line.
"""
import re

SEND_RUN = 'then run send.py again with the same zip'
PATTERNS = [
    # package_gate
    (r'out of scope', 'take the named files out of the zip, or widen release.json "scope" only if the ticket covers them; ' + SEND_RUN),
    (r'removals', 'add "prior_ruling" naming the ADR the removal carries out (the Tier 4 executive\'s Prior Ruling Check recorded on the ticket); ' + SEND_RUN),
    (r'missing tests', 'add the test file under tools/*-tests/ and list it in release.json "tests" (or give "no_tests_reason"); ' + SEND_RUN),
    (r'missing evidence', 'write release.json "evidence": what was run or read and what it showed; ' + SEND_RUN),
    (r'runtime paths', 'make the code read the data from code live keeps (not app/migrations/, handoffs/, tools/ or design/); ' + SEND_RUN),
    (r'stale base', 'pull the mirror, rebuild the named files on the newest live copy, set the note to "built on Sync: <its time>"; ' + SEND_RUN),
    # map_check items
    (r'^path manifest', 'add the section to app/admin/manifests.php in the zip (R14), or correct module/section in the map; run map_check.py again'),
    (r'^path table|^data table|CREATE TABLE', 'create the table in code live keeps, or name the delivered migration in the map\'s "migration"; run map_check.py again'),
    (r'^path |^data file|is not on live or in the zip', 'put the file in the zip or fix its path in the map; run map_check.py again'),
    (r'^reuse|^new ', 'fix the "file:function" reference (reuse[] = on live, new[] = in the zip); run map_check.py again'),
    (r'^done_when|done_when|tool .* is not in', 'complete the Done-when item (page, account, width, element, expected, stage, tool in check-tools.json); run map_check.py again'),
    (r'^map', 'write the map from the template (python3 tools/page-audit/map_check.py --template) to handoffs/<ticket>-map.json; run map_check.py again'),
    # rules_check
    (r'placement', 'fill the map\'s placement {module, aos_workspace, quote}: the AOS §8 workspace this section belongs to, its module from releases/rules.json "placement", and 20+ characters of that workspace\'s own line; run rules_check.py again'),
    (r'public_page', 'fill the map\'s public_page {pages_entry, menu, quote}: its row in site-audit/pages.md and its decisions/0114 menu; run rules_check.py again'),
    (r'signed in|live-read', 'add a Done-when run by a live-read tool (signed in as the test Executive for an /admin page) to the map; run rules_check.py again'),
    (r'width 390|390', 'add a Done-when at width 390 to the map; run rules_check.py again'),
    (r'browser dialogs', 'replace the dialog with data-confirm / TvAsk.gate / TvAsk.say (R24) in the named file; ' + SEND_RUN),
    (r'manifest step', 'add a manifest step ("<module>/<section>") to the map\'s path: an admin page is a section in app/admin/manifests.php; run rules_check.py again'),
    (r'must fill', 'fill the named map field as the message says; run rules_check.py again'),
    (r'no change kind', 'add the steps (manifest, page, endpoint, migration) or "kinds" to the map; run rules_check.py again'),
    # playbook_check
    (r'dead end|next step|owner|time to|back_to|sub_class|ends_when|route', 'edit the named step in releases/support-queue-playbooks.json so the result has its next step, owner and time; run playbook_check.py again'),
    (r'roster', 'use a role name from the roster (decisions/0180) in releases/support-queue-playbooks.json; run playbook_check.py again'),
    (r'tool', 'name an existing tool in check-tools.json, a repo tool, or list it as to_build, in the step; run playbook_check.py again'),
    # send.py
    (r'sent before', 'rename the zip (a new name per release) and run send.py again'),
    (r'not under app/', 'take the named files out of the zip (they belong in this repo); ' + SEND_RUN),
    (r'"switch"', 'set release.json "switch" to a switch that exists on live or in the zip; ' + SEND_RUN),
    (r'done_when|Done when|Done-when', 'fix release.json "done_when" as named (a page and the words it shows, or a test file); ' + SEND_RUN),
    (r'PRE-STAGE', 'fix the named cause in the zip; ' + SEND_RUN),
    (r"isn't add-only|add-only", 'rewrite the migration as additive (a new migration file, not an edit to a table); ' + SEND_RUN),
    (r'data_reason', 'add release.json "data_reason" (decisions/0162); ' + SEND_RUN),
    (r'build-requests|held for the Founder|team_ticket', 'open or ask for the ticket on the queue through the Project Manager (support-queue thread); add "team_ticket" to release.json if it is the agent\'s brief; ' + SEND_RUN),
    (r"zip's name", 'rename the zip with letters, digits, "." "_" and "-" only; run send.py again'),
    (r'No release\.json|valid JSON', 'put a valid release.json (title, why, proposals, switch) at the zip\'s top; ' + SEND_RUN),
    (r'release\.json has', 'fix the release.json field named; ' + SEND_RUN),
    (r'files; a release carries', 'split the release into releases that each fit, the later ones named in release.json "more"; send the first'),
    (r'zip check', 'read the zip check\'s report above, fix the named file, rebuild; ' + SEND_RUN),
    (r'delivery log', 'check the repo is writable and deliveries/ is current (git pull); ' + SEND_RUN),
    (r'in the inbox already', 'merge the open inbox PR, or rename the zip; run send.py again'),
    (r'Check-out|claimed|claim|checked out|held by', 'wait for the holder\'s release or ask the Project Manager on the ticket thread to transfer the claim (0184 §4); ' + SEND_RUN),
    (r'the door', 'fix every reason listed above; ' + SEND_RUN),
    (r'--out', 'give --out an empty or new directory; run layover.py again'),
]
FALLBACK = {
    'send': 'fix what the refusal names, ' + SEND_RUN,
    'package_gate': 'fix what the refusal names in release.json or the zip; ' + SEND_RUN,
    'map_check': 'fix the named item in handoffs/<ticket>-map.json; run map_check.py again',
    'rules_check': 'fix the named rule\'s field in the map; run rules_check.py again',
    'playbook_check': 'fix the named step in releases/support-queue-playbooks.json; run playbook_check.py again',
    'checkout': 'ask the holder on the ticket thread, or wait for its release; ' + SEND_RUN,
    'layover': 'fix what the refusal names; run layover.py again',
}


def step(msg, tool='send'):
    s = str(msg)
    for pat, nxt in PATTERNS:
        if re.search(pat, s, re.I | re.M):
            return nxt
    return FALLBACK.get(tool, FALLBACK['send'])


def add(msg, tool='send'):
    """The message with its "Next:" step (left alone when it has one)."""
    s = str(msg)
    return s if 'Next:' in s else s.rstrip().rstrip('.') + '. Next: ' + step(s, tool) + '.'


# ------------------------------------------------------------------ a refused handover's Next, by its reason code (#2397)
#
# release_send.py's record on the ticket and refusal_reasons.py look a step up here by code, never by words in a message. Worded for a handover:
# the builder pushes to the PR's branch and never runs send.py. The words are design/2397/words.md's (approved at Design, move 21562);
# refusal_reasons.py holds each code's headline, facts and command. {stem}, {pr} and {ticket} are the release's.

BUILDER, PM, TIER4, SM = 'the builder', 'the Project Manager', 'the Tier 4 executive', 'the session manager'
# moves 21474 and 21475 (builder, Tier 4), 21482 as amended by 21500 (Project Manager and session manager: Resolving's windows from the record)
TIME = {BUILDER: '15 minutes (Critical), 30 minutes (Urgent), 2 hours (Due), 8 hours (Routine).',
        TIER4: '30 minutes (Critical), 2 hours (Urgent), 1 day (Due or Routine).'}
WINDOW = '45 minutes (Critical), 2 hours (Urgent), 1 day (Routine). If the ticket is Due: by its due date, or 1 day if none is set.'
WAITS = 'A step that waits counts its time from the ticket record of the step before it, or from the Sync it waits for.'


def time_line(owner, counted_from='', name_owner=False, condition=''):
    """The one time line. counted_from: what it counts from, when the owner's own rule doesn't say."""
    if not counted_from and owner not in TIME:
        counted_from = 'this record'
    return 'Time allowed%s%s%s: %s' % (' for ' + owner if name_owner else '', ', ' + condition if condition else '',
                                       ', counted from ' + counted_from if counted_from else '', TIME.get(owner, WINDOW))


HANDOVER_JSON = 'releases/handover/{stem}.json'
SAME = 'The zip is unchanged, so its Build and Tier 4 records still count.'
NEW = 'The new zip needs new Build records, and a new Tier 4 record where one is required.'
MERGES = "the builder merges main into PR #{pr}'s branch and pushes"
RETRY = MERGES + '. ' + SAME
PUSH_NEW = 'the builder pushes the new zip to PR #{pr}. ' + NEW
IF_CHANGED = 'If the zip changed: ' + PUSH_NEW
CLOSING = {'Z': 'Then ' + PUSH_NEW, 'P': 'Then the builder pushes to PR #{pr}. ' + SAME, '': ''}   # Z: the zip changes; P: it stays the same
SYNC_LINE = ('If a file is rebuilt: before pushing, the builder ends "note" in ' + HANDOVER_JSON + ' with "built on Sync: YYYY-MM-DD HH:MM UTC", '
             'the time of the Sync it was rebuilt on.')
SYNC_LINE_SURE = ('Before pushing, the builder ends "note" in ' + HANDOVER_JSON + ' with "built on Sync: YYYY-MM-DD HH:MM UTC", '
                  'the time of the Sync the file was rebuilt on.')
RESEND = ['This release was sent before but not merged, so its handover files are no longer on the branch.',
          "Before any push: the builder merges main into the branch and, if deliveries/README.md conflicts, takes main's copy.",
          'Before changing the zip or its json: the builder also removes releases/inbox/{stem}.zip and deliveries/{stem}.json, makes '
          "deliveries/README.md the same as main's, and adds releases/handover/{stem}.zip and {stem}.json again.",
          'The handover zip and json are in git, in the commit before "Release {stem}.zip: sent by release-send.yml".']
WHEN_DONE = ['When all are done: ' + MERGES + ', with the new zip if it changed.',
             'A changed zip needs new Build records, and a new Tier 4 record where one is required. If it is unchanged, its Build and Tier 4 records still count.']

BY_CODE = {}


def _code(code, owner, step, after=(), several=(), end='', then=None, rebuilds=False, counted_from='', later=()):
    """after: the lines of a one-reason record, in the order they are done; '[Sync]', '[Sync, sure]', '[Closing]' and '[Then]' stand for the shared
    lines. several: what stays of them when there are other reasons. end: the closing line (CLOSING). then: the second owner's step (owner, step,
    condition, counted from). counted_from: what the first step's time counts from, when it waits. later: (owner, counted from[, condition]) of a
    step inside `after` that waits."""
    BY_CODE[code] = {'owner': owner, 'step': step, 'after': list(after), 'several': list(several), 'end': end, 'then': then, 'rebuilds': rebuilds,
                     'counted_from': counted_from, 'later': list(later)}


_FIRST = 'If this release goes first: the Project Manager asks %s, on its own ticket, to release %s'
_OTHER = 'If another goes first: after its Sync, the builder rebuilds each file listed on the newest live copy.'
_ONCE = '. Once it is released, ' + RETRY
_ONE_CHANGED = 'If one has changed: the builder rebuilds it on the newest live copy.'
_FREED = "the ticket record that the %s is released, or from the other release's Sync"
_BY_SYNC = "that Sync, as the byte-check record on that release's ticket names it, or from the record that it was withdrawn"
_WHICH = 'say on this ticket which release goes first'

_code('in-flight/claim', PM, _WHICH, [_FIRST % ('each session listed', 'the file') + _ONCE, _OTHER, '[Sync]', IF_CHANGED],
      [_FIRST % ('each session listed', 'the file') + '.', _OTHER], rebuilds=True, later=[(BUILDER, _FREED % 'file')])
_code('in-flight/sent', BUILDER, 'wait for its Sync, then rebuild each file listed on the newest live copy',
      ['[Sync, sure]', '[Closing]', 'If the other release is withdrawn instead: ' + RETRY],
      ["The builder's time for this reason counts from " + _BY_SYNC + '.', 'If the other release is withdrawn instead: nothing more to do for this reason.'],
      'Z', rebuilds=True, counted_from=_BY_SYNC)
_code('in-flight/released', BUILDER, "check whether each file listed has changed on live since this zip's Sync (command below)",
      ['If none has changed: ' + RETRY, _ONE_CHANGED, '[Sync]', IF_CHANGED],
      ['If none has changed: nothing more to do for this reason.', _ONE_CHANGED], rebuilds=True)
_code('in-flight/unread', BUILDER, "run the command below and write the holder's name on this ticket",
      ['If the command finds no holder now: ' + RETRY, '[Then]', _FIRST % ('the holder', 'the file') + _ONCE, _OTHER, '[Sync]', IF_CHANGED],
      ['If the command finds no holder now: nothing more to do for this reason.', '[Then]', _FIRST % ('the holder', 'the file') + '.', _OTHER],
      then=(PM, _WHICH, 'if there is a holder', "the builder's ticket record naming the holder"), rebuilds=True, later=[(BUILDER, _FREED % 'file')])
_code('claimed', PM, _WHICH, [_FIRST % ('each session listed', 'its claim') + _ONCE, _OTHER, '[Sync]', IF_CHANGED],
      [_FIRST % ('each session listed', 'its claim') + '.', _OTHER], rebuilds=True, later=[(BUILDER, _FREED % 'claim')])
_code('unclaimed', BUILDER, 'claim each part listed (command below)', ['Then ' + RETRY])
_code('stale-mirror', BUILDER, "merge main into PR #{pr}'s branch and push", ['The next run reads the newest live copy.', SAME], ['The next run reads the newest live copy.'])
_code('stale-copy', BUILDER, "rebuild each file listed on the newest live copy, with only this release's changes", ['[Sync, sure]', '[Closing]'], end='Z', rebuilds=True)

_MEANT = ('If the removal is meant: the builder says so on this ticket, and the Tier 4 executive records a Prior Ruling Check there. Then the builder names '
          'what is removed in "drops" in ' + HANDOVER_JSON)
_MEANT_ONE = ' and pushes. The zip is unchanged, but the removal needs a Tier 4 record.'
_MEANT_MANY = '. The removal needs a Tier 4 record, even if the zip is unchanged.'
_COMMA = " A question with a comma in it can't be named there: the builder puts it back in this release."
_REMOVAL_TIMES = [(TIER4, "the builder's ticket record", 'if a removal is meant'), (BUILDER, 'the record of that check')]
_code('drop/name', BUILDER, 'put back what is listed', [_MEANT + _MEANT_ONE], [_MEANT + _MEANT_MANY], 'Z', later=_REMOVAL_TIMES)
_code('drop/faq', BUILDER, 'put each question back', [_MEANT + _MEANT_ONE + _COMMA], [_MEANT + _MEANT_MANY + _COMMA], 'Z', later=_REMOVAL_TIMES)

_FITS = 'If every call has been checked and fits: the builder names the function in "callers_checked" in ' + HANDOVER_JSON
_code('broken-caller', BUILDER, 'keep the old arguments working, or change the callers in this zip', [_FITS + ' and pushes. ' + SAME], [_FITS + '.'], 'Z')
_code('new-failure', BUILDER, 'correct each place listed', end='Z')
_code('migration', BUILDER, 'add the reason to release.json as "data_reason", and name anything it drops under "removes"', end='Z')
_code('service-lists', BUILDER, 'write the lists again (commands below) and put the ones it changes in the zip', end='Z')
_code('faq-file', BUILDER, 'move each new question to its own file under app/ui/faq/', end='Z')

_OTHER_TICKET = 'If another ticket was named: the builder puts it in release.json and in "ticket" in ' + HANDOVER_JSON
_ITS_OWN = 'That ticket needs its own start, Planning, design and Build records, and a Tier 4 record where one is required.'
_code('ticket', PM, 'reopen the ticket, or say on it which open ticket this release belongs to',
      ['If it was reopened: ' + RETRY, _OTHER_TICKET + ', and pushes the new zip to PR #{pr}. ' + _ITS_OWN], [_OTHER_TICKET + '. ' + _ITS_OWN],
      later=[(BUILDER, "the Project Manager's ticket record")])
_code('named-test', BUILDER, 'run each test listed (command below) and correct what fails',
      ['If only the test changed: the builder pushes it to PR #{pr}. ' + SAME, IF_CHANGED])

_WRONG_PLAN = 'If release.json has the wrong name: the builder corrects it there'
_WRONG_DW = "If the ticket's Done when has the wrong name: the builder says so on this ticket, and the Project Manager corrects it there"
_code('missing-tests', BUILDER, "add each test file listed to PR #{pr}'s branch, under tools/<area>-tests/",
      ['[Closing]', _WRONG_PLAN + ' and pushes the new zip. ' + NEW, _WRONG_DW + '. Then ' + RETRY], [_WRONG_PLAN + '.', _WRONG_DW + '.'], 'P',
      later=[(PM, "the builder's ticket record"), (BUILDER, "the Project Manager's ticket record")])

_MARKS = "The test can also print checks that fail on live without this zip. They don't stop this release: the command marks the new ones."
_code('chain-test/fails', BUILDER, 'run the test (command below) and correct each new failing check', [_MARKS, '', '[Closing]'], [_MARKS], 'Z')
# a check live runs is missing or skipped with the zip (#2423, move 21857): nothing failed, so it isn't called failing
_MARKS_GONE = _MARKS.replace('the new ones.', 'the ones that do.')
_GONE = "A missing check runs on live but not with this zip. A skipped one needs a tool that wasn't found: the test's output names it."
_code('chain-test/fails, gone', BUILDER, 'run the test (command below) and correct what keeps each check listed from running and passing',
      [_MARKS_GONE, '', '[Closing]', _GONE + ' If the command marks none: ' + RETRY], [_MARKS_GONE, _GONE], 'Z')
# the test stopped before it named a check (moves 21555 to 21558): there is nothing to mark, so the line about live is left out
_STOPS = 'If the test stops without the zip too: the builder says so on this ticket, and the session manager corrects the test.'
_code('chain-test/fails, stopped', BUILDER, 'run the test (command below) and correct what stops it', ['[Closing]', _STOPS + ' Then ' + RETRY], [_STOPS], 'Z',
      later=[(SM, "the builder's ticket record"), (BUILDER, "the session manager's ticket record")])
_code('chain-test/not-run', SM, "find out why the workflow couldn't run it, and put that right", ['Then ' + RETRY], later=[(BUILDER, "the session manager's ticket record")])

_code('out-of-scope', BUILDER, 'take each file listed out, or add it to "scope" in release.json if the ticket covers it', end='Z')
_code('runtime-paths', BUILDER, 'make the code read its data from a file or table that is on live, not from migrations, handoffs, tools or design', end='Z')
_code('stale-base', BUILDER, 'rebuild each file listed on the newest live copy', ['[Sync, sure]', '[Closing]'], end='Z', rebuilds=True)
_NO_RULING = 'If no decision covers it: the Tier 4 executive says so on this ticket, and the builder leaves the file in place.'
_code('removals', TIER4, 'record a Prior Ruling Check on this ticket, naming the decision the removal carries out',
      ['[Then]', _NO_RULING, 'In both cases, the builder then pushes the new zip to PR #{pr}. ' + NEW], ['[Then]', _NO_RULING],
      then=(BUILDER, 'add that decision to release.json as "prior_ruling"', 'if a decision covers the removal', "the Tier 4 executive's ticket record"))
_code('failure-no-ticket', BUILDER, 'make the code open a ticket at each line listed, with {intake}', ['The log line may stay.', '[Closing]'], ['The log line may stay.'], 'Z')
_code('not-site-path', BUILDER, "take each file listed out of the zip; tests and notes go on PR #{pr}'s branch", end='Z')
_code('not-add-only', BUILDER, 'write the change as a new column or table', end='Z')
_code('data-reason', BUILDER, 'add the reason to release.json as "data_reason"', ['[Closing]', 'Changing live data always needs a Tier 4 record.'],
      ['Changing live data always needs a Tier 4 record.'], 'Z')
_code('wrong-database', BUILDER, "take the table out of the migration and add the change in code, in that table's own database", end='Z')

_MAP_AFTER = ['If only the map changed: the builder pushes it to PR #{pr}. ' + SAME, IF_CHANGED]
_code('map/item', BUILDER, 'run the command below and correct each item listed, in the map or in the zip', _MAP_AFTER)
_OTHER_MAP = 'If release.json names another path: the builder corrects "map" there'
_code('map/no-file', BUILDER, "add it to PR #{pr}'s branch as handoffs/{ticket}-map.json", ['[Closing]', _OTHER_MAP + ' and pushes the new zip. ' + NEW], [_OTHER_MAP + '.'], 'P')
_code('rules', BUILDER, 'run the command below and correct what it names, in the map or in the zip', _MAP_AFTER)

# G1 (move 21441): a step the builder can do, true before and after #2398
_NONE_CHANGED = ('If none has changed: the builder ends "note" in ' + HANDOVER_JSON + ' with "built on Sync: YYYY-MM-DD HH:MM UTC", the time of the newest Sync')
_code('base-not-provable', BUILDER, 'check whether any file in the zip has changed on live since its own Sync (command below)',
      [_NONE_CHANGED + ', and pushes. ' + SAME, _ONE_CHANGED, '[Sync]', IF_CHANGED], [_NONE_CHANGED + '.', _ONE_CHANGED], rebuilds=True)
_code('no-sync-time', BUILDER, 'end "note" in ' + HANDOVER_JSON + ' with "built on Sync: YYYY-MM-DD HH:MM UTC", the time of the Sync the zip was built on', end='P')
_code('no-scope', BUILDER, 'add "scope" to release.json: the files or folders the ticket covers', end='Z')
_code('no-tests', BUILDER, 'add "tests" to release.json, or "no_tests_reason" saying why there can be none', end='Z')
_code('no-map', BUILDER, 'add handoffs/{ticket}-map.json to PR #{pr}\'s branch and name it as "map" in release.json', end='Z')
_code('done-when', BUILDER, 'write "done_when" in release.json as a page and the words it shows, or a test; or say in "done_when_live" why only live can show it', end='Z')
_code('missing-evidence', BUILDER, 'add "evidence" to release.json: what was run or read, and what it showed', end='Z')
_code('switch', BUILDER, 'set "switch" in release.json to a switch on live or in the zip, or leave it empty', end='Z')
_code('name-used', BUILDER, 'give the zip and its json a new name that was never sent before (letters, digits, ".", "_" and "-")', end='P')
_code('too-many-files', BUILDER, 'split it into releases that each fit, and name the ones still to come in "more" in release.json', end='Z')
_code('release-json', BUILDER, 'put a valid release.json at the top of the zip; "more", if used, is a sentence naming what comes next', end='Z')
_TWICE = 'If it happens twice: the builder tells the session manager, who looks after the release tools.'
_code('delivery-log', BUILDER, "merge main into PR #{pr}'s branch and push", [SAME, _TWICE], [_TWICE])
_NO_TEAM = 'If release.json has no "team_ticket": the builder adds the ticket\'s number there'
_code('team-ticket', PM, "check that the ticket's brief is on the build list and isn't held for the Founder, and say so on this ticket",
      ['Once the brief may be built: if release.json already names the ticket in "team_ticket", ' + RETRY, _NO_TEAM + ' and pushes the new zip. ' + NEW],
      [_NO_TEAM + '.'], later=[(BUILDER, "the Project Manager's ticket record")])

_NO_BLOCK = 'If it prints no BLOCK: the builder says so on this ticket, and the Project Manager has this release wait on the ticket below.'
_TOOL_TICKET = {'new-ticket': 'A ticket was opened to fix the release tool: "{ticket_title}". Its number shows in the Work queue shortly.',
                'no-ticket': ('The ticket to fix the release tool couldn\'t be opened. Whatever the command prints, the Project Manager opens it: '
                              '"{ticket_title}".'),
               'open-ticket': 'A ticket to fix the release tool is already open: #{ticket_no} "{ticket_title}".'}
for _k, _t in _TOOL_TICKET.items():
    _code('unclassified/' + _k, BUILDER, 'run the command below and correct each BLOCK it prints',
          ['If it prints a BLOCK and the zip changes: ' + PUSH_NEW, "If it prints a BLOCK and the zip doesn't change: " + RETRY,
           _NO_BLOCK + ' Once that ticket is done, ' + RETRY, _t], [_NO_BLOCK, _t],
          later=[(PM, "this record to open that ticket, and from the builder's ticket record to have this release wait on it" if _k == 'no-ticket' else "the builder's ticket record"),
                 (BUILDER, 'the record that closes that ticket')])
