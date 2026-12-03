<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Callback\Verifiers;

use MohamadZatar\Nafath\Core\Contracts\CallbackVerifier;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;

/**
 * Verifies HTTP Basic credentials. Config: username, password.
 */
final class BasicAuthVerifier implements CallbackVerifier
{
    public function verify(CallbackRequest $request, array $config): ?array
    {
        $username = $config['username'] ?? null;
        $password = $config['password'] ?? null;

        if (! is_string($username) || ! is_string($password) || $username === '' || $password === '') {
            throw CallbackVerificationException::reason('the basic factor has no username/password configured.');
        }

        $header = $request->header('authorization');

        if ($header === null || ! str_starts_with($header, 'Basic ')) {
            throw CallbackVerificationException::reason('missing Basic authorization header.');
        }

        $decoded = base64_decode(substr($header, 6), true);

        if ($decoded === false || ! hash_equals($username.':'.$password, $decoded)) {
            throw CallbackVerificationException::reason('Basic credentials mismatch.');
        }

        return null;
    }
}
