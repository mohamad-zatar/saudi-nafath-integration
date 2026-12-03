# TCC

The TCC driver sends Nafath requests through the TCC gateway and receives signed callbacks. It is a stable driver. This page covers its capabilities, configuration, services, callback contract, and error codes.

> [!NOTE]
> This is an independent open-source project. It is not affiliated with, endorsed by, or supported by the National Information Center (NIC), SDAIA, Elm, TCC, azakaw, or any other provider. Nafath is a trademark of its respective owner.

Last reviewed: December 2026

## Capabilities

| Capability | Supported |
|------------|:---------:|
| Polling | No |
| Callback | Yes |
| Details | No |
| Identity in callback | Yes, for services that return it |
| Status requires national ID | No |

TCC has no status endpoint, and it sends no callback when a request times out or the person picks the wrong number. The library therefore expires transactions locally from the service window. Run `nafath:expire` every minute. See [Concepts](../concepts.md).

## Configuration

```dotenv
NAFATH_DRIVER=tcc
NAFATH_TCC_ENV=preproduction
NAFATH_TCC_BASE_URL=
NAFATH_TCC_API_KEY=
NAFATH_TCC_CALLBACK_API_KEY=
NAFATH_TCC_PUBLIC_KEY_PATH=
NAFATH_TCC_JWT_ISSUER=
NAFATH_TCC_JWT_AUDIENCE=
NAFATH_TCC_ACK_BODY=
```

| Variable | Purpose |
|----------|---------|
| `NAFATH_TCC_ENV` | `preproduction` (default) or `production`. |
| `NAFATH_TCC_BASE_URL` | Overrides the environment's base URL. |
| `NAFATH_TCC_API_KEY` | The key for outbound requests. |
| `NAFATH_TCC_CALLBACK_API_KEY` | The key TCC echoes in the `Authorization` header of callbacks. Configured separately from the outbound key; if TCC echoes your outbound key, set both to the same value. |
| `NAFATH_TCC_PUBLIC_KEY` | The public key that signs callbacks, as PEM text with `\n` line breaks. |
| `NAFATH_TCC_PUBLIC_KEY_PATH` | A path to a PEM file. Use this or the inline key. |
| `NAFATH_TCC_JWT_ISSUER` | The issuer value your provider assigns. |
| `NAFATH_TCC_JWT_AUDIENCE` | The audience value your provider assigns. |
| `NAFATH_TCC_ACK_BODY` | The body returned with `200` when a callback is accepted. Empty by default. Set it if TCC expects specific text. |

Set issuer and audience. Without them, a token signed by the right key but meant for another client would be accepted. Full key reference: [Configuration](../configuration.md#tcc).

## Environments

| Environment | Base URL |
|-------------|----------|
| `preproduction` | `https://pre-api.tcc-ltd.sa/nafath-app` |
| `production` | `https://api.tcc-ltd.sa/nafath-app` |

Older deployments may use other hosts. If TCC gives you a different base URL, set `NAFATH_TCC_BASE_URL`. It takes precedence over the environment. An unknown environment name throws a `ConfigurationException` unless a base URL is set.

Your server's IP address must be allowlisted by TCC, and hosting inside Saudi Arabia may be required. See [Troubleshooting](../troubleshooting.md).

## What the driver sends

```text
POST {base}/api/v1/client/authorize/
Authorization: apikey <your outbound key>
Content-Type: application/json
X-USER-IP: <end user IP>        (only when you pass one)

{"id": "1000000001", "action": "SpRequest", "service": "Login"}
```

The response contains `transId` and `random`. The driver returns them as a waiting transaction. `X-USER-IP` carries `NafathRequest::$endUserIp`, the person's IP and not your server's. Set `send_end_user_ip` to `false` to stop sending it. Override the path with `request_path` if TCC instructs you to.

## Services

Service names are case-sensitive and sent as written. The driver rejects names it does not know. To use a service added later, declare it under `drivers.tcc.services`.

| Service | Biometric | Window | Notes |
|---------|:---------:|--------|-------|
| `Login` | No | 60 seconds | |
| `OpenBankAccount` | Yes | 180 seconds | Returns identity claims in the callback. |
| `VerifyUsedDevice` | Yes | Unpublished | |
| `OpenAccount` | Yes | Unpublished | |
| `MoneyTransfer` | Yes | Unpublished | |
| `AddPrecipitant` | Yes | Unpublished | |
| `RequestDigitalServicesEnrollment` | Yes | Unpublished | |
| `CreateCreditCard` | Yes | Unpublished | |
| `PersonalLoan`, `RealEstateLoan`, `RentalLoan`, `VehicleLoan`, `ConsumerismLoan`, `HouseDevicesLoan` | Yes | Unpublished | |
| `RecipientApproval` | No | Unpublished | |
| `DeviceVerificationWithoutBio` | No | Unpublished | |
| `MoneyTransferWithoutBio` | No | Unpublished | |
| `AddRecipientWithoutBio` | No | Unpublished | |
| `DigitalServiceEnrollmentWithoutBio` | No | Unpublished | |
| `CreateCreditCardWithoutBio` | No | Unpublished | |
| `PersonalLoanWithoutBio`, `RealEstateLoanWithoutBio`, `RentalLoanWithoutBio`, `VehicleLoanWithoutBio`, `ConsumerismLoanWithoutBio`, `HouseDevicesLoanWithoutBio` | No | Unpublished | |

For services with an unpublished window, the library uses `drivers.tcc.default_timeout` if set, and otherwise `transaction.default_timeout_seconds` (180 by default). Set the real value for each service you use, under `services`:

```php
'services' => [
    'MoneyTransfer' => ['timeout' => 120],
],
```

Ask TCC for the windows that apply to your account. Which services you may call depends on your agreement.

## The callback contract

TCC sends one request per outcome to your callback URL:

```text
POST https://your-domain.example/nafath/callback/tcc
Authorization: apikey <your callback key>
Content-Type: application/json

{"response": "<signed token>"}
```

The token is signed with RS256. The driver requires two things to pass before it reads anything:

1. The `Authorization` header must match your callback key.
2. The token signature must verify against your configured public key, and the issuer and audience must match when set.

The URL is a single URL. TCC registers one callback URL for your account, and it must be an HTTPS fully qualified domain name, with no IP address and no port. See [Multi-environment callbacks](../recipes/multi-environment-callbacks.md) for how to handle staging.

Claims the driver reads:

| Claim | Used for |
|-------|----------|
| `transId` | Finding the transaction. Required. |
| `status` | The outcome. `COMPLETED` or `REJECTED` map to those statuses. Anything unrecognized becomes `ERROR`. |
| `PersonId` (or `id`) | Binding: must match the ID the transaction was started with. |
| `ServiceName` | Binding: must match the service the transaction was started with. |

The outcome comes from the signed token, never from the unsigned parts of the request.

### Identity claims

When the token contains name claims, the driver builds a `NafathIdentity` and passes it in `NafathVerificationCompleted`. It is returned only for completed transactions, and it is never stored. Identity is built when at least one of the first-name or full-name claims is present, as for `OpenBankAccount`.

| Claim | `NafathIdentity` property |
|-------|--------------------------|
| `id` (or `PersonId`) | `idNumber` |
| `first_name#ar` / `first_name#en` | `firstNameAr` / `firstNameEn` |
| `father_name#ar` / `father_name#en` | `fatherNameAr` / `fatherNameEn` |
| `grand_name#ar` / `grand_name#en` | `grandfatherNameAr` / `grandfatherNameEn` |
| `family_name#ar` / `family_name#en` | `familyNameAr` / `familyNameEn` |
| `full_name#ar` / `full_name#en` | `fullNameAr` / `fullNameEn` |
| `dob#g` | `dateOfBirthGregorian` |
| `dob#h` | `dateOfBirthHijri` |
| `gender` | `gender` |
| `nationality` | `nationalityCode` |
| `nationality#ar` / `nationality#en` | `nationalityAr` / `nationalityEn` |
| `id_issue_date#g` / `id_issue_date#h` | `idIssueDateGregorian` / `idIssueDateHijri` |
| `id_expiry_date#g` / `id_expiry_date#h` | `idExpiryDateGregorian` / `idExpiryDateHijri` |
| `id_version` | `idVersion` |
| `card_issue_place#ar` / `card_issue_place#en` | `idIssuePlaceAr` / `idIssuePlaceEn` |
| `language` | `preferredLanguage` |

The whole claim set is also available in `raw`, in memory only. See [KYC identity](../recipes/kyc-identity.md).

## Error codes

TCC reports business errors with a code such as `400-N100`, and can send them with HTTP 200. The driver reads the body and maps codes to `ProviderError`. The full table is in [Errors](../errors.md#how-tcc-error-codes-map). The ones you meet most often:

| Code | Category | Meaning |
|------|----------|---------|
| `400-N100` | `ActiveTransaction` | The person already has a live request. |
| `400-N021` | `RateLimited` | You are sending too fast. |
| `400-N005` | `Unauthorized` | The gateway refused your authorization. |
| `400-N069` | `Expired` | The request timed out. |

## Limitations

- No status endpoint, so you cannot poll. `nafath:await` fails for this driver.
- No callback on timeout or a wrong number. Rely on local expiry.
- One callback URL per account, which makes staging hard. See the recipe above.
- Identity arrives only inside the callback, and only for services that return it.
- Window lengths for most services are not published. Set them from your agreement.

## Next steps

- [Callbacks and security](../callbacks-and-security.md)
- [Errors](../errors.md)
- [Getting credentials](../getting-credentials.md)
- [Provider overview](README.md)
