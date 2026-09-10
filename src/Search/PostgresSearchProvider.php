<?php

namespace App\Search;

use App\Database\RecordingCommands;
use App\Model\Recording;
use App\Model\User;

final class PostgresSearchProvider implements SearchProviderInterface
{
    public function __construct(private RecordingCommands $recordings) {}

    public function search(string $query, User $user): array
    {
        return $this->recordings->listing(1, $query)->items;
    }

    public function index(Recording $recording): void {}
    public function remove(string $id): void {}
}
