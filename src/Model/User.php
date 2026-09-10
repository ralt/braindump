<?php

declare(strict_types=1);

namespace App\Model;

use Symfony\Component\Uid\Uuid;
use Symfony\Component\Security\Core\User\UserInterface;

/** Immutable data returned by the database API; mutations go through commands. */
final readonly class User implements UserInterface
{
    public function __construct(
        public Uuid $id,
        public string $email,
        public string $displayName,
        public array $roles,
        public bool $hasAiKey,
        public ?string $aiProvider,
        public \DateTimeImmutable $createdAt,
    ) {}

    public static function fromDatabase(array $row): self
    {
        return new self(
            Uuid::fromString($row['id']),
            $row['email'],
            $row['display_name'],
            is_string($row['roles']) ? json_decode($row['roles'], true, flags: JSON_THROW_ON_ERROR) : $row['roles'],
            in_array($row['has_ai_key'], [true, 1, '1', 't'], true),
            $row['ai_provider'],
            new \DateTimeImmutable($row['created_at'], new \DateTimeZone('UTC')),
        );
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }
}
