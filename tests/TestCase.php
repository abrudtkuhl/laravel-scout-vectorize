<?php

namespace CloudflareVectorize\Tests;

use CloudflareVectorize\CloudflareVectorizeServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CloudflareVectorizeServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $app['config']->set('vectorize', [
            'account_id' => 'test-account-id',
            'index_id' => 'test-index-id',
            'api_token' => 'test-api-token',
            'embedding_api_key' => 'test-api-key',
            'embedding_model' => 'text-embedding-3-small',
            'embedding_dimensions' => 1536,
            'top_k' => 10,
            'return_metadata' => 'none',
            'timeout' => 30,
        ]);
    }
}
