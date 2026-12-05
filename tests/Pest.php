<?php

use CloudflareVectorize\Tests\TestCase;

uses(TestCase::class)->in('Feature', 'Unit');

afterEach(function () {
    Mockery::close();
});
