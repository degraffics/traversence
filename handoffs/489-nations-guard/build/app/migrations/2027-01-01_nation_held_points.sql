-- #489 (sm-ingest-nations-guard; R33, decisions/0066): where a listing's point on a nation's land is held. The crawler's
-- ingest and its intake (Nations::guardEntity) keep here the point a machine wrote on a nation's land, never deleted, and
-- the listing keeps only Nations::pin's point (a public place within half a mile, or none). Safe twice; writes no rows.
CREATE TABLE IF NOT EXISTS nation_held_points (
  entity_id INT UNSIGNED NOT NULL PRIMARY KEY,
  lat DECIMAL(10,7) NOT NULL,
  lon DECIMAL(10,7) NOT NULL,
  nation VARCHAR(160) NOT NULL,
  shown_lat DECIMAL(10,7) NULL,
  shown_lon DECIMAL(10,7) NULL,
  source VARCHAR(40) NOT NULL,
  held_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
);
