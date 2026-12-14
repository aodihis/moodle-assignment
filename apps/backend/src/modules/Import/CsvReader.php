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
        $file = is_file($path) && is_readable($path) ? fopen($path, mode: 'rb') : false;

        if ($file === false) {
            throw new RuntimeException("Cannot read the file: {$path}");
        }

        try {
            if (fread($file, length: 3) !== "\u{FEFF}") {
                rewind($file);
            }

            $header = $this->read($file) ?? [];
            $columns = $this->columns($header);
            $line = 0;

            while (($cells = $this->read($file)) !== null) {
                if (count($cells) === 1 && mb_trim($cells[0]) === '') {
                    continue;
                }

                $line++;

                yield $line => count($cells) === count($header)
                    ? array_map(static fn(int $position): string => $cells[$position], $columns)
                    : null;
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * @param resource $file
     *
     * @return list<string>|null null at the end of the file
     */
    private function read($file): ?array
    {
        $start = (int) ftell($file);
        $cells = fgetcsv($file, escape: '');

        if ($cells === false) {
            return null;
        }

        if (feof($file) && !$this->closesQuotes($file, $start)) {
            throw new RuntimeException('Malformed CSV: the file ends inside a quoted value.');
        }

        return array_map(strval(...), $cells);
    }

    /**
     * A closed last record leaves a line appended after it as a record of its own.
     *
     * @param resource $file
     */
    private function closesQuotes($file, int $start): bool
    {
        fseek($file, $start);

        $copy = fopen('php://temp', mode: 'w+b');
        assert($copy !== false, description: 'php://temp always opens');
        stream_copy_to_stream($file, $copy);
        fwrite($copy, data: "\n\x01");
        rewind($copy);

        $last = [];

        while (($cells = fgetcsv($copy, escape: '')) !== false) {
            $last = $cells;
        }

        fclose($copy);

        return $last === ["\x01"];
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
