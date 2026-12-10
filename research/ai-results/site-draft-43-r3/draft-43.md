PLAN:
Assumes: Gemini::read() is the only caller that records Gemini calls (AiClient::record with provider 'gemini'); ai_jobs.cost_micros holds each call's cost, so Gemini::monthUsd sums provider='gemini' rows for the month.
Assumes: Services::all() (not given) is where Operations::usage() builds its lines; I add the Gemini line directly in Operations::usage(), in the same shape as the W0 Railway line.
Assumes: Gemini's per-token price constants are not verifiable from here. I set Flash-Lite at $0.10 in / $0.40 out and Flash at $0.30 in / $2.50 out per million tokens (a person verifies at ai.google.dev/pricing, R36). They are fixed facts of the vendor's list price, cited in a comment, not limits.
Assumes: the free tier is gone, so the prepaid balance is the hard cap (gemini_balance_usd, default $10, Tier 4 to confirm). Spent is this month's recorded cost against it; a person's real top-ups stay a manual check (R29).
Register and card text say "Paid tier (prepaid balance)"; "Not called yet" is dropped; quota_reset is kept (daily request limits still renew midnight Pacific).
Thresholds: new gemini_balance_usd; gemini_daily and gemini_per_minute labels drop "free tier" and read as pace limits.
Operations: CAPS['gemini'] gains gemini_balance_usd; usage() adds "Paid tier: balance used" (money true, unit dollars) from Gemini::monthUsd against the cap, shown on the Ledger.
Gemini: model labels and header say paid tier; limits() adds the balance; room() refuses once the balance is spent (R36); read() records micros from usageMetadata times the price constants; monthUsd() added. safe() and refused() logic is untouched.
AiClient: provider label changed; monthUsd already sums ai_jobs micros, so Gemini spend counts toward the AI cap.
The generated lists (HOSTS, CAPS, KEYS) must match service-defs.php, so the same edits are made in all three files.

FILES:
app/lib/service-defs.php @ 8f98ab69f130c299
app/lib/OutsideServices.php @ f486a1fb67698e7f
app/lib/Operations.php @ 4f5a1e129826b502
app/lib/Thresholds.php @ 30fa22a00193d1d3
app/lib/Gemini.php @ bdbea2ec1b41aa9f
app/lib/AiClient.php @ 980bc0b6d4343fa0

CHANGES:
=== app/lib/service-defs.php ===
<<<<<<< OLD
        'company' => ['Google AI Studio (Gemini)', 'Reading pages into facts for the Knowledge Engine (decisions/0164 §0.8, R5; decisions/0163 §11). Not called yet.',
            'Free ($0) on its free tier, inside its rate limits; nothing private goes to the free tier (decisions/0164 R5).',
=======
        'company' => ['Google AI Studio (Gemini)', 'Reading pages into facts for the Knowledge Engine (decisions/0164 §0.8, R5; decisions/0163 §11).',
            'Paid tier (prepaid balance): each call costs by tokens, drawn from the balance, which is the cap; nothing private is sent (decisions/0164 R5).',
>>>>>>> NEW
<<<<<<< OLD
        'caps' => ['gemini_daily', 'gemini_per_minute', 'gemini_reserve_pct'],
=======
        'caps' => ['gemini_balance_usd', 'gemini_daily', 'gemini_per_minute', 'gemini_reserve_pct'],
>>>>>>> NEW

=== app/lib/OutsideServices.php ===
<<<<<<< OLD
        'gemini' => ['Google AI Studio (Gemini)', 'Reading pages into facts for the Knowledge Engine (decisions/0164 §0.8, R5; decisions/0163 §11). Not called yet.',
            'Free ($0) on its free tier, inside its rate limits; nothing private goes to the free tier (decisions/0164 R5).',
=======
        'gemini' => ['Google AI Studio (Gemini)', 'Reading pages into facts for the Knowledge Engine (decisions/0164 §0.8, R5; decisions/0163 §11).',
            'Paid tier (prepaid balance): each call costs by tokens, drawn from the balance, which is the cap; nothing private is sent (decisions/0164 R5).',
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
        // Gemini's paid tier: the month's spend against the prepaid balance (its cap), shown on the Ledger
        try {
            if (is_file(__DIR__ . '/Gemini.php')) {
                require_once __DIR__ . '/Gemini.php';
                $bal = (float) Thresholds::get($pdo, 'gemini_balance_usd'); $gu = Gemini::monthUsd($pdo);
                if ($bal > 0) $out['gemini'][] = ['what' => 'Paid tier: balance used', 'used' => round($gu, 2), 'cap' => $bal, 'pct' => (int) floor($gu / $bal * 100), 'cost' => $gu, 'unit' => 'dollars', 'money' => true, 'stop' => null];
            }
        } catch (Throwable $x) { error_log('ops usage gemini: ' . $x->getMessage()); }
        // W0 Indexer's budget line (its always-on time on Railway, by our count)
>>>>>>> NEW

=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'gemini_daily' => ['Gemini\'s calls a day (free tier)', 'number', 1000, 0, 1500, 10, 'calls', 'Google AI Studio\'s free allowance (about 1,000 a day on Flash and Flash-Lite). When it\'s used the work waits until tomorrow; no fallback to Claude (0163 §11).'],
=======
        'gemini_balance_usd' => ['Gemini: the prepaid balance (its cap)', 'number', 10.0, 0.0, 1000.0, 1.0, 'dollars', 'Gemini (paid tier): the most its calls may cost this month, the prepaid balance; each call\'s cost is recorded from its token counts. When it\'s spent the work waits (R36); no fallback to Claude. Default $10; Tier 4 to confirm. Real top-ups at Google are a person\'s check.'],
        'gemini_daily' => ['Gemini\'s calls a day (pace limit)', 'number', 1000, 0, 1500, 10, 'calls', 'A pace limit on Gemini\'s paid tier (its daily request limit renews at midnight Pacific). When it\'s used the work waits until tomorrow; no fallback to Claude (0163 §11).'],
>>>>>>> NEW
<<<<<<< OLD
        'gemini_per_minute' => ['Gemini\'s calls a minute', 'number', 15, 1, 30, 1, 'calls', 'The free tier\'s rate (about 15 a minute); the day\'s calls are also spread through the day.'],
=======
        'gemini_per_minute' => ['Gemini\'s calls a minute', 'number', 15, 1, 30, 1, 'calls', 'A pace limit on its rate (about 15 a minute); the day\'s calls are also spread through the day.'],
>>>>>>> NEW

=== app/lib/Gemini.php ===
<<<<<<< OLD
// app/lib/Gemini.php — The Gemini client (Google AI Studio's free tier, no billing linked; decisions/0164 §0.8, R5, R13;
=======
// app/lib/Gemini.php — The Gemini client (Google AI Studio's paid tier, a prepaid balance; decisions/0164 §0.8, R5, R13;
>>>>>>> NEW
<<<<<<< OLD
    public const MODELS = ['gemini-flash-lite-latest' => 'Flash-Lite (free tier)', 'gemini-flash-latest' => 'Flash (free tier)'];
=======
    public const MODELS = ['gemini-flash-lite-latest' => 'Flash-Lite (paid tier)', 'gemini-flash-latest' => 'Flash (paid tier)'];
    // dollars per million tokens (input, output): Google's list prices; verify at https://ai.google.dev/pricing (R36)
    private const PRICES = ['gemini-flash-lite-latest' => [0.10, 0.40], 'gemini-flash-latest' => [0.30, 2.50]];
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
        return ['day' => (int) $g('gemini_daily', 1000), 'minute' => (int) $g('gemini_per_minute', 15), 'reserve' => (int) $g('gemini_reserve_pct', 20), 'balance' => (float) $g('gemini_balance_usd', 10)];
    }

    /** This month's Gemini spend in dollars, summed from the recorded call costs. */
    public static function monthUsd(PDO $pdo): float
    {
        try { return (int) $pdo->query("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE provider = 'gemini' AND created_at >= '" . date('Y-m-01') . "'")->fetchColumn() / 1e6; } catch (Throwable) { return 0.0; }
    }
>>>>>>> NEW
<<<<<<< OLD
        $lim = self::limits($pdo); [$day, $min] = self::usedToday($pdo);
=======
        $lim = self::limits($pdo); [$day, $min] = self::usedToday($pdo);
        if (self::monthUsd($pdo) >= $lim['balance']) return 'Gemini\'s prepaid balance ($' . number_format($lim['balance'], 2) . ') is spent: the work waits until it\'s topped up or the month turns (no fallback to Claude).';
>>>>>>> NEW
<<<<<<< OLD
        AiClient::record($pdo, $feature, 0, $ok ? 'done' : 'failed', ['provider' => 'gemini', 'model' => $c['model'], 'in' => (int) ($j['usageMetadata']['promptTokenCount'] ?? 0), 'out' => (int) ($j['usageMetadata']['candidatesTokenCount'] ?? 0), 'micros' => 0]);   // counted per call, failed calls included ($0 on the free tier)
=======
        $mdl = isset(self::MODELS[$c['model']]) ? $c['model'] : self::MODEL;
        $tin = (int) ($j['usageMetadata']['promptTokenCount'] ?? 0); $tout = (int) ($j['usageMetadata']['candidatesTokenCount'] ?? 0);
        [$pi, $po] = self::PRICES[$mdl];
        AiClient::record($pdo, $feature, 0, $ok ? 'done' : 'failed', ['provider' => 'gemini', 'model' => $c['model'], 'in' => $tin, 'out' => $tout, 'micros' => (int) ceil($tin * $pi + $tout * $po)]);   // counted per call, failed calls included, priced from its token counts
>>>>>>> NEW

=== app/lib/AiClient.php ===
<<<<<<< OLD
        'gemini' => ['Gemini (Google AI Studio, free tier)', ['GEMINI_API_KEY']],
=======
        'gemini' => ['Gemini (Google AI Studio, paid tier)', ['GEMINI_API_KEY']],
>>>>>>> NEW
