<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Exception;

final class TransactionNotFoundException extends NafathException
{
    public static function for(string $driver, string $transId): self
    {
        return new self(sprintf(
            'No Nafath transaction found for driver "%s" and transId "%s".',
            $driver,
            $transId
        ));
    }
}
