<?php

declare(strict_types=1);

namespace App\Tests;

use App\Helpers\CommandLine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Which arguments `bin/sync` accepts. */
final class CommandLineTest extends TestCase
{
    /** @return iterable<string, array{string, array{file: string|null, format: string, dryRun: bool}|null}> */
    public static function commandLines(): iterable
    {
        yield 'schema' => [
            'create-schema',
            ['file' => null, 'format' => 'text', 'dryRun' => false]
        ];
        yield 'text by default' => [
            'import --file a.csv --dry-run',
            ['file' => 'a.csv', 'format' => 'text', 'dryRun' => true]
        ];
        yield 'any order' => [
            'import --format=json --dry-run --file a.csv',
            ['file' => 'a.csv', 'format' => 'json', 'dryRun' => true]
        ];
        yield 'apply without a dry run' => [
            'import --file a.csv',
            ['file' => 'a.csv', 'format' => 'text', 'dryRun' => false]
        ];
        yield 'nothing' => ['', null];
        yield 'an unknown command' => ['nonsense', null];
        yield 'no file' => ['import --dry-run', null];
        yield 'no path' => ['import --dry-run --file', null];
        yield 'an option as the path' => ['import --file --format=json --dry-run', null];
        yield 'an unknown format' => ['import --file a.csv --dry-run --format=xml', null];
        yield 'an option for create-schema' => ['create-schema --dry-run', null];
    }

    /** @param array{file: string|null, format: string, dryRun: bool}|null $expected */
    #[DataProvider('commandLines')]
    public function testReadsTheArguments(string $line, ?array $expected): void
    {
        self::assertSame($expected, CommandLine::parse($line === '' ? [] : explode(' ', $line)));
    }
}
