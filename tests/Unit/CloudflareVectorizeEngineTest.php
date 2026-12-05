<?php

use CloudflareVectorize\CloudflareVectorizeClient;
use CloudflareVectorize\CloudflareVectorizeEngine;
use CloudflareVectorize\OpenAIEmbedder;
use CloudflareVectorize\Tests\Fixtures\TestPost;
use CloudflareVectorize\Tests\Fixtures\TestStringPost;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Scout\Builder;

beforeEach(function () {
    Schema::create('test_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
        $table->text('body')->nullable();
    });
});

afterEach(function () {
    Schema::dropIfExists('test_posts');
});

function vectorizeEngineMocks(): array
{
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $client->shouldReceive('forIndex')->andReturnSelf();

    return [
        $client,
        Mockery::mock(OpenAIEmbedder::class),
    ];
}

test('it upserts models into the model index', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    $model = new TestPost(['id' => 1, 'title' => 'Hello', 'body' => 'World']);

    $embedder->shouldReceive('embedMany')
        ->once()
        ->with([['title' => 'Hello', 'body' => 'World']])
        ->andReturn([[0.1, 0.2]]);

    $client->shouldReceive('upsertVectors')
        ->once()
        ->with([[
            'id' => '1',
            'values' => [0.1, 0.2],
            'metadata' => ['id' => '1'],
        ]]);

    $engine = new CloudflareVectorizeEngine($client, $embedder);

    $engine->update(collect([$model]));
});

test('it includes scout metadata in upserted vectors', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    $model = new TestPost(['id' => 1, 'title' => 'Hello', 'body' => 'World']);
    $model->metadata = [
        'category' => 'news',
        'published' => true,
        'nested' => ['ignored'],
        'invalid.key' => 'ignored',
    ];

    $embedder->shouldReceive('embedMany')->once()->andReturn([[0.1]]);

    $client->shouldReceive('upsertVectors')
        ->once()
        ->with([[
            'id' => '1',
            'values' => [0.1],
            'metadata' => [
                'id' => '1',
                'category' => 'news',
                'published' => true,
            ],
        ]]);

    $engine = new CloudflareVectorizeEngine($client, $embedder);

    $engine->update(collect([$model]));
});

test('it rejects vector ids longer than 64 bytes', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    $model = new TestStringPost(['id' => str_repeat('a', 65), 'title' => 'Too long']);

    $engine = new CloudflareVectorizeEngine($client, $embedder);

    expect(fn () => $engine->update(collect([$model])))
        ->toThrow(InvalidArgumentException::class, '64 bytes');
});

test('it deletes models in batches from the model index', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    $models = collect([
        new TestPost(['id' => 1]),
        new TestPost(['id' => 2]),
    ]);

    $client->shouldReceive('deleteVectors')
        ->once()
        ->with(['1', '2']);

    $engine = new CloudflareVectorizeEngine($client, $embedder);

    $engine->delete($models);
});

test('it searches with the configured options', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    $builder = new Builder(new TestPost, 'hello');

    $embedder->shouldReceive('embed')
        ->once()
        ->with('hello')
        ->andReturn([0.1, 0.2]);

    $client->shouldReceive('query')
        ->once()
        ->with([0.1, 0.2], [
            'topK' => 10,
            'returnMetadata' => 'none',
        ])
        ->andReturn(['count' => 1, 'matches' => [['id' => '1']]]);

    $engine = new CloudflareVectorizeEngine($client, $embedder, [
        'top_k' => 10,
        'return_metadata' => 'none',
    ]);

    expect($engine->search($builder))->toBe([
        'count' => 1,
        'matches' => [['id' => '1']],
    ]);
});

test('it honours a custom index on the builder', function () {
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);

    $builder = (new Builder(new TestPost, 'hello'))->within('custom-index');

    $client->shouldReceive('forIndex')->once()->with('custom-index')->andReturnSelf();
    $embedder->shouldReceive('embed')->once()->andReturn([0.1]);
    $client->shouldReceive('query')->once()->andReturn(['count' => 0, 'matches' => []]);

    $engine = new CloudflareVectorizeEngine($client, $embedder);

    $engine->search($builder);
});

test('it slugifies searchableAs into a valid vectorize index name', function () {
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $embedder = Mockery::mock(OpenAIEmbedder::class);

    $client->shouldReceive('forIndex')->once()->with('test-posts')->andReturnSelf();
    $embedder->shouldReceive('embed')->once()->andReturn([0.1]);
    $client->shouldReceive('query')->once()->andReturn(['count' => 0, 'matches' => []]);

    $engine = new CloudflareVectorizeEngine($client, $embedder);

    $engine->search(new Builder(new TestPost, 'hello'));
});

test('it maps legacy scout where clauses to vectorize filters', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    $builder = new Builder(new TestPost, 'hello');
    $builder->wheres = ['category' => 'news'];
    $builder->whereIns = ['tag' => ['laravel', 'php']];
    $builder->whereNotIns = ['status' => ['draft']];
    $builder->take(3);

    $embedder->shouldReceive('embed')->once()->andReturn([0.1, 0.2]);

    $client->shouldReceive('query')
        ->once()
        ->with([0.1, 0.2], [
            'topK' => 3,
            'returnMetadata' => 'none',
            'filter' => [
                'category' => 'news',
                'tag' => ['$in' => ['laravel', 'php']],
                'status' => ['$nin' => ['draft']],
            ],
        ])
        ->andReturn(['count' => 0, 'matches' => []]);

    $engine = new CloudflareVectorizeEngine($client, $embedder, [
        'return_metadata' => 'none',
    ]);

    $engine->search($builder);
});

test('it maps scout 11 where clauses and operators to vectorize filters', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    $builder = new Builder(new TestPost, 'hello');
    $builder->wheres = [
        ['field' => 'category', 'operator' => '=', 'value' => 'news'],
        ['field' => 'price', 'operator' => '>=', 'value' => 10],
        ['field' => 'status', 'operator' => '!=', 'value' => 'draft'],
        ['field' => '__soft_deleted', 'operator' => '=', 'value' => 0],
    ];

    $embedder->shouldReceive('embed')->once()->andReturn([0.1]);

    $client->shouldReceive('query')
        ->once()
        ->with([0.1], [
            'topK' => 10,
            'returnMetadata' => 'none',
            'filter' => [
                'category' => 'news',
                'price' => ['$gte' => 10],
                'status' => ['$ne' => 'draft'],
            ],
        ])
        ->andReturn(['count' => 0, 'matches' => []]);

    $engine = new CloudflareVectorizeEngine($client, $embedder, [
        'return_metadata' => 'none',
    ]);

    $engine->search($builder);
});

test('it maps in and not in operators', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    $builder = new Builder(new TestPost, 'hello');
    $builder->wheres = [
        ['field' => 'category', 'operator' => 'in', 'value' => ['news', 'tech']],
        ['field' => 'status', 'operator' => 'not in', 'value' => ['draft']],
    ];

    $embedder->shouldReceive('embed')->once()->andReturn([0.1]);

    $client->shouldReceive('query')
        ->once()
        ->with([0.1], [
            'topK' => 10,
            'returnMetadata' => 'none',
            'filter' => [
                'category' => ['$in' => ['news', 'tech']],
                'status' => ['$nin' => ['draft']],
            ],
        ])
        ->andReturn(['count' => 0, 'matches' => []]);

    $engine = new CloudflareVectorizeEngine($client, $embedder, ['return_metadata' => 'none']);

    $engine->search($builder);
});

test('it rejects unsupported where operators', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    $builder = new Builder(new TestPost, 'hello');
    $builder->wheres = [
        ['field' => 'title', 'operator' => 'like', 'value' => '%hello%'],
    ];

    $embedder->shouldReceive('embed')->once()->andReturn([0.1]);

    $engine = new CloudflareVectorizeEngine($client, $embedder);

    expect(fn () => $engine->search($builder))
        ->toThrow(InvalidArgumentException::class, 'does not support the [like] where operator');
});

test('it maps results back to models in match order', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    DB::table('test_posts')->insert([
        ['id' => 1, 'title' => 'First', 'body' => 'Body'],
        ['id' => 2, 'title' => 'Second', 'body' => 'Body'],
    ]);

    $results = [
        'count' => 2,
        'matches' => [
            ['id' => '2'],
            ['id' => '1'],
        ],
    ];

    $engine = new CloudflareVectorizeEngine($client, $embedder);

    $mapped = $engine->map(new Builder(new TestPost, 'hello'), $results, new TestPost);

    expect($mapped)->toHaveCount(2)
        ->and($mapped->pluck('id')->all())->toBe([2, 1]);
});

test('it returns ids and total counts from raw results', function () {
    [$client, $embedder] = vectorizeEngineMocks();
    $engine = new CloudflareVectorizeEngine($client, $embedder);

    expect($engine->mapIds([
        'matches' => [['id' => 'a'], ['id' => 'b']],
    ])->all())->toBe(['a', 'b']);

    expect($engine->getTotalCount(['count' => 12]))->toBe(12)
        ->and($engine->getTotalCount(['matches' => [['id' => 'a']]]))->toBe(1);
});

test('it paginates by fetching and slicing results', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    DB::table('test_posts')->insert([
        ['id' => 1, 'title' => 'First', 'body' => 'Body'],
        ['id' => 2, 'title' => 'Second', 'body' => 'Body'],
    ]);

    $builder = new Builder(new TestPost, 'hello');

    $embedder->shouldReceive('embed')->once()->andReturn([0.1]);

    $client->shouldReceive('query')
        ->once()
        ->with([0.1], [
            'topK' => 2,
            'returnMetadata' => 'none',
        ])
        ->andReturn([
            'count' => 2,
            'matches' => [['id' => '1'], ['id' => '2']],
        ]);

    $engine = new CloudflareVectorizeEngine($client, $embedder, [
        'return_metadata' => 'none',
    ]);

    $paginator = $engine->paginate($builder, 2, 1);

    expect($paginator->items())->toHaveCount(2)
        ->and($paginator->total())->toBe(3)
        ->and($paginator->hasMorePages())->toBeTrue();
});

test('it paginates later pages without double counting the offset', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    DB::table('test_posts')->insert([
        ['id' => 1, 'title' => 'First', 'body' => 'Body'],
        ['id' => 2, 'title' => 'Second', 'body' => 'Body'],
        ['id' => 3, 'title' => 'Third', 'body' => 'Body'],
        ['id' => 4, 'title' => 'Fourth', 'body' => 'Body'],
    ]);

    $builder = new Builder(new TestPost, 'hello');

    $embedder->shouldReceive('embed')->once()->andReturn([0.1]);

    $client->shouldReceive('query')
        ->once()
        ->with([0.1], [
            'topK' => 4,
            'returnMetadata' => 'none',
        ])
        ->andReturn([
            'count' => 4,
            'matches' => [['id' => '1'], ['id' => '2'], ['id' => '3'], ['id' => '4']],
        ]);

    $engine = new CloudflareVectorizeEngine($client, $embedder, [
        'return_metadata' => 'none',
    ]);

    $paginator = $engine->paginate($builder, 2, 2);

    expect($paginator->items())->toHaveCount(2)
        ->and(collect($paginator->items())->pluck('id')->all())->toBe([3, 4])
        ->and($paginator->total())->toBe(5);
});

test('it delegates index management to the client', function () {
    [$client, $embedder] = vectorizeEngineMocks();

    $client->shouldReceive('createIndex')
        ->once()
        ->with('posts', 1536, 'cosine', null)
        ->andReturn(['name' => 'posts']);

    $client->shouldReceive('deleteIndex')
        ->once()
        ->with('posts')
        ->andReturn([]);

    $engine = new CloudflareVectorizeEngine($client, $embedder);

    expect($engine->createIndex('posts'))->toBe(['name' => 'posts']);
    expect($engine->deleteIndex('posts'))->toBe([]);
});

test('it refuses to flush because vectorize has no scoped delete', function () {
    [$client, $embedder] = vectorizeEngineMocks();
    $engine = new CloudflareVectorizeEngine($client, $embedder);

    expect(fn () => $engine->flush(new TestPost))
        ->toThrow(LogicException::class, 'does not support flushing');
});
