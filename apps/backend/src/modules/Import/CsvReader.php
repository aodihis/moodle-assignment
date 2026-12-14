<?php

declare(strict_types=1);

namespace App\Modules\Import;

use Generator;
use RuntimeException;

/** Streams the records of an enrolment CSV file. */
final class CsvReader
{
    private const array COLUMNS = [
        'email',
        'first_name',
        'last_name',
        'course_code',
        'role',
        'starts_at',
        'ends_at',
        'status',
        'source_updated_at'
    ];

    /**
     * Keys count records after the header. A record with the wrong number of fields is null.
     *
     * @return Generator<int, array<string, string>|null>
     *
     * @throws RuntimeException when the file cannot be read as a whole
     */
    public function records(string $path): Generator
    {
        $file = new CsvFile($path);
        $header = $file->next() ?? [];
        $columns = $this->columns($header);
        $line = 0;

        while (($cells = $file->next()) !== null) {
            $line++;

            yield $line => count($cells) === count($header)
                ? array_map(static fn(int $position): string => $cells[$position], $columns)
                : null;
        }
    }

    /**
     * @param list<string> $header
     *
     * @return array<string, int> the position of each column
     */
    private function columns(array $header): array
    {
        $names = array_map(mb_trim(...), $header);
        $missing = array_diff(self::COLUMNS, $names);

        if ($missing !== []) {
            throw new RuntimeException('Missing columns: ' . implode(', ', $missing));
        }

        $repeated = array_intersect(self::COLUMNS, array_diff_assoc($names, array_unique($names)));

        if ($repeated !== []) {
            throw new RuntimeException('Repeated columns: ' . implode(', ', $repeated));
        }

        return array_intersect_key(array_flip($names), array_flip(self::COLUMNS));
    }
}
