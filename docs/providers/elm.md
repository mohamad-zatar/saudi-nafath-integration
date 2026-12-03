# Elm (experimental)

The Elm driver targets the direct Elm route to Nafath. It is experimental: the paths are publicly reported, but the request and response schemas are shared only with onboarded providers, so field names are configurable. Configuration keys may change in a minor release.

> [!NOTE]
> This is an independent open-source project. It is not affiliated with, endorsed by, or supported by the National Information Center (NIC), SDAIA, Elm, TCC, azakaw, or any other provider. Nafath is a trademark of its respective owner.

Last reviewed: December 2026

> [!WARNING]
> Use this driver only if you are an onboarded provider with access to the schemas. Without them you cannot know the field names, and the defaults are guesses.

## Capabilities

| Capability | Supported |
|------------|:---------:|
| Polling | Yes |
| Callback | Yes |
| Details | Yes, minimal |
| Identity in callback | No |
| Status requires national ID | No |

`details()` returns a `NafathIdentity` with the ID number and the untouched payload in `raw`. Read other fields from `raw` yourself.

## Configuration

```dotenv
NAFATH_DRIVER=elm
NAFATH_ELM_BASE_URL=https://nafath.api.elm.sa
NAFATH_ELM_APP_ID=
NAFATH_ELM_APP_KEY=
```

| Variable | Purpose |
|----------|---------|
| `NAFATH_ELM_BASE_URL` | Defaults to `https://nafath.api.elm.sa`. |
| `NAFATH_ELM_APP_ID` | Sent as the `APP-ID` header. Required. |
| `NAFATH_ELM_APP_KEY` | Sent as the `APP-KEY` header when set. Optional. |

Full key reference: [Configuration](../configuration.md#elm-experimental).

## Paths and authentication

The paths below are publicly reported. You can change each one under `drivers.elm.paths`.

| Operation | Method | Default path |
|-----------|--------|--------------|
| Request | POST | `/api/v1/mfa/request` |
| Status | POST | `/api/v1/mfa/request/status` |
| Info | GET | `/api/v1/mfa/request/info` |

Requests carry the `APP-ID` header. The `APP-KEY` header is sent only if you set a value.

## The field map

Schemas are shared only with onboarded service providers, so the driver lets you rename every field it reads or writes. Use the values from your onboarding material.

```php
'field_map' => [
    'national_id' => 'nationalId',
    'trans_id' => 'transId',
    'random' => 'random',
    'status' => 'status',
    'service' => 'service',
    'id_number' => 'idNumber',
],
```

Every key is optional. A missing key uses the value shown. Set `send_service` to `false` if the request must not include the service name.

Status words that the provider uses must map to `WAITING`, `COMPLETED`, `REJECTED`, `EXPIRED`, or `ERROR`. A word the driver does not recognize becomes `ERROR` and a warning is logged.

## Callbacks

The driver requires no authentication factor, because it never trusts the callback's own status. It reads the transaction ID, then re-reads the real outcome from the status endpoint. This means a forged callback cannot complete a transaction.

An open endpoint still lets anyone trigger status checks against your provider account. Limit it by adding a factor:

```php
'callback' => [
    'factors' => ['ip_allowlist'],
    'ip_allowlist' => ['allow' => ['203.0.113.0/24']],
],
```

Use whichever factor your onboarding material supports (`ip_allowlist`, `shared_secret`, `basic`, `api_key`). See [Callbacks and security](../callbacks-and-security.md).

## What onboarding gives you

Expect the schemas, the status words, your `APP-ID`, the credentials for each environment, the way callbacks are delivered, and the list of services. Your provider agreement states exactly what you receive. See [Getting credentials](../getting-credentials.md).

## Limitations

- Experimental: configuration shapes may change in a minor release.
- No built-in service catalogue or window. Set `default_timeout` or per-service timeouts.
- Identity details are minimal.
- Without a callback factor, the callback endpoint is open to status-check triggers.

## Next steps

- [Configuration](../configuration.md)
- [Callbacks and security](../callbacks-and-security.md)
- [Extending](../extending.md) if you need different behavior
- [Provider overview](README.md)
