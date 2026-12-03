# Data protection

This page explains what the library stores, for how long, and how to remove it. It is written for projects that must follow the Saudi Personal Data Protection Law (PDPL). It is technical guidance, not legal advice. Ask your legal team how the law applies to your use of Nafath.

## What is stored

The default Laravel repository writes one row per transaction to the `nafath_transactions` table.

| Data | Stored | Notes |
|------|--------|-------|
| National ID, hashed | Always | An HMAC-SHA256 of the ID with a secret key. It binds callbacks to the person the request was sent to. |
| National ID, encrypted | Only when `storage.retain_national_id` is `true` | Encrypted with Laravel's encrypter. Needed by providers whose status endpoint takes the ID, such as azakaw. |
| Provider payload | Yes, redacted | Keys listed in `storage.redact` are masked before storage. The column is encrypted at rest. Cleared after `raw_response_ttl_days`. |
| Transaction metadata | Yes | Driver, transaction ID, service, random number, status, timestamps. |
| Subject reference | Optional | The `subject_type` and `subject_id` you pass to `start()`. |
| Identity details | Never | Names, dates of birth, and addresses are not persisted. |

Identity objects (`NafathIdentity`) exist in memory only. They reach your code in the `NafathVerificationCompleted` event or through `Nafath::details()`. What you do with them from there is your decision. See [KYC identity](recipes/kyc-identity.md).

The model hides `raw_response`, `national_id_hash`, `national_id_encrypted`, and `random` from array and JSON output, so they do not leak into API responses.

> [!WARNING]
> If you make a listener for `NafathVerificationCompleted` queued (`ShouldQueue`), the event is serialized into your queue storage, including any identity claims it carries. Handle identity data in a synchronous listener, or secure and encrypt your queue backend.

## The hash key

The national ID hash uses a secret key, set with `NAFATH_HASH_KEY`. If you do not set it, the library falls back to `APP_KEY`.

- Use a dedicated key. It lets you rotate `APP_KEY` without touching Nafath data.
- Keep it secret. Anyone with the key and a list of candidate IDs can test which IDs appear in your table.
- Treat a change as a break for transactions in flight. A callback is bound to the person by comparing hashes, so a transaction started before a key change will fail binding after it. Change the key when no transactions are waiting.
- The `hash_version` column records which scheme a row used. The library does not rotate keys for you.

## Retention and pruning

Two settings control retention:

| Setting | Default | Effect |
|---------|---------|--------|
| `storage.raw_response_ttl_days` | `7` | The raw payload of a final transaction is cleared after this many days. |
| `storage.prune_after_days` | `30` | Rows older than this are deleted. Age is measured from `completed_at`, or from `created_at` for rows that never completed. |

`nafath:prune` applies both. It is scheduled daily when `schedule` is `true`. Choose values that match your own retention policy and keep them as short as your audit needs allow.

Set `storage.retain_national_id` to `false` when your driver does not need the ID. TCC does not. azakaw does, and `nafath:doctor` reports the conflict if you disable it.

## Erasure by subject

To remove everything for one person, pass the subject you stored at `start()`:

```bash
php artisan nafath:prune --subject-type=users --subject-id=42
```

This deletes all transactions for that subject and prints the count. Pass both options; with only one, the command stops with an error and changes nothing.

Your application must supply the subject at `start()` for this to work. Transactions started without one cannot be erased by subject, though they are removed by the retention cleanup.

## Logging

The library does not log callback bodies, tokens, or identity data. When a callback is rejected it logs the driver name and a short reason, such as "API key mismatch". Follow the same rule in your code:

- Never log the raw callback body, the `response` token, or an `Authorization` header.
- Never log national IDs or identity claims. If you need to correlate, log the transaction ID.
- Do not dump `$event->identity` or `$identity->raw` into logs or error trackers. `raw` holds the untouched provider payload.
- Check that your error tracker does not capture request bodies for the callback route.
- Use `logging.channel` to send package logs to a channel with controlled access and retention.

## Checklist

- [ ] `NAFATH_HASH_KEY` is set to a dedicated secret.
- [ ] `retain_national_id` is `false` unless the driver needs it.
- [ ] Retention values match your policy.
- [ ] You pass a subject to `start()` so erasure requests can be met.
- [ ] You store only the identity fields you need.
- [ ] Listeners that receive identity are not queued without protection.
- [ ] Logs and error trackers do not contain callback bodies or identity data.

## Next steps

- [Configuration](configuration.md#storage)
- [KYC identity](recipes/kyc-identity.md)
- [Callbacks and security](callbacks-and-security.md)
