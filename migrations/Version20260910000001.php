<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260910000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Install frozen PL/pgSQL definitions 20260910000001';
    }

    public function up(Schema $schema): void
    {
        foreach (glob(__DIR__.'/sql/20260910000001/up/*.sql') as $file) {
            $this->addSql('DO $install$ BEGIN '.file_get_contents($file).' END $install$;');
        }
        $this->addSql('SELECT braindump.configure_runtime_grants()');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Restore prior definitions with a forward migration.');
    }
}
