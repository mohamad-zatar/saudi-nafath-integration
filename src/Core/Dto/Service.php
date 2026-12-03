<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Dto;

/**
 * A Nafath service as offered by a provider (e.g. "Login", "OpenBankAccount").
 *
 * $timeoutSeconds is how long the provider keeps an unanswered request alive before
 * dropping it, or null when the provider does not publish it. The SDK uses it to
 * expire transactions locally, because some providers send no callback on timeout.
 */
final class Service
{
    public function __construct(
        public readonly string $name,
        public readonly ?int $timeoutSeconds = null,
        public readonly bool $biometric = false,
        public readonly bool $returnsIdentity = false,
    ) {}
}
