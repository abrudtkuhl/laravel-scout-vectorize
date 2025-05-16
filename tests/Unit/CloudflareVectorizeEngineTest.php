<?php

use CloudflareVectorize\CloudflareVectorizeEngine;
use CloudflareVectorize\CloudflareVectorizeClient;
use CloudflareVectorize\OpenAIEmbedder;
use Laravel\Scout\Builder;
use Illuminate\Database\Eloquent\Model;

class SearchableModel extends Model
{
    public function getScoutKey()
    {
        return 'model-1';
    }
    
    public function toSearchableArray()
    {
        return [
            'title' => 'Test Title',
            'content' => 'Test Content',
        ];
    }
}

test('engine updates models correctly', function () {
    $model = new SearchableModel();
    
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);
    
    $vector = [0.1, 0.2, 0.3];
    
    $embedder->shouldReceive('embed')
        ->once()
        ->with($model->toSearchableArray())
        ->andReturn($vector);
    
    $client->shouldReceive('upsertVector')
        ->once()
        ->with($model->getScoutKey(), $vector, ['id' => $model->getScoutKey()])
        ->andReturn(true);
    
    $engine = new CloudflareVectorizeEngine($client, $embedder);
    
    $engine->update(collect([$model]));
});

test('engine deletes models correctly', function () {
    $model = new SearchableModel();
    
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);
    
    $client->shouldReceive('deleteVector')
        ->once()
        ->with($model->getScoutKey())
        ->andReturn(true);
    
    $engine = new CloudflareVectorizeEngine($client, $embedder);
    
    $engine->delete(collect([$model]));
});

test('engine search models correctly', function () {
    $builder = Mockery::mock(Builder::class);
    $builder->query = 'test query';
    
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);
    
    $vector = [0.1, 0.2, 0.3];
    $searchResults = [
        'matches' => [
            [
                'id' => 'model-1',
                'score' => 0.95,
                'metadata' => ['id' => 'model-1']
            ]
        ]
    ];
    
    $embedder->shouldReceive('embed')
        ->once()
        ->with(['query' => 'test query'])
        ->andReturn($vector);
    
    $client->shouldReceive('searchVectors')
        ->once()
        ->with($vector)
        ->andReturn($searchResults);
    
    $engine = new CloudflareVectorizeEngine($client, $embedder);
    
    $results = $engine->search($builder);
    
    expect($results)->toBe($searchResults);
});

test('engine maps results correctly', function () {
    $model = new SearchableModel();
    $model->id = 'model-1';
    
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);
    
    $builder = Mockery::mock(Builder::class);
    
    $searchResults = [
        'matches' => [
            [
                'id' => 'model-1',
                'score' => 0.95,
                'metadata' => ['id' => 'model-1']
            ]
        ]
    ];
    
    $modelClass = Mockery::mock(get_class($model));
    $modelClass->shouldReceive('find')
        ->once()
        ->with('model-1')
        ->andReturn($model);
    
    $engine = new CloudflareVectorizeEngine($client, $embedder);
    
    $mappedResults = $engine->map($builder, $searchResults, $modelClass);
    
    expect($mappedResults->count())->toBe(1);
}); 