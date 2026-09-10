<?php

namespace App\Search;

use App\Model\Recording;
use App\Model\User;
use App\Database\RecordingCommands;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Elastic\Elasticsearch\Exception\ClientResponseException;
use Elastic\Elasticsearch\Client;

class OpenSearchProvider implements SearchProviderInterface
{
    public function __construct(
        private Client $client,
        private RecordingCommands $recordings,
        private string $indexName,
    ) {}

    public function search(string $query, User $user): array
    {
        $params = [
            'index' => $this->indexName,
            'body' => [
                'query' => [
                    'bool' => [
                        'must' => [
                            'multi_match' => [
                                'query' => $query,
                                'fields' => ['title^2', 'transcription'],
                            ],
                        ],
                        'filter' => [
                            'bool' => [
                                'should' => [
                                    ['term' => ['owner_id' => $user->id->toRfc4122()]],
                                ],
                                'minimum_should_match' => 1,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->client->search($params);
        $hits = $response['hits']['hits'] ?? [];

        if (empty($hits)) {
            return [];
        }

        $recordings = [];
        foreach ($hits as $hit) {
            try { $recordings[] = $this->recordings->get($hit['_id']); }
            catch (NotFoundHttpException) { /* A stale search hit cannot bypass current DB ownership. */ }
        }
        return $recordings;
    }

    public function index(Recording $recording): void
    {
        $this->client->index([
            'index' => $this->indexName,
            'id' => $recording->id->toRfc4122(),
            'body' => [
                'title' => $recording->title,
                'transcription' => $recording->transcription,
                'owner_id' => $recording->ownerId->toRfc4122(),
                'status' => $recording->status->value,
                'created_at' => $recording->createdAt->format('c'),
            ],
        ]);
    }

    public function remove(string $id): void
    {
        try {
            $this->client->delete([
                'index' => $this->indexName,
                'id' => $id,
            ]);
        } catch (ClientResponseException $e) {
            if ($e->getResponse()->getStatusCode() !== 404) { throw $e; }
        }
    }
}
