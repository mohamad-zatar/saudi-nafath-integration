<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Exception;

final class ConfigurationException extends NafathException
{
    public static function missingKey(string $key, string $envVar): self
    {
        return new self(sprintf(
            'Nafath configuration key "%s" is not set. Set it in config/nafath.php or via the %s environment variable.',
            $key,
            $envVar
        ));
    }

    public static function unknownDriver(string $name): self
    {
        return new self(sprintf('Nafath driver "%s" is not configured under nafath.drivers.', $name));
    }

    public static function fakeInProduction(): self
    {
        return new self(
            'The Nafath "fake" driver cannot resolve in the production environment. '
            .'Set nafath.allow_fake_in_production to true only if you fully intend this.'
        );
    }
}
