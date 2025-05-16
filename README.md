# Laravel Cloudflare Vectorize Scout Driver

A Laravel Scout driver for [Cloudflare Vectorize](https://developers.cloudflare.com/vectorize/) using OpenAI's `text-embedding-3-small`.

## Installation

```bash
composer require abrudtkuhl/laravel-cloudflare-vectorize
php artisan vendor:publish --tag=config
```

## Configuration

```dotenv
CF_VECTORIZE_ACCOUNT_ID=
CF_VECTORIZE_INDEX_ID=
CF_VECTORIZE_TOKEN=
OPENAI_API_KEY=
```

Set `driver` to `cloudflare-vectorize` in `config/scout.php`.

## Usage

Add `Searchable` trait to your models and define fields in `toSearchableArray()`:

```php
use Laravel\Scout\Searchable;

class Post extends Model
{
    use Searchable;
    
    public function toSearchableArray()
    {
        return [
            'title' => $this->title,
            'content' => $this->content,
            'tags' => $this->tags,
        ];
    }
}
```

Then use Laravel Scout as normal:

```php
// Search
$results = Post::search('vector query')->get();
```

## Testing

The package uses Pest PHP for testing:

```bash
composer test
```

### Test Structure

- **Feature Tests**: Test the integration with Laravel, service provider registration, and config file publishing
- **Unit Tests**: Test the individual components like the Vectorize Client, Engine, and OpenAI Embedder

### Creating Your Own Tests

When writing tests for your implementation of this package:

1. Create a `.env.testing` file with test API keys or use mock implementations
2. Use the `CloudflareVectorize\Tests\TestCase` as your base test case

```php
use CloudflareVectorize\Tests\TestCase;

class YourTest extends TestCase
{
    // Your tests here
}
```