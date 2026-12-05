<?php

use CloudflareVectorize\CloudflareVectorizeClient;
use CloudflareVectorize\Exceptions\VectorizeException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

function vectorizeTestClient(array $responses, ?array &$history = null): CloudflareVectorizeClient
{
    $history = [];
    $mock = new MockHandler($responses);
    $stack = HandlerStack::create($mock);
    $stack->push(Middleware::history($history));

    $http = new Client([
        'handler' => $stack,
        'base_uri' => 'https://api.cloudflare.com/client/v4/accounts/acct/vectorize/v2/indexes/',
        'http_errors' => false,
    ]);

    return new CloudflareVectorizeClient([
        'account_id' => 'acct',
        'index_id' => 'idx',
        'api_token' => 'token',
    ], $http);
}

test('it upserts vectors as newline delimited json', function () {
    $client = vectorizeTestClient([
        new Response(200, [], json_encode([
            'success' => true,
            'result' => ['mutationId' => 'mutation-1'],
        ])),
    ], $history);

    $result = $client->upsertVector('doc-1', [0.1, 0.2], ['id' => 'doc-1']);

    expect($result['mutationId'])->toBe('mutation-1');

    $request = $history[0]['request'];
    $lines = array_values(array_filter(explode("\n", (string) $request->getBody())));

    expect($request->getMethod())->toBe('POST')
        ->and($request->getUri()->getPath())->toEndWith('/indexes/idx/upsert')
        ->and($request->getHeaderLine('Content-Type'))->toContain('application/x-ndjson')
        ->and($lines)->toHaveCount(1);

    expect(json_decode($lines[0], true))->toMatchArray([
        'id' => 'doc-1',
        'values' => [0.1, 0.2],
        'metadata' => ['id' => 'doc-1'],
    ]);
});

test('it queries vectors and returns the result payload', function () {
    $client = vectorizeTestClient([
        new Response(200, [], json_encode([
            'success' => true,
            'result' => [
                'count' => 1,
                'matches' => [
                    ['id' => 'doc-1', 'score' => 0.92],
                ],
            ],
        ])),
    ], $history);

    $result = $client->query([0.1, 0.2], [
        'topK' => 3,
        'returnMetadata' => 'all',
    ]);

    expect($result['count'])->toBe(1)
        ->and($result['matches'][0]['id'])->toBe('doc-1');

    $request = $history[0]['request'];

    expect($request->getMethod())->toBe('POST')
        ->and($request->getUri()->getPath())->toEndWith('/indexes/idx/query');

    expect(json_decode((string) $request->getBody(), true))->toMatchArray([
        'vector' => [0.1, 0.2],
        'topK' => 3,
        'returnMetadata' => 'all',
    ]);
});

test('it can target a different index', function () {
    $client = vectorizeTestClient([
        new Response(200, [], json_encode([
            'success' => true,
            'result' => ['count' => 0, 'matches' => []],
        ])),
    ], $history);

    $client->forIndex('posts')->query([0.1]);

    expect($history[0]['request']->getUri()->getPath())->toEndWith('/indexes/posts/query');
});

test('it deletes vectors by id', function () {
    $client = vectorizeTestClient([
        new Response(200, [], json_encode([
            'success' => true,
            'result' => ['mutationId' => 'mutation-2'],
        ])),
    ], $history);

    $client->deleteVectors(['doc-1', 'doc-2']);

    $request = $history[0]['request'];

    expect($request->getMethod())->toBe('POST')
        ->and($request->getUri()->getPath())->toEndWith('/indexes/idx/delete_by_ids');

    expect(json_decode((string) $request->getBody(), true))->toBe([
        'ids' => ['doc-1', 'doc-2'],
    ]);
});

test('it lists vectors with a cursor', function () {
    $client = vectorizeTestClient([
        new Response(200, [], json_encode([
            'success' => true,
            'result' => [
                'count' => 1,
                'isTruncated' => false,
                'vectors' => [['id' => 'doc-1']],
            ],
        ])),
    ], $history);

    $result = $client->listVectors(100, 'cursor-1');

    expect($result['vectors'][0]['id'])->toBe('doc-1');

    $request = $history[0]['request'];

    expect($request->getMethod())->toBe('GET')
        ->and($request->getUri()->getPath())->toEndWith('/indexes/idx/list')
        ->and($request->getUri()->getQuery())->toBe('count=100&cursor=cursor-1');
});

test('it creates an index', function () {
    $client = vectorizeTestClient([
        new Response(200, [], json_encode([
            'success' => true,
            'result' => [
                'name' => 'posts',
                'config' => ['dimensions' => 1536, 'metric' => 'cosine'],
            ],
        ])),
    ], $history);

    $result = $client->createIndex('posts', 1536, 'cosine', 'Posts index');

    expect($result['name'])->toBe('posts');

    $request = $history[0]['request'];

    expect($request->getMethod())->toBe('POST')
        ->and($request->getUri()->getPath())->toContain('/vectorize/v2/indexes');

    expect(json_decode((string) $request->getBody(), true))->toBe([
        'name' => 'posts',
        'config' => ['dimensions' => 1536, 'metric' => 'cosine'],
        'description' => 'Posts index',
    ]);
});

test('it deletes an index', function () {
    $client = vectorizeTestClient([
        new Response(200, [], json_encode(['success' => true, 'result' => []])),
    ], $history);

    $client->deleteIndex('posts');

    expect($history[0]['request']->getMethod())->toBe('DELETE')
        ->and($history[0]['request']->getUri()->getPath())->toEndWith('/indexes/posts');
});

test('it lists indexes', function () {
    $client = vectorizeTestClient([
        new Response(200, [], json_encode([
            'success' => true,
            'result' => [['name' => 'posts', 'config' => ['dimensions' => 1536, 'metric' => 'cosine']]],
        ])),
    ], $history);

    expect($client->listIndexes())->toHaveCount(1);

    expect($history[0]['request']->getMethod())->toBe('GET')
        ->and($history[0]['request']->getUri()->getPath())->toEndWith('/vectorize/v2/indexes/');
});

test('it describes an index', function () {
    $client = vectorizeTestClient([
        new Response(200, [], json_encode([
            'success' => true,
            'result' => ['name' => 'idx', 'config' => ['dimensions' => 1536, 'metric' => 'cosine']],
        ])),
    ], $history);

    expect($client->describeIndex()['name'])->toBe('idx');

    expect($history[0]['request']->getMethod())->toBe('GET')
        ->and($history[0]['request']->getUri()->getPath())->toEndWith('/indexes/idx');
});

test('it rejects invalid index names', function () {
    $client = vectorizeTestClient([]);

    expect(fn () => $client->forIndex('Not Valid!'))
        ->toThrow(VectorizeException::class, 'Invalid Cloudflare Vectorize index name');
});

test('it throws a vectorize exception on api errors', function () {
    $client = vectorizeTestClient([
        new Response(400, [], json_encode([
            'success' => false,
            'errors' => [
                ['message' => 'Invalid vector dimensions'],
            ],
        ])),
    ]);

    expect(fn () => $client->query([0.1, 0.2]))
        ->toThrow(VectorizeException::class, 'Invalid vector dimensions');
});

test('it requires credentials', function () {
    $client = new CloudflareVectorizeClient([
        'index_id' => 'idx',
    ]);

    expect(fn () => $client->query([0.1]))
        ->toThrow(VectorizeException::class, 'account_id and api_token');
});

test('it requires an index for index-specific operations', function () {
    $client = new CloudflareVectorizeClient([
        'account_id' => 'acct',
        'index_id' => '',
        'api_token' => 'token',
    ], new Client([
        'base_uri' => 'https://api.cloudflare.com/client/v4/accounts/acct/vectorize/v2/indexes/',
        'http_errors' => false,
    ]));

    expect(fn () => $client->query([0.1]))
        ->toThrow(VectorizeException::class, 'index_id');
});
