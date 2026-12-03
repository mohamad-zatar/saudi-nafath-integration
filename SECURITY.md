# Security Policy

## Supported versions

| Version | Supported |
|---|---|
| 2.x | Yes |
| 1.x | No (did not function; upgrade to 2.x) |

## Reporting a vulnerability

Report security issues privately. Do not open a public issue or pull request.

Use GitHub's **Report a vulnerability** form on the repository's Security tab. Include the
affected version, the driver, and steps to reproduce. You will receive an acknowledgement, and
a fix and disclosure date will be agreed with you.

Never include real national IDs, API keys, provider public keys or callback tokens in a report.

## Security model in brief

Full details are in [docs/callbacks-and-security.md](docs/callbacks-and-security.md).

- **Callbacks are untrusted input.** Every driver declares the authentication factors its
  callbacks need, and configuration can add factors but never remove them. A driver that cannot
  confirm outcomes by polling must require a signed token.
- **TCC** callbacks must carry the API key TCC echoes **and** a token signed with the key TCC
  issued to you (RS256). The token's person, service and transaction must match what your
  application started.
- **azakaw** and **Elm** callbacks only trigger a status check; the outcome is read from the
  provider's API and the callback's own status is ignored.
- **Tokens** are verified with an asymmetric algorithm and key from configuration only. `alg:
  none`, symmetric algorithms and keys referenced by the token are refused. `exp`, `nbf` and
  `iat` are checked with a configurable leeway; set `issuer` and `audience` to the values your
  provider issued.
- **One outcome per transaction.** Status changes are a single atomic update, so the completion
  event fires once even when deliveries race.
- **No verification bypass.** There is no "none" verifier and no setting that accepts unverified
  tokens. The `fake` driver refuses to run in production unless explicitly allowed.
- **Responses carry no detail.** Rejected callbacks receive a bare 401 or 404.

## Data protection

- National IDs are stored as a keyed HMAC (`NAFATH_HASH_KEY`). The ID itself is stored
  encrypted only when `storage.retain_national_id` is enabled, which polling providers need.
- Identity data returned by providers is never persisted by the library.
- Provider payloads are redacted before storage, sensitive columns are hidden from
  serialization, and secrets are masked in transport error messages.
- `nafath:prune` enforces retention and supports erasure for a single subject.

## Deployment checklist

- Keep provider public keys, API keys and the hash key out of version control.
- Use separate keys per environment; never fall back from production to test keys.
- If you add the `ip_allowlist` factor, configure your framework's trusted proxies so the client
  IP is resolved correctly.
- Do not log callback request bodies; they contain identity data.
