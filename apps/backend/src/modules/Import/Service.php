<?php

declare(strict_types=1);

namespace App\Modules\Import;

use App\Db\ImportRepository;
use Closure;
use Generator;
use RuntimeException;

/** Imports a CSV file, or says what importing it would do. */
final readonly class Service
{
    private const int BATCH_ROWS = 1000;

    private CsvReader $reader;

    private Schema $schema;

    public function __construct(
        private ImportRepository $repository
    ) {
        $this->reader = new CsvReader();
        $this->schema = new Schema();
    }

    /**
     * Changes no data: the work is rolled back once the rows have been read.
     *
     * @return Generator<int, array{line: int, action: string, reason: string}> in file order
     *
     * @throws RuntimeException when the file cannot be read as a whole
     */
    public function dryRun(string $path): Generator
    {
        return $this->repository->rolledBack(function () use ($path): Generator {
            $this->classify($path);

            yield from $this->repository->classified();
        });
    }

    /**
     * Imports the valid rows in one transaction, one import at a time.
     *
     * @param Closure(): void $waiting called when another import has to finish first
     *
     * @return Generator<int, array{line: int, action: string, reason: string}> what was done, in file order
     *
     * @throws RuntimeException when the database has no tables, or the file cannot be read as a whole
     */
    public function apply(string $path, Closure $waiting): Generator
    {
        if (!$this->repository->hasTables()) {
            throw new RuntimeException(
                'The database has no tables. Run: php bin/sync create-schema'
            );
        }

        $this->repository->transaction(function () use ($path, $waiting): void {
            $this->repository->lock($waiting);
            $this->classify($path);
            $this->repository->save();
        });

        return $this->repository->classified();
    }

    private function classify(string $path): void
    {
        $this->repository->createStaging();
        $batch = [];

        foreach ($this->reader->records($path) as $line => $record) {
            $row = $this->schema->row($record);
            $batch[] = ['line' => $line, ...(is_string($row) ? ['reason' => $row] : $row)];

            if (count($batch) === self::BATCH_ROWS) {
                $this->repository->stage($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $this->repository->stage($batch);
        }

        $this->repository->classify();
    }
}
