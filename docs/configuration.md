# Configuration

All settings live in `config/nafath.php`, which you publish with `php artisan vendor:publish --tag=nafath-config`. This page lists every key and every environment variable, with defaults. Outside Laravel, pass an array of the same shape to `DriverManager`.

## Top-level keys

| Key | Env var | Default | Description |
|-----|---------|---------|-------------|
| `default` | `NAFATH_DRIVER` | `tcc` | The driver used when none is named: `tcc`, `azakaw`, `elm`, or `fake`. |
| `drivers` | | see below | One block per driver. |
| `callback` | | see below | Settings shared by all drivers' callbacks. |
| `transaction` | | see below | Deadline calculation. |
| `http` | | see below | Timeouts and retry policy. |
| `polling` | | see below | Used by `Nafath::await()`. |
| `routes` | | see below | The callback route. |
| `storage` | | see below | Table, hashing, redaction, and retention. |
| `schedule` | | `true` | Schedule `nafath:expire` and `nafath:prune` automatically. |
| `logging.channel` | `NAFATH_LOG_CHANNEL` | `null` | Log channel for the package. `null` uses your default channel. |
| `allow_fake_in_production` | `NAFATH_ALLOW_FAKE_IN_PRODUCTION` | `false` | Allow the `fake` driver to resolve in production. Leave it off. |

Drivers are validated when first used, not at boot. An unconfigured driver never breaks an application that does not use it.

## Environment variables

| Variable | Used by | Purpose |
|----------|---------|---------|
| `NAFATH_DRIVER` | `default`, `routes.drivers` | Default driver. |
| `NAFATH_TCC_ENV` | `drivers.tcc.environment` | `preproduction` or `production`. |
| `NAFATH_TCC_BASE_URL` | `drivers.tcc.base_url` | Overrides the environment's base URL. |
| `NAFATH_TCC_API_KEY` | `drivers.tcc.api_key` | Outbound key for requests. |
| `NAFATH_TCC_ACK_BODY` | `drivers.tcc.ack_body` | Body returned to TCC when a callback is accepted. |
| `NAFATH_TCC_CALLBACK_API_KEY` | `drivers.tcc.callback.api_key.value` | Key TCC echoes on callbacks. |
| `NAFATH_TCC_PUBLIC_KEY` | `drivers.tcc.callback.jwt.public_key` | PEM public key, inline. |
| `NAFATH_TCC_PUBLIC_KEY_PATH` | `drivers.tcc.callback.jwt.public_key_path` | Path to a PEM public key file. |
| `NAFATH_TCC_JWT_ISSUER` | `drivers.tcc.callback.jwt.issuer` | Expected token issuer. |
| `NAFATH_TCC_JWT_AUDIENCE` | `drivers.tcc.callback.jwt.audience` | Expected token audience. |
| `NAFATH_AZAKAW_BASE_URL` | `drivers.azakaw.base_url` | azakaw API host. |
| `NAFATH_AZAKAW_TOKEN` | `drivers.azakaw.token` | Bearer token. |
| `NAFATH_AZAKAW_WEBHOOK_KEY` | `drivers.azakaw.callback.api_key.value` | Value of the webhook `apiKey` header. |
| `NAFATH_ELM_BASE_URL` | `drivers.elm.base_url` | Elm API host. |
| `NAFATH_ELM_APP_ID` | `drivers.elm.app_id` | Sent as the `APP-ID` header. |
| `NAFATH_ELM_APP_KEY` | `drivers.elm.app_key` | Sent as `APP-KEY` when set. |
| `NAFATH_ROUTES_ENABLED` | `routes.enabled` | Turns the callback route on. |
| `NAFATH_HASH_KEY` | `storage.hash_key` | HMAC key for national ID hashes. Falls back to `APP_KEY`. |
| `NAFATH_LOG_CHANNEL` | `logging.channel` | Log channel name. |
| `NAFATH_ALLOW_FAKE_IN_PRODUCTION` | `allow_fake_in_production` | See above. |

> [!NOTE]
> To put a multi-line PEM key in `.env`, write it on one line in quotes with `\n` where the line breaks go. The verifier converts literal `\n` sequences back into line breaks. Alternatively, store the key in a file and set `NAFATH_TCC_PUBLIC_KEY_PATH`.

## Drivers

Each block under `drivers` has a `driver` key naming its type (`tcc`, `azakaw`, `elm`, `fake`, or one you register with [`DriverManager::extend()`](extending.md)). The block name can differ from the type, which lets you run two accounts of the same provider.

### TCC

| Key | Env var | Default | Description |
|-----|---------|---------|-------------|
| `driver` | | `tcc` | |
| `environment` | `NAFATH_TCC_ENV` | `preproduction` | `preproduction` or `production`. Any other value throws a `ConfigurationException` unless `base_url` is set. |
| `base_url` | `NAFATH_TCC_BASE_URL` | `null` | When set, replaces the URL derived from `environment`. |
| `api_key` | `NAFATH_TCC_API_KEY` | `null` | Required to send a request. |
| `send_end_user_ip` | | `true` | Sends `NafathRequest::$endUserIp` as the `X-USER-IP` header when present. |
| `default_timeout` | | `null` | Seconds for services that have no published window. |
| `services` | | `[]` | Per-service overrides. See [Service overrides](#service-overrides). |
| `ack_body` | `NAFATH_TCC_ACK_BODY` | empty | Body returned with HTTP 200 on an accepted callback. |
| `callback` | | see below | Factor configuration. |

TCC callback block:

```php
'callback' => [
    'api_key' => [
        'header' => 'Authorization',
        'scheme' => 'apikey',
        'value' => env('NAFATH_TCC_CALLBACK_API_KEY'),
    ],
    'jwt' => [
        'algorithm' => 'RS256',
        'public_key' => env('NAFATH_TCC_PUBLIC_KEY'),
        'public_key_path' => env('NAFATH_TCC_PUBLIC_KEY_PATH'),
        'issuer' => env('NAFATH_TCC_JWT_ISSUER'),
        'audience' => env('NAFATH_TCC_JWT_AUDIENCE'),
        'leeway' => 60,
        'token_field' => 'response',
    ],
    'factors' => [],
    'ip_allowlist' => ['allow' => []],
],
```

### azakaw

| Key | Env var | Default | Description |
|-----|---------|---------|-------------|
| `driver` | | `azakaw` | |
| `base_url` | `NAFATH_AZAKAW_BASE_URL` | `null` | Required. There is no public default host. |
| `token` | `NAFATH_AZAKAW_TOKEN` | `null` | Required. Sent as `Authorization: Bearer`. |
| `paths.request` | | `/ExtNafath/request` | |
| `paths.status` | | `/ExtNafath/status` | |
| `paths.details` | | `/ExtNafath/details/{transId}` | `{transId}` is replaced with the URL-encoded transaction ID. |
| `default_timeout` | | `null` | Seconds used to compute the deadline. |
| `rate_limit.per_minute` | | `10` | Outbound requests per minute. `0` disables the limit. |
| `callback.api_key` | | header `apiKey`, no scheme, value from `NAFATH_AZAKAW_WEBHOOK_KEY` | |
| `callback.factors` | | `[]` | Extra factors. |

### Elm (experimental)

| Key | Env var | Default | Description |
|-----|---------|---------|-------------|
| `driver` | | `elm` | |
| `base_url` | `NAFATH_ELM_BASE_URL` | `https://nafath.api.elm.sa` | |
| `app_id` | `NAFATH_ELM_APP_ID` | `null` | Required. Sent as `APP-ID`. |
| `app_key` | `NAFATH_ELM_APP_KEY` | `null` | Optional. Sent as `APP-KEY` when set. |
| `paths.request` | | `/api/v1/mfa/request` | |
| `paths.status` | | `/api/v1/mfa/request/status` | |
| `paths.info` | | `/api/v1/mfa/request/info` | |
| `send_service` | | `true` | Include the service name in the request body. |
| `field_map` | | `[]` | Rename request and response fields. Keys: `national_id`, `trans_id`, `random`, `status`, `service`, `id_number`. |
| `default_timeout` | | `null` | Seconds used to compute the deadline. |
| `callback.factors` | | `[]` | Extra factors. Elm requires none by default. |

### fake

```php
'fake' => ['driver' => 'fake'],
```

No other keys. It refuses to resolve in production unless `allow_fake_in_production` is `true`. See [Testing](testing.md).

### Service overrides

Under `drivers.<name>.services`, you can change a known service or add one that the provider introduced after this release:

```php
'services' => [
    'Login' => ['timeout' => 90],
    'NewService' => ['biometric' => true, 'timeout' => 120],
],
```

| Key | Type | Meaning |
|-----|------|---------|
| `timeout` | positive integer | Window in seconds. A non-positive value clears the window. |
| `biometric` | boolean | Whether the service asks for a face match. |
| `identity` | boolean | Whether the service returns identity claims. |

TCC rejects service names it does not know with a `ValidationException`, so add new services here. azakaw and Elm accept any name.

## Callback settings

| Key | Default | Description |
|-----|---------|-------------|
| `callback.on_confirmation_failure` | `defer` | For providers whose callbacks are confirmed by polling. `defer` queues a `ConfirmNafathCallback` retry job when the provider is unreachable. `reject` throws, so the route returns an error and the provider can redeliver. |

The global `callback` block is merged with each driver's own `callback` block, and the driver's keys win. The `factors` lists are combined: a factor listed globally applies to every driver, in addition to the driver's own extra factors and the factors the driver requires.

### Factor blocks

The factors that a driver requires are fixed in code. Configuration can add factors through `callback.factors`, but it can never remove one. See [Callbacks and security](callbacks-and-security.md).

| Factor | Config keys | Notes |
|--------|-------------|-------|
| `api_key` | `header` (default `Authorization`), `scheme` (optional prefix), `value` | Constant-time comparison. Fails if `value` is empty. |
| `jwt` | `algorithm` (default `RS256`), `public_key`, `public_key_path`, `issuer`, `audience`, `leeway` (default `60`), `token_field` (default `response`) | Asymmetric algorithms only. Key and algorithm come from config, never from the token. |
| `shared_secret` | `secret`, `header` (default `X-Nafath-Signature`) | HMAC-SHA256 over the raw body. An optional `sha256=` prefix is accepted. |
| `basic` | `username`, `password` | HTTP Basic credentials. |
| `ip_allowlist` | `allow` (list of IPs or CIDR ranges) | Additional factor only. Fails if the list is empty. |

To add an IP allowlist to TCC:

```php
'callback' => [
    // api_key and jwt blocks as above ...
    'factors' => ['ip_allowlist'],
    'ip_allowlist' => ['allow' => ['203.0.113.0/24', '198.51.100.7']],
],
```

Behind a proxy or load balancer, configure Laravel's trusted proxies so the real client IP is used. See [Troubleshooting](troubleshooting.md).

## Transaction timing

| Key | Default | Description |
|-----|---------|-------------|
| `transaction.grace_seconds` | `15` | Added to the service window to allow for network delay. Minimum `0`. |
| `transaction.default_timeout_seconds` | `180` | Window for services with no published or configured window. Minimum `30`. |

The deadline is the service window plus the grace period. The window comes from, in order: a `services` override, the driver's published value, the driver's `default_timeout`, and finally `transaction.default_timeout_seconds`.

## HTTP

| Key | Default | Description |
|-----|---------|-------------|
| `http.timeout` | `15` | Total request timeout in seconds. |
| `http.connect_timeout` | `5` | Connection timeout in seconds. |
| `http.retry.status` | `attempts: 3`, `base_delay_ms: 200` | Retry policy for status calls. Delay doubles each attempt. |
| `http.retry.details` | `attempts: 3`, `base_delay_ms: 200` | Retry policy for details calls. |
| `http.retry_on` | `[429, 502, 503, 504]` | HTTP statuses that trigger a retry. |

> [!WARNING]
> The request call is never retried, whatever the configuration says. Each request pushes a new prompt to the person's phone, so a retry could send two prompts.

The timeouts apply to the HTTP client the Laravel bridge builds. If you build the `DriverManager` yourself, configure timeouts on the PSR-18 client you pass in.

## Polling

| Key | Default | Description |
|-----|---------|-------------|
| `polling.interval` | `3` | Seconds between polls in `Nafath::await()`. Minimum `1`. |
| `polling.max_attempts` | `40` | Maximum polls. Minimum `1`. |

## Routes

| Key | Env var | Default | Description |
|-----|---------|---------|-------------|
| `routes.enabled` | `NAFATH_ROUTES_ENABLED` | `false` | Register the callback route. |
| `routes.prefix` | | `nafath` | URL prefix. The route is `POST /{prefix}/callback/{driver}`. |
| `routes.middleware` | | `['api']` | Middleware group for the route. |
| `routes.drivers` | | `[NAFATH_DRIVER or 'tcc']` | Drivers that may receive callbacks. Any other driver gets `404`. |

List every driver you receive callbacks for, for example `['tcc', 'azakaw']`. The route is excluded from CSRF verification.

## Storage

| Key | Env var | Default | Description |
|-----|---------|---------|-------------|
| `storage.table` | | `nafath_transactions` | Table name. Set before you migrate. |
| `storage.retain_national_id` | | `true` | Keep the national ID, encrypted. Providers whose status endpoint needs it (azakaw) require this. |
| `storage.hash_key` | `NAFATH_HASH_KEY` | `null` | HMAC key for the national ID hash. Falls back to `APP_KEY`. |
| `storage.hash_version` | | `1` | Recorded in each row's `hash_version` column. |
| `storage.redact` | | list of identity field names | Keys whose values are masked before a payload is stored. |
| `storage.prune_after_days` | | `30` | Rows older than this are deleted by `nafath:prune`. |
| `storage.raw_response_ttl_days` | | `7` | Raw payloads of final transactions are cleared after this many days. |

`storage.redact` matches key names case-insensitively and at any depth. The default list is `idNumber`, `nationalId`, `nationalAddress`, `englishFirstName`, `englishSecondName`, `englishThirdName`, `englishLastName`, `dateOfBirthG`, `gender`, `idExpiryDateG`, `nationalityDesc`, `nationalityCode`. See [Data protection](data-protection.md).

## Schedule

When `schedule` is `true`, the package registers:

- `nafath:expire` every minute, without overlapping.
- `nafath:prune` daily.

Set `schedule` to `false` if you manage the scheduler yourself. `nafath:doctor` then reminds you to run both commands.

## Logging

`logging.channel` selects the log channel for the package. It receives transport retry notices, warnings about unknown provider statuses, and one warning for each rejected callback, with the driver and the reason. It never receives callback bodies or tokens. See [Data protection](data-protection.md#logging).

## Next steps

- [Getting started](getting-started.md)
- [Callbacks and security](callbacks-and-security.md)
- [Provider overview](providers/README.md)
- [Troubleshooting](troubleshooting.md)
