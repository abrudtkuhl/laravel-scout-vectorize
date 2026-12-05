<?php

namespace CloudflareVectorize\Console;

use CloudflareVectorize\CloudflareVectorizeClient;
use CloudflareVectorize\Console\Concerns\ResolvesEmbeddings;
use CloudflareVectorize\OpenAIEmbedder;
use Illuminate\Console\Command;
use Throwable;

class SearchDocumentCommand extends Command
{
    use ResolvesEmbeddings;

    protected $signature = 'vectorize:doc:search
                            {query? : Text to embed and search for}
                            {--embedding= : Comma-separated vector values to search with}
                            {--top-k=5 : Number of results to return}
                            {--index= : The Vectorize index name}
                            {--filter= : JSON metadata filter}
                            {--metadata=all : Metadata to return: none, indexed or all}';

    protected $description = 'Search the Cloudflare Vectorize index with a text query or vector';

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
                $this->argument('query')
            );

            if ($embedding === null) {
                $this->error('Provide a text query or --embedding.');

                return self::FAILURE;
            }

            $metadata = (string) $this->option('metadata');

            if (! in_array($metadata, ['none', 'indexed', 'all'], true)) {
                $this->error('The --metadata option must be one of: none, indexed, all.');

                return self::FAILURE;
            }

            $topK = max(1, min((int) $this->option('top-k'), $metadata === 'all' ? 50 : 100));
            $options = [
                'topK' => $topK,
                'returnMetadata' => $metadata,
            ];

            $filter = $this->decodeJsonOption($this->option('filter'), 'filter');

            if ($filter !== []) {
                $options['filter'] = $filter;
            }

            $client = $this->option('index')
                ? $this->client->forIndex((string) $this->option('index'))
                : $this->client;

            $results = $client->query($embedding, $options);

            if (($results['matches'] ?? []) === []) {
                $this->info('No matches found.');

                return self::SUCCESS;
            }

            $this->info(sprintf('Found %d match(es):', count($results['matches'])));
            $this->line(json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
