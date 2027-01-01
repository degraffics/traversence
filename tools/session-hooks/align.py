#!/usr/bin/env python3
"""Session alignment hooks (queue ticket #2276, move 20505; the senior CEO, 2026-12-18: "alignment is enforced by the harness and the site, not by memory").

Run by .claude/settings.json for every cloud session on this repo:

    align.py start   SessionStart: the session's ticket and the rules it works under, read from code (the ticket list, releases/rules.json,
                     tools/page-audit/rules-brief.json), printed into its context.
    align.py pre     PreToolUse (Bash): refuses a push or a live-site action outside the gated tools. Allowed: send.py, queue.py, support_move.py
                     (and the other tools/page-audit scripts), and `git push` of a claude/ branch for a PR. Refused: a push to main or any
                     other branch, a write to main through the GitHub API (contents, git refs, merges), a mutating request to the live site.
                     A script run through bash, sh, source or . is read and its lines checked the same way, one level of nesting deep; a script
                     that can't be read is refused (sm-hook-script-gap). So are a heredoc or here-string into a shell, `bash < file` and a
                     script run by its path (./x.sh, by its shebang); commands piped into a shell are refused (sm-hook-heredoc-gap).
    align.py stop    Stop: refuses to end a turn that changed something (a dirty tree, or commits not in origin/main) unless this session recorded
                     on its ticket (releases/support-moves.json by support_move.py record, or queue-moves.json, on origin/main) after the change.

Only cloud sessions are held to it (CLAUDE_CODE_REMOTE=true, not GitHub Actions: the PM's runs have their own gates). The words and lists are in
releases/rules.json "session_hooks". A hook that breaks fails open and says so on stderr: it never leaves a session stuck.
Hook input is JSON on stdin; a refusal is exit 2 with the reason on stderr (the harness shows it to the session). Tests: tools/rules-tests/test_session_hooks.py.
"""
import json, os, re, shlex, subprocess, sys, time

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.normpath(os.path.join(HERE, '..', '..'))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'page-audit'))


def cfg(root=ROOT):
    try:
        return json.load(open(os.path.join(root, 'releases', 'rules.json'), encoding='utf-8')).get('session_hooks') or {}
    except (OSError, ValueError):
        return {}


def held(env):
    """Only a cloud session, not a GitHub Actions run, is held to the hooks."""
    return env.get('CLAUDE_CODE_REMOTE') == 'true' and not env.get('GITHUB_ACTIONS')


def session_id(env, given=''):
    s = (env.get('CLAUDE_CODE_REMOTE_SESSION_ID') or given or '').replace('cse_', 'session_')
    return s


def git(root, *a, timeout=20):
    r = subprocess.run(['git', '-C', root] + list(a), capture_output=True, text=True, timeout=timeout)
    return r.returncode, r.stdout.strip()


# One place for a role's parameters (move 20507, h1/h2): every hook reads them here and falls back to the generic gates. h2 adds the merged role
# source (the playbook roster, TaskCall::RULES, TeamRunner::ruleData and DesignGate::ROLES) at releases/roles.json; nothing else changes.
ROLES_FILE = os.path.join('releases', 'roles.json')
GENERIC = {'role': 'generic', 'tier': None, 'tools': None, 'areas': None, 'budget': None,
           'outputs': ['a record on its support ticket (support_move.py record)'], 'escalation': 'the Project Manager, on the ticket\'s thread'}


def role_of(env):
    """The session's role: QUEUE_ROLE when its task names one (h2 reads it from the ticket task); '' is generic."""
    return (env.get('QUEUE_ROLE') or '').strip()


def role_params(role, root=ROOT):
    """{role, tier, tools (None: any), areas (None: any), budget, outputs, escalation} for a role; the generic gates when there is no role, no
    roles file yet, or the role isn't in it. A role's entry overrides only the keys it names."""
    p = dict(GENERIC)
    if not role:
        return p
    try:
        r = (json.load(open(os.path.join(root, ROLES_FILE), encoding='utf-8')).get('roles') or {}).get(role)
    except (OSError, ValueError):
        r = None
    if isinstance(r, dict):
        p.update({k: v for k, v in r.items() if k in p})
        p['role'] = role
    return p


# --------------------------------------------------------------------------------------------------------------- PreToolUse
def segments(command):
    """The simple commands in a shell line: heredoc bodies dropped (a body fed to a shell is kept as commands: sm-hook-heredoc-gap), split on
    ; && || | & and newlines outside quotes, $( ), backticks and bash -c "..." bodies read as commands of their own."""
    return [s for s, _ in split(command)]


def split(command):
    """segments() with, for each, whether its stdin is a pipe (it follows a single `|`)."""
    lines, skip, out = command.split('\n'), None, []
    for ln in lines:
        if skip is not None:
            if ln.strip() == skip[0]:
                skip = None
            elif skip[1]:
                out.append(ln)   # a heredoc into a shell: its body is the shell's commands
            continue
        m = heredoc_at(ln)
        if m:
            rest = ln[:m.start()] + ' ' + ln[m.end():]
            skip = (m.group(2), any(reads_stdin(t) for x, _ in split(rest) for t, _a, _w in commands(x)))
            ln = rest   # what follows the heredoc's word (`| bash`, `2>&1`) is still part of the line
        out.append(ln)
    text, segs, cur, q, i, piped, subs = '\n'.join(out), [], [], '', 0, False, []
    while i < len(text):
        c = text[i]
        end = subst_end(text, i) if q != "'" else None
        if not end and not q and text[i:i + 2] in ('<(', '>(') and (not i or text[i - 1] in ' \t;&|('):
            end = subst_end('$' + text[i + 1:], 0)   # sm-hook-compound-gap: a process substitution <( ) or >( ) runs its commands too
            end = end + i if end else None
        if end:   # sm-hook-subst-false: a $( ) is not a file; its commands are checked as their own, and it stands as one word in its segment
            subs.append(text[i + 2:end - 1]); cur.append(SUBST); i = end
            continue
        if q:
            cur.append(c)
            if c == q and text[i - 1] != '\\':
                q = ''
        elif c in '\'"':
            q = c; cur.append(c)
        elif c == '&' and (text[i - 1:i] == '>' or text[i + 1:i + 2] == '>'):
            cur.append(c)   # 2>&1, &>file: a redirection, not a command separator
        elif c == ';' and text[i + 1:i + 2] in (';', '&'):
            # sm-hook-eval-ceiling (move 2700): ;; ;& ;;& end a case arm, and the next arm's pattern (`website/*)`) is a pattern, not a command
            segs.append((''.join(cur), piped)); cur = []; piped = False
            i += 3 if text[i + 1:i + 3] == ';&' else 2
            i = arm_end(text, i)
            continue
        elif c in ' \t\n;' and case_in(''.join(cur)):
            segs.append((''.join(cur), piped)); cur = []; piped = False   # `case W in`: the first arm's pattern comes next
            i = arm_end(text, i + 1)
            continue
        elif c in ';\n' or (c in '&|' and text[i:i + 2] in ('&&', '||')) or c in '|&':
            segs.append((''.join(cur), piped)); cur = []
            piped = c == '|' and text[i:i + 2] != '||'
            if text[i:i + 2] in ('&&', '||'):
                i += 1
            elif text[i:i + 2] == '|&':
                i += 1   # |& pipes stderr too
        else:
            cur.append(c)
        i += 1
    segs.append((''.join(cur), piped))
    more = []
    for s, _ in segs:
        more += [(x, False) for x in re.findall(r'\$\(([^()]*)\)', s) + re.findall(r'`([^`]*)`', s)]
    res = [x for sub in subs for x in split(sub)]
    for s, pp in segs + more:
        s = s.strip().lstrip('(').rstrip(')').strip()
        if s:
            res.append((s, pp))
            try:
                tk = shlex.split(s)
            except ValueError:
                continue
            if len(tk) >= 3 and os.path.basename(tk[0]) in ('bash', 'sh', 'zsh') and tk[1] in ('-c', '-lc'):
                res += split(tk[2])
    return res


def case_in(cur):
    """sm-hook-eval-ceiling (move 2700): True when the text so far is `case WORD in` (after compound keywords), so a pattern comes next."""
    if not cur.rstrip().endswith('in'):
        return False
    try:
        tk = shlex.split(cur.strip().lstrip('('))
    except ValueError:
        return False
    while tk and tk[0] in COMPOUND_WORDS:
        tk = tk[1:]
    return len(tk) == 3 and tk[0] == 'case' and tk[2] == 'in'


def arm_end(text, i):
    """sm-hook-eval-ceiling (move 2700): at a place where bash reads a case arm's pattern (after `case W in`, `;;`, `;&`, `;;&`), the index just
    past the pattern's closing `)`, so the pattern isn't read as a command. i itself (nothing taken, read as before) for `esac`, or for anything
    that isn't a plain pattern: unquoted spaces other than around `|`, a newline, ; & < > or a $( ), <( ) or backtick, which could run something."""
    k = i
    while k < len(text) and text[k] in ' \t\n':
        k += 1
    if re.match(r'esac(?![\w.-])', text[k:k + 5]):
        return i
    j, q = k + (text[k:k + 1] == '('), ''
    while j < len(text):
        ch = text[j]
        if q:
            if ch == q and (q == "'" or text[j - 1] != '\\'):
                q = ''
        elif ch in '\'"':
            q = ch
        elif ch == '\\':
            j += 1
        elif ch == ')':
            pat = text[k:j]
            if j == k or '$(' in pat or '`' in pat or '<(' in pat or '>(' in pat:
                return i
            return j + 1
        elif ch in ' \t':
            before, after = text[k:j].rstrip(' \t'), text[j:].lstrip(' \t')
            if not (before.endswith('|') or after[:1] in ('|', ')')):
                return i
        elif ch in '\n;&<>`(':
            return i
        j += 1
    return i


SUBST = '$__SUBST__'   # what a $( ) reads as in its segment: a word that can't be worked out before it runs, like any other $ word


def subst_end(text, i):
    """sm-hook-subst-false: the index just past the `)` closing a command substitution `$(` at i, or None (not one, `$((` arithmetic, or
    unclosed, which is read as before)."""
    if text[i:i + 2] != '$(' or text[i:i + 3] == '$((' or (i and text[i - 1] == '\\'):
        return None
    depth, q, k = 1, '', i + 2
    while k < len(text):
        c = text[k]
        if q:
            if c == q and text[k - 1] != '\\':
                q = ''
        elif c in '\'"`':
            q = c
        elif c == '(':
            depth += 1
        elif c == ')':
            depth -= 1
            if not depth:
                return k + 1
        k += 1
    return None


def words(seg, strip=True):
    """A segment's words: redirections dropped, and (strip) the leading VAR=value and sudo/time/env/nohup/command/exec words dropped as
    before; layers() unwraps those and the other prefixes properly, with their options."""
    try:
        tk = shlex.split(seg)
    except ValueError:
        tk = seg.split()
    clean, k = [], 0
    while k < len(tk):   # redirections (2>&1, > file, >> file, &>x) are not arguments
        if re.match(r'^(\d*|&)>>?(&\d+|\S*)$', tk[k]) and tk[k] not in ('>', '>>'):
            pass
        elif tk[k] in ('>', '>>', '<', '0<', '<<<', '2>', '&>') and k + 1 < len(tk):
            k += 1
        elif re.match(r'^0?<(?!\()', tk[k]):   # <file, <<<word: stdin, not an argument (stdin_feed reads it)
            pass
        else:
            clean.append(tk[k])
        k += 1
    tk = clean
    while strip and tk and (re.match(r'^[A-Za-z_]\w*=', tk[0]) or os.path.basename(tk[0]) in ('sudo', 'time', 'env', 'nohup', 'command', 'exec')):
        tk = tk[1:]
    return tk


def heredoc_at(ln):
    """sm-hook-prefix-gap: the heredoc operator on a line (`<<WORD`, `<<-'WORD'`), or None. A here-string (`<<<`) is not a heredoc, and `<<`
    inside quotes is text: neither starts a body, so the lines after them are still checked."""
    for m in re.finditer(r"(?<!<)<<(?!<)-?\s*(['\"]?)([A-Za-z_][\w]*)\1", ln):
        before = ln[:m.start()]
        if before.count("'") % 2 == 0 and re.sub(r'\\.', '', before).count('"') % 2 == 0:
            return m
    return None


# sm-hook-prefix-gap: commands that run the command after them. Each maps to the options that take a value (as separate words).
PREFIX_OPTS = {
    'sudo': ('-u', '-g', '-C', '-D', '-h', '-p', '-r', '-t', '-U', '-T', '--user', '--group', '--chdir', '--host', '--prompt', '--role', '--type',
             '--other-user', '--command-timeout', '--close-from'),
    'env': ('-u', '-C', '-S', '--unset', '--chdir', '--split-string', '-a', '--argv0'),
    'nice': ('-n', '--adjustment'),
    'nohup': (),
    'stdbuf': ('-i', '-o', '-e', '--input', '--output', '--error'),
    'timeout': ('-s', '-k', '--signal', '--kill-after'),
    'time': ('-f', '-o', '--format', '--output'),
    'command': (),
    'exec': ('-a',),
    'xargs': ('-a', '-d', '-E', '-I', '-L', '-n', '-P', '-s', '--arg-file', '--delimiter', '--eof', '--replace', '--max-lines', '--max-args',
              '--max-procs', '--max-chars', '--process-slot-var'),
    'ionice': ('-c', '-n', '-p', '-P', '-u', '--class', '--classdata', '--pid', '--pgid', '--uid'),
    'chrt': (),
    'taskset': (),
    'unbuffer': (),
    'setsid': (),
    'flock': ('-w', '-E', '--timeout', '--conflict-exit-code'),
    'watch': ('-n', '-d', '--interval', '--differences'),
    'builtin': (),   # sm-hook-eval-ceiling: `builtin eval "…"` runs eval
}
FIND_EXEC = ('-exec', '-execdir', '-ok', '-okdir')


def inner(tk):
    """sm-hook-prefix-gap: the commands a prefix command runs, each as its words: `timeout 30 git push …` gives `git push …`, `env -i A=1 git …`
    gives `git …`, `xargs -n1 git push` gives `git push`, `find … -exec git push {} ;` gives `git push {}`. [] when tk runs nothing after it."""
    if not tk:
        return []
    cmd = os.path.basename(tk[0])
    if cmd == 'find':
        out, k = [], 1
        while k < len(tk):
            if tk[k] in FIND_EXEC:
                j = k + 1
                while j < len(tk) and tk[j] not in (';', '\\;', '+'):
                    j += 1
                if j > k + 1:
                    out.append(tk[k + 1:j])
                k = j
            k += 1
        return out
    if cmd not in PREFIX_OPTS:
        return []
    takes, k = PREFIX_OPTS[cmd], 1
    if cmd == 'env':
        while k < len(tk):
            a = tk[k]
            if a in ('-S', '--split-string') and k + 1 < len(tk):
                try:
                    return [shlex.split(tk[k + 1]) + tk[k + 2:]]   # env -S 'git push origin main': the string is split into words
                except ValueError:
                    return [tk[k + 1].split() + tk[k + 2:]]
            if a.startswith('-S') and len(a) > 2:
                return [a[2:].split() + tk[k + 1:]]
            if a.startswith('--split-string='):
                return [a.split('=', 1)[1].split() + tk[k + 1:]]
            if a == '--':
                k += 1; continue
            if a in takes and k + 1 < len(tk):
                k += 2; continue
            if a.startswith('-') or re.match(r'^[A-Za-z_]\w*=', a):
                k += 1; continue
            break
        return [tk[k:]] if k < len(tk) else []
    while k < len(tk):
        a = tk[k]
        if a == '--':
            k += 1; break
        if a in takes and k + 1 < len(tk):
            k += 2; continue
        if a.startswith('-') and len(a) > 1:
            k += 1; continue
        if cmd == 'sudo' and re.match(r'^[A-Za-z_]\w*=', a):
            k += 1; continue
        break
    if cmd in ('timeout',) and k < len(tk):
        k += 1   # the duration
    elif cmd in ('chrt',) and k < len(tk):
        k += 1   # the priority
    elif cmd in ('taskset',) and k < len(tk):
        k += 1   # the CPU mask
    elif cmd == 'flock' and k < len(tk):
        k += 1   # the lock file
        if k < len(tk) and tk[k] in ('-c', '--command') and k + 1 < len(tk):
            return [['sh', '-c', tk[k + 1]]]
    rest = tk[k:]
    if cmd == 'xargs' and not rest:
        rest = ['echo']
    while rest and re.match(r'^[A-Za-z_]\w*=', rest[0]):
        rest = rest[1:]
    return [rest] if rest else []


def layers(tk, added=False, _depth=0):
    """sm-hook-prefix-gap: [(tk, added)], tk first, then every command its prefixes run, unwrapped in turn (`sudo timeout 5 nice git push`
    gives all four); added is True under xargs or find -exec, whose commands get arguments the hook can't see before they run."""
    out = [(tk, added)]
    if _depth < 8:
        more = added or added_args(tk)
        for t in inner(tk):
            out += layers(t, more, _depth + 1)
    return out


OLD_STRIPPED = ('sudo', 'time', 'env', 'nohup', 'command', 'exec')   # words() dropped these before sm-hook-prefix-gap: not role-checked
ADDED_REFUSED = ('git', 'gh', 'curl', 'wget', 'http', 'https', 'xh', 'ssh', 'scp', 'sftp', 'ftp', 'rsync', 'lftp') + ('source', '.')


def commands(seg):
    """sm-hook-prefix-gap: [(tk, added, wrapper)] for a segment: the words as checked before (words()), then each command its prefixes run.
    wrapper is True for a prefix words() used to drop, which is not held to the role's tools (as before)."""
    out, seen, raw = [], [], words(seg, strip=False)
    while raw and re.match(r'^[A-Za-z_]\w*=', raw[0]):
        raw = raw[1:]
    base, todo = [(words(seg), False)] + layers(raw) + layers(words(seg))[1:], []
    for tk, added in base:   # sm-hook-compound-gap: each command also read with its compound keywords taken off, and that one unwrapped in turn
        todo.append((tk, added))
        u = unkeyword(tk)
        if u != tk:
            todo += layers(u, added)
            todo += [(t, a) for t0, a0 in layers(u, added) for t, a in [(unkeyword(t0), a0)] if t != t0 for t, a in layers(t, a)]
    for tk, added in todo:
        if tk and tk not in seen:
            seen.append(tk)
            out.append((tk, added, os.path.basename(tk[0]) in OLD_STRIPPED and bool(inner(tk))))
    return out


COMPOUND_WORDS = ('{', '}', '!', 'if', 'then', 'elif', 'else', 'fi', 'while', 'until', 'do', 'done', 'esac', 'coproc', ';;', ';&', ';;&')
FUNC_HEAD = r'^[A-Za-z_][\w.:-]*\(\)\{?$'


def unkeyword(tk):
    """sm-hook-compound-gap: the command a compound form's words put in front of: `{ git push …`, `if git …`, `then git …`, `do git …`,
    `! git …`, `f() { git …`, `function f { git …`, `case $x in a) git …`, `b) git …` (a case arm) all give `git …`. tk itself when none leads."""
    tk = tk0 = list(tk)
    for _ in range(32):
        if not tk:
            break
        t = tk[0]
        if t in COMPOUND_WORDS or re.match(FUNC_HEAD, t):
            tk = tk[1:]
        elif t == 'case':
            tk = tk[tk.index('in') + 1:] if 'in' in tk else []
        elif t == 'function' and len(tk) > 1:
            tk = tk[2:]
            if tk and tk[0] == '()':
                tk = tk[1:]
        elif len(tk) > 1 and tk[1] == '()' and re.match(r'^[A-Za-z_][\w.:-]*$', t):
            tk = tk[2:]
        elif t != ')' and re.match(r'^\(?[^()\s]*\)$', t):
            tk = tk[1:]   # a case arm's pattern: a) *) (x) — never a command's first word otherwise
        elif len(tk) < len(tk0) and re.match(r'^[A-Za-z_]\w*=', t):
            tk = tk[1:]   # sm-hook-eval-ceiling (move 3076): `do mod=${a%/*}` sets a variable; `do A=1 git …` runs git
        else:
            break
    return tk


def unparsed(tk):
    """sm-hook-compound-gap: a compound form the hook can't read once its keywords are off (`{git …`, `f(){git …`), or ''."""
    u = unkeyword(tk)
    if u and (re.match(r'^[{}].', u[0]) or re.match(r'^[A-Za-z_][\w.:-]*\(\)\{.', u[0])):
        return u[0]
    return ''


def split_reads(seg):
    """True when split() already reads this segment's `bash -c "…"` body as commands of their own (so check() doesn't read it twice)."""
    try:
        tk = shlex.split(seg)
    except ValueError:
        return False
    return len(tk) >= 3 and os.path.basename(tk[0]) in ('bash', 'sh', 'zsh') and tk[1] in ('-c', '-lc')


def shell_string(tk):
    """A shell's -c command string (`bash -ec "…"`, `sh -c '…'`), or None."""
    if not tk or os.path.basename(tk[0]) not in SCRIPT_SHELLS:
        return None
    for k in range(1, len(tk)):
        a = tk[k]
        if a.startswith('-') and not a.startswith('--') and 'c' in a[1:]:
            return tk[k + 1] if k + 1 < len(tk) else None
        if not a.startswith(('-', '+')):
            return None
    return None


def eval_strings(tk):
    """sm-hook-eval-ceiling (move 2661): the command text a word runs later, checked as commands: eval's words joined as bash joins them, trap's
    action (its first operand, when a signal follows), each alias's value. [] for any other command."""
    if not tk:
        return []
    cmd, rest = os.path.basename(tk[0]), tk[1:]
    if cmd == 'eval':
        rest = rest[1:] if rest[:1] == ['--'] else rest
        return [' '.join(rest)] if rest else []
    if cmd == 'trap':
        while rest and rest[0] in ('-l', '-p', '-lp', '-pl'):
            rest = rest[1:]
        rest = rest[1:] if rest[:1] == ['--'] else rest
        return [rest[0]] if len(rest) >= 2 and rest[0] != '-' else []
    if cmd == 'alias':
        return [a.split('=', 1)[1] for a in rest if re.match(r'^[^=\s/$`]+=', a)]
    return []


def dynamic_problem(tk):
    """sm-hook-eval-ceiling: inside an eval, trap or alias string, a word with $ is expanded and split again when it runs, so it can become any
    command or argument. A command whose name has $, or a push, API, network or shell command with a $ word, can't be checked: refused."""
    if not tk:
        return ''
    if '$' in tk[0] or '`' in tk[0]:
        return 'its command `%s` is worked out only when it runs' % tk[0][:40]
    cmd = os.path.basename(tk[0])
    if cmd in ADDED_REFUSED + SCRIPT_SHELLS + ('eval', 'trap', 'alias') and any('$' in t or '`' in t for t in tk[1:]):
        return '`%s` gets words worked out only when it runs' % ' '.join(tk)[:80]
    return ''


def alias_problem(tk):
    """sm-hook-eval-ceiling (R&Q move 3223): an alias is a prefix: `alias p="git push"` then `p origin main` pushes with words the hook reads as
    another command's. An alias whose value runs a push, API, network, shell or prefix command (or one named by $) is refused."""
    if not tk or os.path.basename(tk[0]) != 'alias':
        return ''
    refused = ADDED_REFUSED + SCRIPT_SHELLS + ('eval', 'trap', 'alias', 'builtin', 'find') + tuple(PREFIX_OPTS)
    for v in eval_strings(tk):
        for seg in segments(v):
            for t, _a, _w in commands(seg):
                name = os.path.basename(t[0])
                if name in refused or '$' in t[0] or '`' in t[0]:
                    return 'the alias `%s` runs `%s`, and the words it is used with are added to it only when it runs' % (v[:60], name)
    return ''


def added_args(tk):
    """sm-hook-prefix-gap: True when tk's command gets arguments the hook can't see: xargs appends stdin's words, find -exec puts in {}."""
    if not tk:
        return False
    cmd = os.path.basename(tk[0])
    return cmd == 'xargs' or (cmd == 'find' and any(t in FIND_EXEC for t in tk))


def current_branch(root, cwd_arg=None):
    rc, out = git(cwd_arg or root, 'rev-parse', '--abbrev-ref', 'HEAD')
    return out if rc == 0 else ''


def push_problem(tk, root, c):
    """A reason when this `git push` is not a claude/ branch for a PR; '' when it is."""
    i = tk.index('push') if 'push' in tk else len(tk)
    where, k = root, 0
    while k < i:   # git -C <dir> -c k=v push ...
        if tk[k] == '-C' and k + 1 < len(tk):
            where = tk[k + 1]; k += 1
        k += 1
    args = tk[i + 1:]
    flags = [a for a in args if a.startswith('-')]
    pos = [a for a in args if not a.startswith('-')]
    if any(f in ('--all', '--mirror') or f.startswith('--mirror') for f in flags):
        return 'git push %s pushes every branch' % ' '.join(f for f in flags if f in ('--all', '--mirror'))
    prefix = c.get('claude_branch_prefix', 'claude/')
    refspecs = pos[1:] if len(pos) > 1 else []
    if not pos or (len(pos) == 1):   # no refspec: the current branch (plain `git push`, `git push origin`, `git push -u origin`)
        b = current_branch(root, where)
        refspecs = [b] if b and b != 'HEAD' else ['HEAD']
    dsts = []
    for r in refspecs:
        r = r.lstrip('+')
        d = r.split(':', 1)[1] if ':' in r else r
        if d == 'HEAD' or d == '':
            d = current_branch(root, where) or 'HEAD'
        dsts.append(d.replace('refs/heads/', ''))
    bad = [d for d in dsts if not d.startswith(prefix)]
    if bad:
        return 'git push to %s' % ', '.join(bad)
    return ''


def gh_problem(tk, c):
    if 'api' not in tk:
        return ''
    a = tk[tk.index('api') + 1:]
    method, path, fields = '', '', False
    k = 0
    while k < len(a):
        x = a[k]
        if x in ('-X', '--method') and k + 1 < len(a):
            method = a[k + 1].upper(); k += 1
        elif x.startswith('--method='):
            method = x.split('=', 1)[1].upper()
        elif x in ('-f', '-F', '--field', '--raw-field', '--input'):
            fields = True; k += 1
        elif x == '-X':
            pass
        elif not x.startswith('-') and not path:
            path = x
        k += 1
    method = method or ('POST' if fields else 'GET')
    if method == 'GET':
        return ''
    p = path.strip('/')
    for pat in c.get('gh_api_refused', []):
        if re.search(pat, p):
            return 'gh api %s %s writes to the repository outside a claude/ PR (%s)' % (method, p, pat)
    return ''


HANDED = ('releases/inbox/', 'releases/handover/')


def branch_adds_release(where, ref='HEAD'):
    """#2383: the branch (ref) adds a release (releases/inbox/ or releases/handover/) against origin/main: a local read, never
    the network (the hook has 15 seconds and fails open)."""
    p = subprocess.run(['git', 'diff', '--name-only', '--diff-filter=A', 'origin/main...' + ref], cwd=where, capture_output=True, text=True)
    return p.returncode == 0 and any(n.startswith(HANDED) for n in p.stdout.split())


def release_problem(tk, c, where):
    """#2383 (moves 21159, 21165), behind release_send_only: a session hands a release over and never sends or merges it itself;
    release-send.yml does both by code once every gate on its ticket is Go."""
    if not c.get('release_send_only') or not tk:
        return ''
    cmd = os.path.basename(tk[0])
    runs = lambda name, path: cmd == name or (cmd.startswith(('python', 'env', 'uv', 'exec', 'nohup', 'timeout')) and
                                              any(t.endswith(path) or t == name for t in tk[1:]))
    if runs('send.py', 'tools/page-audit/send.py'):
        return 'send.py run by a session (the workflow sends a handed-over release)'
    if runs('land.py', 'tools/pm-task/land.py'):
        return 'land.py run by a session (it merges a release PR; release-send.yml runs it once the gates are Go)'
    if cmd == 'gh':
        merge = ('pr' in tk and 'merge' in tk) or any(re.search(r'pulls/\d+/merge$', x.strip('/')) for x in tk)
        if merge and branch_adds_release(where):
            return 'a merge of a release PR by a session (release-send.yml merges it once its gates are Go)'
    return ''


def push_sources(tk, root):
    """#2522 (Release & QA must-fix 1): (the folder, the local refs) a `git push` sends: `git -C <dir>` honoured, each refspec's source,
    the current branch when none is named; a delete (":branch") sends nothing."""
    i = tk.index('push') if 'push' in tk else len(tk)
    where, k = root, 0
    while k < i:
        if tk[k] == '-C' and k + 1 < len(tk):
            where = os.path.join(root, tk[k + 1]); k += 1
        k += 1
    pos = [a for a in tk[i + 1:] if not a.startswith('-')]
    if len(pos) <= 1:
        return where, ['HEAD']
    return where, [r.lstrip('+').split(':', 1)[0] for r in pos[1:] if r.lstrip('+').split(':', 1)[0]]


PREFLIGHT_SECONDS = 8   # inside the hook's 15 (ADR condition 2, move 22527); past it the push goes ahead


def handover_preflight(where, c, refs=('HEAD',)):
    """#2522: a push of a branch that hands a release over is refused here for what release-send would refuse on it (release_send.preflight,
    the same function the workflow's pick runs), so the builder sees it before the push, not on the ticket later. Only the refs the push
    sends are checked. Fails open: an error, a failed fetch (origin/main could be stale: a start record not yet seen) or a slow check lets
    the push through, and the PR's comment still says it (ADR condition 2, move 22527)."""
    if not c.get('release_send_only'):
        return ''
    refs = [r for r in refs if branch_adds_release(where, r)]
    if not refs:
        return ''
    import threading
    out = {}

    def run():
        try:
            f = subprocess.run(['git', 'fetch', '-q', 'origin', 'main'], cwd=where, capture_output=True, timeout=5)   # the start record is on main
            if f.returncode != 0:
                out['skip'] = 'the fetch of origin/main failed'
                return
            import release_send
            out['why'] = [w for r in refs for w in (release_send.preflight(where, r, fetch=False, door=False)[0] or [])]
        except Exception as e:   # noqa: BLE001 (fail open)
            out['skip'] = type(e).__name__
    t = threading.Thread(target=run, daemon=True)
    t.start(); t.join(PREFLIGHT_SECONDS)
    if t.is_alive() or 'skip' in out or 'why' not in out:
        sys.stderr.write('align.py: the handover pre-flight did not finish (%s); the push goes ahead.\n' % (out.get('skip') or 'out of time'))
        return ''
    return '; '.join(out['why'])[:1500]


def site_problem(tk, c):
    cmd = os.path.basename(tk[0]) if tk else ''
    hosts = c.get('live_hosts', [])
    line = ' '.join(tk)
    if not any(h in line for h in hosts):
        return ''
    if cmd in ('ssh', 'scp', 'sftp', 'ftp', 'rsync', 'lftp'):
        return '%s to the live host' % cmd
    if cmd in ('curl', 'wget', 'http', 'https', 'xh'):
        mutating = any(t in ('-d', '-F', '-T', '--data', '--data-raw', '--data-binary', '--data-urlencode', '--form', '--upload-file', '--post-data', '--post-file') or t.startswith(('--data', '--form', '--post-'))
                       for t in tk)
        for j, t in enumerate(tk):
            if t in ('-X', '--request') and j + 1 < len(tk) and tk[j + 1].upper() in ('POST', 'PUT', 'PATCH', 'DELETE'):
                mutating = True
        if mutating:
            return 'a %s request that writes to the live site' % cmd
    return ''


SCRIPT_SHELLS = ('bash', 'sh', 'zsh', 'dash', 'ksh')   # sm-hook-script-gap: `bash <file>` and the like run the file's lines
SCRIPT_DEPTH = 1   # one level of nesting: a script the command runs, and a script that script runs; deeper is refused
SCRIPT_BYTES = 512 * 1024


def script_of(tk):
    """The script file a segment runs through a shell (`bash [-e …] <file> …`, `sh <file>`, `source <file>`, `. <file>`), or None.
    `bash -c "…"` is read by segments() itself; a shell with no file reads stdin."""
    if not tk:
        return None
    cmd = os.path.basename(tk[0])
    if cmd in ('source', '.'):
        f = tk[1] if len(tk) > 1 else None
        return None if f in STDIN_PATHS else f
    if cmd not in SCRIPT_SHELLS:
        return None
    f = shell_file(tk)
    return None if not f or f in STDIN_PATHS else f


STDIN_PATHS = ('-', '/dev/stdin', '/dev/fd/0', '/proc/self/fd/0')


def shell_file(tk):
    """A shell's first operand (its script file), '' for a command string (-c) or no file, '-' for -s (stdin)."""
    k = 1
    while k < len(tk):
        a = tk[k]
        if a.startswith('-') and not a.startswith('--') and 'c' in a[1:]:
            return ''   # a command string (read by segments)
        if a.startswith('-') and not a.startswith('--') and 's' in a[1:]:
            return '-'  # -s: the commands come from stdin
        if a in ('-o', '+o', '-O', '+O', '--rcfile', '--init-file') and k + 1 < len(tk):
            k += 2; continue
        if a == '--':
            return tk[k + 1] if k + 1 < len(tk) else '-'
        if a.startswith(('-', '+')):
            k += 1; continue
        return a
    return '-'   # no file: stdin


def reads_stdin(tk):
    """sm-hook-heredoc-gap: the segment is a shell (or source/.) whose commands come from its stdin: a heredoc, a pipe, `< file`, `<<<`."""
    if not tk:
        return False
    cmd = os.path.basename(tk[0])
    if cmd in ('source', '.'):
        return len(tk) > 1 and tk[1] in STDIN_PATHS
    return cmd in SCRIPT_SHELLS and shell_file(tk) in STDIN_PATHS


def stdin_feed(seg):
    """('file', path) for `< path`, ('text', string) for `<<< string`, or None: what a segment's stdin is redirected from."""
    try:
        raw = shlex.split(seg)
    except ValueError:
        return None
    for k, t in enumerate(raw):
        if t == '<<<' and k + 1 < len(raw):
            return 'text', raw[k + 1]
        if t.startswith('<<<') and len(t) > 3:
            return 'text', t[3:]
        if t in ('<', '0<') and k + 1 < len(raw):
            return 'file', raw[k + 1]
        if re.match(r'^0?<[^<&(]', t):
            return 'file', t.lstrip('0')[1:]
    return None


def direct_script(tk, where, env):
    """sm-hook-heredoc-gap: a command run by its path (./x.sh, tools/x.sh, /abs/x) that a shell runs: its shebang names a shell, or it has
    none and is text. (path, '') for one to check; (None, '') for a binary or another interpreter's script; (path, why) when it can't be read."""
    if not tk or '/' not in tk[0] or os.path.basename(tk[0]) in SCRIPT_SHELLS + ('source', '.'):
        return None, ''
    text, why = read_script(tk[0], where, env, 2048)
    if text is None:
        return tk[0], why
    if text.startswith('\x7fELF') or '\x00' in text:
        return None, ''   # a program, not a script
    if not text.startswith('#!'):
        return tk[0], ''   # no shebang: the shell runs it
    w = text[2:].split('\n', 1)[0].split()
    interp = os.path.basename(w[0]) if w else ''
    if interp == 'env':
        w = [x for x in w[1:] if not x.startswith('-') and '=' not in x]
        interp = os.path.basename(w[0]) if w else ''
    return (tk[0], '') if interp in SCRIPT_SHELLS else (None, '')


def read_script(path, where, env, limit=None):
    """(text, '') or (None, why): the script a segment runs, resolved against the folder the command runs in."""
    env = env or {}
    p = os.path.expanduser(re.sub(r'\$\{?([A-Za-z_]\w*)\}?', lambda m: env.get(m.group(1), os.environ.get(m.group(1), m.group(0))), path))
    if '$' in p or '`' in p or any(ch in p for ch in '*?['):
        return None, 'its path `%s` cannot be worked out before it runs' % path
    full = p if os.path.isabs(p) else os.path.join(where, p)
    try:
        with open(full, 'rb') as f:
            data = f.read((limit or SCRIPT_BYTES) + 1)
    except OSError as e:
        return None, 'it cannot be read (%s)' % (e.strerror or type(e).__name__)
    if limit:
        return data[:limit].decode('latin-1'), ''
    if len(data) > SCRIPT_BYTES:
        return None, 'it is larger than %d KB, too large to check' % (SCRIPT_BYTES // 1024)
    return data.decode('utf-8', 'replace'), ''


def check(command, c, rp, where, env, rel, depth=0, via='', dyn=False):
    """(code, message) for one command line: each simple command checked, and each script it runs through a shell read and checked
    line by line the same way (sm-hook-script-gap), one level of nesting deep."""
    for seg, piped in split(command):
        for n, (tk, added, wrapper) in enumerate(commands(seg)):
            cmd = os.path.basename(tk[0])
            shown = ('%s, in `%s`' % (seg[:120], via)) if via else seg[:120]
            bad = unparsed(tk)
            if bad:
                return 2, ('Refused by the session-alignment hook (sm-hook-compound-gap): `%s` starts a compound command the hook can\'t read (`%s`), so what it runs '
                           'cannot be checked. Next: put a space after `{` and before `}` (`{ cmd; }`), or run the commands directly; owner this session, now.' % (shown, bad[:40]))
            if added and cmd in ADDED_REFUSED + SCRIPT_SHELLS and (cmd != 'git' or 'push' in tk):
                return 2, ('Refused by the session-alignment hook (sm-hook-prefix-gap): `%s` runs `%s` with arguments added when it runs (xargs, find -exec), '
                           'so what it pushes, writes or runs cannot be checked. Next: name the arguments in the command itself, or loop over them '
                           '(for x in …; do …; done); owner this session, now.' % (shown, ' '.join(tk)[:80]))
            dp = dyn and dynamic_problem(tk)
            if dp:
                return 2, ('Refused by the session-alignment hook (sm-hook-eval-ceiling): in `%s`, %s, so what it pushes, writes or runs cannot be checked. '
                           'Next: write the command out in full without eval, trap or alias, or with its words fixed; owner this session, now.' % (via or shown, dp))
            ap = alias_problem(tk)
            if ap:
                return 2, ('Refused by the session-alignment hook (sm-hook-eval-ceiling): in `%s`, %s, so what it pushes, writes or runs cannot be checked. '
                           'Next: write the command out in full where it is used, not as an alias; owner this session, now.' % (via or shown, ap))
            sub = shell_string(tk)
            if sub is not None and not (n == 0 and split_reads(seg)):
                code, msg = check(sub, c, rp, where, env, rel, depth, via or seg[:60], dyn)   # `timeout 5 bash -c "…"`, `bash -ec "…"`
                if code:
                    return code, msg
            for ev in eval_strings(tk):   # sm-hook-eval-ceiling: eval "…", trap "…" EXIT, alias p="…": the string is commands, checked the same way
                code, msg = check(ev, c, rp, where, env, rel, depth, via or seg[:60], True)
                if code:
                    return code, msg
            if cmd == 'cd' and len(tk) == 2 and '$' not in tk[1]:   # where a later script path is read from
                d = os.path.expanduser(tk[1])
                where = d if os.path.isabs(d) else os.path.join(where, d)
            why = release_problem(tk, c, where)
            if why:
                return 2, ('Refused by the session-alignment hook (#2383): %s, in `%s`. Next: commit releases/handover/<stem>.zip and <stem>.json '
                           '({"ticket", "note": "… built on Sync: <time>", "session"}) on a claude/ branch and open its PR; record each gate with '
                           'support_move.py record decision --ticket <support id> --gate … --verdict go; release-send.yml sends and merges it; owner this session, now.' % (why, shown))
            if rp['tools'] is not None and cmd not in rp['tools'] and not wrapper:
                return 2, ('Refused by the session-alignment hook (#2276 move 20507): `%s` is not one of the %s role\'s tools (%s)%s. Next: do it through the role that owns it, or '
                           'escalate to %s; owner this session, now.' % (cmd, rp['role'], ', '.join(rp['tools']), (', in `%s`' % via) if via else '', rp['escalation']))
            if cmd == 'git' and 'push' in tk:
                why = push_problem(tk, where, c)
                if why:
                    nxt = 'push a claude/<topic> branch and open a PR (R2): gh api -X POST repos/degraffics/traversence/pulls; %s, a ticket move through queue.py' % rel
                else:
                    at, sends = push_sources(tk, where)
                    pf = handover_preflight(at, c, sends)
                    if pf:
                        return 2, ('Refused by the session-alignment hook (#2522): release-send would refuse this handover: %s. Next: fix it on the branch '
                                   '(python3 tools/page-audit/release_send.py preflight says the same), then push again; owner this session, now.' % pf)
            elif cmd == 'gh':
                why = gh_problem(tk, c)
                nxt = 'change files on a claude/<topic> branch and open a PR (R2); %s, a ticket move through queue.py' % rel
            else:
                why = site_problem(tk, c)
                nxt = ('hand a change over as a release (releases/handover/ on a claude/ PR)' if c.get('release_send_only') else 'send a change as a release with send.py') + ', move a ticket with queue.py or support_move.py, read the live site with live-read.yml'
            if why:
                return 2, ('Refused by the session-alignment hook (#2276 move 20505): %s, in `%s`. Work reaches main and the live site only through the gated tools '
                           '(%s, queue.py, support_move.py) and a claude/ branch\'s PR. Next: %s; owner this session, now.' % (
                               why, shown, 'the release handover' if c.get('release_send_only') else 'send.py', nxt))
            script = script_of(tk)
            if script is None and reads_stdin(tk):
                feed = stdin_feed(seg)
                if feed and feed[0] == 'text':
                    code, msg = check(feed[1], c, rp, where, env, rel, depth + 1, '<<< in %s' % (via or seg[:60]), dyn)
                    if code:
                        return code, msg
                    continue
                if feed and feed[0] == 'file':
                    script = feed[1]
                elif piped:
                    return 2, ('Refused by the session-alignment hook (sm-hook-heredoc-gap): `%s` runs commands piped into a shell%s, which can\'t be read before they run, '
                               'so their pushes, GitHub API writes and live-site writes cannot be checked. Next: write them to a file and run `bash <file>`, '
                               'or use `bash <<\'E\'` with the commands in the command itself; owner this session, now.' % (seg[:120], (' in `%s`' % via) if via else ''))
                else:
                    continue   # a heredoc (its body is checked as commands) or no input
            if script is None:
                script, why = direct_script(tk, where, env)
                if script and why:
                    return 2, ('Refused by the session-alignment hook (sm-hook-heredoc-gap): `%s` runs %s by its path, and %s, so what it runs cannot be checked. '
                               'Next: give a path that exists and can be read, or run its commands directly; owner this session, now.' % (seg[:120], script, why))
            if script is None:
                continue
            here = '%s (run by `%s`)' % (script, via) if via else script
            if depth > SCRIPT_DEPTH:
                return 2, ('Refused by the session-alignment hook (sm-hook-script-gap): `%s` runs the script %s more than %d levels deep, which is not checked. '
                           'Next: run the inner script directly, or put its commands in the command itself; owner this session, now.' % (seg[:120], here, SCRIPT_DEPTH + 1))
            text, why = read_script(script, where, env)
            if text is not None and text.startswith('#!'):
                text = text.split('\n', 1)[1] if '\n' in text else ''   # sm-hook-subst-false: the shebang names the shell, it is not a command
            if text is None:
                return 2, ('Refused by the session-alignment hook (sm-hook-script-gap): `%s` runs the script %s, and %s, so its pushes, GitHub API writes and '
                           'live-site writes cannot be checked. Next: give a script path that exists and can be read (absolute, or relative to the folder the command runs in), '
                           'or run its commands directly; owner this session, now.' % (seg[:120], here, why))
            code, msg = check(text, c, rp, where, env, rel, depth + 1, here, dyn)
            if code:
                return code, msg
    return 0, ''


def pre(event, env, root=ROOT):
    """(code, message): 2 refuses the Bash command."""
    if not held(env) or event.get('tool_name') != 'Bash':
        return 0, ''
    c = cfg(root)
    rp = role_params(role_of(env), root)
    command = str((event.get('tool_input') or {}).get('command') or '')
    rel = 'a release is handed over on a claude/ PR (releases/handover/)' if c.get('release_send_only') else 'a release goes through send.py'
    return check(command, c, rp, event.get('cwd') or root, env, rel)


# --------------------------------------------------------------------------------------------------------------- Stop
def iso_epoch(s):
    import calendar
    try:
        return calendar.timegm(time.strptime(str(s).replace('T', ' ').rstrip('Z')[:19], '%Y-%m-%d %H:%M:%S'))
    except ValueError:
        return 0


MADE_HERE = ('commit', 'merge', 'cherry-pick', 'revert', 'rebase', 'pull --rebase', 'am')   # reflog actions that make a commit in this clone


def changed_at(root):
    """The newest moment something changed here (epoch), 0 when nothing did: a dirty file's mtime, or the commit time of a commit this session
    made that isn't in origin/main. sm-hook-gate-reviewer: a fetched PR head (or any remote-tracking commit) checked out to review is not this
    session's change: unpushed commits are `HEAD --not --remotes`, and a commit made here and already pushed to its claude/ branch is still caught
    by the HEAD reflog (commit, merge, cherry-pick, rebase …, never a checkout or reset onto a fetched ref)."""
    t = 0
    rc, out = git(root, 'status', '--porcelain')
    if rc == 0:
        for ln in out.splitlines():
            p = ln[3:].split(' -> ')[-1].strip().strip('"')
            try:
                t = max(t, int(os.path.getmtime(os.path.join(root, p))))
            except OSError:
                t = max(t, int(time.time()))   # a deleted file: changed now
    rc, out = git(root, 'log', 'HEAD', '--not', '--remotes', '--format=%ct')
    if rc == 0 and out:
        t = max([t] + [int(x) for x in out.split() if x.isdigit()])
    rc, out = git(root, 'reflog', 'show', '-n', '200', '--format=%H %ct %gs', 'HEAD')
    seen = set()
    for ln in (out.splitlines() if rc == 0 else []):
        sha, ct, action = (ln.split(' ', 2) + ['', ''])[:3]
        if sha in seen or not ct.isdigit() or not action.startswith(MADE_HERE) or int(ct) <= t:
            continue
        seen.add(sha)
        if subprocess.run(['git', '-C', root, 'merge-base', '--is-ancestor', sha, 'origin/main'], capture_output=True, timeout=20).returncode == 1:
            t = int(ct)
    return t


def moves(root, fetch=True):
    if fetch:
        try:
            git(root, 'fetch', '-q', 'origin', 'main', timeout=20)
        except (OSError, subprocess.SubprocessError):
            pass
    got = []
    for name in ('queue-moves.json', 'support-moves.json'):   # support move 476: a session's records land on its support ticket
        rc, out = git(root, 'show', 'origin/main:releases/' + name)
        try:
            got += json.loads(out if rc == 0 and out else open(os.path.join(root, 'releases', name), encoding='utf-8').read()).get('moves') or []
        except (OSError, ValueError):
            pass
    return got


def recorded_since(moves_, sid, t):
    """The moves this session made at or after t (epoch): its records on its tickets."""
    tail = sid.replace('session_', '')
    return [m for m in moves_ if tail and tail in str(m.get('session', '')) and iso_epoch(m.get('at', '')) >= t - 1]


def pending_since(root, sid, t, fetch=True):
    """sm-records-off-main: this session's record requests on the records branch made at or after t (folded into main or not yet)."""
    try:
        sys.path.insert(0, os.path.join(root, 'tools', 'page-audit'))
        import records
        return [x for x in records.pending_for(root, sid, fetch) if x >= t - 1]
    except Exception:   # noqa: BLE001 - no branch, no git: nothing pending
        return []


def stop(event, env, root=ROOT, fetch=True):
    """(code, message): 2 refuses to let the turn end."""
    if not held(env):
        return 0, ''
    if event.get('stop_hook_active'):
        return 0, ''   # already asked once this stop: never a loop
    sid = session_id(env, event.get('session_id', ''))
    if not sid:
        return 0, ''
    t = changed_at(root)
    if not t:
        return 0, ''
    if recorded_since(moves(root, fetch), sid, t):
        return 0, ''
    if pending_since(root, sid, t, fetch):
        return 0, ''   # sm-records-off-main: a request on the records branch is a record made; the fold lands it on main
    tk = env.get('QUEUE_TICKET') or (re.search(r'-(\d{3,5})$', current_branch(root)) or [None, '<ticket>'])[1]
    rp = role_params(role_of(env), root)
    return 2, ('Refused by the session-alignment hook (#2276 move 20505): this session changed something (%s) and has not recorded it on its ticket since. '
               'Required before it ends (%s role): %s. '
               'Record what changed and where it is, on its support ticket (support move 476): python3 tools/page-audit/support_move.py record result '
               '--ticket %s (or --key <its key>) --role "<role>" --note "<what is done, its link, what is needed>"'
               ' (a failure: kind incident). A gate-only session (a reviewer that changed nothing of its own) records its verdict as result under its'
               ' own role (never start: start makes a session the builder). Next: record it on the ticket, then end the turn; owner this session, now.' % (
                   time.strftime('%H:%M UTC', time.gmtime(t)), rp['role'], '; '.join(rp['outputs']), tk))


# --------------------------------------------------------------------------------------------------------------- SessionStart
def start(event, env, root=ROOT):
    if not held(env):
        return 0, ''
    out = ['Session alignment (#2276 move 20505): read from code, not memory.']
    tk = env.get('QUEUE_TICKET') or (re.search(r'-(\d{3,5})$', current_branch(root)) or [None, ''])[1]
    line = ''
    if tk:
        try:
            import ticket as tkt
            t = tkt.listed(root).get(int(tk))
            line = '#%s %s (stage %s)' % (tk, t['what'][:200], t['stage']) if t else ''
        except Exception:   # noqa: BLE001 - the list may not be readable here
            line = ''
    out.append('Your ticket: ' + (line or ('#%s (not on the open list: ask the Project Manager on its thread)' % tk if tk else 'none named. Take one from the queue (python3 tools/page-audit/queue.py); no ticket, no work (R5, 0184).')))
    rp = role_params(role_of(env), root)
    out.append('Your role: %s (tier %s; tools %s; areas %s; budget %s). Required outputs: %s. Escalate to: %s.' % (
        rp['role'], rp['tier'] or 'per ticket', ', '.join(rp['tools']) if rp['tools'] else 'any gated tool', ', '.join(rp['areas']) if rp['areas'] else 'your scope', rp['budget'] or 'the session norm', '; '.join(rp['outputs']), rp['escalation']))
    try:
        brief = json.load(open(os.path.join(root, 'tools', 'page-audit', 'rules-brief.json'), encoding='utf-8'))
        out.append('Rules every task works under (tools/page-audit/rules-brief.json):')
        out += ['- %s: %s' % (r['id'], r['words']) for r in brief if '*' in r.get('kinds', [])]
    except (OSError, ValueError):
        pass
    c = cfg(root)
    out.append('The gates (enforced by hooks and code, not memory): ' + ((c.get('start_text_handover') if c.get('release_send_only') else '') or c.get('start_text') or 'work reaches main through send.py, queue.py, support_move.py and a claude/ branch PR.'))
    out.append('Every rule and what enforces it: claude-docs/rules-enforcement.md (generated from releases/rules.json).')
    return 0, '\n'.join(out)


def main(argv=None):
    argv = list(sys.argv[1:] if argv is None else argv)
    mode = argv[0] if argv else ''
    try:
        event = json.loads(sys.stdin.read() or '{}')
    except ValueError:
        event = {}
    try:
        code, msg = {'start': start, 'pre': pre, 'stop': stop}[mode](event, dict(os.environ), ROOT)
    except KeyError:
        print('align.py start|pre|stop', file=sys.stderr); return 0
    except Exception as e:   # noqa: BLE001 - fail open, say so
        print('session-alignment hook (%s) could not run: %s: the session continues; tell the session manager' % (mode, str(e)[:160]), file=sys.stderr)
        return 0
    if msg:
        print(msg, file=sys.stderr if code == 2 else sys.stdout)
    return code


if __name__ == '__main__':
    sys.exit(main())
