<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Dto;

use MohamadZatar\Nafath\Core\Enum\IdType;
use MohamadZatar\Nafath\Core\Exception\ValidationException;

/**
 * A request to start a Nafath verification for a national ID or iqama number.
 *
 * $endUserIp is the IP address of the person being verified (not your server); some
 * gateways expect it for fraud screening. Leave it null when you do not have it.
 */
final class NafathRequest
{
    /**
     * @throws ValidationException when the ID is not 10 digits or the IP is malformed.
     */
    public function __construct(
        public readonly string $nationalId,
        public readonly string $service = 'Login',
        public readonly ?string $endUserIp = null,
    ) {
        if (preg_match('/^\d{10}$/', $nationalId) !== 1) {
            throw ValidationException::invalidNationalId();
        }

        if ($endUserIp !== null && filter_var($endUserIp, FILTER_VALIDATE_IP) === false) {
            throw ValidationException::invalidIp($endUserIp);
        }
    }

    public function idType(): IdType
    {
        return IdType::fromId($this->nationalId);
    }
}
