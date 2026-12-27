<?php
namespace BoltUtil\OpenCart;

/** Integer micro-units on 64-bit PHP. No float arithmetic or implicit rounding. */
final class Decimal
{
    public static function units($value): int
    {
        if ((!is_string($value) && !is_int($value)) ||
            !preg_match('/^(0|[1-9][0-9]{0,12})(?:\.([0-9]{1,6}))?$/D', (string) $value, $m)) {
            throw new Failure('invalid_amount');
        }
        // Keep below PHP_INT_MAX even though the remote API permits a larger range.
        if (strlen($m[1]) > 12) {
            throw new Failure('amount_too_large');
        }
        return ((int) $m[1]) * 1000000 + (int) str_pad($m[2] ?? '', 6, '0');
    }

    public static function text($value): string
    {
        return self::fromUnits(self::units($value));
    }

    public static function fromUnits(int $units): string
    {
        if ($units < 0) {
            throw new Failure('invalid_amount');
        }
        return intdiv($units, 1000000) . '.' . str_pad((string) ($units % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function equal($a, $b): bool
    {
        try {
            return self::units($a) === self::units($b);
        } catch (Failure $e) {
            return false;
        }
    }
}
