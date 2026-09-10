<?php

declare(strict_types=1);

namespace App\Model;

use Symfony\Component\Uid\Uuid;
use App\Enum\RecordingStatus;

/** Immutable data returned by the database API; mutations go through commands. */
final readonly class Recording
{
    public function __construct(
        public Uuid $id,
        public Uuid $ownerId,
        public string $title,
        public string $audioFilePath,
        public string $mimeType,
        public int $fileSizeBytes,
        public ?int $durationSeconds,
        public RecordingStatus $status,
        public ?string $transcription,
        public ?string $errorMessage,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {}

    public static function fromDatabase(array $row): self
    {
        return new self(
            Uuid::fromString($row['id']),
            Uuid::fromString($row['owner_id']),
            $row['title'],
            $row['audio_file_path'],
            $row['mime_type'],
            (int) $row['file_size_bytes'],
            $row['duration_seconds'] === null ? null : (int) $row['duration_seconds'],
            RecordingStatus::from($row['status']),
            $row['transcription'],
            $row['error_message'],
            new \DateTimeImmutable($row['created_at'], new \DateTimeZone('UTC')),
            new \DateTimeImmutable($row['updated_at'], new \DateTimeZone('UTC')),
        );
    }

    public function getDurationLabel(): string
    {
        if ($this->durationSeconds === null || $this->durationSeconds <= 0) {
            return '';
        }

        $hours = intdiv($this->durationSeconds, 3600);
        $minutes = intdiv($this->durationSeconds % 3600, 60);
        $seconds = $this->durationSeconds % 60;

        if ($hours > 0) {
            return sprintf('%dh %02dm', $hours, $minutes);
        }

        if ($minutes > 0) {
            return sprintf('%dm %02ds', $minutes, $seconds);
        }

        return sprintf('%ds', $seconds);
    }

    public function getDisplayTitle(): string
    {
        if ($this->title !== '') {
            return $this->title;
        }
        return match ($this->status) {
            RecordingStatus::Pending, RecordingStatus::Transcribing => 'Transcribing…',
            default => 'Untitled',
        };
    }
}
