PLAN:
- remeasureOne currently lifts only a guard:t: pause whose why starts "its calls together cost". Add a small helper isTicketCostWhy(why) that also accepts the older flat-norm wording ("a ticket's calls together cost …", or any why that mentions "norm of a done ticket"), and use it in remeasureOne.
- sweep is unchanged: it already calls remeasure() and then TaskCall::onReady for each lifted key, so once #1200's old-wording pause is lifted its next call (verify) is offered.
- The cause is recorded as a check by the existing lift note, which names #1211 (CAUSE_1211) and quotes the old why.
- Guards that are not ticket-cost pauses (loop "a runaway loop: …", single-call cost "a verify call cost …") do not match the helper, so they are untouched. A ticket still over under the kind norms stays paused, since ticketOver is unchanged.
- Assumes: the old pause's why contains "calls together cost" (starting "its" or "a ticket's") or "norm of a done ticket". The single-call wording "its kind's norm of $… a done call" does not contain "norm of a done ticket". If the old wording differs from both, the apply session reads guard:t:1200's why on the live site first (read-only), as the brief says.
- Tests (tools/) are written by the apply session.

FILES:
app/lib/FlowGuard.php @ ad09ab8b9fe6c6d9

CHANGES:
=== app/lib/FlowGuard.php ===
<<<<<<< OLD
        if (!str_starts_with($k, 'guard:t:') || !str_starts_with((string) ($g['why'] ?? ''), 'its calls together cost')) return false;
=======
        if (!str_starts_with($k, 'guard:t:') || !self::isTicketCostWhy((string) ($g['why'] ?? ''))) return false;
>>>>>>> NEW
<<<<<<< OLD
    /** #1126 r8: one guard re-measured (sweep and the pause itself, pausedWhy): true when it was a ticket-cost pause no longer over, now lifted. */
=======
    /** #1211: whether a guard's why is a ticket-cost trip: the current wording, or the older flat done-ticket norm wording (#1200's pause). */
    public static function isTicketCostWhy(string $why): bool
    {
        return str_starts_with($why, 'its calls together cost')
            || str_starts_with($why, 'a ticket\'s calls together cost')
            || str_contains($why, 'norm of a done ticket');
    }

    /** #1126 r8: one guard re-measured (sweep and the pause itself, pausedWhy): true when it was a ticket-cost pause no longer over, now lifted. */
>>>>>>> NEW
