<?php

namespace CloudflareVectorize\Console\Concerns;

use CloudflareVectorize\OpenAIEmbedder;
use InvalidArgumentException;

trait ResolvesEmbeddings
{
    /**
     * @return array<int, float>|null
     */
    protected function resolveEmbedding(
        OpenAIEmbedder $embedder,
        ?string $embeddingOption,
        ?string $textOption
    ): ?array {
        if ($embeddingOption !== null && trim($embeddingOption) !== '') {
            $values = array_values(array_filter(
                array_map('trim', explode(',', $embeddingOption)),
                static fn (string $value): bool => $value !== ''
            ));

            if ($values === []) {
                return null;
            }

            foreach ($values as $value) {
                if (! is_numeric($value)) {
                    throw new InvalidArgumentException('The embedding option must be a comma-separated list of numbers.');
                }
            }

            return array_map('floatval', $values);
        }

        if ($textOption !== null && trim($textOption) !== '') {
            return $embedder->embed($textOption);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeJsonOption(?string $value, string $name): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            throw new InvalidArgumentException(sprintf('The %s option must be valid JSON.', $name));
        }

        return $decoded;
    }
}
