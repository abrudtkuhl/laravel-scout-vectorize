<?php

namespace CloudflareVectorize\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Laravel\Scout\Searchable;

class TestStringPost extends Model
{
    use Searchable;

    protected $table = 'test_posts';

    protected $guarded = [];

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    public function searchableAs(): string
    {
        return 'test_string_posts';
    }

    public function toSearchableArray(): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
        ];
    }
}
