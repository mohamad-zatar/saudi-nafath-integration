# Documentation

This is the documentation for `mohamad-zatar/saudi-nafath-integration`, a PHP 8.2+ SDK and Laravel bridge for Nafath (نفاذ) identity verification through TCC, azakaw, or the Elm direct route. Start with [Getting started](getting-started.md) if you are new, and read [Callbacks and security](callbacks-and-security.md) before you go to production.

> [!NOTE]
> This is an independent open-source project. It is not affiliated with, endorsed by, or supported by the National Information Center (NIC), SDAIA, Elm, TCC, azakaw, or any other provider. Nafath is a trademark of its respective owner.

## Getting started

| Page | What it covers |
|------|----------------|
| [Getting started](getting-started.md) | Requirements, installation, configuration, a complete first flow in Laravel, and plain-PHP usage. |
| [Getting credentials](getting-credentials.md) | How access to Nafath works, what providers ask for, what you receive, and a pre-onboarding checklist. |
| [Concepts](concepts.md) | The transaction lifecycle, the random number, services, statuses, ID types, and polling versus callbacks. |

## Guides

| Page | What it covers |
|------|----------------|
| [Configuration](configuration.md) | Every key in `config/nafath.php` and every environment variable. |
| [Callbacks and security](callbacks-and-security.md) | The threat model, per-driver callback policy, the seven processing steps, and using the processor outside Laravel. |
| [Errors](errors.md) | The exception hierarchy, `ProviderError` categories, TCC error codes, and a controller example. |
| [Data protection](data-protection.md) | What is stored, retention, erasure, and logging guidance for PDPL-oriented projects. |
| [Testing](testing.md) | The `fake` driver, testing listeners, and testing signed callbacks with your own key pair. |
| [Extending](extending.md) | Writing a driver and adding a custom callback factor. |
| [Troubleshooting](troubleshooting.md) | Symptom, cause, and fix for the most common problems. |

## Providers

| Page | What it covers |
|------|----------------|
| [Provider overview](providers/README.md) | A comparison of the drivers and how to choose one. |
| [TCC](providers/tcc.md) | The stable TCC driver: services, signed callbacks, identity claims, and error codes. |
| [azakaw](providers/azakaw.md) | The stable azakaw driver: endpoints, webhook, and identity details. |
| [Elm (experimental)](providers/elm.md) | The experimental Elm direct-route driver and its configurable field map. |

## Recipes

| Page | What it covers |
|------|----------------|
| [Log in with Nafath](recipes/login-with-nafath.md) | A secure passwordless login pattern for Laravel. |
| [KYC identity](recipes/kyc-identity.md) | Reading verified identity data with TCC or azakaw. |
| [Multi-environment callbacks](recipes/multi-environment-callbacks.md) | A design for receiving callbacks in staging when the provider registers one URL. |

## Reference

The reference material is spread across the guides above:

- Config keys and environment variables: [Configuration](configuration.md)
- Exceptions and `ProviderError`: [Errors](errors.md)
- Statuses, ID types, and capabilities: [Concepts](concepts.md)
- Artisan commands: [Getting started](getting-started.md#artisan-commands) and [Configuration](configuration.md#schedule)
- Fake driver API: [Testing](testing.md)
