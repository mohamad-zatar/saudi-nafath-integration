<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Callback;

use MohamadZatar\Nafath\Core\Callback\Verifiers\ApiKeyVerifier;
use MohamadZatar\Nafath\Core\Callback\Verifiers\BasicAuthVerifier;
use MohamadZatar\Nafath\Core\Callback\Verifiers\IpAllowlistVerifier;
use MohamadZatar\Nafath\Core\Callback\Verifiers\JwtVerifier;
use MohamadZatar\Nafath\Core\Callback\Verifiers\SharedSecretVerifier;
use MohamadZatar\Nafath\Core\Contracts\CallbackVerifier;
use MohamadZatar\Nafath\Core\Exception\ConfigurationException;

/**
 * Resolves a callback authentication factor by name.
 *
 * There is deliberately no "none" factor: a callback that needs no authentication is
 * expressed by a driver whose policy confirms every outcome with the provider instead.
 */
final class VerifierFactory
{
    /** @var array<string, callable(): CallbackVerifier> */
    private array $custom = [];

    /**
     * Register an additional factor.
     *
     * @param  callable(): CallbackVerifier  $factory
     */
    public function extend(string $name, callable $factory): void
    {
        $this->custom[$name] = $factory;
    }

    public function make(string $name): CallbackVerifier
    {
        if (isset($this->custom[$name])) {
            return ($this->custom[$name])();
        }

        return match ($name) {
            'api_key' => new ApiKeyVerifier,
            'jwt' => new JwtVerifier,
            'shared_secret' => new SharedSecretVerifier,
            'basic' => new BasicAuthVerifier,
            'ip_allowlist' => new IpAllowlistVerifier,
            default => throw new ConfigurationException(sprintf('Unknown Nafath callback factor "%s".', $name)),
        };
    }
}
