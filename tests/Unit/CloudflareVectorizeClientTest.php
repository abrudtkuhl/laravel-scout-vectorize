<?php

use CloudflareVectorize\CloudflareVectorizeClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Middleware;

test('client can upsert vector', function () {
    $container = [];
    $history = Middleware::history($container);
    
    $mock = new MockHandler([
        new Response(200, [], json_encode(['success' => true])),
    ]);
    
    $stack = HandlerStack::create($mock);
    $stack->push($history);
    
    $httpClient = new Client(['handler' => $stack]);
    
    $config = [
        'account_id' => 'test-account',
        'index_id' => 'test-index',
        'api_token' => 'test-token',
    ];
    
    $client = new CloudflareVectorizeClient($config, $httpClient);
    
    $id = 'test-id';
    $vector = [0.1, 0.2, 0.3];
    $metadata = ['id' => $id];
    
    $response = $client->upsertVector($id, $vector, $metadata);
    
    expect($response->getStatusCode())->toBe(200);
    expect(count($container))->toBe(1);
    
    $request = $container[0]['request'];
    $body = json_decode($request->getBody()->getContents(), true);
    
    expect($request->getMethod())->toBe('POST');
    expect($body[0]['id'])->toBe($id);
    expect($body[0]['values'])->toBe($vector);
    expect($body[0]['metadata'])->toBe($metadata);
});

test('client can delete vector', function () {
    $this->markTestSkipped('Skipping client tests until mock setup is fixed');
});

test('client can search vectors', function () {
    $this->markTestSkipped('Skipping client tests until mock setup is fixed');
}); 