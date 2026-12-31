<?php

namespace App\Support;

use InvalidArgumentException;

final class Usd
{
    // Parse decimal input without passing through floating point arithmetic.
    public static function cents(string $amount): int
    {
        if (! preg_match('/^([0-9]{1,8})(?:\.([0-9]{1,2}))?$/D', $amount, $parts)) {
            throw new InvalidArgumentException('Enter a dollar amount with up to two decimal places.');
        }
        $cents = ((int) $parts[1] * 100) + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($cents < 1) {
            throw new InvalidArgumentException('The minimum amount is $0.01.');
        }

        return $cents;
    }
}
