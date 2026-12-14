<?php

declare(strict_types=1);

namespace App\Tests;

use App\Modules\Import\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** How one CSV record is normalised, converted to UTC or rejected. */
final class ImportSchemaTest extends TestCase
{
    private const array RECORD = [
        'email' => 'ada@example.com',
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'course_code' => 'MATH101',
        'role' => 'student',
        'starts_at' => '2026-02-01T09:00',
        'ends_at' => '2026-06-30T17:00:00',
        'status' => 'active',
        'source_updated_at' => '2026-01-15T10:30:00'
    ];

    public function testNormalisesEveryField(): void
    {
        $row = $this->row([
            'email' => "\u{A0}Ada@Example.COM ",
            'first_name' => "\u{3000}ADA",
            'course_code' => ' math101 ',
            'role' => 'Student',
            'status' => 'ACTIVE'
        ]);

        self::assertSame(
            [
                'email' => 'ada@example.com',
                'first_name' => 'Ada',
                'last_name' => 'Lovelace',
                'course_code' => 'MATH101',
                'role' => 'student',
                'starts_at' => '2026-01-31T20:00:00+00:00',
                'ends_at' => '2026-06-30T05:00:00+00:00',
                'status' => 'active',
                'source_updated_at' => '2026-01-14T21:30:00+00:00'
            ],
            $row
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function names(): iterable
    {
        yield 'upper with an apostrophe' => ["O'BRIEN", "O'Brien"];
        yield 'lower with a hyphen' => ['smith-jones', 'Smith-Jones'];
        yield 'several words' => ['MARY JANE', 'Mary Jane'];
        yield 'accented' => ['ÉMILIE', 'Émilie'];
        yield 'mixed case is kept' => ['McDonald', 'McDonald'];
        yield 'mixed case particle is kept' => ['van der Berg', 'van der Berg'];
    }

    #[DataProvider('names')]
    public function testRecasesOnlyNamesInOneCase(string $given, string $expected): void
    {
        $row = $this->row(['last_name' => $given]);

        self::assertIsArray($row);
        self::assertSame($expected, $row['last_name']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function times(): iterable
    {
        yield 'daylight time' => ['2026-01-15T12:00', '2026-01-14T23:00:00+00:00'];
        yield 'standard time' => ['2026-07-15T12:00', '2026-07-15T00:00:00+00:00'];
        yield 'repeated hour, the earlier' => ['2026-04-05T02:30', '2026-04-04T13:30:00+00:00'];
        yield 'after the repeated hour' => ['2026-04-05T03:00', '2026-04-04T15:00:00+00:00'];
        yield 'before the skipped hour' => ['2026-09-27T01:59:59', '2026-09-26T13:59:59+00:00'];
        yield 'after the skipped hour' => ['2026-09-27T03:00', '2026-09-26T14:00:00+00:00'];
        yield 'leap day' => ['2028-02-29T00:00', '2028-02-28T11:00:00+00:00'];
    }

    #[DataProvider('times')]
    public function testConvertsAucklandTimeToUtc(string $local, string $utc): void
    {
        $row = $this->row(['source_updated_at' => $local]);

        self::assertIsArray($row);
        self::assertSame($utc, $row['source_updated_at']);
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function rejections(): iterable
    {
        yield 'only spaces' => ['missing_field', ['first_name' => "\u{A0} "]];
        yield 'unknown role' => ['missing_field', ['role' => 'admin']];
        yield 'unknown status' => ['missing_field', ['status' => 'left']];
        yield 'not UTF-8' => ['missing_field', ['last_name' => "Ren\xE9"]];
        yield 'NUL byte' => ['missing_field', ['last_name' => "Ad\0a"]];
        yield 'empty email' => ['missing_field', ['email' => '']];
        yield 'empty date' => ['missing_field', ['ends_at' => '']];
        yield 'email without a domain' => ['invalid_email', ['email' => 'ada@']];
        yield 'email too long' => [
            'invalid_email',
            ['email' => str_repeat('a', times: 250) . '@b.co']
        ];
        yield 'date only' => ['bad_date', ['starts_at' => '2026-02-01']];
        yield 'offset' => ['bad_date', ['starts_at' => '2026-02-01T09:00+13:00']];
        yield 'no such day' => ['bad_date', ['starts_at' => '2026-02-30T09:00']];
        yield 'month 13' => ['bad_date', ['starts_at' => '2026-13-01T09:00']];
        yield 'day 32' => ['bad_date', ['starts_at' => '2026-02-32T09:00']];
        yield 'hour 25' => ['bad_date', ['starts_at' => '2026-02-01T25:00']];
        yield 'minute 60' => ['bad_date', ['starts_at' => '2026-02-01T09:60']];
        yield 'course code too long' => [
            'missing_field',
            ['course_code' => str_repeat('A', times: 101)]
        ];
        yield 'hour 24' => ['bad_date', ['starts_at' => '2026-02-01T24:00']];
        yield 'skipped hour' => ['bad_date', ['starts_at' => '2026-09-27T02:30']];
        yield 'year zero' => ['bad_date', ['starts_at' => '0000-01-01T00:00']];
        yield 'ends early' => ['ends_before_start', ['ends_at' => '2026-02-01T08:59']];
        yield 'missing beats email' => ['missing_field', ['email' => 'x', 'role' => '']];
        yield 'email beats date' => ['invalid_email', ['email' => 'x', 'ends_at' => 'soon']];
        yield 'date beats order' => [
            'bad_date',
            ['ends_at' => '2025-01-01T00:00', 'source_updated_at' => 'soon']
        ];
    }

    /** @param array<string, string> $changes */
    #[DataProvider('rejections')]
    public function testRejectsWithTheFirstFailedCheck(string $reason, array $changes): void
    {
        self::assertSame($reason, $this->row($changes));
    }

    public function testRejectsAMalformedRecord(): void
    {
        self::assertSame('missing_field', new Schema()->row(null));
    }

    public function testAllowsAnEndEqualToTheStart(): void
    {
        self::assertIsArray($this->row(['ends_at' => '2026-02-01T09:00:00']));
    }

    /**
     * @param array<string, string> $changes
     *
     * @return array<string, string>|string
     */
    private function row(array $changes): array|string
    {
        return new Schema()->row([...self::RECORD, ...$changes]);
    }
}
