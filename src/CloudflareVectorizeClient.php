<?php

namespace CloudflareVectorize;

use CloudflareVectorize\Exceptions\VectorizeException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

class CloudflareVectorizeClient
{
    protected Client $client;

    protected string $accountId;

    protected string $indexId;

    protected string $token;

    public function __construct(array $config, ?Client $client = null)
    {
        $this->accountId = (string) ($config['account_id'] ?? '');
        $this->indexId = (string) ($config['index_id'] ?? '');
        $this->token = (string) ($config['api_token'] ?? '');

        $baseUri = $config['base_uri'] ?? sprintf(
            'https://api.cloudflare.com/client/v4/accounts/%s/vectorize/v2/indexes/',
            $this->accountId
        );

        $this->client = $client ?: new Client([
            'base_uri' => rtrim($baseUri, '/').'/',
            'timeout' => (float) ($config['timeout'] ?? 30),
            'http_errors' => false,
        ]);
    }

    /**
     * Return a client bound to a different Vectorize index.
     */
    public function forIndex(string $index): static
    {
        $clone = clone $this;
        $clone->indexId = $this->assertIndexName($index);

        return $clone;
    }

    /**
     * Upsert one or more vectors. Vectorize accepts newline-delimited JSON.
     *
     * @param  array<int, array{id: string, values: array<int, float|int>, metadata?: array}>  $vectors
     * @return array<string, mixed>
     */
    public function upsertVectors(array $vectors): array
    {
        if ($vectors === []) {
            return [];
        }

        $body = implode("\n", array_map(
            static fn (array $vector): string => json_encode($vector, JSON_THROW_ON_ERROR),
            array_values($vectors)
        ))."\n";

        $response = $this->request('POST', $this->indexPath('upsert'), [
            'headers' => array_merge($this->headers(), [
                'Content-Type' => 'application/x-ndjson',
            ]),
            'body' => $body,
        ]);

        return $response['result'] ?? [];
    }

    /**
     * @param  array<int, float|int>  $vector
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public function upsertVector(string $id, array $vector, array $metadata = []): array
    {
        $payload = [
            'id' => $id,
            'values' => array_values($vector),
        ];

        if ($metadata !== []) {
            $payload['metadata'] = $metadata;
        }

        return $this->upsertVectors([$payload]);
    }

    /**
     * @param  array<int, string>  $ids
     * @return array<string, mixed>
     */
    public function deleteVectors(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $response = $this->request('POST', $this->indexPath('delete_by_ids'), [
            'json' => ['ids' => array_values(array_map('strval', $ids))],
        ]);

        return $response['result'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteVector(string $id): array
    {
        return $this->deleteVectors([$id]);
    }

    /**
     * Query the index for vectors closest to the given vector.
     *
     * @param  array<int, float|int>  $vector
     * @param  array{topK?: int, returnMetadata?: string, returnValues?: bool, filter?: array}  $options
     * @return array{count?: int, matches?: array<int, array<string, mixed>>}
     */
    public function query(array $vector, array $options = []): array
    {
        $payload = array_merge([
            'vector' => array_values($vector),
            'topK' => 10,
            'returnMetadata' => 'none',
        ], $options);

        $response = $this->request('POST', $this->indexPath('query'), [
            'json' => $payload,
        ]);

        return $response['result'] ?? ['count' => 0, 'matches' => []];
    }

    /**
     * @return array{count?: int, totalCount?: int, isTruncated?: bool, nextCursor?: string, vectors?: array<int, array{id: string}>}
     */
    public function listVectors(int $count = 1000, ?string $cursor = null): array
    {
        $query = ['count' => max(1, min($count, 1000))];

        if ($cursor !== null && $cursor !== '') {
            $query['cursor'] = $cursor;
        }

        $response = $this->request('GET', $this->indexPath('list'), [
            'query' => $query,
        ]);

        return $response['result'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function createIndex(
        string $name,
        int $dimensions = 1536,
        string $metric = 'cosine',
        ?string $description = null
    ): array {
        $name = $this->assertIndexName($name);

        $payload = [
            'name' => $name,
            'config' => [
                'dimensions' => $dimensions,
                'metric' => $metric,
            ],
        ];

        if ($description !== null && $description !== '') {
            $payload['description'] = $description;
        }

        $response = $this->request('POST', '', ['json' => $payload]);

        return $response['result'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteIndex(string $name): array
    {
        $response = $this->request('DELETE', $this->assertIndexName($name));

        return $response['result'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function describeIndex(?string $name = null): array
    {
        $name = $this->assertIndexName($name ?: $this->indexId);

        $response = $this->request('GET', $name);

        return $response['result'] ?? [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listIndexes(): array
    {
        $response = $this->request('GET', '');

        return $response['result'] ?? [];
    }

    protected function indexPath(string $suffix = ''): string
    {
        if ($this->indexId === '') {
            throw new VectorizeException('A vectorize.index_id (index name) is required for this operation.');
        }

        $index = $this->assertIndexName($this->indexId);

        return $suffix === '' ? $index : $index.'/'.$suffix;
    }

    /**
     * Validate a Cloudflare Vectorize index name.
     */
    protected function assertIndexName(string $name): string
    {
        if (
            $name === ''
            || strlen($name) > 64
            || preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $name) !== 1
        ) {
            throw new VectorizeException(sprintf(
                'Invalid Cloudflare Vectorize index name [%s]. Use lowercase letters, numbers and hyphens (max 64 bytes).',
                $name
            ));
        }

        return $name;
    }

    /**
     * @return array<string, string>
     */
    protected function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->token,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function request(string $method, string $uri, array $options = []): array
    {
        if ($this->accountId === '' || $this->token === '') {
            throw new VectorizeException(
                'Cloudflare Vectorize requires the account_id and api_token configuration values.'
            );
        }

        try {
            $response = $this->client->request($method, $uri, $options);
        } catch (GuzzleException $exception) {
            throw new VectorizeException(
                'Cloudflare Vectorize request failed: '.$exception->getMessage(),
                0,
                $exception
            );
        }

        $status = $response->getStatusCode();
        $body = (string) $response->getBody();
        $data = $body === '' ? [] : json_decode($body, true);

        if (! is_array($data)) {
            throw new VectorizeException(
                sprintf('Cloudflare Vectorize returned an invalid JSON response (HTTP %d).', $status)
            );
        }

        if ($status < 200 || $status >= 300 || ($data['success'] ?? true) === false) {
            throw new VectorizeException(sprintf(
                'Cloudflare Vectorize API error (HTTP %d): %s',
                $status,
                $this->errorMessage($data, $body)
            ));
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function errorMessage(array $data, string $fallback): string
    {
        $messages = [];
        $errors = $data['errors'] ?? [];

        if (! is_array($errors)) {
            return $fallback;
        }

        foreach ($errors as $error) {
            if (is_array($error) && isset($error['message'])) {
                $messages[] = (string) $error['message'];
            }
        }

        return $messages === [] ? $fallback : implode('; ', $messages);
    }
}
