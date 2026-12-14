<?php

declare(strict_types=1);

namespace App\Db;

use Doctrine\DBAL\Connection as DbalConnection;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;

final class Migrations
{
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
