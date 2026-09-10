<?php

declare(strict_types=1);

namespace App\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class Connections
{
    /** @var array<string, Connection> */
    private array $connections = [];

    public function __construct(
        #[Autowire(env: 'DATABASE_WEB_URL')] private string $webUrl,
        #[Autowire(env: 'DATABASE_OIDC_URL')] private string $oidcUrl,
        #[Autowire(env: 'DATABASE_PROVIDER_URL')] private string $providerUrl,
        #[Autowire(env: 'DATABASE_WORKER_URL')] private string $workerUrl,
        #[Autowire(env: 'DATABASE_PROVISION_URL')] private string $provisionUrl,
    ) {}

    public function get(string $capability = 'web'): Connection
    {
        if (isset($this->connections[$capability])) { return $this->connections[$capability]; }
        $connection = DriverManager::getConnection(
            (new DsnParser(['postgresql' => 'pdo_pgsql']))->parse(match ($capability) {
                'web' => $this->webUrl,
                'oidc' => $this->oidcUrl,
                'provider' => $this->providerUrl,
                'worker' => $this->workerUrl,
                'provision' => $this->provisionUrl,
                default => throw new \InvalidArgumentException('Unknown database capability.'),
            }),
        );
        $connection->executeStatement("SET TIME ZONE 'UTC'");
        $connection->executeStatement("SET statement_timeout = '15s'");
        $connection->executeStatement("SET lock_timeout = '5s'");
        return $this->connections[$capability] = $connection;
    }
}
