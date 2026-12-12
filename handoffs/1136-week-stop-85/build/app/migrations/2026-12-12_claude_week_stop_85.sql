-- Jason, 2026-12-12 (~01:22 UTC, Tier 5, #1136): "Raise it to 85%. That should allow us to prove agents are functional".
-- Thresholds claude_week_stop_pct 75 -> 85: the stored value (search_index_state 'gate:claude_week_stop_pct', as Thresholds::set
-- writes it) is set, or recorded when none was stored (its default in Thresholds.php is 85 with this release). Safe to run twice.
-- Undo: Thresholds & gates (https://traversence.com/admin/config/thresholds) -> "Claude: agent work pauses at this share of the week" -> 75.
UPDATE search_index_state
   SET v = '{"v":85,"by":0,"at":"2026-12-12 01:30","note":"Jason, 2026-12-12: Raise it to 85% (#1136)"}',
       v_long = '{"v":85,"by":0,"at":"2026-12-12 01:30","note":"Jason, 2026-12-12: Raise it to 85% (#1136)"}'
 WHERE k = 'gate:claude_week_stop_pct';
INSERT INTO search_index_state (k, v, v_long)
SELECT 'gate:claude_week_stop_pct', '{"v":85,"by":0,"at":"2026-12-12 01:30","note":"Jason, 2026-12-12: Raise it to 85% (#1136)"}', '{"v":85,"by":0,"at":"2026-12-12 01:30","note":"Jason, 2026-12-12: Raise it to 85% (#1136)"}'
  FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM search_index_state WHERE k = 'gate:claude_week_stop_pct');
