<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Commands;

use Illuminate\Console\Command;
use MohamadZatar\Nafath\Core\Callback\CallbackAuthenticator;
use MohamadZatar\Nafath\Core\Contracts\Driver;
use MohamadZatar\Nafath\Core\Enum\Capability;
use MohamadZatar\Nafath\Core\Exception\NafathException;
use MohamadZatar\Nafath\Core\Nafath;

/**
 * Checks configuration for problems that would otherwise surface as rejected
 * callbacks or failed requests in production. Makes no network calls.
 */
final class DoctorCommand extends Command
{
    protected $signature = 'nafath:doctor {--driver= : Check a driver other than the default}';

    protected $description = 'Check Nafath configuration for errors and hazards';

    private int $errors = 0;

    public function handle(Nafath $nafath): int
    {
        $name = is_string($this->option('driver')) && $this->option('driver') !== ''
            ? $this->option('driver')
            : $nafath->manager()->defaultDriver();

        $this->line("Checking Nafath configuration for driver <info>{$name}</info>");
        $this->newLine();

        try {
            $driver = $nafath->driver($name);
        } catch (NafathException $e) {
            $this->problem('driver', $e->getMessage());

            return $this->finish();
        }

        if ($driver->isExperimental()) {
            $this->warn('  [driver] This driver is experimental; its configuration may change in a minor release.');
        }

        $this->checkCredentials($name, $nafath->manager()->driverConfig($name));
        $this->checkCallback($name, $driver, $nafath->manager()->callbackConfig($name));
        $this->checkRoutes($name, $driver);
        $this->checkStorage($driver);

        return $this->finish();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function checkCredentials(string $name, array $config): void
    {
        $required = match ($config['driver'] ?? $name) {
            'tcc' => ['api_key' => 'NAFATH_TCC_API_KEY'],
            'azakaw' => ['base_url' => 'NAFATH_AZAKAW_BASE_URL', 'token' => 'NAFATH_AZAKAW_TOKEN'],
            'elm' => ['app_id' => 'NAFATH_ELM_APP_ID'],
            default => [],
        };

        foreach ($required as $key => $env) {
            if (! is_string($config[$key] ?? null) || $config[$key] === '') {
                $this->problem('credentials', "drivers.{$name}.{$key} is not set ({$env}).");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function checkCallback(string $name, Driver $driver, array $config): void
    {
        foreach (CallbackAuthenticator::factors($driver, $config) as $factor) {
            /** @var array<string, mixed> $factorConfig */
            $factorConfig = is_array($config[$factor] ?? null) ? $config[$factor] : [];

            $problem = match ($factor) {
                'api_key' => self::blank($factorConfig, 'value') ? 'the expected API key is not set' : null,
                'jwt' => self::blank($factorConfig, 'public_key') && ! self::readable($factorConfig)
                    ? 'no public key is set (public_key or a readable public_key_path)' : null,
                'shared_secret' => self::blank($factorConfig, 'secret') ? 'no secret is set' : null,
                'basic' => self::blank($factorConfig, 'username') || self::blank($factorConfig, 'password') ? 'username or password is not set' : null,
                'ip_allowlist' => ((array) ($factorConfig['allow'] ?? [])) === [] ? 'the allowlist is empty' : null,
                default => null,
            };

            if ($problem !== null) {
                $this->problem('callback', "{$factor}: {$problem}. Every callback for {$name} will be rejected.");
            }

            if ($factor === 'jwt' && (self::blank($factorConfig, 'issuer') || self::blank($factorConfig, 'audience'))) {
                $this->warn('  [callback] jwt: set issuer and audience to the values your provider issued, so tokens for other clients are refused.');
            }
        }
    }

    private function checkRoutes(string $name, Driver $driver): void
    {
        if (! $driver->supports(Capability::Callback)) {
            return;
        }

        if (! (bool) config('nafath.routes.enabled', false)) {
            $this->warn('  [routes] The callback route is disabled (NAFATH_ROUTES_ENABLED). Enable it or route callbacks to CallbackHandler yourself.');

            return;
        }

        if (! in_array($name, (array) config('nafath.routes.drivers', []), true)) {
            $this->problem('routes', "{$name} is not listed in nafath.routes.drivers, so its callbacks will receive 404.");
        }
    }

    private function checkStorage(Driver $driver): void
    {
        if ($driver->supports(Capability::StatusRequiresNationalId) && ! (bool) config('nafath.storage.retain_national_id', true)) {
            $this->problem('storage', 'This driver needs the national ID to confirm callbacks, but storage.retain_national_id is false.');
        }

        if (! is_string(config('nafath.storage.hash_key')) || config('nafath.storage.hash_key') === '') {
            $this->warn('  [storage] NAFATH_HASH_KEY is not set; APP_KEY is used to hash national IDs. Set a dedicated key.');
        }

        if (! (bool) config('nafath.schedule', true)) {
            $this->warn('  [schedule] Scheduling is off: run nafath:expire every minute and nafath:prune daily yourself.');
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function blank(array $config, string $key): bool
    {
        return ! is_string($config[$key] ?? null) || trim($config[$key]) === '';
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function readable(array $config): bool
    {
        $path = $config['public_key_path'] ?? null;

        return is_string($path) && $path !== '' && is_readable($path);
    }

    private function problem(string $area, string $message): void
    {
        $this->errors++;
        $this->error("  [{$area}] {$message}");
    }

    private function finish(): int
    {
        $this->newLine();

        if ($this->errors > 0) {
            $this->error("Found {$this->errors} blocking problem(s).");

            return self::FAILURE;
        }

        $this->info('No blocking problems found.');

        return self::SUCCESS;
    }
}
