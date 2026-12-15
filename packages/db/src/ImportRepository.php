<?php

declare(strict_types=1);

namespace App\Db;

use Closure;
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
                    WHEN e.source_updated_at = v.source_updated_at
                        AND (e.role, e.starts_at, e.ends_at, e.status)
                            IS DISTINCT FROM (v.role, v.starts_at, v.ends_at, v.status)
                        THEN 'same_time_different_data'
                END AS rejection,
                e.email IS NULL AS missing,
                (e.role, e.starts_at, e.ends_at, e.status, e.source_updated_at)
                    IS DISTINCT FROM
                    (v.role, v.starts_at, v.ends_at, v.status, v.source_updated_at) AS differs
            FROM valid v
            LEFT JOIN enrolments e USING (email, course_code)
        ), naming AS (
            SELECT n.line,
                p.email IS NOT NULL
                    AND (n.first_name, n.last_name) IS DISTINCT FROM (p.first_name, p.last_name)
                    AS renames
            FROM (
                SELECT DISTINCT ON (email) *
                FROM judged
                WHERE rejection IS NULL
                ORDER BY email, source_updated_at DESC, line
            ) n
            LEFT JOIN people p USING (email)
            WHERE p.email IS NULL
                OR n.source_updated_at > p.source_updated_at
                AND (n.first_name, n.last_name, n.source_updated_at)
                    IS DISTINCT FROM (p.first_name, p.last_name, p.source_updated_at)
        )
        SELECT s.line,
            CASE
                WHEN j.rejection = 'role_conflict_in_file' THEN 'conflict'
                WHEN s.reason IS NOT NULL OR j.rejection IS NOT NULL THEN 'skip'
                WHEN j.missing THEN 'create'
                WHEN j.differs OR n.renames THEN 'update'
                ELSE 'unchanged'
            END AS action,
            coalesce(s.reason, j.rejection, 'ok') AS reason,
            n.line IS NOT NULL AS writes_person,
            j.rejection IS NULL AND j.differs AS writes_enrolment
        FROM staged s
        LEFT JOIN judged j USING (line)
        LEFT JOIN naming n USING (line)
        SQL;

    private const string SAVE_PEOPLE = <<<'SQL'
        INSERT INTO people (email, first_name, last_name, source_updated_at)
        SELECT s.email, s.first_name, s.last_name, s.source_updated_at
        FROM staged s
        JOIN classified c USING (line)
        WHERE c.writes_person
        ON CONFLICT (email) DO UPDATE
        SET first_name = excluded.first_name,
            last_name = excluded.last_name,
            source_updated_at = excluded.source_updated_at
        SQL;

    private const string SAVE_ENROLMENTS = <<<'SQL'
        INSERT INTO enrolments (email, course_code, role, starts_at, ends_at, status, source_updated_at)
        SELECT s.email, s.course_code, s.role, s.starts_at, s.ends_at, s.status, s.source_updated_at
        FROM staged s
        JOIN classified c USING (line)
        WHERE c.writes_enrolment
        ON CONFLICT (email, course_code) DO UPDATE
        SET role = excluded.role,
            starts_at = excluded.starts_at,
            ends_at = excluded.ends_at,
            status = excluded.status,
            source_updated_at = excluded.source_updated_at
        SQL;

    private const int LOCK = 1;
    private const int STRIPES = 256;

    public function __construct(
        private DbalConnection $connection
    ) {
    }

    /**
     * Yields what the work yields, then undoes whatever it did.
     *
     * @param Closure(): Generator<int, array{line: int, action: string, reason: string}> $work
     *
     * @return Generator<int, array{line: int, action: string, reason: string}>
     */
    public function rolledBack(Closure $work): Generator
    {
        $this->connection->beginTransaction();

        try {
            yield from $work();
        } finally {
            $this->connection->rollBack();
        }
    }

    /**
     * Commits what the work did, or nothing when it throws.
     *
     * @template T
     *
     * @param Closure(): T                     $work
     * @param 'READ COMMITTED'|'REPEATABLE READ' $isolation the latter shows every statement the same data
     *
     * @return T
     */
    public function transaction(Closure $work, string $isolation = 'READ COMMITTED'): mixed
    {
        return $this->connection->transactional(function () use ($work, $isolation): mixed {
            $this->connection->executeStatement('SET TRANSACTION ISOLATION LEVEL ' . $isolation);

            return $work();
        });
    }

    /**
     * Waits until no other import holds the lock of a person in the staging table, and keeps it until
     * the transaction ends. A person's lock is one of {@see STRIPES}, always taken in the same order.
     * Imports of other people do not wait.
     */
    public function lockPeople(): void
    {
        $stripes = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT hashtext(email) & '
            . (self::STRIPES - 1)
            . ' AS stripe
            FROM staged WHERE email IS NOT NULL ORDER BY stripe'
        );

        foreach ($stripes as $stripe) {
            $this->connection->executeStatement('SELECT pg_advisory_xact_lock(?, ?)', [
                self::LOCK,
                $stripe
            ]);
        }
    }

    public function hasTables(): bool
    {
        return $this->connection
            ->createSchemaManager()
            ->tablesExist([
                'people',
                'enrolments',
                'imports',
                'import_rows'
            ]);
    }

    /**
     * Creates an empty staging table in the open transaction. A new database also gets the tables
     * it lacks.
     */
    public function createStaging(): void
    {
        if (!$this->hasTables()) {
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
                source_updated_at timestamptz,
                cells jsonb
            ) ON COMMIT DROP
            SQL);
    }

    /**
     * Cells are stored as base64, because a file may hold bytes that PostgreSQL text cannot.
     *
     * @param non-empty-list<array<string, int|string|list<string>>> $rows each has a line, then a
     *                                                                   reason or the fields
     */
    public function stage(array $rows): void
    {
        foreach ($rows as &$row) {
            if (!is_array($row['cells'] ?? null)) {
                continue;
            }

            $row['cells'] = array_map(base64_encode(...), $row['cells']);
        }

        $this->connection->executeStatement('INSERT INTO staged SELECT * FROM json_populate_recordset(NULL::staged, ?)', [json_encode(
            $rows,
            JSON_THROW_ON_ERROR
        )]);
    }

    /**
     * The first matching check wins. A person's names come from their newest accepted row.
     * A row is an update when it changes its enrolment, or is the one that renames its person.
     * The result outlives the transaction if that commits.
     */
    public function classify(): void
    {
        $this->connection->executeStatement('DROP TABLE IF EXISTS pg_temp.classified');
        $this->connection->executeStatement('CREATE TEMPORARY TABLE classified AS '
        . self::CLASSIFY);
    }

    /** Writes the people and enrolments that classification marked. */
    public function save(): void
    {
        $this->connection->executeStatement(self::SAVE_PEOPLE);
        $this->connection->executeStatement(self::SAVE_ENROLMENTS);
    }

    /** @return Generator<int, array{line: int, action: string, reason: string}> in file order */
    public function classified(): Generator
    {
        /** @var iterable<array{line: int, action: string, reason: string}> $rows */
        $rows = $this->connection->iterateAssociative(
            'SELECT line, action, reason FROM classified ORDER BY line'
        );

        yield from $rows;
    }
}
