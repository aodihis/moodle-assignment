<?php

declare(strict_types=1);

namespace App\Tests;

use App\Contract\SchemaValidator;
use App\Contract\ValidationError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The TypeScript validator runs the same fixtures, so both must report identical errors. */
final class ContractFixturesTest extends TestCase
{
    /** @return iterable<string, array{object}> */
    public static function fixtures(): iterable
    {
        $files = glob(__DIR__ . '/../../../packages/api-contract/fixtures/*.json');

        self::assertNotFalse($files);

        foreach ($files as $file) {
            $json = (string) file_get_contents($file);

            foreach (json_decode($json, associative: false, flags: JSON_THROW_ON_ERROR) as $case) {
                yield $case->name => [$case];
            }
        }
    }

    #[DataProvider('fixtures')]
    public function testFixture(object $case): void
    {
        $errors = new SchemaValidator()->validate($case->schema, $case->data);

        self::assertSame(
            array_map(static fn(object $error): array => (array) $error, $case->errors),
            array_map(static fn(ValidationError $error): array => (array) $error, $errors),
        );
    }
}
