<?php

declare(strict_types=1);

namespace App\Db;

use Doctrine\DBAL\Connection as DbalConnection;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;

final class Migrations
{
    private const int LOCK = 2;

    /** Runs every migration that has not run yet. A second caller waits for the first to commit. */
    public static function migrate(DbalConnection $connection): void
    {
        $connection->transactional(static function (DbalConnection $connection): void {
            $connection->executeStatement('SELECT pg_advisory_xact_lock(?)', [self::LOCK]);

            $factory = self::factory($connection);
            $factory->getMetadataStorage()->ensureInitialized();

            $latest = $factory->getVersionAliasResolver()->resolveVersionAlias('latest');
            $plan = $factory->getMigrationPlanCalculator()->getPlanUntilVersion($latest);
            $factory->getMigrator()->migrate($plan, new MigratorConfiguration());
        });
    }

    public static function factory(DbalConnection $connection): DependencyFactory
    {
        $configuration = new ConfigurationArray([
            'migrations_paths' => ['App\\Db\\Migrations' => dirname(__DIR__) . '/migrations'],
            'custom_template' => __DIR__ . '/migration.php.template'
        ]);

        return DependencyFactory::fromConnection(
            $configuration,
            new ExistingConnection($connection)
        );
    }
}
