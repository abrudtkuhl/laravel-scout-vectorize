<?php

namespace CloudflareVectorize;

use GuzzleHttp\Client;

class CloudflareVectorizeClient
{
    protected $client;
    protected $baseUri;
    protected $token;

    public function __construct(array $config, ?Client $client = null)
    {
        $this->baseUri = "https://api.cloudflare.com/client/v4/accounts/{$config['account_id']}/vectorize/indexes/{$config['index_id']}/";
        $this->token = $config['api_token'];

        $this->client = $client ?: new Client([
            'base_uri' => $this->baseUri,
        ]);
    }

    public function upsertVector(string $id, array $vector, array $metadata = [])
    {
        return $this->client->post('vectors/upsert', [
            'headers' => $this->headers(),
            'json' => [[
                'id' => $id,
                'values' => $vector,
                'metadata' => $metadata,
            ]]
        ]);
    }

    public function deleteVector(string $id)
    {
        return $this->client->post('vectors/delete', [
            'headers' => $this->headers(),
            'json' => ['ids' => [$id]]
        ]);
    }

    public function searchVectors(array $vector, int $topK = 10)
    {
        $response = $this->client->post('vectors/search', [
            'headers' => $this->headers(),
            'json' => [
                'vector' => $vector,
                'top_k' => $topK,
                'include_metadata' => true,
            ]
        ]);
        return json_decode($response->getBody()->getContents(), true);
    }

    protected function headers(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->token,
            'Content-Type' => 'application/json'
        ];
    }
    
    // Added for testing
    public function getClient()
    {
        return $this->client;
    }
    
    // Added for testing
    public function setClient(Client $client)
    {
        $this->client = $client;
        return $this;
    }
}