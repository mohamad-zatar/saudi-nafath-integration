<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Exception;

use Throwable;

final class TransportException extends NafathException
{
    public static function from(string $message, ?Throwable $previous = null): self
    {
        return new self($message, 0, $previous);
    }
}
