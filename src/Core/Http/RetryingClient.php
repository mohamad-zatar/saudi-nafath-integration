<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Http;

use MohamadZatar\Nafath\Core\Exception\TransportException;
use MohamadZatar\Nafath\Core\Support\Redactor;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Wraps a PSR-18 client with per-operation retry, rate limiting, and redaction.
 *
 * Retry policy is chosen per operation because request() is NOT idempotent: each call
 * pushes a new authentication prompt to the citizen's phone, so it is never retried
 * once bytes are sent. status() and details() retry on transient failures.
 */
final class RetryingClient implements ClientInterface
{
    /** @var array<string, array{attempts?: int, base_delay_ms?: int, strategy?: string}> */
    private array $policy;

    /** @var array<int, int> */
    private array $retryOnStatus;

    private string $operation = 'status';

    private ?RateLimiter $rateLimiter = null;

    private ?string $rateLimiterKey = null;

    /** @var array<int, string> */
    private array $secrets = [];

    /** @var callable(int): void */
    private $sleeper;

    /**
     * @param  array<string, mixed>  $policy  keyed by operation, plus a 'retry_on' list of status codes
     */
    public function __construct(
        private readonly ClientInterface $inner,
        array $policy = [],
        private readonly LoggerInterface $log = new NullLogger,
    ) {
        /** @var array<string, array{attempts?: int, base_delay_ms?: int, strategy?: string}> $perOp */
        $perOp = array_filter($policy, static fn (mixed $v): bool => is_array($v));
        unset($perOp['retry_on']);
        $this->policy = $perOp;

        /** @var array<int, int> $retryOn */
        $retryOn = is_array($policy['retry_on'] ?? null)
            ? array_values(array_filter($policy['retry_on'], 'is_int'))
            : [429, 502, 503, 504];
        $this->retryOnStatus = $retryOn;

        $this->sleeper = static function (int $microseconds): void {
            usleep($microseconds);
        };
    }

    public function forOperation(string $operation): self
    {
        $clone = clone $this;
        $clone->operation = $operation;

        return $clone;
    }

    public function usingRateLimiter(RateLimiter $limiter, string $key): self
    {
        $clone = clone $this;
        $clone->rateLimiter = $limiter;
        $clone->rateLimiterKey = $key;

        return $clone;
    }

    /**
     * @param  array<int, string>  $secrets
     */
    public function usingSecrets(array $secrets): self
    {
        $clone = clone $this;
        $clone->secrets = $secrets;

        return $clone;
    }

    public function usingSleeper(callable $sleeper): self
    {
        $clone = clone $this;
        $clone->sleeper = $sleeper;

        return $clone;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        // A retried request would push a second prompt to the user's phone.
        $attempts = $this->operation === 'request' ? 1 : max(1, $this->policy[$this->operation]['attempts'] ?? 1);
        $baseDelayMs = $this->policy[$this->operation]['base_delay_ms'] ?? 200;

        $lastException = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            if ($this->rateLimiter !== null && $this->rateLimiterKey !== null) {
                $this->rateLimiter->acquire($this->rateLimiterKey);
            }

            try {
                $response = $this->inner->sendRequest($request);
            } catch (ClientExceptionInterface $e) {
                $lastException = $e;

                if ($attempt >= $attempts) {
                    break;
                }

                $this->backoff($attempt, $baseDelayMs);

                continue;
            }

            if ($attempt < $attempts && in_array($response->getStatusCode(), $this->retryOnStatus, true)) {
                $this->backoff($attempt, $baseDelayMs);

                continue;
            }

            return $response;
        }

        $message = Redactor::redactString(
            sprintf('Nafath transport error on "%s" after %d attempt(s): %s', $this->operation, $attempts, $lastException?->getMessage() ?? 'unknown'),
            $this->secrets
        );

        throw TransportException::from($message, $lastException)->withContext([
            'operation' => $this->operation,
            'attempts' => $attempts,
        ]);
    }

    private function backoff(int $attempt, int $baseDelayMs): void
    {
        $delayMs = $baseDelayMs * (2 ** ($attempt - 1));
        $this->log->info('Nafath: retrying transient transport failure', [
            'operation' => $this->operation,
            'attempt' => $attempt,
            'delay_ms' => $delayMs,
        ]);
        ($this->sleeper)($delayMs * 1000);
    }
}
