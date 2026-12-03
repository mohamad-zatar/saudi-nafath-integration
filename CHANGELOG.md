# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html), except for drivers marked
experimental (see the note at the end).

## [Unreleased] - 2.0.0

A complete rewrite. Version 1 could not run as published; see [UPGRADING.md](UPGRADING.md).

### Added

- Framework-agnostic core (`MohamadZatar\Nafath\Core`) built on PSR-18, PSR-17, PSR-7 and PSR-3.
- Laravel 12 and 13 bridge: service provider, facade, configuration, migration, Eloquent
  model and repository, callback route and controller, events, queued confirmation job and
  Artisan commands.
- Drivers: `tcc` (stable), `azakaw` (stable), `elm` (experimental) and `fake` for testing.
- `Nafath::start()`: sends the request, computes a server-side deadline from the service
  window and records the transaction. `Nafath::find()` and `StoredTransaction::effectiveStatus()`.
- Per-driver service catalogue with timeout windows (TCC: Login 60 s, OpenBankAccount 180 s),
  overridable per application. Unknown service names are rejected before any HTTP call.
- Local expiry: `Nafath::expireOverdue()` and the `nafath:expire` command, scheduled every minute.
- Callback pipeline (`CallbackProcessor`) usable with or without Laravel: authentication,
  transaction lookup, idempotency, person/service/random binding, deadline check, optional
  confirmation by polling, and a single atomic status change.
- Driver-declared callback policies. TCC requires the echoed API key and an RS256-signed token.
  Configuration can add factors (including CIDR-aware `ip_allowlist`) but never remove them.
- `ProviderException` with normalized `ProviderError` categories and the provider's own code;
  TCC error envelopes are detected even when returned with HTTP 200.
- `NafathIdentity` with Arabic and English name parts, Gregorian and Hijri dates, nationality,
  ID issue and expiry data, and `IdType` derived from the ID's first digit.
- `NafathRequest` validation (10-digit ID, valid end-user IP) and optional end-user IP
  forwarding (`X-USER-IP` for TCC).
- Per-driver outbound rate limiting and secret masking in transport errors.
- `nafath:doctor` checks credentials, every required callback factor, routes and storage.
- English documentation under `docs/` and an Arabic README.

### Security

- Callback tokens are verified with an asymmetric algorithm and a configured key only;
  symmetric algorithms, `alg: none` and keys taken from the token are refused.
- There is no option to disable callback verification and no "none" verifier.
- The callback route accepts POST only, for drivers listed in `nafath.routes.drivers`, and
  returns no failure detail in the response body.
- National IDs are stored as a keyed HMAC; the ID itself is stored encrypted only when the
  provider's status endpoint needs it. Identity data is never persisted.

### Removed

- The non-functional version 1 source tree and its `nafath_logins` table.

> **Experimental drivers** (`elm`) are exempt from semantic versioning: their configuration
> shape and field mappings may change in a minor release. Such changes are listed here under
> an **Experimental** heading.

## [1.0.1] - 2024-07-23

### Added

- Configurable callback URL.

## [1.0.0] - 2024-07-22

- Initial release.
