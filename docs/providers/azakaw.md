# azakaw

The azakaw driver connects to azakaw's ExtNafath API. It supports polling, a details endpoint, and webhook callbacks. It is a stable driver. This page covers its endpoints, authentication, status vocabulary, webhook, and identity mapping.

> [!NOTE]
> This is an independent open-source project. It is not affiliated with, endorsed by, or supported by the National Information Center (NIC), SDAIA, Elm, TCC, azakaw, or any other provider. Nafath is a trademark of its respective owner.

Last reviewed: December 2026

The provider documents this API at <https://documentation.azakaw.com/docs/apis/core/nafath>. Read it alongside this page.

## Capabilities

| Capability | Supported |
|------------|:---------:|
| Polling | Yes |
| Callback | Yes |
| Details | Yes |
| Identity in callback | No |
| Status requires national ID | Yes |

## Configuration

```dotenv
NAFATH_DRIVER=azakaw
NAFATH_AZAKAW_BASE_URL=
NAFATH_AZAKAW_TOKEN=
NAFATH_AZAKAW_WEBHOOK_KEY=
```

| Variable | Purpose |
|----------|---------|
| `NAFATH_AZAKAW_BASE_URL` | The API host you receive from azakaw. There is no default. |
| `NAFATH_AZAKAW_TOKEN` | The bearer token for outbound requests. |
| `NAFATH_AZAKAW_WEBHOOK_KEY` | The value azakaw sends in the `apiKey` header on webhooks. |

Full key reference: [Configuration](../configuration.md#azakaw).

## Endpoints

| Operation | Method | Path | Body |
|-----------|--------|------|------|
| Request | POST | `/ExtNafath/request` | `{"nationalId": "..."}` |
| Status | POST | `/ExtNafath/status` | `{"transId": "...", "random": "...", "nationalId": "..."}` |
| Details | GET | `/ExtNafath/details/{transId}` | none |

Paths can be changed under `drivers.azakaw.paths`.

- **Authentication:** `Authorization: Bearer <token>`.
- **Result envelope:** responses wrap the data in a `result` object, which the driver unwraps.
- **Status vocabulary:** `WAITING`, `COMPLETED`, `REJECTED`, `EXPIRED`, `ERROR`. These map one to one onto `NafathStatus`. Any other word becomes `ERROR` and a warning is logged.
- **Service name:** the request does not carry a service name. The library still checks the name and uses it to compute the deadline. Set `default_timeout` to match your agreement.
- **Rate limit:** the driver limits itself to 10 requests per minute by default (`rate_limit.per_minute`). The limiter is per process. When the limit is reached, the call waits for a free slot, so a web request can pause. Set `0` to disable it.

## The national ID is needed for status

The status endpoint requires the national ID. The driver reports `Capability::StatusRequiresNationalId`, and the library reads the ID from storage when it confirms a callback or runs `nafath:status`. Keep `storage.retain_national_id` set to `true`. Without the ID, `status()` throws a `ValidationException`. See [Data protection](../data-protection.md).

## Webhook

azakaw posts unsigned JSON to your callback URL and sends your webhook key in the `apiKey` header. The driver requires that header to match `NAFATH_AZAKAW_WEBHOOK_KEY`.

Because the body is unsigned, the library treats the webhook only as a trigger. It discards the status in the body and re-reads the outcome from the status endpoint. A forged "completed" webhook cannot complete a transaction. The driver reads `transId` and, if present, `random`, and checks the random number against the transaction.

If the status endpoint cannot be reached, the callback is deferred and a retry job runs, unless you set `callback.on_confirmation_failure` to `reject`. See [Callbacks and security](../callbacks-and-security.md).

Register the callback URL `https://your-domain.example/nafath/callback/azakaw` with azakaw, and list `azakaw` in `routes.drivers`.

## Details mapping

`Nafath::details(new StatusQuery($transId), 'azakaw')` calls the details endpoint and returns a `NafathIdentity`. Call it after the transaction is completed.

| azakaw field | `NafathIdentity` property |
|--------------|--------------------------|
| `idNumber` | `idNumber` |
| `englishFirstName` | `firstNameEn` |
| `englishSecondName` | `fatherNameEn` |
| `englishThirdName` | `grandfatherNameEn` |
| `englishLastName` | `familyNameEn` |
| `dateOfBirthG` | `dateOfBirthGregorian` |
| `gender` | `gender` |
| `nationalityCode` | `nationalityCode` |
| `nationalityDesc` | `nationalityEn` |
| `idExpiryDateG` | `idExpiryDateGregorian` |
| `nationalAddress` | `nationalAddress` |

Fields that azakaw does not return, such as Arabic names and Hijri dates, stay `null`. The untouched payload is in `raw`.

## Limitations

- English names and Gregorian dates only.
- A per-process outbound rate limit, not a shared one.
- Identity is not in the callback. Call `details()` after completion.

## Next steps

- [KYC identity](../recipes/kyc-identity.md)
- [Callbacks and security](../callbacks-and-security.md)
- [Data protection](../data-protection.md)
- [Provider overview](README.md)
