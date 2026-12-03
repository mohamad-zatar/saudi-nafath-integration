# Log in with Nafath

This recipe builds a passwordless login for a Laravel application. The browser starts a verification, the person approves it in the Nafath app, and the browser then receives a session exactly once. It is written to hold up against forged callbacks, account enumeration, and prompt flooding.

> [!IMPORTANT]
> This is a pattern, not shipped code. Adapt it to your application and review it with your own security process before production.

## The design in one page

```text
Browser                       Your app                         Provider / Nafath app
   │  POST /auth/nafath/start     │                                      │
   │ ───────────────────────────> │  Nafath::start()  ─────────────────> │ prompt on phone
   │ <── trans_id, random,        │ <── transId, random                  │
   │     poll_token, expires_at   │                                      │
   │                              │                       person picks the number
   │  GET /auth/nafath/status     │ <───────── signed callback ───────── │
   │ ───────────────────────────> │  library verifies, fires event       │
   │                              │  listener: mark attempt approved     │
   │ <── approved (session set)   │  status endpoint: claim once, log in │
```

Four rules shape it:

1. **Never create a session from the callback request.** The callback comes from the provider, not from the browser that wants to log in.
2. **The browser proves it is the one that started the login** with a secret poll token that only it knows. Store only a hash of that token.
3. **Claim the approval atomically**, so the session is created exactly once, even when two polls arrive together.
4. **Respond the same way whether or not an account exists**, so the endpoint cannot be used to list your customers.

## Why the random number matters

Anyone who knows a national ID can start a request for it and make the person's phone show a prompt. An attacker can repeat this until a tired or confused person approves one just to stop the noise. This is called MFA fatigue.

The random number is the defense. It is shown only on the screen that started the request. The Nafath app asks the person to pick a number, and only the person looking at the real login page can pick the right one. Teach people to decline any prompt when they are not logging in, and never to choose a number that someone reads out to them. Rate limits (below) limit how many prompts an attacker can send.

## 1. The table

The attempt table links the browser to the Nafath transaction.

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nafath_login_attempts', function (Blueprint $table): void {
            $table->id();
            $table->string('trans_id')->unique();
            $table->string('poll_token_hash', 64);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nafath_login_attempts');
    }
};
```

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NafathLoginAttempt extends Model
{
    protected $guarded = [];

    protected $casts = [
        'expires_at' => 'datetime',
        'approved_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];
}
```

This recipe assumes your `users` table has a `national_id` column. Store it however your own data protection rules require, for example hashed with a keyed hash and looked up the same way.

## 2. Rate limits

Limit by IP address and by national ID. The ID limit stops an attacker from flooding one person from many addresses. Hash the ID in the limiter key so raw IDs do not enter your cache.

```php
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

// AppServiceProvider::boot()
RateLimiter::for('nafath-start', fn (Request $request) => [
    Limit::perMinute(5)->by('ip:'.$request->ip()),
    Limit::perHour(5)->by('nid:'.hash_hmac('sha256', (string) $request->input('national_id'), (string) config('app.key'))),
]);

RateLimiter::for('nafath-status', fn (Request $request) => Limit::perMinute(60)->by('ip:'.$request->ip()));
```

Rate limiting applies to every request, whether or not the account exists, so it does not leak anything.

## 3. The start endpoint

This endpoint is public. It does three things:

- It starts a real request only for IDs that belong to an account.
- For any other ID it returns a decoy response that looks the same: a number, a poll token, and a deadline. The decoy never completes, so the status endpoint reports "waiting" and then "expired".
- It also returns a decoy when the provider reports an active transaction. Otherwise that error would show which IDs have accounts.

```php
<?php

namespace App\Http\Controllers\Auth;

use App\Models\NafathLoginAttempt;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Enum\ProviderError;
use MohamadZatar\Nafath\Core\Exception\NafathException;
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Laravel\Facades\Nafath;

class NafathLoginController
{
    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['national_id' => ['required', 'digits:10']]);

        $user = User::query()->where('national_id', $data['national_id'])->first();
        $pollToken = Str::random(48);

        if ($user !== null) {
            try {
                $tx = Nafath::start(new NafathRequest($data['national_id'], 'Login', $request->ip()));

                return $this->respond($tx->transId, (string) $tx->random, $pollToken, $tx->expiresAt, $user->id);
            } catch (ProviderException $e) {
                if ($e->error !== ProviderError::ActiveTransaction) {
                    report($e);

                    return response()->json(['message' => 'Sign-in is unavailable right now.'], 503);
                }
                // fall through to the decoy below
            } catch (NafathException $e) {
                report($e);

                return response()->json(['message' => 'Sign-in is unavailable right now.'], 503);
            }
        } else {
            usleep(random_int(300_000, 900_000)); // roughly match the provider round trip
        }

        return $this->respond(
            'decoy-'.Str::uuid(),
            (string) random_int(10, 99),
            $pollToken,
            now()->addSeconds(75)->toDateTimeImmutable(),
            null,
        );
    }

    private function respond(string $transId, string $random, string $pollToken, ?\DateTimeInterface $expiresAt, ?int $userId): JsonResponse
    {
        $expiresAt ??= now()->addSeconds(75)->toDateTimeImmutable();

        NafathLoginAttempt::query()->create([
            'trans_id' => $transId,
            'poll_token_hash' => hash('sha256', $pollToken),
            'user_id' => $userId,
            'expires_at' => $expiresAt,
        ]);

        return response()->json([
            'trans_id' => $transId,
            'random' => $random,
            'poll_token' => $pollToken,
            'expires_at' => $expiresAt->format(DATE_ATOM),
        ]);
    }
}
```

Notes on this endpoint:

- The decoy number is two digits. Match the format your provider returns.
- No code path reveals whether an account exists. Timing cannot be made identical, so the rate limits are your main protection.
- If you want to tell new visitors to register, do that from a separate, rate-limited flow, not from this response.
- Starting a request prompts a real phone. Starting one only for known accounts avoids bothering people who are not your customers.
- The poll token is random and never stored in plain text. Only the browser that started the login holds it.

## 4. Mark the attempt approved

When the library fires `NafathVerificationCompleted`, record the approval. This listener changes only the attempt row. It does not log anyone in.

```php
use App\Models\NafathLoginAttempt;
use Illuminate\Support\Facades\Event;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationCompleted;

// AppServiceProvider::boot()
Event::listen(NafathVerificationCompleted::class, function (NafathVerificationCompleted $event): void {
    NafathLoginAttempt::query()
        ->where('trans_id', $event->transaction->trans_id)
        ->whereNull('approved_at')
        ->where('expires_at', '>', now())
        ->update(['approved_at' => now()]);
});
```

The event fires only after the library has authenticated the callback, bound it to the person and service, and moved the transaction to `COMPLETED` once. See [Callbacks and security](../callbacks-and-security.md).

## 5. The status endpoint

The browser polls this endpoint with the transaction ID and the poll token. When the attempt is approved, the first request that claims it creates the session. The claim is a single conditional `UPDATE`, so only one request can win.

```php
use App\Models\NafathLoginAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Laravel\Facades\Nafath;

// in NafathLoginController
public function status(Request $request): JsonResponse
{
    $data = $request->validate([
        'trans_id' => ['required', 'string', 'max:255'],
        'poll_token' => ['required', 'string', 'max:255'],
    ]);

    $attempt = NafathLoginAttempt::query()->where('trans_id', $data['trans_id'])->first();

    // Same answer for an unknown attempt and a wrong token.
    if ($attempt === null || ! hash_equals($attempt->poll_token_hash, hash('sha256', $data['poll_token']))) {
        return response()->json(['status' => 'expired']);
    }

    if ($attempt->user_id !== null && $attempt->approved_at !== null && $attempt->consumed_at === null) {
        $claimed = NafathLoginAttempt::query()
            ->whereKey($attempt->id)
            ->whereNotNull('approved_at')
            ->whereNull('consumed_at')
            ->where('approved_at', '>=', now()->subMinutes(2))
            ->update(['consumed_at' => now()]);

        if ($claimed === 1) {
            Auth::loginUsingId($attempt->user_id);
            $request->session()->regenerate();

            return response()->json(['status' => 'approved']);
        }
    }

    if ($attempt->consumed_at !== null) {
        return response()->json(['status' => 'expired']);
    }

    if ($attempt->user_id === null) {
        return response()->json(['status' => now()->lt($attempt->expires_at) ? 'waiting' : 'expired']);
    }

    $stored = Nafath::find($attempt->trans_id);

    return response()->json(['status' => match ($stored?->effectiveStatus()) {
        NafathStatus::Waiting, NafathStatus::Completed => 'waiting',
        NafathStatus::Rejected => 'rejected',
        NafathStatus::Error => 'error',
        default => 'expired',
    }]);
}
```

Why this is safe:

- A person who only knows the transaction ID cannot log in. They also need the poll token.
- Only a stored hash of the token exists, so a database leak does not give out usable tokens.
- The conditional update means two simultaneous polls produce one session.
- The claim window of two minutes limits how long an approval stays usable.
- A completed attempt that was already consumed answers "expired", so a replayed poll gets nothing.
- `session()->regenerate()` protects against session fixation.

## 6. Routes

Both endpoints must run in the `web` group so the session and cookies work. The start endpoint is a POST, so it needs your CSRF token.

```php
use App\Http\Controllers\Auth\NafathLoginController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'guest', 'throttle:nafath-start'])->post('/auth/nafath/start', [NafathLoginController::class, 'start']);
Route::middleware(['web', 'throttle:nafath-status'])->get('/auth/nafath/status', [NafathLoginController::class, 'status']);
```

The provider's callback uses the package route, `POST /nafath/callback/{driver}`, which you enabled with `NAFATH_ROUTES_ENABLED`. Do not point it at your own controller.

## 7. The browser

```javascript
async function signIn(nationalId) {
  const csrf = document.querySelector('meta[name="csrf-token"]').content;

  const start = await fetch('/auth/nafath/start', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
    body: JSON.stringify({ national_id: nationalId }),
  });
  if (!start.ok) return showError();

  const { trans_id, random, poll_token, expires_at } = await start.json();
  showNumber(random, new Date(expires_at)); // tell the person to pick this number in the Nafath app

  const deadline = new Date(expires_at).getTime();
  while (Date.now() < deadline + 5000) {
    await new Promise((resolve) => setTimeout(resolve, 2000));

    const url = '/auth/nafath/status?' + new URLSearchParams({ trans_id, poll_token });
    const response = await fetch(url, { headers: { Accept: 'application/json' } });
    const { status } = await response.json();

    if (status === 'approved') return (window.location = '/dashboard');
    if (status !== 'waiting') return showFinal(status);
  }
  showFinal('expired');
}
```

Render the countdown from the server's `expires_at`, as above, not from a timer you invented.

> [!NOTE]
> The poll token is sent in a query string here for simplicity. If you prefer, send it in a header or use a POST, so that it does not appear in access logs.

## 8. Housekeeping

Delete old attempts so the table does not grow. For example, in `routes/console.php`:

```php
use App\Models\NafathLoginAttempt;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => NafathLoginAttempt::query()->where('created_at', '<', now()->subDay())->delete())->daily();
```

Make sure the package scheduler runs too, so that `nafath:expire` moves unanswered transactions to `EXPIRED`.

## Checklist

- [ ] The callback route is enabled, and `issuer` and `audience` are set. See [Callbacks and security](../callbacks-and-security.md).
- [ ] The start endpoint is rate limited by IP and by ID.
- [ ] Unknown IDs and active-transaction errors receive the decoy response.
- [ ] The poll token is random, returned once, and stored only as a hash.
- [ ] The session is created only in the status endpoint, only after an atomic claim.
- [ ] The listener changes only the attempt row.
- [ ] People are told to decline prompts they did not start.

## Next steps

- [Concepts](../concepts.md)
- [Errors](../errors.md)
- [Callbacks and security](../callbacks-and-security.md)
- [Testing](../testing.md) to test the flow with the `fake` driver
