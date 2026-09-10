<?php

declare(strict_types=1);

namespace App\Model;

use Symfony\Component\Uid\Uuid;

/** Immutable data returned by the database API; mutations go through commands. */
final readonly class Skill
{
    public function __construct(
        public Uuid $id,
        public string $name,
        public string $instructions,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {}

    public static function fromDatabase(array $row): self
    {
        return new self(
            Uuid::fromString($row['id']),
            $row['name'],
            $row['instructions'],
            new \DateTimeImmutable($row['created_at'], new \DateTimeZone('UTC')),
            new \DateTimeImmutable($row['updated_at'], new \DateTimeZone('UTC')),
        );
    }
}
