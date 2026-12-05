<?php

namespace CloudflareVectorize\Console;

use CloudflareVectorize\CloudflareVectorizeClient;
use Illuminate\Console\Command;
use Throwable;

class ListIndexesCommand extends Command
{
    protected $signature = 'vectorize:index:list';

    protected $description = 'List Cloudflare Vectorize indexes';

    public function __construct(protected CloudflareVectorizeClient $client)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            $indexes = $this->client->listIndexes();

            if ($indexes === []) {
                $this->info('No indexes found.');

                return self::SUCCESS;
            }

            $this->table(
                ['Name', 'Dimensions', 'Metric', 'Created'],
                array_map(static fn (array $index): array => [
                    $index['name'] ?? '',
                    $index['config']['dimensions'] ?? '',
                    $index['config']['metric'] ?? '',
                    $index['created_on'] ?? '',
                ], $indexes)
            );

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
