<?php

namespace CloudflareVectorize\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class AddDocumentCommand extends Command
{
    protected $signature = 'vectorize:doc:add 
                            {id : Document ID} 
                            {--embedding= : Comma-separated float values} 
                            {--meta= : JSON metadata (optional)}';

    protected $description = 'Add a document to a Cloudflare Vectorize index using the API';

    public function handle(): int
    {
        $accountId = env('CLOUDFLARE_ACCOUNT_ID');
        $token = env('CLOUDFLARE_API_TOKEN');
        $index = env('VECTORIZE_INDEX');

        if (!$accountId || !$token || !$index) {
            $this->error('Missing CLOUDFLARE_ACCOUNT_ID, CLOUDFLARE_API_TOKEN or VECTORIZE_INDEX in .env');
            return Command::FAILURE;
        }

        $id = $this->argument('id');
        $embedding = array_map('floatval', explode(',', $this->option('embedding')));
        $metadata = $this->option('meta') ? json_decode($this->option('meta'), true) : [];

        $response = Http::withToken($token)->post("https://api.cloudflare.com/client/v4/accounts/{$accountId}/vectorize/indexes/{$index}/documents", [
            'documents' => [[
                'id' => $id,
                'embedding' => $embedding,
                'metadata' => $metadata
            ]]
        ]);

        if ($response->successful()) {
            $this->info("✅ Document $id added.");
            return Command::SUCCESS;
        }

        $this->error("❌ Error: " . $response->body());
        return Command::FAILURE;
    }
} 