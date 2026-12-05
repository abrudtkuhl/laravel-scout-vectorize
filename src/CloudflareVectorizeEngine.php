<?php

namespace CloudflareVectorize;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Scout\Builder;
use Laravel\Scout\Engines\Engine;
use LogicException;

class CloudflareVectorizeEngine extends Engine
{
    protected CloudflareVectorizeClient $client;

    protected OpenAIEmbedder $embedder;

    /**
     * @var array<string, mixed>
     */
    protected array $config;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(CloudflareVectorizeClient $client, OpenAIEmbedder $embedder, array $config = [])
    {
        $this->client = $client;
        $this->embedder = $embedder;
        $this->config = $config;
    }

    /**
     * Update the given models in the index.
     *
     * @param  EloquentCollection<int, Model>  $models
     */
    public function update($models): void
    {
        $models = collect($models)->filter()->values();

        if ($models->isEmpty()) {
            return;
        }

        // Each model uses its own Vectorize index, so group mixed collections by
        // index before batching. Scout normally passes a single model class.
        foreach ($models->groupBy(fn (Model $model): string => $this->indexFor($model)) as $index => $group) {
            $client = $this->clientFor((string) $index);

            // Chunk to stay within the embeddings API and Vectorize request limits.
            foreach ($group->chunk(500) as $chunk) {
                $chunk = $chunk->values();

                // Validate IDs before spending embeddings API calls.
                $ids = $chunk->map(fn (Model $model): string => $this->vectorIdFor($model))->all();

                $vectors = $this->embedder->embedMany(
                    $chunk->map(static fn (Model $model): array => $model->toSearchableArray())->all()
                );

                $payload = [];

                foreach ($chunk as $position => $model) {
                    $vector = [
                        'id' => $ids[$position],
                        'values' => array_values($vectors[$position]),
                    ];

                    $metadata = $this->metadataFor($model);

                    if ($metadata !== []) {
                        $vector['metadata'] = $metadata;
                    }

                    $payload[] = $vector;
                }

                $client->upsertVectors($payload);
            }
        }
    }

    /**
     * Remove the given models from the index.
     *
     * @param  EloquentCollection<int, Model>  $models
     */
    public function delete($models): void
    {
        $models = collect($models)->filter()->values();

        if ($models->isEmpty()) {
            return;
        }

        foreach ($models->groupBy(fn (Model $model): string => $this->indexFor($model)) as $index => $group) {
            $ids = $group
                ->map(fn (Model $model): string => $this->vectorIdFor($model))
                ->values()
                ->all();

            $client = $this->clientFor((string) $index);

            foreach (array_chunk($ids, 1000) as $chunk) {
                $client->deleteVectors($chunk);
            }
        }
    }

    /**
     * Perform the given search on the engine.
     *
     * @return array{count?: int, matches?: array<int, array<string, mixed>>}
     */
    public function search(Builder $builder): array
    {
        $query = trim((string) $builder->query);

        if ($query === '') {
            return ['count' => 0, 'matches' => []];
        }

        return $this->clientFor($this->indexFor($builder->model, $builder->index))->query(
            $this->embedder->embed($query),
            $this->queryOptions($builder)
        );
    }

    /**
     * Perform the given search on the engine.
     *
     * @return LengthAwarePaginator<int, Model>
     */
    public function paginate(Builder $builder, $perPage, $page): LengthAwarePaginator
    {
        $perPage = max(1, (int) $perPage);
        $page = max(1, (int) $page);

        // Vectorize has no offset pagination. Fetch up to the maximum topK and
        // slice locally. The total is therefore approximate.
        $topK = min($perPage * $page, $this->maxTopK());
        $paginatedBuilder = clone $builder;
        $paginatedBuilder->take($topK);

        $results = $this->search($paginatedBuilder);
        $models = $this->map($builder, $results, $builder->model);

        $items = $models->slice(($page - 1) * $perPage, $perPage)->values();
        $total = $models->count() + ($models->count() >= $topK ? 1 : 0);

        return new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }

    /**
     * Pluck and return the primary keys of the given results.
     *
     * @param  array{matches?: array<int, array<string, mixed>>}  $results
     * @return Collection<int, string>
     */
    public function mapIds($results): Collection
    {
        return collect($results['matches'] ?? [])
            ->pluck('id')
            ->filter()
            ->map(static fn ($id): string => (string) $id)
            ->values();
    }

    /**
     * Map the given results to instances of the given model.
     *
     * @param  array{matches?: array<int, array<string, mixed>>}  $results
     * @param  Model  $model
     * @return EloquentCollection<int, Model>
     */
    public function map(Builder $builder, $results, $model): EloquentCollection
    {
        $matches = $results['matches'] ?? [];

        if ($matches === []) {
            return $model->newCollection();
        }

        $ids = collect($matches)
            ->pluck('id')
            ->filter()
            ->map(static fn ($id): string => (string) $id)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return $model->newCollection();
        }

        $models = method_exists($model, 'getScoutModelsByIds')
            ? $model->getScoutModelsByIds($builder, $ids)
            : $model->newQuery()->whereIn($model->getKeyName(), $ids)->get();

        $models = $models->keyBy(static fn ($result): string => (string) $result->getScoutKey());

        return $model->newCollection(
            collect($matches)
                ->map(static fn (array $match) => $models->get((string) ($match['id'] ?? '')))
                ->filter()
                ->values()
                ->all()
        );
    }

    /**
     * Get the total count from the raw result.
     *
     * @param  array{count?: int, matches?: array<int, array<string, mixed>>}  $results
     */
    public function getTotalCount($results): int
    {
        return (int) ($results['count'] ?? count($results['matches'] ?? []));
    }

    /**
     * Map the given results to a lazy collection.
     *
     * @param  array{matches?: array<int, array<string, mixed>>}  $results
     * @param  Model  $model
     */
    public function lazyMap(Builder $builder, $results, $model)
    {
        return $this->map($builder, $results, $model)->lazy();
    }

    /**
     * Vectorize has no delete-all operation. Delete and recreate the index.
     *
     * @param  Model  $model
     */
    public function flush($model): void
    {
        throw new LogicException(
            'Cloudflare Vectorize does not support flushing a single model. '.
            'Delete and recreate the model index with the vectorize:index:delete and vectorize:index:create commands.'
        );
    }

    /**
     * Create a search index.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function createIndex($name, array $options = []): array
    {
        return $this->client->createIndex(
            (string) $name,
            (int) ($options['dimensions'] ?? $this->config['embedding_dimensions'] ?? 1536),
            (string) ($options['metric'] ?? 'cosine'),
            $options['description'] ?? null
        );
    }

    /**
     * Delete a search index.
     *
     * @return array<string, mixed>
     */
    public function deleteIndex($name): array
    {
        return $this->client->deleteIndex((string) $name);
    }

    /**
     * Resolve the Vectorize index name for the given model.
     */
    protected function indexFor(Model $model, ?string $index = null): string
    {
        $name = $index ?: (method_exists($model, 'searchableAs')
            ? $model->searchableAs()
            : ($this->config['index_id'] ?? ''));

        // Vectorize index names are kebab-cased: lowercase alphanumeric with hyphens.
        $name = Str::slug((string) $name);

        if ($name === '') {
            throw new InvalidArgumentException(
                'Unable to resolve a Cloudflare Vectorize index name. Define searchableAs() on the model.'
            );
        }

        if (strlen($name) > 64) {
            throw new InvalidArgumentException(
                sprintf('Cloudflare Vectorize index names may not exceed 64 bytes; [%s] is too long.', $name)
            );
        }

        return $name;
    }

    protected function clientFor(string $index): CloudflareVectorizeClient
    {
        return $this->client->forIndex($index);
    }

    /**
     * Resolve the vector ID for the given model. Vectorize limits IDs to 64 bytes.
     */
    protected function vectorIdFor(Model $model): string
    {
        $id = (string) $model->getScoutKey();

        if ($id === '') {
            throw new InvalidArgumentException('A model must have a non-empty Scout key to be indexed.');
        }

        if (strlen($id) > 64) {
            throw new InvalidArgumentException(sprintf(
                'Cloudflare Vectorize vector IDs may not exceed 64 bytes; [%s] is too long.',
                $id
            ));
        }

        return $id;
    }

    /**
     * @return array{topK: int, returnMetadata: string, filter?: array<string, mixed>}
     */
    protected function queryOptions(Builder $builder): array
    {
        $returnMetadata = (string) ($this->config['return_metadata'] ?? 'none');

        if (! in_array($returnMetadata, ['none', 'indexed', 'all'], true)) {
            throw new InvalidArgumentException(
                'The vectorize.return_metadata config value must be one of: none, indexed, all.'
            );
        }

        $topK = (int) ($builder->limit ?: ($this->config['top_k'] ?? 10));
        $topK = max(1, min($topK, $this->maxTopK($returnMetadata)));

        $options = [
            'topK' => $topK,
            'returnMetadata' => $returnMetadata,
        ];

        $filter = $this->buildFilter($builder);

        if ($filter !== []) {
            $options['filter'] = $filter;
        }

        return $options;
    }

    /**
     * Translate Scout where clauses into Vectorize metadata filters.
     *
     * Scout 10 stores wheres as [field => value]; Scout 11 stores a list of
     * ['field' => ..., 'operator' => ..., 'value' => ...] entries.
     *
     * @return array<string, mixed>
     */
    protected function buildFilter(Builder $builder): array
    {
        $filter = [];

        foreach ($builder->wheres as $key => $where) {
            if (is_array($where) && array_key_exists('field', $where)) {
                $field = (string) $where['field'];
                $operator = (string) ($where['operator'] ?? '=');
                $value = $where['value'] ?? null;
            } else {
                $field = (string) $key;
                $operator = '=';
                $value = $where;
            }

            if ($field === '' || str_starts_with($field, '__')) {
                continue;
            }

            $filter[$field] = match ($operator) {
                '=' => $value,
                '!=' => ['$ne' => $value],
                '<>' => ['$ne' => $value],
                '>' => ['$gt' => $value],
                '>=' => ['$gte' => $value],
                '<' => ['$lt' => $value],
                '<=' => ['$lte' => $value],
                'in' => ['$in' => $this->whereValues($value)],
                'not in' => ['$nin' => $this->whereValues($value)],
                default => throw new InvalidArgumentException(
                    sprintf('Cloudflare Vectorize does not support the [%s] where operator.', $operator)
                ),
            };
        }

        foreach ($builder->whereIns as $field => $values) {
            $filter[(string) $field] = ['$in' => array_values($values)];
        }

        foreach ($builder->whereNotIns as $field => $values) {
            $filter[(string) $field] = ['$nin' => array_values($values)];
        }

        return $filter;
    }

    /**
     * @return array<int, mixed>
     */
    protected function whereValues(mixed $value): array
    {
        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        }

        return array_values(is_array($value) ? $value : [$value]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function metadataFor(Model $model): array
    {
        $metadata = [
            'id' => (string) $model->getScoutKey(),
        ];

        if (! method_exists($model, 'scoutMetadata')) {
            return $metadata;
        }

        foreach ($model->scoutMetadata() as $key => $value) {
            if (
                ! is_string($key)
                || $key === ''
                || $key === 'id'
                || strlen($key) > 512
                || str_contains($key, '.')
                || str_contains($key, '"')
                || str_starts_with($key, '$')
            ) {
                continue;
            }

            if (is_scalar($value) || $value === null) {
                $metadata[$key] = $value;
            }
        }

        return $metadata;
    }

    protected function maxTopK(?string $returnMetadata = null): int
    {
        $returnMetadata ??= (string) ($this->config['return_metadata'] ?? 'none');

        return $returnMetadata === 'all' ? 50 : 100;
    }
}
