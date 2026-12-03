<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Enum;

use Psr\Log\LoggerInterface;

/**
 * The normalized, provider-agnostic status of a Nafath transaction.
 *
 * Each driver maps its provider's own vocabulary onto these cases via
 * {@see self::fromProvider()}, so callers always reason about one set of values.
 */
enum NafathStatus: string
{
    case Waiting = 'WAITING';
    case Completed = 'COMPLETED';
    case Rejected = 'REJECTED';
    case Expired = 'EXPIRED';
    case Error = 'ERROR';

    /**
     * A terminal status will never change again; callbacks and polls for it are ignored.
     * Error is terminal: a failed transaction is never resumed, the user starts a new one.
     */
    public function isTerminal(): bool
    {
        return $this !== self::Waiting;
    }

    /**
     * @return list<string>
     */
    public static function terminalValues(): array
    {
        return [self::Completed->value, self::Rejected->value, self::Expired->value, self::Error->value];
    }

    /**
     * Map a raw provider status string onto a normalized case.
     *
     * @param  array<string, string>  $map  provider string (upper-cased) => NafathStatus value
     */
    public static function fromProvider(string $raw, array $map = []): self
    {
        $key = strtoupper(trim($raw));

        $upperKeys = [];
        foreach ($map as $from => $to) {
            $upperKeys[strtoupper((string) $from)] = strtoupper((string) $to);
        }

        if (isset($upperKeys[$key])) {
            $key = $upperKeys[$key];
        }

        $status = self::tryFrom($key);

        if ($status === null) {
            StatusLogger::warning('Nafath: unknown provider status mapped to Error', [
                'raw' => $raw,
            ]);

            return self::Error;
        }

        return $status;
    }

    public static function setLogger(?LoggerInterface $logger): void
    {
        StatusLogger::set($logger);
    }
}
