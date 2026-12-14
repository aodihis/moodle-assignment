<?php

declare(strict_types=1);

namespace App\Tests;

use App\Db\Connection;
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
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../bin/sync', ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            env_vars: [...getenv(), 'DB_NAME' => static::DATABASE]
        );

        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);

        return [proc_close($process), $output, $errors];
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
