#!/usr/bin/env python3
"""R24's no-dialogs scan for rules_check's no_dialogs check (support ticket rules-no-dialogs-prose; moves 918, 972).

Finds real browser dialog calls only: alert(, confirm( and prompt( as JavaScript, wherever JavaScript runs:
  - .js / .mjs files, outside their comments and string literals;
  - <script> blocks and inline on*="…" handlers / href="javascript:…" in .html files and in a .php file's HTML;
  - JavaScript a PHP string or heredoc emits: a <script> block or on* handler inside it, or a call that reads as code
    ('confirm(' right after the string's start, an operator or bracket, window., return, void or await).
Words inside PHP or JS strings and comments ("couldn't confirm (waiting…", "Tier 4 to confirm (#628)") are prose, never a call,
and PHP's own code (->confirm(), ::prompt()) is not JavaScript. A dialog function's own definition is not a call.
"""
import re

NAMES = ('alert', 'confirm', 'prompt')
CALL = re.compile(r'(?<![\w$.:>\\])(?:window\s*\.\s*)?(alert|confirm|prompt)\s*\(')   # in JS code
TIGHT = re.compile(r'(?<![\w$.:>\\])(window\s*\.\s*)?(alert|confirm|prompt)\(')        # in emitted text: no space before "("
CODE_WORDS = ('return', 'void', 'await', 'typeof', 'else', 'do')
REGEX_AFTER = set('(,=:[!&|?{};+-*%<>~^') | {'', 'return', 'typeof', 'case', 'do', 'else', 'in', 'of', 'void', 'yield', 'await',
                                             'delete', 'throw', 'new'}
SCRIPT = re.compile(r'<script\b([^>]*)>', re.I)
SCRIPT_END = re.compile(r'</script\s*>', re.I)
ATTR = re.compile(r'\b(?:on[a-z]+\s*=\s*|href\s*=\s*)\\?(["\'])(.*?)\\?\1', re.I | re.S)


def _str_end(t, i, end, q):
    j = i + 1
    while j < end:
        c = t[j]
        if c == '\\':
            j += 2
            continue
        if c == q:
            return j + 1, j
        if c == '\n' and q != '`':
            return j, j
        j += 1
    return end, end


def _regex_end(t, i, end):
    j, cls = i + 1, False
    while j < end:
        c = t[j]
        if c == '\\':
            j += 2
            continue
        if c == '\n':
            return j
        if cls:
            cls = c != ']'
        elif c == '[':
            cls = True
        elif c == '/':
            j += 1
            while j < end and (t[j].isalnum() or t[j] == '_'):
                j += 1
            return j
        j += 1
    return end


def _template(t, i, end, code, emb):
    s = i
    while i < end:
        if t[i] == '\\':
            i += 2
        elif t[i] == '`':
            emb.append((s, i))
            return i + 1
        elif t.startswith('${', i):
            emb.append((s, i))
            i = _js(t, i + 2, end, code, emb, brace=True)
            s = i
        else:
            i += 1
    emb.append((s, end))
    return end


def _js(t, i, end, code, emb, brace=False):
    """Lexes JS in t[i:end]: code runs go to code, string and template text to emb. With brace, stops after the closing } of ${…}."""
    depth, last, cs = 0, '', i
    while i < end:
        c = t[i]
        if c in '"\'':
            code.append((cs, i))
            j, close = _str_end(t, i, end, c)
            emb.append((i + 1, close))
            i = cs = j
            last = '"'
        elif c == '`':
            code.append((cs, i))
            i = cs = _template(t, i + 1, end, code, emb)
            last = '`'
        elif t.startswith('//', i) or t.startswith('<!--', i):
            code.append((cs, i))
            j = t.find('\n', i, end)
            i = cs = end if j < 0 else j
        elif t.startswith('/*', i):
            code.append((cs, i))
            j = t.find('*/', i + 2, end)
            i = cs = end if j < 0 else j + 2
        elif c == '/' and last in REGEX_AFTER:
            code.append((cs, i))
            i = cs = _regex_end(t, i, end)
            last = '/'
        elif c.isalnum() or c in '_$':
            j = i
            while j < end and (t[j].isalnum() or t[j] in '_$'):
                j += 1
            last, i = t[i:j], j
        else:
            if brace and c == '{':
                depth += 1
            elif brace and c == '}':
                if depth == 0:
                    code.append((cs, i))
                    return i + 1
                depth -= 1
            if not c.isspace():
                last = c
            i += 1
    code.append((cs, end))
    return end


def _html(t, s, e, code, emb):
    """HTML in t[s:e]: <script> bodies and on*/javascript: attribute values are JS; the rest is page text."""
    i = s
    while i < e:
        m = SCRIPT.search(t, i, e)
        stop = m.start() if m else e
        for a in ATTR.finditer(t, i, stop):
            v0, v1 = a.start(2), a.end(2)
            if a.group(0).lower().lstrip().startswith('href'):
                k = re.match(r'\s*javascript:', t[v0:v1], re.I)
                if not k:
                    continue
                v0 += k.end()
            _js(t, v0, v1, code, emb)
        if not m:
            return
        close = SCRIPT_END.search(t, m.end(), e)
        body_end = close.start() if close else e
        typ = re.search(r'\btype\s*=\s*\\?["\']?([^"\'\s>\\]+)', m.group(1), re.I)
        if not typ or re.search(r'javascript|module|ecmascript', typ.group(1), re.I):
            _js(t, m.end(), body_end, code, emb)
        i = close.end() if close else e


def _php(t, code, emb):
    """A .php file: its HTML (PHP islands blanked) is scanned as HTML; its PHP strings and heredocs are emitted text."""
    html = list(t)
    i, n = 0, len(t)

    def blank(a, b):
        for k in range(a, b):
            if html[k] != '\n':
                html[k] = ' '

    while i < n:
        j = t.find('<?', i)
        if j < 0:
            break
        i = j + 2
        if t.startswith('php', i):
            i += 3
        elif t.startswith('=', i):
            i += 1
        while i < n:
            c = t[i]
            if t.startswith('?>', i):
                i += 2
                break
            if c in '\'"`':
                k, close = _str_end_php(t, i, c)
                emb.append((i + 1, close))
                i = k
            elif t.startswith('<<<', i):
                h = re.match(r'<<<[ \t]*(["\']?)([A-Za-z_]\w*)\1\r?\n', t[i:])
                if not h:
                    i += 3
                    continue
                body = i + h.end()
                stop = re.compile(r'^[ \t]*' + re.escape(h.group(2)) + r'(?![\w])', re.M).search(t, body)
                emb.append((body, stop.start() if stop else n))
                i = stop.end() if stop else n
            elif t.startswith('//', i) or (c == '#' and not t.startswith('#[', i)):
                k = i
                while k < n and t[k] != '\n' and not t.startswith('?>', k):
                    k += 1
                i = k
            elif t.startswith('/*', i):
                k = t.find('*/', i + 2)
                i = n if k < 0 else k + 2
            else:
                i += 1
        blank(j, i)
    _html(''.join(html), 0, n, code, emb)


def _str_end_php(t, i, q):
    j, n = i + 1, len(t)
    while j < n:
        if t[j] == '\\':
            j += 2
        elif t[j] == q:
            return j + 1, j
        else:
            j += 1
    return n, n


def _is_definition(t, m_end):
    """confirm(x) { … }: a method or function body, not a call."""
    depth, k, n = 1, m_end, len(t)
    while k < n and depth:
        depth += {'(': 1, ')': -1}.get(t[k], 0)
        k += 1
    rest = t[k:k + 40].lstrip()
    return rest.startswith('{') or rest.startswith('=>')


def find(name, text):
    """[(line, dialog name)] for every real dialog call in file `name`."""
    code, emb = [], []
    low = name.lower()
    if low.endswith(('.js', '.mjs')):
        _js(text, 0, len(text), code, emb)
    elif low.endswith(('.html', '.htm')):
        _html(text, 0, len(text), code, emb)
    elif low.endswith('.php'):
        _php(text, code, emb)
    else:
        return []
    hits = {}
    mask = [' ' if ch != '\n' else '\n' for ch in text]
    for a, b in code:
        mask[a:b] = text[a:b]
    mask = ''.join(mask)
    for a, b in code:
        for m in CALL.finditer(mask, a, b):
            if re.search(r'\bfunction\s*$', mask[max(0, m.start() - 40):m.start()]) or _is_definition(mask, m.end()):
                continue
            hits[m.start(1)] = m.group(1)
    seen = set()
    while emb:
        a, b = emb.pop()
        if (a, b) in seen or b <= a:
            continue
        seen.add((a, b))
        sub_code, sub_emb = [], []
        _html(text, a, b, sub_code, sub_emb)      # a <script> or an on* handler inside the string
        for c0, c1 in sub_code:      # matched on the code run alone: the "<script>" before it is not code (its ">" is no ->)
            for m in CALL.finditer(text[c0:c1]):
                if not _is_definition(text, c0 + m.end()):
                    hits[c0 + m.start(1)] = m.group(1)
        emb.extend(e for e in sub_emb if e != (a, b))
        for m in TIGHT.finditer(text, a, b):
            before = text[a:m.start()].rstrip()
            word = re.search(r'(\w+)$', before)
            if m.group(1) or not before or not word and before[-1] not in '"\'' or word and word.group(1) in CODE_WORDS:
                if not _is_definition(text, m.end()):
                    hits[m.start(2)] = m.group(2)
    return sorted((text.count('\n', 0, p) + 1, fn) for p, fn in hits.items())
