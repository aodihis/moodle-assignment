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
     * @return array{id: string, revision: int, applied: bool, rows: int, counts: list<array{action: string, reason: string, count: int}>}
     *
     * @throws Refusal
     * @throws RuntimeException when the file cannot be read as a whole
     */
    public function preview(string $path): array
    {
        $this->requireTables();

        $id = $this->repository->transaction(
            fn(): string => $this->previews->keep($this->staging->loadWithCells($path)),
            'REPEATABLE READ'
        );

        return $this->summarise($id);
    }

    /**
     * A previewed file, and what applying it would do.
     *
     * @return array{id: string, revision: int, applied: bool, rows: int, counts: list<array{action: string, reason: string, count: int}>}
     *
     * @throws Refusal
     */
    public function summarise(string $id): array
    {
        return $this->repository->transaction(function () use ($id): array {
            ['revision' => $revision, 'applied' => $applied] = $this->header($id);

            return [
                'id' => $id,
                'revision' => $revision,
                'applied' => $applied,
                ...$this->previews->summary($id)
            ];
        }, 'REPEATABLE READ');
    }

    /**
     * Imports a previewed file, if what it would do is what the caller last reviewed. Otherwise
     * nothing is imported, and the preview holds what it would do now. That is refused only after the
     * transaction, so that the new preview is kept.
     *
     * @param int             $revision the preview's revision that was reviewed
     * @param Closure(): void $waiting  called when another import has to finish first
     *
     * @return array{rows: int, counts: list<array{action: string, reason: string, count: int}>}
     *
     * @throws Refusal
     */
    public function applyPreview(string $id, int $revision, Closure $waiting): array
    {
        $this->header($id);

        $done = $this->repository->transaction(function () use ($id, $revision, $waiting): array {
            $this->repository->lock($waiting);
            $import = $this->header($id);

            if ($import['applied']) {
                throw new Refusal('already_applied', 'This import has already been applied.');
            }

            $current = $import['revision'];
            $revised = 0;

            if ($revision === $current) {
                $this->repository->createStaging();
                $this->previews->restage($id);
                $this->repository->classify();
                $revised = $this->previews->record($id);
                $current = $this->header($id)['revision'];
            }

            $applied = $revision === $current;

            if ($applied) {
                $this->repository->save();
                $this->previews->markApplied($id);
            }

            return [
                'applied' => $applied,
                'change' => ['revised' => $revised, 'revision' => $current],
                'summary' => $this->previews->summary($id)
            ];
        });

        if (!$done['applied']) {
            throw new Refusal(
                'data_changed',
                'The data changed since the preview. Review it again, then apply.',
                [...$done['change'], ...$done['summary']]
            );
        }

        return $done['summary'];
    }

    /**
     * @param array<string, string> $filter column to value, of `action` and `reason`
     *
     * @return array{revision: int, columns: list<string>, rows: list<array<string, mixed>>, page: int, size: int, total: int}
     *
     * @throws Refusal
     */
    public function rows(string $id, array $filter, int $page): array
    {
        ['columns' => $columns, 'revision' => $revision] = $this->header($id);

        [$total, $rows] = $this->previews->rows(
            $id,
            $filter,
            self::PAGE_ROWS,
            ($page - 1) * self::PAGE_ROWS
        );

        return [
            'revision' => $revision,
            'columns' => $columns,
            'rows' => $rows,
            'page' => $page,
            'size' => self::PAGE_ROWS,
            'total' => $total
        ];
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
        return [$this->header($id)['columns'], $this->previews->rejects($id)];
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
     * @return array{columns: list<string>, applied: bool, revision: int}
     *
     * @throws Refusal
     */
    private function header(string $id): array
    {
        $this->requireTables();

        return (
            $this->previews->find($id) ?? throw new Refusal('not_found', 'There is no such import.')
        );
    }
}
