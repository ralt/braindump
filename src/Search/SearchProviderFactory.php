<?php

namespace App\Search;

use App\Database\RecordingCommands;
use Elastic\Elasticsearch\ClientBuilder;

class SearchProviderFactory
{
    public function __construct(
        private RecordingCommands $recordings,
        private string $searchProvider,
        private string $openSearchUrl,
        private string $openSearchIndex,
    ) {}

    public function create(): SearchProviderInterface
    {
        return match ($this->searchProvider) {
            'opensearch' => $this->createOpenSearchProvider(),
            default => $this->createDefaultProvider(),
        };
    }

    private function createDefaultProvider(): SearchProviderInterface
    {
        return new PostgresSearchProvider($this->recordings);
    }

    private function createOpenSearchProvider(): OpenSearchProvider
    {
        $client = ClientBuilder::create()
            ->setHosts([$this->openSearchUrl])
            ->setHttpClientOptions(['timeout' => 60])
            ->build();

        return new OpenSearchProvider($client, $this->recordings, $this->openSearchIndex);
    }
}
