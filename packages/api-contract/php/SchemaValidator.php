<?php

declare(strict_types=1);

namespace App\Contract;

use InvalidArgumentException;
use Opis\JsonSchema\Errors\ValidationError as OpisError;
use Opis\JsonSchema\Validator;

final class SchemaValidator
{
    private const string ID_PREFIX = 'https://contracts.local/';
    private const string SCHEMA_DIR = __DIR__ . '/../schemas';

    private readonly Validator $validator;

    /** @var array<string, string> */
    private readonly array $messages;

    /** @var array<string, bool> */
    private array $known = [];

    public function __construct()
    {
        $this->validator = new Validator();
        $this->validator->setMaxErrors(100);
        $this->validator->setStopAtFirstError(false);
        $this->validator->resolver()?->registerPrefix(self::ID_PREFIX, self::SCHEMA_DIR);

        /** @var array<string, string> $messages */
        $messages = json_decode(
            (string) file_get_contents(__DIR__ . '/../messages.json'),
            associative: true,
            flags: JSON_THROW_ON_ERROR
        );

        $this->messages = $messages;
    }

    /**
     * @param string $name schema path without extension, e.g. "examples/example"
     * @param mixed  $data decoded JSON, with objects as stdClass
     *
     * @return list<ValidationError>
     */
    public function validate(string $name, mixed $data): array
    {
        $this->known[$name] ??= is_file(self::SCHEMA_DIR . "/{$name}.schema.json");

        if (!$this->known[$name]) {
            throw new InvalidArgumentException("Unknown schema \"{$name}\"");
        }

        $error = $this->validator
            ->validate($data, self::ID_PREFIX . "{$name}.schema.json")
            ->error();

        if ($error === null) {
            return [];
        }

        $errors = $this->normalize($error);
        usort($errors, static function (ValidationError $a, ValidationError $b): int {
            $byPath = strcmp($a->path, $b->path);

            return $byPath !== 0 ? $byPath : strcmp($a->keyword, $b->keyword);
        });

        return $errors;
    }

    /**
     * Throws when the data does not match the schema.
     *
     * @throws ValidationException
     */
    public function assertValid(string $name, mixed $data): void
    {
        $errors = $this->validate($name, $data);

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    /**
     * Opis reports "required" and "additionalProperties" on the parent, so this reports one error per
     * field, as Ajv does. Keywords such as "properties" and "$ref" only wrap the real errors.
     *
     * @return list<ValidationError>
     */
    private function normalize(OpisError $error): array
    {
        $keyword = $error->keyword();
        $args = $error->args();

        if ($keyword === 'required' || $keyword === 'additionalProperties') {
            $fields = $args[$keyword === 'required' ? 'missing' : 'properties'];

            return array_values(array_map(
                fn(string $field): ValidationError => $this->error(
                    [...$error->data()->fullPath(), $field],
                    $keyword,
                    []
                ),
                array_map(strval(...), $fields)
            ));
        }

        if ($error->subErrors() !== []) {
            return array_merge(...array_map(
                $this->normalize(...),
                array_values($error->subErrors())
            ));
        }

        return [$this->error($error->data()->fullPath(), $keyword, [
            'type' => implode(',', (array) ($args['expected'] ?? [])),
            'format' => $args['format'] ?? '',
            'limit' => $args['min'] ?? $args['max'] ?? ''
        ])];
    }

    /**
     * @param array<int|string>    $path
     * @param array<string, mixed> $params
     */
    private function error(array $path, string $keyword, array $params): ValidationError
    {
        $pointer = implode('', array_map(
            static fn(int|string $segment): string => '/'
            . str_replace(['~', '/'], ['~0', '~1'], (string) $segment),
            $path
        ));

        $message = $this->messages[$keyword] ?? $this->messages['default'];

        foreach ($params as $key => $value) {
            $message = str_replace("{{$key}}", is_scalar($value) ? (string) $value : '', $message);
        }

        return new ValidationError($pointer, $keyword, $message);
    }
}
