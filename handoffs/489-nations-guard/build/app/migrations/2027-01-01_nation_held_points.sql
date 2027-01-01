-- #489 (sm-ingest-nations-guard; R33, decisions/0066): where a listing's point on a nation's land is held. Every machine
-- write of a listing's point (the crawler's ingest and intake, the Geocoder, the walk over stored points: Nations::guardEntity)
-- keeps here the raw point on a nation's land before the listing changes, and the listing keeps only Nations::pin's point
-- (a public place within half a mile, or none). One row per raw point (entity_id + lat + lon): never overwritten or
-- deleted; undone_at marks an Undo, the row kept: a confirmed undo (Nations::undoHold: undo_ticket, undo_role, undo_why
-- 'off-land' or 'nation-opens', confirmed_by the Editor, undo_source the public source; only it is exempt from holding) or
-- the release's rollback (Nations::undoSource: undone_by 'rollback' with undo_ticket; never exempt, held again by the next
-- machine write). Safe twice; writes no rows.
CREATE TABLE IF NOT EXISTS nation_held_points (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity_id INT UNSIGNED NOT NULL,
  lat DECIMAL(10,7) NOT NULL,
  lon DECIMAL(10,7) NOT NULL,
  nation VARCHAR(160) NOT NULL,
  shown_lat DECIMAL(10,7) NULL,
  shown_lon DECIMAL(10,7) NULL,
  source VARCHAR(40) NOT NULL,
  held_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  undone_at DATETIME NULL,
  undone_by VARCHAR(80) NULL,
  undo_ticket VARCHAR(40) NULL,
  undo_role VARCHAR(40) NULL,
  undo_why VARCHAR(40) NULL,
  confirmed_by VARCHAR(80) NULL,
  undo_source VARCHAR(300) NULL,
  UNIQUE KEY entity_point (entity_id, lat, lon),
  KEY by_source (source)
);
