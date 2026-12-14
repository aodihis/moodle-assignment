<?php

declare(strict_types=1);

namespace App\Modules\Import;

use App\Db\ImportRepository;
use Generator;
use RuntimeException;

/** Says what importing a CSV file would do. */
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
        $this->repository->begin();

        try {
            $this->stage($path);

            yield from $this->repository->classify();
        } finally {
            $this->repository->rollBack();
        }
    }

    private function stage(string $path): void
    {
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
    }
}
