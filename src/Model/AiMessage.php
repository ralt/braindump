<?php

declare(strict_types=1);

namespace App\Model;

use Symfony\Component\Uid\Uuid;
use App\Enum\AiMessageRole;

/** Immutable data returned by the database API; mutations go through commands. */
final readonly class AiMessage
{
    public function __construct(
        public Uuid $id,
        public AiMessageRole $role,
        public string $content,
        public \DateTimeImmutable $createdAt,
    ) {}

    public static function fromDatabase(array $row): self
    {
        return new self(
            Uuid::fromString($row['id']),
            AiMessageRole::from($row['role']),
            $row['content'],
            new \DateTimeImmutable($row['created_at'], new \DateTimeZone('UTC')),
        );
    }
}
