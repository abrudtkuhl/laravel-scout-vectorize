# Contributing

Thanks for considering a contribution.

## Development setup

```bash
git clone https://github.com/abrudtkuhl/laravel-scout-vectorize.git
cd laravel-scout-vectorize
composer install
```

## Running checks

```bash
composer test
composer lint
```

`composer test` runs the Pest suite. `composer lint` runs Laravel Pint in test mode; `composer format` applies fixes.

## Pull requests

- Keep changes focused and add tests for behavior changes.
- Update the README when configuration or public APIs change.
- Add an entry to `CHANGELOG.md` for user-facing changes.
- Make sure `composer test` and `composer lint` pass.
