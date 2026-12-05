<?php

namespace CloudflareVectorize\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Laravel\Scout\Searchable;

class TestPost extends Model
{
    use Searchable;

    protected $table = 'test_posts';

    protected $guarded = [];

    public $timestamps = false;

    /**
     * @var array<string, mixed>
     */
    public array $metadata = [];

    public function searchableAs(): string
    {
        return 'test_posts';
    }

    public function scoutMetadata(): array
    {
        return $this->metadata;
    }

    public function toSearchableArray(): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
        ];
    }
}
