<?php

declare(strict_types=1);

namespace App\Db;

use Doctrine\DBAL\Connection as DbalConnection;
use Generator;

/** Stages the rows of an import and lets PostgreSQL say what each one would change. */
final readonly class ImportRepository
{
    private const string CLASSIFY = <<<'SQL'
        WITH valid AS (
            SELECT *,
                min(role) OVER pair <> max(role) OVER pair AS conflicting,
                first_value(line) OVER first AS first_line,
                first_value(source_updated_at) OVER first AS first_updated_at
            FROM staged
            WHERE reason IS NULL
            WINDOW pair AS (PARTITION BY email, course_code),
                first AS (PARTITION BY email, course_code ORDER BY line)
        ), judged AS (
            SELECT v.*,
                CASE
                    WHEN v.conflicting THEN 'role_conflict_in_file'
                    WHEN v.line > v.first_line AND v.source_updated_at < v.first_updated_at
                        THEN 'stale_source'
                    WHEN v.line > v.first_line THEN 'duplicate_in_file'
                    WHEN e.source_updated_at > v.source_updated_at THEN 'stale_source'
                END AS rejection,
                e.email IS NULL AS missing,
                (e.role, e.starts_at, e.ends_at, e.status, e.source_updated_at)
                    IS DISTINCT FROM
                    (v.role, v.starts_at, v.ends_at, v.status, v.source_updated_at) AS differs
            FROM valid v
            LEFT JOIN enrolments e USING (email, course_code)
        ), renames AS (
            SELECT n.line
            FROM (
                SELECT DISTINCT ON (email) *
                FROM judged
                WHERE rejection IS NULL
                ORDER BY email, source_updated_at DESC, line
            ) n
            JOIN people p USING (email)
            WHERE n.source_updated_at >= p.source_updated_at
                AND (n.first_name, n.last_name) IS DISTINCT FROM (p.first_name, p.last_name)
        )
        SELECT s.line,
            CASE
                WHEN j.rejection = 'role_conflict_in_file' THEN 'conflict'
                WHEN s.reason IS NOT NULL OR j.rejection IS NOT NULL THEN 'skip'
                WHEN j.missing THEN 'create'
                WHEN j.differs OR r.line IS NOT NULL THEN 'update'
                ELSE 'unchanged'
            END AS action,
            coalesce(s.reason, j.rejection, 'ok') AS reason
        FROM staged s
        LEFT JOIN judged j USING (line)
        LEFT JOIN renames r USING (line)
        ORDER BY s.line
        SQL;

    public function __construct(
        private DbalConnection $connection
    ) {
    }

    /**
     * Opens a transaction holding an empty staging table. A new database also gets the tables it
     * lacks, which the rollback removes again.
     */
    public function begin(): void
    {
        $this->connection->beginTransaction();

        if (!$this->connection->createSchemaManager()->tablesExist(['people', 'enrolments'])) {
            Migrations::migrate($this->connection);
        }

        $this->connection->executeStatement(<<<'SQL'
            CREATE TEMPORARY TABLE staged (
                line integer NOT NULL,
                reason text,
                email text,
                first_name text,
                last_name text,
                course_code text,
                role text,
                starts_at timestamptz,
                ends_at timestamptz,
                status text,
                source_updated_at timestamptz
            ) ON COMMIT DROP
            SQL);
    }

    /** @param non-empty-list<array<string, int|string>> $rows each has a line, then a reason or the fields */
    public function stage(array $rows): void
    {
        $this->connection->executeStatement('INSERT INTO staged SELECT * FROM json_populate_recordset(NULL::staged, ?)', [json_encode(
            $rows,
            JSON_THROW_ON_ERROR
        )]);
    }

    /**
     * The first matching check wins. A person's names come from their newest accepted row.
     * A row is an update when it changes its enrolment, or is the one that renames its person.
     *
     * @return Generator<int, array{line: int, action: string, reason: string}> in file order
     */
    public function classify(): Generator
    {
        /** @var iterable<array{line: int, action: string, reason: string}> $rows */
        $rows = $this->connection->iterateAssociative(self::CLASSIFY);

        yield from $rows;
    }

    public function rollBack(): void
    {
        $this->connection->rollBack();
    }
}
