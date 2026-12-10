PLAN:
- Assumes: Preflight, PageCache and TvAsk are untouched; `tv_cb_deliver` is the only place the source line is drawn (the development view has its own text, so it stays a follow-up).
- Assumes: `ControlGauges::source()` callers read only the keys they use, so adding `age_s` is safe.
- ControlGauges::runtime/development: the `_none` fallback rows already carry null scores in development(); in runtime() the score is `setupPct` of all-false = 0. For `_none` rows set score=null, k='none', stage 'Planning' kept neutral.
- ControlGauges::source: add `age_s` = now minus read_at (the kept copy's own read time).
- ControlGauges::config: both failure paths already keep the cause in `error` (curl missing, GitHub didn't answer, file unreadable, too big, unparseable). No change.
- tv_cb_deliver: a failed read with a kept copy gives a warn line naming the age and the cause. A failed read with no copy gives a bad line naming the cause. A healthy read keeps its line, plus its age.
- tv_cb_gauge_card: a null score renders 'not read' beside the empty grey dial, never '0 percent'. An existing unchecked monitor card keeps its words.
- Tests (tools/control-board-tests/gauges-last-good.php) are written by the apply session.

FILES:
app/lib/ControlGauges.php @ dd431d468f553be3
app/admin/control-console.php @ 21d20668e4ebb0f6

CHANGES:
=== app/lib/ControlGauges.php ===
<<<<<<< OLD
                'kept' => !empty($c['kept']), 'error' => (string) ($c['error'] ?? '')];
    }
=======
                'kept' => !empty($c['kept']), 'error' => (string) ($c['error'] ?? ''),
                'age_s' => !empty($c['read_at']) ? max(0, time() - (int) $c['read_at']) : null];
    }
>>>>>>> NEW
<<<<<<< OLD
                'stage' => $stage, 'k' => $mon ? $r['band'] : self::STAGES[$stage], 'why' => $swhy, 'setup' => $setup,
=======
                'stage' => empty($g['_none']) ? $stage : 'Planning', 'k' => !empty($g['_none']) ? 'none' : ($mon ? $r['band'] : self::STAGES[$stage]), 'why' => !empty($g['_none']) ? self::NOT_CHECKED : $swhy, 'setup' => $setup,
>>>>>>> NEW
<<<<<<< OLD
                'score' => $mon ? $r['reading'] : self::setupPct($setup),
=======
                'score' => !empty($g['_none']) ? null : ($mon ? $r['reading'] : self::setupPct($setup)),
>>>>>>> NEW

=== app/admin/control-console.php ===
<<<<<<< OLD
    $label = $title . ': ' . ($score === null ? 'no reading yet' : number_format($score, 0) . ' percent') . ', ' . $sw . ($stage === 'monitor' && $k !== 'none' ? ' (' . ['good' => 'on target', 'below' => 'below target', 'poor' => 'poor'][$k] . ')' : '');
=======
    $label = $title . ': ' . ($score === null ? 'not read' : number_format($score, 0) . ' percent') . ', ' . $sw . ($stage === 'monitor' && $k !== 'none' ? ' (' . ['good' => 'on target', 'below' => 'below target', 'poor' => 'poor'][$k] . ')' : '');
    if ($score === null) $k = 'none';
>>>>>>> NEW
<<<<<<< OLD
    $h .= !empty($src['ok']) ? '<p class="ak-note cb-gsrc">Each gauge\'s setup is read from '
=======
    $ageW = isset($src['age_s']) && $src['age_s'] !== null ? (function ($s) { $s = (int) $s; return $s < 90 ? $s . ' s' : ($s < 5400 ? round($s / 60) . ' min' : ($s < 172800 ? round($s / 3600) . ' h' : round($s / 86400) . ' days')); })($src['age_s']) : '';
    if (empty($src['ok'])) $h .= '<p data-tv-status="bad" data-tv-label="Gauges not read:">' . $e((string) ($src['error'] ?? 'unknown cause')) . ' No earlier copy is kept, so the cards say "not read" rather than 0%.</p>';
    elseif (!empty($src['kept'])) $h .= '<p data-tv-status="warn" data-tv-label="Showing the last good gauges:">Made ' . $e($ageW !== '' ? $ageW : 'some time') . ' ago: ' . $e((string) ($src['error'] ?? '')) . '</p>';
    $h .= !empty($src['ok']) ? '<p class="ak-note cb-gsrc">Each gauge\'s setup is read from '
>>>>>>> NEW
<<<<<<< OLD
 . (!empty($src['kept']) ? ' (the last good copy: ' . $e((string) ($src['error'] ?? '')) . ')' : '') . '. Press a card
=======
 . (!empty($src['kept']) ? ' (the last good copy: ' . $e((string) ($src['error'] ?? '')) . ')' : '') . ($ageW !== '' ? ', read ' . $e($ageW) . ' ago' : '') . '. Press a card
>>>>>>> NEW
<<<<<<< OLD
        : '<p data-tv-status="info" data-tv-label="Configuration not read:">' . $e((string) ($src['from'] ?? 'The gauges\' configuration file')) . ' couldn\'t be read, so each gauge shows what the board itself knows.</p>';
=======
        : '';
>>>>>>> NEW
