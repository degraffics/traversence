import os, sys, unittest
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import batch


class FetchSpend(unittest.TestCase):
    def test_each_ticket_carries_its_spend(self):
        per = {924: {"cost": 0.5, "blank": [], "paths": {"a.md"}, "texts": [("j1", "answer")]}}
        m = batch.fetch_moves("b1", "2026-12-04T02:00Z", per, None)
        self.assertEqual(m[0]["record"]["kind"], "result")
        self.assertTrue(m[0]["record"]["body"].startswith("Batch b1 ended"))   # PmCommand::BATCH_ANSWER reads this
        self.assertEqual(m[0]["spend"], {"channel": "batch", "usd": 0.5, "note": "batch b1"})


if __name__ == "__main__":
    unittest.main()
