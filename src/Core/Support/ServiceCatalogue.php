<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Support;

use MohamadZatar\Nafath\Core\Dto\Service;
use MohamadZatar\Nafath\Core\Exception\ValidationException;

/**
 * The services a driver offers, merged with per-application overrides.
 *
 * Overrides live under drivers.<name>.services and may adjust a known service
 * (e.g. its timeout) or add one the provider introduced after this release:
 *
 *     'services' => ['Login' => ['timeout' => 90], 'NewService' => ['biometric' => true]]
 *
 * A closed catalogue rejects unknown names before any HTTP call is made.
 */
final class ServiceCatalogue
{
    /** @var array<string, Service> */
    private array $services;

    /**
     * @param  array<string, Service>  $defaults
     * @param  array<array-key, mixed>  $overrides
     */
    public function __construct(
        private readonly string $driver,
        array $defaults,
        array $overrides = [],
        private readonly bool $open = false,
        private readonly ?int $defaultTimeout = null,
    ) {
        foreach ($overrides as $name => $override) {
            if (! is_string($name) || $name === '' || ! is_array($override)) {
                continue;
            }

            $base = $defaults[$name] ?? new Service($name);
            $defaults[$name] = new Service(
                name: $name,
                timeoutSeconds: array_key_exists('timeout', $override)
                    ? (is_int($override['timeout']) && $override['timeout'] > 0 ? $override['timeout'] : null)
                    : $base->timeoutSeconds,
                biometric: is_bool($override['biometric'] ?? null) ? $override['biometric'] : $base->biometric,
                returnsIdentity: is_bool($override['identity'] ?? null) ? $override['identity'] : $base->returnsIdentity,
            );
        }

        $this->services = $defaults;
    }

    /**
     * @throws ValidationException for an unknown name in a closed catalogue.
     */
    public function get(string $name): Service
    {
        if (isset($this->services[$name])) {
            return $this->services[$name];
        }

        if (! $this->open) {
            throw ValidationException::unknownService($this->driver, $name);
        }

        return new Service($name, $this->defaultTimeout);
    }

    /**
     * @return array<string, Service>
     */
    public function all(): array
    {
        return $this->services;
    }
}
