<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// Never let a test kernel inherit application credentials, including on cloud branches.
if (($_SERVER['BRAINDUMP_TEST_DATABASE'] ?? getenv('BRAINDUMP_TEST_DATABASE')) !== '1') {
    throw new RuntimeException('Use bin/db-dev phpunit, or explicitly provision a marked disposable test database.');
}
$databaseUrl = $_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL'] ?? getenv('DATABASE_URL');
$params = (new Doctrine\DBAL\Tools\DsnParser(['postgresql' => 'pdo_pgsql']))->parse($databaseUrl);
$testConnection = Doctrine\DBAL\DriverManager::getConnection($params);
if (!$testConnection->getDatabasePlatform() instanceof Doctrine\DBAL\Platforms\PostgreSQLPlatform
    || $testConnection->fetchOne('SELECT purpose FROM test_guard.identity') !== 'braindump-disposable-tests') {
    throw new RuntimeException('Refusing tests against an unmarked PostgreSQL database.');
}
$testConnection->close();
