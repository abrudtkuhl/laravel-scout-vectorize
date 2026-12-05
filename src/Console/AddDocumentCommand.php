<?php

namespace CloudflareVectorize\Console;

use CloudflareVectorize\CloudflareVectorizeClient;
use CloudflareVectorize\Console\Concerns\ResolvesEmbeddings;
use CloudflareVectorize\OpenAIEmbedder;
use Illuminate\Console\Command;
use Throwable;

class AddDocumentCommand extends Command
{
    use ResolvesEmbeddings;

    protected $signature = 'vectorize:doc:add
                            {id : The vector ID}
                            {--text= : Text to embed with OpenAI}
                            {--embedding= : Comma-separated vector values}
                            {--meta= : JSON metadata}
                            {--index= : The Vectorize index name}';

    protected $description = 'Add or update a vector in the Cloudflare Vectorize index';

    public function __construct(
        protected CloudflareVectorizeClient $client,
        protected OpenAIEmbedder $embedder
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            $embedding = $this->resolveEmbedding(
                $this->embedder,
                $this->option('embedding'),
                $this->option('text')
            );

            if ($embedding === null) {
                $this->error('Provide either --text or --embedding.');

                return self::FAILURE;
            }

            $client = $this->option('index')
                ? $this->client->forIndex((string) $this->option('index'))
                : $this->client;

            $result = $client->upsertVector(
                (string) $this->argument('id'),
                $embedding,
                $this->decodeJsonOption($this->option('meta'), 'meta')
            );

            $this->info(sprintf(
                'Vector [%s] queued for upsert.%s',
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
