<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Dto;

use MohamadZatar\Nafath\Core\Enum\Capability;

/**
 * The parameters needed to query a transaction's status.
 *
 * Some providers (e.g. azakaw) require all three fields; a driver that needs the
 * national ID reports {@see Capability::StatusRequiresNationalId}.
 */
final class StatusQuery
{
    public function __construct(
        public readonly string $transId,
        public readonly ?string $random = null,
        public readonly ?string $nationalId = null,
    ) {}
}
