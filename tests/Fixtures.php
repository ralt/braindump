<?php

declare(strict_types=1);

namespace App\Tests;

use App\Model\Recording;
use App\Model\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/** Explicit database fixtures, without a second persistence model or identity map. */
final class Fixtures
{
    public function __construct(public readonly Connection $db)
    {
        if ($db->fetchOne('SELECT purpose FROM test_guard.identity') !== 'braindump-disposable-tests') {
            throw new \RuntimeException('Refusing fixtures outside the disposable database.');
        }
    }

    public function user(string $email = 'test@example.com', string $name = 'Test User', bool $admin = false, ?string $ciphertext = null): User
    {
        $id = (string) Uuid::v7();
        $this->db->executeQuery('SELECT braindump.provision_user(?,?,?,?,?)', [$id, $email, 'password', $name, $admin ? 'true' : 'false']);
        if ($ciphertext !== null) {
            $this->db->update('public."user"', ['encrypted_ai_api_key' => $ciphertext], ['id' => $id]);
        }
        return $this->userById($id);
    }

    public function userById(string|Uuid $id): User
    {
        return User::fromDatabase($this->db->fetchAssociative('SELECT id,email,display_name,roles,encrypted_ai_api_key IS NOT NULL AS has_ai_key,ai_provider,created_at FROM public."user" WHERE id=?', [(string) $id]));
    }

    public function recording(User $user, array $values = []): Recording
    {
        $id = (string) Uuid::v7();
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $this->db->insert('recording', array_replace([
            'id' => $id, 'owner_id' => (string) $user->id, 'title' => 'Test Recording',
            'audio_file_path' => $id.'.webm', 'mime_type' => 'audio/webm', 'file_size_bytes' => 0,
            'status' => 'completed', 'duration_seconds' => null, 'transcription' => 'Test transcription text',
            'created_at' => $now, 'updated_at' => $now,
        ], $values));
        $this->db->executeStatement("INSERT INTO braindump.recording_usage SELECT id,owner_id,created_at AT TIME ZONE 'UTC',braindump.recording_charge_seconds(file_size_bytes,coalesce(duration_seconds,0)),public.digest(id::text,'sha256') FROM recording WHERE id=?", [$id]);
        return $this->recordingById($id);
    }

    public function recordingById(string|Uuid $id): Recording
    {
        return Recording::fromDatabase($this->db->fetchAssociative('SELECT * FROM recording WHERE id=?', [(string) $id]));
    }
}
