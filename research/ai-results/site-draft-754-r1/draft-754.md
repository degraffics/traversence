PLAN:
- Releases.php: add `Releases::digestStats(PDO $pdo, string $from, string $to): array`. It reads only `site_releases`, with `$from` and `$to` as UTC 'Y-m-d H:i:s' bounds, `$to` exclusive. It returns `['items' => [[id, title, live_at]], 'count' => int, 'per_day' => float, 'median_min' => ?int]`. The median is of minutes from `created_at` to `live_at`. Nothing is stored.
- DailyReport.php::build adds 'live'. It calls `Releases::digestStats` for yesterday in Arizona, with the window converted to UTC. "What needs Jason" is the existing 'now' section and its Founder rulings, which are already in `sections`, so nothing duplicates them. The subject gets "N live". An all-clear day with releases is not "all clear".
- html() and text() show a "Went live" box. html() builds it with `box()`, and the box lists each release, the per-day count and the median inbox-to-Live time.
- FounderMail.php::messages: a message whose id starts with 'live:' or whose subject matches `/\bis live\b|: Live$/i` is skipped, so no per-release Live email goes out. decision(), critical(), batch(), tokenExpiry() and alarms are untouched, so they still go at once.
- Assumes: `Releases::decode` casts `created_at` and `live_at` as strings, so no `Releases` change beyond the new method is needed.
- Assumes: `Releases::ensure($pdo)` has been called by `digestStats`, which it does itself.
- Assumes: the digest window is yesterday in Arizona (`DailyReport::TZ`), converted to UTC, because `live_at` is stored in UTC (`gmdate`). `created_at` is written with `NOW()` in the DB timezone, so the median is a difference of two timestamps and is computed with `TIMESTAMPDIFF` in SQL to stay consistent.
- Assumes: the "no per-release Live email" check, and the apply session's test under tools/, are the apply session's job; the session manager's change to stop writing Live messages is the follow-up named in the ticket.

FILES:
app/lib/Releases.php @ 6ec4da66068da58e
app/lib/DailyReport.php @ a65c321ded0b1dee
app/lib/FounderMail.php @ 7553d8c81d6e4aa3

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
    /** A build that came from git (a Claude build, released through the inbox), not a person's upload. */
=======
    /**
     * The daily digest's numbers (#754): releases that went live in [$from, $to) (UTC 'Y-m-d H:i:s'), each with id, title and
     * live_at, the count per day over the window, and the median minutes from created_at (the git inbox) to live_at.
     * Reads only; nothing is stored. ['items' => [[id, title, live_at]], 'count', 'per_day', 'median_min' (null with none)].
     */
    public static function digestStats(PDO $pdo, string $from, string $to): array
    {
        self::ensure($pdo);
        $out = ['items' => [], 'count' => 0, 'per_day' => 0.0, 'median_min' => null];
        try {
            $st = $pdo->prepare('SELECT id, title, live_at, TIMESTAMPDIFF(MINUTE, created_at, live_at) AS mins FROM site_releases WHERE live_at IS NOT NULL AND live_at >= ? AND live_at < ? ORDER BY live_at');
            $st->execute([$from, $to]);
            $mins = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $x) {
                $out['items'][] = [(int) $x['id'], (string) $x['title'], (string) $x['live_at']];
                $mins[] = max(0, (int) $x['mins']);
            }
            $n = count($mins);
            $out['count'] = $n;
            $days = max(1.0, (strtotime($to . ' UTC') - strtotime($from . ' UTC')) / 86400);
            $out['per_day'] = round($n / $days, 1);
            if ($n) {
                sort($mins);
                $out['median_min'] = $n % 2 ? $mins[intdiv($n, 2)] : (int) round(($mins[$n / 2 - 1] + $mins[$n / 2]) / 2);
            }
        } catch (Throwable $e) { error_log('digestStats: ' . $e->getMessage()); }
        return $out;
    }

    /** A build that came from git (a Claude build, released through the inbox), not a person's upload. */
>>>>>>> NEW

=== app/lib/DailyReport.php ===
<<<<<<< OLD
        $n = count($sec['now'][1]); $d = count($sec['today'][1]); $w = count($sec['wait'][1]); $at = count($alarms['open']);
        $clear = !$n && !$d && !$w && !$bad && !$at;
        $subject = 'Traversence today: ' . ($clear ? 'all clear' : implode(' · ', array_filter([
            $n ? $n . ' need' . ($n === 1 ? 's' : '') . ' you now' : '', $d ? $d . ' today' : '', $w ? $w . ' can wait' : '',
=======
        // what went live yesterday (Arizona), with releases per day and the median inbox-to-Live time (#754); read only
        $live = ['items' => [], 'count' => 0, 'per_day' => 0.0, 'median_min' => null];
        try {
            require_once __DIR__ . '/Releases.php';
            $utc = new DateTimeZone('UTC');
            $l0 = (clone self::now())->modify('yesterday')->setTime(0, 0, 0);
            $l1 = (clone $l0)->modify('+1 day');
            $live = Releases::digestStats($pdo, (clone $l0)->setTimezone($utc)->format('Y-m-d H:i:s'), (clone $l1)->setTimezone($utc)->format('Y-m-d H:i:s'));
        } catch (Throwable) {}
        $n = count($sec['now'][1]); $d = count($sec['today'][1]); $w = count($sec['wait'][1]); $at = count($alarms['open']); $lv = (int) $live['count'];
        $clear = !$n && !$d && !$w && !$bad && !$at && !$lv;
        $subject = 'Traversence today: ' . ($clear ? 'all clear' : implode(' · ', array_filter([
            $n ? $n . ' need' . ($n === 1 ? 's' : '') . ' you now' : '', $lv ? $lv . ' live' : '', $d ? $d . ' today' : '', $w ? $w . ' can wait' : '',
>>>>>>> NEW
<<<<<<< OLD
        return ['subject' => $subject, 'date' => self::now()->format('l, F j'), 'sections' => $sec, 'status' => $status, 'bad' => $bad, 'control' => $control, 'alarms' => $alarms,
=======
        return ['subject' => $subject, 'date' => self::now()->format('l, F j'), 'sections' => $sec, 'status' => $status, 'bad' => $bad, 'control' => $control, 'alarms' => $alarms, 'live' => $live,
>>>>>>> NEW
<<<<<<< OLD
        $al = (array) ($r['alarms'] ?? []);
        if (!empty($al['open']) || !empty($al['recovered'])) {
            $h .= '<details style="' . $box . '"><summary style="' . $sum . '">Alarms
=======
        $lv = (array) ($r['live'] ?? []);
        if (!empty($lv['count'])) {
            $in = '';
            foreach ((array) $lv['items'] as [$lid, $lt, $la]) $in .= '<div style="padding:6px 0;border-top:1px solid #EEE3CA;font-size:14px">#' . (int) $lid . ' ' . $e($lt) . '</div>';
            $in .= '<div style="padding:6px 0;border-top:1px solid #EEE3CA;font-size:13px;color:#5C4632">' . $e(self::liveFacts($lv)) . '</div>';
            $h .= self::box('Went live', (string) (int) $lv['count'], $in);
        }
        $al = (array) ($r['alarms'] ?? []);
        if (!empty($al['open']) || !empty($al['recovered'])) {
            $h .= '<details style="' . $box . '"><summary style="' . $sum . '">Alarms
>>>>>>> NEW
<<<<<<< OLD
    /** 5 → "5 am". */
=======
    /** "2 releases per day · median inbox to Live 45 min". */
    private static function liveFacts(array $lv): string
    {
        $m = $lv['median_min'] ?? null;
        return $lv['per_day'] . ' release' . ((float) $lv['per_day'] === 1.0 ? '' : 's') . ' per day · median inbox to Live ' . ($m === null ? 'n/a' : ($m >= 120 ? round($m / 60, 1) . ' h' : (int) $m . ' min'));
    }

    /** 5 → "5 am". */
>>>>>>> NEW
<<<<<<< OLD
        $al = (array) ($r['alarms'] ?? []);
        if (!empty($al['open']) || !empty($al['recovered'])) {
            $t .= 'ALARMS
=======
        $lv = (array) ($r['live'] ?? []);
        if (!empty($lv['count'])) {
            $t .= 'WENT LIVE (' . (int) $lv['count'] . ")\n";
            foreach ((array) $lv['items'] as [$lid, $lt, $la]) $t .= '- #' . (int) $lid . ' ' . $lt . "\n";
            $t .= self::liveFacts($lv) . "\n\n";
        }
        $al = (array) ($r['alarms'] ?? []);
        if (!empty($al['open']) || !empty($al['recovered'])) {
            $t .= 'ALARMS
>>>>>>> NEW

=== app/lib/FounderMail.php ===
<<<<<<< OLD
            if (!is_array($m) || !preg_match('/^[A-Za-z0-9._:-]{1,80}$/', (string) ($m['id'] ?? '')) || trim((string) ($m['subject'] ?? '')) === '') continue;
=======
            if (!is_array($m) || !preg_match('/^[A-Za-z0-9._:-]{1,80}$/', (string) ($m['id'] ?? '')) || trim((string) ($m['subject'] ?? '')) === '') continue;
            // a release's Live notice goes in the daily digest, never as its own email (#754)
            if (str_starts_with((string) $m['id'], 'live:') || preg_match('/\bis live\b|: Live$/i', trim((string) $m['subject']))) continue;
>>>>>>> NEW

QUESTIONS:
- None. The "Alarms" and "ALARMS" OLD blocks I used are cut at the start of lines that were truncated in the files carried; if either does not match exactly once, anchor on the preceding `$al = (array) ($r['alarms'] ?? []);` line, which differs between html() and text() only by the following line.
