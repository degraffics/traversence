# #2531 P3: the one change to tv_support_ticket_page (run on the newest live copy once #2525, #2527 and #2528 are live)
import re,sys
p=sys.argv[1]; s=open(p).read()
def one(old,new):
    global s
    assert s.count(old)==1, ('anchor', old[:80], s.count(old)); s=s.replace(old,new)
one("$rpWhy = SupportQueue::replyWhy($t);",
    "$rpWhy = SupportQueue::replyWhy($t);"
    " $bxLogin = class_exists('Auth') ? (int) (Auth::currentUserId() ?? 0) : 0; $bxMember = (string) ($t['visibility'] ?? '') === 'restricted';   // #2531: drafts are this login's; a member's ticket keeps them only until the tab closes (#2525's stored setting)\n"
    "    $rcWhy = $t['merged_into'] !== null ? 'It is merged into another ticket: record it there' : ((string) $t['status'] === 'Closed' ? 'It is closed: reopen it first' : ''); $bxWait = (string) $t['status'] === 'Pending' && (string) $t['pending_kind'] === 'requester';\n"
    "    $bxo = fn (string $box, string $label, string $why, bool $menu = false) => '<button' . ($menu ? '' : ' class=\"st-b\"') . ' type=\"button\" data-bx-open=\"' . $box . '\"' . ($why !== '' ? $off($why) : '') . '>' . $label . '</button>';   // #2531: Reply and Record are two actions (P2)")
one("$act('respond', 'Respond', $rpWhy)", "$bxo('reply', 'Reply', $rpWhy) . $bxo('record', 'Record what someone said', $rcWhy) . ($bxWait ? $bxo('replied', 'They replied another way', '') : '')")
one("$mi('respond', 'Respond', $rpWhy)", "$bxo('reply', 'Reply', $rpWhy, true) . $bxo('record', 'Record what someone said', $rcWhy, true) . ($bxWait ? $bxo('replied', 'They replied another way', '', true) : '')")
i=s.index("        // Respond (r4b): the composer is in place"); j=s.index("They replied to us</button></div></div>';",i)+len("They replied to us</button></div></div>';")
s=s[:i]+"        // #2531: Reply and Record what someone said, two boxes (design #2487 v5, x-reply*, x-record*); they replace r4b's one composer and its \"They replied to us\" mode\n        . tv_support_reply_box($pdo, $t, $bxLogin) . tv_support_record_box($pdo, $t, $bxLogin, $bxMember);"+s[j:]
one('aria-label="More: Escalate, Respond, Record ruling, Verify now"', 'aria-label="More: Escalate, Reply, Record what someone said, Record ruling, Verify now"')
open(p,'w').write(s); print('P3 applied')
