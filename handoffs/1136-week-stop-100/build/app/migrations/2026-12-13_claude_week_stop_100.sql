-- Jason, 2026-12-13 (~01:25 UTC, #1136): "Remove the 95% cap, flip the switch and lets monitor the agents work ... a good test phase
-- from now until Tuesday reset"; and "this is not a tier5 issue". Thresholds claude_week_stop_pct -> 100: the stored value
-- (search_index_state 'gate:claude_week_stop_pct', as Thresholds::set writes it) is set, or inserted when none was stored. Safe twice.
-- Undo: Thresholds & gates (https://traversence.com/admin/config/thresholds#claude-week) -> "Claude: agent work pauses at this share of the week" -> 95.
UPDATE search_index_state
   SET v = '{"v":100,"by":0,"at":"2026-12-13 01:30","note":"Jason, 2026-12-13: remove the cap for the test phase until the weekly reset (#1136)"}',
       v_long = '{"v":100,"by":0,"at":"2026-12-13 01:30","note":"Jason, 2026-12-13: remove the cap for the test phase until the weekly reset (#1136)"}'
 WHERE k = 'gate:claude_week_stop_pct';
INSERT INTO search_index_state (k, v, v_long)
SELECT 'gate:claude_week_stop_pct', '{"v":100,"by":0,"at":"2026-12-13 01:30","note":"Jason, 2026-12-13: remove the cap for the test phase until the weekly reset (#1136)"}', '{"v":100,"by":0,"at":"2026-12-13 01:30","note":"Jason, 2026-12-13: remove the cap for the test phase until the weekly reset (#1136)"}'
  FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM search_index_state WHERE k = 'gate:claude_week_stop_pct');
