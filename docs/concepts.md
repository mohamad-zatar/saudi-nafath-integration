# Concepts

This page explains the ideas behind a Nafath verification: how a transaction moves through its lifecycle, what the random number is for, how services and time windows work, and why callbacks and polling differ between providers.

## The transaction lifecycle

A verification is a transaction. It has three stages.

1. **Start.** Your application calls `Nafath::start()` with the person's national ID or iqama number. The provider pushes a prompt to the person's Nafath app and returns a transaction ID and a random number. The library records the transaction with a deadline.
2. **The person responds.** Your application shows the random number. The person opens the Nafath app, sees a few numbers, and picks the one that matches your screen. They may also decline.
3. **Outcome.** The provider reports the result, by callback or by a status endpoint. The library moves the transaction to a final status and dispatches an event.

```text
start() ──> WAITING ──> COMPLETED   (the person picked the right number)
                   ├──> REJECTED    (the person declined)
                   ├──> EXPIRED     (no outcome before the deadline)
                   └──> ERROR       (the provider reported an error)
```

## The random number

The random number is a short code returned by `start()`. The person must choose it in the Nafath app. It ties the prompt on the phone to the screen that started the request.

This matters for security. Anyone who knows a national ID can trigger a prompt on that person's phone. The random number is shown only on the screen that started the request, so a person who approves a prompt they did not start cannot pick the right number by chance alone. Always show it, and tell people to decline a prompt whose number they do not recognize. See [Log in with Nafath](recipes/login-with-nafath.md) for the full risk.

## Services

A service is the kind of verification you request, such as `Login` or `OpenBankAccount`. Providers offer different services. Service names are case-sensitive and are sent as written.

Each service has a window: the time the provider keeps an unanswered request alive. The library uses the window to compute the transaction deadline:

```text
expires_at = now + service window + transaction.grace_seconds
```

If the provider does not publish a window, the library uses the driver's `default_timeout` and then `transaction.default_timeout_seconds`. Some services are biometric, meaning the person is asked for a face match in the app. See [Configuration](configuration.md#transaction-timing) and your provider page for the services each driver knows.

## One active request per person per window

A provider normally allows one active request for a person at a time. If you start a second request while the first is still alive, the provider refuses it and the library throws a `ProviderException` with `ProviderError::ActiveTransaction`. Tell the person to answer the prompt on their phone or wait for it to expire. See [Errors](errors.md).

## Why transactions expire locally

Some providers send no callback when a request times out or when the person picks the wrong number. TCC is one of them. If you only waited for callbacks, those transactions would stay in `WAITING` forever.

To avoid this, `start()` stores a deadline, and `nafath:expire` runs every minute to move overdue transactions to `EXPIRED`. `StoredTransaction::effectiveStatus()` also reports `EXPIRED` for a waiting transaction that is past its deadline, even before the sweep has recorded it. Use it when you show a status to a person.

A callback that arrives after the deadline only expires the transaction. It never completes it.

## Statuses

Every driver maps its provider's vocabulary onto five statuses, defined by `NafathStatus`.

| Status | Meaning | Final |
|--------|---------|-------|
| `WAITING` | The prompt is pending in the app. | No |
| `COMPLETED` | The person approved. | Yes |
| `REJECTED` | The person declined. | Yes |
| `EXPIRED` | The deadline passed without an outcome. | Yes |
| `ERROR` | The provider reported an error, or sent a status the driver does not recognize. | Yes |

Every status except `WAITING` is final. A final transaction never changes again, and later callbacks or polls for it are acknowledged and ignored. A failed transaction is not resumed. The person starts a new one.

## ID types

The first digit of a Saudi identity number tells you the holder category. `IdType::fromId()` reads it, and so do `NafathRequest::idType()` and `NafathIdentity::idType()`.

| First digit | `IdType` case | Holder |
|-------------|---------------|--------|
| 1 | `Citizen` | Saudi citizen |
| 2 | `Resident` | Resident (iqama holder) |
| 3 or 4 | `Visitor` | Visitor |
| 5 | `UmrahVisitor` | Umrah visitor |
| 6 | `HajjVisitor` | Hajj visitor |
| Any other | `Unknown` | Not recognized |

Both national IDs and iqama numbers are 10 digits. `NafathRequest` rejects anything else with a `ValidationException` before any request leaves your server.

## Polling and callbacks

Providers report outcomes in different ways. A driver declares what it supports through `Capability` values, which you can check with `$driver->supports(Capability::Polling)`.

| Capability | Meaning |
|------------|---------|
| `Polling` | The provider has a status endpoint you can query. |
| `Callback` | The provider delivers callbacks to your URL. |
| `Details` | The provider has an endpoint that returns identity details. |
| `IdentityInCallback` | Identity claims arrive inside the signed callback. |
| `StatusRequiresNationalId` | The status endpoint needs the national ID, so it must be kept (encrypted) to confirm callbacks. |

| Capability | `tcc` | `azakaw` | `elm` | `fake` |
|------------|:-----:|:--------:|:-----:|:------:|
| `Polling` | No | Yes | Yes | Yes |
| `Callback` | Yes | Yes | Yes | Yes |
| `Details` | No | Yes | Yes | Yes |
| `IdentityInCallback` | Yes | No | No | No |
| `StatusRequiresNationalId` | No | Yes | No | No |

Practical consequences:

- **TCC** is callback-only. The signed callback is the single source of the outcome. Use callbacks and the local expiry sweep.
- **azakaw** and **Elm** can be polled. A callback is treated only as a trigger, and the library re-reads the real outcome from the status endpoint.
- Web flows should use callbacks. `Nafath::await()` and `nafath:await` poll in a loop and are meant for command-line tools and queued jobs. They throw `UnsupportedCapabilityException` for a driver that cannot poll.

## Next steps

- [Getting started](getting-started.md) to build a first flow
- [Callbacks and security](callbacks-and-security.md) for how outcomes are trusted
- [Errors](errors.md) for what can go wrong
- [Provider overview](providers/README.md) to compare drivers
