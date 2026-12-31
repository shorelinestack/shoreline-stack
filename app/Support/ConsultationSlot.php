<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;

final class ConsultationSlot
{
    /** Return a UTC start time for a 30-minute meeting during Eastern business hours. */
    public static function fromEastern(string $input, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $format = 'Y-m-d\TH:i';
        $start = DateTimeImmutable::createFromFormat('!'.$format, $input, new DateTimeZone('America/New_York'));
        if (!$start || $start->format($format) !== $input || $start <= $now) {
            return null;
        }
        $minutes = (int) $start->format('G') * 60 + (int) $start->format('i');
        if ($minutes < 8 * 60 || $minutes > 21 * 60 + 30 || $minutes % 30 !== 0) {
            return null;
        }

        return $start->setTimezone(new DateTimeZone('UTC'));
    }
}
