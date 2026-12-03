<?php

declare(strict_types=1);

use Firebase\JWT\JWT;
use MohamadZatar\Nafath\Core\Callback\Verifiers\JwtVerifier;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;
use MohamadZatar\Nafath\Core\Exception\ConfigurationException;

function jwtConfig(array $overrides = []): array
{
    return array_merge([
        'algorithm' => 'RS256',
        'public_key' => TestKeys::pair()['public'],
        'issuer' => 'Test Issuer',
        'audience' => 'TEST_CLIENT',
    ], $overrides);
}

function verifyToken(string $token, array $config = []): array
{
    return (new JwtVerifier)->verify(callbackRequest(['response' => $token]), jwtConfig($config)) ?? [];
}

it('returns the claims of a correctly signed token', function (): void {
    $claims = verifyToken(signedToken(['transId' => 'tx-1', 'status' => 'COMPLETED']));

    expect($claims['transId'])->toBe('tx-1')->and($claims['status'])->toBe('COMPLETED');
});

it('rejects a token signed by a different key', function (): void {
    expect(fn () => verifyToken(signedToken(['transId' => 'tx-1'], 'attacker')))
        ->toThrow(CallbackVerificationException::class);
});

it('rejects a token whose payload was altered after signing', function (): void {
    [$header, , $signature] = explode('.', signedToken(['status' => 'REJECTED']));
    $payload = rtrim(strtr(base64_encode(json_encode(['status' => 'COMPLETED', 'exp' => time() + 600])), '+/', '-_'), '=');

    expect(fn () => verifyToken("$header.$payload.$signature"))->toThrow(CallbackVerificationException::class);
});

it('rejects an expired token beyond the leeway', function (): void {
    expect(fn () => verifyToken(signedToken(['exp' => time() - 3600, 'iat' => time() - 4000, 'nbf' => time() - 4000])))
        ->toThrow(CallbackVerificationException::class);
});

it('rejects a token for another audience or issuer', function (): void {
    expect(fn () => verifyToken(signedToken(['aud' => 'SOMEONE_ELSE'])))->toThrow(CallbackVerificationException::class)
        ->and(fn () => verifyToken(signedToken(['iss' => 'Someone Else'])))->toThrow(CallbackVerificationException::class);
});

it('rejects an unsigned alg:none token', function (): void {
    $b64 = fn (string $d): string => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
    $token = $b64('{"alg":"none","typ":"JWT"}').'.'.$b64(json_encode(['status' => 'COMPLETED', 'exp' => time() + 600])).'.';

    expect(fn () => verifyToken($token))->toThrow(CallbackVerificationException::class);
});

it('rejects an HS256 token forged with the public key as the secret', function (): void {
    $token = JWT::encode(['status' => 'COMPLETED', 'exp' => time() + 600], TestKeys::pair()['public'], 'HS256');

    expect(fn () => verifyToken($token))->toThrow(CallbackVerificationException::class);
});

it('refuses to be configured with a symmetric algorithm', function (): void {
    expect(fn () => verifyToken(signedToken([]), ['algorithm' => 'HS256']))->toThrow(ConfigurationException::class);
});

it('fails closed when no public key is configured', function (): void {
    expect(fn () => verifyToken(signedToken([]), ['public_key' => null]))->toThrow(CallbackVerificationException::class);
});

it('accepts a key file path or a key with escaped newlines', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'nafath-key');
    file_put_contents($path, TestKeys::pair()['public']);

    $fromFile = verifyToken(signedToken(['transId' => 'a']), ['public_key' => null, 'public_key_path' => $path]);
    $escaped = verifyToken(signedToken(['transId' => 'b']), ['public_key' => str_replace("\n", '\n', TestKeys::pair()['public'])]);
    unlink($path);

    expect($fromFile['transId'])->toBe('a')->and($escaped['transId'])->toBe('b');
});

it('reads the token from the body only', function (): void {
    $request = new CallbackRequest('POST', ['response' => signedToken([])], [], '{}', '127.0.0.1');

    expect(fn () => (new JwtVerifier)->verify($request, jwtConfig()))->toThrow(CallbackVerificationException::class);
});
