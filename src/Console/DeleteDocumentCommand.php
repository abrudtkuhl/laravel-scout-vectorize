<?php

namespace CloudflareVectorize\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class DeleteDocumentCommand extends Command
{
    protected $signature = 'vectorize:doc:delete {id : Document ID to delete}';

    protected $description = 'Delete a document from a Cloudflare Vectorize index';

    public function handle(): int
    {
        $accountId = env('CLOUDFLARE_ACCOUNT_ID');
        $token = env('CLOUDFLARE_API_TOKEN');
        $index = env('VECTORIZE_INDEX');
        $id = $this->argument('id');

        $response = Http::withToken($token)->delete("https://api.cloudflare.com/client/v4/accounts/{$accountId}/vectorize/indexes/{$index}/documents", [
            'document_ids' => [$id],
        ]);

        if ($response->successful()) {
            $this->info("✅ Document $id deleted.");
            return Command::SUCCESS;
        }

        $this->error("❌ Error: " . $response->body());
        return Command::FAILURE;
    }
} 