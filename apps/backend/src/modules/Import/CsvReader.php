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
     * Keys count records after the header. Each is its cells as read, then its values by column, which
     * are null when it has the wrong number of fields.
     *
     * @return Generator<int, array{list<string>, array<string, string>|null}, mixed, list<string>> the
     *                                                                        header is returned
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

            yield $line => [
                $cells,
                count($cells) === count($header)
                    ? array_map(static fn(int $position): string => $cells[$position], $columns)
                    : null
            ];
        }

        return $header;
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
            $hint = count($names) === 1 && str_contains($names[0], ';')
                ? '. Only commas separate columns; this file uses semicolons.'
                : '';

            throw new Refusal(
                'invalid_file',
                'Missing columns: ' . implode(', ', $missing) . $hint
            );
        }

        $repeated = array_intersect(self::COLUMNS, array_diff_assoc($names, array_unique($names)));

        if ($repeated !== []) {
            throw new Refusal('invalid_file', 'Repeated columns: ' . implode(', ', $repeated));
        }

        return array_intersect_key(array_flip($names), array_flip(self::COLUMNS));
    }
}
