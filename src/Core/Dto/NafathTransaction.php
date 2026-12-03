<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Dto;

use DateTimeImmutable;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;

/**
 * The result of starting or polling a Nafath transaction.
 *
 * $random is the number the user must pick inside the Nafath app; show it in your UI.
 * $expiresAt is a server-side deadline; render countdowns from it rather than from the
 * device clock. $raw holds the provider payload in memory only.
 */
final class NafathTransaction
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $transId,
        public readonly ?string $random,
        public readonly NafathStatus $status,
        public readonly ?DateTimeImmutable $expiresAt = null,
        public readonly array $raw = [],
        public readonly ?string $service = null,
    ) {}

    public function isTerminal(): bool
    {
        return $this->status->isTerminal();
    }

    public function withExpiry(DateTimeImmutable $expiresAt): self
    {
        return new self($this->transId, $this->random, $this->status, $expiresAt, $this->raw, $this->service);
    }

    public function withService(string $service): self
    {
        return new self($this->transId, $this->random, $this->status, $this->expiresAt, $this->raw, $service);
    }
}
