<?php
// Support #339, PM move 1503: staff text in the admin names no record ("decisions/0164"); it says the rule in plain words.
// Reads every PHP file under the admin folders and checks the text a person can see: PHP strings and the page's HTML,
// leaving out PHP, HTML, JS and CSS comments (which may cite records for the people who keep the code).
//   php tools/admin-words-tests/no_record_numbers.php <root> [<root> …]
// A root holds app/admin and website/admin (a site tree, a zip unpacked over live), or sync-app/admin and sync-storage/admin
// (the live mirror). Exits 1 with file:line for each record number a person would see.
// Also: php tools/admin-words-tests/no_record_numbers.php --self checks the checker on its own samples.
declare(strict_types=1);

function tv_words_hits(string $src): array
{
    $out = [];
    foreach (token_get_all($src) as $t) {
        if (!is_array($t) || !in_array($t[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)) continue;
        if (strpos($t[1], 'decisions/') === false) continue;
        // a record number: decisions/0164, or one printed into the page (decisions/ then a PHP echo tag). The decisions editor's own
        // file names ('decisions/' . $n . '-….md', decisions/index.md) are what that page is about, and carry no number here.
        // comments inside the page's HTML, JS and CSS: blanked, keeping the line count (a URL's "://" is not a comment)
        $seen = preg_replace_callback('#<!--.*?-->|/\*.*?\*/|(?<![:\w"\'])//[^\n]*#s', fn ($m) => preg_replace('/[^\n]/', ' ', $m[0]), $t[1]);
        if (preg_match_all('#decisions/(?:0\d|<\?|\z)\S{0,10}#', $seen, $m, PREG_OFFSET_CAPTURE))
            foreach ($m[0] as [$s, $o]) $out[] = [$t[2] + substr_count($seen, "\n", 0, $o), $s];
    }
    return $out;
}

if (($argv[1] ?? '') === '--self') {
    $n = 0; $bad = 0;
    $case = function (string $src, int $want, string $what) use (&$n, &$bad) { $n++; $got = count(tv_words_hits($src)); if ($got !== $want) { $bad++; echo "FAIL $what: $got, not $want\n"; } else echo "ok   $what\n"; };
    $case("<?php\n\$h = '<p>Brings it in line with today\\'s rules (decisions/0164).</p>';", 1, 'a string a person sees is caught');
    $case("<?php\n// the help box (decisions/0164)\n/* decisions/0163 */\n\$h = '<p>plain words</p>';", 0, 'PHP comments are left alone');
    $case("<?php ?>\n<p title=\"decisions/0157 §5: how much\">x</p>", 1, 'an HTML title is caught');
    $case("<?php ?>\n<script>\n// the one uploader (decisions/0127)\nvar u = 'https://traversence.com/';\n/* decisions/0061 */\n</script><!-- decisions/0109 -->", 0, 'JS, CSS and HTML comments are left alone; a URL is not a comment');
    $case("<?php ?>\n<script>var t = 'a reason to invite (decisions/0172)';</script>", 1, 'a JS string a person sees is caught');
    $case("<?php ?>\n<span class=\"mk-t\">(decisions/<?= \$x(\$adr) ?>)</span>", 1, 'a record number printed into the page is caught');
    $case("<?php\n\$file = 'decisions/' . \$n . '.md'; \$h = '<p>The register, decisions/index.md, catches up.</p>';", 0, 'the decisions editor\'s file names are not record numbers');
    echo "$n checks, $bad failed\n"; exit($bad ? 1 : 0);
}

$roots = array_slice($argv, 1);
if (!$roots) { fwrite(STDERR, "usage: no_record_numbers.php <root> [<root> …] | --self\n"); exit(2); }
$files = 0; $hits = 0;
foreach ($roots as $root) {
    $dirs = array_filter(["$root/app/admin", "$root/website/admin", "$root/sync-app/admin", "$root/sync-storage/admin"], 'is_dir');
    if (!$dirs) { fwrite(STDERR, "no admin folder under $root\n"); exit(2); }
    foreach ($dirs as $d) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (substr((string) $f, -4) !== '.php') continue;
            $files++;
            foreach (tv_words_hits((string) file_get_contents((string) $f)) as [$ln, $s]) { $hits++; echo substr((string) $f, strlen($root) + 1), ":$ln: $s\n"; }
        }
    }
}
echo "$files files read, $hits record numbers in staff text\n";
exit($hits ? 1 : 0);
