<?php

declare(strict_types=1);

namespace App\Db\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Creates the people and enrolments tables. */
final class Version20261214000000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE people (
                email text PRIMARY KEY,
                first_name text NOT NULL,
                last_name text NOT NULL,
                source_updated_at timestamptz NOT NULL
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE enrolments (
                email text NOT NULL REFERENCES people (email),
                course_code text NOT NULL,
                role text NOT NULL,
                starts_at timestamptz NOT NULL,
                ends_at timestamptz NOT NULL,
                status text NOT NULL,
                source_updated_at timestamptz NOT NULL,
                PRIMARY KEY (email, course_code)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE enrolments');
        $this->addSql('DROP TABLE people');
    }
}
