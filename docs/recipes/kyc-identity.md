# KYC identity

Some Nafath services return verified identity data along with the approval: names, date of birth, nationality, and more. This recipe shows how to read that data with TCC and with azakaw, how to use `NafathIdentity`, and how to store only what you need.

## Two ways identity arrives

| Provider | How identity arrives | When |
|----------|----------------------|------|
| TCC | Inside the signed callback, in `NafathVerificationCompleted::$identity` | Services that return identity, such as `OpenBankAccount` |
| azakaw | From `Nafath::details()` | After the transaction is completed |

Neither driver stores identity. The `NafathIdentity` object exists in memory only, so it is your job to keep what you need and discard the rest. See [Data protection](../data-protection.md).

## TCC: identity in the callback

Start an `OpenBankAccount` transaction. TCC returns identity claims in the signed token, and the library hands them to your listener.

```php
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Laravel\Facades\Nafath;

$tx = Nafath::start(
    new NafathRequest($nationalId, 'OpenBankAccount', $request->ip()),
    subjectType: 'customers',
    subjectId: $customer->id,
);
```

The service window is 180 seconds. See the [TCC page](../providers/tcc.md).

```php
use Illuminate\Support\Facades\Event;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationCompleted;

Event::listen(NafathVerificationCompleted::class, function (NafathVerificationCompleted $event): void {
    $identity = $event->identity;

    if ($identity === null || $event->transaction->subject_type !== 'customers') {
        return;
    }

    $customer = \App\Models\Customer::find($event->transaction->subject_id);

    if ($customer === null || ! hash_equals($customer->national_id, $identity->idNumber)) {
        return; // the identity is not the person you expected
    }

    $customer->forceFill([
        'name_ar' => $identity->fullNameAr(),
        'name_en' => $identity->fullNameEn(),
        'date_of_birth' => $identity->dateOfBirthGregorian,
        'nafath_verified_at' => now(),
    ])->save();
});
```

> [!WARNING]
> Keep this listener synchronous. A queued listener would put the identity into your queue storage.

`$event->identity` is `null` when the provider sent no identity claims. Always check it.

## azakaw: details after completion

azakaw does not put identity in the webhook. After `NafathVerificationCompleted` fires, call `details()`. Pass only the transaction ID to a queued job so that no personal data enters the queue.

```php
use Illuminate\Support\Facades\Event;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationCompleted;

Event::listen(NafathVerificationCompleted::class, function (NafathVerificationCompleted $event): void {
    if ($event->transaction->driver === 'azakaw') {
        \App\Jobs\FetchNafathIdentity::dispatch($event->transaction->trans_id);
    }
});
```

```php
<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Queueable;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Laravel\Facades\Nafath;

class FetchNafathIdentity implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $transId) {}

    public function handle(): void
    {
        $stored = Nafath::find($this->transId, 'azakaw');

        if ($stored === null) {
            return;
        }

        $identity = Nafath::details(new StatusQuery($this->transId, $stored->random, $stored->nationalId), 'azakaw');

        // Keep only what you need, as in the TCC example.
    }
}
```

The job runs only for completed transactions, because the event fires only then. Do not call `details()` for a transaction that has not completed.

## Reading NafathIdentity

Every property except `idNumber` is nullable, because coverage varies by provider and service. Check before you use a field.

| Property | Notes |
|----------|-------|
| `idNumber` | The 10-digit ID. Always set. |
| `fullNameAr()`, `fullNameEn()` | The full name. Uses the provider's full name, or joins the name parts when there is none. Returns an empty string when nothing is available. |
| `firstNameAr`, `fatherNameAr`, `grandfatherNameAr`, `familyNameAr` and the `En` versions | Name parts as sent. |
| `dateOfBirthGregorian`, `dateOfBirthHijri` | Dates are passed through as the provider formats them. Hijri and Gregorian dates are separate fields. |
| `idIssueDate*`, `idExpiryDate*` | Same rules for dates. |
| `gender`, `nationalityCode`, `nationalityAr`, `nationalityEn` | As sent. |
| `idVersion`, `idIssuePlaceAr`, `idIssuePlaceEn`, `nationalAddress`, `preferredLanguage` | Provider-dependent. |
| `idType()` | An `IdType` from the first digit: citizen, resident, visitor, Umrah visitor, Hajj visitor, or unknown. |
| `raw` | The untouched provider payload, in memory only. Do not log it. |

Because dates arrive in the provider's format, parse them defensively and test with your provider's real format before you rely on them. Do not assume a format from this page.

```php
$type = $identity->idType();

if ($type === \MohamadZatar\Nafath\Core\Enum\IdType::Citizen) {
    // citizen-only rules
}
```

## Store only what you need

Verified identity is personal data. Follow these rules:

- Decide the fields you need before you write the listener. Store those and nothing else.
- Prefer a derived fact to the raw value. For example, store "is over 18" or a verified timestamp instead of a full date of birth, if that meets your need.
- Do not store `raw`.
- Check that `idNumber` matches the person you expected before you attach data to an account.
- Never log identity objects or claims.
- Pass a `subjectType` and `subjectId` to `start()` so that you can erase by subject. See [Data protection](../data-protection.md#erasure-by-subject).

## Next steps

- [TCC provider page](../providers/tcc.md)
- [azakaw provider page](../providers/azakaw.md)
- [Data protection](../data-protection.md)
- [Log in with Nafath](login-with-nafath.md)
