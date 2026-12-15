<?php

declare(strict_types=1);

namespace App\Tests;

use App\Db\ImportRepository;
use App\Db\PreviewRepository;
use App\Db\Migrations;
use Doctrine\DBAL\Exception\DriverException;

/** What applying a file stores. */
final class ImportApplyTest extends ImportTestCase
{
    public function testStoresTheValidRowsAndLeavesOutTheRest(): void
    {
        $done = $this->apply(
            $this->row('ada@example.com'),
            $this->row('two@example.com', role: 'student'),
            $this->row('two@example.com', role: 'teacher'),
            $this->row('bad-email')
        );

        self::assertSame(
            [
                'create ok',
                'conflict role_conflict_in_file',
                'conflict role_conflict_in_file',
                'skip invalid_email'
            ],
            $done
        );
        self::assertSame(['ada@example.com Lovelace'], $this->people());
        self::assertSame(['ada@example.com MATH student 2025-12-31 11:00'], $this->enrolments());
    }

    public function testChangesNothingWhenTheSameFileIsImportedAgain(): void
    {
        $rows = [
            $this->row('ada@example.com', 'MATH'),
            $this->row('ada@example.com', 'PHYS', updated: '2026-02-01', last: 'King'),
            $this->row('ada@example.com', 'PHYS')
        ];

        $this->apply(...$rows);
        self::assertSame(['ada@example.com King'], $this->people());
        $stored = $this->versions();
        $again = $this->apply(...$rows);

        self::assertSame(['unchanged ok', 'unchanged ok', 'skip stale_source'], $again);
        self::assertSame($stored, $this->versions());
    }

    public function testNeverReplacesNewerDataWithOlder(): void
    {
        $this->apply($this->row('ada@example.com', updated: '2026-02-01', last: 'King'));

        $done = $this->apply(
            $this->row('ada@example.com', 'MATH', role: 'teacher'),
            $this->row('ada@example.com', 'PHYS')
        );

        self::assertSame(['skip stale_source', 'create ok'], $done);
        self::assertSame(['ada@example.com King'], $this->people());
        self::assertSame(
            [
                'ada@example.com MATH student 2026-01-31 11:00',
                'ada@example.com PHYS student 2025-12-31 11:00'
            ],
            $this->enrolments()
        );
    }

    public function testUpdatesAnEnrolmentAndRemembersHowRecentTheNamesAre(): void
    {
        $this->apply($this->row('ada@example.com'));

        $done = $this->apply($this->row('ada@example.com', role: 'teacher', updated: '2026-03-01'));
        $this->apply($this->row('ada@example.com', 'PHYS', updated: '2026-02-01', last: 'King'));

        self::assertSame(['update ok'], $done);
        self::assertSame(['ada@example.com Lovelace'], $this->people());
        self::assertSame('ada@example.com MATH teacher 2026-02-28 11:00', $this->enrolments()[0]);
    }

    public function testRunsImportsStartedAtOnceOneAfterTheOther(): void
    {
        $older = $this->path . '.older';
        $this->write($this->row('ada@example.com'));
        rename($this->path, $older);
        $this->write($this->row('ada@example.com', updated: '2026-02-01', last: 'King'));
        Migrations::migrate($this->connect(self::DATABASE));
        $repository = new ImportRepository($this->connect(self::DATABASE));
        $runs = [];

        $repository->transaction(function () use ($repository, $older, &$runs): void {
            $repository->lock(static function (): void {});

            foreach ([$this->path, $older] as $file) {
                $run = $this->start('import', '--file', $file, '--format=json');
                self::assertSame("Waiting for another import to finish.\n", fgets($run[1][2]));
                $runs[] = $run;
            }
        });

        foreach ($runs as $run) {
            [$code, , $errors] = $this->finish($run);
            self::assertSame(0, $code, $errors);
        }

        unlink($older);
        self::assertSame(['ada@example.com King'], $this->people());
        self::assertSame(['ada@example.com MATH student 2026-01-31 11:00'], $this->enrolments());
    }

    public function testKeepsOtherWritersOutUntilAnImportHasWritten(): void
    {
        $this->apply($this->row('ada@example.com'));
        $connection = $this->connect(self::DATABASE);
        $repository = new ImportRepository($connection);
        $previews = new PreviewRepository($connection);
        $other = $this->connect(self::DATABASE);
        $other->executeStatement("SET lock_timeout = '100ms'");

        $repository->transaction(function () use ($repository, $previews, $other): void {
            $repository->createStaging();
            $previews->restage('00000000-0000-0000-0000-000000000000');

            $this->expectException(DriverException::class);
            $this->expectExceptionMessage('lock timeout');
            $other->executeStatement("UPDATE enrolments SET status = 'suspended'");
        });
    }

    /** @return list<mixed> */
    private function people(): array
    {
        return $this->column("SELECT email || ' ' || last_name FROM people ORDER BY email");
    }

    /** @return list<mixed> each enrolment, with its source time in UTC */
    private function enrolments(): array
    {
        return $this->column("SELECT concat_ws(' ', email, course_code, role,
                to_char(source_updated_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI'))
            FROM enrolments ORDER BY email, course_code");
    }

    /** @return list<mixed> every stored row with the transaction that last wrote it */
    private function versions(): array
    {
        return $this->column('SELECT concat(xmin, p) FROM people p
            UNION ALL SELECT concat(xmin, e) FROM enrolments e
            ORDER BY 1');
    }

    /** @return list<mixed> */
    private function column(string $query): array
    {
        return $this->connect(self::DATABASE)->fetchFirstColumn($query);
    }
}
