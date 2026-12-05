<?php

namespace CloudflareVectorize;

use CloudflareVectorize\Console\AddDocumentCommand;
use CloudflareVectorize\Console\CreateIndexCommand;
use CloudflareVectorize\Console\DeleteDocumentCommand;
use CloudflareVectorize\Console\DeleteIndexCommand;
use CloudflareVectorize\Console\ListIndexesCommand;
use CloudflareVectorize\Console\SearchDocumentCommand;
use Illuminate\Support\ServiceProvider;
use Laravel\Scout\EngineManager;

class CloudflareVectorizeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/vectorize.php', 'vectorize');

        $this->app->singleton(CloudflareVectorizeClient::class, function ($app) {
            return new CloudflareVectorizeClient($app['config']->get('vectorize', []));
        });

        $this->app->singleton(OpenAIEmbedder::class, function ($app) {
            $config = $app['config']->get('vectorize', []);
            $dimensions = $config['embedding_dimensions'] ?? null;

            return new OpenAIEmbedder(
                (string) ($config['embedding_api_key'] ?? ''),
                (string) (($config['embedding_model'] ?? null) ?: 'text-embedding-3-small'),
                is_numeric($dimensions) ? (int) $dimensions : null
            );
        });

        // Register the driver when Scout resolves its manager. Using resolving()
        // avoids depending on the order in which package providers are booted.
        $this->app->resolving(EngineManager::class, function (EngineManager $manager, $app) {
            $manager->extend('cloudflare-vectorize', function () use ($app) {
                return new CloudflareVectorizeEngine(
                    $app->make(CloudflareVectorizeClient::class),
                    $app->make(OpenAIEmbedder::class),
                    $app['config']->get('vectorize', [])
                );
            });
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/vectorize.php' => config_path('vectorize.php'),
        ], 'vectorize-config');

        if ($this->app->runningInConsole()) {
            $this->commands([
                AddDocumentCommand::class,
                DeleteDocumentCommand::class,
                SearchDocumentCommand::class,
                CreateIndexCommand::class,
                DeleteIndexCommand::class,
                ListIndexesCommand::class,
            ]);
        }
    }
}
