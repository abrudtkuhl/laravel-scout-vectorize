<?php

test('package has correct namespace', function () {
    expect(class_exists('CloudflareVectorize\CloudflareVectorizeServiceProvider'))->toBeTrue();
    expect(class_exists('CloudflareVectorize\CloudflareVectorizeEngine'))->toBeTrue();
    expect(class_exists('CloudflareVectorize\CloudflareVectorizeClient'))->toBeTrue();
    expect(class_exists('CloudflareVectorize\OpenAIEmbedder'))->toBeTrue();
});

test('config file has expected fields', function () {
    $config = config('vectorize');
    
    expect($config)->toBeArray();
    expect($config)->toHaveKeys(['account_id', 'index_id', 'api_token', 'embedding_api_key']);
});
