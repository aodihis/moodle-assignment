<?php

declare(strict_types=1);

namespace App\Tests;

/** A database and a CSV file of the test's own. */
abstract class ImportTestCase extends DatabaseTestCase
{
    protected const string DATABASE = 'sync_import_test';
    private const string HEADER = 'email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at';

    protected string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = (string) tempnam(sys_get_temp_dir(), prefix: 'csv');
    }

    protected function tearDown(): void
    {
        unlink($this->path);
        parent::tearDown();
    }

    protected function row(
        string $email,
        string $course = 'MATH',
        string $role = 'student',
        string $updated = '2026-01-01',
        string $last = 'Lovelace'
    ): string {
        return (
            "{$email},Ada,{$last},{$course},{$role},"
            . "2026-01-01T00:00,2026-12-01T00:00,active,{$updated}T00:00"
        );
    }

    /**
     * @param iterable<array{line: int, action: string, reason: string}> $rows
     *
     * @return list<string> the action and reason of each row
     */
    protected function outcomes(iterable $rows): array
    {
        $outcomes = [];

        foreach ($rows as ['action' => $action, 'reason' => $reason]) {
            $outcomes[] = "{$action} {$reason}";
        }

        return $outcomes;
    }

    protected function write(string ...$rows): void
    {
        file_put_contents($this->path, implode("\n", [self::HEADER, ...$rows]));
    }
}
