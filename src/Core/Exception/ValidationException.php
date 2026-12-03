<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Exception;

/**
 * Input was rejected locally, before any call to the provider was made.
 */
final class ValidationException extends NafathException
{
    public static function invalidNationalId(): self
    {
        return new self('The national ID or iqama number must be exactly 10 digits.');
    }

    public static function unknownService(string $driver, string $service): self
    {
        return new self(sprintf(
            'The "%s" driver does not offer a service named "%s". Service names are case-sensitive; '
            .'add custom services under drivers.%s.services.',
            $driver,
            $service,
            $driver
        ));
    }

    public static function invalidIp(string $ip): self
    {
        return new self(sprintf('"%s" is not a valid IPv4 or IPv6 address.', $ip));
    }
}
