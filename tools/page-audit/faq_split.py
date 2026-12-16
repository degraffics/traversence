#!/usr/bin/env python3
"""The FAQ, one file per entry (#2035 r3d; decisions/0161 §5's split of a hotspot file; 0057's format and anchors kept).

    python3 tools/page-audit/faq_split.py split <faq.md> <app/ui/faq folder>   # faq.md's entries, each into its own file
    python3 tools/page-audit/faq_split.py assemble <app/ui folder>             # the FAQ as faq.php reads it (as tv_faq_markdown)
    python3 tools/page-audit/faq_split.py new <app/ui folder> "<topic>" "<question>"   # the path a new entry goes to (printed)

app/ui/faq/<NNN>-<topic>/topic.md holds "## Topic"; app/ui/faq/<NNN>-<topic>/<NNNN>-<question>.md holds "### Question" and its
answer. Numbers go up in tens, so an entry can be put between two; a new entry takes the next ten after its topic's last.
Two releases adding entries at once write two different files, so neither waits for the other (faq.md made every release that
added an entry wait for every other one in flight: #284's entry was dropped rather than wait). app/ui/faq.md stays as the
format note; an entry still added there is read after the files (a question already in a file is skipped there).
"""
import glob, os, re, sys


def slug(s):
    s = re.sub(r'<[^>]+>', '', s).lower()
    return (re.sub(r'[^a-z0-9]+', '-', s).strip('-') or 'q')[:60].strip('-') or 'q'


def split_md(md):
    """[(topic, head, [(heading, body)])]: topic '' for what comes before the first '## '."""
    md = re.sub(r'<!--.*?-->', '', md, flags=re.S)
    secs = [['', [], []]]
    q = False
    for line in re.split(r'\r\n|\n|\r', md):
        line = line.rstrip()
        if line.startswith('## '):
            secs.append([line[3:].strip(), [], []]); q = False
        elif line.startswith('### '):
            secs[-1][2].append([line[4:].strip(), '']); q = True
        elif q:
            secs[-1][2][-1][1] += line + '\n'
        else:
            secs[-1][1].append(line)
    return [(t, '\n'.join(h).strip(), [(a, b) for a, b in items]) for t, h, items in secs]


def assemble(ui):
    """As tv_faq_markdown() (app/ui/faq-source.php): the folders, then faq.md's own additions."""
    topics = {}; order = []; seen = set()

    def add(name, head, items, skip):
        if name not in topics:
            topics[name] = [head, []]; order.append(name)
        for h, b in items:
            if skip and h in seen:
                continue
            seen.add(h); topics[name][1].append((h, b))
    for d in sorted(glob.glob(os.path.join(ui, 'faq', '*', ''))):
        d = d.rstrip('/')
        try:
            top = open(os.path.join(d, 'topic.md'), encoding='utf-8').read()
        except OSError:
            continue
        m = re.search(r'^## (.+)$', top, re.M)
        if not m:
            continue
        items = []
        for f in sorted(x for x in glob.glob(os.path.join(d, '*.md')) if os.path.basename(x) != 'topic.md'):
            for _, _, its in split_md(open(f, encoding='utf-8').read()):
                items += its
        add(m.group(1).strip(), re.sub(r'^## .+$', '', top, count=1, flags=re.M).strip(), items, False)
    legacy = os.path.join(ui, 'faq.md')
    if os.path.exists(legacy):
        for t, h, items in split_md(open(legacy, encoding='utf-8').read()):
            if t:
                add(t, h, items, True)
    out = []
    for name in order:
        head, items = topics[name]
        if not items:
            continue
        out.append('## ' + name + '\n' + ('\n' + head + '\n' if head else ''))
        for h, b in items:
            out.append('### ' + h + '\n' + b.rstrip() + '\n')
    return '\n'.join(out)


def split(src, dest):
    n = 0
    for i, (t, head, items) in enumerate([s for s in split_md(open(src, encoding='utf-8').read()) if s[0]], 1):
        d = os.path.join(dest, '%03d-%s' % (i * 10, slug(t)))
        os.makedirs(d, exist_ok=True)
        open(os.path.join(d, 'topic.md'), 'w', encoding='utf-8').write('## ' + t + '\n' + ('\n' + head + '\n' if head else ''))
        for j, (h, b) in enumerate(items, 1):
            open(os.path.join(d, '%04d-%s.md' % (j * 10, slug(h))), 'w', encoding='utf-8').write('### ' + h + '\n' + b.rstrip() + '\n')
            n += 1
    return n


def new_path(ui, topic, question):
    for d in sorted(glob.glob(os.path.join(ui, 'faq', '*', ''))):
        d = d.rstrip('/')
        try:
            if re.search(r'^## ' + re.escape(topic) + r'\s*$', open(os.path.join(d, 'topic.md'), encoding='utf-8').read(), re.M):
                nums = [int(m.group(1)) for f in os.listdir(d) for m in [re.match(r'(\d+)-', f)] if m]
                return os.path.join(d, '%04d-%s.md' % ((max(nums) // 10 + 1) * 10 if nums else 10, slug(question)))
        except OSError:
            continue
    tops = [int(m.group(1)) for f in os.listdir(os.path.join(ui, 'faq')) for m in [re.match(r'(\d+)-', f)] if m]
    return os.path.join(ui, 'faq', '%03d-%s' % ((max(tops) // 10 + 1) * 10 if tops else 10, slug(topic)), '0010-%s.md' % slug(question))


if __name__ == '__main__':
    a = sys.argv[1:]
    if a[:1] == ['split'] and len(a) == 3:
        print('%d entries into %s' % (split(a[1], a[2]), a[2]))
    elif a[:1] == ['assemble'] and len(a) == 2:
        sys.stdout.write(assemble(a[1]))
    elif a[:1] == ['new'] and len(a) == 4:
        print(new_path(a[1], a[2], a[3]))
    else:
        sys.exit(__doc__)
