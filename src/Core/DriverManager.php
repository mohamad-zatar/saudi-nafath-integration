<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core;

use Http\Discovery\Psr17FactoryDiscovery;
use MohamadZatar\Nafath\Core\Contracts\Driver;
use MohamadZatar\Nafath\Core\Drivers\AzakawDriver;
use MohamadZatar\Nafath\Core\Drivers\ElmDriver;
use MohamadZatar\Nafath\Core\Drivers\FakeDriver;
use MohamadZatar\Nafath\Core\Drivers\TccDriver;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Exception\ConfigurationException;
use MohamadZatar\Nafath\Core\Http\PsrClientFactory;
use MohamadZatar\Nafath\Core\Http\RateLimiter;
use MohamadZatar\Nafath\Core\Http\RetryingClient;
use MohamadZatar\Nafath\Core\Support\Cast;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Resolves configured drivers by name and wires their HTTP dependencies.
 *
 * Config is validated lazily at resolution time (never at boot), so an unconfigured
 * driver never breaks an application that does not use it.
 */
final class DriverManager
{
    /** @var array<string, Driver> */
    private array $resolved = [];

    /** @var array<string, callable(array<string, mixed>): Driver> */
    private array $extensions = [];

    private ?RetryingClient $wrappedClient = null;

    private ?RateLimiter $rateLimiter = null;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly array $config,
        private readonly string $environment = 'local',
        private readonly ?ClientInterface $client = null,
        private readonly LoggerInterface $logger = new NullLogger,
        private readonly ?RequestFactoryInterface $requestFactory = null,
        private readonly ?StreamFactoryInterface $streamFactory = null,
    ) {
        NafathStatus::setLogger($this->logger);
    }

    /**
     * Register a custom driver factory.
     *
     * @param  callable(array<string, mixed>): Driver  $factory
     */
    public function extend(string $name, callable $factory): void
    {
        $this->extensions[$name] = $factory;
    }

    public function driver(?string $name = null): Driver
    {
        $name ??= $this->defaultDriver();

        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }

        return $this->resolved[$name] = $this->resolve($name);
    }

    public function defaultDriver(): string
    {
        $default = $this->config['default'] ?? null;

        if (! is_string($default) || $default === '') {
            throw ConfigurationException::missingKey('default', 'NAFATH_DRIVER');
        }

        return $default;
    }

    public function environment(): string
    {
        return $this->environment;
    }

    /**
     * @return array{interval: int, max_attempts: int}
     */
    public function pollingConfig(): array
    {
        /** @var array<string, mixed> $polling */
        $polling = (array) ($this->config['polling'] ?? []);

        return [
            'interval' => max(1, Cast::int($polling['interval'] ?? 3, 3)),
            'max_attempts' => max(1, Cast::int($polling['max_attempts'] ?? 40, 40)),
        ];
    }

    /**
     * @return array{grace_seconds: int, default_timeout_seconds: int}
     */
    public function transactionConfig(): array
    {
        /** @var array<string, mixed> $tx */
        $tx = (array) ($this->config['transaction'] ?? []);

        return [
            'grace_seconds' => max(0, Cast::int($tx['grace_seconds'] ?? 15, 15)),
            'default_timeout_seconds' => max(30, Cast::int($tx['default_timeout_seconds'] ?? 180, 180)),
        ];
    }

    /**
     * The callback configuration for one driver: global settings merged with the
     * driver's own callback block (factor configs keyed by factor name).
     *
     * @return array<string, mixed>
     */
    public function callbackConfig(string $driver): array
    {
        /** @var array<string, mixed> $global */
        $global = (array) ($this->config['callback'] ?? []);
        $driverConfig = $this->driverConfig($driver);
        /** @var array<string, mixed> $own */
        $own = (array) ($driverConfig['callback'] ?? []);

        $merged = array_merge($global, $own);
        $merged['factors'] = array_values(array_unique(array_filter(
            [...(array) ($global['factors'] ?? []), ...(array) ($own['factors'] ?? [])],
            static fn (mixed $f): bool => is_string($f) && $f !== ''
        )));

        return $merged;
    }

    /**
     * @return array<string, mixed>
     */
    public function driverConfig(string $name): array
    {
        /** @var array<string, mixed> $drivers */
        $drivers = (array) ($this->config['drivers'] ?? []);
        /** @var array<string, mixed> $config */
        $config = is_array($drivers[$name] ?? null) ? $drivers[$name] : [];

        return $config;
    }

    /**
     * @return list<string>
     */
    public function configuredDrivers(): array
    {
        /** @var array<string, mixed> $drivers */
        $drivers = (array) ($this->config['drivers'] ?? []);

        return array_values(array_filter(array_keys($drivers), 'is_string'));
    }

    private function resolve(string $name): Driver
    {
        /** @var array<string, array<string, mixed>> $drivers */
        $drivers = $this->config['drivers'] ?? [];
        $driverConfig = $drivers[$name] ?? null;

        if (! is_array($driverConfig)) {
            throw ConfigurationException::unknownDriver($name);
        }

        $type = is_string($driverConfig['driver'] ?? null) ? $driverConfig['driver'] : $name;

        if ($type === 'fake') {
            $this->guardFake();

            return new FakeDriver;
        }

        if (isset($this->extensions[$type])) {
            return ($this->extensions[$type])($driverConfig);
        }

        $client = $this->clientFor($name, $driverConfig);

        return match ($type) {
            'azakaw' => new AzakawDriver($driverConfig, $client, $this->requestFactory(), $this->streamFactory(), $this->logger),
            'tcc' => new TccDriver($driverConfig, $client, $this->requestFactory(), $this->streamFactory(), $this->logger),
            'elm' => new ElmDriver($driverConfig, $client, $this->requestFactory(), $this->streamFactory(), $this->logger),
            default => throw ConfigurationException::unknownDriver($type),
        };
    }

    private function guardFake(): void
    {
        $allow = (bool) ($this->config['allow_fake_in_production'] ?? false);

        if ($this->environment === 'production' && ! $allow) {
            throw ConfigurationException::fakeInProduction();
        }
    }

    /**
     * A retrying client scoped to one driver: its rate limit and its secrets (so they are
     * masked in transport error messages).
     *
     * @param  array<string, mixed>  $driverConfig
     */
    private function clientFor(string $name, array $driverConfig): RetryingClient
    {
        $client = $this->client();

        $secrets = array_values(array_filter(
            [$driverConfig['api_key'] ?? null, $driverConfig['token'] ?? null, $driverConfig['app_key'] ?? null],
            static fn (mixed $v): bool => is_string($v) && $v !== ''
        ));

        if ($secrets !== []) {
            /** @var list<string> $secrets */
            $client = $client->usingSecrets($secrets);
        }

        /** @var array<string, mixed> $rateLimit */
        $rateLimit = (array) ($driverConfig['rate_limit'] ?? []);
        $perMinute = Cast::int($rateLimit['per_minute'] ?? 0, 0);

        if ($perMinute > 0) {
            $this->rateLimiter ??= new RateLimiter($this->rateLimits());
            $client = $client->usingRateLimiter($this->rateLimiter, $name);
        }

        return $client;
    }

    /**
     * @return array<string, int>
     */
    private function rateLimits(): array
    {
        $limits = [];

        foreach ($this->configuredDrivers() as $driver) {
            /** @var array<string, mixed> $rateLimit */
            $rateLimit = (array) ($this->driverConfig($driver)['rate_limit'] ?? []);
            $limits[$driver] = Cast::int($rateLimit['per_minute'] ?? 0, 0);
        }

        return $limits;
    }

    private function client(): RetryingClient
    {
        if ($this->wrappedClient !== null) {
            return $this->wrappedClient;
        }

        /** @var array<string, mixed> $httpConfig */
        $httpConfig = (array) ($this->config['http'] ?? []);

        $inner = (new PsrClientFactory($this->client))->make();
        $policy = $this->retryPolicy($httpConfig);

        return $this->wrappedClient = new RetryingClient($inner, $policy, $this->logger);
    }

    /**
     * @param  array<string, mixed>  $httpConfig
     * @return array<string, mixed>
     */
    private function retryPolicy(array $httpConfig): array
    {
        /** @var array<string, mixed> $retry */
        $retry = (array) ($httpConfig['retry'] ?? []);
        $retry['retry_on'] = $httpConfig['retry_on'] ?? [429, 502, 503, 504];

        return $retry;
    }

    private function requestFactory(): RequestFactoryInterface
    {
        if ($this->requestFactory !== null) {
            return $this->requestFactory;
        }

        if (class_exists(Psr17FactoryDiscovery::class)) {
            return Psr17FactoryDiscovery::findRequestFactory();
        }

        throw new ConfigurationException('No PSR-17 request factory available. Install nyholm/psr7 or pass one explicitly.');
    }

    private function streamFactory(): StreamFactoryInterface
    {
        if ($this->streamFactory !== null) {
            return $this->streamFactory;
        }

        if (class_exists(Psr17FactoryDiscovery::class)) {
            return Psr17FactoryDiscovery::findStreamFactory();
        }

        throw new ConfigurationException('No PSR-17 stream factory available. Install nyholm/psr7 or pass one explicitly.');
    }
}
