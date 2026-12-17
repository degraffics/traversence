PLAN:
- Interpretation of the reopen: (1) the batch limit must leave the site's own AI its share of the shared Console limit. I use the "check at send" route: send() refuses when the month's batch spend plus the site's AI spend (AiClient::monthUsd) would pass the Console limit. batch_month_usd stays 109 and then names the Console limit, not a batch-only share.
- Assumes: AiClient::monthUsd($pdo) returns this month's site AI dollars (given in the reference). The AI's own $40 is reserved only as far as it is still unspent: the check adds the AI's spend so far, so batches cannot starve the AI up to its cap. To protect the full $40, the check adds max(AI spent, AI cap) using AiClient::capUsd().
- Assumes: AiClient::capUsd() takes no arguments (BatchRun::fastDraft calls it that way).
- (2) Thresholds batch_month_usd max goes from 500 to 109 until a new Console reading is recorded. Default 109 stays valid.
- (3) The Thresholds note says 109 stands as the Console's monthly spend limit until a new Console reading changes it; it does not return on 2027-01-01.
- (4) The BatchRun.php comments and the ticket note that say "the batch's $50" (fastDraft's "$0 against the batch's $50" comment, the result note, and the "ledger row" doc comment) now say "the month's batch limit".
- (5) Suggest a change to decisions/0180's note and 0183 §4.4: both say $50 a month; record Jason's 2026-12-16 Console limit of 109 USD (shared by the site's AI and batches). I cannot edit them here.
- The hold, 4xx hold logic and capUsd() stay as they are.
- ApiBalance earmarks: ApiBalance.php's earmark label is left unchanged, because the sum of the two earmarks (40 + 109) over the balance already raises its CFO ticket, which is accurate and not hidden.

FILES:
app/lib/BatchRun.php @ 2e56dc9965d44883
app/lib/Thresholds.php @ c35b6baeba37295c

CHANGES:
=== app/lib/BatchRun.php ===
<<<<<<< OLD
            $cap = self::capUsd($pdo);
            if ($month + $est > $cap) return sprintf('This month\'s batch limit is $%.2f: $%.2f is spent or reserved and this one needs about $%.2f.', $cap, $month, $est);
=======
            $cap = self::capUsd($pdo);
            if ($month + $est > $cap) return sprintf('This month\'s batch limit is $%.2f: $%.2f is spent or reserved and this one needs about $%.2f.', $cap, $month, $est);
            // #2033 reopen: the site's AI and batches share one key and one Console limit ($cap), so batches leave the site's AI its own month (the larger of its spend and its cap)
            $aiHeld = 0.0;
            try { require_once __DIR__ . '/AiClient.php'; $aiHeld = max(AiClient::monthUsd($pdo), AiClient::capUsd()); } catch (Throwable $x) { error_log('batch ai share: ' . $x->getMessage()); }
            if ($month + $est + $aiHeld > $cap) return sprintf('Not sent: the Console limit $%.2f is shared with the site\'s AI (kept $%.2f this month); batches have $%.2f of it, $%.2f is spent or reserved and this one needs about $%.2f.', $cap, $aiHeld, max(0.0, $cap - $aiHeld), $month, $est);
>>>>>>> NEW
=== app/lib/BatchRun.php ===
<<<<<<< OLD
        $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'done', cost_micros = 0, error = '', done_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$row]);   // $0 against the batch's $50: its cost is the AI cap's (ai_jobs)
=======
        $pdo->prepare('UPDATE ' . Database::t('ai_batches') . " SET status = 'done', cost_micros = 0, error = '', done_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$row]);   // $0 against the month's batch limit: its cost is the AI cap's (ai_jobs)
>>>>>>> NEW
=== app/lib/BatchRun.php ===
<<<<<<< OLD
The fast lane: the regular Messages API, counted in the platform's AI cap, not the batch's \$50.",
=======
The fast lane: the regular Messages API, counted in the platform's AI cap, not the month's batch limit.",
>>>>>>> NEW
=== app/lib/Thresholds.php ===
<<<<<<< OLD
'number', 109.0, 0.0, 500.0, 1.0, 'USD', 'BatchRun::capUsd: the Batch API\'s month limit; Jason 2026-12-16 raised it to the Console\'s 109 USD for December to use the promotional credit; was 50 under decisions/0180\'s note (#2033). A submit that would pass it is refused; changing it also lifts a batch hold set by the API\'s own usage-limit refusal.'],
=======
'number', 109.0, 0.0, 109.0, 1.0, 'USD', 'BatchRun::capUsd: the Console\'s monthly spend limit, which the site\'s AI and batches share (one key); Jason 2026-12-16 raised it to 109 USD to use the promotional credit, and it stands at 109 until a new Console reading is recorded (the max is the Console limit); was 50 under decisions/0180\'s note (#2033). A submit is refused when the month\'s batch spend plus the site\'s AI month (its spend or its cap) would pass it; changing it also lifts a batch hold set by the API\'s own usage-limit refusal.'],
>>>>>>> NEW
