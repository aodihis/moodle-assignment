<?php

declare(strict_types=1);

namespace App\Tests;

use App\Db\Connection;
use App\Db\ImportRepository;
use Closure;
use Doctrine\DBAL\Connection as DbalConnection;
use PHPUnit\Framework\TestCase;

/** An empty database of the test's own, and `bin/sync` run against it. */
abstract class DatabaseTestCase extends TestCase
{
    protected const string DATABASE = 'sync_test';

    protected function setUp(): void
    {
        $server = $this->connect((string) getenv('DB_NAME'));
        $server->executeStatement('DROP DATABASE IF EXISTS ' . static::DATABASE . ' WITH (FORCE)');
        $server->executeStatement('CREATE DATABASE ' . static::DATABASE);
    }

    protected function tearDown(): void
    {
        $this->connect((string) getenv('DB_NAME'))->executeStatement(
            'DROP DATABASE IF EXISTS ' . static::DATABASE . ' WITH (FORCE)'
        );
    }

    /**
     * @return array{int, string, string} the exit code, standard output and standard error
     *
     * @phpstan-impure
     */
    protected function sync(string ...$arguments): array
    {
        return $this->finish($this->start(...$arguments));
    }

    /**
     * Starts `bin/sync` and returns without waiting for it.
     *
     * @return array{resource, array<int, resource>} the process, then its output and error pipes
     *
     * @phpstan-impure
     */
    protected function start(string ...$arguments): array
    {
        $process = proc_open(
            [PHP_BINARY, '-d', 'memory_limit=128M', __DIR__ . '/../bin/sync', ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            env_vars: [...getenv(), 'DB_NAME' => static::DATABASE]
        );

        self::assertIsResource($process);

        return [$process, $pipes];
    }

    /**
     * @param array{resource, array<int, resource>} $run
     *
     * @return array{int, string, string} the exit code, standard output and standard error
     *
     * @phpstan-impure
     */
    protected function finish(array $run): array
    {
        [$process, $pipes] = $run;
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);

        return [proc_close($process), $output, $errors];
    }

    /**
     * Runs `bin/sync` while another transaction has created the tables and not yet committed, and
     * ends that transaction once the command is waiting on it.
     *
     * @return array{int, string, string} the exit code, standard output and standard error
     *
     * @phpstan-impure
     */
    protected function syncWhileTablesAreCreated(string ...$arguments): array
    {
        $repository = new ImportRepository($this->connect(static::DATABASE));
        $watcher = $this->connect(static::DATABASE);
        $run = null;

        $repository->transaction(function () use ($repository, $watcher, $arguments, &$run): void {
            $repository->createStaging();
            $run = $this->start(...$arguments);
            $this->awaitLockWait($watcher);
        });

        return $this->finish($run);
    }

    /** Returns once a session of this database is waiting for a lock. */
    protected function awaitLockWait(DbalConnection $watcher, int $waiters = 1): void
    {
        $deadline = time() + 10;

        while (
            $watcher->fetchOne(
                "SELECT count(*) FROM pg_stat_activity
                WHERE datname = current_database() AND wait_event_type = 'Lock'"
            ) < $waiters
        ) {
            self::assertLessThan($deadline, time(), 'Too few waited for a lock');
            usleep(10_000);
        }
    }

    /**
     * Runs the work while a transaction of its own holds the lock of each person, as an import does.
     *
     * @template T
     *
     * @param non-empty-list<string> $emails
     * @param Closure(): T           $work
     *
     * @return T
     */
    protected function holdingPeople(array $emails, Closure $work): mixed
    {
        $repository = new ImportRepository($this->connect(static::DATABASE));

        return $repository->transaction(static function () use (
            $repository,
            $emails,
            $work
        ): mixed {
            $repository->createStaging();
            $repository->stage(array_map(
                static fn(int $line, string $email): array => ['line' => $line, 'email' => $email],
                range(1, count($emails)),
                $emails
            ));
            $repository->lockPeople();

            return $work();
        });
    }

    protected function connect(string $database): DbalConnection
    {
        return Connection::create(
            (string) getenv('DB_HOST'),
            $database,
            (string) getenv('DB_USER'),
            (string) getenv('DB_PASSWORD')
        );
    }
}
