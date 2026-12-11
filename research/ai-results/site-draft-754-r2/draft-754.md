PLAN:
Assumes: Releases::STATES, site_releases columns (id, title, state, created_at, live_at) as shown in Releases.php. UTC window is passed in as 'Y-m-d H:i:s' strings.
Assumes: DailyReport::now() is Arizona time; the UTC window for "yesterday AZ" is computed by converting the AZ day's start and end to UTC.
Assumes: a message's 'id' (FounderMail::allMessages) and 'subject' are strings; the Live mail is recognised by an id starting "live:" or a subject ending ": Live" or containing "is live" (case-insensitive).
Releases::digestStats(PDO,string,string) reads site_releases only, stores nothing: live releases whose live_at falls in [from,to), with count, per_day, median minutes created_at→live_at. The median is computed in PHP from TIMESTAMPDIFF values (odd/even/empty handled).
DailyReport::build adds 'live' (stats), puts "N live" in the subject, and a day with releases is not "all clear".
DailyReport::html adds a "Went live" box via box(); text() adds the same lines. "What needs Jason" stays the existing "now" section and Founder rulings.
FounderMail::messages skips Live messages, so no per-release Live email goes. Alarms (critical, decision, batch, tokenExpiry) are untouched and still go at once.
The change is split into several OLD blocks, each a unique single line from the carried text. The earlier alarm-block question is dropped: no Alarms lines are used as OLD anchors.
The test under tools/ and faq.md are written by the applying session.

FILES:
app/lib/Releases.php @ 5d96cc06dcf76826
app/lib/DailyReport.php @ a65c321ded0b1dee
app/lib/FounderMail.php @ 7553d8c81d6e4aa3

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
    /** A build that came from git (a Claude build, released through the inbox), not a person's upload. */
=======
    /**
     * The daily digest's numbers (#754): the releases that went live in the UTC window [$from, $to), read from site_releases
     * only (nothing stored). ['releases' => [[id, title, live_at]], 'count', 'per_day', 'median_min' (created_at to live_at, null when none)].
     */
    public static function digestStats(PDO $pdo, string $from, string $to): array
    {
        self::ensure($pdo);
        $st = $pdo->prepare("SELECT id, title, live_at, TIMESTAMPDIFF(MINUTE, created_at, live_at) AS mins FROM site_releases WHERE live_at IS NOT NULL AND live_at >= ? AND live_at < ? ORDER BY live_at");
        $st->execute([$from, $to]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $mins = array_map(fn ($x) => (int) $x['mins'], $rows);
        sort($mins);
        $n = count($mins); $median = null;
        if ($n) $median = $n % 2 ? (float) $mins[intdiv($n, 2)] : ($mins[$n / 2 - 1] + $mins[$n / 2]) / 2;
        $days = max(1.0, (strtotime($to . ' UTC') - strtotime($from . ' UTC')) / 86400);
        return ['releases' => array_map(fn ($x) => [(int) $x['id'], (string) $x['title'], (string) $x['live_at']], $rows),
                'count' => $n, 'per_day' => round($n / $days, 1), 'median_min' => $median];
    }

    /** A build that came from git (a Claude build, released through the inbox), not a person's upload. */
>>>>>>> NEW

=== app/lib/DailyReport.php ===
<<<<<<< OLD
        $n = count($sec['now'][1]); $d = count($sec['today'][1]); $w = count($sec['wait'][1]); $at = count($alarms['open']);
        $clear = !$n && !$d && !$w && !$bad && !$at;
=======
        // what went live yesterday (Arizona day, as UTC), from the release records (#754)
        $live = ['releases' => [], 'count' => 0, 'per_day' => 0.0, 'median_min' => null];
        try {
            require_once __DIR__ . '/Releases.php';
            $az = new DateTimeZone(self::TZ); $utc = new DateTimeZone('UTC');
            $a0 = (new DateTime('yesterday', $az))->setTime(0, 0, 0); $a1 = (clone $a0)->modify('+1 day');
            $live = Releases::digestStats($pdo, $a0->setTimezone($utc)->format('Y-m-d H:i:s'), $a1->setTimezone($utc)->format('Y-m-d H:i:s'));
        } catch (Throwable) {}
        $n = count($sec['now'][1]); $d = count($sec['today'][1]); $w = count($sec['wait'][1]); $at = count($alarms['open']);
        $clear = !$n && !$d && !$w && !$bad && !$at && !$live['count'];
>>>>>>> NEW
<<<<<<< OLD
            $n ? $n . ' need' . ($n === 1 ? 's' : '') . ' you now' : '', $d ? $d . ' today' : '', $w ? $w . ' can wait' : '',
=======
            $live['count'] ? $live['count'] . ' live' : '',
            $n ? $n . ' need' . ($n === 1 ? 's' : '') . ' you now' : '', $d ? $d . ' today' : '', $w ? $w . ' can wait' : '',
>>>>>>> NEW
<<<<<<< OLD
        return ['subject' => $subject, 'date' => self::now()->format('l, F j'), 'sections' => $sec,
=======
        return ['subject' => $subject, 'date' => self::now()->format('l, F j'), 'live' => $live, 'sections' => $sec,
>>>>>>> NEW
<<<<<<< OLD
        foreach ($r['sections'] as $k => [$title, $lines]) {
            if (!$lines) continue;
            $h .= '<details style="' . $box . '"><summary style="' . $sum . '">' . $e($title)
=======
        $lv = (array) ($r['live'] ?? []);
        if (!empty($lv['count'])) {
            $in = '';
            foreach ($lv['releases'] as [$rid, $rt]) $in .= '<div style="padding:6px 0;border-top:1px solid #EEE3CA;font-size:14px">#' . (int) $rid . ' ' . $e($rt) . '</div>';
            $in .= '<div style="padding:6px 0;border-top:1px solid #EEE3CA;font-size:13px;color:#5C4632">' . $e(self::liveStats($lv)) . '</div>';
            $h .= self::box('Went live', (string) $lv['count'], $in);
        }
        foreach ($r['sections'] as $k => [$title, $lines]) {
            if (!$lines) continue;
            $h .= '<details style="' . $box . '"><summary style="' . $sum . '">' . $e($title)
>>>>>>> NEW
<<<<<<< OLD
    /** 5 → "5 am". */
=======
    /** "3 releases per day · median inbox to Live 42 min". */
    private static function liveStats(array $lv): string
    {
        $m = $lv['median_min'];
        return $lv['per_day'] . ' release' . ($lv['per_day'] == 1 ? '' : 's') . ' per day · median inbox to Live ' . ($m === null ? 'n/a' : ($m >= 120 ? round($m / 60, 1) . ' h' : round($m) . ' min'));
    }

    /** 5 → "5 am". */
>>>>>>> NEW
<<<<<<< OLD
        if ($r['clear']) $t .= "All clear: nothing needs you, and every system check is OK.\n\n";
=======
        if ($r['clear']) $t .= "All clear: nothing needs you, and every system check is OK.\n\n";
        $lv = (array) ($r['live'] ?? []);
        if (!empty($lv['count'])) {
            $t .= 'WENT LIVE (' . $lv['count'] . ")\n";
            foreach ($lv['releases'] as [$rid, $rt]) $t .= '- #' . (int) $rid . ' ' . $rt . "\n";
            $t .= self::liveStats($lv) . "\n\n";
        }
>>>>>>> NEW

=== app/lib/FounderMail.php ===
<<<<<<< OLD
            if (!is_array($m) || !preg_match('/^[A-Za-z0-9._:-]{1,80}$/', (string) ($m['id'] ?? '')) || trim((string) ($m['subject'] ?? '')) === '') continue;
=======
            if (!is_array($m) || !preg_match('/^[A-Za-z0-9._:-]{1,80}$/', (string) ($m['id'] ?? '')) || trim((string) ($m['subject'] ?? '')) === '') continue;
            // no per-release Live email: what went live is in the daily digest (#754)
            if (str_starts_with((string) $m['id'], 'live:') || preg_match('/is live|:\s*Live\b/i', (string) $m['subject'])) continue;
>>>>>>> NEW
