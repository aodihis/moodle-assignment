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
        $rows = [['line' => 1, 'action' => 'conflict', 'reason' => 'role_conflict_in_file']];

        new Report()->json([], $out);
        new Report()->json($rows, $out);
        new Report()->text($rows, $out, 'Dry run, nothing was changed.');
        new Report()->text([], $out, 'Import applied.');

        rewind($out);
        self::assertSame(
            '{"rows":[]}'
            . "\n"
            . '{"rows":[{"line":1,"action":"conflict","reason":"role_conflict_in_file"}]}'
            . "\n"
            . "Line 1: conflict role_conflict_in_file\nconflict role_conflict_in_file: 1\n"
            . "Rows: 1. Dry run, nothing was changed.\n"
            . "Rows: 0. Import applied.\n",
            stream_get_contents($out)
        );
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
        self::assertSame("The database has no tables. Run: php bin/sync create-schema\n", $errors);
        self::assertFalse(
            $this->connect(self::DATABASE)->createSchemaManager()->tablesExist(['people'])
        );
    }

    public function testExitsWithTwoOnBadArguments(): void
    {
        [$code, , $errors] = $this->sync('import');

        self::assertSame(2, $code);
        self::assertStringContainsString('Usage:', $errors);
    }
}
