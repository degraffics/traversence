<?php
// app/admin/design-review.php — the ticket page's "Design review" (the Work-queue ticket of queue move 25, part a;
// DesignGate). On a page-changing Work ticket: the UI/UX designer's mockup at 1280 and 390, each named specialist's review
// with why it's named, the Project Manager's approval, and the one line that says what comes next. A state line, never a
// form: the roles record through their sessions (queue.py design), and the gate reads the same records (GaugeTasks::gate).
// Drawn by tv_cb_wq_page (control-console.php) inside its own panel; it reuses that page's classes (wqp-h, wqp-runs).
declare(strict_types=1);

function tv_cb_wq_design(PDO $pdo, array $r): string
{
    $e = 'tv_w_e';
    if ((string) ($r['ticket'] ?? 'work') !== 'work') return '';
    try { require_once __DIR__ . '/../lib/DesignGate.php'; $L = DesignGate::lines($pdo, $r); }
    catch (Throwable $x) { return '<h4 class="wqp-h">Design review</h4><p data-tv-status="bad" data-tv-label="Couldn\'t read it:">' . $e($x->getMessage()) . ' Reload the page to try again.</p>'; }
    $s = $L['state'];
    if (!$s['page']) return '<h4 class="wqp-h">Design review <small>none: it changes no page</small></h4>';
    $past = (string) ($r['stage'] ?? '') !== 'planning';
    $h = '<h4 class="wqp-h">Design review <small>' . ($past ? 'before build' : 'before it may enter Building') . ' · the specialists and the Project Manager</small></h4>';
    $tone = ['ok' => 'ok', 'wait' => 'info', 'held' => 'info'];
    $h .= '<ul class="wqp-runs">';
    foreach ($L['steps'] as [$line, $t, $ref, $sub]) {
        $links = '';
        foreach (preg_split('/\s+/', trim((string) $ref)) ?: [] as $u) {
            if ($u === '') continue;
            $href = preg_match('#^https://#', $u) ? $u : (preg_match('#^[\w./-]+\.(png|jpe?g|webp|html)$#i', $u) ? 'https://github.com/degraffics/traversence/blob/main/' . ltrim($u, '/') : '');
            if ($href !== '') $links .= ' <a href="' . $e($href) . '" target="_blank" rel="noopener" data-out="design-mockup">' . $e(preg_match('/390/', $u) ? 'at 390' : (preg_match('/1280/', $u) ? 'at 1280' : basename($u))) . '</a>';
        }
        $h .= '<li class="wqp-run"><p data-tv-status="' . $tone[$t] . '">' . $e($line) . $links . '</p><p class="ak-note">' . $e($sub) . '</p></li>';
    }
    $h .= '</ul><p class="ak-note">' . $e($L['next']) . ($past ? '' : ' Each role records its step from its session (queue.py design); a newer mockup asks every specialist again.') . '</p>';
    return $h;
}
