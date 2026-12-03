<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Http;

/**
 * A simple per-driver, per-minute outbound rate limiter.
 *
 * Uses an in-process sliding window. The clock and the sleeper are injectable so the
 * behaviour is deterministic under test. This guards documented provider ceilings
 * (e.g. azakaw 10 requests/minute) rather than acting as a distributed limiter.
 */
final class RateLimiter
{
    /** @var array<string, list<float>> */
    private array $hits = [];

    /** @var callable(): float */
    private $clock;

    /** @var callable(int): void */
    private $sleeper;

    /**
     * @param  array<string, int>  $limits  driver name => max requests per minute
     */
    public function __construct(private array $limits = [])
    {
        $this->clock = static fn (): float => microtime(true);
        $this->sleeper = static function (int $microseconds): void {
            usleep($microseconds);
        };
    }

    public function usingClock(callable $clock): self
    {
        $this->clock = $clock;

        return $this;
    }

    public function usingSleeper(callable $sleeper): self
    {
        $this->sleeper = $sleeper;

        return $this;
    }

    /**
     * Block until a request slot is available for the given driver.
     */
    public function acquire(string $driver): void
    {
        $limit = $this->limits[$driver] ?? 0;

        if ($limit <= 0) {
            return;
        }

        $now = ($this->clock)();
        $windowStart = $now - 60.0;

        $this->hits[$driver] = array_values(array_filter(
            $this->hits[$driver] ?? [],
            static fn (float $t): bool => $t > $windowStart
        ));

        if (count($this->hits[$driver]) >= $limit) {
            $oldest = $this->hits[$driver][0];
            $waitSeconds = ($oldest + 60.0) - $now;

            if ($waitSeconds > 0) {
                ($this->sleeper)((int) ceil($waitSeconds * 1_000_000));
            }

            $now = ($this->clock)();
            $windowStart = $now - 60.0;
            $this->hits[$driver] = array_values(array_filter(
                $this->hits[$driver],
                static fn (float $t): bool => $t > $windowStart
            ));
        }

        $this->hits[$driver][] = ($this->clock)();
    }
}
