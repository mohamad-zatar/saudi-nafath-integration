# Getting credentials

Developers often ask how to obtain a Nafath API key or domain. This page explains how access works in practice and what to prepare. The short answer is that there is no self-service sign-up, and this library cannot issue credentials for you.

## How access works

Nafath is the national single sign-on service of Saudi Arabia. Access is granted to registered entities through an agreement, not through a developer portal where you create a key yourself.

To use Nafath you need:

1. A registered Saudi entity, such as a company with a commercial registration or a government body.
2. An agreement with a provider that is allowed to deliver Nafath to you.

The library is a client for those providers. It sends requests, verifies callbacks, and tracks transactions. It does not talk to anyone on your behalf during onboarding and it cannot generate an API key, a callback key, or a signing key.

## Routes to access

| Route | What it means | Driver in this library |
|-------|---------------|------------------------|
| Directly with Elm | You follow Elm's own onboarding to become a Nafath service provider. | `elm` (experimental) |
| An aggregator | You contract a company that already holds access and exposes an API to you. TCC and azakaw are two examples. | `tcc`, `azakaw` |
| A vendor that embeds Nafath | A product you already use, such as a banking or onboarding platform, offers Nafath inside its own service. | Not applicable. You use the vendor's integration. |

The aggregator route is the usual one for a company that wants to start quickly. Which route suits you depends on your use case, your sector, and your regulator. Ask each provider what it requires.

## What providers typically ask for

Requirements differ per provider, and some ask for more. Expect most of the following:

- Proof of your entity, usually a commercial registration.
- A description of your use case and the Nafath services you need, for example login or bank account opening.
- A callback URL, if the provider sends callbacks. Providers commonly require an HTTPS fully qualified domain name, with no IP address and no port number.
- The public source IP addresses of your servers, so that the provider can allowlist them. Plan for a stable outbound IP in each environment.
- Contact details for technical and legal matters.

## What you typically receive

Again this varies, but a provider usually gives you some or all of these:

| Item | Used for | Where it goes |
|------|----------|---------------|
| Test (pre-production) API key | Sending requests in your test environment | The driver's outbound key, for example `NAFATH_TCC_API_KEY` |
| Production API key | Sending requests in production | The same variable, in your production environment |
| Callback key | A key the provider echoes back to you on each callback | For TCC, `NAFATH_TCC_CALLBACK_API_KEY` |
| Public key | Verifying the signature on callback tokens | `NAFATH_TCC_PUBLIC_KEY` or `NAFATH_TCC_PUBLIC_KEY_PATH` |
| Issuer and audience values | Checking that a signed token was meant for you | `NAFATH_TCC_JWT_ISSUER`, `NAFATH_TCC_JWT_AUDIENCE` |
| Service list | The Nafath services you are allowed to call | The `service` you pass in `NafathRequest` |
| Base URL | Where to send requests | A driver base URL variable, where the provider does not publish one |

> [!NOTE]
> The outbound API key and the callback key are configured separately. Some providers echo the outbound key in callbacks and some issue a dedicated callback key; set the callback key to whatever value your provider actually sends. See [Callbacks and security](callbacks-and-security.md).

## Contract, fees, and lead time

Commercial terms, fees, and how long onboarding takes are set by each provider and can change. They are not part of this project. Ask the provider directly and get the answers in writing.

## Pre-onboarding checklist

Before you contact a provider, prepare the following.

- [ ] Your entity details and commercial registration are ready.
- [ ] You know which Nafath services you need, and why.
- [ ] You can host your application in a way the provider accepts. Ask whether servers must be inside Saudi Arabia.
- [ ] You have a stable public outbound IP address for each environment you will connect.
- [ ] You have a production domain that serves HTTPS with a valid certificate, for the callback URL.
- [ ] You know your plan for staging callbacks. Many providers register a single callback URL. See [Multi-environment callbacks](recipes/multi-environment-callbacks.md).
- [ ] You have a secret store for the keys, so that they never enter your source repository.
- [ ] You have considered your data protection duties. See [Data protection](data-protection.md).

## Next steps

- [Getting started](getting-started.md) once you have credentials
- [Provider overview](providers/README.md) to compare the drivers
- [Testing](testing.md) to build your integration with the `fake` driver while you wait for access
