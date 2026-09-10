<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260909000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Install versioned PL/pgSQL sources and upload charge calculation';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'PostgreSQL is required.');
        $this->addSql('CREATE EXTENSION IF NOT EXISTS pgcrypto');
        $this->addSql('CREATE SCHEMA IF NOT EXISTS braindump');
        foreach (['recording_charge_seconds', 'recording_search_update', 'notify_messenger_messages'] as $name) {
            $this->addSql(file_get_contents(__DIR__.'/sql/20260909000001/up/'.$name.'.sql'));
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Use a forward migration to restore an earlier routine snapshot.');
    }
}
