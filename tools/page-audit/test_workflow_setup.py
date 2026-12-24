"""Tests for workflow_setup.py (#2377, move 20815 item 2): a job that runs the site's tests without the one setup fails the check."""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import workflow_setup as ws  # noqa: E402

HEAD = 'name: x\non: push\njobs:\n'


def job(name, steps, extra=''):
    return '  %s:\n%s    runs-on: ubuntu-latest\n    steps:\n%s' % (name, extra, steps)


def test_a_test_run_without_the_setup_fails():
    t = HEAD + job('a', '      - uses: actions/checkout@v4\n      - run: php tools/support-step3-tests/page.php app\n')
    m = ws.check_text('w.yml', t)
    assert len(m) == 1 and 'job a' in m[0] and 'tools/*-tests' in m[0], m


def test_with_the_setup_it_passes():
    t = HEAD + job('a', '      - uses: actions/checkout@v4\n      - uses: ./.github/actions/site-test-setup\n        with:\n          mirror-token: x\n'
                        '      - run: php tools/support-step3-tests/page.php "$SITE_APP"\n')
    assert ws.check_text('w.yml', t) == []


def test_the_setup_with_the_mirror_off_does_not_count_for_tests():
    t = HEAD + job('a', '      - uses: ./.github/actions/site-test-setup\n        with:\n          mirror: \'false\'\n      - run: python3 tools/page-audit/donewhen.py tests --out x\n')
    m = ws.check_text('w.yml', t)
    assert len(m) == 1 and 'mirror off' in m[0], m


def test_a_session_job_needs_the_setup_or_its_reason():
    s = '      - uses: anthropics/claude-code-action@v1\n'
    assert len(ws.check_text('w.yml', HEAD + job('a', s))) == 1
    assert ws.check_text('w.yml', HEAD + job('a', s, '    # site-tests: none (it plans; it runs no test)\n')) == []
    assert len(ws.check_text('w.yml', HEAD + job('a', s, '    # site-tests: none ()\n'))) == 1   # the reason is required


def test_a_reason_never_excuses_a_job_that_runs_a_test():
    t = HEAD + job('a', '      - run: python3 tools/page-audit/send.py x\n', '    # site-tests: none (it says so but runs send.py)\n')
    assert len(ws.check_text('w.yml', t)) == 1


def test_a_comment_naming_a_test_is_not_a_run_and_jobs_are_judged_one_by_one():
    t = HEAD + job('a', '      # tools/x-tests/y.php is read elsewhere\n      - run: echo hi\n') + job('b', '      - run: node tools/x-tests/y.mjs\n')
    m = ws.check_text('w.yml', t)
    assert len(m) == 1 and 'job b' in m[0], m


def test_a_tests_folder_counts_and_repo_only_excuses_only_it():
    t = HEAD + job('a', '      - run: python3 -m pytest -q tools/rules-tests\n')
    assert len(ws.check_text('w.yml', t)) == 1   # the folder, not only a file in it (rules-registry.yml)
    assert ws.check_text('w.yml', HEAD + job('a', '      - run: python3 -m pytest -q tools/rules-tests\n', '    # site-tests: repo-only (its tests read only this repo)\n')) == []
    t2 = HEAD + job('a', '      - run: python3 tools/page-audit/send.py x\n      - run: pytest tools/rules-tests\n', '    # site-tests: repo-only (it says so but runs send.py)\n')
    assert len(ws.check_text('w.yml', t2)) == 1


def test_an_expression_for_mirror_is_not_on():
    t = HEAD + job('a', '      - uses: ./.github/actions/site-test-setup\n        with:\n          mirror: ${{ false }}\n      - run: php tools/x-tests/y.php "$SITE_APP"\n')
    assert len(ws.check_text('w.yml', t)) == 1
    t2 = HEAD + job('a', '      - uses: ./.github/actions/site-test-setup\n        with:\n          mirror: true\n      - run: php tools/x-tests/y.php "$SITE_APP"\n')
    assert ws.check_text('w.yml', t2) == []


def test_the_repos_workflows_pass():
    assert ws.main([]) == 0
