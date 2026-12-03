<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Drivers;

use MohamadZatar\Nafath\Core\Contracts\Driver;
use MohamadZatar\Nafath\Core\Dto\Service;
use MohamadZatar\Nafath\Core\Exception\AuthenticationException;
use MohamadZatar\Nafath\Core\Exception\ConfigurationException;
use MohamadZatar\Nafath\Core\Exception\TransportException;
use MohamadZatar\Nafath\Core\Http\RetryingClient;
use MohamadZatar\Nafath\Core\Support\ServiceCatalogue;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Shared HTTP plumbing for drivers that talk to a JSON REST gateway.
 *
 * Responses are decoded before the status code is judged, so a driver can recognise a
 * provider error envelope even when it arrives with HTTP 200 (override
 * {@see self::assertSuccessful()}).
 */
abstract class AbstractHttpDriver implements Driver
{
    private ?ServiceCatalogue $catalogue = null;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected readonly array $config,
        protected readonly ClientInterface $client,
        protected readonly RequestFactoryInterface $requestFactory,
        protected readonly StreamFactoryInterface $streamFactory,
        protected readonly LoggerInterface $logger = new NullLogger,
    ) {}

    public function isExperimental(): bool
    {
        return false;
    }

    public function service(string $name): Service
    {
        return ($this->catalogue ??= new ServiceCatalogue(
            $this->name(),
            $this->defaultServices(),
            (array) ($this->config['services'] ?? []),
            $this->acceptsUnknownServices(),
            $this->defaultServiceTimeout(),
        ))->get($name);
    }

    /**
     * @return array<string, Service>
     */
    protected function defaultServices(): array
    {
        return [];
    }

    protected function acceptsUnknownServices(): bool
    {
        return true;
    }

    protected function defaultServiceTimeout(): ?int
    {
        $value = $this->config['default_timeout'] ?? null;

        return is_int($value) && $value > 0 ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    protected function postJson(string $operation, string $url, array $body, array $headers = []): array
    {
        $request = $this->requestFactory->createRequest('POST', $url)
            ->withHeader('Accept', 'application/json')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->streamFactory->createStream(json_encode($body, JSON_THROW_ON_ERROR)));

        return $this->send($operation, $this->withHeaders($request, $headers));
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    protected function get(string $operation, string $url, array $headers = []): array
    {
        $request = $this->requestFactory->createRequest('GET', $url)->withHeader('Accept', 'application/json');

        return $this->send($operation, $this->withHeaders($request, $headers));
    }

    /**
     * Judge a decoded response. The default treats any 4xx/5xx as a failure.
     *
     * @param  array<string, mixed>  $body
     */
    protected function assertSuccessful(ResponseInterface $response, array $body): void
    {
        $status = $response->getStatusCode();

        if ($status === 401 || $status === 403) {
            throw AuthenticationException::rejected($this->name());
        }

        if ($status >= 400) {
            throw TransportException::from(sprintf('The "%s" provider returned HTTP %d.', $this->name(), $status))
                ->withContext(['status' => $status]);
        }
    }

    protected function requiredConfig(string $key, string $envVar): string
    {
        $value = $this->config[$key] ?? null;

        if (! is_string($value) || $value === '') {
            throw ConfigurationException::missingKey(sprintf('drivers.%s.%s', $this->name(), $key), $envVar);
        }

        return $value;
    }

    protected function configString(string $key, ?string $default = null): ?string
    {
        $value = $this->config[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected static function str(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function send(string $operation, RequestInterface $request): array
    {
        $client = $this->client instanceof RetryingClient ? $this->client->forOperation($operation) : $this->client;
        $response = $client->sendRequest($request);
        $body = $this->decode($response);

        $this->assertSuccessful($response, $body);

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $raw = trim((string) $response->getBody());

        if ($raw === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            if ($response->getStatusCode() >= 400) {
                return [];
            }

            throw TransportException::from(sprintf('The "%s" provider returned a body that is not valid JSON.', $this->name()), $e)
                ->withContext(['status' => $response->getStatusCode()]);
        }

        /** @var array<string, mixed> $body */
        $body = is_array($decoded) ? $decoded : [];

        return $body;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function withHeaders(RequestInterface $request, array $headers): RequestInterface
    {
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request;
    }
}
