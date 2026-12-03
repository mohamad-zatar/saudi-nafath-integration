<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Enum;

/**
 * Normalized categories for business errors returned by a Nafath provider.
 *
 * Drivers translate provider-specific codes into these cases so applications can
 * react uniformly (e.g. show "a request is already pending on your phone").
 */
enum ProviderError: string
{
    /** A request for this ID is already pending in the Nafath app; wait for it to expire. */
    case ActiveTransaction = 'active_transaction';

    /** The provider is throttling this client. */
    case RateLimited = 'rate_limited';

    /** The transaction has expired at the provider. */
    case Expired = 'expired';

    /** The provider rejected the client credentials (API key, app id). */
    case Unauthorized = 'unauthorized';

    /** The request body or parameters were rejected as malformed. */
    case InvalidRequest = 'invalid_request';

    /** The transaction ID is unknown to the provider. */
    case UnknownTransaction = 'unknown_transaction';

    /** The provider has no data for the requested identity or transaction. */
    case DataUnavailable = 'data_unavailable';

    /** The provider or an upstream service timed out or is unreachable. */
    case Unavailable = 'unavailable';

    /** Any error the driver could not categorize. */
    case Unknown = 'unknown';

    public function description(): string
    {
        return match ($this) {
            self::ActiveTransaction => 'a verification request is already active for this ID',
            self::RateLimited => 'too many requests',
            self::Expired => 'the transaction has expired',
            self::Unauthorized => 'the client credentials were rejected',
            self::InvalidRequest => 'the request was rejected as invalid',
            self::UnknownTransaction => 'the transaction ID is not recognised',
            self::DataUnavailable => 'the requested data is not available',
            self::Unavailable => 'the provider is temporarily unavailable',
            self::Unknown => 'an unrecognised provider error occurred',
        };
    }

    public function isRetryable(): bool
    {
        return match ($this) {
            self::ActiveTransaction, self::RateLimited, self::Unavailable => true,
            default => false,
        };
    }
}
