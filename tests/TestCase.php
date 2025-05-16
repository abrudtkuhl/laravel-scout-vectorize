<?php

namespace CloudflareVectorize\Tests;

use CloudflareVectorize\CloudflareVectorizeServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app)
    {
        return [
            CloudflareVectorizeServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app)
    {
        // Setup default database to use sqlite :memory:
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        // Set test environment variables
        $app['config']->set('vectorize.account_id', 'test-account-id');
        $app['config']->set('vectorize.index_id', 'test-index-id');
        $app['config']->set('vectorize.api_token', 'test-api-token');
        $app['config']->set('vectorize.embedding_api_key', 'test-api-key');
    }
} 