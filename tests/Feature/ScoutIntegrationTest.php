<?php

use CloudflareVectorize\CloudflareVectorizeClient;
use CloudflareVectorize\OpenAIEmbedder;
use CloudflareVectorize\Tests\Fixtures\TestPost;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::create('test_posts', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
        $table->text('body')->nullable();
    });

    DB::table('test_posts')->insert([
        ['id' => 1, 'title' => 'First', 'body' => 'Body'],
        ['id' => 2, 'title' => 'Second', 'body' => 'Body'],
    ]);

    config(['scout.driver' => 'cloudflare-vectorize']);
});

afterEach(function () {
    Schema::dropIfExists('test_posts');
});

function bindScoutVectorizeMocks(array $matches = [['id' => '2'], ['id' => '1']]): void
{
    $client = Mockery::mock(CloudflareVectorizeClient::class);
    $client->shouldReceive('forIndex')->andReturnSelf();
    $client->shouldReceive('query')->andReturn([
        'count' => count($matches),
        'matches' => $matches,
    ]);

    $embedder = Mockery::mock(OpenAIEmbedder::class);
    $embedder->shouldReceive('embed')->andReturn([0.1, 0.2]);

    app()->instance(CloudflareVectorizeClient::class, $client);
    app()->instance(OpenAIEmbedder::class, $embedder);
}

test('it searches and maps models through scout', function () {
    bindScoutVectorizeMocks();

    $results = TestPost::search('hello')->take(5)->get();

    expect($results)->toHaveCount(2)
        ->and($results->pluck('id')->all())->toBe([2, 1]);
});

test('it returns matching keys through scout', function () {
    bindScoutVectorizeMocks();

    expect(TestPost::search('hello')->keys()->all())->toBe(['2', '1']);
});

test('it returns the raw vectorize response through scout', function () {
    bindScoutVectorizeMocks();

    expect(TestPost::search('hello')->raw())->toBe([
        'count' => 2,
        'matches' => [['id' => '2'], ['id' => '1']],
    ]);
});

test('it refuses to remove all models from search', function () {
    bindScoutVectorizeMocks();

    expect(fn () => TestPost::removeAllFromSearch())
        ->toThrow(LogicException::class, 'does not support flushing');
});
