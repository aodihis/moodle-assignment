<?php

declare(strict_types=1);

namespace App\Modules\Import;

use App\Contract\SchemaValidator;
use App\Contract\ValidationError;
use App\Helpers\AucklandTime;
use DateTimeInterface;

/** Checks a CSV record and builds its row, or names why it is rejected. */
final readonly class Schema
{
    private SchemaValidator $validator;

    private Normaliser $normaliser;

    public function __construct()
    {
        $this->validator = new SchemaValidator();
        $this->normaliser = new Normaliser();
    }

    /**
     * @param array<string, string>|null $record null when the record is malformed
     *
     * @return array<string, string>|string the row with UTC times, or the first failed reason code
     */
    public function row(?array $record): array|string
    {
        if ($record === null || !$this->isText($record)) {
            return 'missing_field';
        }

        $fields = $this->normaliser->fields($record);
        $errors = $this->validator->validate('imports/row', (object) $fields);

        if ($errors !== []) {
            return $this->reason($fields, $errors);
        }

        foreach (['starts_at', 'ends_at', 'source_updated_at'] as $name) {
            $time = AucklandTime::toUtc($fields[$name]);

            if ($time === null) {
                return 'bad_date';
            }

            $fields[$name] = $time->format(DateTimeInterface::ATOM);
        }

        return $fields['ends_at'] < $fields['starts_at'] ? 'ends_before_start' : $fields;
    }

    /**
     * PostgreSQL text holds neither invalid UTF-8 nor NUL.
     *
     * @param array<string, string> $record
     */
    private function isText(array $record): bool
    {
        $all = implode(',', $record);

        return mb_check_encoding($all, encoding: 'UTF-8') && !str_contains($all, "\0");
    }

    /**
     * @param array<string, string>    $fields
     * @param list<ValidationError> $errors
     */
    private function reason(array $fields, array $errors): string
    {
        $paths = array_column($errors, column_key: 'path');
        $values = ['/email', '/starts_at', '/ends_at', '/source_updated_at'];

        if (in_array('', $fields, strict: true) || array_diff($paths, $values) !== []) {
            return 'missing_field';
        }

        return in_array('/email', $paths, strict: true) ? 'invalid_email' : 'bad_date';
    }
}
