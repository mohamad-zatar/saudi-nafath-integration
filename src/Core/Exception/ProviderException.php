<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Exception;

use MohamadZatar\Nafath\Core\Enum\ProviderError;

/**
 * The provider accepted the HTTP call but refused the operation with a business error.
 *
 * Gateways such as TCC can return an error body with HTTP 200, so drivers inspect the
 * payload rather than trusting the status code. {@see self::$error} is the normalized
 * category to branch on; {@see self::$providerCode} is the provider's own code
 * (e.g. "400-N100"), kept for logging and support tickets.
 */
class ProviderException extends NafathException
{
    final public function __construct(
        string $message,
        public readonly string $driver,
        public readonly ProviderError $error,
        public readonly ?string $providerCode = null,
        public readonly ?string $providerMessage = null,
        public readonly ?string $trace = null,
    ) {
        parent::__construct($message);
    }

    public static function from(
        string $driver,
        ProviderError $error,
        ?string $providerCode = null,
        ?string $providerMessage = null,
        ?string $trace = null,
    ): static {
        $message = sprintf('The "%s" provider refused the request: %s', $driver, $error->description());

        if ($providerCode !== null && $providerCode !== '') {
            $message .= sprintf(' [%s]', $providerCode);
        }

        $exception = new static($message, $driver, $error, $providerCode, $providerMessage, $trace);

        return $exception->withContext(array_filter([
            'driver' => $driver,
            'error' => $error->value,
            'provider_code' => $providerCode,
            'provider_message' => $providerMessage,
            'trace' => $trace,
        ], static fn (?string $value): bool => $value !== null && $value !== ''));
    }

    /**
     * Whether repeating the same call later can reasonably succeed.
     */
    public function isRetryable(): bool
    {
        return $this->error->isRetryable();
    }
}
