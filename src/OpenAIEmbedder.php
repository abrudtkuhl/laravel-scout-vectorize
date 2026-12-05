<?php

namespace CloudflareVectorize;

use InvalidArgumentException;
use OpenAI;

class OpenAIEmbedder
{
    protected ?object $client;

    protected string $apiKey;

    protected string $model;

    protected ?int $dimensions;

    public function __construct(
        string $apiKey,
        string $model = 'text-embedding-3-small',
        ?int $dimensions = null,
        ?object $client = null
    ) {
        $this->apiKey = $apiKey;
        $this->client = $client;
        $this->model = $model;
        $this->dimensions = $dimensions;
    }

    /**
     * Generate an embedding for a single string or searchable array.
     *
     * @param  array<string, mixed>|string  $data
     * @return array<int, float>
     */
    public function embed(array|string $data): array
    {
        return $this->embedMany([$data])[0];
    }

    /**
     * Generate embeddings for many strings or searchable arrays.
     *
     * @param  array<int, array<string, mixed>|string>  $inputs
     * @return array<int, array<int, float>>
     */
    public function embedMany(array $inputs): array
    {
        if ($inputs === []) {
            return [];
        }

        $payload = [
            'model' => $this->model,
            'input' => array_map(fn (array|string $input): string => $this->toText($input), $inputs),
        ];

        foreach ($payload['input'] as $index => $text) {
            if ($text === '') {
                throw new InvalidArgumentException(sprintf(
                    'Cannot generate an embedding for an empty input at index %d. Ensure toSearchableArray() returns searchable text.',
                    $index
                ));
            }
        }

        if ($this->dimensions !== null) {
            $payload['dimensions'] = $this->dimensions;
        }

        $response = $this->client()->embeddings()->create($payload);

        return array_map(
            static fn (object $embedding): array => $embedding->embedding,
            $response->embeddings
        );
    }

    /**
     * Resolve the OpenAI client on first use so that the package can be
     * installed without credentials configured.
     */
    protected function client(): object
    {
        if ($this->client === null) {
            if ($this->apiKey === '') {
                throw new InvalidArgumentException('An OpenAI API key is required to generate embeddings.');
            }

            $this->client = OpenAI::client($this->apiKey);
        }

        return $this->client;
    }

    /**
     * Flatten a searchable array into a single string for the embeddings API.
     *
     * @param  array<string, mixed>|string  $data
     */
    public function toText(array|string $data): string
    {
        if (is_string($data)) {
            return trim($data);
        }

        $parts = [];

        array_walk_recursive($data, static function ($value) use (&$parts): void {
            if (! is_scalar($value)) {
                return;
            }

            if ($value === '') {
                return;
            }

            if (is_bool($value)) {
                $parts[] = $value ? 'true' : 'false';

                return;
            }

            $parts[] = (string) $value;
        });

        return trim(implode(' ', $parts));
    }
}
