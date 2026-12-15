<?php

declare(strict_types=1);

namespace App\Db;

use Doctrine\DBAL\Connection as DbalConnection;
use Generator;

/**
 * Previewed imports, with cells in base64. Runs beside the staging tables of `ImportRepository`.
 */
final readonly class PreviewRepository
{
    private const string CHANGES = <<<'SQL'
        CASE WHEN c.writes_person AND p.email IS NOT NULL
            OR c.writes_enrolment AND e.email IS NOT NULL
        THEN (
            SELECT jsonb_object_agg(f.field, jsonb_build_object('old', f.old, 'new', f.new))
            FROM (VALUES
                ('first_name',
                    to_jsonb(p.first_name),
                    to_jsonb(s.first_name),
                    c.writes_person),
                ('last_name',
                    to_jsonb(p.last_name),
                    to_jsonb(s.last_name),
                    c.writes_person),
                ('role',
                    to_jsonb(e.role),
                    to_jsonb(s.role),
                    c.writes_enrolment),
                ('starts_at',
                    to_jsonb(e.starts_at AT TIME ZONE 'Pacific/Auckland'),
                    to_jsonb(s.starts_at AT TIME ZONE 'Pacific/Auckland'),
                    c.writes_enrolment),
                ('ends_at',
                    to_jsonb(e.ends_at AT TIME ZONE 'Pacific/Auckland'),
                    to_jsonb(s.ends_at AT TIME ZONE 'Pacific/Auckland'),
                    c.writes_enrolment),
                ('status',
                    to_jsonb(e.status),
                    to_jsonb(s.status),
                    c.writes_enrolment),
                ('source_updated_at',
                    to_jsonb(e.source_updated_at AT TIME ZONE 'Pacific/Auckland'),
                    to_jsonb(s.source_updated_at AT TIME ZONE 'Pacific/Auckland'),
                    c.writes_enrolment)
            ) AS f (field, old, new, written)
            WHERE f.written AND f.old IS NOT NULL AND f.old IS DISTINCT FROM f.new
        ) END
        SQL;

    private const string STORED = <<<'SQL'
        staged s
        JOIN classified c USING (line)
        LEFT JOIN enrolments e ON e.email = s.email AND e.course_code = s.course_code
        LEFT JOIN people p ON p.email = s.email
        SQL;

    public function __construct(
        private DbalConnection $connection
    ) {
    }

    /**
     * Keeps the staged rows and what they would do.
     *
     * @param list<string> $header
     *
     * @return string the id of the import
     */
    public function keep(array $header): string
    {
        /** @var string $id */
        $id = $this->connection->fetchOne('INSERT INTO imports (header) VALUES (?) RETURNING id', [
            json_encode(array_map(base64_encode(...), $header), JSON_THROW_ON_ERROR)
        ]);

        $this->connection->executeStatement(
            'INSERT INTO import_rows
            SELECT ?, s.line, s.reason, s.email, s.first_name, s.last_name, s.course_code, s.role,
                s.starts_at, s.ends_at, s.status, s.source_updated_at, s.cells, c.action, c.reason, '
            . self::CHANGES
            . ' FROM '
            . self::STORED,
            [$id]
        );

        return $id;
    }

    /**
     * Replaces what the rows of an import would do with what classification says now.
     *
     * @return int how many rows would now do something else; any makes a new revision
     */
    public function record(string $id): int
    {
        $revised = (int) $this->connection->executeStatement(
            'UPDATE import_rows r SET action = n.action, reason = n.reason, changes = n.changes
            FROM (SELECT s.line, c.action, c.reason, '
            . self::CHANGES
            . ' AS changes FROM '
            . self::STORED
            . ') n
            WHERE r.import_id = ? AND r.line = n.line
                AND (r.action, r.reason, r.changes) IS DISTINCT FROM (n.action, n.reason, n.changes)',
            [$id]
        );

        if ($revised > 0) {
            $this->connection->executeStatement('UPDATE imports SET revision = revision + 1 WHERE id = ?', [
                $id
            ]);
        }

        return $revised;
    }

    /**
     * Stages the rows of an import again, as they were first read.
     *
     * No one else can write people or enrolments until the transaction ends.
     */
    public function restage(string $id): void
    {
        $this->connection->executeStatement(
            'LOCK TABLE people, enrolments IN SHARE ROW EXCLUSIVE MODE'
        );
        $this->connection->executeStatement('INSERT INTO staged (line, reason, email, first_name, last_name, course_code, role,
                starts_at, ends_at, status, source_updated_at)
            SELECT line, rejection, email, first_name, last_name, course_code, role, starts_at,
                ends_at, status, source_updated_at
            FROM import_rows
            WHERE import_id = ?', [$id]);
    }

    /** @return array{columns: list<string>, applied: bool, revision: int}|null null when unknown */
    public function find(string $id): ?array
    {
        /** @var array{columns: string, applied: bool, revision: int}|false $import */
        $import = $this->connection->fetchAssociative(
            'SELECT header AS columns, applied_at IS NOT NULL AS applied, revision
            FROM imports WHERE id = ?',
            [$id]
        );

        return (
            $import === false ? null : [...$import, 'columns' => $this->decode($import['columns'])]
        );
    }

    public function markApplied(string $id): void
    {
        $this->connection->executeStatement('UPDATE imports SET applied_at = now() WHERE id = ?', [
            $id
        ]);
    }

    /** @return array{rows: int, counts: list<array{action: string, reason: string, count: int}>} */
    public function summary(string $id): array
    {
        /** @var list<array{action: string, reason: string, count: int}> $counts */
        $counts = $this->connection->fetchAllAssociative(
            'SELECT action, reason, count(*) AS count FROM import_rows
            WHERE import_id = ? GROUP BY action, reason ORDER BY action, reason',
            [$id]
        );

        return ['rows' => (int) array_sum(array_column($counts, 'count')), 'counts' => $counts];
    }

    /**
     * @param array<string, string> $filter column to value, of `action` and `reason`
     *
     * @return array{int, list<array<string, mixed>>} how many rows match, and the wanted ones in
     *                                                file order
     */
    public function rows(string $id, array $filter, int $limit, int $offset): array
    {
        $where = ' FROM import_rows
            WHERE import_id = ? AND action = coalesce(?, action) AND reason = coalesce(?, reason)';

        $values = [$id, $filter['action'] ?? null, $filter['reason'] ?? null];

        /** @var int $total */
        $total = $this->connection->fetchOne('SELECT count(*)' . $where, $values);

        /** @var list<array{line: int, action: string, reason: string, cells: string, changes: string|null}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT line, action, reason, cells, changes'
            . $where
            . " ORDER BY line LIMIT {$limit} OFFSET {$offset}",
            $values
        );

        return [
            $total,
            array_map(fn(array $row): array => [
                ...$row,
                'cells' => $this->decode($row['cells']),
                'changes' => (object) json_decode($row['changes'] ?? '{}')
            ], $rows)
        ];
    }

    /**
     * The query runs now, so that it fails before any of a download is sent.
     *
     * @return Generator<int, array{line: int, reason: string, cells: list<string>}> the invalid and
     *                                                                              conflict rows
     */
    public function rejects(string $id): Generator
    {
        $result = $this->connection->executeQuery("SELECT line, reason, cells FROM import_rows
            WHERE import_id = ? AND (rejection IS NOT NULL OR action = 'conflict')
            ORDER BY line", [$id]);

        return (function () use ($result): Generator {
            /** @var array{line: int, reason: string, cells: string} $row */
            foreach ($result->iterateAssociative() as $row) {
                yield [...$row, 'cells' => $this->decode($row['cells'])];
            }
        })();
    }

    /** @return list<string> */
    private function decode(string $json): array
    {
        /** @var list<string> $cells */
        $cells = json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR);

        return array_map(
            static fn(string $cell): string => (string) base64_decode($cell, strict: true),
            $cells
        );
    }
}
