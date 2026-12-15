<?php

declare(strict_types=1);

namespace App\Tests;

use App\Contract\SchemaValidator;
use App\Contract\ValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use stdClass;

/** What the shared fixtures do not reach: throwing on invalid data and unknown schemas. */
final class SchemaValidatorTest extends TestCase
{
    public function testAssertValidThrowsTheErrors(): void
    {
        $validator = new SchemaValidator();

        try {
            $validator->assertValid('examples/create-example.request', new stdClass());
            self::fail('Expected a ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame(
                ['required', 'required'],
                array_map(static fn($error) => $error->keyword, $exception->errors)
            );
            self::assertEqualsCanonicalizing(
                ['/email', '/name'],
                array_map(static fn($error) => $error->path, $exception->errors)
            );
        }
    }

    public function testRejectsAnUnknownSchema(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SchemaValidator()->validate('examples/missing', new stdClass());
    }
}
