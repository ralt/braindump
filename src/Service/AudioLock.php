<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

/** Shared PostgreSQL exclusion: network filesystem flock is not cross-container. */
final class AudioLock
{
    public static function acquire(Connection $db, string $path): bool
    {
        return (bool) $db->fetchOne('SELECT pg_try_advisory_lock(hashtextextended(?, 918329))', [$path]);
    }

    public static function release(Connection $db, string $path): void
    {
        $db->executeQuery('SELECT pg_advisory_unlock(hashtextextended(?, 918329))', [$path]);
    }
}
