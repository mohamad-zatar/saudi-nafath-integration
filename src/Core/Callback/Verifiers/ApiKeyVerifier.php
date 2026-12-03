<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Callback\Verifiers;

use MohamadZatar\Nafath\Core\Contracts\CallbackVerifier;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;

/**
 * Verifies a static key the provider sends back in a request header.
 *
 * Config: header (default "Authorization"), scheme (optional prefix such as "apikey"),
 * value (the expected key). TCC sends "Authorization: apikey <key>"; azakaw sends
 * "apiKey: <key>". Compared in constant time.
 */
final class ApiKeyVerifier implements CallbackVerifier
{
    public function verify(CallbackRequest $request, array $config): ?array
    {
        $value = $config['value'] ?? null;

        if (! is_string($value) || $value === '') {
            throw CallbackVerificationException::reason('the api_key factor has no expected value configured.');
        }

        $header = is_string($config['header'] ?? null) && $config['header'] !== '' ? $config['header'] : 'Authorization';
        $scheme = is_string($config['scheme'] ?? null) ? trim($config['scheme']) : '';
        $expected = $scheme === '' ? $value : $scheme.' '.$value;

        $provided = $request->header($header);

        if ($provided === null || ! hash_equals($expected, trim($provided))) {
            throw CallbackVerificationException::reason('API key mismatch.');
        }

        return null;
    }
}
