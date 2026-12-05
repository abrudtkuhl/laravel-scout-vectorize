<?php

use CloudflareVectorize\CloudflareVectorizeClient;
use CloudflareVectorize\OpenAIEmbedder;

test('the add command embeds text and upserts a vector', function () {
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);

    $embedder->shouldReceive('embed')
        ->once()
        ->with('hello world')
        ->andReturn([0.1, 0.2]);

    $client->shouldReceive('upsertVector')
        ->once()
        ->with('doc-1', [0.1, 0.2], ['source' => 'test'])
        ->andReturn(['mutationId' => 'mutation-1']);

    $this->app->instance(CloudflareVectorizeClient::class, $client);
    $this->app->instance(OpenAIEmbedder::class, $embedder);

    $this->artisan('vectorize:doc:add', [
        'id' => 'doc-1',
        '--text' => 'hello world',
        '--meta' => '{"source":"test"}',
    ])
        ->expectsOutputToContain('queued for upsert')
        ->assertSuccessful();
});

test('the add command can target a specific index', function () {
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);

    $client->shouldReceive('forIndex')->once()->with('posts')->andReturnSelf();
    $client->shouldReceive('upsertVector')
        ->once()
        ->with('doc-1', [0.1], [])
        ->andReturn([]);

    $this->app->instance(CloudflareVectorizeClient::class, $client);
    $this->app->instance(OpenAIEmbedder::class, $embedder);

    $this->artisan('vectorize:doc:add', [
        'id' => 'doc-1',
        '--embedding' => '0.1',
        '--index' => 'posts',
    ])->assertSuccessful();
});

test('the add command accepts a raw embedding', function () {
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);

    $client->shouldReceive('upsertVector')
        ->once()
        ->with('doc-1', [0.1, 0.2], [])
        ->andReturn([]);

    $this->app->instance(CloudflareVectorizeClient::class, $client);
    $this->app->instance(OpenAIEmbedder::class, $embedder);

    $this->artisan('vectorize:doc:add', [
        'id' => 'doc-1',
        '--embedding' => '0.1, 0.2',
    ])->assertSuccessful();
});

test('the add command fails without text or an embedding', function () {
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);

    $this->app->instance(CloudflareVectorizeClient::class, $client);
    $this->app->instance(OpenAIEmbedder::class, $embedder);

    $this->artisan('vectorize:doc:add', ['id' => 'doc-1'])
        ->expectsOutputToContain('Provide either --text or --embedding')
        ->assertFailed();
});

test('the delete command deletes a vector', function () {
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);

    $client->shouldReceive('deleteVector')
        ->once()
        ->with('doc-1')
        ->andReturn(['mutationId' => 'mutation-2']);

    $this->app->instance(CloudflareVectorizeClient::class, $client);
    $this->app->instance(OpenAIEmbedder::class, $embedder);

    $this->artisan('vectorize:doc:delete', ['id' => 'doc-1'])
        ->expectsOutputToContain('queued for deletion')
        ->assertSuccessful();
});

test('the search command queries with a raw embedding', function () {
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);

    $client->shouldReceive('query')
        ->once()
        ->with([0.1, 0.2], [
            'topK' => 2,
            'returnMetadata' => 'none',
        ])
        ->andReturn([
            'count' => 1,
            'matches' => [['id' => 'doc-1', 'score' => 0.9]],
        ]);

    $this->app->instance(CloudflareVectorizeClient::class, $client);
    $this->app->instance(OpenAIEmbedder::class, $embedder);

    $this->artisan('vectorize:doc:search', [
        '--embedding' => '0.1,0.2',
        '--top-k' => 2,
        '--metadata' => 'none',
    ])
        ->expectsOutputToContain('Found 1 match')
        ->assertSuccessful();
});

test('the search command embeds a text query and applies a filter', function () {
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);

    $embedder->shouldReceive('embed')
        ->once()
        ->with('hello')
        ->andReturn([0.1]);

    $client->shouldReceive('query')
        ->once()
        ->with([0.1], [
            'topK' => 5,
            'returnMetadata' => 'all',
            'filter' => ['category' => 'news'],
        ])
        ->andReturn(['count' => 0, 'matches' => []]);

    $this->app->instance(CloudflareVectorizeClient::class, $client);
    $this->app->instance(OpenAIEmbedder::class, $embedder);

    $this->artisan('vectorize:doc:search', [
        'query' => 'hello',
        '--filter' => '{"category":"news"}',
    ])
        ->expectsOutputToContain('No matches found')
        ->assertSuccessful();
});

test('the create index command passes dimensions and metric', function () {
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);

    $client->shouldReceive('createIndex')
        ->once()
        ->with('posts', 768, 'euclidean', 'Posts')
        ->andReturn([
            'name' => 'posts',
            'config' => ['dimensions' => 768, 'metric' => 'euclidean'],
        ]);

    $this->app->instance(CloudflareVectorizeClient::class, $client);
    $this->app->instance(OpenAIEmbedder::class, $embedder);

    $this->artisan('vectorize:index:create', [
        'name' => 'posts',
        '--dimensions' => 768,
        '--metric' => 'euclidean',
        '--description' => 'Posts',
    ])
        ->expectsOutputToContain('Index [posts] created')
        ->assertSuccessful();
});

test('the delete index command requires force or confirmation', function () {
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);

    $client->shouldReceive('deleteIndex')
        ->once()
        ->with('posts')
        ->andReturn([]);

    $this->app->instance(CloudflareVectorizeClient::class, $client);
    $this->app->instance(OpenAIEmbedder::class, $embedder);

    $this->artisan('vectorize:index:delete', [
        'name' => 'posts',
        '--force' => true,
    ])
        ->expectsOutputToContain('Index [posts] deleted')
        ->assertSuccessful();
});
