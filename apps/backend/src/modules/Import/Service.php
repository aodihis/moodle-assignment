<?php

declare(strict_types=1);

namespace App\Modules\Import;

use App\Db\ImportRepository;
use App\Db\PreviewRepository;
use Closure;
use Generator;
use RuntimeException;

/** Imports a CSV file, or says what importing it would do. */
final readonly class Service
{
    private const int PAGE_ROWS = 50;

    private Staging $staging;

    public function __construct(
        private ImportRepository $repository,
        private PreviewRepository $previews
    ) {
        $this->staging = new Staging($repository);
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
            $this->staging->load($path);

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
     * @throws Refusal
     * @throws RuntimeException when the file cannot be read as a whole
     */
    public function apply(string $path, Closure $waiting): Generator
    {
        $this->requireTables();

        $this->repository->transaction(function () use ($path, $waiting): void {
            $this->repository->lock($waiting);
            $this->staging->load($path);
            $this->repository->save();
        });

        return $this->repository->classified();
    }

    /**
     * Keeps a file's rows, and what each would do, without importing them.
     *
     * @return array{id: string, rows: int, counts: list<array{action: string, reason: string, count: int}>}
     *
     * @throws Refusal
     * @throws RuntimeException when the file cannot be read as a whole
     */
    public function preview(string $path): array
    {
        $this->requireTables();

        $id = $this->repository->transaction(fn(): string => $this->previews->keep($this->staging->loadWithCells(
            $path
        )));

        return ['id' => $id, ...$this->summary($id)];
    }

    /**
     * Imports a previewed file. It is classified again, because data may have changed since.
     *
     * @param Closure(): void $waiting called when another import has to finish first
     *
     * @return array{rows: int, counts: list<array{action: string, reason: string, count: int}>} what
     *                                                                                          was done
     *
     * @throws Refusal
     */
    public function applyPreview(string $id, Closure $waiting): array
    {
        $this->header($id);

        return $this->repository->transaction(function () use ($id, $waiting): array {
            $this->repository->lock($waiting);
            $this->repository->createStaging();
            $this->previews->restage($id);
            $this->repository->classify();
            $this->previews->record($id);
            $this->repository->save();

            return $this->summary($id);
        });
    }

    /**
     * @param array<string, string> $filter column to value, of `action` and `reason`
     *
     * @return array{columns: list<string>, rows: list<array<string, mixed>>, page: int, total: int}
     *
     * @throws Refusal
     */
    public function rows(string $id, array $filter, int $page): array
    {
        $columns = $this->header($id);

        [$total, $rows] = $this->previews->rows(
            $id,
            $filter,
            self::PAGE_ROWS,
            ($page - 1) * self::PAGE_ROWS
        );

        return ['columns' => $columns, 'rows' => $rows, 'page' => $page, 'total' => $total];
    }

    /**
     * The rows of an import that are invalid or in conflict, with their values as read.
     *
     * @return array{list<string>, Generator<int, array{line: int, reason: string, cells: list<string>}>}
     *                                                                        the header and the rows
     *
     * @throws Refusal
     */
    public function rejects(string $id): array
    {
        return [$this->header($id), $this->previews->rejects($id)];
    }

    /** @throws Refusal */
    private function requireTables(): void
    {
        if (!$this->repository->hasTables()) {
            throw new Refusal(
                'tables_missing',
                'The database tables are missing or out of date. Run: php bin/sync create-schema'
            );
        }
    }

    /**
     * @return list<string> the columns of the file an import was made from
     *
     * @throws Refusal
     */
    private function header(string $id): array
    {
        $this->requireTables();

        return (
            $this->previews->header($id) ?? throw new Refusal(
                'not_found',
                'There is no such import.'
            )
        );
    }

    /** @return array{rows: int, counts: list<array{action: string, reason: string, count: int}>} */
    private function summary(string $id): array
    {
        $counts = $this->previews->counts($id);

        return ['rows' => (int) array_sum(array_column($counts, 'count')), 'counts' => $counts];
    }
}
