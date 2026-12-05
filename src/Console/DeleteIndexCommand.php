<?php

namespace CloudflareVectorize\Console;

use CloudflareVectorize\CloudflareVectorizeClient;
use Illuminate\Console\Command;
use Throwable;

class DeleteIndexCommand extends Command
{
    protected $signature = 'vectorize:index:delete
                            {name : The index name}
                            {--force : Delete without confirmation}';

    protected $description = 'Delete a Cloudflare Vectorize index';

    public function __construct(protected CloudflareVectorizeClient $client)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm(
            sprintf('Delete the [%s] index and all of its vectors?', $this->argument('name'))
        )) {
            $this->info('Index deletion cancelled.');

            return self::SUCCESS;
        }

        try {
            $this->client->deleteIndex((string) $this->argument('name'));
            $this->info(sprintf('Index [%s] deleted.', $this->argument('name')));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
