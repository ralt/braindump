<?php

declare(strict_types=1);

namespace App\Database;

use App\Model\Recording;
use App\Pagination\Pager;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class RecordingCommands
{
    public function __construct(private Connections $connections, private AuthSessions $sessions) {}

    public function get(string $id): Recording
    {
        try {
            $row = $this->connections->get()->fetchAssociative('SELECT * FROM braindump.get_recording(?, ?)', [$this->sessions->token(), $id]);
            return Recording::fromDatabase($row);
        } catch (DriverException $e) {
            if (in_array($e->getSQLState(), ['P0002', '22P02'], true)) { throw new NotFoundHttpException('Recording not found.', $e); }
            throw $e;
        }
    }

    public function listing(int $page = 1, string $query = ''): Pager
    {
        $perPage = $query === '' ? 20 : 1000;
        $rows = $this->connections->get()->fetchAllAssociative('SELECT * FROM braindump.list_recordings(?, ?, ?, ?)', [$this->sessions->token(), $query, $perPage, ($page - 1) * $perPage]);
        return new Pager(array_map(Recording::fromDatabase(...), $rows), (int) ($rows[0]['total'] ?? 0), $page, $perPage);
    }

    public function remaining(): int
    {
        return (int) $this->connections->get()->fetchOne('SELECT braindump.recording_quota_remaining(?)', [$this->sessions->token()]);
    }

    public function create(string $id, string $title, string $path, string $mime, int $bytes, ?int $duration, string $checksum): array
    {
        return $this->connections->get()->fetchAssociative('SELECT * FROM braindump.create_recording(?, ?, ?, ?, ?, ?, ?, ?)', [$this->sessions->token(), $id, $title, $path, $mime, $bytes, $duration, $checksum]);
    }

    public function retry(string $id): void
    {
        $this->connections->get()->executeQuery('SELECT braindump.retry_recording(?, ?)', [$this->sessions->token(), $id]);
    }

    public function delete(string $id): void
    {
        $this->connections->get()->executeQuery('SELECT braindump.delete_recording(?, ?)', [$this->sessions->token(), $id]);
    }
}
