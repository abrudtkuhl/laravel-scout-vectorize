<?php

namespace CloudflareVectorize;

use Illuminate\Support\ServiceProvider;
use Laravel\Scout\EngineManager;

class CloudflareVectorizeServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/vectorize.php', 'vectorize');
    }

    public function boot()
    {
        $this->publishes([
            __DIR__.'/../config/vectorize.php' => config_path('vectorize.php'),
        ], 'config');

        resolve(EngineManager::class)->extend('cloudflare-vectorize', function () {
            return new CloudflareVectorizeEngine(
                new CloudflareVectorizeClient(config('vectorize')),
                new OpenAIEmbedder(config('vectorize.embedding_api_key'))
            );
        });
    }
}