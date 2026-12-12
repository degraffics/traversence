PLAN:
- This is a confirm ticket. I cannot see the live mirror's sha, release #516's record, or any ticket's records, so I cannot re-verify them from the files given. That check is run on the live site, not here.
- ReleaseWatch::check records "Release #n (zip) synced and byte-checked by the site (url): Live, byte-checked: ..." on each ticket from ticketsOf. PmCommand::BYTE_CHECK matches the first alternative "synced and byte-checked" (`byte-?checked` with the hyphen). No wording gap, so no change to PmCommand.php.
- Assumes: QueueDispatch::record stores kind 'outcome' with the body unchanged, and QueueDispatch::records returns it; byteChecked and mismatches both accept kind 'outcome'.
- Assumes: GaugeTasks reads PmCommand::byteChecked for Confirmation → Done.
- Backfill gap: tickNow skips releases whose watch state is 'checked' or 'before'. Releases checked before the G21b fix never told their tickets, and nothing revisits them. #921's own live releases are in this gap if they were checked earlier. A small in-place extension: when check() finds a release already 'checked', tickNow tells its tickets once, recording a flag 'told' in its watch state. It stays inside ReleaseWatch.php.
- Change: in tickNow, for a release whose state is 'checked' and without 'told', call a new backfill method and mark 'told'. Bound by MAX_WAITING per run to stay light on the database. No GitHub calls: it uses the stored sync sha. The commit url is built from REPO and the stored sha.
- Tests are written by the applying session (tools/): a live release's ticket gets the outcome matching PmCommand::BYTE_CHECK.

FILES:
app/lib/ReleaseWatch.php @ 38e5e46b3c4ec419

CHANGES:
=== app/lib/ReleaseWatch.php ===
<<<<<<< OLD
        $rows = []; $late = [];
        foreach ($pdo->query("SELECT r.id, s.v FROM site_releases r LEFT JOIN site_release_settings s ON s.k = CONCAT('sw:', r.id) WHERE r.state = 'live' AND r.live_at > NOW() - INTERVAL 2 DAY ORDER BY r.id")->fetchAll(PDO::FETCH_NUM) as [$rid, $v]) {
            $sw = $v === null ? [] : (json_decode((string) $v, true) ?: []);
            if (in_array((string) ($sw['state'] ?? ''), self::DONE_STATES, true)) continue;
=======
        $rows = []; $late = []; $told = 0;
        foreach ($pdo->query("SELECT r.id, s.v FROM site_releases r LEFT JOIN site_release_settings s ON s.k = CONCAT('sw:', r.id) WHERE r.state = 'live' AND r.live_at > NOW() - INTERVAL 2 DAY ORDER BY r.id")->fetchAll(PDO::FETCH_NUM) as [$rid, $v]) {
            $sw = $v === null ? [] : (json_decode((string) $v, true) ?: []);
            if (in_array((string) ($sw['state'] ?? ''), self::DONE_STATES, true)) {
                // G21b backfill: a release byte-checked before its tickets were told (check() now tells them) gets its outcome once
                if (($sw['state'] ?? '') === 'checked' && empty($sw['told']) && !empty($sw['sync']) && $told < self::MAX_WAITING) {
                    try {
                        $rr = Releases::get($pdo, (int) $rid);
                        if ($rr) {
                            $url = 'https://github.com/' . self::REPO . '/commit/' . $sw['sync'];
                            foreach (self::ticketsOf($pdo, $rr) as $tid)
                                self::recordOn($pdo, $tid, 'outcome', 'Release #' . (int) $rid . ' (' . (string) $rr['zip_name'] . ') synced and byte-checked by the site (' . $url . '): Live, byte-checked against the 3-way sync\'s commit ' . substr((string) $sw['sync'], 0, 7) . '.');
                            $sw['told'] = 1; self::put($pdo, (string) $rid, $sw); $told++;
                        }
                    } catch (Throwable $e) { error_log('release watch backfill #' . $rid . ': ' . $e->getMessage()); }
                }
                continue;
            }
>>>>>>> NEW

QUESTIONS:
- Does release #516 match the mirror's sha (011df762...), and does each live release's ticket carry the outcome record? Only a run on the live site can say, so the applying session or a person must check.
