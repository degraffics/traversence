#!/usr/bin/env python3
"""Why a release was refused, in words that may be public (#2397; Jason, 2026-12-24: "Knowing why something fails is instrumental").

send.py and zipcheck.py print a refusal's full text where a session runs them, and that text can hold a private file's lines. The repository is
public, so release_send.py never publishes it. Instead, each refusal also calls add() with a code and a few named facts:

    refusal_reasons.add('new-failure', path='app/lib/X.php', line=12, rule='R01')

add() writes one JSON line to the file named by TV_REFUSALS, and does nothing without it. release_send.py reads the file (read()), keeps only facts
it can look up itself (verify()), and writes the ticket's record (render()) and the public log (log_lines()).

The rules:
  - No field is free text. A fact is a path, a name, a number, a rule's id, a commit or a test's check, and verify() finds each one in the zip, the
    PR, main or the mirror, with main's code. One it can't find is left out and says "not shown"; the reason's code stays.
  - A file's line, a test's output, a rule's message and an FAQ question are never passed.
  - The words are design/2397/words.md's, approved at Design (move 21562). Each code's step, owner and time are next_step.py's BY_CODE.
Tests: tools/workflow-tests/refusal_reasons_test.py.
"""
import json, os, re, shlex, subprocess, sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
from donewhen import LONGER  # noqa: E402
import next_step  # noqa: E402
import mirror_view  # noqa: E402  (sm-preflight-send-drift)
from next_step import BUILDER, BY_CODE, TIME, WAITS, time_line  # noqa: E402

ENV = 'TV_REFUSALS'
PLACES, ALL_PLACES = 8, 40   # places kept for one code, and in all; the rest are counted by code, so no code is lost
READ_MAX = 200000            # bytes of the file read back
RECORD_MAX = 2999            # release_send.record() cuts at 3,000
LONGEST_RUN = 59             # characters with no break, a comma after it included: a longer one makes the ticket's panel scroll sideways
CHAIN_TEST = 'tools/batch-tests/e2e_chain_test.php'
TOOLS = ('send.py', 'zipcheck.py')
MIRROR_DIRS = {'app/': 'sync-app/', 'website/': 'sync-storage/', 'trvgo/': 'sync-trvgo/'}

BELOW, UNCHECKED, MARKED = 'not shown (the command below shows it)', "not shown (it couldn't be checked)", 'not shown (the command below marks it)'
_HIDDEN = '|'.join(map(re.escape, (BELOW, UNCHECKED, MARKED)))   # the log prints no command, so it says only "not shown"
NONE_NAMED = 'none named (the test stopped first)'
HOW = {'missing': 'Missing with this zip', 'skipped': 'Skipped with this zip'}   # #2423: a check live runs and the zip's run doesn't; it has no FAIL line to look for

# ------------------------------------------------------------------ the codes: headline, facts, the command that shows the rest

_IN_FLIGHT = "another release that isn't live yet has the same file"
_UNCLASSIFIED = 'the check stopped it but gave no reason we can show (reason not classified)'
CODES = {
    # zipcheck.py
    'in-flight/claim': (_IN_FLIGHT, ['File: {path}', 'Part: {name}', 'Held by: {release}', 'Session: {session}', 'Held since: {since} UTC'], 'zipcheck'),
    'in-flight/sent': (_IN_FLIGHT + ' and goes first', ['File: {path}', 'Held by: {release}, already sent'], 'zipcheck'),
    'in-flight/released': ('another release had the same file, and has released it since',
                           ['File: {path}', 'Was held by: {release}', 'Session: {session}', 'Held since: {since} UTC', 'Released: {released} UTC'], 'onefile'),
    'in-flight/unread': (_IN_FLIGHT, ['File: {path}', 'Held by: ' + BELOW], 'zipcheck'),
    'claimed': ('another session has claimed this part', ['File: {path}', 'Part: {name}', 'Claimed by: {session}', 'Claimed since: {since} UTC'], 'zipcheck'),
    'unclaimed': ('the zip changes a part nobody claimed for it', ['File: {path}', 'Part: {name}'], 'claim'),
    'stale-mirror': ('a newer Sync landed while this check ran', ['Newest Sync: {sha}'], ''),
    'stale-copy': ('the zip would take out lines put live after it was built', ['File: {path}', 'Live lines it would take out: {count}'], 'zipcheck'),
    'drop/name': ('the zip removes something that is live', ['File: {path}', 'Removed: {name}'], 'zipcheck'),
    'drop/faq': ('the zip removes FAQ questions that are live', ['File: {path}', 'Questions removed: {count}'], 'zipcheck'),
    'broken-caller': ('live code still calls a function the old way', ['File: {path}', 'Function: {name}'], 'zipcheck'),
    'new-failure': ('the zip breaks a site rule', ['File: {path}, line {line}', 'Site check {rule}: {title}'], 'zipcheck'),
    'migration': ('a migration changes or removes data without saying so', ['File: {path}'], 'zipcheck'),
    'service-lists': ("the outside services' lists don't match their source", [], 'lists'),
    'faq-file': ('new FAQ questions must each have their own file', ['File: {path}', 'New questions: {count}'], 'zipcheck'),
    'ticket': ("release.json's ticket isn't open", [], ''),
    # send.py
    'named-test': ('a test this release names fails', ['Test: {test}'], 'test'),
    'missing-tests': ("a test this release names isn't in the repo", ['Test: {test}'], ''),
    'chain-test/fails': ('the end-to-end chain test fails with this zip', ['Test: {test}', 'New failing check: {check}'], 'chain'),
    'chain-test/not-run': ("the end-to-end chain test couldn't run", ['Test: {test}'], ''),
    'not-site-path': ("the zip has a file that isn't part of the site", ['File: {path}'], ''),
    'not-add-only': ('a migration changes a table instead of adding to it', ['File: {path}'], ''),
    'data-reason': ('a migration changes live data with no reason given', ['File: {path}'], ''),
    'wrong-database': ('a migration names a table that lives in another database', ['File: {path}'], ''),
    'done-when': ('release.json has no Done-when check that can run before live', [], ''),
    'switch': ("release.json names a switch that doesn't exist", [], ''),
    'name-used': ("the zip's name can't be used", [], ''),
    'too-many-files': ('the zip has more than 400 files', [], ''),
    'release-json': ("release.json is missing or can't be read", [], ''),
    'delivery-log': ("the release couldn't be written to the delivery log", [], ''),
    'team-ticket': ("this release isn't matched to an agent's brief that may be built", [], ''),
    'map/item': ("the integration map doesn't match the release", ['Map: {map}', 'Item: {item}'], 'map'),
    'map/no-file': ("the integration map isn't in the repo", ['Map: {map}'], ''),
    'no-map': ('the release changes a page and names no integration map', [], ''),
    'rules': ('the release misses a rule that applies to it', ['Map: {map}', 'Rule {item}: {title}'], 'rules'),
    # package_gate.py and rules_check.py
    'out-of-scope': ("the zip has a file outside this release's scope", ['File: {path}'], ''),
    'runtime-paths': ("the code reads a folder the live site doesn't keep", ['File: {path}, line {line}'], ''),
    'stale-base': ('a file in the zip has changed on live since it was built', ['File: {path}'], ''),
    'base-not-provable': ("the check couldn't tell whether live has changed since this zip was built", [], 'compare'),
    'no-sync-time': ("the handover doesn't say which Sync the zip was built on", [], ''),
    'removals': ('the release removes a file with no ruling behind it', ['File: {path}'], ''),
    'no-scope': ("release.json doesn't say which files the release may change", [], ''),
    'no-tests': ('release.json names no test', [], ''),
    'missing-evidence': ('release.json has no evidence', [], ''),
    'failure-no-ticket': ('a failure would only be logged, and no ticket would open', ['File: {path}, line {line}'], ''),
    # any exit with no code
    'unclassified/new-ticket': (_UNCLASSIFIED, [], 'zipcheck'),
    'unclassified/no-ticket': (_UNCLASSIFIED, [], 'zipcheck'),   # queue.py couldn't open it
    'unclassified/open-ticket': (_UNCLASSIFIED, [], 'zipcheck'),
}
# what a caller may add(), with the fields it may carry; land turns 'in-flight' and 'unclassified' into one of their forms
OPTIONAL = {('in-flight/claim', 'name')}   # a fact given only when it was found (move 22634: the functions that clash), never "not shown"
FIELDS = {'in-flight': ('path',), 'claimed': ('path', 'name'), 'unclaimed': ('path', 'name'), 'stale-mirror': ('sha',), 'stale-copy': ('path', 'count'),
          'drop/name': ('path', 'name'), 'drop/faq': ('path', 'count'), 'broken-caller': ('path', 'name'), 'new-failure': ('path', 'line', 'rule'),
          'faq-file': ('path', 'count'), 'runtime-paths': ('path', 'line'), 'failure-no-ticket': ('path', 'line'), 'named-test': ('test',),
          'missing-tests': ('test',), 'chain-test/fails': ('test', 'check', 'how'), 'chain-test/not-run': ('test',), 'map/item': ('map', 'item'),
          'map/no-file': ('map',), 'rules': ('map', 'item'), 'unclassified': ('tool', 'function')}
FIELDS.update({c: ('path',) for c in ('migration', 'not-site-path', 'not-add-only', 'data-reason', 'wrong-database', 'out-of-scope', 'stale-base', 'removals')})
FIELDS.update({c: () for c in CODES if c not in FIELDS and c.split('/')[0] not in ('in-flight', 'unclassified')})

_PRIVATE = "The full text is private. To read it, a session with the mirror runs this on PR #{pr}'s branch, with main merged in:"
_TEST_PRIVATE = ("The test's output is private. To read it, a session with the mirror runs this on PR #{pr}'s branch, with main merged in. "
                 'It needs the local test database (MariaDB, tools/test-db.json)')
_RERUN = 'python3 tools/page-audit/donewhen.py tests --zip {zip} --mirror "<mirror folder>" --test {tests}'
_COMPARE = 'git -C "<mirror folder>" diff --name-only "<commit of this zip\'s Sync>" origin/main'
COMMANDS = {
    'zipcheck': [_PRIVATE, 'python3 tools/page-audit/zipcheck.py {zip} --mirror "<mirror folder>" --session {me}{flags}'],
    'claim': ["To claim, the builder's session runs, once for each part:",
              'python3 tools/page-audit/checkout.py claim "<file>::<part>" --change --why "<why>" --ticket {ticket} --release {stem}.zip'],
    'lists': ["To write them, a session with the mirror runs these on PR #{pr}'s branch, with main merged in:",
              'python3 tools/page-audit/layover.py {zip} --mirror "<mirror folder>" --out "<empty folder>"',
              'php tools/page-audit/service-defs.php --write "<that folder>/app"'],
    'test': [_TEST_PRIVATE + ' and runs each test the way the release check does, its {limit} included:', _RERUN],
    'chain': [_TEST_PRIVATE + ', runs the test the way the release check does, with and without the zip, and marks each failing check that is new:', _RERUN],
    'chain, gone': [_TEST_PRIVATE + ', runs the test the way the release check does, with and without the zip, and marks each check that newly fails, is missing or is skipped:', _RERUN],
    'chain, stopped': [_TEST_PRIVATE + ' and runs the test the way the release check does, with and without the zip:', _RERUN],
    'map': [_PRIVATE, 'python3 tools/page-audit/map_check.py {map} --mirror "<mirror folder>" --zip {zip}'],
    'rules': [_PRIVATE, 'python3 tools/page-audit/rules_check.py {map} --mirror "<mirror folder>" --zip {zip}'],
    'onefile': ["To check, a session with a full, current copy of the mirror runs this. It prints a file's name only if it changed:", _COMPARE + ' -- {mirror_paths}'],
    'compare': ["To check, a session with a full, current copy of the mirror runs this. It prints every file that changed; look for the zip's files in the list:", _COMPARE],
    '': []}


# ------------------------------------------------------------------ where a refusal is made

def add(code, **fields):
    """One reason, as a JSON line in TV_REFUSALS (nothing without it). Never raises: a refusal is still a refusal when its reason can't be kept."""
    to = os.environ.get(ENV)
    if not to:
        return
    try:
        with open(to, 'a', encoding='utf-8') as f:
            f.write(json.dumps(dict(fields, code=code), default=str) + '\n')
    except (OSError, TypeError, ValueError):
        pass


def count():
    """How many reasons are in the file: refuse() looks, so a refusal that added none is known as one with no code."""
    try:
        with open(os.environ.get(ENV) or '', encoding='utf-8') as f:
            return sum(1 for _ in f)
    except OSError:
        return 0


def uncoded(tool, function=''):
    """A refusal with no code: it says so, and release_send.py's land job opens a ticket for the tool's missing code."""
    add('unclassified', tool=tool, function=function)


# ------------------------------------------------------------------ shape: what a reason may look like, before anything is looked up

_PATH = re.compile(r'(?!/)(?!.*(?:^|/)\.\.?(?:/|$))[A-Za-z0-9_][\w./-]{0,239}', re.A)
_INT = lambda v: isinstance(v, int) and not isinstance(v, bool) and 0 < v < 10 ** 6
_TEXT = lambda rx: (lambda v: isinstance(v, str) and bool(re.fullmatch(rx, v, re.A)))
SHAPE = {'path': lambda v: isinstance(v, str) and bool(_PATH.fullmatch(v)), 'line': _INT, 'count': _INT, 'more': _INT,
         'name': _TEXT(r"[A-Za-z_$][\w$]{0,79}|'[\w$ -]{1,79}'|\(top\)|\(the whole file\)"), 'rule': _TEXT(r'[A-Z][\w-]{0,29}'), 'sha': _TEXT(r'[0-9a-f]{7,40}'),
         'item': _TEXT(r'[\w ./:\[\]-]{1,160}'), 'check': lambda v: isinstance(v, str) and 0 < len(v) <= 400 and v.isprintable(),
         'tool': lambda v: v in TOOLS, 'how': lambda v: isinstance(v, str) and v in HOW, 'function': _TEXT(r'[A-Za-z_]\w{0,79}')}
SHAPE['test'] = SHAPE['map'] = SHAPE['path']


def read(text):
    """Pure: the well-formed reasons in a file's text, each once, in the order found: [{'code', fields…}]. A field of the wrong shape is left out alone;
    a line that isn't a known reason is dropped. PLACES a code and ALL_PLACES in all; a code's others are counted in its own {'code', 'more': n}."""
    seen, kept, more = set(), [], {}
    for raw in str(text or '')[:READ_MAX].splitlines():
        try:
            d = json.loads(raw)
        except (ValueError, RecursionError):
            continue
        if not isinstance(d, dict) or not isinstance(d.get('code'), str) or d['code'] not in FIELDS:
            continue
        code = d['code']
        if _INT(d.get('more')):
            more[code] = more.get(code, 0) + d['more']
            continue
        r = {'code': code}
        for k in FIELDS[code]:
            if k in d and (d[k] in (MARKED, NONE_NAMED) and k == 'check' or SHAPE[k](d[k])):
                r[k] = d[k]
        key = json.dumps(r, sort_keys=True)
        if key in seen:
            continue
        seen.add(key)
        if sum(x['code'] == code for x in kept) >= PLACES or (len(kept) >= ALL_PLACES and any(x['code'] == code for x in kept)):
            more[code] = more.get(code, 0) + 1
        else:
            kept.append(r)
    return kept + [{'code': c, 'more': min(n, 10 ** 6 - 1)} for c, n in more.items() if any(x['code'] == c for x in kept)]


def dump(reasons):
    return ''.join(json.dumps(r, sort_keys=True) + '\n' for r in reasons)


# ------------------------------------------------------------------ verify: each fact looked up again, with main's code

def _git(cwd, *a):
    p = subprocess.run(['git', '-C', cwd] + list(a), capture_output=True, text=True)
    return p.stdout if p.returncode == 0 else None


def chain_test_words(src):
    """Pure: every single-quoted PHP string in the chain test, as it prints (\\' and \\\\ undone)."""
    return {re.sub(r"\\(['\\])", r'\1', s) for s in re.findall(r"'((?:[^'\\]|\\.)*)'", src or '', re.S)}


def map_labels(m):
    """Pure: every item label map_check.judge() can give for this map."""
    out = {'map', 'map.path', 'map.data', 'map.reuse', 'map.new', 'map.done_when', 'done_when'}
    if not isinstance(m, dict):
        return out
    lst = lambda k: m.get(k) if isinstance(m.get(k), list) else []
    s = lambda d, k, dflt='': d.get(k, dflt) if isinstance(d, dict) else dflt
    for x in lst('path'):
        out.add('path %s %s' % (s(x, 'kind', None), str(s(x, 'name')).strip()))
    for x in lst('data'):
        out.add('data %s %s %s' % (s(x, 'kind', None), str(s(x, 'name')).strip(), s(x, 'access', None) if isinstance(x, dict) else ''))
    out |= {'reuse ' + str(x) for x in lst('reuse')}
    out |= {'new ' + (str(x.get('ref', '')).strip() if isinstance(x, dict) else str(x)) for x in lst('new')}
    out |= {'done_when[%d] %s' % (i, s(x, 'page')) for i, x in enumerate(lst('done_when'))}
    return {x.strip() for x in out}


class Facts:
    """What a refused release's facts are looked up in: its zip, the PR's head, main and the live mirror. head: the PR's head commit."""

    def __init__(self, zip_path, mirror, docs, head='', done_when=''):
        import zipfile
        self.mirror, self.docs, self.head, self.done_when = mirror, docs, head, done_when
        self.zip, self.names = {}, set()
        try:
            with zipfile.ZipFile(zip_path) as z:
                self.names = {n for n in z.namelist() if not n.endswith('/')}
                for n in self.names:
                    try:
                        if z.getinfo(n).file_size < 5000000:
                            self.zip[n] = z.read(n).decode('utf-8', 'replace')
                    except Exception:   # damaged, encrypted or packed in a way Python can't read: this file is left out, its name stays
                        pass
        except (OSError, zipfile.BadZipFile):
            pass
        self.zip_path, self._trees, self._changes = zip_path, {}, None

    def tree(self, ref):
        if ref not in self._trees:
            self._trees[ref] = set((_git(self.docs, 'ls-tree', '-r', '--name-only', ref) or '').splitlines()) if ref else set()
        return self._trees[ref]

    def _mirror_file(self, path):
        for a, b in MIRROR_DIRS.items():
            if path.startswith(a):
                return os.path.join(self.mirror, b + path[len(a):])
        return ''

    def live(self, path):
        rel = next((b + path[len(a):] for a, b in MIRROR_DIRS.items() if path.startswith(a)), '')   # the mirror's HEAD, never its working tree (sm-preflight-send-drift, move 2972 (a))
        return (mirror_view.read(self.mirror, rel) or '') if rel and self.mirror else ''

    def in_repo(self, path):
        return path in self.tree(self.head) or path in self.tree('origin/main')

    def show(self, path):
        for ref in (self.head, 'origin/main'):
            t = _git(self.docs, 'show', '%s:%s' % (ref, path)) if ref else None
            if t is not None:
                return t
        return ''

    def planned(self, path):
        """A path the release itself names (its release.json or its ticket's Done when): the reason can be that it is nowhere else (N3b)."""
        return bool(re.search(r'(?<![\w./-])%s(?![\w/-]|\.\w)' % re.escape(path), self.zip.get('release.json', '').replace('\\/', '/') + '\n' + self.done_when))

    def site_file(self, path):
        f = self._mirror_file(path)
        return path in self.names or bool(f and os.path.isfile(f)) or self.in_repo(path)

    def defines(self, path, name):
        import checkout, zipcheck
        if name in ('(top)', '(the whole file)'):
            return True
        for text in (self.zip.get(path, ''), self.live(path)):
            if name in zipcheck.named(path, text) or name in checkout.signatures(text):
                return True
        if self._changes is None:
            try:
                self._changes = {p: set(ns) for p, _k, ns in checkout.zip_changes(self.zip_path, self.mirror)}
            except Exception:   # an unreadable file: nothing more to look the name up in
                self._changes = {}
        return name in self._changes.get(path, set())

    def holds(self, r, field):
        """Whether main's code finds this fact."""
        import audit
        v, path = r[field], r.get('path', '')
        if field == 'path':
            return self.site_file(v) or (r['code'] == 'removals' and self.planned(v))
        if field in ('test', 'map'):
            return self.in_repo(v) or (r['code'] in ('missing-tests', 'map/no-file') and self.planned(v))
        if field == 'line':
            return bool(path) and v <= max(len(self.zip.get(path, '').splitlines()), len(self.live(path).splitlines()))
        if field == 'name':
            return bool(path) and self.defines(path, v)
        if field == 'rule':
            return v in audit.RULES
        if field == 'sha':
            return _git(self.mirror, 'cat-file', '-e', v + '^{commit}') is not None
        if field == 'item':
            if r['code'] == 'rules':
                return v in ('kinds', 'map') or v in rule_titles(self.docs)
            try:
                return v in map_labels(json.loads(self.show(r['map']))) if r.get('map') else v == 'map'
            except (ValueError, RecursionError):
                return v == 'map'
        if field == 'check':
            if v in (MARKED, NONE_NAMED):
                return True
            m = re.fullmatch(r'\[([^\]]+)\] (.+)', v)
            words = chain_test_words(_git(self.docs, 'show', 'origin/main:' + CHAIN_TEST))
            return bool(m) and m.group(1) in words and m.group(2) in words
        if field == 'function':
            return bool(r.get('tool')) and bool(re.search(r'^def %s\(' % re.escape(v), _git(self.docs, 'show', 'origin/main:tools/page-audit/' + r['tool']) or '', re.M))
        return field in ('count', 'tool', 'how')


def rule_titles(docs):
    """{rule id: its name} from main's releases/rules.json: its quote up to the first bracket or ": every …"."""
    try:
        rules = json.loads(_git(docs, 'show', 'origin/main:releases/rules.json') or '{}').get('rules') or []
    except ValueError:
        return {}
    out = {}
    for r in rules:
        t = re.split(r' \(|: every\b', str((r.get('source') or {}).get('quote') or ''))[0].strip().rstrip(':.')
        out[str(r.get('id'))] = t if len(t) <= 110 else t[:107].rsplit(' ', 1)[0] + ' …'
    return out


def verify(reasons, facts):
    """The reasons with only the facts main's code can find. A held-back check name says so; every other fact is simply left out here."""
    out, seen = [], set()
    for r in reasons:
        if 'more' in r:
            out.append(r)
            continue
        good = {'code': r['code']}
        for k in FIELDS[r['code']]:
            if k not in r:
                continue
            if facts.holds(dict(good, **{k: r[k]}), k):
                good[k] = r[k]
        if r['code'] == 'chain-test/fails':
            good.setdefault('check', MARKED)
        key = json.dumps(good, sort_keys=True)
        if key not in seen or r['code'] in ('chain-test/fails',):   # two held-back checks are two places
            seen.add(key)
            out.append(good)
    return out


def bare(reasons):
    """The reasons when their facts couldn't be looked up: the codes alone, once each, and which tool has no code for a refusal."""
    out = []
    for r in reasons:
        x = {'code': r['code'], **({'tool': r['tool']} if r.get('tool') in TOOLS else {})}
        if x not in out:
            out.append(x)
    return out


# ------------------------------------------------------------------ the words

def _fill(s, v):
    return re.sub(r'\{(\w+)\}', lambda m: str(v[m.group(1)]) if m.group(1) in v else m.group(0), s)


def _up(s):
    return s if s.startswith('release.json') else s[0].upper() + s[1:]


def _long(v):
    return any(len(run) > LONGEST_RUN for run in re.split(r'[ -]', v))


class _Record:
    """One refused release's words. reasons: [{'code', facts…}], codes as in CODES; rel: stem, pr, ticket, key, rc, me, flags, resend, intake."""

    def __init__(self, reasons, rel):
        self.rel = dict(rel, zip=('releases/inbox/' if rel.get('resend') else 'releases/handover/') + rel['stem'] + '.zip')
        self.rel.setdefault('intake', "SupportIntake::receive('system', …)")
        self.groups, self.extra = {}, {}
        for r in reasons:
            if 'more' in r:
                self.extra[r['code']] = self.extra.get(r['code'], 0) + r['more']
            else:
                self.groups.setdefault(r['code'], []).append(r)

    # a code's own parts

    def stopped(self, code):
        return code == 'chain-test/fails' and any(r.get('check') == NONE_NAMED for r in self.groups[code])

    def form(self, code):
        """'' or which of the chain test's other words fit: it stopped, or a check is missing or skipped with the zip (#2423)."""
        return ', stopped' if self.stopped(code) else ', gone' if any(r.get('how') for r in self.groups[code]) else ''

    def next(self, code):
        return BY_CODE[code + self.form(code)]

    def head(self, code):
        if self.form(code) == ', gone' and all(r.get('how') for r in self.groups[code]):   # nothing failed, so it isn't called failing
            return "the end-to-end chain test doesn't run every check with this zip"
        return CODES[code][0]

    def shown(self, code, r, hidden=None):
        """The values a line of facts is filled with: what couldn't be checked, or is too long for the page, says so."""
        hidden = hidden or (BELOW if CODES[code][2] in ('zipcheck', 'test', 'map', 'rules') else UNCHECKED)
        v = dict(self.rel)
        for k in re.findall(r'\{(\w+)\}', ' '.join(CODES[code][1])):
            v[k] = r.get(k, hidden)
            if k in ('path', 'test', 'map', 'item', 'check', 'name') and k in r and _long(str(r[k])):
                v[k] = MARKED if k == 'check' else hidden
        return v

    def fact_lines(self, code, r, hidden=None):
        """An unknown value takes its place alone: no "UTC" after a time that isn't shown."""
        lines = [x.replace('New failing check', HOW[r['how']], 1) if r.get('how') else x for x in CODES[code][1]]   # #2423: nothing failed, so it isn't called failing
        lines = [x for x in lines if not any(code == c and '{%s}' % k in x and k not in r for c, k in OPTIONAL)]
        return [re.sub(r'(not shown(?: \([^)]*\))?) UTC$', r'\1', _fill(x, self.shown(code, r, hidden))) for x in lines]

    def one_line(self, code, r, hidden=None):
        """A place on one line: 'app/lib/X.php, held by <release> (<session>), since <time> UTC'."""
        out = ''
        for i, x in enumerate(self.fact_lines(code, r, hidden)):
            label, _, value = x.partition(': ')
            if i == 0:
                out = value
            elif label == 'Session':
                out += ' (%s)' % value
            elif label in ('Held since', 'Claimed since'):
                out += ', since ' + value
            else:
                bare = label in ('Held by', 'Was held by', 'Released', 'Claimed by', 'Part', 'Function', 'Removed')
                out += ', ' + label[0].lower() + label[1:] + (' ' if bare else ': ') + value
        return out

    def facts(self, code):
        rs, extra = self.groups[code], self.extra.get(code, 0)
        rest = len(rs) - 4 + extra if len(rs) > 4 else extra
        tail = ['- and %d more like these' % rest] if rest else []
        if code == 'chain-test/fails':   # one test, then one line for each check
            return [self.fact_lines(code, rs[0])[0]] + [self.fact_lines(code, r)[1] for r in rs[:4]] + tail
        if len(rs) == 1 and not rest:
            return self.fact_lines(code, rs[0])
        return ['- ' + self.one_line(code, r) for r in rs[:4]] + tail if CODES[code][1] else []

    def commands(self, codes):
        out, done = [], set()
        for code in codes:
            kind = CODES[code][2] + self.form(code)
            if not kind or kind in done:
                continue
            done.add(kind)
            rs = self.groups[code][:4]
            tests = list(dict.fromkeys(shlex.quote(r['test']) if r.get('test') else '"<test file>"' for r in rs))
            paths = list(dict.fromkeys(self.mirror_path(r.get('path', '')) for r in rs))
            v = dict(self.rel, limit='time limit' if any(r.get('test') in LONGER for r in rs) else '120-second limit', tests=' --test '.join(tests), mirror_paths=' '.join('"%s"' % p for p in paths),
                     map=shlex.quote(rs[0]['map']) if rs[0].get('map') else '"<map file>"',
                     flags=''.join(' %s %s' % (f, shlex.quote(x)) for f, x in self.rel.get('flags') or []))
            out += [''] + [_fill(x, v) for x in COMMANDS[kind]]
        return out

    @staticmethod
    def mirror_path(path):
        for a, b in MIRROR_DIRS.items():
            if path.startswith(a):
                return b + path[len(a):]
        return '<file>'

    def lines(self, code, lines, alone):
        """A code's after lines, the shared ones filled in."""
        n, out = self.next(code), []
        v = dict(self.rel, **{k: x for k, x in self.groups[code][0].items() if k in ('ticket_title', 'ticket_no')})
        for x in lines:
            if x == '[Then]':
                owner, step, cond, since = n['then']
                out += [''] * alone + ['Then, %s%s: %s.' % (cond + ', ' if cond else '', owner, _fill(step, v))] + ([time_line(owner, since), ''] if alone else [])
            else:
                out.append(_fill({'[Sync]': next_step.SYNC_LINE, '[Sync, sure]': next_step.SYNC_LINE_SURE, '[Closing]': next_step.CLOSING[n['end']]}.get(x, x), v))
        return out

    # the record

    def last(self, *more):
        return ['', 'Release: %s.zip, PR #%s' % (self.rel['stem'], self.rel['pr'])] + list(more) + [self.rel['key']]

    def resend(self):
        return [''] + [_fill(x, self.rel) for x in next_step.RESEND] if self.rel.get('resend') else []

    def one(self):
        code = next(iter(self.groups))
        n, facts = self.next(code), self.facts(code)
        after = list(n['after'])
        if n['end'] and '[Closing]' not in after:
            after = ['[Closing]'] + after
        after = self.lines(code, after, True) + [''] * bool(n['later']) + [time_line(o, since, True, *cond) for o, since, *cond in n['later']]
        if after and after[0]:
            after = [''] + after
        return '\n'.join(['Not sent: %s.' % self.head(code), 'Next, %s: %s.' % (n['owner'], _fill(n['step'], self.rel)), time_line(n['owner'], n['counted_from'])]
                         + ([''] + facts if facts else []) + self.resend() + after + self.commands([code])
                         + self.last('Reason code: %s (exit %d)' % (code, self.rel.get('rc', 1))))

    def several(self, limit):
        codes = sorted(self.groups, key=lambda c: self.next(c)['owner'] == BUILDER)   # who isn't the builder first; then as the check found them
        n, first = len(codes), {}
        for i, c in enumerate(codes, 1):
            first.setdefault(self.next(c)['owner'], []).append(i)
        who = ' '.join('Next, %s: %s%s.' % (o, _reasons(ns), ', in one push' if o == BUILDER and len(ns) > 1 else '') for o, ns in first.items())

        def top(whole):
            """Lines 1 and 2, then one time line an owner: those of line 2, and others only when a reason shown whole gives them a step."""
            owners, waits = {o: '' for o in first}, False
            for c in whole:
                x = self.next(c)
                for o, _since, *cond in ([(x['then'][0], '')] if x['then'] else []) + x['later']:
                    waits = True
                    owners.setdefault(o, cond[0] if cond else '')
                waits = waits or bool(x['counted_from'])
            return ['Not sent, %d reasons. The first: %s.' % (n, self.head(codes[0])), who] \
                + [time_line(o, '' if o in first or o in TIME else 'the step before it', len(owners) > 1, cond) for o, cond in owners.items()] + ([WAITS] if waits else [])

        def listed(i, most=99):
            """The reasons not shown whole: their number, headline, code and owner."""
            rest = codes[i:]
            if not rest:
                return []
            owners = {self.next(c)['owner'] for c in rest}
            alone = ', %sfor %s' % ('all ' if len(rest) > 1 else '', next(iter(owners))) if len(owners) == 1 else ''
            out = ['', '%d more reason%s%s. %s' % (len(rest), '' if len(rest) == 1 else 's', alone, 'The full text has the details.' if any(CODES[c][2] for c in rest)
                                                  else 'Their details come with the next check.')]
            for j, c in enumerate(rest[:most], i + 1):
                x = self.next(c)
                out.append('%d. %s (%s)%s' % (j, _up(self.head(c)), c, '. Next, %s: %s.' % (x['owner'], _fill(x['step'], self.rel)) if x['owner'] != BUILDER
                                              else '' if len(owners) == 1 else ', for ' + BUILDER))
            return out + (['- and %d more reasons' % (len(rest) - most)] if len(rest) > most else [])

        rebuilt = [_fill(next_step.SYNC_LINE, self.rel)] if any(self.next(c)['rebuilds'] for c in codes) else []
        close = self.resend() + [''] + rebuilt + [_fill(x, self.rel) for x in next_step.WHEN_DONE]
        whole = [['', '%d. %s (%s)' % (i, _up(self.head(c)), c), 'Next, %s: %s.' % (self.next(c)['owner'], _fill(self.next(c)['step'], self.rel))]
                 + self.facts(c) + self.lines(c, self.next(c)['several'], False) for i, c in enumerate(codes, 1)]
        for k in range(n, -1, -1):   # as many whole reasons as fit
            t = '\n'.join(top(codes[:k]) + [x for w in whole[:k] for x in w] + listed(k) + close + self.commands(codes) + self.last())
            if len(t) <= limit:
                return t
        for k in range(n, 0, -1):    # not one whole reason fits: as many headlines as do, and the first command only
            t = '\n'.join(top([]) + listed(0, k) + close + self.commands([c for c in codes if CODES[c][2]][:1]) + self.last())
            if len(t) <= limit:
                return t
        return '\n'.join(top([]) + self.last())


def _reasons(ns):
    if len(ns) == 1:
        return 'reason %d' % ns[0]
    if len(ns) == 2:
        return 'reasons %d and %d' % tuple(ns)
    if ns == list(range(ns[0], ns[-1] + 1)):
        return 'reasons %d to %d' % (ns[0], ns[-1])
    return 'reasons %s and %d' % (', '.join(map(str, ns[:-1])), ns[-1])


def render(reasons, rel, limit=RECORD_MAX):
    """The ticket's record. Its last line is the key cmd_next finds a refused head by, never cut."""
    r = _Record(reasons, rel)
    t = r.one() if len(r.groups) == 1 else r.several(limit)
    if len(t) > limit:   # a very long release name: the first lines, then what the next run finds the record by
        code = next(iter(r.groups))
        t = '\n'.join(['Not sent: %s.' % r.head(code), 'Next, %s: %s.' % (r.next(code)['owner'], _fill(r.next(code)['step'], r.rel))] + r.last())
    if len(r.groups.get('in-flight/sent', [])) > 1:   # several sent releases hold it
        for a, b in (('wait for its Sync', 'wait for the last of their Syncs'), ('If the other release is withdrawn instead', 'If all are withdrawn instead'),
                     ('the record that it was withdrawn', 'the record that the last of them was withdrawn')):
            t = t.replace(a, b)
    return t


def log_lines(reasons, rel):
    """The public log's lines: what and where, one line a place. 'in-flight' and 'unclassified' have no form yet in the send job."""
    r = _Record(reasons, rel)
    n, places = len(r.groups), sum(map(len, r.groups.values())) + sum(r.extra.values())
    out = ['PR #%s (%s.zip) not sent (exit %d), %d reason%s%s' % (rel['pr'], rel['stem'], rel.get('rc', 1), n, '' if n == 1 else 's', ', %d places' % places if places > n else '')]
    for code, rs in r.groups.items():
        for x in rs:
            if code == 'in-flight':
                line = x.get('path') or 'file not shown'
            else:
                line = _UNCLASSIFIED if code == 'unclassified' else re.sub(_HIDDEN, 'not shown', r.one_line(code, x, 'not shown')) or r.head(code)
            out.append('  %s: %s' % (code, line))
        if r.extra.get(code):
            out.append('  %s: and %d more like these' % (code, r.extra[code]))
    return out + ['Next: on ticket #%s, https://traversence.com/admin/config/control?tab=development#wq-%s' % (rel['ticket'], rel['ticket'])]


def ticket_title(reason):
    """The words of the ticket opened for a refusal with no code: the tool, and its function when main's file has it."""
    tool = reason.get('tool') or 'send.py'
    return 'A refusal in %s %shas no reason code' % (tool, reason['function'] + '() ' if reason.get('function') else '')
