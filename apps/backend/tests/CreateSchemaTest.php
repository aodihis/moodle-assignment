<?php

declare(strict_types=1);

namespace App\Tests;

use App\Db\Migrations;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Migrations\MigratorConfiguration;

/** Runs `bin/sync create-schema` against a database of its own. */
final class CreateSchemaTest extends DatabaseTestCase
{
    protected const string DATABASE = 'sync_create_schema_test';

    public function testCreatesTheTablesAndCanRunAgain(): void
    {
        self::assertSame(0, $this->sync('create-schema')[0]);
        self::assertSame(0, $this->sync('create-schema')[0]);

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
        self::assertSame(2, $this->sync('nonsense')[0]);
    }

    public function testWaitsForAnImportThatIsCreatingTheTables(): void
    {
        [$code, , $errors] = $this->syncWhileTablesAreCreated('create-schema');

        self::assertSame(0, $code, $errors);
    }
}
