<?php

namespace CloudflareVectorize;

use Laravel\Scout\Builder;
use Laravel\Scout\Engines\Engine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Collect;

class CloudflareVectorizeEngine extends Engine
{
    protected $client;
    protected $embedder;

    public function __construct(CloudflareVectorizeClient $client, OpenAIEmbedder $embedder)
    {
        $this->client = $client;
        $this->embedder = $embedder;
    }

    public function update($models)
    {
        foreach ($models as $model) {
            $vector = $this->embedder->embed($model->toSearchableArray());
            $this->client->upsertVector($model->getScoutKey(), $vector, ['id' => $model->getScoutKey()]);
        }
    }

    public function delete($models)
    {
        foreach ($models as $model) {
            $this->client->deleteVector($model->getScoutKey());
        }
    }

    public function search($builder)
    {
        $queryVector = $this->embedder->embed(['query' => $builder->query]);
        return $this->client->searchVectors($queryVector);
    }

    public function map(Builder $builder, $results, $model)
    {
        return collect($results['matches'] ?? [])->map(function ($hit) use ($model) {
            return $model->find($hit['metadata']['id']);
        });
    }

    public function paginate($builder, $perPage, $page)
    {
        return $this->search($builder); // fallback, not paginating Cloudflare Vectorize
    }

    public function mapIds($results)
    {
        return collect($results['matches'])->pluck('metadata.id');
    }

    public function getTotalCount($results)
    {
        return count($results['matches'] ?? []);
    }

    public function flush($model)
    {
        // Optional: delete all for model class (not supported natively)
    }

    public function lazyMap(Builder $builder, $results, $model)
    {
        return $this->map($builder, $results, $model);
    }

    public function createIndex($name, array $options = [])
    {
        // Cloudflare Vectorize indexes are created through the Cloudflare dashboard
        // or API, not through this driver
    }

    public function deleteIndex($name)
    {
        // Cloudflare Vectorize indexes are deleted through the Cloudflare dashboard
        // or API, not through this driver
    }
}