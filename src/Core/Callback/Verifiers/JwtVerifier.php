<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Callback\Verifiers;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use MohamadZatar\Nafath\Core\Contracts\CallbackVerifier;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;
use MohamadZatar\Nafath\Core\Exception\ConfigurationException;

/**
 * Verifies a signed JWT carried in the callback body and returns its claims.
 *
 * Config:
 *  - public_key       PEM string (literal "\n" sequences are accepted), or
 *  - public_key_path  path to a PEM file
 *  - algorithm        one asymmetric algorithm, default RS256 (HS* is refused, which
 *                     rules out algorithm-confusion attacks)
 *  - issuer, audience optional; when set, the token must match exactly
 *  - leeway           clock-skew allowance in seconds for exp/nbf/iat, default 60
 *  - token_field      JSON body field holding the token, default "response"
 *
 * The algorithm and key always come from configuration, never from the token header.
 */
final class JwtVerifier implements CallbackVerifier
{
    private const ASYMMETRIC = ['RS256', 'RS384', 'RS512', 'PS256', 'PS384', 'PS512', 'ES256', 'ES384', 'ES256K', 'EdDSA'];

    public function verify(CallbackRequest $request, array $config): ?array
    {
        if (! class_exists(JWT::class)) {
            throw new ConfigurationException('Verifying callback tokens requires firebase/php-jwt: composer require firebase/php-jwt');
        }

        $algorithm = is_string($config['algorithm'] ?? null) && $config['algorithm'] !== '' ? $config['algorithm'] : 'RS256';

        if (! in_array($algorithm, self::ASYMMETRIC, true)) {
            throw new ConfigurationException(sprintf(
                'Callback token algorithm "%s" is not allowed. Use an asymmetric algorithm such as RS256.',
                $algorithm
            ));
        }

        $publicKey = self::publicKey($config);
        $token = self::token($request, $config);

        $previousLeeway = JWT::$leeway;
        JWT::$leeway = max(0, is_int($config['leeway'] ?? null) ? $config['leeway'] : 60);

        try {
            $decoded = JWT::decode($token, new Key($publicKey, $algorithm));
        } catch (\Throwable $e) {
            throw CallbackVerificationException::reason('token verification failed: '.$e->getMessage());
        } finally {
            JWT::$leeway = $previousLeeway;
        }

        /** @var array<string, mixed> $claims */
        $claims = json_decode((string) json_encode($decoded), true) ?: [];

        self::expect($claims, 'iss', $config['issuer'] ?? null);
        self::expect($claims, 'aud', $config['audience'] ?? null);

        return $claims;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function publicKey(array $config): string
    {
        $inline = $config['public_key'] ?? null;

        if (is_string($inline) && trim($inline) !== '') {
            return str_replace('\n', "\n", trim($inline));
        }

        $path = $config['public_key_path'] ?? null;

        if (is_string($path) && $path !== '' && is_readable($path)) {
            $contents = file_get_contents($path);

            if (is_string($contents) && trim($contents) !== '') {
                return $contents;
            }
        }

        throw CallbackVerificationException::reason('no public key is configured for the jwt factor (public_key or public_key_path).');
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function token(CallbackRequest $request, array $config): string
    {
        $field = is_string($config['token_field'] ?? null) && $config['token_field'] !== '' ? $config['token_field'] : 'response';

        try {
            $body = $request->json();
        } catch (\JsonException) {
            throw CallbackVerificationException::reason('the callback body is not valid JSON.');
        }

        $token = $body[$field] ?? null;

        if (! is_string($token) || substr_count($token, '.') !== 2) {
            throw CallbackVerificationException::reason(sprintf('no token found in the "%s" body field.', $field));
        }

        return trim($token);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private static function expect(array $claims, string $claim, mixed $expected): void
    {
        if (! is_string($expected) || $expected === '') {
            return;
        }

        $actual = $claims[$claim] ?? null;
        $values = is_array($actual) ? $actual : [$actual];

        if (! in_array($expected, $values, true)) {
            throw CallbackVerificationException::reason(sprintf('token "%s" claim does not match the configured value.', $claim));
        }
    }
}
