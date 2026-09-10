<?php

declare(strict_types=1);

namespace App\Model;

use Symfony\Component\Uid\Uuid;

/** Immutable data returned by the database API; mutations go through commands. */
final readonly class AiSession
{
    /** @param list<AiMessage> $messages @param list<Skill> $activeSkills */
    public function __construct(
        public Uuid $id,
        public Uuid $recordingId,
        public ?string $title,
        public \DateTimeImmutable $createdAt,
        public array $messages,
        public array $activeSkills,
    ) {}

    public static function fromDatabase(array $row): self
    {
        return new self(
            Uuid::fromString($row['id']),
            Uuid::fromString($row['recording_id']),
            $row['title'],
            new \DateTimeImmutable($row['created_at'], new \DateTimeZone('UTC')),
            array_map(AiMessage::fromDatabase(...), is_string($row['messages']) ? json_decode($row['messages'], true, flags: JSON_THROW_ON_ERROR) : $row['messages']),
            array_map(Skill::fromDatabase(...), is_string($row['skills']) ? json_decode($row['skills'], true, flags: JSON_THROW_ON_ERROR) : $row['skills']),
        );
    }
}
