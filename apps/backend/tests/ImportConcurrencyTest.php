<?php

declare(strict_types=1);

namespace App\Tests;

/** Imports that run at the same time. */
final class ImportConcurrencyTest extends ImportTestCase
{
    public function testDoesNotWaitForAnImportOfOtherPeople(): void
    {
        $this->migrate();
        $this->write($this->row('grace@example.com'));

        [$code, , $errors] = $this->holdingPeople(['ada@example.com'], fn(): array => $this->sync(
            'import',
            '--file',
            $this->path,
            '--format=json'
        ));

        self::assertSame(0, $code, $errors);
        self::assertSame(['grace@example.com Lovelace'], $this->people());
    }

    public function testWaitsForAnImportOfTheSamePerson(): void
    {
        $this->migrate();
        $this->write($this->row('ada@example.com'));
        $run = null;

        $this->holdingPeople(['ada@example.com'], function () use (&$run): void {
            $run = $this->start('import', '--file', $this->path, '--format=json');
            $this->awaitLockWait($this->connect(self::DATABASE));
        });

        [$code, , $errors] = $this->finish($run);
        self::assertSame(0, $code, $errors);
        self::assertSame(['ada@example.com Lovelace'], $this->people());
    }

    /** @return list<mixed> */
    private function people(): array
    {
        return $this->connect(self::DATABASE)->fetchFirstColumn(
            "SELECT email || ' ' || last_name FROM people ORDER BY email"
        );
    }
}
