# Upgrading from 1.x to 2.0

Version 2 is a rewrite with no compatibility layer. Treat the upgrade as a fresh installation.

## Why there is no migration path

Version 1 could not run as published. Its service provider loaded a configuration file by a
path whose letter case did not match the file, which fails on every case-sensitive filesystem
(all Linux servers). Its configuration keys never resolved, its events could not be autoloaded,
its callback route was never registered, and it accepted callback tokens without verifying
their signature. There is therefore no working 1.x installation to preserve.

## What changed

| 1.x | 2.0 |
|---|---|
| Package name in the README did not exist | `mohamad-zatar/saudi-nafath-integration` |
| One namespace, one hardcoded gateway | `Core` and `Laravel` namespaces, drivers `tcc`, `azakaw`, `elm`, `fake` |
| `NafathLogin` model, `nafath_logins` table | `NafathTransaction` model, `nafath_transactions` table with a polymorphic subject |
| Statuses `PENDING`, `COMPLETED`, `REJECTED` | `WAITING`, `COMPLETED`, `REJECTED`, `EXPIRED`, `ERROR` |
| Callback token decoded without verification | API key and RS256 signature required, bound to person, service and transaction |
| No timeout handling | Server-side deadline per service and scheduled `nafath:expire` |
| National ID stored in plain text | Keyed hash; encrypted copy only when a provider needs it |
| Routes always registered | Callback route opt-in, POST only, limited to configured drivers |

## Steps

1. `composer require mohamad-zatar/saudi-nafath-integration:^2.0`
2. `php artisan vendor:publish --tag=nafath-config`
3. `php artisan vendor:publish --tag=nafath-migrations && php artisan migrate`
4. Move your credentials to the `NAFATH_*` variables listed in [`.env.example`](.env.example).
5. Replace calls to the old controller with `Nafath::start()`, and listeners with the
   `MohamadZatar\Nafath\Laravel\Events\*` events.
6. Register the new callback URL (`/nafath/callback/{driver}`) with your provider.
7. Make sure the Laravel scheduler runs, then run `php artisan nafath:doctor`.

Data in `nafath_logins` is not migrated. Export it first if you need it.
