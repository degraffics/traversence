#!/usr/bin/env python3
"""#2456: founder_remind.php's checks are real: each piece of code is taken out of a copy in turn, and the suite must then FAIL.
Run: python3 founder_remind_without.py <site root copy> <work dir> [<first> [<last>]]   (MYSQL_TEST_DSN set as for founder_remind.php; <site root copy> is not changed)"""
import os, shutil, subprocess, sys
src, work = sys.argv[1].rstrip('/'), sys.argv[2].rstrip('/'); a, b = (list(map(int, sys.argv[3:5])) + [1, 999])[:2] if len(sys.argv) > 4 else (int(sys.argv[3]) if len(sys.argv) > 3 else 1, 999)
F, N, Q, R, C, M = 'app/lib/FounderMail.php', 'app/lib/Notify.php', 'app/lib/SupportQueue.php', 'app/lib/SupportRun.php', 'app/admin/support-ticket-console.php', 'app/lib/Mailer.php'
CASES = [
 ('the 2 days', F, "if ($hand === null && (int) strtotime($w['at'] . ' UTC') + SupportQueue::REMIND_AFTER * 60 > $ts) return '';", ''),
 ('first send only while Pending', F, "if ((string) $t['status'] !== 'Pending' || (string) $t['pending_kind'] !== SupportQueue::FOUNDER_KIND) return '';", ''),
 ('the lock shared by both jobs', F, "if ($got !== '1') return '';", ''),
 ('nothing in a transaction', F, "|| $pdo->inTransaction()) return '';   // staging", ") return '';   // staging"),
 ('the table is made inside the lock', F, "return self::locked($pdo, $key, function () use ($pdo, $ticket, $key, $now): string {", "self::ensure($pdo); return self::locked($pdo, $key, function () use ($pdo, $ticket, $key, $now): string {"),
 ('nothing from staging (both guards)', F, "if (Staging::here()", "if (false"),
 ('the question is read again before a resend', F, "        $w = self::waits($pdo, $ticket, $key); if ($w === null) return '';\n", "        $w = self::waits($pdo, $ticket, $key) ?? ['t' => SupportQueue::ticket($pdo, $ticket), 'b' => ['id' => (int) explode(':', $key)[2]], 'q' => 'x', 'by' => 'the CEO', 'at' => '2026-01-01 00:00:00']; if (false) return '';\n"),
 ('a held email stops at the time allowed', F, "if ($late) return self::giveUp($pdo, $ticket, $key, $w, 'held', $s['why'], $s, $allowed);", ''),
 ('the allowance by the priority a person set', F, "?? 1440;", "?? 1440; $allowed = 1440;"),
 ('a failure is resent', F, "Notify::retryEmail($pdo, $s['mid'], true); $was", "Notify::retryEmail($pdo, $s['mid']); $was"),
 ('two failures end it', N, "$again = (int) $f->fetchColumn() < 2;", "$again = true;"),
 ('a stated hold is not retried', F, "if ($s['state'] === 'never') return self::giveUp(", "if (false) return self::giveUp("),
 ('the CEO\'s task is made', F, "if ($n < 1) $n = SupportQueue::addTask($pdo, $ticket, $words, 'task', 'CEO', 'the system');", ""),
 ('withdrawn when the question ends', F, "if (!$waits && (string) $k['status'] !== 'Withdrawn') {", "if (false) {"),
 ('back when it waits again', F, "} elseif ($waits && (string) $k['status'] === 'Withdrawn'", "} elseif (false && (string) $k['status'] === 'Withdrawn'"),
 ('Jason\'s own withdrawal is left', F, "if ($moot === null || $moot['undone']) continue;", "$moot = $moot ?? ['line' => 0, 'undone' => 0];"),
 ('only the CEO finishes it', F, "if (!self::byCeo($k, $who, $source)) throw new RuntimeException(self::NOT_CEO);", ''),
 ('how, when and a reference', F, "$last = array_pop($miss); throw", "return 'x'; $last = array_pop($miss); throw"),
 ('the ticket\'s own address is no reference', F, "str_replace([SupportRun::ticketLink((int) $k['ticket_id']), $key], '', $ev);", "$ev;"),
 ('-told counts only when delivered', F, "if ($s['state'] !== 'sent') throw new RuntimeException($refuse($key . '-told'", "if (false) throw new RuntimeException($refuse($key . '-told'"),
 ('a late result is kept quietly', F, "if ((string) $k['status'] !== 'Withdrawn' || self::taskKey($pdo, $k) === '') return false;", "return false;"),
 ('a mistyped id is caught', F, "$why = SupportQueue::founderAskedOn($pdo, $ticket, (int) $x[3]) !== (int) $x[4] ? 'its id", "$why = false ? 'its id"),
 ('an expired hand message is not a reminder', F, "            if (self::stale($m)) {\n                self::markExpired", "            if (false) {\n                self::markExpired"),
 ('a hand message after the reminder is skipped', F, "(!$told && (self::has($kept, 'sent')", "(false && (self::has($kept, 'sent')"),
 ('the withdrawal is refused', R, "if (!($source === 'page' && self::onFounderLogin()) && FounderMail::taskKey($pdo, $t) !== '') throw", "if (false) throw"),
 ('the Undo of the site\'s withdrawal', R, "if (!empty($u['remind'])) {", "if (false) {"),
 ('at once on his ruling', R, "FounderMail::supportSync($pdo, $id, $tz, false);   // #2456: he has answered", "// #2456: he has answered"),
 ('at once when the brief is withdrawn', R, "FounderMail::supportSync($pdo, $ticketId, $tz, false);   // #2456: a brief withdrawn", "// #2456: a brief withdrawn"),
 ('at once when the brief is run again', R, "FounderMail::supportSync($pdo, (int) $t['ticket_id'], $tz, false);   // #2456: its question", "// #2456: its question"),
 ('the packet names the id', R, "$rk !== '' ? ' ' . FounderMail::taskNote($pdo, $t, $rk) : '';", "'';"),
 ('at once on a merge', Q, "FounderMail::supportSync($pdo, $old, $tz, false);", ";"),
 ('back when the merge is undone', Q, "FounderMail::supportSync($pdo, $old, $tz);", ";"),
 ('asked again after Undo or Reopen', Q, "$n = max($line, (int) $q->fetchColumn());", "$n = $line;"),
 ('the page: waiting on the CEO', Q, "if (($k = FounderMail::openTask($pdo, (int) $t['id'])) !== null) {", "if (false) {"),
 ('the clock runs it', Q, "$out['reminded'] += FounderMail::supportClock($pdo, $now, $out['errors']);", ""),
 ('the card', N, "$html = Mailer::card(", "$html = ''; if (false) Mailer::card("),
 ('the push says the first paragraph', N, "? explode(\"\\n\\n\", $pbody)[0] : mb_substr($pbody, 0, 240)", "? mb_substr($pbody, 0, 60) : mb_substr($pbody, 0, 240)"),
 ('the footer says why', N, "((string) $m['kind'] === 'founder.reminder' ? self::REMIND_FOOT[0]", "(false ? self::REMIND_FOOT[0]"),
 ('a failure opens a ticket', F, "SupportIntake::receive('system', ['id' => 'founder-reminder-'", "(fn (...$x) => 0)('system', ['id' => 'founder-reminder-'"),
 ('PHP\'s own zone read as UTC', F, "gmdate('Y-m-d H:i:s', (int) strtotime((string) $r['happened_at']));", "(string) $r['happened_at'];"),
 ('told is checked before the actions', R, "if ($outcome === 'done' && (string) $t['status'] !== 'Done' && ($rk = FounderMail::taskKey($pdo, $t)) !== '')", "if (false)"),
 ('its own action withdrew it', R, "if (FounderMail::late($pdo, $t, $rec, true)) return", "if (false) return"),
 ('marks only the site writes', F, "delivery = \\'' . self::OWN . '\\' AND ", ""),
 ('a failed hand message is caught', F, "'Each run tries again. ' . $x->getMessage()); $out[]", "''); throw $x; $out[]"),
 ('a sent hand message without its record', F, "if (!$told && self::reminderState($pdo, $key)['hand']) {", "if (false) {"),
 ('the CEO\'s task is found again', F, "if (self::taskKey($pdo, $k) === '') { $n = (int) $k['id']; break; }", ""),
 ('a -told that can\'t go opens a ticket', F, "if (!$ok) self::broke(", "if (false) self::broke("),
 ('the evidence kept whole on Done', R, "if ($told !== '') $pdo->prepare('UPDATE support_thread SET evidence", "if (false) $pdo->prepare('UPDATE support_thread SET evidence"),
 ('the late evidence kept whole', F, "'', '', '', null, '', $whole)", "'', '', '', null, '', $rec)"),
 ('only an open task is taken over', F, "AND task = ? AND status NOT IN ('Done', 'Withdrawn')", "AND task = ?"),
 ('the settings row', N, "($k === 'founder.reminder' ? 'Only Jason", "(false ? 'Only Jason"),
]
bad = 0
for i, (name, f, old, new) in enumerate(CASES, 1):
    if not a <= i <= b: continue
    shutil.rmtree(work, ignore_errors=True); shutil.copytree(src, work); p = os.path.join(work, f); s = open(p, encoding='utf-8').read()
    if old not in s: print(f'?? {i} {name}: the code to take out is not there'); bad += 1; continue
    open(p, 'w', encoding='utf-8').write(s.replace(old, new))
    if subprocess.run(['php', '-l', p], capture_output=True).returncode: print(f'?? {i} {name}: the copy does not parse'); bad += 1; continue
    r = subprocess.run(['php', os.path.join(os.path.dirname(os.path.abspath(__file__)), 'founder_remind.php'), work + '/app'], capture_output=True, text=True, timeout=110)
    l = [x for x in r.stdout.splitlines() if x.startswith('FAIL')]; bad += not l
    print(f"{'FAILS' if l else 'STILL PASSES'} {i} without {name}: {len(l)} FAIL{'; ' + l[0][5:150] if l else ''}", flush=True)
shutil.rmtree(work, ignore_errors=True); sys.exit(1 if bad else 0)
