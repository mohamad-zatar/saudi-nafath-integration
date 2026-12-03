# Troubleshooting

This page lists common symptoms, their usual causes, and the fix. Start with `php artisan nafath:doctor`, which checks your configuration without making network calls, then check your application log for the line `Nafath callback rejected`, which includes the reason for a rejected callback.

## Symptom, cause, fix

| Symptom | Likely cause | Fix |
|---------|--------------|-----|
| Requests to the provider time out or the connection is refused | Your server's outbound IP address is not allowlisted by the provider, or the provider only accepts traffic from hosts inside Saudi Arabia. | Send your server's public outbound IP to the provider and ask them to allowlist it for the environment you use. Ask whether hosting inside the Kingdom is required. Check that your cloud provider uses a fixed outbound IP, for example through a NAT gateway. |
| `AuthenticationException` on a request | The provider answered 401 or 403. The API key, token, or app ID is wrong, or belongs to another environment. | Check the key for the environment (`NAFATH_TCC_ENV`). Test and production keys are separate. |
| Callback returns `401` | See [Callback 401 reasons](#callback-401-reasons). | Read the logged reason. |
| Callback returns `404` | The transaction was not started with `Nafath::start()`, the driver is not listed in `routes.drivers`, or the callback reached a different environment or database. | See [Callback 404 causes](#callback-404-causes). |
| `ProviderException` with `ActiveTransaction` | The person already has a live request in the Nafath app. | Ask them to answer it on their phone, or wait for it to expire. Do not retry in a loop. |
| Transactions never complete with TCC | TCC has not been given your callback URL, the URL is not an HTTPS fully qualified domain name, or the callback cannot reach your server. | Confirm the registered URL with TCC. It must be HTTPS, use a domain name, and have no IP address or port. Check that the route is enabled and reachable from the internet. |
| Transactions stay `WAITING` past their deadline | The scheduler is not running. | Run `php artisan schedule:run` every minute, or run `nafath:expire` yourself. |
| `ValidationException`: unknown service | The service name is wrong or not offered by the driver. Names are case-sensitive. | Check the spelling against your provider page, or add the service under `drivers.<name>.services`. |
| `ConfigurationException`: fake driver in production | `NAFATH_DRIVER=fake` on a production server. | Set the real driver. Do not enable `allow_fake_in_production` for real users. |
| `ip_allowlist` rejects genuine callbacks | The app sees your load balancer's IP, not the provider's. | Configure trusted proxies. See [Proxies and the real IP](#proxies-and-the-real-ip). |
| Composer asks about `php-http/discovery` | Composer asks you to approve plugins. | Answer yes, or run `composer config allow-plugins.php-http/discovery true`. |
| Status calls on azakaw fail with a validation error | The national ID is not stored, and none was passed. | Keep `storage.retain_national_id` set to `true`. |
| Provider calls pause for several seconds | The azakaw outbound rate limiter is waiting for a free slot. | Lower your request rate, or change `rate_limit.per_minute` if your contract allows more. |

## Callback 401 reasons

The log shows the reason. Match it to a cause.

| Logged reason (start of text) | Cause | Fix |
|-------------------------------|-------|-----|
| `API key mismatch.` | The key the provider sends does not match your configured callback key. The two keys are configured separately, and the value may differ from your outbound key. | Set `NAFATH_TCC_CALLBACK_API_KEY` to the exact key your provider sends in callbacks. |
| `the api_key factor has no expected value configured.` | The callback key is not set. | Set it, then run `nafath:doctor`. |
| `no public key is configured for the jwt factor` | `NAFATH_TCC_PUBLIC_KEY` and `NAFATH_TCC_PUBLIC_KEY_PATH` are both empty or unreadable. | Set one. Check file permissions on the path. In `.env`, write inline keys on one line with `\n` for line breaks. |
| `token verification failed: ...` | The signature does not match the configured public key, the token is expired, or it is not yet valid. | Check that you use the public key for the same environment. If the message says the token expired or is not yet valid, check your server clock and raise `leeway` slightly. |
| `token "iss" claim does not match the configured value.` or `"aud"` | The configured issuer or audience differs from the token. | Copy the values from your provider exactly, or ask them to confirm. Test and production values may differ. |
| `no token found in the "response" body field.` | The callback body is not what the TCC driver expects. | Check that the URL you registered is the TCC route and not another service's. If the provider uses another field name, set `jwt.token_field`. |
| `the callback is for a different person than the transaction.` | The signed `PersonId` does not match the ID the transaction was started with. | A genuine callback should never trigger this. Investigate as a possible attack. |
| `the callback is for a different service than the transaction.` | The signed service name differs from the one you started. | Check that you start and expect the same service. |
| `source IP ... is not allowlisted.` | The `ip_allowlist` factor is enabled and the caller's IP is not listed. | Fix the list or the proxy setup. |
| `the callback does not identify a transaction.` | The body has no transaction ID. | Check the body format and the driver in the URL. |

Clock skew deserves a note. Tokens carry timestamps. If your server's clock is off by more than the `leeway` (60 seconds by default), valid tokens fail. Use NTP on every server.

## Callback 404 causes

- **The transaction was not started with `start()`.** `request()` sends a prompt but does not record it. Callbacks can only be matched to recorded transactions.
- **The driver is not in `routes.drivers`.** The URL names a driver you did not list. Add it.
- **A different environment or database.** The provider calls one URL, but the transaction was recorded somewhere else, for example in staging while the URL points to production. See [Multi-environment callbacks](recipes/multi-environment-callbacks.md).
- **A different `storage.table` or connection.** Check your configuration.

Authentication runs before the transaction lookup. A `404` for an unknown transaction therefore means the callback already passed authentication.

## Proxies and the real IP

`ip_allowlist` compares against the IP address that Laravel reports. Behind a load balancer or CDN, that is the proxy's address unless you tell Laravel to trust it.

In Laravel 12 and 13, set trusted proxies in `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->trustProxies(at: ['10.0.0.0/8']); // your load balancer's addresses
})
```

Trust only your own proxies. If you trust every address, a caller can set a header and pretend to come from an allowlisted IP.

## Next steps

- [Callbacks and security](callbacks-and-security.md)
- [Configuration](configuration.md)
- [Getting credentials](getting-credentials.md)
- [Errors](errors.md)
