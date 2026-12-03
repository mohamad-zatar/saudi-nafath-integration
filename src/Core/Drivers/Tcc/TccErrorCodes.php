<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Drivers\Tcc;

use MohamadZatar\Nafath\Core\Enum\ProviderError;

/**
 * Maps TCC gateway error codes (e.g. "400-N100") onto normalized provider errors.
 *
 * TCC returns errors as {"status": "<code>", "message": "...", "trace": "..."}, which
 * may arrive with HTTP 200, so the driver detects them from the body.
 */
final class TccErrorCodes
{
    /** @var array<string, ProviderError> */
    private const MAP = [
        '400-N069' => ProviderError::Expired,
        '400-N005' => ProviderError::Unauthorized,
        '400-N006' => ProviderError::DataUnavailable,
        '400-N007' => ProviderError::InvalidRequest,
        '400-N008' => ProviderError::InvalidRequest,
        '400-N014' => ProviderError::UnknownTransaction,
        '400-N021' => ProviderError::RateLimited,
        '400-N100' => ProviderError::ActiveTransaction,
        '400-N109' => ProviderError::Unavailable,
        '400-N999' => ProviderError::Unknown,
        '404-C001' => ProviderError::InvalidRequest,
        '405-C001' => ProviderError::InvalidRequest,
        '400-C002' => ProviderError::InvalidRequest,
        '400-C003' => ProviderError::InvalidRequest,
        '400-C004' => ProviderError::InvalidRequest,
        '400-C005' => ProviderError::InvalidRequest,
        '400-C006' => ProviderError::InvalidRequest,
        '400-C007' => ProviderError::InvalidRequest,
        '400-C008' => ProviderError::InvalidRequest,
        '415-C001' => ProviderError::InvalidRequest,
        '500-C001' => ProviderError::InvalidRequest,
        '500-S911' => ProviderError::Unavailable,
        '500-S999' => ProviderError::DataUnavailable,
    ];

    public static function categorize(string $code, string $message = ''): ProviderError
    {
        $code = strtoupper(trim($code));

        if (isset(self::MAP[$code])) {
            return self::MAP[$code];
        }

        // Fall back to the message for codes added after this map was written.
        return match (true) {
            (bool) preg_match('/active transaction/i', $message) => ProviderError::ActiveTransaction,
            (bool) preg_match('/too many/i', $message) => ProviderError::RateLimited,
            (bool) preg_match('/expired/i', $message) => ProviderError::Expired,
            (bool) preg_match('/authori[sz]ation failure/i', $message) => ProviderError::Unauthorized,
            str_starts_with($code, '5') => ProviderError::Unavailable,
            default => ProviderError::Unknown,
        };
    }

    /**
     * Whether a decoded response body is a TCC error envelope.
     *
     * @param  array<string, mixed>  $body
     */
    public static function isError(array $body): bool
    {
        if (isset($body['transId']) && is_string($body['transId']) && $body['transId'] !== '') {
            return false;
        }

        $status = $body['status'] ?? null;

        return is_string($status) && (bool) preg_match('/^\d{3}-[A-Z]\d{3}$/i', trim($status));
    }
}
