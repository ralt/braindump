<?php

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class DatabaseTestCase extends WebTestCase
{
    protected function fixtures(): Fixtures
    {
        return new Fixtures(static::getContainer()->get('doctrine.dbal.migration_connection'));
    }

    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();
        $connection = static::getContainer()->get('doctrine.dbal.migration_connection');

        if ($connection->fetchOne('SELECT purpose FROM test_guard.identity') !== 'braindump-disposable-tests') {
            throw new \RuntimeException('Refusing destructive setup on an unmarked database.');
        }

        $connection->executeStatement('DELETE FROM braindump.external_work');
        $connection->executeStatement('DELETE FROM braindump.recording_usage');
        $connection->executeStatement('DELETE FROM braindump.auth_session');
        $connection->executeStatement('DELETE FROM ai_session');
        $connection->executeStatement('DELETE FROM recording');
        $connection->executeStatement('DELETE FROM "user"');

        static::ensureKernelShutdown();
    }
}
