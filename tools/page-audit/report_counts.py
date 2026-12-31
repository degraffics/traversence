#!/usr/bin/env python3
"""tools/page-audit/report_counts.py — sm-liveread-words (move 1228): the standard Report's counts for live-read.yml's public log, never its
text (ticket titles, the Founder's directions and Tier 5 briefs stay in the run's one-day artifact, live-read/report.txt).
  python3 tools/page-audit/report_counts.py <report.txt>   prints:
    CHECK PASS report read
    CHECK VALUE report size <lines> <characters>
    CHECK PASS|FAIL report section-<name>     (one per section the Report has: Objectives, Done, In progress, Needs attention, Numbers)
queue.py report reads these lines (counts_from_log) when it has no HEALTH_TOKEN to read the text itself.
"""
import re, sys

SECTIONS = ['Objectives', 'Done', 'In progress', 'Needs attention', 'Numbers']


def counts(text):
    lines = (text or '').splitlines()
    heads = {l.strip().rstrip(':').lower() for l in lines}
    out = ['CHECK %s report read' % ('PASS' if lines else 'FAIL'), 'CHECK VALUE report size %d %d' % (len(lines), len(text or ''))]
    for s in SECTIONS:
        out.append('CHECK %s report section-%s' % ('PASS' if s.lower() in heads else 'FAIL', re.sub(r'\W+', '-', s.lower())))
    return out


if __name__ == '__main__':
    with open(sys.argv[1], encoding='utf-8', errors='replace') as f:
        print('\n'.join(counts(f.read())))
