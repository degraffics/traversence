| file | failure mode | today's route (ALARM/TICKET/PULSE/NOBODY, with the call or line) | proposed route | why |
|---|---|---|---|---|
| plans.php | Database::connection() throws on page load | NOBODY (uncaught; `$pdo = Database::connection()`) | ALARM | Member's plan page down, money flow stopped |
| plans.php | Not signed in | NOBODY (`if (!$me)` redirect to login) | NOBODY | Expected user state |
| plans.php | Billing::ready() false | NOBODY (`$allowed` false; shows "Only the owner…") | TICKET | System fault that stays down; the message wrongly blames the user |
| plans.php | Billing::canManage() false (not owner, bad or non-numeric `?listing=`) | NOBODY (`$allowed` false) | NOBODY | Expected user error |
| plans.php | `$mine` query fails (`entities` list) | NOBODY (uncaught, `$mine->execute`) | ALARM | Member cannot reach any plan page |
| plans.php | Billing::PLANS / Billing::allowance() throws on list view | NOBODY (uncaught, list `foreach`) | ALARM | Plan list fails for members |
| plans.php | Billing::selfTrialWhyNot() throws | NOBODY (uncaught, `if ($type === 'user' && …)`) | ALARM | Blocks the page for personal plans |
| plans.php | EarnedStorage::status() throws (not in try) | NOBODY (uncaught, `$es = EarnedStorage::status`) | ALARM | Blocks the page for personal plans |
| plans.php | EarnedStorage::recount() throws | NOBODY (caught, `error_log('earned recount…')`) | TICKET | Repeats daily, stays down; system fault |
| plans.php | EarnedStorage not ready | NOBODY (shows "Coming within the hour") | TICKET | Stays down past the hour; system fault |
| plans.php | Promotions::clean / bad or unknown promo code | NOBODY (`api({action:'code'})`, `d.promo` null clears field) | NOBODY | Expected user error |
| plans.php | Go.call('/api/plans.php') returns an error message (validation, declined, auth) | NOBODY (`api()` error handler shows `x.message` in `[data-err]`) | NOBODY | Expected user error, shown to user |
| plans.php | Go.call to /api/plans.php fails with 5xx or timeout on start/card/change | NOBODY (error shown in `[data-err]`) | ALARM | Money path broken for members |
| plans.php | Quote call in action() fails (no catch on `Go.call(...).then`) | NOBODY (unhandled rejection; panel stays empty) | ALARM | Blocks the sale |
| plans.php | Initial `api({action:'status'})` fails (no catch) | NOBODY (unhandled; page stays blank) | TICKET | System fault that stays down |
| plans.php | Free-week `try` request fails | NOBODY (error callback `function () {}`) | NOBODY | Expected (already used, or user error) |
| plans.php | Intuit card script blocked or fails to load (Go.cardForm) | NOBODY (not handled in file) | ALARM | Outside service down; payments stop |
| plans.php | Card declined on renewal (`past_due`) | NOBODY (text on page only) | PULSE | Person must update the card |
| plans.php | TvAsk or Go helper missing (JS error on stop, add, or pack click) | NOBODY (uncaught JS) | TICKET | Code fault that stays down |
| plans.php | Stale pack key (`V.packs` lookup undefined) | NOBODY (uncaught JS TypeError on `pk.name`) | TICKET | Code fault |
| plans.php | Bootstrap or lib require fails (missing file) | NOBODY (fatal before any output) | ALARM | Whole site page down |
| ControlAlarms.php | raise() DB write fails | Not attached (route not verifiable) | ALARM | Alarm lost; live harm unseen |
| ControlAlarms.php | Trip escalation to ControlIncidents fails | Not attached (route not verifiable) | ALARM | Trip is unrecorded; stops a flow |
| ControlAlarms.php | Warning never clears (stays down past control_fix_minutes) | Not attached (documented: escalates to trip) | TICKET | System fault that stays down |
| ControlIncidents.php | Incident open or join fails | Not attached (header says never throws; route not verifiable) | TICKET | System fault; must not break what found it |
| ControlIncidents.php | Heartbeat import fails (source 'heartbeat') | Not attached (route not verifiable) | TICKET | System fault that stays down |
| SystemTickets.php | Ticket create or update fails | Not attached (header says never throws; route not verifiable) | TICKET | Cannot raise itself; needs a fallback record |
| SystemTickets.php | Critical ticket for a live-harm duty fails to notify Jason | Not attached (route not verifiable) | ALARM | Live harm unannounced |