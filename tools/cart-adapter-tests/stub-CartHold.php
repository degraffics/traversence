<?php
// tools/cart-adapter-tests/stub-CartHold.php: R1's contract as its move 22587 states it, for R2's adapter tests only while R1's
// app/lib/CartHold.php isn't live (test_cart_adapters.php copies it in only when the app has none). Never shipped.
declare(strict_types=1);

interface CartHoldAdapter
{
    public function held(): bool;
    public function price(PDO $pdo, array $line, array $holder): array;
    public function confirm(PDO $pdo, array $item, array $hold): array;
    public function status(PDO $pdo, array $item, array $hold): array;
    public function cancel(PDO $pdo, array $item, array $hold): void;
    public function fulfil(PDO $pdo, array $item, array $hold): void;
}

interface CartMoveAware
{
    public function moved(PDO $pdo, array $row, array $from, array $to, int $moveId): array;
    public function unmoved(PDO $pdo, array $row, array $undo): void;
}

final class CartHold
{
    public const ON = false;
    public const STATES = ['held', 'confirming', 'captured', 'partial', 'voided', 'timed_out'];
    private static array $a = [];
    public static function adapt(string $kind, CartHoldAdapter $x): void { self::$a[$kind] = $x; }
    public static function adapter(string $kind): ?CartHoldAdapter { return self::$a[$kind] ?? null; }
    public static function on(): bool { return self::ON; }
}
