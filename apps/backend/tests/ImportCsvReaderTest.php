<?php

declare(strict_types=1);

namespace App\Tests;

use App\Modules\Import\CsvReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Which records a file holds, and which files fail as a whole. */
final class ImportCsvReaderTest extends TestCase
{
    private const string HEADER = 'email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at';

    private string $path;

    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), prefix: 'csv');
    }

    protected function tearDown(): void
    {
        unlink($this->path);
    }

    public function testMatchesColumnsByNameAndIgnoresExtraOnes(): void
    {
        $records = $this->records(
            "\u{FEFF}\n  \n\"notes\",\u{A0}source_updated_at ,status,ends_at,starts_at,"
            . "role,course_code,last_name,first_name,email\r\n"
            . "x,9,8,7,6,5,4,3,2,1\r\n"
        );

        self::assertEquals(
            [1 => array_combine(explode(',', self::HEADER), str_split('123456789'))],
            $records
        );
    }

    public function testCountsRecordsNotLinesAndSkipsBlankOnes(): void
    {
        $records = $this->records(
            self::HEADER
            . "\n\n\"a\nb\",2,3,4,5,6,7,8,9\n   \n,,,,,,,,\nshort,row\n"
            . "1,2,3,4,5,6,7,8,9,10\n\"C:\\\",2,3,4,5,6,7,8,\"say \"\"hi\"\"\""
        );

        self::assertSame([1, 2, 3, 4, 5], array_keys($records));
        self::assertSame("a\nb", $records[1]['email'] ?? null);
        self::assertSame('', $records[2]['email'] ?? null);
        self::assertNull($records[3]);
        self::assertNull($records[4]);
        self::assertSame('C:\\', $records[5]['email'] ?? null);
        self::assertSame('say "hi"', $records[5]['source_updated_at'] ?? null);
    }

    public function testKeepsALineOfNulBytesOrACutOffRecordAsMalformed(): void
    {
        self::assertSame(
            [1 => null, 2 => null],
            $this->records(self::HEADER . "\n\0\0\0\na@b.c,Ann,Lee,C1,stu")
        );
    }

    public function testAHeaderAloneHasNoRecords(): void
    {
        self::assertSame([], $this->records(self::HEADER));
    }

    /** @return iterable<string, array{string, string, 2?: string}> */
    public static function brokenFiles(): iterable
    {
        yield 'empty' => ['', 'Missing columns: email, first_name'];
        yield 'a column short' => [
            str_replace(',status', replace: '', subject: self::HEADER),
            'Missing columns: status'
        ];
        yield 'a column twice' => [self::HEADER . ',email', 'Repeated columns: email'];
        yield 'semicolons' => [
            str_replace(',', replace: ';', subject: self::HEADER) . "\na@b.c;1;2;3;4;5;6;7;8\n",
            'Only commas separate columns'
        ];
        yield 'a semicolon in one of several columns' => [
            str_replace(',status', replace: ',notes;misc', subject: self::HEADER),
            'Missing columns: status',
            'semicolons'
        ];
        yield 'a pdf' => [
            "%PDF-1.7\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF",
            'Missing columns'
        ];
        yield 'a zip, such as an xlsx' => [
            "PK\x03\x04\x14\0\x06\0\x08\0\0\0!\0\xFF\xFE\n\0\0\0",
            'Missing columns'
        ];
        yield 'unclosed quote' => [
            self::HEADER . "\n\"a,2,3,4,5,6,7,8,9\n1,2,3,4,5,6,7,8,9\n",
            'not closed properly'
        ];
        yield 'unclosed quote in the last field' => [
            self::HEADER . "\n1,2,3,4,5,6,7,8,\"9",
            'not closed properly'
        ];
        yield 'a stray quote closed by a later row' => [
            self::HEADER . "\n1,\"Ann,3,4,5,6,7,8,9\n1,2,3,4,5,6,7,8,9\n1,\"Cat\",3,4,5,6,7,8,9\n",
            'not closed properly'
        ];
        yield 'a huge value' => [
            self::HEADER . "\n\"" . str_repeat("a\n", times: 600_000),
            'longer than 1 MB'
        ];
    }

    #[DataProvider('brokenFiles')]
    public function testFailsAFileItCannotTrust(
        string $csv,
        string $message,
        string $notSaid = "\0"
    ): void {
        try {
            $this->records($csv);
            self::fail('The file should be refused.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString($message, $e->getMessage());
            self::assertStringNotContainsString($notSaid, $e->getMessage());
        }
    }

    public function testFailsAFileThatIsNotThere(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot read the file');

        iterator_to_array(new CsvReader()->records($this->path . '.none'));
    }

    /** @return array<int, array<string, string>|null> */
    private function records(string $csv): array
    {
        file_put_contents($this->path, $csv);

        return array_map(
            static fn(array $read): ?array => $read[1],
            iterator_to_array(new CsvReader()->records($this->path))
        );
    }
}
