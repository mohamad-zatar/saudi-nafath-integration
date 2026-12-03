<?php

declare(strict_types=1);

use MohamadZatar\Nafath\Core\Exception\TransportException;
use MohamadZatar\Nafath\Core\Http\RetryingClient;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

function retryPolicy(): array
{
    return [
        'request' => ['attempts' => 1],
        'status' => ['attempts' => 3, 'base_delay_ms' => 1],
        'retry_on' => [503],
    ];
}

/** A client that counts calls and returns a scripted sequence of responses. */
function countingClient(array $statuses): ClientInterface
{
    return new class($statuses) implements ClientInterface
    {
        public int $calls = 0;

        public function __construct(private array $statuses) {}

        public function sendRequest(RequestInterface $request): ResponseInterface
        {
            $status = $this->statuses[$this->calls] ?? 200;
            $this->calls++;

            return new Response($status);
        }
    };
}

it('does not retry the request operation on a 503', function (): void {
    $inner = countingClient([503, 200]);
    $client = (new RetryingClient($inner, retryPolicy()))->usingSleeper(fn () => null);

    $request = nafathPsr17()->createRequest('POST', 'https://example.test/request');
    $response = $client->forOperation('request')->sendRequest($request);

    expect($response->getStatusCode())->toBe(503)
        ->and($inner->calls)->toBe(1);
});

it('never retries the request operation, even when configured to', function (): void {
    $inner = countingClient([503, 200]);
    $policy = array_merge(retryPolicy(), ['request' => ['attempts' => 5, 'base_delay_ms' => 1]]);
    $client = (new RetryingClient($inner, $policy))->usingSleeper(fn () => null);

    $client->forOperation('request')->sendRequest(nafathPsr17()->createRequest('POST', 'https://example.test/request'));

    expect($inner->calls)->toBe(1);
});

it('retries the status operation until it succeeds', function (): void {
    $inner = countingClient([503, 503, 200]);
    $client = (new RetryingClient($inner, retryPolicy()))->usingSleeper(fn () => null);

    $request = nafathPsr17()->createRequest('POST', 'https://example.test/status');
    $response = $client->forOperation('status')->sendRequest($request);

    expect($response->getStatusCode())->toBe(200)
        ->and($inner->calls)->toBe(3);
});

it('redacts secrets from the transport exception message', function (): void {
    $throwing = new class implements ClientInterface
    {
        public function sendRequest(RequestInterface $request): ResponseInterface
        {
            throw new class('boom top-secret') extends Exception implements ClientExceptionInterface {};
        }
    };

    $client = (new RetryingClient($throwing, retryPolicy()))
        ->usingSleeper(fn () => null)
        ->usingSecrets(['top-secret']);

    $request = nafathPsr17()->createRequest('POST', 'https://example.test/status');

    try {
        $client->forOperation('status')->sendRequest($request);
        expect()->fail('expected a TransportException');
    } catch (TransportException $e) {
        expect($e->getMessage())->not->toContain('top-secret')
            ->and($e->context())->toHaveKey('operation');
    }
});
