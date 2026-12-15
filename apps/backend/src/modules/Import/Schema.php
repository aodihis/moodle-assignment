<?php

declare(strict_types=1);

namespace App\Modules\Import;

use App\Contract\SchemaValidator;
use App\Contract\ValidationError;
use App\Contract\ValidationException;
use App\Helpers\AucklandTime;
use DateTimeInterface;
use RuntimeException;

/** The module's input: uploads, CSV records and the query of a preview's rows. */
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
     * @param array<array-key, mixed> $files as PHP fills `$_FILES`
     *
     * @return string where the uploaded file is
     *
     * @throws Refusal
     */
    public function upload(array $files): string
    {
        $error = $files['file']['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($error === UPLOAD_ERR_INI_SIZE) {
            throw new Refusal('file_too_large', 'The file is larger than the server allows.');
        }

        if (in_array($error, [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE], strict: true)) {
            throw new RuntimeException("The upload could not be saved, error {$error}.");
        }

        if ($error !== UPLOAD_ERR_OK) {
            throw new Refusal('invalid_file', 'Send one CSV file as the multipart field "file".');
        }

        return (string) $files['file']['tmp_name'];
    }

    /**
     * @param array<array-key, mixed> $query
     *
     * @return int the revision of the preview that was reviewed
     *
     * @throws ValidationException
     */
    public function applyQuery(array $query): int
    {
        $this->validator->assertValid('imports/apply.request', (object) $query);

        /** @var array{revision: string} $query */
        return (int) $query['revision'];
    }

    /**
     * @param array<array-key, mixed> $query
     *
     * @return array{array<string, string>, int} the filter and the page number
     *
     * @throws ValidationException
     */
    public function rowsQuery(array $query): array
    {
        $this->validator->assertValid('imports/rows.request', (object) $query);

        /** @var array<string, string> $query */
        $page = (int) ($query['page'] ?? 1);
        unset($query['page']);

        return [$query, $page];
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
