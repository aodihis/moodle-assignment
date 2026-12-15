<?php

declare(strict_types=1);

namespace App\Modules\Import;

/** Reads CSV records, skipping blank lines and refusing text it cannot split safely. */
final readonly class CsvFile
{
    private const int MAX_RECORD_BYTES = 1_048_576;
    private const string RECORD =
        '/^(?<field>[ \t]*+"(?:[^"]++|"")*+"[ \t]*+|(?![ \t]*+")[^,\n]*+)'
            . '(?:,(?&field))*+(?:\r?\n)?\z/';

    /** @var resource */
    private mixed $file;

    public function __construct(string $path)
    {
        $file = is_file($path) && is_readable($path) ? fopen($path, mode: 'rb') : false;

        if ($file === false) {
            throw new Refusal('invalid_file', "Cannot read the file: {$path}");
        }

        if (fread($file, length: 3) !== "\u{FEFF}") {
            rewind($file);
        }

        $this->file = $file;
    }

    /** @return list<string>|null null at the end of the file */
    public function next(): ?array
    {
        do {
            $cells = $this->record();
        } while (
            $cells !== null
            && count($cells) === 1
            && preg_match('/^\s*\z/u', $cells[0]) === 1
        );

        return $cells;
    }

    /** @return list<string>|null */
    private function record(): ?array
    {
        $start = (int) ftell($this->file);
        $cells = fgetcsv($this->file, escape: '');

        if ($cells === false) {
            return null;
        }

        $length = (int) ftell($this->file) - $start;

        if ($length > self::MAX_RECORD_BYTES) {
            throw new Refusal('invalid_file', 'Malformed CSV: a record is longer than 1 MB.');
        }

        $text = (string) stream_get_contents($this->file, $length, $start);

        if (preg_match(self::RECORD, $text) !== 1) {
            throw new Refusal(
                'invalid_file',
                'Malformed CSV: a quoted value is not closed properly.'
            );
        }

        return array_map(strval(...), $cells);
    }
}
