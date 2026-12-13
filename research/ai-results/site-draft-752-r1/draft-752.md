PLAN:
- Assumes: app/ui/faq.md is `### Heading` entries, which may include text before the first heading (a preamble); the preamble and entry order are kept from live.
- fromUpload: for app/ui/faq.md, write the live text it sees to releases/<id>/base/app/ui/faq.md ('base' dir made like 'new'); the existing sha stays in live_was.
- Releases::mergeFaq(id, liveText): three-way merge of live, base (the release's old copy) and new, split by '### ' headings through the helper faqEntries.
  - A new heading is added; an edit the release made (new differs from base) is applied onto live.
  - Entries only live added or edited are kept.
  - RuntimeException naming the heading when the release removed a heading that live still holds, when it edited one live removed, or when both sides edited it differently.
  - No base file (older releases): live's text is the old copy. Both-sides edits then go undetected; the removed-heading check still runs.
- movedOnLive and publish's l.1487 check skip app/ui/faq.md, since it is merged and not blocked.
- goLive: before the old-copy loop, if the release carries faq.md, merge live+base+new into releases/<id>/merged/app/ui/faq.md and copy from there. The file's sha is set to the merged sha so ReleaseWatch::compare matches the live bytes. The old copy kept for rollback stays live's faq.md before the write.
- Tests under tools/ and faq.md are written by the apply session. The rebuild of #372 is the apply session's build on this Releases.php.

FILES:
app/lib/Releases.php @ e7579ede7b09813c

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
            file_put_contents($to, $data);
            $list[$n] = ['sha' => hash('sha256', $data), 'size' => strlen($data), 'live_was' => self::liveSha($n)];
=======
            file_put_contents($to, $data);
            if ($n === 'app/ui/faq.md' && is_file(self::liveRoot() . '/' . $n)) {   // the release's old copy, for the faq merge at publish
                $bto = $dir . '/base/' . $n;
                if (!is_dir(dirname($bto))) @mkdir(dirname($bto), 0750, true);
                @copy(self::liveRoot() . '/' . $n, $bto);
            }
            $list[$n] = ['sha' => hash('sha256', $data), 'size' => strlen($data), 'live_was' => self::liveSha($n)];
>>>>>>> NEW
<<<<<<< OLD
        foreach ($r['files'] as $p => $f) { $now = self::liveSha($p); if ($now !== $f['live_was'] && $now !== $f['sha']) $moved[] = $p; }
        if ($moved && $urgent === '') throw
=======
        foreach ($r['files'] as $p => $f) { if ($p === 'app/ui/faq.md') continue; $now = self::liveSha($p); if ($now !== $f['live_was'] && $now !== $f['sha']) $moved[] = $p; }
        if ($moved && $urgent === '') throw
>>>>>>> NEW
<<<<<<< OLD
        // the previous copy of every file first, so a rollback always has it
        foreach ($r['files'] as $p => &$f) {
=======
        // faq.md entries are merged into live's text, so two releases adding entries don't wait on each other
        if (isset($r['files']['app/ui/faq.md'])) {
            $mp = $dir . '/merged/app/ui/faq.md';
            $text = self::mergeFaq((int) $r['id'], (string) @file_get_contents($root . '/app/ui/faq.md'));
            if (!is_dir(dirname($mp)) && !@mkdir(dirname($mp), 0750, true)) throw new RuntimeException('Couldn\'t make the folder for the merged faq.md.');
            file_put_contents($mp, $text);
            $r['files']['app/ui/faq.md']['sha'] = hash('sha256', $text);
            $r['files']['app/ui/faq.md']['size'] = strlen($text);
        }
        // the previous copy of every file first, so a rollback always has it
        foreach ($r['files'] as $p => &$f) {
>>>>>>> NEW
<<<<<<< OLD
            if (!@copy($dir . '/new/' . $p, $tmp) || !@rename($tmp, $live)) {
=======
            $srcFile = $p === 'app/ui/faq.md' ? $dir . '/merged/' . $p : $dir . '/new/' . $p;
            if (!@copy($srcFile, $tmp) || !@rename($tmp, $live)) {
>>>>>>> NEW
<<<<<<< OLD
        foreach ($r['files'] as $p => $f) { if (str_starts_with($p, 'app/migrations/')) continue; $now = self::liveSha($p);
=======
        foreach ($r['files'] as $p => $f) { if (str_starts_with($p, 'app/migrations/') || $p === 'app/ui/faq.md') continue; $now = self::liveSha($p);
>>>>>>> NEW
<<<<<<< OLD
    /** After a failed write: the files already copied go back to their previous copy (or away, if they were new). */
=======
    /** A faq.md as [preamble, [heading line => entry text]], split at '### ' headings. */
    private static function faqEntries(string $t): array
    {
        $parts = preg_split('/^(?=### )/m', $t) ?: [$t];
        $pre = (string) array_shift($parts);
        if ($parts === [] && str_starts_with($t, '### ')) { $parts = [$pre]; $pre = ''; }
        $e = [];
        foreach ($parts as $p) { $h = (string) strtok($p, "\n"); $e[$h] = $p; }
        return [$pre, $e];
    }

    /** The release's new faq.md merged into live's text (three-way against the release's old copy); throws naming the heading on a conflict. */
    private static function mergeFaq(int $id, string $live): string
    {
        $dir = self::dir($id);
        $newT = (string) @file_get_contents($dir . '/new/app/ui/faq.md');
        $baseF = $dir . '/base/app/ui/faq.md';
        $hasBase = is_file($baseF);
        $baseT = $hasBase ? (string) file_get_contents($baseF) : $live;
        [, $b] = self::faqEntries($baseT);
        [, $n] = self::faqEntries($newT);
        [$pre, $l] = self::faqEntries($live);
        foreach ($b as $h => $txt) if (!isset($n[$h])) throw new RuntimeException('faq.md: the release removes the entry "' . mb_substr($h, 4, 80) . '"; a FAQ release keeps every heading (its link would change).');
        foreach ($n as $h => $txt) {
            $edited = !isset($b[$h]) || $b[$h] !== $txt;
            if (!$edited) continue;
            if (isset($b[$h]) && !isset($l[$h])) throw new RuntimeException('faq.md: the release edits "' . mb_substr($h, 4, 80) . '", which live has removed.');
            if (isset($b[$h]) && $hasBase && $l[$h] !== $b[$h] && $l[$h] !== $txt) throw new RuntimeException('faq.md: "' . mb_substr($h, 4, 80) . '" was edited both on live and in the release.');
            $l[$h] = $txt;
        }
        $out = $pre;
        foreach ($l as $txt) $out .= (substr($out, -1) === "\n" || $out === '' ? '' : "\n") . $txt;
        return $out;
    }

    /** After a failed write: the files already copied go back to their previous copy (or away, if they were new). */
>>>>>>> NEW
