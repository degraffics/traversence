<?php
// app/admin/ba-screens.php — a release's before-and-after screens at 1280 and 390 (the Work-queue ticket of queue move 25,
// part d): the pages it draws, as the before-and-after check saw them on staging just before the change and after it
// (tools/page-audit/ba-screens.mjs; BeforeAfter::screensOf; Releases::screen serves each to staff). Shown on the release's
// card (the Releases page) and on its ticket (the Work queue's ticket page). Folded: one line until opened.
declare(strict_types=1);

/** The screens of release #$id from its record's checks ($screens), folded under one line; '' when it has none. */
function tv_ba_screens(int $id, array $screens): string
{
    $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    if (!$screens) return '';
    $pages = []; foreach ($screens as $i => $x) $pages[(string) ($x['page'] ?? '')][] = [$i, $x];
    $src = fn (int $i, string $w) => '/admin/api/config/releases?action=screen&id=' . $id . '&i=' . $i . '&w=' . $w;
    $h = '<details class="rel-shots" style="margin-top:.5rem"><summary class="ak-note" style="cursor:pointer">Before and after: '
        . count($pages) . ' page' . (count($pages) === 1 ? '' : 's') . ' at 1280 and 390, as the check saw them on staging</summary>';
    foreach ($pages as $page => $rows) {
        $h .= '<p class="ak-note" style="margin:.5rem 0 .2rem"><b>' . $e($page) . '</b></p><div style="display:flex;flex-wrap:wrap;gap:.5rem">';
        foreach ($rows as [$i, $x]) {
            foreach (['before' => 'Before', 'after' => 'After'] as $w => $label) {
                $fig = '<figure style="margin:0;flex:' . ((int) $x['size'] === 390 ? '0 1 160px' : '1 1 280px') . ';min-width:0">';
                if ((string) ($x[$w] ?? '') === '') { $h .= $fig . '<div class="ak-note" style="border:1px dashed currentColor;border-radius:.5rem;padding:.6rem">' . $label . ' at ' . (int) $x['size'] . ': ' . ($w === 'before' ? 'a new page, nothing before' : 'not drawn') . '</div></figure>'; continue; }
                $h .= $fig . '<a href="' . $e($src($i, $w)) . '" target="_blank" rel="noopener" title="' . $e($label . ' at ' . (int) $x['size'] . ', ' . $page . ' (open full size)') . '">'
                    . '<img src="' . $e($src($i, $w)) . '" loading="lazy" alt="' . $e($label . ': ' . $page . ' at ' . (int) $x['size'] . ' wide') . '" style="display:block;width:100%;height:auto;border:1px solid rgba(0,0,0,.15);border-radius:.5rem"></a>'
                    . '<figcaption class="ak-note">' . $label . ' · ' . (int) $x['size'] . '</figcaption></figure>';
            }
        }
        $h .= '</div>';
    }
    return $h . '</details>';
}

/** The screens of the release a ticket names (its zip), newest first; '' when there are none yet. */
function tv_ba_screens_for_zip(PDO $pdo, string $zip): string
{
    if (trim($zip) === '') return '';
    try {
        require_once __DIR__ . '/../lib/Releases.php';
        $st = $pdo->prepare('SELECT id FROM site_releases WHERE zip_name = ? ORDER BY id DESC LIMIT 1'); $st->execute([trim($zip)]);
        $id = (int) $st->fetchColumn(); if (!$id) return '';
        $r = Releases::get($pdo, $id);
        return tv_ba_screens($id, (array) ($r['checks']['screens'] ?? []));
    } catch (Throwable $x) { error_log('ba screens: ' . $x->getMessage()); return ''; }
}
