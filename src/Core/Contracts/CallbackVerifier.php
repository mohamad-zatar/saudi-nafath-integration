<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Contracts;

use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;

/**
 * One authentication factor for an inbound callback.
 */
interface CallbackVerifier
{
    /**
     * @param  array<string, mixed>  $config  this factor's configuration block
     * @return array<string, mixed>|null the claims of a signature-verified token, or null
     *                                   when this factor authenticates transport only
     *
     * @throws CallbackVerificationException when the callback fails this factor.
     */
    public function verify(CallbackRequest $request, array $config): ?array;
}
