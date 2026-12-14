<?php

declare(strict_types=1);

namespace App\Modules\Import;

use App\Contract\SchemaValidator;
use App\Contract\ValidationError;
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
        $reason = $this->reason($this->validator->validate('imports/row', (object) $fields));

        if ($reason !== null) {
            return $reason;
        }

        $startsAt = $this->normaliser->utc($fields['starts_at']);
        $endsAt = $this->normaliser->utc($fields['ends_at']);
        $sourceUpdatedAt = $this->normaliser->utc($fields['source_updated_at']);

        if ($startsAt === null || $endsAt === null || $sourceUpdatedAt === null) {
            return 'bad_date';
        }

        if ($endsAt < $startsAt) {
            return 'ends_before_start';
        }

        $times = [
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'source_updated_at' => $sourceUpdatedAt
        ];

        foreach ($times as $name => $time) {
            $fields[$name] = $time->format(DateTimeInterface::ATOM);
        }

        return $fields;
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

    /** @param list<ValidationError> $errors */
    private function reason(array $errors): ?string
    {
        if ($errors === []) {
            return null;
        }

        $paths = [];

        foreach ($errors as $error) {
            if ($error->keyword !== 'format' && $error->keyword !== 'pattern') {
                if ($error->keyword !== 'maxLength') {
                    return 'missing_field';
                }
            }

            $paths[] = $error->path;
        }

        return in_array('/email', $paths, strict: true) ? 'invalid_email' : 'bad_date';
    }
}
