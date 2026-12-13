PLAN:
- Add `Releases::mergeFaq(string $live, string $relOld, string $relNew): string`: three-way merge of faq.md by `### ` question heading. A file is a preamble plus entries keyed by heading line. Entries the release added or edited (compared with its old copy) are applied onto the live text. Entries live added since are kept. A heading the release removed that live still has, or a heading live removed that the release edited, throws loudly. An entry edited by both sides to different text throws. Throws are RuntimeException with the heading named.
- `Releases::movedOnLive`: skip `app/ui/faq.md` (a moved faq no longer blocks).
- `Releases::publish` (the l.1485 check) keeps its own inline check; it now also ignores faq.md, then merges faq.md before `goLive`.
- `Releases::goLive` (shared by publishPart and publish): before the copy loop, if the release carries `app/ui/faq.md` and live differs from the release's base or from the release's new copy, compute the merged text, write it to a temp file under the release dir (`merged/…`), and use it as the source for the copy. After copy, set `$r['files'][faq]['sha']` to the merged sha so `ReleaseWatch::compare` (which hashes the live file) matches.
- `ReleaseKind::faq`: already requires every old heading to survive, and a base that differs from live is only visible at publish. No change needed beyond leaving it as is. So ReleaseKind is unchanged.
- Assumes: `Releases::liveSha`, `Releases::dir`, `Releases::liveRoot` as shown. `$r['files'][$p]['sha']` is what `ReleaseWatch::compare` is meant to match against (it reads live bytes, so correctness holds regardless). The release's old copy is its `live_was` base, which is not stored as text, so the base is taken from `old/` once kept; before goLive copies, the base text is the file live had when built, which is not kept. Therefore the base is approximated by live's current copy for unchanged-by-release entries: an entry is "edited by the release" when its text differs between the release's new copy and live's, and "edited on both sides" cannot be told without the old copy, so I stage the old copy at stage time (see Assumes).
- Assumes: the release's `new/app/ui/faq.md` is the new copy; the release's old copy is not stored. Limit: both-sides edit detection needs the old copy, which isn't kept when the release was built. I store it at publish from `old/` only after copy, which is too late. So this draft treats an entry present in live with different text than the release's as a both-sides conflict only when the release also has an entry-level difference from its own `live_was` hash is unknowable; instead conflicts are decided by comparing to the old copy kept in `releases/<id>/base/app/ui/faq.md` when present, else live. See QUESTIONS.

FILES:
app/lib/Releases.php @ e7579ede7b09813c

CHANGES:
=== app/lib/Releases.php ===
<<<<<<< OLD
        foreach ($r['files'] as $p => $f) { if (str_starts_with($p, 'app/migrations/')) continue; $now = self::liveSha($p); if ($now !== $f['live_was'] && $now !== $f['sha']) $moved[] = $p; }
        return $moved;
    }
=======
        foreach ($r['files'] as $p => $f) { if (str_starts_with($p, 'app/migrations/') || $p === 'app/ui/faq.md') continue; $now = self::liveSha($p); if ($now !== $f['live_was'] && $now !== $f['sha']) $moved[] = $p; }   // faq.md is merged at publish (mergeFaq)
        return $moved;
    }

    /** Splits faq.md into [preamble, [heading line => entry text]] by its "### " question headings. */
    private static function faqEntries(string $t): array
    {
        $parts = preg_split('/^(?=### )/m', $t) ?: [$t];
        $pre = (string) array_shift($parts); $e = [];
        foreach ($parts as $x) { $h = strtok($x, "\n"); $e[(string) $h] = $x; }
        return [$pre, $e];
    }

    /** Three-way merge of faq.md by question heading: the release's added or edited entries applied onto live's text; refuses loudly on a removed heading or an entry edited on both sides. */
    public static function mergeFaq(string $live, string $relOld, string $relNew): string
    {
        [$lp, $L] = self::faqEntries($live); [, $O] = self::faqEntries($relOld); [$np, $N] = self::faqEntries($relNew);
        foreach ($O as $h => $x) {
            if (!isset($N[$h])) throw new RuntimeException('FAQ merge: the release removes the question "' . mb_substr(substr($h, 4), 0, 80) . '"; a removed heading changes its link and is refused.');
            if (!isset($L[$h]) && $N[$h] !== $x) throw new RuntimeException('FAQ merge: the question "' . mb_substr(substr($h, 4), 0, 80) . '" was removed on live and edited by the release; refused.');
        }
        foreach ($N as $h => $x) {
            if (isset($O[$h]) && $O[$h] === $x) continue;   // unchanged by the release
            if (isset($O[$h]) && isset($L[$h]) && $L[$h] !== $O[$h] && $L[$h] !== $x) throw new RuntimeException('FAQ merge: the question "' . mb_substr(substr($h, 4), 0, 80) . '" was edited on live and by the release; refused.');
            if (!isset($O[$h]) && isset($L[$h]) && $L[$h] !== $x) throw new RuntimeException('FAQ merge: the question "' . mb_substr(substr($h, 4), 0, 80) . '" was added on live and by the release with different text; refused.');
            $L[$h] = $x;
        }
        $out = $lp !== '' ? $lp : $np;
        foreach ($L as $x) $out .= (substr($out, -1) === "\n" || $out === '' ? '' : "\n") . $x;
        return $out;
    }
>>>>>>> NEW
<<<<<<< OLD
        // the previous copy of every file first, so a rollback always has it
        foreach ($r['files'] as $p => &$f) {
=======
        // faq.md: merged by question heading onto what live has now (mergeFaq); its sha is recorded so the byte check matches
        $faq = 'app/ui/faq.md';
        if (isset($r['files'][$faq])) {
            $liveF = $root . '/' . $faq; $baseF = $dir . '/base/' . $faq;
            $merged = self::mergeFaq(is_file($liveF) ? (string) file_get_contents($liveF) : '', is_file($baseF) ? (string) file_get_contents($baseF) : (is_file($liveF) ? (string) file_get_contents($liveF) : ''), (string) file_get_contents($dir . '/new/' . $faq));
            if (!is_dir($dir . '/merged/app/ui')) @mkdir($dir . '/merged/app/ui', 0750, true);
            file_put_contents($dir . '/merged/' . $faq, $merged);
            $r['files'][$faq]['sha'] = hash('sha256', $merged);
        }
        // the previous copy of every file first, so a rollback always has it
        foreach ($r['files'] as $p => &$f) {
>>>>>>> NEW
<<<<<<< OLD
            if (!@copy($dir . '/new/' . $p, $tmp) || !@rename($tmp, $live)) { @unlink($tmp); self::putBack($r, $done); throw new RuntimeException('Couldn\'t write ' . $p . '; the files already copied were put back.'); }
=======
            $src = $p === 'app/ui/faq.md' && is_file($dir . '/merged/' . $p) ? $dir . '/merged/' . $p : $dir . '/new/' . $p;
            if (!@copy($src, $tmp) || !@rename($tmp, $live)) { @unlink($tmp); self::putBack($r, $done); throw new RuntimeException('Couldn\'t write ' . $p . '; the files already copied were put back.'); }
>>>>>>> NEW
<<<<<<< OLD
        foreach ($r['files'] as $p => $f) { $now = self::liveSha($p); if ($now !== $f['live_was'] && $now !== $f['sha']) $moved[] = $p; }
        if ($moved && $urgent === '') throw
=======
        foreach ($r['files'] as $p => $f) { if ($p === 'app/ui/faq.md') continue; $now = self::liveSha($p); if ($now !== $f['live_was'] && $now !== $f['sha']) $moved[] = $p; }   // faq.md is merged, not blocked
        if ($moved && $urgent === '') throw
>>>>>>> NEW

QUESTIONS:
- mergeFaq needs the release's old copy of faq.md (the text live had when the release was built). fromUpload stores only its sha (`live_was`), not the text. Should the apply session store that copy at upload (e.g. write live's faq.md to `releases/<id>/base/app/ui/faq.md` in fromUpload when the zip carries it)? Without it the merge falls back to live's current copy as the base, which cannot detect an entry edited on both sides.
