<?php

namespace CloudflareVectorize\Console;

use CloudflareVectorize\CloudflareVectorizeClient;
use Illuminate\Console\Command;
use Throwable;

class CreateIndexCommand extends Command
{
    protected $signature = 'vectorize:index:create
                            {name : The index name}
                            {--dimensions=1536 : Number of dimensions}
                            {--metric=cosine : Distance metric: cosine, euclidean or dot-product}
                            {--description= : Optional index description}';

    protected $description = 'Create a Cloudflare Vectorize index';

    public function __construct(protected CloudflareVectorizeClient $client)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            $metric = (string) $this->option('metric');

            if (! in_array($metric, ['cosine', 'euclidean', 'dot-product'], true)) {
                $this->error('The --metric option must be one of: cosine, euclidean, dot-product.');

                return self::FAILURE;
            }

            $index = $this->client->createIndex(
                (string) $this->argument('name'),
                (int) $this->option('dimensions'),
                $metric,
                $this->option('description') ?: null
            );

            $this->info(sprintf(
                'Index [%s] created with %d dimensions and the %s metric.',
                $index['name'] ?? $this->argument('name'),
                $index['config']['dimensions'] ?? (int) $this->option('dimensions'),
                $index['config']['metric'] ?? $metric
            ));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
