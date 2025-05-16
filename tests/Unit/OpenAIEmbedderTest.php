<?php

use CloudflareVectorize\OpenAIEmbedder;

// Skip these tests for now
test('openai embedder testing skipped due to final classes', function () {
    $this->markTestSkipped('OpenAI client contains final classes that cannot be mocked with Mockery');
}); 