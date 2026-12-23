#!/usr/bin/env python3
"""One Batch job whose answer is a release ready for send.py on the first try (CEO, 2026-12-19; Jason: "kill waste").

    python3 tools/batch/release_job.py --ticket N --id <job id> --prompt "<the change>" --files <src.txt> ... >> <jobs.jsonl>

Drafts used to come back as diffs without scope, tests or evidence, calling functions that don't exist; each cost a session two or
three refusals at the door. This job's system prompt carries the door's rules, and the answer is whole files plus release.json and
a test, which a session (or the site's apply step) writes out, runs, and sends. Put a ticket's jobs in one jobs file so the shared
files are cached once (BatchRun marks them 1h when they repeat).
"""
import argparse, json

SYSTEM = """You write one small, safe release for Traversence's live site (PHP 8.0: no readonly, enum or first-class callables).
Use only classes and functions that appear in the sources given; if one you need is absent, say so in RISKS and do without it.
Output exactly these sections, each a fenced block preceded by its header line:
FILE app/lib/<Name>.php  (or website/...): the WHOLE file after the change, never a diff; one block per changed file.
FILE tools/<area>-tests/test_<name>.php: a CLI test, no framework, run as `php <test> <root>/app`; it loads the changed file from
  that root, stubs any neighbour it needs, prints ok/FAIL per check and exits 1 on any failure. It must fail on the old code.
RELEASE release.json: {"ticket": <id>, "title", "why" (the ticket's problem and what changes), "scope": [every changed path],
  "tests": [the test path], "evidence": "<what the test checks>", "proposals": "", "switch": ""}.
RISKS: one short paragraph.
Door rules: a failure is never only error_log/ControlLog: also open a ticket event with
SupportIntake::receive('system', ['id' => '<stable id>', 'what' => ..., 'detail' => '<what resolves it>', 'component' => '<area>'], $pdo)
(where no $pdo exists yet, keep the failure and report it once one does). Never log secrets or .env values. No alert/confirm/prompt.
Head release.json's block with the line RELEASE release.json, and list only site files in scope (the test goes in tests).
In tests, a fake PDO extends PDO and its statements extend PDOStatement with matching signatures (execute(?array $params = null): bool,
fetchColumn(int $column = 0): mixed), or use new PDO('sqlite::memory:') where the SQL allows.
Keep every unrelated line byte-identical.
When what you are given is not enough to build it whole and safe, answer only one line: CANNOT: <why and what it needs>."""


def job(ticket, jid, prompt, files, model='claude-sonnet-5-5', max_tokens=16000):
    return {'id': jid, 'ticket': ticket, 'model': model, 'max_tokens': max_tokens, 'expect_tokens': max_tokens // 2,
            'system': SYSTEM, 'prompt': prompt, 'files': files}


if __name__ == '__main__':
    ap = argparse.ArgumentParser()
    ap.add_argument('--ticket', type=int, required=True); ap.add_argument('--id', required=True)
    ap.add_argument('--prompt', required=True); ap.add_argument('--files', nargs='*', default=[])
    ap.add_argument('--max-tokens', type=int, default=16000)
    a = ap.parse_args()
    print(json.dumps(job(a.ticket, a.id, a.prompt, a.files, max_tokens=a.max_tokens)))
