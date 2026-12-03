<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Dto;

use MohamadZatar\Nafath\Core\Enum\IdType;

/**
 * A verified identity returned by a provider.
 *
 * Coverage varies by provider and service, so every field except $idNumber is
 * nullable. Dates are passed through as the provider formats them; Hijri dates are
 * kept separate from Gregorian ones. The SDK never persists this object; $raw holds
 * the untouched payload in memory only.
 */
final class NafathIdentity
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $idNumber,
        public readonly ?string $firstNameAr = null,
        public readonly ?string $firstNameEn = null,
        public readonly ?string $fatherNameAr = null,
        public readonly ?string $fatherNameEn = null,
        public readonly ?string $grandfatherNameAr = null,
        public readonly ?string $grandfatherNameEn = null,
        public readonly ?string $familyNameAr = null,
        public readonly ?string $familyNameEn = null,
        public readonly ?string $fullNameAr = null,
        public readonly ?string $fullNameEn = null,
        public readonly ?string $dateOfBirthGregorian = null,
        public readonly ?string $dateOfBirthHijri = null,
        public readonly ?string $gender = null,
        public readonly ?string $nationalityCode = null,
        public readonly ?string $nationalityAr = null,
        public readonly ?string $nationalityEn = null,
        public readonly ?string $idIssueDateGregorian = null,
        public readonly ?string $idIssueDateHijri = null,
        public readonly ?string $idExpiryDateGregorian = null,
        public readonly ?string $idExpiryDateHijri = null,
        public readonly ?string $idVersion = null,
        public readonly ?string $idIssuePlaceAr = null,
        public readonly ?string $idIssuePlaceEn = null,
        public readonly ?string $nationalAddress = null,
        public readonly ?string $preferredLanguage = null,
        public readonly array $raw = [],
    ) {}

    public function idType(): IdType
    {
        return IdType::fromId($this->idNumber);
    }

    /**
     * The English full name, assembled from its parts when the provider sends none.
     */
    public function fullNameEn(): string
    {
        return $this->fullNameEn ?? self::join([
            $this->firstNameEn, $this->fatherNameEn, $this->grandfatherNameEn, $this->familyNameEn,
        ]);
    }

    /**
     * The Arabic full name, assembled from its parts when the provider sends none.
     */
    public function fullNameAr(): string
    {
        return $this->fullNameAr ?? self::join([
            $this->firstNameAr, $this->fatherNameAr, $this->grandfatherNameAr, $this->familyNameAr,
        ]);
    }

    /**
     * @param  list<string|null>  $parts
     */
    private static function join(array $parts): string
    {
        return implode(' ', array_filter($parts, static fn (?string $p): bool => $p !== null && $p !== ''));
    }
}
