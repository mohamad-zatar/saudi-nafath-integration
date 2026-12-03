<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Enum;

use MohamadZatar\Nafath\Core\Contracts\Driver;

/**
 * Optional features a driver may or may not support.
 *
 * Check {@see Driver::supports()} before calling an operation a provider may lack.
 */
enum Capability
{
    /** The provider exposes a status endpoint that can be polled. */
    case Polling;

    /** The provider delivers callbacks. */
    case Callback;

    /** The provider exposes an identity-details endpoint. */
    case Details;

    /** Identity claims arrive inside the signed callback rather than by query. */
    case IdentityInCallback;

    /**
     * The status endpoint requires the national ID, so it must be retained (encrypted)
     * to confirm callbacks out of band.
     */
    case StatusRequiresNationalId;
}
