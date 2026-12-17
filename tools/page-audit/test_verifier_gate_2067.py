"""#2067 r6b: queue.py's dw_check refuses a Done when its verifier can't read, by the rules the site's Plan gate uses
(GaugeTasks::doneWhenUnread): run with python3 -m pytest tools/page-audit/test_verifier_gate_2067.py."""
import importlib.util, os, subprocess, sys
import pytest
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import donewhen  # noqa: E402
_spec = importlib.util.spec_from_file_location('wq', os.path.join(os.path.dirname(os.path.abspath(__file__)), 'queue.py'))
q = importlib.util.module_from_spec(_spec); _spec.loader.exec_module(q)

SECS = {'service register': '/admin/config/register', 'releases': '/admin/config/releases'}
CASES = [
    ("/admin/config/control shows 'Report'", 'page'),
    ("Service register shows 'Bluehost'", 'page'),
    ('r6b_2067_db-test passes', 'test'),
    ('tools/deciding-pm-tests/r6b_2067_db.php on MariaDB', 'test'),
    ("the Report's Past expected time equals the late count", 'report'),
    ('the expected times show no late Confirmation', 'expected'),
    ('pm-run.yml shows 3 runs in progress at once when triage and deliveries both wait', 'event'),
    ('sales_tick (Lead scores) runs every hour after Live', 'job'),
    ('the queue moves faster', ''),
    ("the Report's Objectives, when expanded, show a measure", ''),
    ("/listing/<slug> shows 'Open now'", ''),
    ('no two runs share a file in releases/pm-locks.json', ''),
]


@pytest.mark.parametrize('clause,kind', CASES)
def test_clause_kinds(clause, kind):
    assert donewhen.verifier_read(clause, SECS, ['sales_tick', 'control_tick'])[0] == kind


def test_problem_names_the_clause_and_the_forms():
    why = donewhen.verifier_problem("r6b_2067_db-test passes; the queue moves faster", SECS)
    assert "the queue moves faster" in why and "<name>-test passes" in why and 'watched condition' in why
    assert donewhen.verifier_problem("r6b_2067_db-test passes; /admin/config/control shows 'Report'", SECS) == ''


def test_dw_check_refuses_even_live_only(monkeypatch):
    monkeypatch.setattr(donewhen, 'sections', lambda m: SECS)
    monkeypatch.setattr(donewhen, 'jobs', lambda m: ['sales_tick'])
    with pytest.raises(SystemExit) as e:
        q.dw_check('the site is faster', live_only='only live shows it', docs=q.DOCS)
    assert "verifier can't read" in str(e.value)
    q.dw_check('the Report shows Past expected time', live_only='only live shows it', docs=q.DOCS)
    q.dw_check('sales_tick runs every hour after Live', live_only='only live shows it', docs=q.DOCS)


def test_jobs_from_the_mirror(tmp_path):
    (tmp_path / 'sync-app' / 'lib').mkdir(parents=True)
    (tmp_path / 'sync-app' / 'lib' / 'Scheduler.php').write_text("<?php\nclass Scheduler {\n    public const JOBS = [\n        'control_tick' => ['A', 'b'],\n        'sales_tick' => ['L', 'c'],\n    ];\n}\n")
    assert donewhen.jobs(str(tmp_path)) == ['control_tick', 'sales_tick']


def test_same_rules_as_the_site():
    """Parity with GaugeTasks::dwRead on the live mirror's build copy, when one is at hand (TV_APP)."""
    app = os.environ.get('TV_APP')
    if not app or not os.path.exists(os.path.join(app, 'lib', 'GaugeTasks.php')):
        pytest.skip('TV_APP (an app folder with r6b) not given')
    import json
    php = ("require getenv('TV_APP') . '/lib/GaugeTasks.php'; GaugeTasks::$dwSecs = json_decode(getenv('SECS'), true);"
           "foreach (json_decode(getenv('CASES'), true) as $c) echo GaugeTasks::dwRead($c[0])[0], \"\\n\";")
    out = subprocess.run(['php', '-r', php], env=dict(os.environ, SECS=json.dumps(SECS), CASES=json.dumps(CASES)), capture_output=True, text=True, check=True).stdout
    assert out.split('\n')[:len(CASES)] == [k for _, k in CASES]
