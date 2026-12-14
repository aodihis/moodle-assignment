<?php

declare(strict_types=1);

namespace App\Helpers;

use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;

/** Local times of the institution, which is in Auckland. */
final class AucklandTime
{
    /** Null for a time that never happens in Auckland. A repeated one is the earlier. */
    public static function toUtc(string $local): ?DateTimeImmutable
    {
        $zone = new DateTimeZone('Pacific/Auckland');

        try {
            $naive = new DateTimeImmutable($local, new DateTimeZone('UTC'));
        } catch (DateMalformedStringException) {
            return null;
        }

        $full = strlen($local) === 16 ? "{$local}:00" : $local;

        foreach (['-1 day', '+1 day'] as $side) {
            $offset = $zone->getOffset($naive->modify($side));
            $time = $naive->setTimestamp($naive->getTimestamp() - $offset);

            if ($time->setTimezone($zone)->format('Y-m-d\TH:i:s') === $full) {
                return $time;
            }
        }

        return null;
    }
}
