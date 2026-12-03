<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Dto;

use DateTimeImmutable;
use DateTimeZone;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;

/**
 * A transaction as read back from storage.
 *
 * $nationalId is decrypted by the repository, or null when it is configured not to
 * retain it. $nationalIdHash is always kept so callbacks can be bound to the person
 * the request was sent to.
 */
final class StoredTransaction
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $driver,
        public readonly string $transId,
        public readonly ?string $random,
        public readonly NafathStatus $status,
        public readonly ?string $nationalId,
        public readonly ?DateTimeImmutable $expiresAt,
        public readonly array $raw = [],
        public readonly ?string $service = null,
        public readonly ?string $nationalIdHash = null,
        public readonly ?string $subjectType = null,
        public readonly ?string $subjectId = null,
    ) {}

    public function isExpired(?DateTimeImmutable $now = null): bool
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return $this->expiresAt !== null && $this->expiresAt <= $now;
    }

    /**
     * The status to show a user: a waiting transaction past its deadline is expired,
     * even before the expiry sweep has recorded it.
     */
    public function effectiveStatus(?DateTimeImmutable $now = null): NafathStatus
    {
        if (! $this->status->isTerminal() && $this->isExpired($now)) {
            return NafathStatus::Expired;
        }

        return $this->status;
    }
}
