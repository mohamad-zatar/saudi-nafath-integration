<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Exception;

final class AuthenticationException extends NafathException
{
    public static function rejected(string $driver): self
    {
        return new self(sprintf(
            'The "%s" provider rejected the supplied credentials (HTTP 401/403). Check your API key or app credentials.',
            $driver
        ));
    }
}
