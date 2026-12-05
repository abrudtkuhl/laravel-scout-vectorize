<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Cloudflare credentials
    |--------------------------------------------------------------------------
    |
    | The account ID, a Vectorize index name (not its UUID) and an API token
    | with the "Vectorize: Edit" permission. The index is used as the default
    | for the Artisan commands; Scout uses each model's searchableAs() value.
    |
    */
    'account_id' => env('CF_VECTORIZE_ACCOUNT_ID'),
    'index_id' => env('CF_VECTORIZE_INDEX_ID'),
    'api_token' => env('CF_VECTORIZE_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Embeddings
    |--------------------------------------------------------------------------
    |
    | The OpenAI API key and model used to generate embeddings. The index must
    | be created with dimensions that match the model (1536 for
    | text-embedding-3-small). Leave dimensions null to use the model default.
    |
    */
    'embedding_api_key' => env('OPENAI_API_KEY'),
    'embedding_model' => env('CF_VECTORIZE_EMBEDDING_MODEL', 'text-embedding-3-small'),
    'embedding_dimensions' => env('CF_VECTORIZE_EMBEDDING_DIMENSIONS'),

    /*
    |--------------------------------------------------------------------------
    | Search defaults
    |--------------------------------------------------------------------------
    |
    | The default number of results and the metadata payload requested from
    | Vectorize. Use "none" for the lowest latency, "indexed" for indexed
    | metadata only, or "all" for complete metadata.
    |
    */
    'top_k' => (int) env('CF_VECTORIZE_TOP_K', 10),
    'return_metadata' => env('CF_VECTORIZE_RETURN_METADATA', 'none'),

    /*
    |--------------------------------------------------------------------------
    | HTTP client
    |--------------------------------------------------------------------------
    */
    'timeout' => (float) env('CF_VECTORIZE_TIMEOUT', 30),
];
