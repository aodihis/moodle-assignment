<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\Attributes\Group;

/** The brief's largest file, under the memory limit `bin/sync` gets here. */
#[Group('volume')]
final class ImportLargeFileTest extends ImportTestCase
{
    public function testImportsTwoHundredThousandRows(): void
    {
        $this->sync('create-schema');
        $this->write();
        $file = fopen($this->path, mode: 'ab');
        self::assertIsResource($file);

        for ($number = 1; $number <= 200_000; $number++) {
            fwrite($file, "\n" . $this->row("student{$number}@example.com"));
        }

        fclose($file);

        [$code, $output, $errors] = $this->sync('import', '--file', $this->path);

        self::assertSame('', $errors);
        self::assertSame(0, $code);
        self::assertSame("create ok: 200000\nRows: 200000. Import applied.\n", $output);
        self::assertSame(
            200_000,
            $this->connect(self::DATABASE)->fetchOne('SELECT count(*) FROM enrolments')
        );
    }
}
