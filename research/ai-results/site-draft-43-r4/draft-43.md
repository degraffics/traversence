PLAN:
- service-defs.php and OutsideServices.php (COMPANIES, generated mirror): the gemini card becomes "Google AI Studio (Gemini, paid tier)", drops "Not called yet", and its pricing line says the cap is the prepaid balance. `caps` adds gemini_balance_usd; quota_reset stays (daily request limits still renew midnight Pacific). Both files are edited the same way so the zip check, which compares the generated lists with service-defs.php, still passes.
- Thresholds.php: new gate gemini_balance_usd (dollars, default 10, Tier 4 confirms). gemini_daily and gemini_per_minute labels drop "free tier" and are described as pace limits.
- Operations.php: CAPS['gemini'] gains the balance. usage() adds "Paid tier: balance used" (money true, unit dollars) from Gemini::monthUsd against the cap, so the register and Ledger show it.
- Gemini.php: MODELS labels and the header say paid tier. limits() adds the balance. room() refuses once the balance is spent (R36). read() records micros from usageMetadata times price constants. New monthUsd(). safe() and refused() logic is unchanged (0164 §0.8).
- AiClient.php: provider label becomes "Gemini (Google AI Studio, paid tier)". monthUsd() already sums every ai_jobs cost_micros, so Gemini's recorded micros reach the AI cap and the cost view with no change there.

Assumes: Gemini::monthUsd is new and sums ai_jobs cost_micros where provider = 'gemini', all time, since a prepaid balance does not renew monthly. Its cost_micros column is the one AiClient::record writes.
Assumes: Services::all (given as a reference) returns rows whose 'used' and 'cap' are numbers, so the new usage line can follow the existing entry shape in Operations::usage().
Assumes: the Gemini price constants (dollars per million tokens, input 0.10 and output 0.40, Flash-Lite) are placeholders. They are marked in a code comment to verify at ai.google.dev/pricing, and that check is a person's (R29). Real top-ups stay a person's check.
Assumes: on the paid tier the daily-request counts (gemini_daily, gemini_per_minute) remain as pace limits as the brief says. The balance is an additional, separate stop.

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
        'company' => ['Google AI Studio (Gemini, paid tier)', 'Reading pages into facts for the Knowledge Engine (decisions/0164 §0.8, R5; decisions/0163 §11).',
            'Paid tier (prepaid balance): each call is charged against the balance, which is its cap (Thresholds gemini_balance_usd); daily request limits still apply and renew at midnight Pacific. Nothing private is sent (decisions/0164 R5).',
>>>>>>> NEW
=== app/lib/service-defs.php ===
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
        'gemini' => ['Google AI Studio (Gemini, paid tier)', 'Reading pages into facts for the Knowledge Engine (decisions/0164 §0.8, R5; decisions/0163 §11).',
            'Paid tier (prepaid balance): each call is charged against the balance, which is its cap (Thresholds gemini_balance_usd); daily request limits still apply and renew at midnight Pacific. Nothing private is sent (decisions/0164 R5).',
>>>>>>> NEW
=== app/lib/Operations.php ===
<<<<<<< OLD
        'gemini' => ['gemini_daily', 'gemini_per_minute', 'gemini_reserve_pct'],
=======
        'gemini' => ['gemini_balance_usd', 'gemini_daily', 'gemini_per_minute', 'gemini_reserve_pct'],
>>>>>>> NEW
=== app/lib/Operations.php ===
<<<<<<< OLD
        // W0 Indexer's budget line (its always-on time on Railway, by our count)
=======
        // Gemini's paid tier: the prepaid balance is its cap (decisions/0163 §11; R36), shown on the Ledger
        try {
            if (is_file(__DIR__ . '/Gemini.php')) {
                require_once __DIR__ . '/Gemini.php';
                $gcap = (float) Thresholds::get($pdo, 'gemini_balance_usd'); $gused = Gemini::monthUsd($pdo);
                $out['gemini'][] = ['what' => 'Paid tier: balance used', 'used' => round($gused, 4), 'cap' => $gcap, 'pct' => $gcap > 0 ? (int) floor($gused / $gcap * 100) : 0, 'cost' => $gused, 'unit' => 'dollars', 'money' => true, 'stop' => null];
            }
        } catch (Throwable $x) { error_log('ops usage gemini: ' . $x->getMessage()); }
        // W0 Indexer's budget line (its always-on time on Railway, by our count)
>>>>>>> NEW
=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'gemini_daily' => ['Gemini\'s calls a day (free tier)', 'number', 1000, 0, 1500, 10, 'calls', 'Google AI Studio\'s free allowance (about 1,000 a day on Flash and Flash-Lite). When it\'s used the work waits until tomorrow; no fallback to Claude (0163 §11).'],
=======
        'gemini_balance_usd' => ['Gemini: the prepaid balance (its cap)', 'number', 10.0, 0.0, 1000.0, 1.0, 'dollars', 'Gemini::room and Gemini::monthUsd: the paid tier\'s prepaid balance. Once the dollars recorded on AI use reach it, no call goes out (R36). Default $10; Tier 4 to confirm. Top-ups at Google are a person\'s check.'],
        'gemini_daily' => ['Gemini\'s calls a day (pace limit)', 'number', 1000, 0, 1500, 10, 'calls', 'A pace limit on Google AI Studio\'s paid tier (daily request limits renew at midnight Pacific). When it\'s used the work waits until tomorrow; no fallback to Claude (0163 §11).'],
>>>>>>> NEW
=== app/lib/Thresholds.php ===
<<<<<<< OLD
        'gemini_per_minute' => ['Gemini\'s calls a minute', 'number', 15, 1, 30, 1, 'calls', 'The free tier\'s rate (about 15 a minute); the day\'s calls are also spread through the day.'],
=======
        'gemini_per_minute' => ['Gemini\'s calls a minute (pace limit)', 'number', 15, 1, 30, 1, 'calls', 'A pace limit (about 15 a minute); the day\'s calls are also spread through the day.'],
>>>>>>> NEW
=== app/lib/Gemini.php ===
<<<<<<< OLD
// app/lib/Gemini.php — The Gemini client (Google AI Studio's free tier, no billing linked; decisions/0164 §0.8, R5, R13;
=======
// app/lib/Gemini.php — The Gemini client (Google AI Studio's paid tier, a prepaid balance; decisions/0164 §0.8, R5, R13;
>>>>>>> NEW
=== app/lib/Gemini.php ===
<<<<<<< OLD
    public const MODELS = ['gemini-flash-lite-latest' => 'Flash-Lite (free tier)', 'gemini-flash-latest' => 'Flash (free tier)'];
=======
    public const MODELS = ['gemini-flash-lite-latest' => 'Flash-Lite (paid tier)', 'gemini-flash-latest' => 'Flash (paid tier)'];
    // dollars per million tokens (input, output): verify at ai.google.dev/pricing (a person's check, R29)
    public const PRICES = ['gemini-flash-lite-latest' => [0.10, 0.40], 'gemini-flash-latest' => [0.30, 2.50]];
>>>>>>> NEW
=== app/lib/Gemini.php ===
<<<<<<< OLD
    public static function limits(PDO $pdo): array
=======
    /** Dollars spent against the prepaid balance: all Gemini calls recorded on AI use (it doesn't renew monthly). */
    public static function monthUsd(PDO $pdo): float
    {
        try { return (int) $pdo->query("SELECT COALESCE(SUM(cost_micros), 0) FROM " . Database::t('ai_jobs') . " WHERE provider = 'gemini'")->fetchColumn() / 1e6; } catch (Throwable) { return 0.0; }
    }

    public static function limits(PDO $pdo): array
>>>>>>> NEW
=== app/lib/Gemini.php ===
<<<<<<< OLD
        return ['day' => (int) $g('gemini_daily', 1000), 'minute' => (int) $g('gemini_per_minute', 15), 'reserve' => (int) $g('gemini_reserve_pct', 20)];
=======
        return ['day' => (int) $g('gemini_daily', 1000), 'minute' => (int) $g('gemini_per_minute', 15), 'reserve' => (int) $g('gemini_reserve_pct', 20), 'balance' => $g('gemini_balance_usd', 10.0)];
>>>>>>> NEW
=== app/lib/Gemini.php ===
<<<<<<< OLD
        $lim = self::limits($pdo); [$day, $min] = self::usedToday($pdo);
=======
        $lim = self::limits($pdo); [$day, $min] = self::usedToday($pdo);
        if (self::monthUsd($pdo) >= $lim['balance']) return 'Gemini\'s prepaid balance ($' . number_format($lim['balance'], 2) . ') is spent: nothing is sent until it\'s topped up and the cap raised (R36).';
>>>>>>> NEW
=== app/lib/Gemini.php ===
<<<<<<< OLD
'in' => (int) ($j['usageMetadata']['promptTokenCount'] ?? 0), 'out' => (int) ($j['usageMetadata']['candidatesTokenCount'] ?? 0), 'micros' => 0]);   // counted per call, failed calls included ($0 on the free tier)
=======
'in' => $tin = (int) ($j['usageMetadata']['promptTokenCount'] ?? 0), 'out' => $tout = (int) ($j['usageMetadata']['candidatesTokenCount'] ?? 0), 'micros' => (int) ceil($tin * (self::PRICES[$c['model']][0] ?? self::PRICES[self::MODEL][0]) + $tout * (self::PRICES[$c['model']][1] ?? self::PRICES[self::MODEL][1]))]);   // counted per call, failed calls included, charged at the paid-tier prices
>>>>>>> NEW
=== app/lib/AiClient.php ===
<<<<<<< OLD
        'gemini' => ['Gemini (Google AI Studio, free tier)', ['GEMINI_API_KEY']],
=======
        'gemini' => ['Gemini (Google AI Studio, paid tier)', ['GEMINI_API_KEY']],
>>>>>>> NEW

QUESTIONS:
