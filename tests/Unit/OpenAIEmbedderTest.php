<?php

use CloudflareVectorize\OpenAIEmbedder;

function vectorizeEmbedderFake(array $embeddings, ?object &$calls = null): OpenAIEmbedder
{
    $response = new class($embeddings)
    {
        public array $embeddings;

        public function __construct(array $embeddings)
        {
            $this->embeddings = array_map(
                static fn (array $embedding): object => (object) ['embedding' => $embedding],
                $embeddings
            );
        }
    };

    $resources = new class($response)
    {
        public array $calls = [];

        public function __construct(private object $response) {}

        public function create(array $parameters): object
        {
            $this->calls[] = $parameters;

            return $this->response;
        }
    };

    $client = new class($resources)
    {
        public function __construct(private object $resources) {}

        public function embeddings(): object
        {
            return $this->resources;
        }
    };

    $calls = $resources;

    return new OpenAIEmbedder('test-key', 'text-embedding-3-small', 1536, $client);
}

test('it embeds searchable arrays and sends the model options', function () {
    $embedder = vectorizeEmbedderFake([[0.1, 0.2]], $calls);

    $result = $embedder->embed(['title' => 'Hello', 'body' => 'World']);

    expect($result)->toBe([0.1, 0.2])
        ->and($calls->calls[0])->toMatchArray([
            'model' => 'text-embedding-3-small',
            'input' => ['Hello World'],
            'dimensions' => 1536,
        ]);
});

test('it embeds many inputs in order', function () {
    $embedder = vectorizeEmbedderFake([[0.1], [0.2, 0.3]], $calls);

    $result = $embedder->embedMany(['first', ['title' => 'second']]);

    expect($result)->toBe([[0.1], [0.2, 0.3]])
        ->and($calls->calls[0]['input'])->toBe(['first', 'second']);
});

test('it flattens nested searchable values into text', function () {
    $embedder = vectorizeEmbedderFake([[0.1]], $calls);

    $text = $embedder->toText([
        'title' => 'Hello',
        'tags' => ['laravel', 'php'],
        'published' => true,
        'empty' => null,
        'blank' => '',
    ]);

    expect($text)->toBe('Hello laravel php true');
});

test('it does not call the api for an empty batch', function () {
    $embedder = vectorizeEmbedderFake([], $calls);

    expect($embedder->embedMany([]))->toBe([])
        ->and($calls->calls)->toBe([]);
});

test('it rejects empty inputs', function () {
    $embedder = vectorizeEmbedderFake([], $calls);

    expect(fn () => $embedder->embed(['title' => null]))
        ->toThrow(InvalidArgumentException::class, 'empty input');
});

test('it requires an api key when no client is provided', function () {
    $embedder = new OpenAIEmbedder('');

    expect(fn () => $embedder->embed('hello'))
        ->toThrow(InvalidArgumentException::class, 'OpenAI API key');
});
