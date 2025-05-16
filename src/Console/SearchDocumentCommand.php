<?php

namespace CloudflareVectorize\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SearchDocumentCommand extends Command
{
    protected $signature = 'vectorize:doc:search 
                            {--embedding= : Comma-separated float values to search against} 
                            {--top_k=5 : Number of results to return}';

    protected $description = 'Search the Cloudflare Vectorize index using a vector embedding';

    public function handle(): int
    {
        $accountId = env('CLOUDFLARE_ACCOUNT_ID');
        $token = env('CLOUDFLARE_API_TOKEN');
        $index = env('VECTORIZE_INDEX');

        $embedding = array_map('floatval', explode(',', $this->option('embedding')));
        $topK = (int) $this->option('top_k');

        $response = Http::withToken($token)->post("https://api.cloudflare.com/client/v4/accounts/{$accountId}/vectorize/indexes/{$index}/query", [
            'vector' => $embedding,
            'top_k' => $topK
        ]);

        if ($response->successful()) {
            $this->info("✅ Search results:");
            $this->line(json_encode($response->json(), JSON_PRETTY_PRINT));
            return Command::SUCCESS;
        }

        $this->error("❌ Error: " . $response->body());
        return Command::FAILURE;
    }
} 