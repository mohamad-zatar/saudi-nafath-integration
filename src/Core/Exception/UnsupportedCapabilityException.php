<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Exception;

use MohamadZatar\Nafath\Core\Enum\Capability;

final class UnsupportedCapabilityException extends NafathException
{
    public static function for(string $driver, Capability $capability): self
    {
        return new self(sprintf(
            'The "%s" driver does not support the %s capability.',
            $driver,
            $capability->name
        ));
    }
}
