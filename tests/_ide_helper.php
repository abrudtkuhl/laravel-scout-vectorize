<?php
/**
 * Pest IDE Helper file
 * This file is not required for running tests, it's only to help IDEs understand Pest syntax
 */

namespace Pest {
    /**
     * @template T
     * @param T $value
     * @return \Pest\Expectation<T>
     */
    function expect($value) {}

    /**
     * @param string $description
     * @param \Closure $closure
     * @return void
     */
    function test(string $description, \Closure $closure): void {}
    
    /**
     * @param string $description
     * @param \Closure $closure
     * @return void
     */
    function it(string $description, \Closure $closure): void {}
    
    /**
     * @param class-string|array<class-string> $class
     * @return \Pest\PendingCalls\UsesCall
     */
    function uses($class) {}
}

namespace Pest\Laravel {
    /**
     * @param string $uri
     * @param array $headers
     * @return \Illuminate\Testing\TestResponse
     */
    function get(string $uri, array $headers = []) {}
}

namespace {
    class PestExpectation {
        /**
         * @param mixed $expected
         * @return self
         */
        public function toBe($expected) {}
        
        /**
         * @return self
         */
        public function toBeTrue() {}
        
        /**
         * @param int $count
         * @return self
         */
        public function toBe(int $count) {}
    }
} 