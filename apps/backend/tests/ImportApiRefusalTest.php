<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\Attributes\DataProvider;

/** What the API will not do, and how it says so. */
final class ImportApiRefusalTest extends ApiTestCase
{
    /** @return iterable<string, array{0: string, 1: string, 2: int, 3: string, 4?: array<string, string>}> */
    public static function refusals(): iterable
    {
        $id = self::UNKNOWN;

        yield 'no such address' => ['GET', '/api/nothing', 404, 'not_found'];
        yield 'not an id' => ['GET', '/api/imports/1/rows', 404, 'not_found'];
        yield 'rows of no import' => ['GET', "/api/imports/{$id}/rows", 404, 'not_found'];
        yield 'applying no import' => [
            'POST',
            "/api/imports/{$id}/apply",
            404,
            'not_found',
            ['revision' => '1']
        ];
        yield 'applying without a revision' => [
            'POST',
            "/api/imports/{$id}/apply",
            422,
            'validation_failed'
        ];
        yield 'rejects of no import' => ['GET', "/api/imports/{$id}/rejects.csv", 404, 'not_found'];
        yield 'wrong method' => ['GET', '/api/imports', 405, 'method_not_allowed'];
    }

    /** @param array<string, string> $query */
    #[DataProvider('refusals')]
    public function testRefuses(
        string $method,
        string $path,
        int $status,
        string $code,
        array $query = []
    ): void {
        $this->migrate();

        $this->assertError($status, $code, $this->send($method, $path, $query));
    }

    public function testRefusesABadQuery(): void
    {
        $this->migrate();

        $response = $this->send('GET', '/api/imports/' . self::UNKNOWN . '/rows', ['page' => '0']);

        $this->assertError(422, 'validation_failed', $response);
        self::assertStringContainsString('"\/page"', $response[2]);
    }

    public function testRefusesAnUploadThatIsNotAFileItCanImport(): void
    {
        $this->migrate();
        file_put_contents($this->path, data: "email\n");
        $tooLarge = ['file' => ['error' => UPLOAD_ERR_INI_SIZE]];

        $missing = $this->send('POST', '/api/imports');
        $large = $this->send('POST', '/api/imports', files: $tooLarge);
        $broken = $this->send('POST', '/api/imports', files: $this->file());

        $this->assertError(422, 'invalid_file', $missing);
        $this->assertError(413, 'file_too_large', $large);
        $this->assertError(422, 'invalid_file', $broken);
        self::assertStringContainsString('Missing columns', $broken[2]);
        self::assertSame(
            0,
            $this->connect(self::DATABASE)->fetchOne('SELECT count(*) FROM imports')
        );
    }

    public function testSaysWhenTheTablesAreMissing(): void
    {
        $this->write($this->row('ada@example.com'));

        $response = $this->send('POST', '/api/imports', files: $this->file());

        $this->assertError(503, 'tables_missing', $response);
    }

    public function testDoesNotShowWhatTheDatabaseSaidWhenItFails(): void
    {
        $path = '/api/imports/' . self::UNKNOWN . '/rows';

        $response = $this->send('GET', $path, database: 'sync_nowhere');

        $this->assertError(500, 'internal_error', $response);
        self::assertStringNotContainsString('sync_nowhere', $response[2]);
    }

    public function testReportsAFailedDownloadInsteadOfSendingPartOfIt(): void
    {
        $this->migrate();
        $id = $this->upload($this->row('bad-email'))->id;
        $this->connect(self::DATABASE)->executeStatement(
            'ALTER TABLE import_rows DROP COLUMN cells'
        );

        $response = $this->send('GET', "/api/imports/{$id}/rejects.csv");

        $this->assertError(500, 'internal_error', $response);
    }

    public function testDoesNotBlameTheCallerWhenTheUploadCannotBeSaved(): void
    {
        $this->migrate();
        $unsaved = ['file' => ['error' => UPLOAD_ERR_CANT_WRITE]];

        $response = $this->send('POST', '/api/imports', files: $unsaved);

        $this->assertError(500, 'internal_error', $response);
    }
}
