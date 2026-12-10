PLAN:
Scope is what the ticket brief lists: register text, caps, Gemini paid-tier handling, and Ledger spend.
- service-defs.php and OutsideServices.php: the gemini card says "Paid tier (prepaid balance via Cloud Prepay)" and drops "free" and "Not called yet". quota_reset stays, since its per-day request limits still renew at midnight Pacific. Assumes: the paid tier keeps per-day request limits that renew at midnight Pacific (ai.google.dev rate limits).
- service-defs.php: the gemini caps gain gemini_balance_usd.
- Thresholds.php: new gate gemini_balance_usd, a number in dollars, default 10 (suggested, Tier 4 to confirm). The gemini_daily and gemini_per_minute labels drop "free tier" and are described as pace limits.
- Operations.php: CAPS['gemini'] gains gemini_balance_usd. usage() gets a Gemini line "Paid tier: balance used" (money true, unit dollars) from Gemini::monthUsd against the cap. The Ledger lines carry Gemini's micros in dollars: the existing Services cost path counts ai_jobs, which gains micros once record() stores them.
- Gemini.php: MODELS labels and the header comment say paid tier. limits() adds the balance. room() stops when the balance is used. read() computes micros from usageMetadata times price and records them. The new monthUsd() reads ai_jobs for provider gemini. The refusal text for non-public input says the paid tier still means Google may be told only public pages; safe() and refused() logic is unchanged.
- AiClient.php: provider label becomes "Gemini (Google AI Studio, paid tier)". monthUsd() already sums all ai_jobs cost_micros, so Gemini micros are counted once record() writes them.
- Assumes: Services::all() sums ai_jobs cost_micros for the 'claude' entry; I do not touch it, and the Ledger shows Gemini through the Operations usage line.
- Prices: Flash and Flash-Lite per-million-token prices are not a repo fact. I use constants with a comment saying to verify them against ai.google.dev/pricing.
- Per R36, a call is refused once the balance is spent.
- The test is written by the applying session.

FILES:
app/lib/service-defs.php @ 8f98ab69f130c299
app/lib/OutsideServices.php @ f486a1fb67698e7f
app/lib/Operations.php @ 4f5a1e129826b502
app/lib/Thresholds.php @ b09b4eeda35ac2cc
app/lib/Gemini.php @ bdbea2ec1b41aa9f
app/lib/AiClient.php @ 980bc0b6d4343fa0

CHANGES:
=== app/lib/service-defs.php ===
<<<<<<< OLD
'Reading pages into facts for the Knowledge Engine (decisions/0164 §0.8, R5; decisions/0163 §11). Not called yet.',
            'Free ($0) on its free tier, inside its rate limits; nothing private goes to the free tier (decisions/0164 R5).',
=======
'Reading pages into facts for the Knowledge Engine (decisions/0164 §0.8, R5; decisions/0163 §11).',
            'Paid tier: a prepaid balance (Cloud Prepay) is the cap, and each call\'s cost is counted against it; daily and per-minute calls stay as pace limits. Only public pages are sent (decisions/0164 R5).',
>>>>>>> NEW
<<<<<<< OLD
        'caps' => ['gemini_daily', 'gemini_per_minute', 'gemini_reserve_pct'],
=======
        'caps' => ['gemini_balance_usd', 'gemini_daily', 'gemini_per_minute', 'gemini_reserve_pct'],
>>>>>>> NEW

=== app/lib/OutsideServices.php ===
<<<<<<< OLD
'Reading pages into facts for the Knowledge Engine (decisions/0164 §0.8, R5; decisions/0163 §11). Not called yet.',
            'Free ($0) on its free tier, inside its rate limits; nothing private goes to the free tier (decisions/0164 R5).',
=======
'Reading pages into facts for the Knowledge Engine (decisions/0164 §0.8, R5; decisions/0163 §11).',
            'Paid tier: a prepaid balance (Cloud Prepay) is the cap, and each call\'s cost is counted against it; daily and per-minute calls stay as pace limits. Only public pages are sent (decisions/0164 R5).',
>>>>>>> NEW

=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'gemini_daily' => ['Gemini\'s calls a day (free tier)', 'number', 1000, 0, 1500, 10, 'calls', 'Google AI Studio\'s free allowance (about 1,000 a day on Flash and Flash-Lite). When it\'s used the work waits until tomorrow; no fallback to Claude (0163 §11).'],
=======
        'gemini_balance_usd' => ['Gemini: the prepaid balance (the cap)', 'number', 10.0, 0.0, 1000.0, 1.0, 'dollars', 'Gemini\'s paid tier is prepaid through Cloud Prepay: calls stop when this month\'s counted spend reaches it (Gemini::room). Set it to the balance topped up; suggested default, Tier 4 to confirm.'],
        'gemini_daily' => ['Gemini\'s calls a day (pace limit)', 'number', 1000, 0, 1500, 10, 'calls', 'A pace limit on the paid tier, not the cap (the balance above is). When it\'s used the work waits until tomorrow; no fallback to Claude (0163 §11).'],
>>>>>>> NEW
<<<<<<< OLD
        'gemini_per_minute' => ['Gemini\'s calls a minute', 'number', 15, 1, 30, 1, 'calls', 'The free tier\'s rate (about 15 a minute); the day\'s calls are also spread through the day.'],
=======
        'gemini_per_minute' => ['Gemini\'s calls a minute', 'number', 15, 1, 30, 1, 'calls', 'A pace limit on the paid tier (about 15 a minute); the day\'s calls are also spread through the day.'],
>>>>>>> NEW

=== app/lib/Operations.php ===
<<<<<<< OLD
        'gemini' => ['gemini_daily', 'gemini_per_minute', 'gemini_reserve_pct'],
=======
        'gemini' => ['gemini_balance_usd', 'gemini_daily', 'gemini_per_minute', 'gemini_reserve_pct'],
>>>>>>> NEW
<<<<<<< OLD
        // W0 Indexer's budget line (its always-on time on Railway, by our count)
=======
        // Gemini's paid tier: the prepaid balance used against its cap, in dollars
        try {
            require_once __DIR__ . '/Gemini.php';
            $bal = (float) Thresholds::get($pdo, 'gemini_balance_usd'); $gu = Gemini::monthUsd($pdo);
            $out['gemini'][] = ['what' => 'Paid tier: balance used this month', 'used' => round($gu, 4), 'cap' => $bal, 'pct' => $bal > 0 ? (int) floor($gu / $bal * 100) : 0, 'cost' => $gu, 'unit' => 'dollars', 'money' => true, 'stop' => null];
        } catch (Throwable $x) { error_log('ops usage gemini: ' . $x->getMessage()); }
        // W0 Indexer's budget line (its always-on time on Railway, by our count)
>>>>>>> NEW

=== app/lib/Gemini.php ===
<<<<<<< OLD
// app/lib/Gemini.php — The Gemini client (Google AI Studio's free tier, no billing linked; decisions/0164 §0.8, R5, R13;
// 0163 §11). Gemini reads PUBLIC PAGES ONLY (extraction); it is never a finder and its word weighs 0. The free tier lets
// Google use what we send, so nothing private ever goes to it, enforced HERE, once, not per workflow:
=======
// app/lib/Gemini.php — The Gemini client (Google AI Studio's paid tier, a prepaid balance through Cloud Prepay;
// decisions/0164 §0.8, R5, R13; 0163 §11). Gemini reads PUBLIC PAGES ONLY (extraction); it is never a finder and its
// word weighs 0. Nothing private ever goes to it (0164 §0.8 stands), enforced HERE, once, not per workflow:
>>>>>>> NEW
<<<<<<< OLD
    public const MODELS = ['gemini-flash-lite-latest' => 'Flash-Lite (free tier)', 'gemini-flash-latest' => 'Flash (free tier)'];
=======
    public const MODELS = ['gemini-flash-lite-latest' => 'Flash-Lite (paid tier)', 'gemini-flash-latest' => 'Flash (paid tier)'];
    // dollars per million tokens (input, output). Assumes these list prices: verify against ai.google.dev/pricing.
    private const PRICES = ['gemini-flash-lite-latest' => [0.10, 0.40], 'gemini-flash-latest' => [0.30, 2.50]];
>>>>>>> NEW
<<<<<<< OLD
            return 'Gemini\'s free tier lets Google use what it\'s sent, so only public pages go to it (decisions/0164 §0.8); this feature carries '
=======
            return 'Only public pages go to Gemini, paid tier or not (decisions/0164 §0.8); this feature carries '
>>>>>>> NEW
<<<<<<< OLD
    public static function limits(PDO $pdo): array
    {
        require_once __DIR__ . '/Thresholds.php';
        $g = fn (string $k, float $d) => (function () use ($pdo, $k, $d) { try { return (float) Thresholds::get($pdo, $k); } catch (Throwable) { return $d; } })();
        return ['day' => (int) $g('gemini_daily', 1000), 'minute' => (int) $g('gemini_per_minute', 15), 'reserve' => (int) $g('gemini_reserve_pct', 20)];
    }
=======
    public static function limits(PDO $pdo): array
    {
        require_once __DIR__ . '/Thresholds.php';
        $g = fn (string $k, float $d) => (function () use ($pdo, $k, $d) { try { return (float) Thresholds::get($pdo, $k); } catch (Throwable) { return $d; } })();
        return ['day' => (int) $g('gemini_daily', 1000), 'minute' => (int) $g('gemini_per_minute', 15), 'reserve' => (int) $g('gemini_reserve_pct', 20), 'balance' => $g('gemini_balance_usd', 10.0)];
    }

    /** This month's Gemini spend in dollars, from ai_jobs (the Ledger's count). */
    public static function monthUsd(PDO $pdo): float
    {
        try { return (int) $pdo->query("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE provider = 'gemini' AND created_at >= '" . date('Y-m-01') . "'")->fetchColumn() / 1e6; } catch (Throwable) { return 0.0; }
    }
>>>>>>> NEW
<<<<<<< OLD
        $lim = self::limits($pdo); [$day, $min] = self::usedToday($pdo);
=======
        $lim = self::limits($pdo); [$day, $min] = self::usedToday($pdo);
        if ($lim['balance'] <= self::monthUsd($pdo)) return 'Gemini\'s prepaid balance ($' . number_format($lim['balance'], 2) . ') is used: the work waits until it is topped up and the cap raised (no fallback to Claude).';
>>>>>>> NEW
<<<<<<< OLD
'micros' => 0]);   // counted per call, failed calls included ($0 on the free tier)
=======
'micros' => (int) ceil(((int) ($j['usageMetadata']['promptTokenCount'] ?? 0)) * (self::PRICES[$c['model']][0] ?? 0.30) + ((int) ($j['usageMetadata']['candidatesTokenCount'] ?? 0)) * (self::PRICES[$c['model']][1] ?? 2.50))]);   // counted per call, failed calls included (tokens x price, micro-dollars)
>>>>>>> NEW

=== app/lib/AiClient.php ===
<<<<<<< OLD
        'gemini' => ['Gemini (Google AI Studio, free tier)', ['GEMINI_API_KEY']],
=======
        'gemini' => ['Gemini (Google AI Studio, paid tier)', ['GEMINI_API_KEY']],
>>>>>>> NEW

QUESTIONS:
- None.
