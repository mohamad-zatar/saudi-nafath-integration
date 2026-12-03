<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Contracts;

use MohamadZatar\Nafath\Core\Dto\CallbackPolicy;
use MohamadZatar\Nafath\Core\Dto\CallbackResult;
use MohamadZatar\Nafath\Core\Dto\NafathIdentity;
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Dto\NafathTransaction;
use MohamadZatar\Nafath\Core\Dto\Service;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Core\Dto\VerifiedCallback;
use MohamadZatar\Nafath\Core\Enum\Capability;
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Core\Exception\UnsupportedCapabilityException;
use MohamadZatar\Nafath\Core\Exception\ValidationException;

/**
 * A Nafath provider integration.
 *
 * Implement this to add an aggregator. Every provider difference (endpoints, status
 * vocabulary, error codes, callback format and authentication) is absorbed here, so
 * applications work against one surface. See docs/extending.md.
 */
interface Driver
{
    /**
     * Push a verification prompt to the user's Nafath app. Never retried.
     *
     * @throws ProviderException when the provider refuses the request.
     */
    public function request(NafathRequest $request): NafathTransaction;

    /**
     * @throws UnsupportedCapabilityException when the provider has no status endpoint.
     */
    public function status(StatusQuery $query): NafathTransaction;

    /**
     * @throws UnsupportedCapabilityException when identity is not available by query.
     */
    public function details(StatusQuery $query): NafathIdentity;

    /**
     * Read an authenticated callback. Only called after every factor in
     * {@see self::callbackPolicy()} has passed.
     */
    public function parseCallback(VerifiedCallback $callback): CallbackResult;

    /**
     * The authentication factors and confirmation mode this provider's callbacks need.
     */
    public function callbackPolicy(): CallbackPolicy;

    /**
     * Resolve a service by name, including its timeout window.
     *
     * @throws ValidationException when the provider does not offer the service.
     */
    public function service(string $name): Service;

    public function supports(Capability $capability): bool;

    public function name(): string;

    public function isExperimental(): bool;
}
