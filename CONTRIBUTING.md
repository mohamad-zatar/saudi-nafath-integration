# Contributing

Thank you for helping improve Nafath tooling for the developer community. Bug fixes,
documentation and new provider drivers are all welcome.

## Development setup

```bash
git clone https://github.com/mohamad-zatar/saudi-nafath-integration
cd saudi-nafath-integration
composer install
composer test          # Pest
composer analyse       # PHPStan, level max
composer format:test   # Pint (composer format to fix)
```

All three must pass before a pull request is merged. CI runs the tests on PHP 8.2 to 8.5 with
Laravel 12 and 13.

## Adding a provider driver

1. Implement `MohamadZatar\Nafath\Core\Contracts\Driver` in `src/Core/Drivers/`, usually by
   extending `AbstractHttpDriver`.
2. Map the provider's statuses to `NafathStatus` and its error codes to `ProviderException`.
3. Declare a `callbackPolicy()`. A driver without a status endpoint must require the `jwt`
   factor; otherwise set `confirmStatus: true` so callbacks only trigger a status check.
4. Provide a service catalogue with each service's timeout window if the provider publishes one.
5. Add the driver to the dataset in `tests/Core/DriverContractTest.php` and write driver tests
   with recorded responses. Tests must never call a live provider.
6. Document it in `docs/providers/<driver>.md` and update `docs/providers/README.md`.

See [docs/extending.md](docs/extending.md) for details.

## Rules for provider information

- Write your own descriptions. Do not copy text, tables or diagrams from a provider's
  integration documents, and respect any confidentiality terms you agreed to.
- Never commit secrets, provider public keys, sample tokens or real national IDs, including in
  tests and fixtures. Generate test keys at runtime and use synthetic IDs such as `1000000001`.

## Coding standards

- PHP 8.2 syntax; promoted `readonly` properties.
- `declare(strict_types=1)` in every file.
- `src/Core` must not depend on Laravel.
- Keep comments short and only where the code is not self-explanatory.

## Versioning

The core public API (`Nafath`, `Driver`, DTOs, enums, exceptions) and stable drivers follow
semantic versioning. Experimental drivers may change configuration in minor releases; record
every such change in `CHANGELOG.md`.

## Reporting bugs

Open an issue with the driver, PHP and Laravel versions, and a minimal reproduction. Report
security issues privately as described in [SECURITY.md](SECURITY.md).
