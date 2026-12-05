# Laravel Scout Vectorize

[![Tests](https://github.com/abrudtkuhl/laravel-scout-vectorize/actions/workflows/tests.yml/badge.svg)](https://github.com/abrudtkuhl/laravel-scout-vectorize/actions/workflows/tests.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/abrudtkuhl/laravel-scout-vectorize.svg)](https://packagist.org/packages/abrudtkuhl/laravel-scout-vectorize)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

A [Laravel Scout](https://laravel.com/docs/scout) driver for [Cloudflare Vectorize](https://developers.cloudflare.com/vectorize/), using OpenAI embeddings.

Scout keeps the familiar `Model::search()` API while this package handles:

- Generating embeddings with OpenAI.
- Upserting and deleting vectors in Vectorize.
- Mapping vector matches back to Eloquent models.
- Metadata filters through `where`, `whereIn` and `whereNotIn`.

## Requirements

- PHP 8.2+
- Laravel 10, 11, 12 or 13
- Laravel Scout 10 or 11
- A Cloudflare account with Vectorize enabled
- An OpenAI API key

## Installation

```bash
composer require abrudtkuhl/laravel-scout-vectorize
```

Publish the configuration file:

```bash
php artisan vendor:publish --tag=vectorize-config
```

## Configuration

Add the following to `.env`:

```dotenv
CF_VECTORIZE_ACCOUNT_ID=your-cloudflare-account-id
CF_VECTORIZE_INDEX_ID=default-index
CF_VECTORIZE_TOKEN=your-cloudflare-api-token
OPENAI_API_KEY=your-openai-api-key
```

`CF_VECTORIZE_INDEX_ID` is the default Vectorize **index name** used by the Artisan commands. The Scout engine uses each model's `searchableAs()` value instead, so that every model can live in its own index.

Set the Scout driver in `config/scout.php`:

```php
'driver' => env('SCOUT_DRIVER', 'cloudflare-vectorize'),
```

The API token needs the **Vectorize: Edit** permission.

### Indexes

Each model is stored in its own Vectorize index. The index name is the slugified value of the model's `searchableAs()` method:

| `searchableAs()` | Vectorize index |
| --- | --- |
| `posts` | `posts` |
| `blog_posts` | `blog-posts` |
| `App\Models\Post` | `app-models-post` |

Create the index with dimensions that match your embedding model. `text-embedding-3-small` uses 1536 dimensions:

```bash
php artisan vectorize:index:create posts --dimensions=1536 --metric=cosine
```

Or with Wrangler:

```bash
npx wrangler vectorize create posts --dimensions=1536 --metric=cosine
```

An index's dimensions and distance metric cannot be changed after creation.

## Usage

Add Scout's `Searchable` trait to your model and define the fields to embed:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Scout\Searchable;

class Post extends Model
{
    use Searchable;

    public function searchableAs(): string
    {
        return 'posts';
    }

    public function toSearchableArray(): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
        ];
    }

    public function scoutMetadata(): array
    {
        return [
            'category' => $this->category,
            'published' => $this->published,
        ];
    }
}
```

`toSearchableArray()` is flattened and embedded into the vector. `scoutMetadata()` is stored alongside the vector so it can be used in filters; only scalar values (string, number, boolean or null) are stored.

Search normally:

```php
$posts = Post::search('cloudflare vector databases')->take(5)->get();
```

Other Scout methods work too:

```php
Post::search('laravel')->keys();   // matching primary keys
Post::search('laravel')->raw();    // raw Vectorize response
Post::search('laravel')->count();  // approximate match count
```

### Metadata filters

Scout's `where`, `whereIn` and `whereNotIn` are translated to Vectorize metadata filters. Scout 11's comparison operators are supported as well:

```php
Post::search('laravel')
    ->where('category', 'news')
    ->where('published', true)
    ->whereIn('tag', ['php', 'laravel'])
    ->take(10)
    ->get();

Post::search('laravel')
    ->where('published_at', '>=', now()->subMonth())
    ->get();
```

Supported operators: `=`, `!=`, `>`, `>=`, `<`, `<=`, `in` and `not in`.

Vectorize can only filter on **indexed metadata**. Create a metadata index for each property you want to filter on **before** indexing your records:

```bash
npx wrangler vectorize create-metadata-index posts \
    --property-name=category \
    --type=string
```

Vectors written before the metadata index existed will not be filterable until they are upserted again (for example with `php artisan scout:import "App\Models\Post"`).

`orderBy()` is ignored because Vectorize returns results by similarity.

### Pagination

Vectorize does not support offset pagination. `paginate()` fetches up to `perPage * page` matches (capped at 100, or 50 when metadata is set to `all`) and slices them locally. The total count is therefore approximate. For predictable result sets, prefer `take()`:

```php
Post::search('laravel')->take(20)->get();
```

## Artisan commands

```bash
# Documents (uses CF_VECTORIZE_INDEX_ID unless --index is passed)
php artisan vectorize:doc:add doc-1 --text="Cloudflare Vectorize" --meta='{"category":"news"}'
php artisan vectorize:doc:add doc-2 --embedding=0.1,0.2,0.3 --index=posts
php artisan vectorize:doc:search "vector databases" --top-k=5
php artisan vectorize:doc:search --embedding=0.1,0.2,0.3 --top-k=5 --index=posts
php artisan vectorize:doc:delete doc-1 --index=posts

# Indexes
php artisan vectorize:index:list
php artisan vectorize:index:create posts --dimensions=1536 --metric=cosine
php artisan vectorize:index:delete posts --force
```

Writes are asynchronous in Vectorize. New or updated vectors may take a few seconds to appear in search results.

## Configuration reference

| Key | Environment variable | Default | Description |
| --- | --- | --- | --- |
| `account_id` | `CF_VECTORIZE_ACCOUNT_ID` | — | Cloudflare account ID |
| `index_id` | `CF_VECTORIZE_INDEX_ID` | — | Default index name for Artisan commands |
| `api_token` | `CF_VECTORIZE_TOKEN` | — | Cloudflare API token |
| `embedding_api_key` | `OPENAI_API_KEY` | — | OpenAI API key |
| `embedding_model` | `CF_VECTORIZE_EMBEDDING_MODEL` | `text-embedding-3-small` | OpenAI embedding model |
| `embedding_dimensions` | `CF_VECTORIZE_EMBEDDING_DIMENSIONS` | model default | Embedding dimensions; must match the index |
| `top_k` | `CF_VECTORIZE_TOP_K` | `10` | Default number of results |
| `return_metadata` | `CF_VECTORIZE_RETURN_METADATA` | `none` | `none`, `indexed` or `all` |
| `timeout` | `CF_VECTORIZE_TIMEOUT` | `30` | HTTP timeout in seconds |

## Limitations

- Vectorize writes are eventually consistent; searches may lag behind saves.
- Each searchable model needs its own Vectorize index named after its slugified `searchableAs()` value.
- Vectorize vector IDs are limited to 64 bytes. Override `getScoutKey()` if your primary keys are longer.
- Each searchable record is sent as one embedding input. Keep `toSearchableArray()` within the embedding model's token limit.
- `topK` is capped at 100 by Vectorize, or 50 when `return_metadata` is `all`.
- `flush()` is not supported because Vectorize has no scoped delete-all operation. Delete and recreate the index instead.
- Ordering is by vector similarity only.
- Metadata filters require a Vectorize metadata index for each filtered property.

## Testing

```bash
composer test
composer lint
```

The test suite uses Pest, Orchestra Testbench and Guzzle's mock handler. It does not call Cloudflare or OpenAI.

## License

MIT. See [LICENSE](LICENSE).
