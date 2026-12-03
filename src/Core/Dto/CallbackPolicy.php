<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Dto;

/**
 * The minimum a driver requires before it trusts a callback.
 *
 * $requiredFactors are verifier names that must all pass (configuration can add
 * factors but never remove these). When $confirmStatus is true the callback is only
 * a trigger: the outcome is re-read from the provider's status endpoint and the
 * callback's own status is discarded.
 */
final class CallbackPolicy
{
    /**
     * @param  list<string>  $requiredFactors
     */
    public function __construct(
        public readonly array $requiredFactors,
        public readonly bool $confirmStatus,
    ) {}
}
