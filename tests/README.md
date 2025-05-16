# Testing the Laravel Cloudflare Vectorize Package

This package uses Pest PHP (based on PHPUnit) for testing.

## Setup

To run the tests, first install the package dependencies:

```bash
composer install
```

## Running Tests

You can run all tests with:

```bash
composer test
```

Or run specific test suites:

```bash
# Run only unit tests
composer test:unit

# Run only feature tests
composer test:feature
```

## Test Structure

- **Feature Tests**: Test the integration with Laravel, service provider registration, and config file publishing
- **Unit Tests**: Test the individual components like the Vectorize Client, Engine, and OpenAI Embedder

## Adding Tests

Tests follow the Pest PHP syntax. For example:

```php
test('something works', function () {
    // Arrange
    $someClass = new SomeClass();

    // Act
    $result = $someClass->doSomething();

    // Assert
    expect($result)->toBe(true);
});
```

## Common Issues

- Make sure you have defined environment variables in `.env.testing` or they're set in `phpunit.xml`.
- For mocking external services (Cloudflare API, OpenAI API), prefer Mockery.
- If running tests on CI, make sure you have the proper setup in your CI configuration. 