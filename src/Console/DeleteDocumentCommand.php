<?php

namespace CloudflareVectorize\Console;

use CloudflareVectorize\CloudflareVectorizeClient;
use Illuminate\Console\Command;
use Throwable;

class DeleteDocumentCommand extends Command
{
    protected $signature = 'vectorize:doc:delete
                            {id : The vector ID to delete}
                            {--index= : The Vectorize index name}';

    protected $description = 'Delete a vector from the Cloudflare Vectorize index';

    public function __construct(protected CloudflareVectorizeClient $client)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            $client = $this->option('index')
                ? $this->client->forIndex((string) $this->option('index'))
                : $this->client;

            $result = $client->deleteVector((string) $this->argument('id'));

            $this->info(sprintf(
                'Vector [%s] queued for deletion.%s',
                $this->argument('id'),
                isset($result['mutationId']) ? ' Mutation: '.$result['mutationId'] : ''
            ));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
