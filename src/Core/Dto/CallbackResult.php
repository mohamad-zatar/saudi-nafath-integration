<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Dto;

use MohamadZatar\Nafath\Core\Enum\NafathStatus;

/**
 * The parsed outcome of an authenticated provider callback.
 *
 * $nationalId and $service are what the provider says the callback is about; the
 * callback pipeline checks both against the stored transaction before trusting it.
 * $ackBody is the exact HTTP response body the provider expects.
 */
final class CallbackResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $transId,
        public readonly NafathStatus $status,
        public readonly ?NafathIdentity $identity = null,
        public readonly string $ackBody = '',
        public readonly array $raw = [],
        public readonly ?string $nationalId = null,
        public readonly ?string $service = null,
        public readonly ?string $random = null,
    ) {}
}
