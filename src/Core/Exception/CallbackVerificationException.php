<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Exception;

use MohamadZatar\Nafath\Core\Contracts\CallbackVerifier;

/**
 * Thrown by a {@see CallbackVerifier} when an
 * inbound callback fails transport authentication.
 */
final class CallbackVerificationException extends NafathException
{
    public static function reason(string $reason): self
    {
        return new self('Nafath callback verification failed: '.$reason);
    }
}
