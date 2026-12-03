<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Callback\Verifiers;

use MohamadZatar\Nafath\Core\Contracts\CallbackVerifier;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;

/**
 * Verifies an HMAC-SHA256 signature over the raw request body.
 *
 * Config: secret, header (default "X-Nafath-Signature"). Accepts an optional "sha256="
 * prefix. Fails closed when no secret is configured.
 */
final class SharedSecretVerifier implements CallbackVerifier
{
    public function verify(CallbackRequest $request, array $config): ?array
    {
        $secret = $config['secret'] ?? null;

        if (! is_string($secret) || $secret === '') {
            throw CallbackVerificationException::reason('the shared_secret factor has no secret configured.');
        }

        $header = is_string($config['header'] ?? null) && $config['header'] !== '' ? $config['header'] : 'X-Nafath-Signature';
        $provided = $request->header($header);

        if ($provided === null || $provided === '') {
            throw CallbackVerificationException::reason('missing signature header.');
        }

        $normalized = str_starts_with($provided, 'sha256=') ? substr($provided, 7) : $provided;

        if (! hash_equals(hash_hmac('sha256', $request->rawBody, $secret), $normalized)) {
            throw CallbackVerificationException::reason('signature mismatch.');
        }

        return null;
    }
}
