<?php

declare(strict_types=1);

namespace App\Tests;

use App\Db\Connection;
use App\Db\Migrations;
use Doctrine\DBAL\Connection as DbalConnection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Migrations\MigratorConfiguration;
use PHPUnit\Framework\TestCase;

/** Runs `bin/sync create-schema` against a database of its own. */
final class CreateSchemaTest extends TestCase
{
    private const DATABASE = 'sync_create_schema_test';

    protected function setUp(): void
    {
        $server = $this->connect((string) getenv('DB_NAME'));
        $server->executeStatement('DROP DATABASE IF EXISTS ' . self::DATABASE . ' WITH (FORCE)');
        $server->executeStatement('CREATE DATABASE ' . self::DATABASE);
    }

    protected function tearDown(): void
    {
        $this->connect((string) getenv('DB_NAME'))->executeStatement(
            'DROP DATABASE IF EXISTS ' . self::DATABASE . ' WITH (FORCE)'
        );
    }

    public function testCreatesTheTablesAndCanRunAgain(): void
    {
        self::assertSame(0, $this->sync('create-schema'));
        self::assertSame(0, $this->sync('create-schema'));

        $tables = $this->connect(self::DATABASE)->fetchFirstColumn(
            "SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename"
        );

        self::assertSame(['doctrine_migration_versions', 'enrolments', 'people'], $tables);
    }

    public function testAllowsOneEnrolmentPerEmailAndCourse(): void
    {
        $this->sync('create-schema');
        $database = $this->connect(self::DATABASE);
        $database->executeStatement(
            "INSERT INTO people VALUES ('a@example.com', 'Ada', 'Lovelace', now())"
        );

        $enrol = "INSERT INTO enrolments
            VALUES ('a@example.com', 'MATH101', 'student', now(), now(), 'active', now())";

        $database->executeStatement($enrol);

        $this->expectException(UniqueConstraintViolationException::class);
        $database->executeStatement($enrol);
    }

    public function testMigrationsCanBeReverted(): void
    {
        $database = $this->connect(self::DATABASE);
        Migrations::migrate($database);

        $factory = Migrations::factory($database);
        $first = $factory->getVersionAliasResolver()->resolveVersionAlias('first');
        $plan = $factory->getMigrationPlanCalculator()->getPlanUntilVersion($first);
        $factory->getMigrator()->migrate($plan, new MigratorConfiguration());

        self::assertFalse($database->createSchemaManager()->tablesExist(['people']));
        self::assertFalse($database->createSchemaManager()->tablesExist(['enrolments']));
    }

    public function testRejectsAnUnknownCommand(): void
    {
        self::assertSame(2, $this->sync('nonsense'));
    }

    /** @phpstan-impure */
    private function sync(string $command): int
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../bin/sync', $command],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            env_vars: [...getenv(), 'DB_NAME' => self::DATABASE]
        );

        self::assertIsResource($process);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);

        return proc_close($process);
    }

    private function connect(string $database): DbalConnection
    {
        return Connection::create(
            (string) getenv('DB_HOST'),
            $database,
            (string) getenv('DB_USER'),
            (string) getenv('DB_PASSWORD')
        );
    }
}
