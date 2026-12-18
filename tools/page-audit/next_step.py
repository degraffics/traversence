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
