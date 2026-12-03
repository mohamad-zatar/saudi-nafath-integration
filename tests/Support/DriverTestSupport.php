<?php

declare(strict_types=1);

use Firebase\JWT\JWT;
use MohamadZatar\Nafath\Core\Drivers\AzakawDriver;
use MohamadZatar\Nafath\Core\Drivers\ElmDriver;
use MohamadZatar\Nafath\Core\Drivers\FakeDriver;
use MohamadZatar\Nafath\Core\Drivers\TccDriver;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Dto\NafathIdentity;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A PSR-18 client that returns queued responses and records the requests it received.
 */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<ResponseInterface> */
    private array $queue = [];

    /** @var list<RequestInterface> */
    public array $received = [];

    public function queueJson(array $body, int $status = 200): self
    {
        $this->queue[] = new Response($status, ['Content-Type' => 'application/json'], json_encode($body));

        return $this;
    }

    public function queueStatus(int $status, string $body = ''): self
    {
        $this->queue[] = new Response($status, [], $body);

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->received[] = $request;

        return array_shift($this->queue) ?? new Response(200, ['Content-Type' => 'application/json'], '{}');
    }

    /** @return array<string, mixed> */
    public function lastJson(): array
    {
        $last = end($this->received);

        return $last === false ? [] : (array) json_decode((string) $last->getBody(), true);
    }
}

/**
 * Test-only RSA key pairs, generated once per run. Never use provider keys in tests.
 */
final class TestKeys
{
    /** @var array<string, array{private: string, public: string}> */
    private static array $pairs = [];

    /** @return array{private: string, public: string} */
    public static function pair(string $name = 'provider'): array
    {
        if (! isset(self::$pairs[$name])) {
            $resource = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($resource, $private);
            $public = openssl_pkey_get_details($resource)['key'];
            self::$pairs[$name] = ['private' => $private, 'public' => $public];
        }

        return self::$pairs[$name];
    }
}

function nafathPsr17(): Psr17Factory
{
    return new Psr17Factory;
}

/**
 * Sign a token the way an aggregator would. Claims default to a valid, current token.
 *
 * @param  array<string, mixed>  $claims
 */
function signedToken(array $claims, string $key = 'provider', string $alg = 'RS256'): string
{
    $now = time();

    return JWT::encode(array_merge([
        'iss' => 'Test Issuer',
        'aud' => 'TEST_CLIENT',
        'iat' => $now,
        'nbf' => $now,
        'exp' => $now + 600,
    ], $claims), TestKeys::pair($key)['private'], $alg);
}

/**
 * @param  array<string, string>  $headers
 */
function callbackRequest(array $body, array $headers = [], string $ip = '203.0.113.10'): CallbackRequest
{
    $lower = ['content-type' => 'application/json'];
    foreach ($headers as $name => $value) {
        $lower[strtolower($name)] = $value;
    }

    return new CallbackRequest('POST', [], $lower, json_encode($body, JSON_THROW_ON_ERROR), $ip);
}

/**
 * @return array<string, mixed>
 */
function tccConfig(array $overrides = []): array
{
    return array_replace_recursive([
        'driver' => 'tcc',
        'environment' => 'preproduction',
        'api_key' => 'outbound-test-key',
        'callback' => [
            'api_key' => ['header' => 'Authorization', 'scheme' => 'apikey', 'value' => 'callback-test-key'],
            'jwt' => [
                'algorithm' => 'RS256',
                'public_key' => TestKeys::pair()['public'],
                'issuer' => 'Test Issuer',
                'audience' => 'TEST_CLIENT',
            ],
        ],
    ], $overrides);
}

function tccDriver(FakeHttpClient $client, array $overrides = []): TccDriver
{
    return new TccDriver(tccConfig($overrides), $client, nafathPsr17(), nafathPsr17());
}

function azakawDriver(FakeHttpClient $client, array $overrides = []): AzakawDriver
{
    return new AzakawDriver(array_replace_recursive([
        'base_url' => 'https://api.azakaw.test',
        'token' => 'test-bearer',
    ], $overrides), $client, nafathPsr17(), nafathPsr17());
}

function elmDriver(FakeHttpClient $client, array $overrides = []): ElmDriver
{
    return new ElmDriver(array_replace_recursive(['app_id' => 'test-app'], $overrides), $client, nafathPsr17(), nafathPsr17());
}

function nafathFakeDriver(): FakeDriver
{
    return new FakeDriver;
}

function nafathIdentityFixture(): NafathIdentity
{
    return new NafathIdentity(idNumber: '1000000001', firstNameEn: 'Test', familyNameEn: 'User');
}
