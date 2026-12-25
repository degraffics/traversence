#!/usr/bin/env python3
"""tools/page-audit/gate_roles.py — the one rule for which --role a stage gate's Go may carry (#22833's ticket).

release_send.gates() takes a Go only from the role here, and queue.py's `record … --gate` refuses at record time a role it won't take,
naming the accepted form, so a Go is never recorded and then silently ignored (move 22813, role release-qa, sat an hour on PR #2970).
Test: tools/workflow-tests/test_gate_role_accepted.py.
"""
import re

# 'Release & QA', 'Release and QA', 'Release & QA Engineering Lead' and the lane slugs 'release-qa', 'release-qa-lead'
RELEASE_QA = re.compile(r'release[\s_-]*(?:&|and)?[\s_-]*qa', re.I)

ACCEPTED = {
    'build': "--role release-qa (or 'Release & QA'): the Release & QA Engineering Lead",
    'tier4': '--role <the executive>: cto, cio, cfo, …',
}


def problem(gate, role):
    """Pure: '' when release_send takes a Go on this gate from this role, else why not and the accepted form."""
    role = str(role or '').strip()
    if gate == 'build' and not RELEASE_QA.search(role):
        return 'the build gate is the Release & QA Engineering Lead\'s, recorded as %r; use %s' % (role or 'no role', ACCEPTED['build'])
    if gate == 'tier4' and not role:
        return 'the tier4 gate names its executive; use %s' % ACCEPTED['tier4']
    return ''
