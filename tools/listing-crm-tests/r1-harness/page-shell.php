<?php
// r1-harness: stands in for app/ui/page-shell.php (the real shell needs the whole site); loads the site's real tv-ask.js and tv_icon.
function tv_page_start(string $title, array $opt = []): void {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . htmlspecialchars($title) . '</title>'
        . '<style>body{margin:0;font:16px/1.45 Inter,system-ui,sans-serif;background:#F4EEDF;color:#3E2B1F}.bar{background:#3E2B1F;color:#FFFBF2;padding:.6rem 1rem;font-weight:700}[data-tv-status]{border-left:4px solid #D97706;padding-left:.6rem}[data-tv-status=good]{border-color:#15803D}[data-tv-status=bad]{border-color:#991B1B}.underline{text-decoration:underline}'
        . '.ak-card{background:#FFFBF2;border:1px solid #EADFC4;border-radius:.75rem;padding:.8rem 1rem;margin:0 0 .6rem}.ak-note{color:#8A7355;font-size:.88rem}.ak-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(9rem,1fr));gap:.5rem;margin:0 0 .6rem}.ak-metric{background:#FFFBF2;border:1px solid #EADFC4;border-radius:.75rem;padding:.6rem .8rem}.ak-metric b{display:block;font-size:1.3rem}.ak-metric span{font-size:.78rem;color:#8A7355}'
        . '.ak-b{font:inherit;font-size:.85rem;font-weight:600;border:1px solid #CBB98D;background:#FFFBF2;color:#3E2B1F;border-radius:.55rem;padding:.35rem .8rem;cursor:pointer;text-decoration:none;display:inline-block}.ak-b.go{background:#15803D;border-color:#15803D;color:#fff}.ak-in{font:inherit;padding:.45rem .6rem;border:1px solid #CBB98D;border-radius:.6rem;background:#fff}'
        . '.bz-tbl{width:100%;border-collapse:collapse;font-size:.9rem}.bz-tbl td,.bz-tbl th{padding:.4rem .3rem;border-top:1px solid #EADFC4;text-align:left}.wrap{max-width:1080px;margin:0 auto;padding:.8rem}@media (max-width:767px){.wrap{padding:.6rem 3px}.ak-card{border-radius:.5rem}}</style>'
        . '<script src="/js/tv-ask.js"></script></head><body><div class="bar">Traversence</div>';
}
function tv_page_end(): void { echo '</body></html>'; }
$tvShell = (string) file_get_contents(__DIR__ . '/../../app/ui/app-shell.php');
if (!function_exists('tv_icon') && preg_match('/\nfunction tv_icon\(.*?\n}\n/s', $tvShell, $m)) eval('?><?php ' . $m[0]);
