<?php

declare(strict_types=1);

namespace App\Db\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Creates the tables that keep a previewed import until it is applied. */
final class Version20261215000000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE imports (
                id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                header jsonb NOT NULL,
                applied_at timestamptz,
                revision integer NOT NULL DEFAULT 1
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE import_rows (
                import_id uuid NOT NULL REFERENCES imports (id) ON DELETE CASCADE,
                line integer NOT NULL,
                rejection text,
                email text,
                first_name text,
                last_name text,
                course_code text,
                role text,
                starts_at timestamptz,
                ends_at timestamptz,
                status text,
                source_updated_at timestamptz,
                cells jsonb NOT NULL,
                action text NOT NULL,
                reason text NOT NULL,
                changes jsonb,
                PRIMARY KEY (import_id, line)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE import_rows');
        $this->addSql('DROP TABLE imports');
    }
}
