<?php

declare(strict_types=1);

namespace App\Tests;

use App\Modules\Import\Report;

/** How `bin/sync import` reports, and how it exits. */
final class ImportCommandTest extends ImportTestCase
{
    public function testPrintsTheJsonTheBriefAsksFor(): void
    {
        $this->write($this->row('ada@example.com'), $this->row('bad-email'));

        [$code, $output] = $this->sync(
            'import',
            '--file',
            $this->path,
            '--dry-run',
            '--format=json'
        );

        self::assertSame(0, $code);
        self::assertSame(
            '{"rows":[{"line":1,"action":"create","reason":"ok"},'
            . '{"line":2,"action":"skip","reason":"invalid_email"}]}'
            . "\n",
            $output
        );
    }

    public function testReportsAsTextByDefault(): void
    {
        $this->write($this->row('ada@example.com'));

        [, $output] = $this->sync('import', '--file', $this->path, '--dry-run');

        self::assertStringContainsString('Rows: 1. Dry run', $output);
    }

    public function testWritesBothFormatsInProcess(): void
    {
        $out = fopen('php://memory', mode: 'w+b');
        self::assertIsResource($out);

        $rows = [
            ['line' => 1, 'action' => 'conflict', 'reason' => 'role_conflict_in_file'],
            ['line' => 2, 'action' => 'create', 'reason' => 'ok'],
            ['line' => 3, 'action' => 'skip', 'reason' => 'invalid_email']
        ];

        new Report()->json([], $out);
        new Report()->json($rows, $out);
        new Report()->text($rows, $out, 'Dry run, nothing was changed.');
        new Report()->text([], $out, 'Import applied.');

        rewind($out);
        self::assertSame(
            '{"rows":[]}'
            . "\n"
            . '{"rows":[{"line":1,"action":"conflict","reason":"role_conflict_in_file"},'
            . '{"line":2,"action":"create","reason":"ok"},'
            . '{"line":3,"action":"skip","reason":"invalid_email"}]}'
            . "\n"
            . "Line 1: conflict role_conflict_in_file\nLine 3: skip invalid_email\n"
            . "conflict role_conflict_in_file: 1\ncreate ok: 1\nskip invalid_email: 1\n"
            . "Rows: 3. Dry run, nothing was changed.\n"
            . "Rows: 0. Import applied.\n",
            stream_get_contents($out)
        );
    }

    public function testSaysThatAnImportWasApplied(): void
    {
        $this->sync('create-schema');
        $this->write($this->row('ada@example.com'));

        [$code, $output] = $this->sync('import', '--file', $this->path);

        self::assertSame(0, $code);
        self::assertSame("create ok: 1\nRows: 1. Import applied.\n", $output);
    }

    public function testExitsWithOneAndNoReportWhenTheFileCannotBeRead(): void
    {
        [$code, $output, $errors] = $this->sync(
            'import',
            '--file',
            $this->path . '.none',
            '--dry-run',
            '--format=json'
        );

        self::assertSame(1, $code);
        self::assertSame('', $output);
        self::assertStringContainsString('Cannot read the file', $errors);
    }

    public function testFailsAndCreatesNothingWhenTheDatabaseHasNoTables(): void
    {
        $this->write($this->row('ada@example.com'));

        [$code, $output, $errors] = $this->sync('import', '--file', $this->path);

        self::assertSame(1, $code);
        self::assertSame('', $output);
        self::assertSame(
            "The database tables are missing or out of date. Run: php bin/sync create-schema\n",
            $errors
        );
        self::assertFalse(
            $this->connect(self::DATABASE)->createSchemaManager()->tablesExist(['people'])
        );
    }

    public function testExitsWithOneAndNamesADatabaseError(): void
    {
        $this->connect((string) getenv('DB_NAME'))->executeStatement(
            'DROP DATABASE ' . self::DATABASE . ' WITH (FORCE)'
        );
        $this->write($this->row('ada@example.com'));

        [$code, $output, $errors] = $this->sync('import', '--file', $this->path);

        self::assertSame(1, $code);
        self::assertSame('', $output);
        self::assertStringStartsWith('Database error: ', $errors);
    }

    public function testExitsWithTwoOnBadArguments(): void
    {
        [$code, , $errors] = $this->sync('import');

        self::assertSame(2, $code);
        self::assertStringContainsString('Usage:', $errors);
    }

    public function testReadsWideColumnsItDoesNotStoreWithinTheMemoryLimit(): void
    {
        $this->writeWide();

        [$code, $output, $errors] = $this->sync('import', '--file', $this->path, '--dry-run');

        self::assertSame(0, $code, $errors . substr($output, offset: -500));
        self::assertStringContainsString('Rows: 1200.', $output);
    }
}
