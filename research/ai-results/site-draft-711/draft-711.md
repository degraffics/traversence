PLAN:
- Only the panel's words in tv_admin_mod_team change; TeamRunner::STEPS, TERRITORIES, TIER1, TIER5_WORDS and ruleData are untouched, so TeamRunner::fingerprint() is unchanged.
- (1) The Tier 1 line drops "daily batch": a data_reason change goes to its Tier 4 executive's Prior Ruling Check (decisions/0182 Settled). The Tier 2 line already has no batch wording, but it said only a data_reason change "waits for the Founder", which is the same retired rule, so it now names the Prior Ruling Check too.
- (2) The Tier 3 line says "The eight middle managers" (0180 V12, 36 roles, no IT Manager lane); the "next release (R2)" tense is dropped; the Project Manager obtains Tier 3-5 approvals. The Tier 4 line still says "It comes in R3; until then…". I am not told that R3 is live, so I leave it unchanged.
- (3) The spending note drops "$0.00 a month". The fixed sentence is replaced by a per-role limits-bound sentence. It lists each role that has a limit above $0 as "Name $X.XX a month", read from TeamRunner::spendLimit per role; if none has one, it says "$0 until one is set". The spend setting is in micro-dollars (spendLimit docblock), so it is divided by 1,000,000.
- (4) "Always the Founder's" drops "approving the daily batch" and "never answer a Tier 3", and says the Project Manager obtains Tier 3-5 approvals.
- (5) The "next step" note says "Undo in the digest", since I cannot confirm a daily summary exists.
- Assumes: TeamRunner::spendLimit(PDO, string): int, micro-dollars, 0 when unset (given).
- Assumes: $roles is keyed by slug with a 'name' field (it is built that way in this function).
- The test tools/team-tests/console-words.php is written by the apply session. It asserts the banned strings are absent ('IT Manager', 'daily batch', '$0.00 a month', 'never answer a Tier 3') and that the fingerprint is unchanged.
- Follow-up under a Tier 5 ruling: the triage STEPS text still says "IT Manager's lane" and is fingerprinted. Editing it clears the Founder's approval, so it is not touched here.

FILES:
app/admin/team-console.php @ 241e3f6c4fd7d2d1

CHANGES:
=== app/admin/team-console.php ===
<<<<<<< OLD
Only a data change that takes content off the site (a data_reason migration) waits for the Founder\'s daily batch.</li>'
=======
Only a data change that takes content off the site (a data_reason migration) goes to its Tier 4 executive\'s Prior Ruling Check.</li>'
>>>>>>> NEW
<<<<<<< OLD
only a data_reason change waits for the Founder.</li>'
=======
only a data_reason change goes to its Tier 4 executive\'s Prior Ruling Check.</li>'
>>>>>>> NEW
<<<<<<< OLD
The seven middle managers resolve it, run the Tier 2 work, or send it up. Their swimlanes come in the next release (R2).</li>'
=======
The eight middle managers (decisions/0180 V12: 36 roles) resolve it, run the Tier 2 work, or send it up. The Project Manager obtains Tier 3-5 approvals.</li>'
>>>>>>> NEW
<<<<<<< OLD
    $h .= '</tbody></table></div><p class="tm-note"><b>Spending:</b> each role may spend $' . number_format(0, 2) . ' a month: no step calls paid AI or an outside service (Q4 B), so each step costs $0. <b>Always the Founder\'s:</b> every Founder ruling (Tier 5), approving the daily batch (only data changes that take content off the site wait for it), approving this tree, and raising how far agents work. Agents never work a ticket a person has, never take one themselves, never answer a Tier 3, never write over a person\'s words, and never call an outside service or paid AI.</p>';
=======
    $lim = [];
    foreach ($roles as $slug => $rr) { $mu = TeamRunner::spendLimit($pdo, (string) $slug); if ($mu > 0) $lim[] = ($rr['name'] ?? $slug) . ' $' . number_format($mu / 1000000, 2) . ' a month'; }
    $limWords = $lim ? 'spend stays within each role\'s set limit (' . implode('; ', $lim) . '), and $0 for any role without one' : 'spend stays within each role\'s set limit, and is $0 until one is set';
    $h .= '</tbody></table></div><p class="tm-note"><b>Spending:</b> ' . $e($limWords) . '. <b>Always the Founder\'s:</b> every Founder ruling (Tier 5), approving this tree, and raising how far agents work. The Project Manager obtains Tier 3-5 approvals. Agents never work a ticket a person has, never take one themselves, never write over a person\'s words, and never call an outside service or paid AI.</p>';
>>>>>>> NEW
<<<<<<< OLD
with Undo in the daily summary; anything
=======
with Undo in the digest; anything
>>>>>>> NEW
