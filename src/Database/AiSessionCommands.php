<?php

declare(strict_types=1);

namespace App\Database;

use App\Model\AiSession;
use Symfony\Component\Uid\Uuid;

final class AiSessionCommands
{
    public function __construct(private Connections $connections, private AuthSessions $sessions) {}

    public function forRecording(string $id): ?AiSession
    {
        $row = $this->connections->get()->fetchAssociative('SELECT * FROM braindump.get_recording_chat(?, ?)', [$this->sessions->token(), $id]);
        return $row ? AiSession::fromDatabase($row) : null;
    }

    public function start(string $recordingId, array $skills): AiSession
    {
        $row = $this->connections->get()->fetchAssociative('SELECT * FROM braindump.start_ai_session(?, ?, ?, ?)', [$this->sessions->token(), $recordingId, json_encode($skills, JSON_THROW_ON_ERROR), (string) Uuid::v7()]);
        return $this->get($row['id']);
    }

    public function get(string $id): AiSession
    {
        return AiSession::fromDatabase($this->connections->get()->fetchAssociative('SELECT * FROM braindump.get_ai_session(?, ?)', [$this->sessions->token(), $id]));
    }

    public function begin(string $id, string $requestId, string $content): array
    {
        $row = $this->connections->get()->fetchAssociative('SELECT * FROM braindump.begin_ai_turn(?, ?, ?, ?)', [$this->sessions->token(), $id, $requestId, $content]);
        $row['history'] = array_map(static fn (array $message) => ['role' => $message['role'], 'content' => $message['content']], json_decode($row['history'], true, flags: JSON_THROW_ON_ERROR));
        $row['skills'] = json_decode($row['skills'], true, flags: JSON_THROW_ON_ERROR);
        return $row;
    }

    public function finish(string $id, string $token, string $content): bool
    {
        return (bool) $this->connections->get('provider')->fetchOne('SELECT braindump.finish_ai_turn(?, ?, ?)', [$id, $token, $content]);
    }

    public function fail(string $id, string $token): void
    {
        $this->connections->get('provider')->executeQuery('SELECT braindump.fail_ai_turn(?, ?)', [$id, $token]);
    }

    public function cancel(string $id): void
    {
        $this->connections->get()->executeQuery('SELECT braindump.cancel_ai_turn(?, ?)', [$this->sessions->token(), $id]);
    }

    public function clear(string $id): void
    {
        $this->connections->get()->executeQuery('SELECT braindump.clear_ai_session(?, ?)', [$this->sessions->token(), $id]);
    }

    public function setSkills(string $id, array $skills): array
    {
        return json_decode($this->connections->get()->fetchOne('SELECT braindump.set_session_skills(?, ?, ?)', [$this->sessions->token(), $id, json_encode($skills, JSON_THROW_ON_ERROR)]), true, flags: JSON_THROW_ON_ERROR);
    }
}
