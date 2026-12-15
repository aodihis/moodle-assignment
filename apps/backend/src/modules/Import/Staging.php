<?php

declare(strict_types=1);

namespace App\Modules\Import;

use App\Db\ImportRepository;
use Closure;
use RuntimeException;

/** Reads a file into the staging table, where PostgreSQL classifies it. */
final readonly class Staging
{
    private const int BATCH_ROWS = 1000;
    private const int BATCH_BYTES = 4_194_304;

    private CsvReader $reader;

    private Schema $schema;

    public function __construct(
        private ImportRepository $repository
    ) {
        $this->reader = new CsvReader();
        $this->schema = new Schema();
    }

    /**
     * Runs in the caller's transaction.
     *
     * @throws RuntimeException when the file cannot be read as a whole
     */
    public function load(string $path): void
    {
        $this->read($path, static fn(): array => []);
    }

    /**
     * Also stages every record's cells, for a preview to keep.
     *
     * @return list<string> the header
     *
     * @throws RuntimeException when the file cannot be read as a whole
     */
    public function loadWithCells(string $path): array
    {
        return $this->read($path, static fn(array $cells): array => ['cells' => $cells]);
    }

    /**
     * @param Closure(list<string>): array{cells?: list<string>} $kept what to stage beside a row
     *
     * @return list<string> the header
     */
    private function read(string $path, Closure $kept): array
    {
        $this->repository->createStaging();
        $records = $this->reader->records($path);
        $batch = [];
        $bytes = 0;

        foreach ($records as $line => [$cells, $record]) {
            $row = $this->schema->row($record);
            $fields = is_string($row) ? ['reason' => $row] : $row;
            $extra = $kept($cells);
            $batch[] = ['line' => $line, ...$extra, ...$fields];
            $bytes += strlen(implode('', $extra['cells'] ?? []));

            if (count($batch) === self::BATCH_ROWS || $bytes >= self::BATCH_BYTES) {
                $this->repository->stage($batch);
                $batch = [];
                $bytes = 0;
            }
        }

        if ($batch !== []) {
            $this->repository->stage($batch);
        }

        $this->repository->classify();

        return $records->getReturn();
    }
}
