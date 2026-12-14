<?php

declare(strict_types=1);

namespace App\Modules\Import;

use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;

/** Puts the text of a CSV record into its stored form. */
final readonly class Normaliser
{
    /**
     * @param array<string, string> $fields
     *
     * @return array<string, string>
     */
    public function fields(array $fields): array
    {
        $fields = array_map(mb_trim(...), $fields);

        foreach (['email', 'role', 'status'] as $name) {
            $fields[$name] = mb_strtolower($fields[$name]);
        }

        $fields['course_code'] = mb_strtoupper($fields['course_code']);
        $fields['first_name'] = $this->name($fields['first_name']);
        $fields['last_name'] = $this->name($fields['last_name']);

        return $fields;
    }

    /** Recases a name only if it is all upper or all lower case. */
    private function name(string $name): string
    {
        if ($name !== mb_strtoupper($name) && $name !== mb_strtolower($name)) {
            return $name;
        }

        return (string) preg_replace_callback(
            '/(?<![\p{L}\p{M}])\p{L}/u',
            static fn(array $match): string => mb_ucfirst($match[0]),
            mb_strtolower($name)
        );
    }

    /** Null for a time that never happens in Auckland. A repeated one is the earlier. */
    public function utc(string $local): ?DateTimeImmutable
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
