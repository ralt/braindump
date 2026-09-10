<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260909000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Make accounts, sessions, ownership, quota and work transitions database-owned';
    }

    public function up(Schema $schema): void
    {
        foreach (glob(__DIR__.'/sql/20260909000002/up/*.sql') as $file) {
            $this->addSql('DO $install$ BEGIN '.file_get_contents($file).' END $install$;');
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Preserve revocations and usage receipts; use a forward correction.');
    }
}
