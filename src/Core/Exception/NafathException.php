<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Exception;

use RuntimeException;

/**
 * Base class for every exception thrown by the Nafath SDK.
 *
 * Carries an immutable, redaction-safe context bag so transport and auth failures
 * can attach request metadata without leaking it into the exception message.
 */
class NafathException extends RuntimeException
{
    /** @var array<string, mixed> */
    private array $context = [];

    /**
     * Attach a redaction-safe context bag to this exception (fluent).
     *
     * Exceptions cannot be cloned in PHP (Exception::__clone is final private), so this
     * mutates and returns the same instance. Context is set once, at creation.
     *
     * @param  array<string, mixed>  $context
     */
    public function withContext(array $context): static
    {
        $this->context = $context;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }
}
