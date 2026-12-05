<?php

use CloudflareVectorize\CloudflareVectorizeEngine;
use CloudflareVectorize\CloudflareVectorizeServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use Laravel\Scout\EngineManager;

test('it registers the cloudflare vectorize scout engine', function () {
    $engine = app(EngineManager::class)->engine('cloudflare-vectorize');

    expect($engine)->toBeInstanceOf(CloudflareVectorizeEngine::class);
});

test('it publishes the package config', function () {
    $paths = ServiceProvider::pathsToPublish(
        CloudflareVectorizeServiceProvider::class,
        'vectorize-config'
    );

    expect($paths)->not->toBeEmpty();
});

test('it registers the artisan commands', function () {
    expect(array_keys(Artisan::all()))->toContain(
        'vectorize:doc:add',
        'vectorize:doc:delete',
        'vectorize:doc:search',
        'vectorize:index:create',
        'vectorize:index:delete',
        'vectorize:index:list'
    );
});

test('it merges the expected config keys', function () {
    expect(config('vectorize'))->toHaveKeys([
        'account_id',
        'index_id',
        'api_token',
        'embedding_api_key',
        'embedding_model',
        'embedding_dimensions',
        'top_k',
        'return_metadata',
        'timeout',
    ]);
});
