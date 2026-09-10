<?php

namespace App\Search;

use App\Model\Recording;
use App\Model\User;

interface SearchProviderInterface
{
    /**
     * @return Recording[]
     */
    public function search(string $query, User $user): array;

    public function index(Recording $recording): void;

    public function remove(string $id): void;
}
