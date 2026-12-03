#!/usr/bin/env bash
# Part (a)'s zip from the newest live copies (run on the sync after bookkeeper-2 #394 is live):
#   bash make-zip.sh <live sync-app> <out zip>
set -euo pipefail
APP=$1; OUT=$2; H=$(cd "$(dirname "$0")" && pwd); B=$(mktemp -d)
mkdir -p $B/app/lib $B/app/admin $B/app/migrations $B/app/ui
cp $H/build/app/lib/DesignGate.php $B/app/lib/; cp $H/build/app/admin/design-review.php $B/app/admin/; cp $H/build/app/migrations/2026-12-03_design_gate.sql $B/app/migrations/
python3 - "$APP" "$B" <<'P'
import sys, os
app, b = sys.argv[1], sys.argv[2]
def edit(rel, pairs):
    s = open(os.path.join(app, rel), encoding='utf-8').read()
    for old, new in pairs:
        assert s.count(old) == 1, (rel, old[:70]); s = s.replace(old, new)
    open(os.path.join(b, 'app', rel), 'w', encoding='utf-8').write(s)
edit('lib/GaugeTasks.php', [
 ("""'hold' => (string) ($r['hold'] ?? ''), 'offered_utc' => """,
  """'hold' => (string) ($r['hold'] ?? ''), 'design_due' => (function () use ($pdo, $r) { try { require_once __DIR__ . '/DesignGate.php'; return DesignGate::due($pdo, $r); } catch (Throwable $x) { return []; } })(), 'offered_utc' => """),
 ("""            if (trim((string) $r['owner']) === '') $miss[] = 'someone to have it (Take it)';
        } elseif ($tk === 'work' && $sg === 'building')""",
  """            if (trim((string) $r['owner']) === '') $miss[] = 'someone to have it (Take it)';
            // design before build, with the specialists (#189; R7, 0180 §8): a ticket that changes a page needs its mockup, its named
            // specialists' reviews and the Project Manager's approval first (DesignGate; a person's move and the dispatch alike)
            try { require_once __DIR__ . '/DesignGate.php'; foreach (DesignGate::missing($pdo, $r) as $d) $miss[] = $d; if ($miss) DesignGate::askOnce($pdo, $r); } catch (Throwable $x) { error_log('design gate: ' . $x->getMessage()); }
        } elseif ($tk === 'work' && $sg === 'building')"""),
 ("""                if ($qd && trim((string) ($m['ask'] ?? '')) !== '')""",
  """                if (is_array($m['design'] ?? null)) { require_once __DIR__ . '/DesignGate.php'; $res[] = DesignGate::fromMove($pdo, $id, $m['design'], $who); }   // a step of its design review (#189)
                if ($qd && trim((string) ($m['ask'] ?? '')) !== '')""")])
edit('lib/staging-tables.php', [
 ("""'control_ticket_sessions' /* each session's records on its ticket (QueueDispatch, 2026-12-03): records, carried with the queue */,""",
  """'control_ticket_sessions' /* each session's records on its ticket (QueueDispatch, 2026-12-03): records, carried with the queue */, 'control_design_reviews' /* each ticket's design review: the mockup, the specialists' reviews, the PM's approval (DesignGate, 2026-12-03): records, carried with the queue */,"""),
 ("""'control_ticket_sessions.task_id' => 'control_gauge_tasks',""", """'control_ticket_sessions.task_id' => 'control_gauge_tasks', 'control_design_reviews.task_id' => 'control_gauge_tasks',""")])
edit('admin/control-console.php', [
 ("""    $h .= tv_cb_wq_runs($pdo, $r, $closed);
    // the sessions on it""",
  """    // its design review before Building (#189: the designer's mockup, the specialists' reviews, the PM's approval)
    if (is_file(__DIR__ . '/design-review.php')) { require_once __DIR__ . '/design-review.php'; $h .= tv_cb_wq_design($pdo, $r); }
    $h .= tv_cb_wq_runs($pdo, $r, $closed);
    // the sessions on it""")])
P
python3 $H/faq-edit.py $APP/ui/faq.md $B/app/ui/faq.md
cp $H/release.json $B/release.json
for f in $(cd $B && find app -name '*.php'); do php -l $B/$f >/dev/null; done
rm -f "$OUT"; (cd $B && zip -qr "$OUT" release.json app); echo "$OUT: $(cd $B && find . -type f | wc -l) files"
