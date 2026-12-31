<?php

namespace Tests\Unit;

use App\Support\Usd;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UsdTest extends TestCase
{
    public function test_exact_cents_without_rounding(): void
    {
        $this->assertSame(1, Usd::cents('0.01'));
        $this->assertSame(10, Usd::cents('0.1'));
        $this->assertSame(29, Usd::cents('0.29'));
        $this->assertSame(25000, Usd::cents('250'));
        $this->assertSame(9999999999, Usd::cents('99999999.99'));
    }

    public static function invalidAmounts(): iterable
    {
        foreach (['', '0', '0.00', '-1.00', '1e3', '1.009', '1,000', '100000000', '$1', '1.'] as $input) {
            yield [$input];
        }
    }

    #[DataProvider('invalidAmounts')]
    public function test_invalid_amounts_fail_instead_of_rounding(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        Usd::cents($input);
    }
}
