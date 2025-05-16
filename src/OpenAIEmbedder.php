<?php

namespace CloudflareVectorize;

use OpenAI;

class OpenAIEmbedder
{
    protected $client;

    public function __construct(string $apiKey)
    {
        $this->client = OpenAI::client($apiKey);
    }

    public function embed(array $data): array
    {
        $text = implode(' ', array_values($data));

        $response = $this->client->embeddings()->create([
            'model' => 'text-embedding-3-small',
            'input' => $text,
        ]);

        return $response->embeddings[0]->embedding;
    }
}