-- #1136 r8b (2026-12-12): release #545 (ticket #224) passed its release check and both its reviews (moves 10039, 10049), but its
-- publish at 01:42 UTC was refused for want of a staff session ("Sign in with your staff login first": TaskCall::onRecord runs in a web
-- request) and its hold (agenthold:545) was cleared, so no tick looks at it again. This puts the hold back, only while #545 is still on
-- staging and has none: the next releases_tick (agentReviewed) reads its two passes and publishes it. Inserts one row; safe to run twice.
-- Undo: nothing to undo once #545 is live (agentReviewed deletes the row); before that, Releases -> #545 -> Withdraw.
INSERT INTO site_release_settings (k, v)
SELECT 'agenthold:545', 'Held for its reviews: task #224''s build changes what visitors see; looked at again after its publish was refused for want of a staff session (#1136 r8b).'
  FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM site_release_settings WHERE k = 'agenthold:545')
   AND EXISTS (SELECT 1 FROM site_releases WHERE id = 545 AND state = 'staged');
