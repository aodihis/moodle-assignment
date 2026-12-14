<?php

declare(strict_types=1);

namespace App\Tests;

use App\Db\ImportRepository;
use App\Db\Migrations;
use App\Modules\Import\Service;

/** What a dry run says about each row. */
final class ImportDryRunTest extends ImportTestCase
{
    public function testJudgesRowsWithinTheFileOnADatabaseWithoutTables(): void
    {
        $rows = $this->dryRun(
            $this->row('new@example.com'),
            $this->row('new@example.com'),
            $this->row('new@example.com', updated: '2026-02-01'),
            $this->row('new@example.com', updated: '2025-12-31'),
            $this->row('two@example.com', role: 'student'),
            $this->row('two@example.com', role: 'student'),
            $this->row('two@example.com', role: 'teacher'),
            $this->row('bad-email'),
            $this->row('bad-email')
        );

        self::assertSame(
            [
                'create ok',
                'skip duplicate_in_file',
                'skip duplicate_in_file',
                'skip stale_source',
                'conflict role_conflict_in_file',
                'conflict role_conflict_in_file',
                'conflict role_conflict_in_file',
                'skip invalid_email',
                'skip invalid_email'
            ],
            $rows
        );
        self::assertFalse(
            $this->connect(self::DATABASE)->createSchemaManager()->tablesExist(['people'])
        );
    }

    public function testComparesEachRowWithTheStoredEnrolment(): void
    {
        $this->store('ada@example.com', 'MATH', 'PHYS', 'CHEM', 'BIO');

        $rows = $this->dryRun(
            $this->row('ada@example.com', 'MATH'),
            $this->row('ada@example.com', 'PHYS', role: 'teacher'),
            $this->row('ada@example.com', 'CHEM', updated: '2026-02-01'),
            $this->row('ada@example.com', 'BIO', updated: '2025-12-31'),
            $this->row('ada@example.com', 'ART')
        );

        self::assertSame(
            ['unchanged ok', 'update ok', 'update ok', 'skip stale_source', 'create ok'],
            $rows
        );
    }

    public function testMarksOnlyTheRowThatRenamesAPersonAsAnUpdate(): void
    {
        $this->store('ada@example.com', 'MATH', 'PHYS', 'CHEM');

        $rows = $this->dryRun(
            $this->row('ada@example.com', 'MATH', last: 'King'),
            $this->row('ada@example.com', 'PHYS', last: 'Byron'),
            $this->row('ada@example.com', 'CHEM', updated: '2025-12-31', last: 'Other')
        );

        self::assertSame(['update ok', 'unchanged ok', 'skip stale_source'], $rows);
    }

    public function testKeepsNamesStoredFromANewerRow(): void
    {
        $this->store('ada@example.com', 'MATH');
        $this->connect(self::DATABASE)->executeStatement(
            "UPDATE people SET source_updated_at = '2026-06-01T00:00:00Z'"
        );

        $rows = $this->dryRun($this->row('ada@example.com', 'MATH', last: 'King'));

        self::assertSame(['unchanged ok'], $rows);
    }

    public function testStagesMoreRowsThanOneBatchAndStoresNothing(): void
    {
        $database = $this->connect(self::DATABASE);
        Migrations::migrate($database);

        $lines = array_map(
            fn(int $number): string => $this->row("p{$number}@example.com"),
            range(1, end: 1001)
        );

        $first = $this->dryRun(...$lines);
        $second = $this->dryRun(...$lines);

        self::assertSame(array_fill(0, count: 1001, value: 'create ok'), $first);
        self::assertSame($first, $second);
        self::assertSame(0, (int) $database->fetchOne('SELECT count(*) FROM enrolments'));
    }

    public function testWaitsForAnImportThatIsCreatingTheTables(): void
    {
        $this->write($this->row('ada@example.com'));

        [$code, , $errors] = $this->syncWhileTablesAreCreated(
            'import',
            '--file',
            $this->path,
            '--dry-run'
        );

        self::assertSame(0, $code, $errors);
    }

    /** Stores a student enrolled, as of 2026-01-01, on each of the courses. */
    private function store(string $email, string ...$courses): void
    {
        $database = $this->connect(self::DATABASE);
        Migrations::migrate($database);
        $database->executeStatement("INSERT INTO people VALUES (?, 'Ada', 'Lovelace', '2025-12-31T11:00:00Z')", [
            $email
        ]);

        foreach ($courses as $course) {
            $database->executeStatement(
                "INSERT INTO enrolments VALUES (?, ?, 'student', '2025-12-31T11:00:00Z',
                    '2026-11-30T11:00:00Z', 'active', '2025-12-31T11:00:00Z')",
                [$email, $course]
            );
        }
    }

    /** @return list<string> the action and reason of each row */
    private function dryRun(string ...$rows): array
    {
        $this->write(...$rows);
        $service = new Service(new ImportRepository($this->connect(self::DATABASE)));

        return $this->outcomes($service->dryRun($this->path));
    }
}
