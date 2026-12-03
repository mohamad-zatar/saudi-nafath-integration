<?php

declare(strict_types=1);

use MohamadZatar\Nafath\Core\Callback\CallbackAuthenticator;
use MohamadZatar\Nafath\Core\Callback\Verifiers\ApiKeyVerifier;
use MohamadZatar\Nafath\Core\Callback\Verifiers\BasicAuthVerifier;
use MohamadZatar\Nafath\Core\Callback\Verifiers\IpAllowlistVerifier;
use MohamadZatar\Nafath\Core\Callback\Verifiers\SharedSecretVerifier;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;

it('verifies an API key with a scheme prefix in constant time', function (): void {
    $config = ['header' => 'Authorization', 'scheme' => 'apikey', 'value' => 'k-123'];
    $verifier = new ApiKeyVerifier;

    expect($verifier->verify(callbackRequest([], ['Authorization' => 'apikey k-123']), $config))->toBeNull()
        ->and(fn () => $verifier->verify(callbackRequest([], ['Authorization' => 'k-123']), $config))->toThrow(CallbackVerificationException::class)
        ->and(fn () => $verifier->verify(callbackRequest([], ['Authorization' => 'apikey wrong']), $config))->toThrow(CallbackVerificationException::class)
        ->and(fn () => $verifier->verify(callbackRequest([]), $config))->toThrow(CallbackVerificationException::class);
});

it('fails closed when no API key is configured', function (): void {
    expect(fn () => (new ApiKeyVerifier)->verify(callbackRequest([], ['Authorization' => 'apikey ']), ['scheme' => 'apikey', 'value' => '']))
        ->toThrow(CallbackVerificationException::class);
});

it('verifies an HMAC signature over the raw body', function (): void {
    $body = '{"transId":"tx-1"}';
    $request = fn (string $sig) => new CallbackRequest('POST', [], ['x-nafath-signature' => $sig], $body, '127.0.0.1');
    $verifier = new SharedSecretVerifier;

    expect($verifier->verify($request('sha256='.hash_hmac('sha256', $body, 's3cret')), ['secret' => 's3cret']))->toBeNull()
        ->and(fn () => $verifier->verify($request(hash_hmac('sha256', $body, 'other')), ['secret' => 's3cret']))->toThrow(CallbackVerificationException::class)
        ->and(fn () => $verifier->verify($request('anything'), []))->toThrow(CallbackVerificationException::class);
});

it('verifies HTTP Basic credentials', function (): void {
    $config = ['username' => 'nafath', 'password' => 'pw'];
    $verifier = new BasicAuthVerifier;

    expect($verifier->verify(callbackRequest([], ['Authorization' => 'Basic '.base64_encode('nafath:pw')]), $config))->toBeNull()
        ->and(fn () => $verifier->verify(callbackRequest([], ['Authorization' => 'Basic '.base64_encode('nafath:no')]), $config))->toThrow(CallbackVerificationException::class);
});

it('matches single addresses and CIDR ranges for IPv4 and IPv6', function (string $ip, string $entry, bool $expected): void {
    expect(IpAllowlistVerifier::matches($ip, $entry))->toBe($expected);
})->with([
    ['203.0.113.10', '203.0.113.10', true],
    ['203.0.113.11', '203.0.113.10', false],
    ['203.0.113.77', '203.0.113.0/24', true],
    ['203.0.114.1', '203.0.113.0/24', false],
    ['10.1.2.3', '10.0.0.0/12', true],
    ['10.16.0.1', '10.0.0.0/12', false],
    ['2001:db8::5', '2001:db8::/32', true],
    ['2001:db9::5', '2001:db8::/32', false],
    ['203.0.113.10', '2001:db8::/32', false],
    ['not-an-ip', '0.0.0.0/0', false],
]);

it('treats an empty allowlist as a failure, never as allow-all', function (): void {
    expect(fn () => (new IpAllowlistVerifier)->verify(callbackRequest([]), ['allow' => []]))->toThrow(CallbackVerificationException::class);
});

it('cannot drop a factor the driver requires', function (): void {
    $driver = tccDriver(new FakeHttpClient);
    $config = ['factors' => ['ip_allowlist'], 'api_key' => ['value' => 'x'], 'ip_allowlist' => ['allow' => ['203.0.113.0/24']]];

    expect(CallbackAuthenticator::factors($driver, $config))->toBe(['api_key', 'jwt', 'ip_allowlist']);
});

it('rejects a TCC callback that carries only a valid API key', function (): void {
    $driver = tccDriver(new FakeHttpClient);
    $config = tccConfig()['callback'];
    $request = callbackRequest(['response' => 'not.a.token'], ['Authorization' => 'apikey callback-test-key']);

    expect(fn () => (new CallbackAuthenticator)->authenticate($driver, $request, $config))->toThrow(CallbackVerificationException::class);
});

it('accepts a TCC callback with the API key and a valid signed token', function (): void {
    $driver = tccDriver(new FakeHttpClient);
    $request = callbackRequest(
        ['response' => signedToken(['transId' => 'tx-1', 'status' => 'COMPLETED'])],
        ['Authorization' => 'apikey callback-test-key'],
    );

    $verified = (new CallbackAuthenticator)->authenticate($driver, $request, tccConfig()['callback']);

    expect($verified->factors)->toBe(['api_key', 'jwt'])
        ->and($verified->hasSignedClaims())->toBeTrue()
        ->and($verified->claims['transId'])->toBe('tx-1');
});

it('runs an extra configured factor', function (): void {
    $driver = tccDriver(new FakeHttpClient);
    $config = tccConfig(['callback' => ['factors' => ['ip_allowlist'], 'ip_allowlist' => ['allow' => ['198.51.100.0/24']]]])['callback'];
    $request = callbackRequest(['response' => signedToken([])], ['Authorization' => 'apikey callback-test-key'], '203.0.113.10');

    expect(fn () => (new CallbackAuthenticator)->authenticate($driver, $request, $config))->toThrow(CallbackVerificationException::class);
});
