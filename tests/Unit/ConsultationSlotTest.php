<?php

namespace Tests\Unit;

use App\Support\ConsultationSlot;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConsultationSlotTest extends TestCase
{
    public static function slots(): iterable
    {
        yield 'winter first slot' => ['2028-01-02T08:00', '2028-01-02T13:00Z'];
        yield 'summer last slot' => ['2028-07-02T21:30', '2028-07-03T01:30Z'];
        yield 'before opening' => ['2028-01-02T07:30', null];
        yield 'at closing' => ['2028-01-02T22:00', null];
        yield 'off grid' => ['2028-01-02T18:15', null];
        yield 'invalid calendar date' => ['2028-02-30T10:00', null];
        yield 'in the past' => ['2027-12-31T16:30', null];
        yield 'already starting' => ['2028-01-01T08:00', null];
    }

    #[DataProvider('slots')]
    public function test_validates_and_converts_eastern_requests(string $input, ?string $expected): void
    {
        $slot = ConsultationSlot::fromEastern($input, new DateTimeImmutable('2028-01-01T13:00Z'));
        $this->assertSame($expected, $slot?->format('Y-m-d\TH:i\Z'));
    }
}
