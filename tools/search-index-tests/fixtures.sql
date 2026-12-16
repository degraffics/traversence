-- #747's fixtures: one of each case the search rules decide (decisions/0181 §4). Safe twice.
DROP DATABASE IF EXISTS lv747; CREATE DATABASE lv747 CHARACTER SET utf8mb4; USE lv747;
CREATE TABLE entities (id INT PRIMARY KEY, entity_type VARCHAR(20), name VARCHAR(200), status VARCHAR(40), is_suppressed TINYINT DEFAULT 0,
  category_id INT NULL, micro_cluster_id INT NULL, latitude DOUBLE NULL, longitude DOUBLE NULL, owner_user_id INT NULL, updated_at DATETIME DEFAULT '2026-12-01');
INSERT INTO entities (id, entity_type, name, status, is_suppressed) VALUES
 (101, 'merchant', 'Unclaimed Diner', 'unclaimed', 0),
 (102, 'merchant', 'Verified Diner', 'verified', 0),
 (103, 'merchant', 'Claimed Unverified Diner', 'claimed-unverified', 0),
 (104, 'merchant', 'Pending Diner', 'pending-verification', 0),
 (105, 'merchant', 'Trial Diner', 'verified', 0),
 (106, 'merchant', 'Suppressed Diner', 'verified', 1),
 (107, 'merchant', 'Hidden Diner', 'hidden', 0),
 (108, 'merchant', 'Domestic Violence Shelter', 'unclaimed', 0);
CREATE TABLE subscriptions (id INT AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(20), owner_id INT, status VARCHAR(20));
INSERT INTO subscriptions (owner_type, owner_id, status) VALUES ('listing', 105, 'trial'), ('listing', 102, 'active');
CREATE TABLE landmark_loads (id INT PRIMARY KEY);
CREATE TABLE landmarks (gnis_id INT PRIMARY KEY, name VARCHAR(200), fclass VARCHAR(40) DEFAULT 'Arch', state VARCHAR(4) DEFAULT 'NM', near_town VARCHAR(80) DEFAULT '',
  zip5 VARCHAR(5) DEFAULT '', nation VARCHAR(120) DEFAULT '', status VARCHAR(20), lat DOUBLE DEFAULT 36.7, lon DOUBLE DEFAULT -108.2, file VARCHAR(20) DEFAULT 'gnis', wiki_title VARCHAR(200) DEFAULT '', wd_desc VARCHAR(200) DEFAULT '', extract TEXT, qid VARCHAR(20) DEFAULT '', category_id INT NULL, updated_at DATETIME NULL);
INSERT INTO landmarks (gnis_id, name, nation, status) VALUES (201, 'Shown Arch', '', 'shown'), (202, 'Approved Butte', '', 'approved'),
 (203, 'Story Spring', '', 'story_only'), (204, 'Held Kiva', '', 'waiting'), (205, 'Nation Mesa', 'Navajo Nation', 'shown'), (206, 'Closed Canyon', '', 'closed');
CREATE TABLE place_guides (place_key VARCHAR(40) PRIMARY KEY, sections MEDIUMTEXT, elevation_ft INT NULL, status VARCHAR(20), published_at DATETIME NULL, linked_at DATETIME NULL,
  updated_at DATETIME NULL, draft_status VARCHAR(20) DEFAULT '', draft_at DATETIME NULL, draft_info TEXT NULL, field_notes TEXT NULL);
INSERT INTO place_guides (place_key, sections, status, draft_info, updated_at) VALUES
 ('hub:1', '{"glance":"A written guide."}', 'live', NULL, '2026-12-02'),
 ('hub:2', '{"glance":"Quick first look."}', 'live', '{"first_look":true}', '2026-12-02'),
 ('hub:3', '{"glance":"Still a draft."}', 'draft', NULL, '2026-12-02'),
 ('hub:4', '{"glance":"Taken down while we look."}', 'live', NULL, '2026-12-02'),
 ('hub:5', '{}', 'live', NULL, '2026-12-02');
CREATE TABLE takedowns (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(20), ref VARCHAR(60), section VARCHAR(40) DEFAULT '', status VARCHAR(20), hidden_at DATETIME NULL, prior TEXT NULL);
INSERT INTO takedowns (kind, ref, section, status, hidden_at) VALUES ('guide', 'hub:4', '', 'hidden', '2026-12-03');
CREATE TABLE heritage_facts (id INT PRIMARY KEY, place_key VARCHAR(40));
CREATE TABLE hubs (id INT PRIMARY KEY, name VARCHAR(100), slug VARCHAR(100), description TEXT, hub_number INT NULL);
INSERT INTO hubs (id, name, slug, description) VALUES (1, 'Four Corners', 'four-corners', ''), (2, 'First Look Hub', 'first-look', ''), (3, 'Draft Hub', 'draft-hub', ''), (4, 'Held Hub', 'held-hub', ''), (5, 'Empty Hub', 'empty-hub', '');
CREATE TABLE anchors (id INT PRIMARY KEY, slug VARCHAR(100), name VARCHAR(100), zips TEXT, cluster_id INT NULL, state VARCHAR(4) DEFAULT '');
CREATE TABLE geo_hubs (id INT PRIMARY KEY, hub_id INT, name VARCHAR(100), slug VARCHAR(100), description TEXT, status VARCHAR(20));
CREATE TABLE micro_clusters (id INT PRIMARY KEY, geo_hub_id INT, name VARCHAR(100), slug VARCHAR(100), primary_zip VARCHAR(5), associated_zips TEXT, center_lat DOUBLE NULL, center_lon DOUBLE NULL);
CREATE TABLE zip_coordinates (zip VARCHAR(5) PRIMARY KEY, latitude DOUBLE, longitude DOUBLE);
CREATE TABLE journeys (id INT PRIMARY KEY, author_id INT, voice VARCHAR(20) DEFAULT 'me', category VARCHAR(40) DEFAULT 'trip', title VARCHAR(200), place_key VARCHAR(40) DEFAULT '', place_label VARCHAR(100) DEFAULT '', scope_keys TEXT, was_here TINYINT DEFAULT 0, body TEXT, video_url VARCHAR(200) DEFAULT '', flags VARCHAR(200) DEFAULT '', listings VARCHAR(200) DEFAULT '', partnership TINYINT DEFAULT 0, status VARCHAR(20), hidden_reason VARCHAR(200) DEFAULT '', mature TINYINT DEFAULT 0, pin_lat DOUBLE NULL, pin_lon DOUBLE NULL, was_time VARCHAR(40) NULL, caution VARCHAR(200) DEFAULT '', reuse VARCHAR(20) DEFAULT '', views INT DEFAULT 0, likes INT DEFAULT 0, comments INT DEFAULT 0, created_at DATETIME DEFAULT '2026-12-01', published_at DATETIME DEFAULT '2026-12-01', updated_at DATETIME NULL);
INSERT INTO journeys (id, author_id, title, body, status, mature) VALUES (301, 1, 'Published trip', 'We went.', 'published', 0), (302, 1, 'Draft trip', 'Soon.', 'draft', 0), (303, 1, 'Mature trip', 'Late night.', 'published', 1), (304, 1, 'Hidden trip', 'Gone.', 'hidden', 0);
CREATE TABLE journey_media (id INT PRIMARY KEY, journey_id INT, url VARCHAR(200), width INT, pos INT, sort INT DEFAULT 0);
CREATE TABLE journey_comments (id INT PRIMARY KEY, journey_id INT, user_id INT, body TEXT, created_at DATETIME, status VARCHAR(20) DEFAULT 'visible');
CREATE TABLE journey_likes (journey_id INT, user_id INT);
CREATE TABLE contributors (user_id INT PRIMARY KEY, status VARCHAR(20));
CREATE TABLE journey_coauthors (id INT PRIMARY KEY, journey_id INT, user_id INT, status VARCHAR(20), invited_at DATETIME NULL);
CREATE TABLE how_guides (id INT PRIMARY KEY, title VARCHAR(200), status VARCHAR(20), steps TEXT, sources TEXT);
INSERT INTO how_guides VALUES (401, 'Published how-to', 'published', '[]', '[]'), (402, 'Draft how-to', 'draft', '[]', '[]');
CREATE TABLE resource_guides (id INT PRIMARY KEY, title VARCHAR(200), status VARCHAR(20), area VARCHAR(100) DEFAULT '');
CREATE TABLE resource_entries (id INT PRIMARY KEY, guide_id INT, pos INT);
INSERT INTO resource_guides (id, title, status) VALUES (501, 'Live resources', 'live'), (502, 'Draft resources', 'draft');
CREATE TABLE categories (id INT PRIMARY KEY, name VARCHAR(100), parent_id INT NULL, slug VARCHAR(100) DEFAULT '');
CREATE TABLE entity_metadata (id INT AUTO_INCREMENT PRIMARY KEY, entity_id INT, meta_key VARCHAR(60), meta_value JSON);
INSERT INTO entity_metadata (entity_id, meta_key, meta_value) VALUES (101, 'city', '"Farmington"'), (101, 'state', '"NM"'), (102, 'city', '"Farmington"'), (105, 'city', '"Aztec"');
CREATE TABLE users (id INT PRIMARY KEY, is_admin TINYINT DEFAULT 0, session_version INT DEFAULT 0, display_name VARCHAR(100) DEFAULT 'Ana', created_at DATETIME DEFAULT '2026-01-01', is_suspended TINYINT DEFAULT 0);
INSERT INTO users (id) VALUES (1);
CREATE TABLE rec_loads (id INT PRIMARY KEY);
CREATE TABLE rec_places (ridb_id VARCHAR(20) PRIMARY KEY, name VARCHAR(200), hidden TINYINT DEFAULT 0, lat DOUBLE NULL, lon DOUBLE NULL, kind VARCHAR(40) DEFAULT 'Campground', agency VARCHAR(100) DEFAULT 'USFS', description TEXT, state VARCHAR(4) DEFAULT 'NM');
INSERT INTO rec_places (ridb_id, name, hidden) VALUES ('f1001', 'Shown Campground', 0), ('f1002', 'Hidden Campground', 1);
