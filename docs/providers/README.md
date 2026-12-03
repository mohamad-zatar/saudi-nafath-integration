# Providers

This library connects to Nafath through providers. Each provider has a driver that hides its endpoints, status words, error codes, and callback format behind one interface. This page compares the drivers and helps you choose.

> [!NOTE]
> This is an independent open-source project. It is not affiliated with, endorsed by, or supported by the National Information Center (NIC), SDAIA, Elm, TCC, azakaw, or any other provider. Nafath is a trademark of its respective owner.

## Comparison

| | TCC | azakaw | Elm direct | Fake |
|---|-----|--------|-----------|------|
| Driver name | `tcc` | `azakaw` | `elm` | `fake` |
| Status | Stable | Stable | Experimental | For tests |
| Polling | No | Yes | Yes | Yes |
| Callbacks | Yes | Yes | Yes | Yes |
| Identity | In the signed callback, for some services | By `details()` after completion | `details()` returns the ID number and the raw payload | Scripted |
| Callback authentication | API key and RS256 signature | Webhook key | None required by the driver; add your own | None. Refused in production. |
| Outcome source | The signed token | Re-read from the status endpoint | Re-read from the status endpoint | Re-read from the scripted status |
| Needs the national ID stored | No | Yes | No | Not needed in practice |

Stable means the configuration is settled and follows semantic versioning. Experimental means the configuration may change in a minor release. `nafath:doctor` tells you when a driver is experimental.

## How to choose

You rarely choose freely, because your provider agreement decides which driver you can use. If you can choose, consider:

- **You want callbacks with the strongest proof.** TCC signs its callbacks, so the outcome travels with a signature.
- **You want to poll, or you need identity details after completion.** azakaw has a status endpoint and a details endpoint.
- **You are an onboarded Elm service provider.** Use the Elm driver, and expect to configure field names. It is experimental.
- **You are building.** Use `fake` until you have credentials. See [Testing](../testing.md).

You can configure more than one driver and name the one to use per call:

```php
Nafath::start(new NafathRequest('1000000001'), driver: 'azakaw');
```

List each driver that receives callbacks in `routes.drivers`.

Provider facts on these pages come from public sources and from each provider's own documentation, and can change. Each page carries a review date. Confirm details with your provider.

## Provider pages

- [TCC](tcc.md)
- [azakaw](azakaw.md)
- [Elm (experimental)](elm.md)

## Next steps

- [Getting credentials](../getting-credentials.md)
- [Configuration](../configuration.md)
- [Callbacks and security](../callbacks-and-security.md)
