<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Dto;

use MohamadZatar\Nafath\Core\Callback\CallbackAuthenticator;

/**
 * A callback that has passed every authentication factor its driver requires.
 *
 * Only {@see CallbackAuthenticator} creates this, so a driver's
 * parseCallback() can never run on an unauthenticated request. $claims holds the
 * payload of a signature-verified token, or is empty when the provider sends none.
 */
final class VerifiedCallback
{
    /**
     * @param  array<string, mixed>  $claims
     * @param  list<string>  $factors  the factors that passed, e.g. ['api_key', 'jwt']
     */
    public function __construct(
        public readonly CallbackRequest $request,
        public readonly array $claims,
        public readonly array $factors,
    ) {}

    public function hasSignedClaims(): bool
    {
        return in_array('jwt', $this->factors, true) && $this->claims !== [];
    }

    /**
     * @return array<string, mixed>
     */
    public function body(): array
    {
        try {
            return $this->request->json();
        } catch (\JsonException) {
            return [];
        }
    }
}
