#!/usr/bin/env python3
"""#200's Done when, shown on the live mirror (task call 200-261213013007; the verify of 2026-12-10 ended "no execution file").

#200: sessions only for building and judgement calls; one-shot Builders per release; routine agent work in the site or as batch.
Each test is one part of its Done when, read from the live mirror (traverse-3way-sync/sync-app = what's live) and this repo.
A part no file can show (the disabled hourly trigger itself, a Claude app setting) is shown by its record here.

  python3 -m pytest tools/batch/test_ticket_200_evidence.py
"""
import json, os, pathlib, re, sys, unittest

ROOT = pathlib.Path(__file__).resolve().parents[2]
LIVE = pathlib.Path(os.environ.get("LIVE_MIRROR") or ROOT / "traverse-3way-sync") / "sync-app"
sys.path.insert(0, str(ROOT / "tools" / "batch"))


def live(rel):
    p = LIVE / rel
    if not p.exists():
        raise unittest.SkipTest(f"live mirror not here: {p}")
    return p.read_text(errors="replace")


def doc(rel):
    return (ROOT / rel).read_text(errors="replace")


class BuildersOneShotPerRelease(unittest.TestCase):
    """Builders are started per release and archived at its handoff point by the system."""

    def test_task_calls_are_one_shot_with_limits(self):
        t = live("lib/TaskCall.php")
        # the site starts each call itself, per kind, each with its own turns, minutes and dollars (0182 §2.2)
        m = re.search(r"'apply' => \[(\d+), (\d+), ([\d.]+),", t)
        self.assertIsNotNone(m, "TaskCall::KINDS has no apply kind")
        turns, minutes, usd = int(m.group(1)), int(m.group(2)), float(m.group(3))
        self.assertTrue(turns <= 60 and minutes <= 60 and usd <= 10.0, (turns, minutes, usd))
        self.assertIn("public const AS_PREFIX = 'PM task call ('", t)

    def test_call_ends_itself(self):
        # one GitHub run per call: it posts the outcome and ends; no standing session stays open to archive
        w = doc(".github/workflows/pm-task.yml")
        self.assertIn("outcome.py post", w)

    def test_silent_claim_returns_itself(self):
        q = live("lib/QueueDispatch.php")
        self.assertRegex(q, r"public const SILENT_MINUTES = 720;")   # R6: a claim silent 12 h goes back by itself
        self.assertIn("public static function silent(PDO $pdo)", q)


class RoutineChecksAreSiteJobs(unittest.TestCase):
    """The hourly check trigger and the session manager's routine checks run as site jobs or batch, not sessions."""

    def test_scheduler_runs_them(self):
        s = live("lib/Scheduler.php")
        for job in ("queue_drain_tick", "team_tick", "batch_tick", "releases_tick", "dispatch_fast"):
            self.assertRegex(s, rf"'{job}' => \[", job)

    def test_sync_on_live_event(self):
        r = live("lib/Releases.php")
        self.assertIn("ReleaseWatch::onLive(", r)   # R10: the sync starts on the Live event, not a session's check

    def test_hourly_trigger_recorded_off(self):
        sm = doc("handoffs/session-manager.md")
        self.assertRegex(sm, r"The 4-hourly and hourly checks are disabled")
        # the queue's file keeps a rolling window: the CEO's record of the trigger turned off is in its hand-off
        self.assertRegex(doc("handoffs/ceo-2026-12-03b.md"), r"trig_01RUjTxT7batJBjcUbPHKp5n is DISABLED \(#200's plan; site jobs replace it")


class R6MatchesSessionManager(unittest.TestCase):
    """R6 and handoffs/session-manager.md match."""

    def test_same_rules(self):
        r6 = next(l for l in doc("CLAUDE.md").splitlines() if l.startswith("- **R6."))
        sm = doc("handoffs/session-manager.md")
        pairs = [("200k context", "200k context"), ("one session per ticket's release", "one fresh Builder per release"),
                 ("hands off only at a handoff point", "hands off only at a release boundary"),
                 ("silent 12 h", "12 h"), ("2× its kind's norm", None)]
        for in_r6, in_sm in pairs:
            self.assertIn(in_r6, r6)
            if in_sm:
                self.assertIn(in_sm, sm)


class SpendRecordedOnTicket(unittest.TestCase):
    """Session spend per release is recorded on its ticket."""

    def test_task_call_end_records_cost(self):
        moves = json.loads(doc("releases/queue-moves.json"))["moves"]
        ends = [m for m in moves if str(m.get("session", "")).startswith("PM task call (")
                and m.get("record", {}).get("kind") == "end"]
        self.assertTrue(ends, "no task call end records")
        self.assertTrue(all("cost_usd" in m["record"] for m in ends[-50:]), "a task call's end has no cost")

    def test_batch_spend_on_its_ticket(self):
        import batch
        mv = batch.fetch_moves("msgbatch_x", "2026-12-13", {200: {"cost": 0.12, "blank": [], "paths": set(), "texts": []}}, None)
        self.assertEqual(mv[0]["id"], 200)
        self.assertEqual(mv[0]["spend"], {"channel": "batch", "usd": 0.12, "note": "batch msgbatch_x"})


if __name__ == "__main__":
    unittest.main()
